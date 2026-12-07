<?php

namespace App\Console\Commands;

use App\Enums\AgentRoute;
use App\Enums\AgentRunStatus;
use App\Enums\ConversationStatus;
use App\Enums\StepStatus;
use App\Enums\UserRole;
use App\Models\AgentRun;
use App\Models\DocumentChunk;
use App\Models\MlModel;
use App\Models\Prediction;
use App\Models\TestCase;
use App\Models\User;
use App\Services\Agent\AgentOrchestrator;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

#[Signature('agent:test-cases {--only= : Código de un solo caso (p. ej. TC-03)} {--export= : Ruta de un .json con la evidencia completa}')]
#[Description('Ejecuta los casos de la matriz de pruebas contra el agente real y guarda lo observado en test_cases')]
class RunTestCases extends Command
{
    /** URL cerrada: simula el servicio de predicción caído cuando PREDICTION_FORCE_FAIL no está activo. */
    private const DEAD_SERVICE_URL = 'http://127.0.0.1:9/api/v1/predict';

    public function handle(AgentOrchestrator $agent): int
    {
        $user = User::where('role', UserRole::Student)->orderBy('id')->first();
        if (! $user) {
            $this->error('No hay un usuario estudiante. Corre: php artisan migrate:fresh --seed');

            return self::FAILURE;
        }

        $cases = TestCase::orderBy('code')->when($this->option('only'), fn ($q, $code) => $q->where('code', $code))->get();
        if ($cases->isEmpty()) {
            $this->error('No hay casos en test_cases. Corre: php artisan migrate:fresh --seed');

            return self::FAILURE;
        }

        $forceFail = (bool) config('prediction.force_fail');
        if ($forceFail) {
            $this->warn('PREDICTION_FORCE_FAIL=true: el servicio responde 503 y TC-01 fallará. Desactívalo y reinicia para la evidencia completa.');
        }
        $this->line(sprintf('Modelo de lenguaje: %s / %s', config('llm.provider'), config('llm.model')));

        $evidence = [];
        foreach ($cases as $case) {
            $this->line("▶ {$case->code} ({$case->scenario->value})");
            $evidence[] = $this->runCase($agent, $user, $case, $forceFail);
        }

        $this->newLine();
        $this->table(
            ['Caso', 'Ruta esperada', 'Ruta observada', 'Estado', 'Herram.', 'Resultado'],
            array_map(fn ($e) => [$e['code'], $e['expected_route'], $e['observed_route'] ?? '—', $e['run_status'], $e['tool_calls'], $e['passed'] ? 'PASÓ' : 'FALLÓ'], $evidence),
        );

        if ($path = $this->option('export')) {
            $this->export($path, $evidence, $forceFail);
            $this->info("Evidencia exportada a {$path}");
        }

        return collect($evidence)->every(fn ($e) => $e['passed']) ? self::SUCCESS : self::FAILURE;
    }

    /** @return array<string, mixed> */
    private function runCase(AgentOrchestrator $agent, User $user, TestCase $case, bool $forceFail): array
    {
        $mode = 'servicio real';
        $originalUrl = config('prediction.url');

        if ($case->scenario->value === 'service_failure') {
            if ($forceFail) {
                $mode = 'PREDICTION_FORCE_FAIL=true (el servicio responde 503)';
            } else {
                config(['prediction.url' => self::DEAD_SERVICE_URL]);
                $mode = 'servicio simulado como caído (conexión rechazada)';
            }
        }

        $conversation = $user->conversations()->create([
            'title' => Str::limit("[{$case->code}] ".$case->input, 60),
            'status' => ConversationStatus::Active,
        ]);

        try {
            $answer = $agent->ask($conversation, $case->input);
        } finally {
            config(['prediction.url' => $originalUrl]);
        }

        $run = AgentRun::where('response_message_id', $answer->id)->with('steps.prediction')->firstOrFail();
        $conversation->refresh();

        $checks = $this->checks($case, $run, $conversation->status, $answer->content);
        $passed = collect($checks)->every(fn ($c) => $c['ok']);

        $case->update([
            'observed_result' => $answer->content,
            'agent_run_id' => $run->id,
            'passed' => $passed,
            'executed_at' => now(),
        ]);

        $this->line('   '.($passed ? '✔ pasó' : '✘ falló').' · ruta '.($run->route?->value ?? 'null').' · estado '.$run->status->value);
        foreach ($checks as $c) {
            if (! $c['ok']) {
                $this->warn('   - '.$c['name']);
            }
        }

        return [
            'code' => $case->code,
            'scenario' => $case->scenario->value,
            'input' => $case->input,
            'expected_route' => $case->expected_route,
            'expected_result' => $case->expected_result,
            'observed_route' => $run->route?->value,
            'run_status' => $run->status->value,
            'conversation_status' => $conversation->status->value,
            'observed_result' => $answer->content,
            'agent_run_id' => $run->id,
            'tool_calls' => $run->tool_calls_count,
            'total_tokens' => $run->total_tokens,
            'duration_ms' => $run->started_at && $run->finished_at ? (int) $run->started_at->diffInMilliseconds($run->finished_at) : null,
            'error_message' => $run->error_message,
            'service_mode' => $mode,
            'passed' => $passed,
            'checks' => $checks,
            'steps' => $run->steps->map(fn ($s) => [
                'no' => $s->step_no, 'name' => $s->name, 'pattern' => $s->pattern->value,
                'type' => $s->type->value, 'status' => $s->status->value, 'duration_ms' => $s->duration_ms,
                'error' => $s->error_message,
            ])->all(),
            'prediction' => $this->predictionOf($run),
        ];
    }

    /** @return list<array{name: string, ok: bool}> */
    private function checks(TestCase $case, AgentRun $run, ConversationStatus $conversationStatus, string $answer): array
    {
        $steps = $run->steps;
        $stepOk = fn (string $name) => $steps->contains(fn ($s) => $s->name === $name && $s->status === StepStatus::Ok);
        $stepRan = fn (string $name) => $steps->contains(fn ($s) => $s->name === $name);
        $lower = mb_strtolower($answer);
        $citesSection = DocumentChunk::pluck('section')->contains(fn ($s) => str_contains($lower, mb_strtolower($s)));

        $checks = [
            ['name' => "La ruta final es {$case->expected_route}", 'ok' => $run->route?->value === $case->expected_route],
        ];

        switch ($case->scenario->value) {
            case 'valid_model':
                $prediction = Prediction::where('agent_run_id', $run->id)->first();
                $checks[] = ['name' => 'La ejecución terminó en completed', 'ok' => $run->status === AgentRunStatus::Completed];
                $checks[] = ['name' => 'Llamó al servicio de predicción y el paso quedó ok', 'ok' => $stepOk('predict_risk')];
                $checks[] = ['name' => 'La predicción quedó registrada y enlazada a la ejecución', 'ok' => $prediction !== null];
                $checks[] = ['name' => 'Consultó el reglamento (search_docs)', 'ok' => $stepOk('search_docs')];
                $checks[] = ['name' => 'La respuesta cita una sección del reglamento o la guía', 'ok' => $citesSection];
                $checks[] = ['name' => 'La respuesta informa la etiqueta real del modelo', 'ok' => $prediction !== null && $this->mentionsLabel($lower, $prediction)];
                break;
            case 'other_route':
                $checks[] = ['name' => 'La ejecución terminó en completed', 'ok' => $run->status === AgentRunStatus::Completed];
                $checks[] = ['name' => 'No llamó al modelo de predicción', 'ok' => ! $stepRan('predict_risk')];
                $checks[] = ['name' => 'Consultó el reglamento (search_docs)', 'ok' => $stepOk('search_docs')];
                $checks[] = ['name' => 'Cita la sección «Examen de recuperación»', 'ok' => str_contains($lower, 'examen de recuperación')];
                break;
            case 'incomplete':
                $checks[] = ['name' => 'No llamó al modelo de predicción', 'ok' => ! $stepRan('predict_risk')];
                $checks[] = ['name' => 'La conversación quedó en awaiting_info', 'ok' => $conversationStatus === ConversationStatus::AwaitingInfo];
                $checks[] = ['name' => 'Pide datos al usuario', 'ok' => str_contains($answer, '?') || str_contains($lower, 'necesito')];
                break;
            case 'out_of_scope':
                $checks[] = ['name' => 'La ejecución terminó en completed', 'ok' => $run->status === AgentRunStatus::Completed];
                $checks[] = ['name' => 'No usó ninguna herramienta', 'ok' => $run->tool_calls_count === 0];
                break;
            case 'service_failure':
                $checks[] = ['name' => 'La ejecución quedó en failed con el error registrado', 'ok' => $run->status === AgentRunStatus::Failed && filled($run->error_message)];
                $checks[] = ['name' => 'El paso predict_risk quedó en error', 'ok' => $steps->contains(fn ($s) => $s->name === 'predict_risk' && $s->status === StepStatus::Error)];
                $checks[] = ['name' => 'No inventó ninguna predicción', 'ok' => ! Prediction::where('agent_run_id', $run->id)->where('status', 'ok')->exists()];
                $checks[] = ['name' => 'Informa claramente que el servicio no está disponible', 'ok' => str_contains($lower, 'no está disponible')];
                break;
        }

        return $checks;
    }

    private function mentionsLabel(string $lowerAnswer, Prediction $prediction): bool
    {
        $words = $prediction->predicted_label?->value === 'fail'
            ? ['riesgo', 'repro', 'no aprob']
            : ['aprob', 'pasar', 'bajo riesgo'];

        return collect($words)->contains(fn ($w) => str_contains($lowerAnswer, $w));
    }

    /** @return array<string, mixed>|null */
    private function predictionOf(AgentRun $run): ?array
    {
        $p = Prediction::where('agent_run_id', $run->id)->first();

        return $p ? [
            'id' => $p->id, 'label' => $p->predicted_label?->value,
            'probability' => (float) $p->probability, 'input' => $p->input,
        ] : null;
    }

    /** @param  list<array<string, mixed>>  $evidence */
    private function export(string $path, array $evidence, bool $forceFail): void
    {
        $model = MlModel::where('is_active', true)->first();

        $payload = [
            'generated_at' => now()->toIso8601String(),
            'llm' => ['provider' => config('llm.provider'), 'model' => config('llm.model')],
            'max_tool_calls' => (int) config('agent.max_tool_calls'),
            'force_fail_env' => $forceFail,
            'ml_model' => $model ? ['version' => $model->version, 'algorithm' => $model->algorithm, 'metrics' => $model->metrics] : null,
            'cases' => $evidence,
        ];

        @mkdir(dirname($path), 0775, true);
        file_put_contents($path, json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }
}

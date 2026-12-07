<?php

namespace Tests\Concerns;

use App\Models\AgentRun;
use App\Models\Conversation;
use App\Models\Prediction;
use App\Services\Agent\AgentOrchestrator;
use Database\Seeders\DocumentSeeder;
use Illuminate\Support\Facades\Http;

/**
 * Prepara un agente completo para pruebas: LLM falso, servicio de predicción falso y el
 * reglamento real cargado en la base. Requiere FakesLlm.
 */
trait AsksAgent
{
    protected function configureAgentTest(): void
    {
        $this->configureLlm();
        config([
            'prediction.url' => 'http://predict.test/api/v1/predict',
            'prediction.token' => 'test-token',
            'prediction.timeout' => 5,
        ]);
        $this->seed(DocumentSeeder::class);
    }

    /**
     * @param  list<array>  $llmReplies  respuestas del LLM en orden (si se hacen más llamadas, la prueba falla)
     * @param  mixed  $predict  respuesta falsa del servicio de predicción (por defecto: fail, 81,23 %)
     */
    protected function fakeAgentServices(array $llmReplies, mixed $predict = null): Prediction
    {
        $prediction = Prediction::factory()->create();

        $sequence = Http::sequence();
        foreach ($llmReplies as $reply) {
            $sequence->push($reply);
        }

        Http::fake([
            'llm.test/*' => $sequence,
            'predict.test/*' => $predict ?? Http::response([
                'label' => 'fail',
                'probability' => 0.8123,
                'model_version' => '1.0.1',
                'prediction_id' => $prediction->id,
            ]),
        ]);

        return $prediction;
    }

    /** @return array{0: \App\Models\Message, 1: AgentRun} */
    protected function ask(string $text, ?Conversation $conversation = null): array
    {
        $conversation ??= Conversation::factory()->create();
        $answer = app(AgentOrchestrator::class)->ask($conversation, $text);
        $run = AgentRun::where('response_message_id', $answer->id)->firstOrFail();

        return [$answer, $run->load('steps')];
    }

    protected function stepNames(AgentRun $run): array
    {
        return $run->steps->pluck('name')->all();
    }

    protected function features(int $studyTime = 2, int $failures = 0, int $absences = 4, float $g1 = 12, float $g2 = 13): array
    {
        return $this->completion(json_encode([
            'study_time' => $studyTime, 'failures' => $failures, 'absences' => $absences, 'grade_1' => $g1, 'grade_2' => $g2,
        ]));
    }

    protected function queryReply(string $query): array
    {
        return $this->completion(json_encode(['query' => $query]));
    }
}

<?php

namespace App\Services\Agent\Specialists;

use App\Enums\AgentRoute;
use App\Enums\AgentRunStatus;
use App\Enums\ConversationStatus;
use App\Enums\StepPattern;
use App\Enums\StepStatus;
use App\Enums\StepType;
use App\Exceptions\PredictionServiceException;
use App\Services\Agent\AgentContext;
use App\Services\Agent\AgentReply;
use App\Services\Agent\AnswerGuard;
use App\Services\Agent\IntentDecision;
use App\Services\Agent\Tools\PredictRiskTool;
use App\Services\Agent\Tools\SearchDocsTool;
use App\Services\Llm\LlmClient;
use App\Services\Llm\Prompts;
use App\Services\Ml\FeatureRules;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;

/**
 * Ruta de riesgo. Patrón Prompt chaining + herramientas:
 *
 *   LLM 1: extraer variables ─ fusionar con pending_slots ─ validar rangos
 *     ├─ faltan datos → ask_info (guarda pending_slots, conversación awaiting_info)
 *     └─ completos → PredictRiskTool (HTTP) ── falla → service_error
 *          → LLM 2: formular consulta al reglamento con la etiqueta y la probabilidad
 *          → SearchDocsTool
 *          → LLM 3: redactar (resultado + 2 o 3 acciones + sección citada) → verificar
 *
 * El resultado del modelo siempre es el real: sale del servicio, nunca del LLM.
 */
class RiskAssessmentFlow implements Specialist
{
    /** Consulta de respaldo si la que formuló el LLM no encuentra nada. */
    public const FALLBACK_QUERY = 'tutoría or asistencia or recuperación or estudio';

    public const MSG_SERVICE_ERROR = 'No pude calcular tu riesgo porque el servicio de predicción no está disponible en este momento. Prefiero no darte una estimación inventada: intenta de nuevo en unos minutos. Tus datos quedaron guardados; con escribir "reintentar" los uso de nuevo.';

    public function __construct(
        private readonly LlmClient $llm,
        private readonly PredictRiskTool $predictTool,
        private readonly SearchDocsTool $searchTool,
        private readonly AnswerGuard $guard,
    ) {}

    public function handle(AgentContext $ctx, IntentDecision $decision): AgentReply
    {
        $features = array_keys(FeatureRules::rules());

        // 1) LLM 1: extraer variables del mensaje (solo lo que dice el estudiante).
        $text = $ctx->text();
        $extraction = $ctx->logger->llm(
            StepPattern::PromptChaining,
            'extract_features',
            ['message' => $text],
            fn () => $this->llm->json(
                Prompts::extractFeaturesSystem(),
                Prompts::extractFeaturesUser($text, $ctx->previousAssistantMessage()),
                Prompts::featuresSchema(),
            ),
        );

        // 2) Fusionar con lo que ya se había reunido en mensajes anteriores (pending_slots).
        $previous = Arr::only($ctx->conversation->pending_slots['collected'] ?? [], $features);
        $merged = array_merge($previous, array_filter(Arr::only($extraction->data, $features), fn ($v) => $v !== null));

        // 3) Validar rangos antes de llamar al modelo.
        $invalid = $this->invalidFields($merged);
        $valid = Arr::except($merged, array_keys($invalid));
        $missing = array_values(array_diff($features, array_keys($valid)));

        $ctx->logger->record(
            StepPattern::Validation,
            StepType::Validation,
            'validate_features',
            ['previous' => $previous, 'extracted' => Arr::only($extraction->data, $features)],
            ['valid' => $valid, 'invalid' => $invalid, 'missing' => $missing],
            $invalid === [] ? StepStatus::Ok : StepStatus::Error,
            $invalid === [] ? null : 'Valores fuera de rango: '.implode(', ', array_keys($invalid)).'.',
        );

        if ($missing !== []) {
            return $this->askForMissing($ctx, $valid, $missing, $invalid);
        }

        $input = $this->typed($valid);

        // 4) Herramienta: predicción real por HTTP.
        try {
            $prediction = $this->predictTool->call($ctx, $input);
        } catch (PredictionServiceException $e) {
            // Se conservan los datos para poder reintentar sin volver a pedirlos.
            $ctx->conversation->update(['pending_slots' => ['collected' => $input, 'missing' => []], 'status' => ConversationStatus::Active]);

            return new AgentReply(self::MSG_SERVICE_ERROR, AgentRoute::ServiceError, AgentRunStatus::Failed, $e->getMessage());
        }
        $ctx->conversation->update(['pending_slots' => null, 'status' => ConversationStatus::Active]);

        // 5) LLM 2: formular la consulta al reglamento con el resultado del modelo.
        $query = $ctx->logger->llm(
            StepPattern::PromptChaining,
            'formulate_query',
            ['label' => $prediction['label'], 'probability' => $prediction['probability'], 'features' => $input],
            fn () => $this->llm->json(
                Prompts::riskQuerySystem(),
                Prompts::riskQueryUser($prediction['label'], $prediction['probability'], $input),
                Prompts::querySchema(),
            ),
        );

        // 6) Herramienta: buscar fragmentos (con una consulta de respaldo si no hay resultados).
        $chunks = $this->searchTool->call($ctx, $query->data['query']);
        if ($chunks === []) {
            $chunks = $this->searchTool->call($ctx, self::FALLBACK_QUERY);
        }

        // 7) LLM 3: redactar la recomendación, y verificarla.
        $facts = $prediction + ['features' => $input];
        $answer = $ctx->logger->llm(
            StepPattern::PromptChaining,
            'write_answer',
            ['question' => $text, 'prediction' => $facts, 'sections' => array_column($chunks, 'section')],
            fn () => $this->llm->text(Prompts::riskAnswerSystem(), Prompts::answerUser($text, $this->forPrompt($chunks), $facts)),
        );

        $checked = $this->guard->enforce($answer->content, $chunks, $prediction);
        $ctx->logger->record(
            StepPattern::Validation,
            StepType::Validation,
            'verify_answer',
            ['sections' => array_column($chunks, 'section')],
            Arr::only($checked, ['has_result', 'has_citation', 'appended']),
        );

        return new AgentReply($checked['text'], AgentRoute::RiskAssessment);
    }

    /** Pide los datos que faltan (o que venían inválidos) y deja la conversación esperando. */
    private function askForMissing(AgentContext $ctx, array $valid, array $missing, array $invalid): AgentReply
    {
        $ctx->conversation->update([
            'pending_slots' => ['collected' => $valid, 'missing' => $missing],
            'status' => ConversationStatus::AwaitingInfo,
        ]);

        $labels = FeatureRules::labels();
        $names = FeatureRules::shortNames();
        $lines = [];

        if ($invalid !== []) {
            $lines[] = 'Estos datos no son válidos y no los usé:';
            foreach ($invalid as $field => $value) {
                $lines[] = "- {$names[$field]}: «{$value}»";
            }
            $lines[] = '';
        }

        $lines[] = 'Para estimar tu riesgo de reprobar necesito que me cuentes:';
        foreach ($missing as $field) {
            $lines[] = "- {$labels[$field]}";
        }

        if ($valid !== []) {
            $lines[] = '';
            $lines[] = 'Ya tengo: '.implode('; ', array_map(
                fn ($field) => "{$names[$field]} = ".$this->format($valid[$field]),
                array_keys($valid),
            )).'.';
        }

        $ctx->logger->record(
            StepPattern::PromptChaining,
            StepType::Decision,
            'ask_missing_variables',
            ['collected' => $valid],
            ['missing' => $missing],
        );

        return new AgentReply(implode("\n", $lines), AgentRoute::AskInfo);
    }

    /** @return array<string, mixed> campo => valor recibido, solo de los que no cumplen su rango */
    private function invalidFields(array $values): array
    {
        $rules = Arr::only(FeatureRules::rules(), array_keys($values));
        $failed = Validator::make($values, $rules)->errors()->keys();

        return Arr::only($values, $failed);
    }

    /** @return array{study_time: int, failures: int, absences: int, grade_1: float, grade_2: float} */
    private function typed(array $values): array
    {
        return [
            'study_time' => (int) $values['study_time'],
            'failures' => (int) $values['failures'],
            'absences' => (int) $values['absences'],
            'grade_1' => (float) $values['grade_1'],
            'grade_2' => (float) $values['grade_2'],
        ];
    }

    private function format(int|float|string $value): string
    {
        return rtrim(rtrim(number_format((float) $value, 2, '.', ''), '0'), '.');
    }

    /** @return list<array{document: string, section: string, content: string}> */
    private function forPrompt(array $chunks): array
    {
        return array_map(fn (array $c) => Arr::only($c, ['document', 'section', 'content']), $chunks);
    }
}

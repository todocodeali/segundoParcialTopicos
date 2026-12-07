<?php

namespace App\Services\Agent\Tools;

use App\Exceptions\PredictionServiceException;
use App\Services\Agent\AgentContext;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Herramienta: predicción de riesgo. Llama por HTTP a POST /api/v1/predict (no a la clase
 * directamente) para que el servicio sea una herramienta real y su falla sea visible.
 */
class PredictRiskTool
{
    /**
     * Predicción como paso del agente: gasta una llamada a herramienta y queda en agent_steps
     * (enlazada a la fila de `predictions`). Si el servicio falla, el paso queda en error.
     *
     * @param  array<string, int|float>  $features
     * @return array{label: string, probability: float, model_version: string, prediction_id: int}
     *
     * @throws PredictionServiceException
     * @throws \App\Exceptions\ToolLimitExceeded
     */
    public function call(AgentContext $ctx, array $features): array
    {
        $ctx->limits->consume();

        return $ctx->logger->tool(
            'predict_risk',
            $features,
            fn () => $this->run($features, $ctx->conversation->student_id, $ctx->logger->run()->id),
        );
    }

    /**
     * @param  array<string, int|float>  $features  las 5 variables, ya validadas
     * @return array{label: string, probability: float, model_version: string, prediction_id: int}
     *
     * @throws PredictionServiceException
     */
    public function run(array $features, ?int $studentId = null, ?int $agentRunId = null): array
    {
        $payload = $features + array_filter([
            'student_id' => $studentId,
            'agent_run_id' => $agentRunId,
        ], fn ($value) => $value !== null);

        try {
            $response = Http::asJson()
                ->acceptJson()
                ->withToken((string) config('prediction.token'))
                ->timeout((int) config('prediction.timeout'))
                ->post((string) config('prediction.url'), $payload);
        } catch (ConnectionException) {
            throw new PredictionServiceException('No se pudo conectar con el servicio de predicción.');
        }

        if (! $response->successful()) {
            $detail = mb_substr((string) $response->json('message', ''), 0, 160);

            throw new PredictionServiceException("El servicio de predicción respondió HTTP {$response->status()}".($detail !== '' ? ": {$detail}" : '.'));
        }

        $label = $response->json('label');
        $probability = $response->json('probability');

        if (! in_array($label, ['pass', 'fail'], true) || ! is_numeric($probability)) {
            throw new PredictionServiceException('El servicio de predicción devolvió una respuesta con formato inesperado.');
        }

        return [
            'label' => $label,
            'probability' => (float) $probability,
            'model_version' => (string) $response->json('model_version'),
            'prediction_id' => (int) $response->json('prediction_id'),
        ];
    }
}

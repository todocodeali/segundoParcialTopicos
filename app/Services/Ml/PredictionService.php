<?php

namespace App\Services\Ml;

use App\Enums\PredictionLabel;
use App\Enums\PredictionStatus;
use App\Models\Prediction;
use Throwable;

/**
 * Punto único para predecir y registrar en `predictions`.
 * Lo usan el endpoint REST y el formulario web (el agente pasa por el endpoint).
 */
class PredictionService
{
    public function __construct(private readonly RiskPredictor $predictor) {}

    /**
     * @param  array{study_time:int,failures:int,absences:int,grade_1:float,grade_2:float}  $features
     *
     * @throws \App\Exceptions\ModelNotAvailableException si no hay modelo activo
     */
    public function run(array $features, ?int $studentId = null, ?int $agentRunId = null): Prediction
    {
        $start = hrtime(true);

        try {
            $result = $this->predictor->predict($features);
        } catch (Throwable $e) {
            Prediction::create([
                'ml_model_id' => null,
                'student_id' => $studentId,
                'agent_run_id' => $agentRunId,
                'input' => $features,
                'status' => PredictionStatus::Error,
                'error_message' => mb_substr($e->getMessage(), 0, 255),
                'latency_ms' => $this->elapsedMs($start),
            ]);

            throw $e;
        }

        return Prediction::create([
            'ml_model_id' => $this->predictor->activeModel()->id,
            'student_id' => $studentId,
            'agent_run_id' => $agentRunId,
            'input' => $features,
            'predicted_label' => PredictionLabel::from($result['label']),
            'probability' => $result['probability'],
            'status' => PredictionStatus::Ok,
            'latency_ms' => $this->elapsedMs($start),
        ]);
    }

    private function elapsedMs(int $start): int
    {
        return (int) round((hrtime(true) - $start) / 1_000_000);
    }
}

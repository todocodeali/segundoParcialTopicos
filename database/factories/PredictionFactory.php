<?php

namespace Database\Factories;

use App\Enums\PredictionLabel;
use App\Enums\PredictionStatus;
use App\Models\MlModel;
use App\Models\Prediction;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Prediction>
 */
class PredictionFactory extends Factory
{
    public function definition(): array
    {
        return [
            'ml_model_id' => MlModel::factory(),
            'student_id' => null,
            'agent_run_id' => null,
            'input' => ['study_time' => 2, 'failures' => 0, 'absences' => 4, 'grade_1' => 12, 'grade_2' => 13],
            'predicted_label' => PredictionLabel::Pass,
            'probability' => fake()->randomFloat(4, 0.5, 1),
            'status' => PredictionStatus::Ok,
            'error_message' => null,
            'latency_ms' => fake()->numberBetween(5, 80),
        ];
    }

    public function failed(): static
    {
        return $this->state([
            'predicted_label' => null,
            'probability' => null,
            'status' => PredictionStatus::Error,
            'error_message' => 'Servicio de predicción no disponible',
        ]);
    }
}

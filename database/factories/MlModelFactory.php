<?php

namespace Database\Factories;

use App\Models\MlModel;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MlModel>
 */
class MlModelFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => 'riesgo-academico',
            'version' => fake()->unique()->numerify('1.#.#'),
            'algorithm' => 'LogisticRegression',
            'features' => ['study_time', 'failures', 'absences', 'grade_1', 'grade_2'],
            'metrics' => ['accuracy' => 0.9, 'precision' => 0.9, 'recall' => 0.9, 'f1' => 0.9],
            'file_path' => 'models/riesgo-academico.rbx',
            'is_active' => false,
            'trained_at' => now(),
        ];
    }

    public function active(): static
    {
        return $this->state(['is_active' => true]);
    }
}

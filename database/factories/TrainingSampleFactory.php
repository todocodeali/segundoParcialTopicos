<?php

namespace Database\Factories;

use App\Enums\DataSplit;
use App\Enums\TrainingSource;
use App\Models\TrainingSample;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TrainingSample>
 */
class TrainingSampleFactory extends Factory
{
    public function definition(): array
    {
        $grade1 = fake()->numberBetween(0, 20);
        $grade2 = fake()->numberBetween(0, 20);
        $final = (int) round(($grade1 + $grade2) / 2);

        return [
            'source' => TrainingSource::Manual,
            'study_time' => fake()->numberBetween(1, 4),
            'failures' => fake()->numberBetween(0, 4),
            'absences' => fake()->numberBetween(0, 93),
            'grade_1' => $grade1,
            'grade_2' => $grade2,
            'final_grade' => $final,
            'passed' => $final >= 10,
            'split' => DataSplit::Train,
        ];
    }

    public function test(): static
    {
        return $this->state(['split' => DataSplit::Test]);
    }
}

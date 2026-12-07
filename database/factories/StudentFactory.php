<?php

namespace Database\Factories;

use App\Models\Student;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Student>
 */
class StudentFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => null,
            'tutor_id' => null,
            'code' => 'EST-'.fake()->unique()->numerify('####'),
            'full_name' => fake()->name(),
            'program' => fake()->randomElement(['Ingeniería de Sistemas', 'Ingeniería Industrial', 'Ingeniería Comercial']),
            'semester' => fake()->numberBetween(1, 10),
        ];
    }
}

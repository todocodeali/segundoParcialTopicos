<?php

namespace Database\Factories;

use App\Enums\TestScenario;
use App\Models\TestCase;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TestCase>
 */
class TestCaseFactory extends Factory
{
    public function definition(): array
    {
        return [
            'code' => 'TC-'.fake()->unique()->numerify('##'),
            'scenario' => TestScenario::ValidModel,
            'input' => fake()->sentence(),
            'expected_route' => 'risk_assessment',
            'expected_result' => fake()->sentence(),
            'observed_result' => null,
            'agent_run_id' => null,
            'passed' => null,
            'executed_at' => null,
        ];
    }
}

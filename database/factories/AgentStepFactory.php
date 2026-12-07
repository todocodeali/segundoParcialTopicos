<?php

namespace Database\Factories;

use App\Enums\StepPattern;
use App\Enums\StepStatus;
use App\Enums\StepType;
use App\Models\AgentRun;
use App\Models\AgentStep;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AgentStep>
 */
class AgentStepFactory extends Factory
{
    public function definition(): array
    {
        return [
            'agent_run_id' => AgentRun::factory(),
            'step_no' => 1,
            'pattern' => StepPattern::Router,
            'type' => StepType::LlmCall,
            'name' => 'classify_intent',
            'input' => null,
            'output' => null,
            'status' => StepStatus::Ok,
            'error_message' => null,
            'prediction_id' => null,
            'duration_ms' => fake()->numberBetween(50, 1500),
            'tokens_in' => null,
            'tokens_out' => null,
        ];
    }
}

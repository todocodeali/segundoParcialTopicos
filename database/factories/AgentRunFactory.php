<?php

namespace Database\Factories;

use App\Enums\AgentRunStatus;
use App\Models\AgentRun;
use App\Models\Conversation;
use App\Models\Message;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AgentRun>
 */
class AgentRunFactory extends Factory
{
    public function definition(): array
    {
        return [
            'conversation_id' => Conversation::factory(),
            'message_id' => fn (array $attributes) => Message::factory()->create([
                'conversation_id' => $attributes['conversation_id'],
            ])->id,
            'response_message_id' => null,
            'route' => null,
            'status' => AgentRunStatus::Running,
            'llm_provider' => 'fake',
            'llm_model' => 'fake-model',
            'tool_calls_count' => 0,
            'total_tokens' => null,
            'error_message' => null,
            'started_at' => now(),
            'finished_at' => null,
        ];
    }
}

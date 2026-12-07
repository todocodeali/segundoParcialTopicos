<?php

namespace Tests\Feature;

use App\Enums\AgentRoute;
use App\Enums\AgentRunStatus;
use App\Enums\UserRole;
use App\Models\AgentRun;
use App\Models\Conversation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardAndFiltersTest extends TestCase
{
    use RefreshDatabase;

    private function makeRun(User $owner, AgentRoute $route, AgentRunStatus $status): AgentRun
    {
        $conversation = Conversation::factory()->create(['user_id' => $owner->id]);

        $message = \App\Models\Message::create([
            'conversation_id' => $conversation->id,
            'role' => 'user',
            'content' => 'Mensaje de prueba',
        ]);

        return AgentRun::create([
            'conversation_id' => $conversation->id,
            'message_id' => $message->id,
            'llm_provider' => 'test',
            'llm_model' => 'test-model',
            'route' => $route,
            'status' => $status,
            'tool_calls_count' => 0,
            'total_tokens' => 0,
            'started_at' => now(),
        ]);
    }

    public function test_home_requires_login(): void
    {
        $this->get('/')->assertRedirect('/login');
    }

    public function test_student_home_counts_only_own_runs(): void
    {
        $student = User::factory()->create(['role' => UserRole::Student]);
        $other = User::factory()->create(['role' => UserRole::Student]);
        $this->makeRun($student, AgentRoute::OutOfScope, AgentRunStatus::Completed);
        $this->makeRun($other, AgentRoute::OutOfScope, AgentRunStatus::Completed);
        $this->makeRun($other, AgentRoute::AskInfo, AgentRunStatus::Failed);

        $this->actingAs($student)->get('/')
            ->assertOk()
            ->assertViewHas('stats', fn ($s) => $s['runs'] === 1 && $s['problems'] === 0);
    }

    public function test_tutor_home_counts_all_runs(): void
    {
        $tutor = User::factory()->create(['role' => UserRole::Tutor]);
        $student = User::factory()->create(['role' => UserRole::Student]);
        $this->makeRun($student, AgentRoute::OutOfScope, AgentRunStatus::Completed);
        $this->makeRun($student, AgentRoute::AskInfo, AgentRunStatus::Failed);

        $this->actingAs($tutor)->get('/')
            ->assertOk()
            ->assertViewHas('stats', fn ($s) => $s['runs'] === 2 && $s['problems'] === 1);
    }

    public function test_runs_can_be_filtered_by_route_and_status(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $a = $this->makeRun($admin, AgentRoute::OutOfScope, AgentRunStatus::Completed);
        $b = $this->makeRun($admin, AgentRoute::AskInfo, AgentRunStatus::Failed);

        $this->actingAs($admin)->get('/runs?route=ask_info')
            ->assertOk()->assertSee('/runs/'.$b->id, false)->assertDontSee('/runs/'.$a->id.'"', false);

        $this->actingAs($admin)->get('/runs?status=completed')
            ->assertOk()->assertSee('/runs/'.$a->id, false)->assertDontSee('/runs/'.$b->id.'"', false);
    }

    public function test_invalid_filter_value_is_rejected(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);

        $this->actingAs($admin)->get('/runs?route=nope')->assertSessionHasErrors('route');
    }
}

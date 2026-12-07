<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\AgentRun;
use App\Models\Conversation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\FakesLlm;
use Tests\TestCase;

class ChatAndRunsTest extends TestCase
{
    use FakesLlm, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->configureLlm();
    }

    private function fakeOutOfScope(int $times = 1): void
    {
        $sequence = Http::sequence();
        for ($i = 0; $i < $times; $i++) {
            $sequence->push($this->routerReply('out_of_scope'));
        }
        Http::fake(['llm.test/*' => $sequence]);
    }

    public function test_guests_are_redirected_to_login(): void
    {
        $this->get('/chat')->assertRedirect('/login');
        $this->get('/runs')->assertRedirect('/login');
    }

    public function test_new_conversation_runs_the_agent_and_shows_a_log_link(): void
    {
        $this->fakeOutOfScope();
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post('/chat', ['message' => '¿Cuál es la capital de Francia?']);

        $conversation = $user->conversations()->firstOrFail();
        $response->assertRedirect(route('chat.show', $conversation));
        $this->assertSame(2, $conversation->messages()->count());

        $run = AgentRun::firstOrFail();
        $this->actingAs($user)->get(route('chat.show', $conversation))
            ->assertOk()
            ->assertSee('ver registro')
            ->assertSee(route('runs.show', $run->id), false);
    }

    public function test_sending_a_message_appends_to_the_conversation(): void
    {
        $this->fakeOutOfScope(2);
        $user = User::factory()->create();
        $this->actingAs($user)->post('/chat', ['message' => 'hola']);
        $conversation = $user->conversations()->firstOrFail();

        $this->actingAs($user)->post(route('chat.send', $conversation), ['message' => 'otra cosa'])
            ->assertRedirect(route('chat.show', $conversation));

        $this->assertSame(4, $conversation->messages()->count());
    }

    public function test_message_is_validated_before_reaching_the_agent(): void
    {
        Http::fake();
        $user = User::factory()->create();

        $this->actingAs($user)->post('/chat', ['message' => ''])->assertSessionHasErrors('message');
        $this->actingAs($user)->post('/chat', ['message' => str_repeat('a', 1001)])->assertSessionHasErrors('message');

        Http::assertNothingSent();
        $this->assertSame(0, Conversation::count());
    }

    public function test_conversations_of_other_users_are_not_visible(): void
    {
        $owner = User::factory()->create();
        $conversation = Conversation::factory()->create(['user_id' => $owner->id]);
        $other = User::factory()->create();

        $this->actingAs($other)->get(route('chat.show', $conversation))->assertNotFound();
        $this->actingAs($other)->post(route('chat.send', $conversation), ['message' => 'hola'])->assertNotFound();
    }

    public function test_run_detail_lists_every_step(): void
    {
        $this->fakeOutOfScope();
        $user = User::factory()->create();
        $this->actingAs($user)->post('/chat', ['message' => 'dime un chiste']);
        $run = AgentRun::firstOrFail();

        $this->actingAs($user)->get(route('runs.show', $run->id))
            ->assertOk()
            ->assertSee('validate_message')
            ->assertSee('classify_intent')
            ->assertSee('route_decision')
            ->assertSee('out_of_scope');
        $this->actingAs($user)->get('/runs')->assertOk()->assertSee('out_of_scope');
    }

    public function test_students_only_see_their_own_runs_but_staff_see_all(): void
    {
        $this->fakeOutOfScope(2);
        $student = User::factory()->create();
        $otherStudent = User::factory()->create();
        $this->actingAs($student)->post('/chat', ['message' => 'mensaje del estudiante uno']);
        $this->actingAs($otherStudent)->post('/chat', ['message' => 'mensaje del estudiante dos']);
        $runOfStudent = AgentRun::whereHas('conversation', fn ($q) => $q->where('user_id', $student->id))->firstOrFail();

        $this->actingAs($otherStudent)->get(route('runs.show', $runOfStudent->id))->assertNotFound();
        $this->actingAs($otherStudent)->get('/runs')->assertDontSee('estudiante uno');

        $tutor = User::factory()->create();
        $tutor->forceFill(['role' => UserRole::Tutor])->save();
        $this->actingAs($tutor)->get(route('runs.show', $runOfStudent->id))->assertOk();
        $this->actingAs($tutor)->get('/runs')->assertSee('estudiante uno')->assertSee('estudiante dos');
    }

    public function test_run_detail_handles_prediction_steps_and_errors(): void
    {
        $user = User::factory()->create();
        $conversation = Conversation::factory()->create(['user_id' => $user->id]);
        $run = AgentRun::factory()->create(['conversation_id' => $conversation->id, 'error_message' => 'fallo técnico']);
        $prediction = \App\Models\Prediction::factory()->create();
        \App\Models\AgentStep::factory()->create([
            'agent_run_id' => $run->id, 'step_no' => 1, 'name' => 'predict_risk',
            'type' => \App\Enums\StepType::ToolCall, 'prediction_id' => $prediction->id,
            'input' => ['grade_1' => 12], 'output' => ['label' => 'fail'],
        ]);
        \App\Models\AgentStep::factory()->create([
            'agent_run_id' => $run->id, 'step_no' => 2, 'name' => 'search_docs',
            'status' => \App\Enums\StepStatus::Error, 'error_message' => 'sin conexión',
        ]);

        $this->actingAs($user)->get(route('runs.show', $run->id))
            ->assertOk()
            ->assertSee('predict_risk')
            ->assertSee('Predicción #'.$prediction->id)
            ->assertSee('sin conexión')
            ->assertSee('fallo técnico');
    }
}

<?php

namespace Tests\Feature;

use App\Enums\AgentRoute;
use App\Enums\StepPattern;
use App\Enums\StepStatus;
use App\Enums\StepType;
use App\Exceptions\LlmInvalidOutputException;
use App\Models\AgentRun;
use App\Models\Conversation;
use App\Models\Message;
use App\Services\Agent\AgentContext;
use App\Services\Agent\AgentLimits;
use App\Services\Agent\AgentLogger;
use App\Services\Agent\IntentRouter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\FakesLlm;
use Tests\TestCase;

class IntentRouterTest extends TestCase
{
    use FakesLlm, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->configureLlm();
    }

    private function contextFor(string $text, ?Conversation $conversation = null): AgentContext
    {
        $conversation ??= Conversation::factory()->create();
        $message = Message::factory()->create(['conversation_id' => $conversation->id, 'content' => $text]);
        $logger = new AgentLogger;
        $logger->start($message);

        return new AgentContext($message, $conversation, $logger, new AgentLimits);
    }

    public static function intents(): array
    {
        return [
            'riesgo' => ['risk_assessment', AgentRoute::RiskAssessment],
            'reglamento' => ['regulation_query', AgentRoute::RegulationQuery],
            'aclaración' => ['ask_info', AgentRoute::AskInfo],
            'fuera de alcance' => ['out_of_scope', AgentRoute::OutOfScope],
        ];
    }

    #[DataProvider('intents')]
    public function test_routes_every_intent(string $intent, AgentRoute $expected): void
    {
        Http::fake(['llm.test/*' => Http::response($this->routerReply($intent, 0.9))]);

        $decision = app(IntentRouter::class)->route($this->contextFor('un mensaje'));

        $this->assertSame($expected, $decision->route);
        $this->assertSame(0.9, $decision->confidence);
        $this->assertFalse($decision->lowConfidence());
    }

    public function test_records_the_llm_call_and_the_decision(): void
    {
        Http::fake(['llm.test/*' => Http::response($this->routerReply('risk_assessment', 0.93, 'da sus notas'))]);
        $ctx = $this->contextFor('Saqué 12 y 13, ¿apruebo?');

        app(IntentRouter::class)->route($ctx);

        [$llm, $decision] = $ctx->logger->run()->steps->all();
        $this->assertSame('classify_intent', $llm->name);
        $this->assertSame(StepPattern::Router, $llm->pattern);
        $this->assertSame(StepType::LlmCall, $llm->type);
        $this->assertSame(40, $llm->tokens_in);
        $this->assertSame('risk_assessment', $llm->output['intent']);

        $this->assertSame('route_decision', $decision->name);
        $this->assertSame(StepType::Decision, $decision->type);
        $this->assertSame('risk_assessment', $decision->output['route']);
        $this->assertFalse($decision->output['low_confidence']);
    }

    public function test_low_confidence_asks_for_clarification(): void
    {
        Http::fake(['llm.test/*' => Http::response($this->routerReply('risk_assessment', 0.59))]);
        $ctx = $this->contextFor('mmm quizás');

        $decision = app(IntentRouter::class)->route($ctx);

        $this->assertSame(AgentRoute::AskInfo, $decision->route);
        $this->assertSame(AgentRoute::RiskAssessment, $decision->llmIntent);
        $this->assertTrue($decision->lowConfidence());
        $step = $ctx->logger->run()->steps->last();
        $this->assertTrue($step->output['low_confidence']);
        $this->assertSame('ask_info', $step->output['route']);
        $this->assertSame('risk_assessment', $step->input['intent']);
    }

    public function test_confidence_exactly_at_the_threshold_is_accepted(): void
    {
        Http::fake(['llm.test/*' => Http::response($this->routerReply('regulation_query', 0.6))]);

        $decision = app(IntentRouter::class)->route($this->contextFor('¿recuperación?'));

        $this->assertSame(AgentRoute::RegulationQuery, $decision->route);
    }

    public function test_threshold_comes_from_configuration(): void
    {
        config(['agent.min_confidence' => 0.9]);
        Http::fake(['llm.test/*' => Http::response($this->routerReply('regulation_query', 0.85))]);

        $decision = app(IntentRouter::class)->route($this->contextFor('¿recuperación?'));

        $this->assertSame(AgentRoute::AskInfo, $decision->route);
    }

    public function test_previous_assistant_message_is_sent_as_context(): void
    {
        $conversation = Conversation::factory()->create();
        Message::factory()->assistant()->create([
            'conversation_id' => $conversation->id,
            'content' => '¿Cuántas faltas tienes?',
        ]);
        Http::fake(['llm.test/*' => Http::response($this->routerReply('risk_assessment'))]);

        app(IntentRouter::class)->route($this->contextFor('tengo 4', $conversation));

        Http::assertSent(fn (Request $r) => str_contains($r['messages'][1]['content'], '¿Cuántas faltas tienes?')
            && str_contains($r['messages'][1]['content'], 'tengo 4'));
    }

    public function test_without_previous_message_only_the_student_message_is_sent(): void
    {
        Http::fake(['llm.test/*' => Http::response($this->routerReply('out_of_scope'))]);

        app(IntentRouter::class)->route($this->contextFor('una película'));

        Http::assertSent(fn (Request $r) => ! str_contains($r['messages'][1]['content'], 'Último mensaje del asistente'));
    }

    public function test_invalid_llm_output_is_logged_and_propagated(): void
    {
        Http::fake(['llm.test/*' => Http::response($this->completion('{"intent":"cocinar"}'))]);
        $ctx = $this->contextFor('algo');

        try {
            app(IntentRouter::class)->route($ctx);
            $this->fail('Debió lanzar LlmInvalidOutputException');
        } catch (LlmInvalidOutputException) {
        }

        $step = $ctx->logger->run()->steps->first();
        $this->assertSame(StepStatus::Error, $step->status);
        $this->assertSame(1, AgentRun::count());
    }
}

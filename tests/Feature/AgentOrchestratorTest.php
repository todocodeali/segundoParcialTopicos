<?php

namespace Tests\Feature;

use App\Enums\AgentRoute;
use App\Enums\AgentRunStatus;
use App\Enums\ConversationStatus;
use App\Enums\MessageRole;
use App\Enums\StepStatus;
use App\Exceptions\ToolLimitExceeded;
use App\Models\AgentRun;
use App\Models\Conversation;
use App\Models\Prediction;
use App\Services\Agent\AgentContext;
use App\Services\Agent\AgentOrchestrator;
use App\Services\Agent\AgentReply;
use App\Services\Agent\IntentDecision;
use App\Services\Agent\Specialists\AskInfoFlow;
use App\Services\Agent\Specialists\OutOfScopeFlow;
use App\Services\Agent\Specialists\RegulationQueryFlow;
use App\Services\Agent\Specialists\RiskAssessmentFlow;
use App\Services\Agent\Specialists\Specialist;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\Concerns\FakesLlm;
use Tests\TestCase;

class AgentOrchestratorTest extends TestCase
{
    use FakesLlm, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->configureLlm();
    }

    private function ask(string $text, ?Conversation $conversation = null): array
    {
        $conversation ??= Conversation::factory()->create();
        $answer = app(AgentOrchestrator::class)->ask($conversation, $text);
        $run = AgentRun::where('response_message_id', $answer->id)->firstOrFail();

        return [$answer, $run->load('steps')];
    }

    /** Especialista falso: registra que fue llamado y ejecuta un callback opcional. */
    private function fakeFlow(string $class, ?callable $callback = null, string $reply = 'respuesta del especialista'): void
    {
        $this->app->bind($class, fn () => new class($callback, $reply) implements Specialist
        {
            public function __construct(private $callback, private string $reply) {}

            public function handle(AgentContext $ctx, IntentDecision $decision): AgentReply
            {
                if ($this->callback) {
                    ($this->callback)($ctx);
                }

                return new AgentReply($this->reply, $decision->route);
            }
        });
    }

    // ---- las cuatro intenciones ----

    public function test_out_of_scope_gets_the_fixed_answer_without_tools(): void
    {
        Http::fake(['llm.test/*' => Http::response($this->routerReply('out_of_scope', 0.97))]);

        [$answer, $run] = $this->ask('Recomiéndame una película para el fin de semana.');

        $this->assertSame(OutOfScopeFlow::MESSAGE, $answer->content);
        $this->assertSame(MessageRole::Assistant, $answer->role);
        $this->assertSame(AgentRoute::OutOfScope, $run->route);
        $this->assertSame(AgentRunStatus::Completed, $run->status);
        $this->assertSame(0, $run->tool_calls_count);
        $this->assertSame(0, Prediction::count());
        Http::assertSentCount(1); // solo el router
        $this->assertSame(
            ['validate_message', 'classify_intent', 'route_decision'],
            $run->steps->pluck('name')->all(),
        );
    }

    public function test_ask_info_intent_asks_for_clarification(): void
    {
        Http::fake(['llm.test/*' => Http::response($this->routerReply('ask_info', 0.9))]);

        [$answer, $run] = $this->ask('hola');

        $this->assertSame(AskInfoFlow::MESSAGE, $answer->content);
        $this->assertSame(AgentRoute::AskInfo, $run->route);
        $this->assertSame(AgentRunStatus::Completed, $run->status);
        Http::assertSentCount(1);
    }

    public function test_low_confidence_is_answered_with_a_clarification(): void
    {
        Http::fake(['llm.test/*' => Http::response($this->routerReply('risk_assessment', 0.4))]);
        $this->fakeFlow(RiskAssessmentFlow::class, fn () => $this->fail('No debe derivar al especialista de riesgo'));

        [$answer, $run] = $this->ask('no sé, algo de mis notas');

        $this->assertSame(AskInfoFlow::MESSAGE, $answer->content);
        $this->assertSame(AgentRoute::AskInfo, $run->route);
    }

    public function test_risk_assessment_is_dispatched_to_its_specialist(): void
    {
        Http::fake(['llm.test/*' => Http::response($this->routerReply('risk_assessment', 0.95))]);
        $called = false;
        $this->fakeFlow(RiskAssessmentFlow::class, function () use (&$called) {
            $called = true;
        }, 'resultado de riesgo');
        $this->fakeFlow(RegulationQueryFlow::class, fn () => $this->fail('Ruta equivocada'));

        [$answer, $run] = $this->ask('Saqué 12 y 13, ¿voy a aprobar?');

        $this->assertTrue($called);
        $this->assertSame('resultado de riesgo', $answer->content);
        $this->assertSame(AgentRoute::RiskAssessment, $run->route);
        $this->assertSame(AgentRunStatus::Completed, $run->status);
    }

    public function test_regulation_query_is_dispatched_to_its_specialist(): void
    {
        Http::fake(['llm.test/*' => Http::response($this->routerReply('regulation_query', 0.9))]);
        $called = false;
        $this->fakeFlow(RegulationQueryFlow::class, function () use (&$called) {
            $called = true;
        }, 'cita del reglamento');
        $this->fakeFlow(RiskAssessmentFlow::class, fn () => $this->fail('Ruta equivocada'));

        [$answer, $run] = $this->ask('¿Cuántas recuperaciones puedo dar en una materia?');

        $this->assertTrue($called);
        $this->assertSame('cita del reglamento', $answer->content);
        $this->assertSame(AgentRoute::RegulationQuery, $run->route);
    }

    public function test_specialist_can_change_the_final_route(): void
    {
        Http::fake(['llm.test/*' => Http::response($this->routerReply('risk_assessment', 0.95))]);
        $this->app->bind(RiskAssessmentFlow::class, fn () => new class implements Specialist
        {
            public function handle(AgentContext $ctx, IntentDecision $decision): AgentReply
            {
                return new AgentReply('¿Cuántas faltas tienes?', AgentRoute::AskInfo);
            }
        });

        [, $run] = $this->ask('¿Voy a aprobar?');

        $this->assertSame(AgentRoute::AskInfo, $run->route);
    }

    // ---- validación del mensaje ----

    public function test_empty_message_is_rejected_without_calling_the_llm(): void
    {
        Http::fake();

        foreach (['', '   ', "\n\t"] as $text) {
            [$answer, $run] = $this->ask($text);

            $this->assertSame(AgentOrchestrator::MSG_EMPTY, $answer->content);
            $this->assertSame(AgentRoute::AskInfo, $run->route);
            $this->assertSame(AgentRunStatus::Completed, $run->status);
            $this->assertSame(StepStatus::Error, $run->steps->first()->status);
        }

        Http::assertNothingSent();
    }

    public function test_message_over_1000_characters_is_rejected_but_exactly_1000_is_accepted(): void
    {
        Http::fake(['llm.test/*' => Http::response($this->routerReply('out_of_scope'))]);

        [$answer] = $this->ask(str_repeat('a', 1001));
        $this->assertStringContainsString('demasiado largo', $answer->content);
        Http::assertNothingSent();

        [$answer] = $this->ask(str_repeat('a', 1000));
        $this->assertSame(OutOfScopeFlow::MESSAGE, $answer->content);
        Http::assertSentCount(1);
    }

    public function test_multibyte_characters_count_as_one(): void
    {
        Http::fake(['llm.test/*' => Http::response($this->routerReply('out_of_scope'))]);

        // 1000 caracteres con tilde = 2000 bytes: igual debe pasar la validación.
        [$answer] = $this->ask(str_repeat('á', 1000));

        $this->assertSame(OutOfScopeFlow::MESSAGE, $answer->content);
    }

    // ---- fallas ----

    public function test_llm_down_gets_a_clear_answer_and_a_failed_run(): void
    {
        Http::fake(['llm.test/*' => Http::response(['error' => ['message' => 'caído']], 503)]);

        [$answer, $run] = $this->ask('¿Cuántas faltas puedo tener?');

        $this->assertSame(AgentOrchestrator::MSG_LLM_DOWN, $answer->content);
        $this->assertSame(AgentRunStatus::Failed, $run->status);
        $this->assertStringContainsString('503', $run->error_message);
        $this->assertNull($run->route);
        $this->assertSame($answer->id, $run->response_message_id);
        $this->assertNotNull($run->finished_at);
        $this->assertSame(StepStatus::Error, $run->steps->last()->status);
    }

    public function test_invalid_router_json_fails_the_run_cleanly(): void
    {
        Http::fake(['llm.test/*' => Http::response($this->completion('esto no es json'))]);

        [$answer, $run] = $this->ask('hola');

        $this->assertSame(AgentOrchestrator::MSG_LLM_DOWN, $answer->content);
        $this->assertSame(AgentRunStatus::Failed, $run->status);
        Http::assertSentCount(2); // intento + el único reintento
    }

    public function test_missing_llm_configuration_gets_a_specific_message(): void
    {
        Http::fake();
        config(['llm.api_keys' => []]);

        [$answer, $run] = $this->ask('hola');

        $this->assertSame(AgentOrchestrator::MSG_LLM_NOT_CONFIGURED, $answer->content);
        $this->assertSame(AgentRunStatus::Failed, $run->status);
        Http::assertNothingSent();
    }

    public function test_tool_limit_ends_the_run_as_limit_reached(): void
    {
        Http::fake(['llm.test/*' => Http::response($this->routerReply('risk_assessment', 0.95))]);
        $this->fakeFlow(RiskAssessmentFlow::class, function (AgentContext $ctx) {
            for ($i = 0; $i < 10; $i++) {
                $ctx->limits->consume();
            }
        });

        [$answer, $run] = $this->ask('¿Voy a aprobar?');

        $this->assertSame(AgentRunStatus::LimitReached, $run->status);
        $this->assertSame(3, $run->tool_calls_count);
        $this->assertStringContainsString('máximo 3', $answer->content);
        $this->assertSame(AgentRoute::RiskAssessment, $run->route);
        $this->assertNotNull($run->error_message);
    }

    public function test_tool_limit_follows_the_configuration(): void
    {
        config(['agent.max_tool_calls' => 1]);
        Http::fake(['llm.test/*' => Http::response($this->routerReply('risk_assessment', 0.95))]);
        $this->fakeFlow(RiskAssessmentFlow::class, function (AgentContext $ctx) {
            $ctx->limits->consume();
            $ctx->limits->consume();
        });

        [, $run] = $this->ask('¿Voy a aprobar?');

        $this->assertSame(AgentRunStatus::LimitReached, $run->status);
        $this->assertSame(1, $run->tool_calls_count);
    }

    public function test_unexpected_exception_does_not_leak_to_the_user(): void
    {
        Http::fake(['llm.test/*' => Http::response($this->routerReply('regulation_query', 0.95))]);
        $this->fakeFlow(RegulationQueryFlow::class, fn () => throw new RuntimeException('SQLSTATE[HY000] contraseña=secreta'));

        [$answer, $run] = $this->ask('¿Cuántas recuperaciones hay?');

        $this->assertSame(AgentOrchestrator::MSG_UNEXPECTED, $answer->content);
        $this->assertStringNotContainsString('SQLSTATE', $answer->content);
        $this->assertSame(AgentRunStatus::Failed, $run->status);
        $this->assertStringContainsString('SQLSTATE', $run->error_message);
    }

    public function test_run_never_stores_the_api_key(): void
    {
        Http::fake(['llm.test/*' => Http::response(['error' => ['message' => 'Invalid API Key clave-secreta-123']], 401)]);

        [, $run] = $this->ask('hola');

        $stored = json_encode([$run->steps->toArray(), $run->error_message]);
        // El mensaje del proveedor puede citar la clave: la regla es que nuestro código no la agrega.
        $this->assertStringNotContainsString('Bearer', $stored);
    }

    // ---- conversación ----

    public function test_saves_both_messages_sets_the_title_and_links_the_run(): void
    {
        Http::fake(['llm.test/*' => Http::response($this->routerReply('out_of_scope'))]);
        $conversation = Conversation::factory()->create(['title' => null]);

        [$answer, $run] = $this->ask('Recomiéndame una película para el fin de semana.', $conversation);

        $messages = $conversation->fresh()->messages;
        $this->assertSame(['user', 'assistant'], $messages->map(fn ($m) => $m->role->value)->all());
        $this->assertSame('Recomiéndame una película para el fin de semana.', $conversation->fresh()->title);
        $this->assertSame($messages[0]->id, $run->message_id);
        $this->assertSame($answer->id, $run->response_message_id);
        $this->assertSame(ConversationStatus::Active, $conversation->fresh()->status);
    }

    public function test_existing_title_is_kept_and_long_titles_are_shortened(): void
    {
        Http::fake(['llm.test/*' => Http::response($this->routerReply('out_of_scope'))]);

        $kept = Conversation::factory()->create(['title' => 'Mi título']);
        $this->ask('hola', $kept);
        $this->assertSame('Mi título', $kept->fresh()->title);

        $long = Conversation::factory()->create(['title' => null]);
        $this->ask(str_repeat('palabra ', 40), $long);
        $this->assertLessThanOrEqual(63, mb_strlen($long->fresh()->title));
    }

    public function test_tokens_are_added_up_in_the_run(): void
    {
        Http::fake(['llm.test/*' => Http::response($this->routerReply('out_of_scope'))]);

        [, $run] = $this->ask('una película');

        $this->assertSame(52, $run->total_tokens); // 40 + 12 del router
    }

    public function test_each_message_creates_its_own_run(): void
    {
        Http::fake(['llm.test/*' => Http::response($this->routerReply('out_of_scope'))]);
        $conversation = Conversation::factory()->create();

        $this->ask('uno', $conversation);
        $this->ask('dos', $conversation);

        $this->assertSame(2, AgentRun::where('conversation_id', $conversation->id)->count());
        $this->assertSame(4, $conversation->messages()->count());
    }
}

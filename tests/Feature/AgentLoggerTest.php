<?php

namespace Tests\Feature;

use App\Enums\AgentRoute;
use App\Enums\AgentRunStatus;
use App\Enums\StepPattern;
use App\Enums\StepStatus;
use App\Enums\StepType;
use App\Exceptions\LlmRequestException;
use App\Models\Message;
use App\Models\Prediction;
use App\Services\Agent\AgentLogger;
use App\Services\Llm\LlmResult;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

class AgentLoggerTest extends TestCase
{
    use RefreshDatabase;

    private function startedLogger(): AgentLogger
    {
        config(['llm.provider' => 'groq', 'llm.model' => 'modelo-de-prueba']);
        $logger = new AgentLogger;
        $logger->start(Message::factory()->create());

        return $logger;
    }

    public function test_start_opens_a_running_run_with_provider_and_model(): void
    {
        $logger = $this->startedLogger();
        $run = $logger->run()->fresh();

        $this->assertSame(AgentRunStatus::Running, $run->status);
        $this->assertSame('groq', $run->llm_provider);
        $this->assertSame('modelo-de-prueba', $run->llm_model);
        $this->assertNotNull($run->started_at);
        $this->assertNull($run->finished_at);
    }

    public function test_using_the_logger_before_start_fails_clearly(): void
    {
        $this->expectException(RuntimeException::class);
        (new AgentLogger)->setRoute(AgentRoute::AskInfo);
    }

    public function test_steps_are_numbered_in_order(): void
    {
        $logger = $this->startedLogger();

        $logger->record(StepPattern::Router, StepType::Decision, 'a');
        $logger->record(StepPattern::Router, StepType::Decision, 'b');
        $logger->record(StepPattern::Validation, StepType::Validation, 'c');

        $steps = $logger->run()->steps;
        $this->assertSame([1, 2, 3], $steps->pluck('step_no')->all());
        $this->assertSame(['a', 'b', 'c'], $steps->pluck('name')->all());
    }

    public function test_llm_step_records_output_tokens_and_duration(): void
    {
        $logger = $this->startedLogger();

        $result = $logger->llm(StepPattern::Router, 'classify_intent', ['message' => 'hola'],
            fn () => new LlmResult('{"intent":"ask_info"}', ['intent' => 'ask_info'], 30, 8, 120, 1));

        $this->assertSame('ask_info', $result->data['intent']);
        $step = $logger->run()->steps->first();
        $this->assertSame(StepType::LlmCall, $step->type);
        $this->assertSame(['intent' => 'ask_info'], $step->output);
        $this->assertSame(30, $step->tokens_in);
        $this->assertSame(8, $step->tokens_out);
        $this->assertSame(120, $step->duration_ms);
    }

    public function test_failed_llm_call_is_logged_as_error_and_rethrown(): void
    {
        $logger = $this->startedLogger();

        try {
            $logger->llm(StepPattern::PromptChaining, 'extract_features', [], fn () => throw new LlmRequestException('HTTP 503', 15, 0));
            $this->fail('Debió relanzar la excepción');
        } catch (LlmRequestException) {
        }

        $step = $logger->run()->steps->first();
        $this->assertSame(StepStatus::Error, $step->status);
        $this->assertSame('HTTP 503', $step->error_message);
        $this->assertSame(15, $step->tokens_in);
    }

    public function test_tool_step_links_the_prediction_it_produced(): void
    {
        $logger = $this->startedLogger();
        $prediction = Prediction::factory()->create();

        $output = $logger->tool('predict_risk', ['grade_1' => 12], fn () => ['label' => 'pass', 'prediction_id' => $prediction->id]);

        $this->assertSame('pass', $output['label']);
        $step = $logger->run()->steps->first();
        $this->assertSame(StepPattern::ToolUse, $step->pattern);
        $this->assertSame(StepType::ToolCall, $step->type);
        $this->assertSame($prediction->id, $step->prediction_id);
    }

    public function test_failed_tool_is_logged_as_error_and_rethrown(): void
    {
        $logger = $this->startedLogger();

        $this->expectException(RuntimeException::class);
        try {
            $logger->tool('predict_risk', [], fn () => throw new RuntimeException('Servicio no disponible'));
        } finally {
            $step = $logger->run()->steps->first();
            $this->assertSame(StepStatus::Error, $step->status);
            $this->assertSame('Servicio no disponible', $step->error_message);
        }
    }

    public function test_api_keys_and_tokens_are_never_stored(): void
    {
        $logger = $this->startedLogger();

        $logger->record(StepPattern::ToolUse, StepType::ToolCall, 'predict_risk', [
            'headers' => ['Authorization' => 'Bearer secreto', 'Accept' => 'application/json'],
            'api_key' => 'gsk_abc',
            'nested' => ['LLM_API_KEY' => 'gsk_def', 'grade_1' => 12],
        ], ['token' => 'otro-secreto', 'label' => 'pass']);

        $step = $logger->run()->steps->first();
        $stored = json_encode([$step->input, $step->output]);

        foreach (['secreto', 'gsk_abc', 'gsk_def', 'otro-secreto'] as $secret) {
            $this->assertStringNotContainsString($secret, $stored);
        }
        $this->assertSame(12, $step->input['nested']['grade_1']);
        $this->assertSame('application/json', $step->input['headers']['Accept']);
        $this->assertSame('pass', $step->output['label']);
    }

    public function test_tokens_in_and_out_are_not_mistaken_for_secrets(): void
    {
        $logger = $this->startedLogger();

        $logger->record(StepPattern::Router, StepType::Decision, 'x', ['tokens_in' => 30]);

        $this->assertSame(30, $logger->run()->steps->first()->input['tokens_in']);
    }

    public function test_finish_closes_the_run_with_totals(): void
    {
        $logger = $this->startedLogger();
        $logger->llm(StepPattern::Router, 'classify_intent', [], fn () => new LlmResult('{}', [], 30, 8, 10, 1));
        $logger->llm(StepPattern::PromptChaining, 'write_answer', [], fn () => new LlmResult('texto', null, 100, 50, 10, 1));
        $logger->setRoute(AgentRoute::RiskAssessment);
        $response = Message::factory()->assistant()->create(['conversation_id' => $logger->run()->conversation_id]);

        $run = $logger->finish(AgentRunStatus::Completed, $response, toolCalls: 2)->fresh();

        $this->assertSame(AgentRunStatus::Completed, $run->status);
        $this->assertSame(AgentRoute::RiskAssessment, $run->route);
        $this->assertSame(188, $run->total_tokens);
        $this->assertSame(2, $run->tool_calls_count);
        $this->assertSame($response->id, $run->response_message_id);
        $this->assertNotNull($run->finished_at);
    }

    public function test_finish_can_record_failure_and_limit_reached(): void
    {
        $logger = $this->startedLogger();

        $run = $logger->finish(AgentRunStatus::LimitReached, error: 'Límite de herramientas', toolCalls: 3)->fresh();

        $this->assertSame(AgentRunStatus::LimitReached, $run->status);
        $this->assertSame('Límite de herramientas', $run->error_message);
        $this->assertNull($run->total_tokens);
    }
}

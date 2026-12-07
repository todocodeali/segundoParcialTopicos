<?php

namespace Tests\Feature;

use App\Exceptions\PredictionServiceException;
use App\Exceptions\ToolLimitExceeded;
use App\Models\Message;
use App\Models\Prediction;
use App\Services\Agent\AgentContext;
use App\Services\Agent\AgentLimits;
use App\Services\Agent\AgentLogger;
use App\Services\Agent\Tools\PredictRiskTool;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PredictRiskToolTest extends TestCase
{
    use RefreshDatabase;

    private const FEATURES = ['study_time' => 2, 'failures' => 0, 'absences' => 4, 'grade_1' => 12.0, 'grade_2' => 13.0];

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'prediction.url' => 'http://predict.test/api/v1/predict',
            'prediction.token' => 'test-token',
            'prediction.timeout' => 5,
            'llm.provider' => 'groq',
            'llm.model' => 'm',
        ]);
    }

    private function ok(array $overrides = []): array
    {
        return $overrides + ['label' => 'pass', 'probability' => 0.9, 'model_version' => '1.0.1', 'prediction_id' => 7];
    }

    public function test_posts_the_variables_with_the_bearer_token_as_json(): void
    {
        Http::fake(['predict.test/*' => Http::response($this->ok())]);

        (new PredictRiskTool)->run(self::FEATURES, 5, 9);

        Http::assertSent(fn (Request $r) => $r->method() === 'POST'
            && $r->url() === 'http://predict.test/api/v1/predict'
            && $r->hasHeader('Authorization', 'Bearer test-token')
            && $r->hasHeader('Accept', 'application/json')
            && $r->isJson()
            && $r['study_time'] === 2 && $r['grade_2'] == 13
            && $r['student_id'] === 5 && $r['agent_run_id'] === 9);
    }

    public function test_omits_student_and_run_when_they_are_unknown(): void
    {
        Http::fake(['predict.test/*' => Http::response($this->ok())]);

        (new PredictRiskTool)->run(self::FEATURES);

        Http::assertSent(fn (Request $r) => ! array_key_exists('student_id', $r->data()) && ! array_key_exists('agent_run_id', $r->data()));
    }

    public function test_returns_the_service_result(): void
    {
        Http::fake(['predict.test/*' => Http::response($this->ok(['label' => 'fail', 'probability' => '0.8123', 'prediction_id' => 42]))]);

        $result = (new PredictRiskTool)->run(self::FEATURES);

        $this->assertSame(['label' => 'fail', 'probability' => 0.8123, 'model_version' => '1.0.1', 'prediction_id' => 42], $result);
    }

    public function test_service_errors_become_prediction_service_exceptions(): void
    {
        $cases = [
            [503, ['message' => 'Servicio de predicción no disponible (falla forzada).'], '503'],
            [401, ['message' => 'Token de predicción inválido o ausente.'], '401'],
            [422, ['message' => 'dato inválido'], '422'],
            [500, [], '500'],
        ];

        // Un solo fake con una respuesta por caso (un segundo Http::fake no reemplaza al primero).
        $sequence = Http::sequence();
        foreach ($cases as [$status, $body]) {
            $sequence->push($body, $status);
        }
        Http::fake(['predict.test/*' => $sequence]);

        foreach ($cases as [$status, , $expected]) {
            try {
                (new PredictRiskTool)->run(self::FEATURES);
                $this->fail("Debió fallar con HTTP {$status}");
            } catch (PredictionServiceException $e) {
                $this->assertStringContainsString($expected, $e->getMessage());
                $this->assertStringNotContainsString('test-token', $e->getMessage());
            }
        }
    }

    public function test_connection_failure_becomes_a_prediction_service_exception(): void
    {
        Http::fake(['predict.test/*' => fn () => throw new ConnectionException('Connection refused')]);

        $this->expectException(PredictionServiceException::class);
        $this->expectExceptionMessage('No se pudo conectar');
        (new PredictRiskTool)->run(self::FEATURES);
    }

    public function test_malformed_responses_are_rejected_instead_of_trusted(): void
    {
        foreach ([[], ['label' => 'quizás', 'probability' => 0.5], ['label' => 'pass'], ['label' => 'pass', 'probability' => 'alta']] as $body) {
            Http::fake(['predict.test/*' => Http::response($body)]);

            try {
                (new PredictRiskTool)->run(self::FEATURES);
                $this->fail('Debió rechazar la respuesta: '.json_encode($body));
            } catch (PredictionServiceException $e) {
                $this->assertStringContainsString('formato inesperado', $e->getMessage());
            }
        }
    }

    private function context(AgentLimits $limits): AgentContext
    {
        $message = Message::factory()->create();
        $logger = new AgentLogger;
        $logger->start($message);

        return new AgentContext($message, $message->conversation, $logger, $limits);
    }

    public function test_call_logs_the_tool_step_linked_to_the_prediction_and_spends_a_call(): void
    {
        $prediction = Prediction::factory()->create();
        Http::fake(['predict.test/*' => Http::response($this->ok(['prediction_id' => $prediction->id]))]);
        $ctx = $this->context(new AgentLimits(3));

        $result = (new PredictRiskTool)->call($ctx, self::FEATURES);

        $this->assertSame($prediction->id, $result['prediction_id']);
        $this->assertSame(1, $ctx->limits->count());
        $step = $ctx->logger->run()->steps->first();
        $this->assertSame('predict_risk', $step->name);
        $this->assertSame($prediction->id, $step->prediction_id);
        $this->assertStringNotContainsString('test-token', json_encode($step->toArray()));
    }

    public function test_call_logs_the_failure_as_an_error_step(): void
    {
        Http::fake(['predict.test/*' => Http::response([], 503)]);
        $ctx = $this->context(new AgentLimits(3));

        try {
            (new PredictRiskTool)->call($ctx, self::FEATURES);
            $this->fail('Debió fallar');
        } catch (PredictionServiceException) {
        }

        $this->assertSame('error', $ctx->logger->run()->steps->first()->status->value);
        $this->assertSame(1, $ctx->limits->count());
    }

    public function test_call_does_not_request_anything_past_the_limit(): void
    {
        Http::fake();

        $this->expectException(ToolLimitExceeded::class);
        try {
            (new PredictRiskTool)->call($this->context(new AgentLimits(0)), self::FEATURES);
        } finally {
            Http::assertNothingSent();
        }
    }
}

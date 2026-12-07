<?php

namespace Tests\Feature;

use App\Exceptions\LlmConfigurationException;
use App\Exceptions\LlmInvalidOutputException;
use App\Exceptions\LlmRequestException;
use App\Services\Llm\LlmClient;
use App\Services\Llm\Prompts;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class LlmClientTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config([
            'llm.provider' => 'groq',
            'llm.base_url' => 'https://llm.test/v1',
            'llm.model' => 'modelo-de-prueba',
            'llm.api_keys' => ['clave-secreta-123'],
            'llm.key_cooldown_default' => 60,
            'llm.key_cooldown_max' => 86400,
            'llm.timeout' => 5,
            'llm.retry_delay_ms' => 0,
        ]);
    }

    private function completion(string $content, int $in = 10, int $out = 5): array
    {
        return [
            'choices' => [['message' => ['role' => 'assistant', 'content' => $content]]],
            'usage' => ['prompt_tokens' => $in, 'completion_tokens' => $out],
        ];
    }

    public function test_text_returns_content_and_token_counts(): void
    {
        Http::fake(['llm.test/*' => Http::response($this->completion('Hola, soy el asistente.', 20, 7))]);

        $result = app(LlmClient::class)->text('sistema', 'usuario');

        $this->assertSame('Hola, soy el asistente.', $result->content);
        $this->assertNull($result->data);
        $this->assertSame(20, $result->tokensIn);
        $this->assertSame(7, $result->tokensOut);
        $this->assertSame(1, $result->attempts);
    }

    public function test_request_uses_configured_url_model_and_bearer_token(): void
    {
        Http::fake(['llm.test/*' => Http::response($this->completion('ok'))]);

        app(LlmClient::class)->text('sistema', 'usuario');

        Http::assertSent(function (Request $request) {
            return $request->url() === 'https://llm.test/v1/chat/completions'
                && $request->hasHeader('Authorization', 'Bearer clave-secreta-123')
                && $request['model'] === 'modelo-de-prueba'
                && $request['messages'][0] === ['role' => 'system', 'content' => 'sistema']
                && $request['messages'][1] === ['role' => 'user', 'content' => 'usuario'];
        });
    }

    public function test_json_parses_and_validates_the_output(): void
    {
        Http::fake(['llm.test/*' => Http::response($this->completion('{"intent":"risk_assessment","confidence":0.9,"reason":"da sus notas"}'))]);

        $result = app(LlmClient::class)->json(Prompts::routerSystem(), 'Saqué 12 y 13, ¿apruebo?', Prompts::routerSchema());

        $this->assertSame('risk_assessment', $result->data['intent']);
        Http::assertSent(fn (Request $r) => ($r['response_format']['type'] ?? null) === 'json_object'
            && str_contains($r['messages'][0]['content'], 'JSON'));
    }

    public function test_json_inside_a_markdown_fence_is_accepted(): void
    {
        $fenced = "Claro:\n```json\n{\"query\": \"recuperación or materia\"}\n```";
        Http::fake(['llm.test/*' => Http::response($this->completion($fenced))]);

        $result = app(LlmClient::class)->json('s', 'u', Prompts::querySchema());

        $this->assertSame('recuperación or materia', $result->data['query']);
    }

    public function test_invalid_json_is_retried_once_and_tokens_are_summed(): void
    {
        Http::fake(['llm.test/*' => Http::sequence()
            ->push($this->completion('no es json', 10, 3))
            ->push($this->completion('{"query": "asistencia or faltas"}', 12, 4)),
        ]);

        $result = app(LlmClient::class)->json('s', 'u', Prompts::querySchema());

        $this->assertSame('asistencia or faltas', $result->data['query']);
        $this->assertSame(22, $result->tokensIn);
        $this->assertSame(7, $result->tokensOut);
        Http::assertSentCount(2);
        // El reintento le explica al modelo qué falló.
        Http::assertSent(fn (Request $r) => str_contains($r['messages'][1]['content'], 'no fue válida'));
    }

    public function test_schema_violation_counts_as_invalid_and_is_retried(): void
    {
        Http::fake(['llm.test/*' => Http::sequence()
            ->push($this->completion('{"intent":"cocinar","confidence":0.9,"reason":"x"}'))
            ->push($this->completion('{"intent":"out_of_scope","confidence":0.95,"reason":"no es académico"}')),
        ]);

        $result = app(LlmClient::class)->json('s', 'u', Prompts::routerSchema());

        $this->assertSame('out_of_scope', $result->data['intent']);
        Http::assertSentCount(2);
    }

    public function test_json_fails_after_the_single_retry(): void
    {
        Http::fake(['llm.test/*' => Http::response($this->completion('{"intent":"cocinar"}', 10, 2))]);

        try {
            app(LlmClient::class)->json('s', 'u', Prompts::routerSchema());
            $this->fail('Debió lanzar LlmInvalidOutputException');
        } catch (LlmInvalidOutputException $e) {
            $this->assertSame(20, $e->tokensIn);
            $this->assertSame(4, $e->tokensOut);
        }

        Http::assertSentCount(2);
    }

    public function test_server_error_is_retried_once(): void
    {
        Http::fake(['llm.test/*' => Http::sequence()
            ->push(['error' => ['message' => 'sobrecargado']], 503)
            ->push($this->completion('listo')),
        ]);

        $result = app(LlmClient::class)->text('s', 'u');

        $this->assertSame('listo', $result->content);
        $this->assertSame(2, $result->attempts);
    }

    public function test_rate_limit_is_retried(): void
    {
        Http::fake(['llm.test/*' => Http::sequence()->push([], 429)->push($this->completion('listo'))]);

        $this->assertSame('listo', app(LlmClient::class)->text('s', 'u')->content);
    }

    public function test_connection_failure_is_retried_then_reported(): void
    {
        $calls = 0;
        Http::fake(function () use (&$calls) {
            $calls++;
            throw new ConnectionException('cURL error 28: Operation timed out');
        });

        $this->expectException(LlmRequestException::class);
        $this->expectExceptionMessage('timeout o red');

        try {
            app(LlmClient::class)->text('s', 'u');
        } finally {
            $this->assertSame(2, $calls);
        }
    }

    public function test_client_errors_are_not_retried_and_do_not_leak_the_key(): void
    {
        Http::fake(['llm.test/*' => Http::response(['error' => ['message' => 'Invalid API Key']], 401)]);

        try {
            app(LlmClient::class)->text('s', 'u');
            $this->fail('Debió lanzar LlmRequestException');
        } catch (LlmRequestException $e) {
            $this->assertStringContainsString('401', $e->getMessage());
            $this->assertStringNotContainsString('clave-secreta-123', $e->getMessage());
        }

        Http::assertSentCount(1);
    }

    public function test_empty_content_is_an_error(): void
    {
        Http::fake(['llm.test/*' => Http::response(['choices' => [['message' => ['content' => '']]]])]);

        $this->expectException(LlmRequestException::class);
        app(LlmClient::class)->text('s', 'u');
    }

    // ---- Rotación de varias claves (LLM_API_KEYS) ----

    private function useKeys(string ...$keys): void
    {
        config(['llm.api_keys' => $keys]);
    }

    private function usedKeys(): array
    {
        return Http::recorded()->map(fn (array $pair) => $pair[0]->header('Authorization')[0] ?? null)->values()->all();
    }

    public function test_first_key_is_used_while_it_works(): void
    {
        $this->useKeys('clave-1', 'clave-2', 'clave-3');
        Http::fake(['llm.test/*' => Http::response($this->completion('ok'))]);

        app(LlmClient::class)->text('s', 'u');
        app(LlmClient::class)->text('s', 'u');

        $this->assertSame(['Bearer clave-1', 'Bearer clave-1'], $this->usedKeys());
    }

    public function test_exhausted_key_passes_to_the_next_one_in_the_same_request(): void
    {
        $this->useKeys('clave-1', 'clave-2');
        Http::fake(['llm.test/*' => Http::sequence()
            ->push(['error' => ['message' => 'Rate limit reached for tokens per day']], 429, ['Retry-After' => '30'])
            ->push($this->completion('respondió la segunda', 11, 6)),
        ]);

        $result = app(LlmClient::class)->text('s', 'u');

        $this->assertSame('respondió la segunda', $result->content);
        $this->assertSame(11, $result->tokensIn);
        $this->assertSame(['Bearer clave-1', 'Bearer clave-2'], $this->usedKeys());
    }

    public function test_exhausted_key_stays_in_cooldown_for_later_requests(): void
    {
        $this->useKeys('clave-1', 'clave-2');
        Http::fake(['llm.test/*' => Http::sequence()
            ->push([], 429, ['Retry-After' => '30'])
            ->push($this->completion('uno'))
            ->push($this->completion('dos')),
        ]);

        app(LlmClient::class)->text('s', 'u');
        app(LlmClient::class)->text('s', 'u');

        // La segunda solicitud ya no prueba la clave 1.
        $this->assertSame(['Bearer clave-1', 'Bearer clave-2', 'Bearer clave-2'], $this->usedKeys());
    }

    public function test_cooldown_ends_and_the_first_key_is_used_again(): void
    {
        $this->useKeys('clave-1', 'clave-2');
        Http::fake(['llm.test/*' => Http::sequence()
            ->push([], 429, ['Retry-After' => '30'])
            ->push($this->completion('uno'))
            ->push($this->completion('dos')),
        ]);

        app(LlmClient::class)->text('s', 'u');
        $this->travel(31)->seconds();
        app(LlmClient::class)->text('s', 'u');

        $this->assertSame(['Bearer clave-1', 'Bearer clave-2', 'Bearer clave-1'], $this->usedKeys());
    }

    public function test_cooldown_without_retry_after_uses_the_default(): void
    {
        $this->useKeys('clave-1', 'clave-2');
        config(['llm.key_cooldown_default' => 120]);
        Http::fake(['llm.test/*' => Http::sequence()->push([], 429)->push($this->completion('uno'))->push($this->completion('dos'))]);

        app(LlmClient::class)->text('s', 'u');
        $this->travel(100)->seconds();
        app(LlmClient::class)->text('s', 'u');

        $this->assertSame(['Bearer clave-1', 'Bearer clave-2', 'Bearer clave-2'], $this->usedKeys());
    }

    public function test_rejected_key_is_skipped(): void
    {
        $this->useKeys('clave-mala', 'clave-buena');
        Http::fake(['llm.test/*' => Http::sequence()
            ->push(['error' => ['message' => 'Invalid API Key']], 401)
            ->push($this->completion('ok')),
        ]);

        $this->assertSame('ok', app(LlmClient::class)->text('s', 'u')->content);
        $this->assertSame(['Bearer clave-mala', 'Bearer clave-buena'], $this->usedKeys());
    }

    public function test_rotation_works_for_json_calls_too(): void
    {
        $this->useKeys('clave-1', 'clave-2');
        Http::fake(['llm.test/*' => Http::sequence()
            ->push([], 429)
            ->push($this->completion('{"query": "tutoría or riesgo"}')),
        ]);

        $result = app(LlmClient::class)->json('s', 'u', Prompts::querySchema());

        $this->assertSame('tutoría or riesgo', $result->data['query']);
    }

    public function test_all_keys_exhausted_fails_clearly_and_mentions_recovery_time(): void
    {
        $this->useKeys('clave-1', 'clave-2', 'clave-3');
        Http::fake(['llm.test/*' => Http::response(['error' => ['message' => 'limit']], 429, ['Retry-After' => '45'])]);

        try {
            app(LlmClient::class)->text('s', 'u');
            $this->fail('Debió lanzar LlmRequestException');
        } catch (LlmRequestException $e) {
            $this->assertStringContainsString('(3)', $e->getMessage());
            $this->assertStringContainsString('agotadas', $e->getMessage());
            $this->assertStringContainsString('vuelve en unos', $e->getMessage());
            foreach (['clave-1', 'clave-2', 'clave-3'] as $key) {
                $this->assertStringNotContainsString($key, $e->getMessage());
            }
        }

        // Cada clave se probó una vez (la última, con su reintento).
        $this->assertCount(4, $this->usedKeys());
    }

    public function test_when_every_key_is_resting_no_request_is_made(): void
    {
        $this->useKeys('clave-1', 'clave-2');
        Http::fake(['llm.test/*' => Http::response([], 429, ['Retry-After' => '45'])]);

        try {
            app(LlmClient::class)->text('s', 'u');
        } catch (LlmRequestException) {
        }
        $sentBefore = count($this->usedKeys());

        try {
            app(LlmClient::class)->text('s', 'u');
            $this->fail('Debió lanzar LlmRequestException');
        } catch (LlmRequestException $e) {
            $this->assertStringContainsString('en descanso', $e->getMessage());
        }

        $this->assertCount($sentBefore, $this->usedKeys(), 'No debe hacer peticiones si todas las claves descansan.');
    }

    public function test_provider_errors_do_not_burn_keys(): void
    {
        $this->useKeys('clave-1', 'clave-2');
        Http::fake(['llm.test/*' => Http::sequence()
            ->push(['error' => ['message' => 'caído']], 503)
            ->push(['error' => ['message' => 'caído']], 503)
            ->push($this->completion('ok')),
        ]);

        try {
            app(LlmClient::class)->text('s', 'u');
        } catch (LlmRequestException) {
        }

        // Un 5xx es del proveedor, no de la clave: ninguna queda en descanso.
        app(LlmClient::class)->text('s', 'u');
        $this->assertSame(['Bearer clave-1', 'Bearer clave-1', 'Bearer clave-1'], $this->usedKeys());
    }

    public function test_keys_are_parsed_from_the_environment(): void
    {
        $_SERVER['LLM_API_KEYS'] = ' k1 , k2,,k3 ';
        $_SERVER['LLM_API_KEY'] = 'k2';

        try {
            $config = require config_path('llm.php');
        } finally {
            unset($_SERVER['LLM_API_KEYS'], $_SERVER['LLM_API_KEY']);
        }

        $this->assertSame(['k1', 'k2', 'k3'], $config['api_keys']);
    }

    public function test_missing_configuration_fails_before_any_request(): void
    {
        Http::fake();
        config(['llm.api_keys' => [], 'llm.model' => '']);

        try {
            app(LlmClient::class)->text('s', 'u');
            $this->fail('Debió lanzar LlmConfigurationException');
        } catch (LlmConfigurationException $e) {
            $this->assertStringContainsString('LLM_API_KEY', $e->getMessage());
            $this->assertStringContainsString('LLM_MODEL', $e->getMessage());
        }

        Http::assertNothingSent();
    }
}

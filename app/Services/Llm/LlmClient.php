<?php

namespace App\Services\Llm;

use App\Exceptions\LlmConfigurationException;
use App\Exceptions\LlmInvalidOutputException;
use App\Exceptions\LlmRequestException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Cliente LLM hecho a mano con el cliente Http de Laravel (sin SDK).
 *
 *  - text():  respuesta en texto libre.
 *  - json():  respuesta en JSON validada con el Validator de Laravel.
 *
 * Reintentos: una vez ante fallo de transporte (timeout, 5xx) y una vez ante JSON inválido.
 * Los tokens se suman entre intentos.
 *
 * Varias claves (LLM_API_KEYS): se usan en orden. Si una responde 429 (límite agotado) o
 * 401/403 (rechazada), queda en descanso en la caché y la misma solicitud pasa a la siguiente.
 * Las claves nunca se registran ni aparecen en mensajes de error ni en logs.
 */
class LlmClient
{
    private const MAX_TRANSPORT_ATTEMPTS = 2;

    private const MAX_JSON_ATTEMPTS = 2;

    /** Descanso de una clave rechazada (401/403): no se arregla sola en segundos. */
    private const REJECTED_KEY_COOLDOWN = 3600;

    public function text(string $system, string $user, ?float $temperature = null): LlmResult
    {
        $start = hrtime(true);
        $reply = $this->chat($system, $user, false, $temperature ?? (float) config('llm.temperature'));

        return new LlmResult($reply['content'], null, $reply['in'], $reply['out'], $this->elapsedMs($start), $reply['attempts']);
    }

    /**
     * @param  array<string, mixed>  $schemaHint  reglas del Validator de Laravel para el objeto JSON esperado
     *
     * @throws LlmInvalidOutputException si tras el reintento el JSON sigue siendo inválido
     */
    public function json(string $system, string $user, array $schemaHint): LlmResult
    {
        $start = hrtime(true);
        $tokensIn = $tokensOut = $attempts = 0;
        $lastError = '';

        for ($try = 1; $try <= self::MAX_JSON_ATTEMPTS; $try++) {
            $prompt = $try === 1
                ? $user
                : $user."\n\nTu respuesta anterior no fue válida ({$lastError}). Responde de nuevo SOLO con el objeto JSON pedido.";

            try {
                $reply = $this->chat($system."\n\nResponde únicamente con un objeto JSON válido, sin texto adicional.", $prompt, true, 0.0);
            } catch (LlmRequestException $e) {
                // Conserva los tokens de intentos anteriores al propagar el fallo de transporte.
                throw new LlmRequestException($e->getMessage(), $tokensIn + $e->tokensIn, $tokensOut + $e->tokensOut, $e->getPrevious());
            }

            $tokensIn += $reply['in'];
            $tokensOut += $reply['out'];
            $attempts += $reply['attempts'];

            try {
                $data = $this->decode($reply['content']);
                Validator::make($data, $schemaHint)->validate();

                return new LlmResult($reply['content'], $data, $tokensIn, $tokensOut, $this->elapsedMs($start), $attempts);
            } catch (ValidationException $e) {
                $lastError = 'JSON fuera de formato: '.implode(' ', $e->validator->errors()->all());
            } catch (\JsonException $e) {
                $lastError = 'no es JSON válido';
            }
        }

        throw new LlmInvalidOutputException("El LLM no devolvió un JSON válido tras reintentar ({$lastError}).", $tokensIn, $tokensOut);
    }

    /**
     * Una llamada a /chat/completions: prueba las claves disponibles en orden.
     *
     * @return array{content: string, in: int, out: int, attempts: int}
     */
    private function chat(string $system, string $user, bool $jsonMode, float $temperature): array
    {
        $this->assertConfigured();

        $payload = [
            'model' => config('llm.model'),
            'temperature' => $temperature,
            'messages' => [
                ['role' => 'system', 'content' => $system],
                ['role' => 'user', 'content' => $user],
            ],
        ];
        if ($jsonMode) {
            $payload['response_format'] = ['type' => 'json_object'];
        }

        $keys = $this->availableKeys();
        $total = count($this->configuredKeys());
        if ($keys === []) {
            throw new LlmRequestException($this->exhaustedMessage($total, 'todas están en descanso'));
        }

        $lastNumber = array_key_last($keys);
        $failure = 'sin respuesta';

        foreach ($keys as $number => $key) {
            $reply = $this->attemptWithKey($key, $number, $number === $lastNumber, $total, $payload, $failure);

            if ($reply !== null) {
                return $reply;
            }
        }

        throw new LlmRequestException($this->exhaustedMessage($total, $failure));
    }

    /**
     * Intenta la llamada con una clave. Devuelve la respuesta, o null si hay que pasar a la
     * siguiente clave (agotada o rechazada). Lanza LlmRequestException si el fallo no se
     * arregla cambiando de clave (proveedor caído, petición inválida, etc.).
     *
     * @return array{content: string, in: int, out: int, attempts: int}|null
     */
    private function attemptWithKey(string $key, int $number, bool $isLast, int $total, array $payload, string &$failure): ?array
    {
        $rateLimited = null;

        for ($attempt = 1; $attempt <= self::MAX_TRANSPORT_ATTEMPTS; $attempt++) {
            try {
                $response = Http::baseUrl(rtrim((string) config('llm.base_url'), '/'))
                    ->withToken($key)
                    ->acceptJson()
                    ->timeout((int) config('llm.timeout'))
                    ->post('/chat/completions', $payload);
            } catch (ConnectionException) {
                $failure = 'no se pudo conectar con el proveedor LLM (timeout o red)';
                $this->pauseBeforeRetry($attempt);

                continue;
            }

            if ($response->successful()) {
                return $this->parse($response, $attempt);
            }

            $status = $response->status();
            $failure = "el proveedor LLM respondió HTTP {$status}: ".$this->errorDetail($response);

            if ($status === 429) {
                if (! $isLast) {
                    $this->rotate($key, $number, $total, $this->retryAfter($response), 'límite agotado (429)');

                    return null;
                }
                // Última clave: un reintento tras una pausa, como con cualquier fallo transitorio.
                $rateLimited = $response;
                $this->pauseBeforeRetry($attempt);

                continue;
            }

            if ($status === 401 || $status === 403) {
                if ($total === 1) {
                    throw new LlmRequestException($failure);
                }
                $this->rotate($key, $number, $total, self::REJECTED_KEY_COOLDOWN, "rechazada ({$status})");

                return null;
            }

            // Otros 4xx (modelo inexistente, petición inválida): reintentar o cambiar de clave no ayuda.
            if ($status < 500) {
                throw new LlmRequestException($failure);
            }

            $this->pauseBeforeRetry($attempt);
        }

        // Se gastaron los intentos con esta clave. Si fue por 429 (última clave), queda en
        // descanso y pasamos a "agotadas"; cualquier otro fallo es del proveedor, no de la clave.
        if ($rateLimited !== null && $rateLimited->status() === 429) {
            $this->rotate($key, $number, $total, $this->retryAfter($rateLimited), 'límite agotado (429)');

            return null;
        }

        throw new LlmRequestException(ucfirst($failure).' tras reintentar.');
    }

    /** Deja la clave en descanso para que las próximas solicitudes ni la prueben. */
    private function rotate(string $key, int $number, int $total, int $seconds, string $reason): void
    {
        Cache::put($this->cooldownKey($key), time() + $seconds, $seconds);

        // Solo el número de la clave: nunca su valor.
        Log::warning("LLM: la clave #{$number} de {$total} quedó en descanso {$seconds} s ({$reason}).");
    }

    /**
     * Claves configuradas, numeradas desde 1 en el orden de uso.
     *
     * @return array<int, string>
     */
    private function configuredKeys(): array
    {
        $keys = array_values(array_filter((array) config('llm.api_keys'), fn ($k) => is_string($k) && trim($k) !== ''));

        return $keys === [] ? [] : array_combine(range(1, count($keys)), $keys);
    }

    /** @return array<int, string> las claves que no están en descanso */
    private function availableKeys(): array
    {
        return array_filter(
            $this->configuredKeys(),
            fn (string $key) => $key !== '' && ! Cache::has($this->cooldownKey($key)),
        );
    }

    private function cooldownKey(string $key): string
    {
        return 'llm:key-cooldown:'.substr(hash('sha256', $key), 0, 16);
    }

    private function retryAfter(Response $response): int
    {
        $seconds = (int) ceil((float) $response->header('Retry-After'));

        return min(
            max($seconds > 0 ? $seconds : (int) config('llm.key_cooldown_default'), 1),
            (int) config('llm.key_cooldown_max'),
        );
    }

    private function exhaustedMessage(int $total, string $detail): string
    {
        if ($total === 1) {
            return 'La clave de API del LLM no está disponible por ahora ('.$detail.'). Espera un momento o agrega otra clave en LLM_API_KEYS.';
        }

        $soonest = $this->soonestRecoverySeconds();

        return "Todas las claves de API del LLM ({$total}) están agotadas o rechazadas ({$detail})."
            .($soonest !== null ? " La primera vuelve en unos {$soonest} s." : '')
            .' Espera un momento o agrega otra clave en LLM_API_KEYS.';
    }

    private function soonestRecoverySeconds(): ?int
    {
        $remaining = array_filter(array_map(
            fn (string $key) => ($until = Cache::get($this->cooldownKey($key))) ? max(1, (int) $until - time()) : null,
            $this->configuredKeys(),
        ));

        return $remaining === [] ? null : min($remaining);
    }

    /** @return array{content: string, in: int, out: int, attempts: int} */
    private function parse(Response $response, int $attempts): array
    {
        $content = $response->json('choices.0.message.content');

        if (! is_string($content) || trim($content) === '') {
            throw new LlmRequestException('El proveedor LLM respondió sin contenido.');
        }

        return [
            'content' => trim($content),
            'in' => (int) $response->json('usage.prompt_tokens', 0),
            'out' => (int) $response->json('usage.completion_tokens', 0),
            'attempts' => $attempts,
        ];
    }

    /**
     * Extrae el objeto JSON aunque venga dentro de un bloque ```json ... ```.
     *
     * @throws \JsonException
     */
    private function decode(string $content): array
    {
        $start = strpos($content, '{');
        $end = strrpos($content, '}');
        if ($start === false || $end === false || $end < $start) {
            throw new \JsonException('Sin objeto JSON');
        }

        $data = json_decode(substr($content, $start, $end - $start + 1), true, 512, JSON_THROW_ON_ERROR);

        if (! is_array($data)) {
            throw new \JsonException('El JSON no es un objeto');
        }

        return $data;
    }

    private function assertConfigured(): void
    {
        $hasKey = array_filter((array) config('llm.api_keys'), fn ($k) => is_string($k) && trim($k) !== '') !== [];

        $missing = array_keys(array_filter([
            'LLM_BASE_URL' => blank(config('llm.base_url')),
            'LLM_MODEL' => blank(config('llm.model')),
            'LLM_API_KEYS (o LLM_API_KEY)' => ! $hasKey,
        ]));

        if ($missing !== []) {
            throw new LlmConfigurationException('Falta configurar el LLM en .env: '.implode(', ', $missing).'.');
        }
    }

    private function errorDetail(Response $response): string
    {
        $message = $response->json('error.message') ?? $response->body();

        return mb_substr((string) $message, 0, 200);
    }

    private function pauseBeforeRetry(int $attempt): void
    {
        $delay = (int) config('llm.retry_delay_ms');
        if ($attempt < self::MAX_TRANSPORT_ATTEMPTS && $delay > 0) {
            usleep($delay * 1000);
        }
    }

    private function elapsedMs(int $start): int
    {
        return (int) round((hrtime(true) - $start) / 1_000_000);
    }
}

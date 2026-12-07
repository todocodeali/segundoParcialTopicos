<?php

namespace Tests\Concerns;

/** Configuración de un LLM falso y respuestas con el formato /chat/completions. */
trait FakesLlm
{
    protected function configureLlm(): void
    {
        config([
            'llm.provider' => 'groq',
            'llm.base_url' => 'https://llm.test/v1',
            'llm.model' => 'modelo-de-prueba',
            'llm.api_keys' => ['clave-secreta-123'],
            'llm.timeout' => 5,
            'llm.retry_delay_ms' => 0,
        ]);
    }

    protected function completion(string $content, int $in = 40, int $out = 12): array
    {
        return [
            'choices' => [['message' => ['role' => 'assistant', 'content' => $content]]],
            'usage' => ['prompt_tokens' => $in, 'completion_tokens' => $out],
        ];
    }

    /** Respuesta del router con la intención y confianza indicadas. */
    protected function routerReply(string $intent, float $confidence = 0.95, string $reason = 'prueba'): array
    {
        return $this->completion(json_encode(['intent' => $intent, 'confidence' => $confidence, 'reason' => $reason]));
    }
}

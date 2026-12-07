<?php

namespace App\Services\Llm;

/** Respuesta del LLM: texto, JSON ya validado (solo en json()), tokens y tiempo. */
final readonly class LlmResult
{
    public function __construct(
        public string $content,
        public ?array $data,
        public int $tokensIn,
        public int $tokensOut,
        public int $durationMs,
        public int $attempts,
    ) {}
}

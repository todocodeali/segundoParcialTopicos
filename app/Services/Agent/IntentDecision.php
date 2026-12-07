<?php

namespace App\Services\Agent;

use App\Enums\AgentRoute;

/** Resultado del router: la ruta final (ya con el umbral de confianza aplicado). */
final readonly class IntentDecision
{
    public function __construct(
        public AgentRoute $route,
        public float $confidence,
        public string $reason,
        /** Intención que devolvió el LLM antes de aplicar el umbral. */
        public AgentRoute $llmIntent,
    ) {}

    public function lowConfidence(): bool
    {
        return $this->route !== $this->llmIntent;
    }
}

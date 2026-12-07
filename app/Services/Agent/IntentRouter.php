<?php

namespace App\Services\Agent;

use App\Enums\AgentRoute;
use App\Enums\StepPattern;
use App\Enums\StepType;
use App\Services\Llm\LlmClient;
use App\Services\Llm\Prompts;

/**
 * Patrón Router: un LLM clasifica la intención del mensaje (JSON validado) y se deriva
 * al especialista. Con confianza menor a AGENT min_confidence (0.6) se pide aclaración.
 */
class IntentRouter
{
    public function __construct(private readonly LlmClient $llm) {}

    /**
     * @throws \App\Exceptions\LlmException si el LLM falla o no devuelve un JSON válido
     */
    public function route(AgentContext $ctx): IntentDecision
    {
        $text = $ctx->text();

        $result = $ctx->logger->llm(
            StepPattern::Router,
            'classify_intent',
            ['message' => $text, 'has_previous_assistant_message' => $ctx->previousAssistantMessage() !== null],
            fn () => $this->llm->json(
                Prompts::routerSystem(),
                Prompts::routerUser($text, $ctx->previousAssistantMessage()),
                Prompts::routerSchema(),
            ),
        );

        $intent = AgentRoute::from($result->data['intent']);
        $confidence = (float) $result->data['confidence'];
        $threshold = (float) config('agent.min_confidence');

        // Con poca confianza no se adivina: se pide aclaración.
        $route = $confidence < $threshold ? AgentRoute::AskInfo : $intent;

        $ctx->logger->record(
            StepPattern::Router,
            StepType::Decision,
            'route_decision',
            ['intent' => $intent->value, 'confidence' => $confidence, 'min_confidence' => $threshold],
            ['route' => $route->value, 'low_confidence' => $route !== $intent],
        );

        return new IntentDecision($route, $confidence, (string) $result->data['reason'], $intent);
    }
}

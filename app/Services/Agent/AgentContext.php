<?php

namespace App\Services\Agent;

use App\Enums\MessageRole;
use App\Models\Conversation;
use App\Models\Message;

/** Todo lo que un paso del agente necesita para trabajar en una ejecución. */
final readonly class AgentContext
{
    public function __construct(
        public Message $userMessage,
        public Conversation $conversation,
        public AgentLogger $logger,
        public AgentLimits $limits,
    ) {}

    public function text(): string
    {
        return trim($this->userMessage->content);
    }

    /** Último mensaje del asistente anterior al del usuario (da contexto a "tengo 4 faltas"). */
    public function previousAssistantMessage(): ?string
    {
        return Message::where('conversation_id', $this->conversation->id)
            ->where('role', MessageRole::Assistant->value)
            ->where('id', '<', $this->userMessage->id)
            ->orderByDesc('id')
            ->value('content');
    }
}

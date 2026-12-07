<?php

namespace App\Services\Agent;

use App\Enums\AgentRoute;
use App\Enums\AgentRunStatus;

/** Lo que devuelve un especialista: el texto para el usuario y cómo terminó la ejecución. */
final readonly class AgentReply
{
    public function __construct(
        public string $message,
        public AgentRoute $route,
        public AgentRunStatus $status = AgentRunStatus::Completed,
        public ?string $error = null,
    ) {}
}

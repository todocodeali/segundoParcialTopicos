<?php

namespace App\Exceptions;

use RuntimeException;

/** Se superó AGENT_MAX_TOOL_CALLS en una ejecución. */
class ToolLimitExceeded extends RuntimeException
{
    public function __construct(public readonly int $max)
    {
        parent::__construct("Se superó el límite de {$max} llamadas a herramientas por ejecución.");
    }
}

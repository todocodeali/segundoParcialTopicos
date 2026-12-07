<?php

namespace App\Services\Agent;

use App\Exceptions\ToolLimitExceeded;

/** Cuenta las llamadas a herramientas de una ejecución y corta al superar el tope. */
class AgentLimits
{
    private int $count = 0;

    private readonly int $max;

    public function __construct(?int $max = null)
    {
        $this->max = $max ?? (int) config('agent.max_tool_calls');
    }

    /**
     * Debe llamarse justo antes de ejecutar cada herramienta.
     *
     * @throws ToolLimitExceeded si esta llamada pasaría el tope
     */
    public function consume(): int
    {
        if ($this->count >= $this->max) {
            throw new ToolLimitExceeded($this->max);
        }

        return ++$this->count;
    }

    public function count(): int
    {
        return $this->count;
    }

    public function max(): int
    {
        return $this->max;
    }
}

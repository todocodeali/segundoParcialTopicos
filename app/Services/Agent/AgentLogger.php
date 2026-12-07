<?php

namespace App\Services\Agent;

use App\Enums\AgentRoute;
use App\Enums\AgentRunStatus;
use App\Enums\StepPattern;
use App\Enums\StepStatus;
use App\Enums\StepType;
use App\Exceptions\LlmException;
use App\Models\AgentRun;
use App\Models\AgentStep;
use App\Models\Message;
use App\Services\Llm\LlmResult;
use RuntimeException;
use Throwable;

/**
 * Escribe agent_runs y agent_steps. Una instancia = una ejecución del agente.
 * Es lo que se muestra en la defensa (vista /runs), así que todo paso queda registrado.
 * Nunca guarda claves de API: las claves sensibles se enmascaran antes de escribir.
 */
class AgentLogger
{
    private const SENSITIVE_KEY = '/^(authorization|bearer|token|password|secret)$|api[_-]?key/i';

    private ?AgentRun $run = null;

    private int $stepNo = 0;

    private int $tokens = 0;

    /** Abre la ejecución para el mensaje del usuario. */
    public function start(Message $userMessage): AgentRun
    {
        $this->stepNo = 0;
        $this->tokens = 0;

        return $this->run = AgentRun::create([
            'conversation_id' => $userMessage->conversation_id,
            'message_id' => $userMessage->id,
            'status' => AgentRunStatus::Running,
            'llm_provider' => config('llm.provider') ?: 'sin-configurar',
            'llm_model' => config('llm.model') ?: 'sin-configurar',
            'tool_calls_count' => 0,
            'started_at' => now(),
        ]);
    }

    public function run(): AgentRun
    {
        return $this->run ?? throw new RuntimeException('AgentLogger: la ejecución no se ha iniciado (llama a start()).');
    }

    public function setRoute(AgentRoute $route): void
    {
        $this->run()->update(['route' => $route]);
    }

    /** Paso genérico: decisiones, validaciones o cualquier cosa que no sea LLM ni herramienta. */
    public function record(
        StepPattern $pattern,
        StepType $type,
        string $name,
        ?array $input = null,
        ?array $output = null,
        StepStatus $status = StepStatus::Ok,
        ?string $error = null,
        int $durationMs = 0,
        ?int $tokensIn = null,
        ?int $tokensOut = null,
        ?int $predictionId = null,
    ): AgentStep {
        $this->tokens += ($tokensIn ?? 0) + ($tokensOut ?? 0);

        return AgentStep::create([
            'agent_run_id' => $this->run()->id,
            'step_no' => ++$this->stepNo,
            'pattern' => $pattern,
            'type' => $type,
            'name' => $name,
            'input' => $input === null ? null : $this->redact($input),
            'output' => $output === null ? null : $this->redact($output),
            'status' => $status,
            'error_message' => $error,
            'prediction_id' => $predictionId,
            'duration_ms' => $durationMs,
            'tokens_in' => $tokensIn,
            'tokens_out' => $tokensOut,
        ]);
    }

    /**
     * Registra una llamada al LLM. Si falla, deja el paso en error y relanza la excepción.
     *
     * @param  callable(): LlmResult  $call
     */
    public function llm(StepPattern $pattern, string $name, array $input, callable $call): LlmResult
    {
        $start = hrtime(true);

        try {
            $result = $call();
        } catch (LlmException $e) {
            $this->record($pattern, StepType::LlmCall, $name, $input, null, StepStatus::Error, $e->getMessage(), $this->elapsedMs($start), $e->tokensIn, $e->tokensOut);

            throw $e;
        }

        $this->record(
            $pattern, StepType::LlmCall, $name, $input,
            $result->data ?? ['content' => $result->content],
            StepStatus::Ok, null, $result->durationMs, $result->tokensIn, $result->tokensOut,
        );

        return $result;
    }

    /**
     * Registra una llamada a herramienta (patrón tool_use). Si la herramienta trae
     * `prediction_id` en su salida, el paso queda enlazado a esa predicción.
     *
     * @param  callable(): array  $call
     */
    public function tool(string $name, array $input, callable $call): array
    {
        $start = hrtime(true);

        try {
            $output = $call();
        } catch (Throwable $e) {
            $this->record(StepPattern::ToolUse, StepType::ToolCall, $name, $input, null, StepStatus::Error, $e->getMessage(), $this->elapsedMs($start));

            throw $e;
        }

        $this->record(
            StepPattern::ToolUse, StepType::ToolCall, $name, $input, $output,
            StepStatus::Ok, null, $this->elapsedMs($start), predictionId: $output['prediction_id'] ?? null,
        );

        return $output;
    }

    /** Cierra la ejecución con su estado final y el total de tokens. */
    public function finish(AgentRunStatus $status, ?Message $response = null, ?string $error = null, int $toolCalls = 0): AgentRun
    {
        $this->run()->update([
            'status' => $status,
            'response_message_id' => $response?->id,
            'error_message' => $error,
            'tool_calls_count' => $toolCalls,
            'total_tokens' => $this->tokens > 0 ? $this->tokens : null,
            'finished_at' => now(),
        ]);

        return $this->run();
    }

    /** Enmascara claves sensibles (api_key, authorization, token...) a cualquier profundidad. */
    private function redact(array $data): array
    {
        foreach ($data as $key => $value) {
            if (is_string($key) && preg_match(self::SENSITIVE_KEY, $key)) {
                $data[$key] = '[REDACTED]';
            } elseif (is_array($value)) {
                $data[$key] = $this->redact($value);
            }
        }

        return $data;
    }

    private function elapsedMs(int $start): int
    {
        return (int) round((hrtime(true) - $start) / 1_000_000);
    }
}

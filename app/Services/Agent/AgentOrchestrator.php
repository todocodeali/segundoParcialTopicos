<?php

namespace App\Services\Agent;

use App\Enums\AgentRoute;
use App\Enums\AgentRunStatus;
use App\Enums\MessageRole;
use App\Enums\StepPattern;
use App\Enums\StepStatus;
use App\Enums\StepType;
use App\Exceptions\LlmConfigurationException;
use App\Exceptions\LlmException;
use App\Exceptions\ToolLimitExceeded;
use App\Models\Conversation;
use App\Models\Message;
use App\Services\Agent\Specialists\AskInfoFlow;
use App\Services\Agent\Specialists\OutOfScopeFlow;
use App\Services\Agent\Specialists\RegulationQueryFlow;
use App\Services\Agent\Specialists\RiskAssessmentFlow;
use App\Services\Agent\Specialists\Specialist;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use LogicException;
use Throwable;

/**
 * Punto de entrada del agente: recibe el mensaje del usuario y devuelve la respuesta.
 *
 *   validar → IntentRouter (LLM) → especialista → guardar respuesta → cerrar el registro
 *
 * Cada ejecución queda en agent_runs / agent_steps (ver AgentLogger). Nunca deja escapar
 * una excepción: ante cualquier falla responde con un mensaje claro y marca la ejecución.
 */
class AgentOrchestrator
{
    public const MSG_EMPTY = 'Escribe tu consulta para que pueda ayudarte: por ejemplo, tus datos de estudio para estimar tu riesgo, o una duda sobre el reglamento.';

    public const MSG_LLM_DOWN = 'Ahora mismo no puedo conectarme con el asistente de lenguaje. Intenta de nuevo en unos minutos.';

    public const MSG_LLM_NOT_CONFIGURED = 'El asistente todavía no está configurado (falta la configuración del modelo de lenguaje). Avisa al administrador.';

    public const MSG_UNEXPECTED = 'Ocurrió un problema inesperado y no pude completar tu consulta. Ya quedó registrado; intenta de nuevo en un momento.';

    public function __construct(private readonly IntentRouter $router) {}

    /** Crea el mensaje del usuario en la conversación y lo procesa. Devuelve la respuesta del asistente. */
    public function ask(Conversation $conversation, string $text): Message
    {
        $message = $conversation->messages()->create(['role' => MessageRole::User, 'content' => $text]);

        return $this->handle($message);
    }

    /** Procesa un mensaje de usuario ya guardado. Devuelve el mensaje de respuesta del asistente. */
    public function handle(Message $userMessage): Message
    {
        $conversation = $userMessage->conversation;
        $logger = new AgentLogger;
        $limits = new AgentLimits;
        $logger->start($userMessage);
        $ctx = new AgentContext($userMessage, $conversation, $logger, $limits);

        try {
            $reply = $this->validate($ctx) ?? $this->dispatch($ctx);
        } catch (ToolLimitExceeded $e) {
            $reply = new AgentReply(
                "Para responderte necesitaría usar más herramientas de las permitidas en una sola consulta (máximo {$e->max}). Intenta con una pregunta más concreta.",
                $logger->run()->fresh()->route ?? AgentRoute::AskInfo,
                AgentRunStatus::LimitReached,
                $e->getMessage(),
            );
        } catch (LlmConfigurationException $e) {
            $reply = $this->failure(self::MSG_LLM_NOT_CONFIGURED, $logger, $e->getMessage());
        } catch (LlmException $e) {
            $reply = $this->failure(self::MSG_LLM_DOWN, $logger, $e->getMessage());
        } catch (Throwable $e) {
            Log::error('Agente: error inesperado', ['exception' => $e::class, 'message' => $e->getMessage()]);
            $reply = $this->failure(self::MSG_UNEXPECTED, $logger, $e::class.': '.$e->getMessage());
        }

        $response = $conversation->messages()->create(['role' => MessageRole::Assistant, 'content' => $reply->message]);

        if (blank($conversation->title)) {
            $conversation->title = Str::limit($ctx->text(), 60);
        }
        $conversation->save();
        $conversation->touch();

        $logger->finish($reply->status, $response, $reply->error, $limits->count());

        return $response;
    }

    /** Primer paso: el mensaje debe tener entre 1 y max_message_length caracteres. */
    private function validate(AgentContext $ctx): ?AgentReply
    {
        $length = mb_strlen($ctx->text());
        $max = (int) config('agent.max_message_length');
        $tooLong = $length > $max;
        $valid = $length >= 1 && ! $tooLong;

        $ctx->logger->record(
            StepPattern::Validation,
            StepType::Validation,
            'validate_message',
            ['length' => $length, 'max' => $max],
            ['valid' => $valid],
            $valid ? StepStatus::Ok : StepStatus::Error,
            $valid ? null : ($tooLong ? 'Mensaje demasiado largo.' : 'Mensaje vacío.'),
        );

        if ($valid) {
            return null;
        }

        $ctx->logger->setRoute(AgentRoute::AskInfo);

        return new AgentReply(
            $tooLong ? "Tu mensaje es demasiado largo (máximo {$max} caracteres). ¿Puedes resumirlo?" : self::MSG_EMPTY,
            AgentRoute::AskInfo,
        );
    }

    /** Router (LLM) y despacho al especialista que corresponde. */
    private function dispatch(AgentContext $ctx): AgentReply
    {
        $decision = $this->router->route($ctx);
        $ctx->logger->setRoute($decision->route);

        $reply = $this->flowFor($decision->route)->handle($ctx, $decision);

        // El especialista puede cambiar la ruta final (p. ej. de risk_assessment a ask_info o service_error).
        if ($reply->route !== $decision->route) {
            $ctx->logger->setRoute($reply->route);
        }

        return $reply;
    }

    private function flowFor(AgentRoute $route): Specialist
    {
        return match ($route) {
            AgentRoute::RiskAssessment => app(RiskAssessmentFlow::class),
            AgentRoute::RegulationQuery => app(RegulationQueryFlow::class),
            AgentRoute::OutOfScope => app(OutOfScopeFlow::class),
            AgentRoute::AskInfo => app(AskInfoFlow::class),
            default => throw new LogicException("El router no puede derivar a la ruta {$route->value}."),
        };
    }

    private function failure(string $message, AgentLogger $logger, string $error): AgentReply
    {
        return new AgentReply($message, $logger->run()->fresh()->route ?? AgentRoute::AskInfo, AgentRunStatus::Failed, $error);
    }
}

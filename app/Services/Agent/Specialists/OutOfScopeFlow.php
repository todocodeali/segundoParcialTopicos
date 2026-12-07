<?php

namespace App\Services\Agent\Specialists;

use App\Enums\AgentRoute;
use App\Services\Agent\AgentContext;
use App\Services\Agent\AgentReply;
use App\Services\Agent\IntentDecision;

/** Mensajes ajenos al tema: respuesta fija que explica el alcance. Sin herramientas. */
class OutOfScopeFlow implements Specialist
{
    public const MESSAGE = 'Solo puedo ayudarte con dos cosas: estimar tu riesgo académico (si vas a aprobar o reprobar una materia) y responder dudas del reglamento académico, como asistencia, recuperación, tutorías y hábitos de estudio. ¿Quieres que evaluemos tu caso o tienes alguna duda del reglamento?';

    public function handle(AgentContext $ctx, IntentDecision $decision): AgentReply
    {
        return new AgentReply(self::MESSAGE, AgentRoute::OutOfScope);
    }
}

<?php

namespace App\Services\Agent\Specialists;

use App\Enums\AgentRoute;
use App\Services\Agent\AgentContext;
use App\Services\Agent\AgentReply;
use App\Services\Agent\IntentDecision;

/**
 * Aclaración a nivel de router: el mensaje es ambiguo o el router no tiene confianza.
 * (La petición de variables faltantes de la ruta de riesgo la hace RiskAssessmentFlow.)
 */
class AskInfoFlow implements Specialist
{
    public const MESSAGE = 'No logré entender bien qué necesitas. Puedo ayudarte de dos formas: (1) estimar tu riesgo de reprobar, para lo que necesito saber cuántas horas estudias por semana, cuántas materias has reprobado, cuántas faltas tienes y tus notas del primer y segundo parcial; o (2) responder dudas del reglamento académico. ¿Cuál prefieres?';

    public function handle(AgentContext $ctx, IntentDecision $decision): AgentReply
    {
        return new AgentReply(self::MESSAGE, AgentRoute::AskInfo);
    }
}

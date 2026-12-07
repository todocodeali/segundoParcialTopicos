<?php

namespace App\Enums;

enum AgentRoute: string
{
    case RiskAssessment = 'risk_assessment';
    case RegulationQuery = 'regulation_query';
    case AskInfo = 'ask_info';
    case OutOfScope = 'out_of_scope';
    case ServiceError = 'service_error';
}

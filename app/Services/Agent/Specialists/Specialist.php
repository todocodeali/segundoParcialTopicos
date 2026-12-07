<?php

namespace App\Services\Agent\Specialists;

use App\Services\Agent\AgentContext;
use App\Services\Agent\AgentReply;
use App\Services\Agent\IntentDecision;

/** Un flujo especialista al que el router deriva el mensaje. */
interface Specialist
{
    public function handle(AgentContext $ctx, IntentDecision $decision): AgentReply;
}

<?php

namespace App\Enums;

enum ConversationStatus: string
{
    case Active = 'active';
    case AwaitingInfo = 'awaiting_info';
    case Closed = 'closed';
}

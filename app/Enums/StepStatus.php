<?php

namespace App\Enums;

enum StepStatus: string
{
    case Ok = 'ok';
    case Error = 'error';
    case Skipped = 'skipped';
}

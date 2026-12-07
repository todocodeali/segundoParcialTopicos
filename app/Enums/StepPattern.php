<?php

namespace App\Enums;

enum StepPattern: string
{
    case Router = 'router';
    case PromptChaining = 'prompt_chaining';
    case ToolUse = 'tool_use';
    case Validation = 'validation';
}

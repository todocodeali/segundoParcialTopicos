<?php

namespace App\Enums;

enum StepType: string
{
    case LlmCall = 'llm_call';
    case ToolCall = 'tool_call';
    case Validation = 'validation';
    case Decision = 'decision';
}

<?php

namespace App\Exceptions;

use RuntimeException;
use Throwable;

/** Error al hablar con el LLM. Conserva los tokens gastados antes de fallar. */
class LlmException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly int $tokensIn = 0,
        public readonly int $tokensOut = 0,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }
}

<?php

namespace App\Exceptions;

/** El LLM no devolvió un JSON válido (ni tras el reintento). */
class LlmInvalidOutputException extends LlmException {}

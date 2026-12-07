<?php

namespace App\Exceptions;

/** Faltan LLM_BASE_URL, LLM_MODEL o LLM_API_KEY en .env. */
class LlmConfigurationException extends LlmException {}

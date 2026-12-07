<?php

namespace App\Exceptions;

/** La llamada HTTP al proveedor falló (timeout, 4xx, 5xx o respuesta sin contenido). */
class LlmRequestException extends LlmException {}

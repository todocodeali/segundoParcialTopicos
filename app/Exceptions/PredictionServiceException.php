<?php

namespace App\Exceptions;

use RuntimeException;

/** El servicio de predicción no respondió correctamente (caído, token inválido, respuesta rara). */
class PredictionServiceException extends RuntimeException {}

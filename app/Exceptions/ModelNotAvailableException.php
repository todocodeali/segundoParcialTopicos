<?php

namespace App\Exceptions;

use RuntimeException;

/** No hay un modelo activo entrenado o su archivo no se puede cargar. */
class ModelNotAvailableException extends RuntimeException {}

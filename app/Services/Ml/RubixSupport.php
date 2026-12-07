<?php

namespace App\Services\Ml;

/**
 * Rubix ML avisa (E_USER_WARNING) que la extensión Tensor de C no está cargada.
 * Laravel convierte los avisos en excepciones, así que se ignora solo ese aviso:
 * funciona igual, solo más lento. Cualquier otro error sigue su curso normal.
 */
class RubixSupport
{
    /**
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public static function quiet(callable $callback): mixed
    {
        $previous = set_error_handler(function (int $level, string $message, string $file, int $line) use (&$previous) {
            if ($level === E_USER_WARNING && str_contains($message, 'Tensor C extension')) {
                return true;
            }

            return is_callable($previous) ? $previous($level, $message, $file, $line) : false;
        });

        try {
            return $callback();
        } finally {
            restore_error_handler();
        }
    }
}

<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Con PREDICTION_FORCE_FAIL=true el servicio simula estar caído (503), antes de validar. */
class EnsurePredictionServiceAvailable
{
    public function handle(Request $request, Closure $next): Response
    {
        if (config('prediction.force_fail')) {
            return response()->json(['message' => 'Servicio de predicción no disponible (falla forzada).'], 503);
        }

        return $next($request);
    }
}

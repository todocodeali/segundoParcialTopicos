<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Protege el servicio de predicción con un token Bearer simple (PREDICTION_API_TOKEN). */
class EnsureValidPredictionToken
{
    public function handle(Request $request, Closure $next): Response
    {
        $expected = (string) config('prediction.token');
        $given = (string) $request->bearerToken();

        if ($expected === '' || ! hash_equals($expected, $given)) {
            return response()->json(['message' => 'Token de predicción inválido o ausente.'], 401);
        }

        return $next($request);
    }
}

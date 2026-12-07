<?php

return [

    /*
    | Servicio de predicción de riesgo académico (proyecto raíz).
    | El agente lo consume por HTTP como una herramienta más.
    */

    // Nombre bajo el que se registran las versiones en ml_models.
    'model_name' => 'riesgo-academico',

    // Variables de entrada, en el orden en que las espera el modelo.
    'features' => ['study_time', 'failures', 'absences', 'grade_1', 'grade_2'],

    // Token simple (Bearer) que protege POST /api/v1/predict. Vacío = nadie entra.
    'token' => env('PREDICTION_API_TOKEN'),

    // URL que usa el agente (PredictRiskTool) para llamar al servicio.
    'url' => env('PREDICTION_API_URL', 'http://localhost:8000/api/v1/predict'),

    // Segundos máximos que espera el agente al llamar al servicio.
    'timeout' => (int) env('PREDICTION_API_TIMEOUT', 15),

    // true = el endpoint responde 503 (caso de prueba de fallo del servicio).
    'force_fail' => (bool) env('PREDICTION_FORCE_FAIL', false),

];

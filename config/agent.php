<?php

return [

    // Tope de llamadas a herramientas por ejecución. Al superarlo: status limit_reached.
    'max_tool_calls' => (int) env('AGENT_MAX_TOOL_CALLS', 3),

    // Por debajo de esta confianza el router pide aclaración (ask_info).
    'min_confidence' => 0.6,

    // Longitud permitida del mensaje del usuario.
    'max_message_length' => 1000,

    // Carpeta de los .md que carga `php artisan docs:ingest` (reglamento y guías).
    'docs_path' => storage_path('app/docs'),

];

<?php

return [

    /*
    | Cliente LLM hecho a mano (App\Services\Llm\LlmClient).
    | Habla el formato /chat/completions compatible con OpenAI (Groq lo ofrece).
    | Las claves viven solo en .env y nunca se registran en agent_steps ni en logs.
    */

    'provider' => env('LLM_PROVIDER'),
    'model' => env('LLM_MODEL'),
    'base_url' => env('LLM_BASE_URL'),

    /*
    | Claves de API en orden de uso. LLM_API_KEYS="clave1,clave2,clave3": cuando una se
    | agota (429) o es rechazada (401/403), la misma solicitud pasa a la siguiente.
    | LLM_API_KEY (una sola) también se acepta y se agrega al final si no está repetida.
    */
    'api_keys' => array_values(array_unique(array_filter(array_map(
        'trim',
        [...explode(',', (string) env('LLM_API_KEYS')), (string) env('LLM_API_KEY')],
    )))),

    // Segundos máximos por llamada HTTP.
    'timeout' => (int) env('LLM_TIMEOUT', 30),

    // Espera antes del reintento (ms).
    'retry_delay_ms' => (int) env('LLM_RETRY_DELAY_MS', 500),

    'temperature' => (float) env('LLM_TEMPERATURE', 0.2),

    // Descanso (s) de una clave agotada cuando el proveedor no manda Retry-After, y sus topes.
    'key_cooldown_default' => 60,
    'key_cooldown_max' => 86400,

];

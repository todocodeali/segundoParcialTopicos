# Guion de defensa (2 minutos)

Objetivo: mostrar un caso de riesgo **en vivo**, abrir su registro y explicar en una frase cada patrón. Habla despacio: son unas 280 palabras.

## Antes de empezar (1 minuto de preparación, fuera del tiempo)

- `docker compose up -d` y `docker compose exec app php artisan docs:ingest` si es una base nueva.
- Sesión iniciada como `estudiante@demo.test` en <http://localhost:8000/chat> y, en otra pestaña, `/runs`.
- `PREDICTION_FORCE_FAIL=false` en `.env`. Ten a mano el mensaje del caso 1 copiado.

## Minuto 0:00 a 0:20 · Qué es

> «Es un asistente que ayuda al estudiante a saber si está en riesgo de reprobar. Tiene un modelo de predicción como servicio REST, y un agente de IA que decide qué hacer con cada mensaje, usa el modelo como herramienta y responde citando el reglamento. Todo corre en Docker, con Laravel y PostgreSQL.»

## Minuto 0:20 a 1:00 · Caso en vivo (ruta de riesgo)

Escribir en `/chat`:

> *Estudio 2 horas, no tengo materias reprobadas, 4 faltas, saqué 12 en el primer parcial y 13 en el segundo.*

Mientras responde (unos 10 s):

> «El agente primero clasifica la intención, luego extrae mis cinco variables, llama al servicio de predicción por HTTP, busca en el reglamento con el resultado y recién entonces redacta.»

Al aparecer la respuesta, señalar: **la etiqueta y la probabilidad reales** (97,4 % de aprobar), las **acciones** y la **sección citada**.

## Minuto 1:00 a 1:25 · Vista de registro

Clic en **«ver registro»**:

> «Cada paso queda registrado: qué llamada al modelo de lenguaje se hizo, qué herramienta se ejecutó, con qué entrada y salida, cuánto tardó y cuántos tokens gastó. Aquí se ve la predicción enlazada a la ejecución, así que el resultado es verificable y no inventado.»

## Minuto 1:25 a 1:55 · Una frase por patrón

- **Router y especialistas:** «Un LLM clasifica la intención y deriva a riesgo, reglamento, pedir datos o fuera de alcance; si la confianza es menor a 0,6 pide aclarar.»
- **Prompt chaining:** «En la ruta de riesgo son tres llamadas encadenadas: la salida de una alimenta a la siguiente, con la predicción real en medio.»
- **Herramientas (soporte):** «La predicción y la búsqueda en el reglamento son herramientas, con tope de 3 llamadas por ejecución.»

## Minuto 1:55 a 2:00 · Cierre

> «Probamos cinco escenarios contra el modelo real, incluido el fallo del servicio, y los cinco pasaron; la evidencia está en la matriz de pruebas.»

## Si preguntan (respuestas cortas)

| Pregunta | Respuesta |
| --- | --- |
| ¿Y si el servicio de predicción cae? | El agente no inventa: responde que no pudo calcular, conserva los datos y deja el error en el registro (caso TC-05). |
| ¿Y si faltan datos? | Guarda lo que entendió en `pending_slots`, pide solo lo que falta y la conversación queda en `awaiting_info` (TC-03). |
| ¿Cómo evita que el LLM invente el resultado o la sección? | Un verificador (`AnswerGuard`) revisa la respuesta: si no menciona la probabilidad real del modelo o no cita una sección que de verdad se recuperó, las agrega él mismo de forma determinista. El LLM redacta, pero no puede cambiar ni omitir el resultado. |
| ¿Por qué no usar un SDK de IA? | Para que el flujo sea explícito y explicable: llamadas a mano con `Http` de Laravel y cada paso registrado. |
| ¿Qué pasa si se acaba una clave de Groq? | Pasa automáticamente a la siguiente y deja en descanso la agotada el tiempo que indique el proveedor. |
| ¿Qué tan bueno es el modelo? | Regresión logística: exactitud 91 %, F1 de la clase «en riesgo» 0,86, con 79 muestras de prueba. |

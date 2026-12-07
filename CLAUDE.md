# CLAUDE.md: Asistente de Riesgo Académico (Parcial Final, Agente IA)

Este archivo guía a Claude (u otro agente de código) para implementar el proyecto fase por fase.
Responde y comenta en **español**. Código, nombres de clases, tablas y columnas en **inglés**.

## 1. Qué es el proyecto

Una aplicación web en Laravel con dos partes:

1. **Proyecto raíz (equivale al "primer parcial")**: un modelo de clasificación que predice si un estudiante **aprueba o reprueba** a partir de 5 variables, expuesto como servicio REST y con un formulario web.
2. **Agente IA (parcial final)**: un chat dentro de la misma app. Un LLM decide la ruta, usa el servicio de predicción como herramienta, consulta el reglamento académico y responde con una recomendación verificable que cita la sección usada.

Patrones agénticos obligatorios (mínimo dos, ya elegidos):

- **Router y especialistas**: un LLM clasifica la intención y deriva a `risk_assessment`, `regulation_query`, `ask_info` u `out_of_scope`.
- **Prompt chaining**: en la ruta de riesgo, llamada 1 extrae variables → herramienta de predicción → llamada 2 formula la consulta al reglamento con el resultado → búsqueda de fragmentos → llamada 3 redacta la respuesta citando la sección.
- **Tool use** aparece como soporte (predicción y búsqueda), pero no se cuenta como uno de los dos patrones.

## 2. Stack y reglas técnicas

- **Docker** (Docker Compose v2): todo el entorno corre en contenedores, ver §6.
- **Laravel 13** (PHP **8.3** en el contenedor), **PostgreSQL 16** (`DB_CONNECTION=pgsql`), vistas **Blade** con CSS simple (sin Livewire, Inertia, React ni Vue). "Laravel puro" significa no agregar frameworks de frontend ni microservicios en otro lenguaje.
- **ML en PHP**: `rubix/ml` (v3.x) con `LogisticRegression` (o `ClassificationTree` si se prefiere interpretabilidad). El modelo serializado se guarda en `storage/app/models/`.
- **LLM**: llamadas hechas a mano con el cliente `Http` de Laravel dentro de `App\Services\Llm\LlmClient`. Proveedor y modelo vienen de `.env` (`LLM_PROVIDER`, `LLM_MODEL`, `LLM_API_KEY`, `LLM_BASE_URL`). No se usa el SDK `laravel/ai` para que el flujo del agente quede explícito y se pueda explicar en la defensa.
- **RAG**: búsqueda de texto completo de PostgreSQL (`search_vector @@ websearch_to_tsquery('spanish', ...)`, orden por `ts_rank`) sobre `document_chunks`. Sin base vectorial.
- **Pruebas**: PHPUnit (o Pest) con `Http::fake()` para simular el LLM y el servicio de predicción.
- El diseño de base de datos está en `docs/base-de-datos.md` y el esquema exacto en `database/sql/schema-postgres.sql`. Respétalos; si un cambio es necesario, actualiza ambos en el mismo commit.

### Reglas que nunca se rompen

- El agente **siempre** usa el resultado **real** del servicio de predicción en la ruta de riesgo. Nunca inventa la predicción.
- Toda llamada al LLM y a herramientas se registra en `agent_steps` (sin guardar claves de API).
- Tope de llamadas a herramientas por ejecución: `AGENT_MAX_TOOL_CALLS` (default 3). Al superarlo, `agent_runs.status = limit_reached` y respuesta clara al usuario.
- Las variables de entrada se validan antes de llamar al modelo: `study_time` 1 a 4, `failures` 0 a 4, `absences` 0 a 93, `grade_1` y `grade_2` 0 a 20.
- Las salidas del LLM que alimentan código (intención, variables) se piden en **JSON** y se validan con el `Validator` de Laravel. Si el JSON no es válido, se reintenta una vez y luego se registra el error.
- Nada de secretos en el repositorio. `.env.example` lleva todas las variables sin valores reales.

## 3. Estructura de carpetas esperada

```
app/
  Console/Commands/        TrainModel.php, IngestDocuments.php, RunTestCases.php
  Http/Controllers/        PredictionController.php, Api/PredictionApiController.php,
                           ChatController.php, AgentRunController.php
  Http/Requests/           PredictRequest.php, ChatMessageRequest.php
  Models/                  (uno por tabla de docs/base-de-datos.md)
  Services/
    Ml/                    RiskModelTrainer.php, RiskPredictor.php
    Llm/                   LlmClient.php, Prompts.php
    Agent/
      AgentOrchestrator.php     punto de entrada: recibe el mensaje y devuelve la respuesta
      IntentRouter.php          patrón Router
      Specialists/
        RiskAssessmentFlow.php  patrón Prompt chaining + herramientas
        RegulationQueryFlow.php
        OutOfScopeFlow.php
      Tools/
        PredictRiskTool.php     llama a POST /api/v1/predict por HTTP
        SearchDocsTool.php
      AgentLogger.php           escribe agent_runs y agent_steps
      AgentLimits.php
resources/views/            layouts/, predictions/, chat/, runs/
storage/app/docs/           reglamento y guías en Markdown
database/data/student-mat.csv   dataset UCI Student Performance
docker/entrypoint.sh        arranque del contenedor app
Dockerfile, docker-compose.yml, .dockerignore
database/sql/schema-postgres.sql   esquema de referencia (no se ejecuta en producción; las migraciones mandan)
docs/                       base-de-datos.md, diagrama-flujo.md, guion-defensa.md, Informe-tecnico.docx, Matriz-de-pruebas.docx, diagramas/ (PNG), evidencias/
```

## 4. Flujo del agente

```
Mensaje del usuario
  → validar (longitud 1 a 1000, no vacío)
  → IntentRouter (LLM, JSON: {intent, confidence, reason})
      ├─ out_of_scope       → respuesta fija explicando el alcance
      ├─ regulation_query   → LLM formula consulta → SearchDocsTool → LLM redacta y cita sección
      └─ risk_assessment
           → LLM extrae variables (JSON) + fusiona con conversations.pending_slots
           → ¿faltan variables? sí → ruta ask_info: guarda pending_slots, status awaiting_info, pide los datos
           → PredictRiskTool (HTTP al servicio)  ── falla → ruta service_error, mensaje claro, registro
           → LLM formula consulta al reglamento usando etiqueta y probabilidad
           → SearchDocsTool
           → LLM redacta recomendación: resultado del modelo + 2 o 3 acciones + sección citada
```

## 5. Fases de implementación

Trabaja **una fase a la vez**. Al terminar cada fase: corre las pruebas, marca sus casillas `[x]`, **actualiza este archivo** (tabla de estado y notas de la fase, para que Luis y su colaborador tengan el contexto) y haz un commit con el formato `fase N: descripción`. No avances de fase sin que Luis lo confirme.

### Estado actual

| Fase | Estado | Commit |
| --- | --- | --- |
| 0. Arranque con Docker | hecha | `fase 0: proyecto base dockerizado` |
| 1. Base de datos | hecha | `fase 1: base de datos, modelos y seeders` |
| 2. Proyecto raíz (ML y API) | hecha | `fase 2: modelo y servicio de predicción` (tag `base-v1.0`) |
| 3. Infraestructura del agente | hecha | `fase 3: infraestructura del agente` |
| 4. Patrón Router y especialistas | hecha | `fase 4: router de intenciones y orquestador` |
| 5. Patrón Prompt chaining | hecha | `fase 5: prompt chaining, herramientas y reglamento` |
| 6. Interfaz web | hecha | `fase 6: interfaz web del chat y registros` |
| 7. Pruebas y evidencias | hecha | `fase 7: casos de prueba y matriz en Word` |
| 8. Entrega | hecha | `fase 8: documentacion, informe y guion de defensa` |

### Notas para el colaborador (decisiones y cosas no obvias)

**Fase 0**
- `.env` no se versiona: copia `.env.example` a `.env` y corre `docker compose exec app php artisan key:generate`. Pon un valor en `PREDICTION_API_TOKEN`.
- La autenticación (`app/Http/Controllers/Auth/`) es propia, sin Breeze. El rol no es asignable en masa: el registro siempre crea `student`.

**Fase 1**
- El script `database/sql/schema-postgres.sql` ya **no se monta** en el contenedor `db` (es solo referencia). En Laravel 13 `migrate:fresh` solo borra tablas si existe la tabla `migrations`, así que con la base creada por el script fallaba. Si tienes un volumen viejo: `docker compose down -v && docker compose up -d`.
- Las migraciones dan el mismo esquema que el script (comparado con `pg_dump --schema-only`, mismos nombres de constraints). Si cambias una tabla, actualiza migración, script y `docs/base-de-datos.md` en el mismo commit.
- Las pruebas corren contra PostgreSQL, en la base `riesgo_academico_test` (la crea `tests/bootstrap.php`). Nunca tocan la de desarrollo. SQLite no sirve: las migraciones usan `CHECK`, índices parciales y `tsvector`.
- Usuarios demo (contraseña `password`): `admin@demo.test`, `tutor@demo.test`, `estudiante@demo.test`.
- `training_samples`: 395 filas del CSV de UCI, 316 `train` y 79 `test` (partición fija con semilla 42).
- `DocumentIngestor` (`app/Services/Docs/`) divide un `.md` por encabezados `##`; lo usan el `DocumentSeeder` y debe reutilizarlo `docs:ingest` (fase 5). Los documentos están en `storage/app/docs/`.
- `search_vector` es una columna generada: nunca se asigna desde Eloquent.

**Fase 2**
- Entrenar: `docker compose exec app php artisan ml:train`. Genera `storage/app/models/riesgo-academico-1.0.N.rbx` (clasificador) y `...scaler.rbx` (estandarizador); los dos son necesarios. Esa carpeta no se versiona (`storage/app/.gitignore`), así que cada quien corre `ml:train` después de `migrate:fresh --seed`. Métricas de referencia: accuracy ≈ 0.90, F1 de la clase `fail` ≈ 0.84 (79 muestras de prueba).
- En `ml_models.metrics`, precisión/recall/F1 son de la clase **`fail`** (estudiante en riesgo); la matriz usa `fail` como positivo.
- `PredictionService::run()` es el punto único para predecir y registrar en `predictions`; lo usan `POST /api/v1/predict` y el formulario `/predictions`. `RiskPredictor` solo carga el modelo activo y predice.
- API: `Authorization: Bearer $PREDICTION_API_TOKEN`. Respuesta `{label, probability, model_version, prediction_id}`. Acepta `student_id` y `agent_run_id` opcionales para enlazar la predicción (el agente los usará). Sin token (o token vacío en `.env`) responde 401, datos fuera de rango 422, sin modelo activo 503 (y registra la fila con `status = error`).
- `PREDICTION_FORCE_FAIL=true` responde 503 **antes** de validar y sin registrar nada (simula el servicio caído). Para activarlo hay que reiniciar el contenedor: `docker compose restart app`.
- `rubix/ml` avisa que falta la extensión Tensor de C (`E_USER_WARNING`) y Laravel lo vuelve excepción; `RubixSupport::quiet()` ignora solo ese aviso. Funciona igual, solo más lento (entrena en unos 3 s).
- **Corregido después de la fase 8:** el servidor ya no se lanza con `artisan serve` sino con `php -S` directo (`docker/entrypoint.sh`, desde `public/`, con `PHP_CLI_SERVER_WORKERS` por defecto 4). `artisan serve` no le pasaba la variable al servidor si estaba comentada en `.env`, el servidor quedaba con un solo proceso y la llamada anidada de `PredictRiskTool` a `/api/v1/predict` agotaba el tiempo («No se pudo conectar con el servicio de predicción»). Tras actualizar hay que reconstruir: `docker compose up -d --build`. Los cambios en `.env` siguen requiriendo `docker compose restart app`.
- `PREDICTION_API_URL` queda en `http://localhost:8000/api/v1/predict`: dentro del contenedor `localhost:8000` es el propio servidor.
- Los mensajes de validación en español están en `lang/es/validation.php` (solo las reglas que usamos; agrega las que falten).
- Las pruebas de ML entrenan un modelo real en `storage/app/models/testing/` y lo borran al terminar (`tests/Concerns/TrainsModel.php`).

**Fase 3**
- Para probar con Groq en vivo (desde la fase 5) cada quien pone en su `.env`: `LLM_PROVIDER=groq`, `LLM_BASE_URL=https://api.groq.com/openai/v1`, `LLM_MODEL=<modelo de console.groq.com/docs/models>` y `LLM_API_KEYS=<clave1,clave2,clave3>` (o `LLM_API_KEY=<una clave>`). Las claves solo viven en `.env` (no se versiona) y nunca se escribe en `agent_steps` ni en los mensajes de error. Las pruebas usan `Http::fake()` y no necesitan clave. Tras cambiar `.env`: `docker compose restart app`.
- **Rotación de claves (varias API keys de Groq):** pon `LLM_API_KEYS=clave1,clave2,clave3` en tu `.env` (en orden de uso; `LLM_API_KEY` sigue valiendo para una sola y se agrega al final si no está repetida). Cada solicitud usa la primera clave disponible. Si responde **429** (límite agotado) pasa a la siguiente en la misma solicitud, y si responde **401/403** (rechazada) también. La clave agotada queda en **descanso en la caché** el tiempo del header `Retry-After` (60 s si no viene; mínimo 1 s, máximo 24 h; 1 h si fue rechazada), así las siguientes solicitudes ni la prueban; al terminar el descanso vuelve a usarse desde la primera. Si todas descansan, `LlmRequestException` con un mensaje claro (cuántas, y en cuántos segundos vuelve la primera) y **sin hacer peticiones**. Los 5xx y timeouts son del proveedor, no de la clave: no las queman. En `storage/logs/laravel.log` queda un aviso con el **número** de la clave (nunca su valor). Cada integrante pone sus claves en su propio `.env`; no las compartan por el repositorio.
- **Modelo probado en vivo:** `LLM_MODEL=openai/gpt-oss-120b` (Groq, probado con las 3 claves del equipo: texto, JSON del router y extracción de variables correctos). `llama-3.3-70b-versatile` aparece en la documentación pero responde **404** con estas cuentas (está marcado "Enterprise"). Antes de elegir otro modelo, lista los disponibles para tu clave con `GET {LLM_BASE_URL}/models`; solo sirven los de chat (los `whisper`, `orpheus` y `prompt-guard` no).
- `LlmClient` (`app/Services/Llm/`) habla el formato `/chat/completions` (compatible con OpenAI), así que sirve con cualquier proveedor con ese formato. `text()` y `json()` devuelven un `LlmResult` (contenido, `data`, tokens, ms, intentos).
- `json($system, $user, $schemaHint)`: `$schemaHint` son **reglas del Validator de Laravel** (ver `Prompts::routerSchema()`, etc.). Pide `response_format: json_object`, acepta JSON dentro de bloques ```json y, si no es JSON o no cumple las reglas, reintenta **una vez** diciéndole al modelo qué falló; si vuelve a fallar lanza `LlmInvalidOutputException`.
- Dos reintentos distintos: de transporte (timeout, 429, 5xx: una vez, espera `LLM_RETRY_DELAY_MS`) y de JSON inválido (una vez). Los 4xx (clave inválida, modelo inexistente) no se reintentan. Los tokens se suman entre intentos, incluso cuando falla.
- Excepciones: `LlmConfigurationException` (falta algo en `.env`, falla antes de hacer la petición), `LlmRequestException`, `LlmInvalidOutputException`; todas extienden `LlmException` y traen los tokens gastados.
- `AgentLogger`: una instancia por ejecución. `start($mensajeUsuario)`, `setRoute()`, `llm()` y `tool()` (envuelven la llamada, miden tiempo y registran también los errores, y relanzan), `record()` para decisiones y validaciones, y `finish($status, $respuesta, $error, $toolCalls)`. Enmascara claves sensibles (`api_key`, `authorization`, `token`, `password`...) a cualquier profundidad. `tool()` enlaza el paso a la predicción si la salida trae `prediction_id`.
- `AgentLimits::consume()` va **justo antes** de cada herramienta; lanza `ToolLimitExceeded` en la llamada número `AGENT_MAX_TOOL_CALLS + 1` (por defecto, la cuarta). El orquestador (fase 4 y 5) debe convertir eso en `status = limit_reached` y pasar `$limits->count()` a `finish()`.
- `Prompts` incluye router, extracción de variables, consultas al reglamento (ruta documental y de riesgo) y redacción de respuestas. `featuresSchema()` valida solo forma y tipo (admite `null` = dato faltante); los **rangos** (`study_time` 1 a 4, etc.) se validan aparte, antes de llamar al modelo, en la fase 5. Una prueba comprueba que los ejemplos JSON de los prompts cumplen su propio esquema.
- Configuración en `config/llm.php` y `config/agent.php` (`AGENT_MAX_TOOL_CALLS`, umbral de confianza 0.6, largo máximo del mensaje 1000).

**Fase 4**
- Punto de entrada: `AgentOrchestrator::ask($conversation, $texto)` (crea el mensaje del usuario y lo procesa) o `handle($mensajeGuardado)`. Devuelve el mensaje de respuesta del asistente; su ejecución es `AgentRun::where('response_message_id', $respuesta->id)`. **Nunca lanza excepciones**: ante cualquier falla responde con un mensaje claro y marca la ejecución.
- Pasos que deja en `agent_steps` en una ejecución normal: `validate_message` (validation) → `classify_intent` (router, llamada al LLM) → `route_decision` (router, decisión) → pasos del especialista. Si el mensaje es inválido solo queda el primero, sin llamar al LLM.
- Validación: el mensaje debe tener de 1 a 1000 caracteres (`config('agent.max_message_length')`, cuenta caracteres, no bytes). Si no, responde pidiendo escribir o resumir, con ruta `ask_info` y estado `completed`.
- `IntentRouter`: el LLM devuelve `{intent, confidence, reason}`. Si `confidence < 0.6` (`config('agent.min_confidence')`; 0.6 exacto sí pasa) la ruta se cambia a `ask_info`; `route_decision` guarda `low_confidence`. El router recibe también el **último mensaje del asistente** como contexto, para que "tengo 4 faltas" tras una pregunta del agente se entienda como `risk_assessment`.
- Estados de la ejecución: `completed`; `failed` (LLM caído o sin configurar, JSON inválido tras reintentar, error inesperado; el detalle técnico va en `error_message`, nunca al usuario); `limit_reached` (`ToolLimitExceeded`, con `tool_calls_count` = tope). La ruta de una ejecución fallida es la última registrada (`null` si falló el router).
- Especialistas (`app/Services/Agent/Specialists/`, interfaz `Specialist::handle(AgentContext, IntentDecision): AgentReply`): `OutOfScopeFlow` (respuesta fija, sin herramientas), `AskInfoFlow` (aclaración del router) y, **hasta la fase 5, marcadores** `RiskAssessmentFlow` y `RegulationQueryFlow` que responden "todavía no está habilitada" y dejan la ejecución en `failed` (no simulan predicciones). Un especialista puede cambiar la ruta final devolviendo otra en su `AgentReply` (p. ej. de `risk_assessment` a `ask_info` o `service_error`).
- Los especialistas se resuelven con el contenedor (`app(RiskAssessmentFlow::class)`), así las pruebas los reemplazan con `$this->app->bind(...)`. Antes de cada herramienta hay que llamar a `$ctx->limits->consume()`.
- Probado en vivo con Groq (`openai/gpt-oss-120b`, ~0.7 a 2 s y ~600 tokens por clasificación): TC-01, TC-02 y TC-04 se rutean como se espera. **TC-03** ("Saqué 8 en el primer parcial...") el router lo manda a `risk_assessment` (correcto: sí es una evaluación de riesgo); la ruta final `ask_info` la debe fijar `RiskAssessmentFlow` en la fase 5 al detectar variables faltantes.
- Pruebas: `tests/Concerns/FakesLlm.php` (LLM falso y `routerReply()`), `IntentRouterTest` y `AgentOrchestratorTest`.

**Fase 5**
- `docs:ingest` (`IngestDocuments`) carga todos los `.md` de `config('agent.docs_path')` (`storage/app/docs/`) con `DocumentIngestor`; el tipo sale del nombre (`reglamento*`, `guia*`, `faq*`). Hay `reglamento.md` (5 secciones `##`) y `guia-estudio.md` (3). Es idempotente: reemplaza los fragmentos. Corre `docs:ingest` después de `migrate:fresh --seed`.
- `SearchDocsTool` hace la búsqueda de texto completo (`websearch_to_tsquery('spanish')`, `ts_rank`) y devuelve fragmentos con lo necesario para citar la sección. Consulta vacía o sin resultados devuelve lista vacía; la entrada hostil se maneja sin romper la consulta.
- `PredictRiskTool` llama por HTTP a `PREDICTION_API_URL` con el token. `call()` gasta una llamada de herramienta (`AgentLimits`) y queda en `agent_steps` enlazada a la fila de `predictions`. Si el servicio responde 4xx/5xx, no conecta o devuelve un formato inesperado, lanza `PredictionServiceException` (nunca se inventa un resultado).
- `RiskAssessmentFlow` (prompt chaining): extrae variables (LLM, JSON) y las fusiona con `conversations.pending_slots` (`{collected, missing}`) → valida rangos antes de predecir → si faltan o son inválidas: ruta `ask_info`, estado `awaiting_info`, pide los datos → predicción → LLM formula la consulta al reglamento con etiqueta y probabilidad (si falla, consulta de respaldo) → búsqueda → LLM redacta con resultado real, 2 o 3 acciones y sección citada. Tras predecir, `pending_slots` queda en `null` y la conversación `active`. Si el servicio falla: ruta `service_error`, mensaje claro, los datos se conservan y el usuario puede escribir "reintentar".
- `RegulationQueryFlow`: LLM formula la consulta → búsqueda → LLM redacta y cita la sección. Sin fragmentos relevantes lo dice, no inventa.
- `AnswerGuard` verifica y completa la respuesta que redactó el LLM (no la bloquea ni la reescribe): si no menciona la probabilidad real del modelo, o no cita una sección que de verdad se recuperó, agrega de forma determinista «Resultado del modelo (versión X)…» y/o «Fuente: documento, sección «…»». El paso `verify_answer` guarda `has_result`, `has_citation` y `appended`.
- Pruebas: `RiskAssessmentFlowTest`, `RegulationQueryFlowTest`, `SearchDocsToolTest`, `PredictRiskToolTest`, `IngestDocumentsTest`, `AnswerGuardTest` (171 pruebas en total). Nota: `jsonb` no conserva el orden de las claves y un segundo `Http::fake()` no reemplaza al primero (usa `Http::sequence()`).

**Fase 6**
- Rutas (todas con login): `GET/POST /chat` (lista y nueva conversación con su primer mensaje), `GET/POST /chat/{conversation}` (ver y enviar mensaje), `GET /runs` y `GET /runs/{id}`. Sin JavaScript: cada mensaje es un POST y la respuesta tarda lo que tarden las llamadas al LLM (unos segundos).
- `ChatController` pasa cada mensaje por `AgentOrchestrator::ask()`. Cada usuario solo ve sus conversaciones (las de otros dan 404). `ChatMessageRequest` valida 1 a 1000 caracteres antes de tocar el agente (el orquestador igual revalida).
- Bajo cada respuesta del asistente hay un enlace "ver registro" a `/runs/{id}` (usa `Message::producedByRun`).
- `/runs`: tabla con ruta, estado, herramientas, tokens y fecha. `/runs/{id}`: metadatos, mensaje, respuesta y cada `agent_step` plegable (patrón, tipo, estado, ms, tokens, entrada y salida en JSON; los pasos con error vienen abiertos y los de predicción muestran la fila de `predictions`). Visibilidad: admin y tutor ven todas las ejecuciones; el estudiante solo las de sus conversaciones.
- Pruebas: `ChatAndRunsTest` (179 pruebas en total). Estilos nuevos al final de `public/css/app.css`.

**Fase 7**
- `php artisan agent:test-cases [--only=TC-03] [--export=ruta.json]` ejecuta los casos de `test_cases` contra el agente **real** (Groq y servicio de predicción reales). Cada caso va en una conversación nueva del primer usuario `student` (el demo). Guarda `observed_result`, `agent_run_id`, `passed` y `executed_at`; sale con código 1 si algún caso falla.
- `passed` se calcula con comprobaciones objetivas por escenario (ruta final, estado de la ejecución, pasos `predict_risk` y `search_docs`, sección citada, `awaiting_info`, sin predicción inventada), no con comparación de texto. Están en `RunTestCases::checks()`.
- **TC-05:** si `PREDICTION_FORCE_FAIL=true` en `.env`, usa el 503 real del servicio; si no, apunta temporalmente `prediction.url` a un puerto cerrado (conexión rechazada) y lo anota en `service_mode`. Para el escenario oficial: pon la variable en `true`, `docker compose restart app`, corre `agent:test-cases --only=TC-05` y devuélvela a `false`. Con la variable activa TC-01 falla (es lo esperado).
- Resultado de la última ejecución (Groq `openai/gpt-oss-120b`): **5 de 5 casos aprobados**. TC-05 se verificó en las dos modalidades.
- Evidencia: `docs/Matriz-de-pruebas.docx` (documentación técnica en Word: ficha, metodología, matriz, detalle por caso con respuesta, comprobaciones y pasos, conclusiones y cómo reproducir) y `docs/evidencias/matriz-pruebas.json` (datos crudos). Cada ejecución aparece en `/runs`. Ojo: `migrate:fresh --seed` reinicia `test_cases` y los `agent_run_id` dejan de existir; el Word y el JSON son la copia permanente.
- Las respuestas del LLM no son deterministas: la redacción cambia entre ejecuciones, las rutas y comprobaciones deberían mantenerse. Si regeneras la evidencia, hay que regenerar el Word (no está automatizado en el repo).
- Pruebas: `RunTestCasesCommandTest` (182 pruebas en total).

**Fase 8**
- `README.md` reescrito: requisito único Docker Desktop, puesta en marcha paso a paso, configuración del LLM, rutas de la app, pruebas, documentación y solución de problemas.
- `docs/diagramas/` tiene los 5 diagramas en PNG (vista general por patrón, arquitectura, flujo detallado, secuencia de la ruta de riesgo y modelo de datos). `docs/diagrama-flujo.md` tiene los mismos en Mermaid (editables; se ven en GitHub y en la vista previa de VS Code). Los PNG se generaron con un script SVG fuera del repo: si cambias el flujo, hay que redibujarlos a mano o ajustar el Mermaid.
- `docs/Informe-tecnico.docx` (20 páginas aprox.): resumen, cumplimiento de requisitos, arquitectura, patrones (justificación, dónde actúa cada uno, flujo, secuencia), servicio de predicción y métricas, RAG, datos y trazabilidad, control de riesgos, pruebas (5 de 5), decisiones y limitaciones, declaración de uso de IA y apéndice de comandos. Los números del informe salen de `docs/evidencias/matriz-pruebas.json`: si repites las pruebas, hay que regenerar el Word. Tras abrirlo en Word, el índice se actualiza con clic derecho, «Actualizar campo».
- `docs/guion-defensa.md`: guion de 2 minutos (caso de riesgo en vivo, vista de registro, una frase por patrón) y respuestas cortas a preguntas probables.
- Correcciones a las notas anteriores detectadas al revisar el código: `AnswerGuard` no bloquea ni reescribe, **completa** la respuesta con el resultado real y la sección si el LLM los omitió (ver Fase 5); `service_error` no es una intención del router, la fija `RiskAssessmentFlow`; en `agent_steps.pattern` existe un cuarto valor `validation` (no es un patrón agéntico) que usan `validate_message`, `validate_features` y `verify_answer`.
- Se ignoran los temporales de Word (`~$*`) en `.gitignore`. La carpeta `Base/` de la raíz es una copia de los archivos de diseño iniciales (`base-de-datos.md` y el script SQL); los vigentes son `docs/base-de-datos.md` y `database/sql/schema-postgres.sql`.

**Rediseño de la interfaz (posterior a la fase 8)**
- No se descargaron skills ni paquetes de terceros: se rediseñó con Blade y CSS propio (`public/css/app.css`, con secciones numeradas: tokens, base, shell, componentes, inicio, chat, predicción, registros, acceso, responsive). Tema claro y oscuro (`prefers-color-scheme`), un solo color de acento y colores semánticos aparte (ok, aviso, error, info); en la línea de tiempo de `/runs/{id}` cada patrón tiene su color.
- Layouts: `layouts/app` (barra lateral con Inicio, Asistente, Predicción y Registros) y `layouts/guest` (login y registro). Parciales en `resources/views/partials/` (`icon`, `pager`); el chat usa `chat/composer`.
- Inicio (`/`, `HomeController`): resumen de ejecuciones, accesos a cada apartado y modelo activo. Cada rol ve sus cifras: el estudiante solo las suyas (`AgentRun::visibleTo($user)`).
- `/runs` admite filtros `?route=` y `?status=` (validados con los enums; un valor inválido da error de validación) y pagina de 20 en 20.
- `App\Support\Labels` traduce rutas, estados, patrones y roles a etiquetas en español (en pantalla se muestra la etiqueta y, en `/runs`, también el valor técnico). `App\Support\ChatText` convierte la respuesta del agente (Markdown mínimo) en HTML seguro: escapa todo primero.
- El chat acepta `?prompt=` para precargar un ejemplo; hay un poco de JavaScript opcional (bajar al último mensaje, estado «Enviando…», Ctrl+Enter). Sin JavaScript sigue funcionando.
- Pruebas nuevas: `ChatTextTest`, `DashboardAndFiltersTest` (191 en total).
- Repositorio: `https://github.com/luisrepo25/gabriel.git`. La carpeta `Base/` se quitó del repositorio y está en `.gitignore` (los vigentes son `docs/base-de-datos.md` y `database/sql/schema-postgres.sql`). El `.gitignore` excluye `.env`, credenciales, modelos entrenados, `vendor` y configuración de editores.

### Fase 0: Arranque con Docker
Todo se corre dentro de Docker para que Luis y su colaborador tengan el mismo PHP, extensiones, Composer y PostgreSQL. No se instala PHP ni Postgres en la máquina.
- [x] Copiar al repo `Dockerfile`, `docker-compose.yml`, `.dockerignore`, `docker/entrypoint.sh` y `database/sql/schema-postgres.sql`.
- [x] `docker compose up -d --build` (la primera vez el contenedor `app` queda esperando porque aún no hay Laravel).
- [x] Instalar Laravel 13 dentro del contenedor, sin pisar los archivos de Docker:
      `docker compose exec app bash -c "composer create-project laravel/laravel:^13.0 /tmp/laravel && cp -rn /tmp/laravel/. ."`
- [x] En `.env` y `.env.example`: `DB_CONNECTION=pgsql`, `DB_HOST=db`, `DB_PORT=5432`, `DB_DATABASE=riesgo_academico`, `DB_USERNAME=riesgo`, `DB_PASSWORD=riesgo`, más las variables del punto 2.
- [x] `docker compose restart app` y abrir http://localhost:8000.
- [x] Commitear `composer.lock`: es lo que fija la versión exacta de Laravel y de cada paquete para todo el equipo.
- [x] Layout Blade base y autenticación simple (login, logout, registro) con controladores propios.
- [x] Commit `fase 0: proyecto base dockerizado`.

### Fase 1: Base de datos
- [x] Migraciones que reproduzcan exactamente `database/sql/schema-postgres.sql` (orden de `docs/base-de-datos.md` §4). Lo que Blueprint no cubre va con `DB::statement`: la columna generada `search_vector`, el índice GIN, el índice único parcial de `ml_models` y el `CHECK` de `predictions`.
- [x] Ajustar las migraciones por defecto de Laravel (users, sessions, password_reset_tokens) para que coincidan con el script; dejar `cache` y `jobs` como vienen.
- [x] Comprobar: `php artisan migrate:fresh --seed` debe dejar el mismo esquema que el script (comparar con `pg_dump --schema-only`).
- [x] Modelos Eloquent con `$fillable`, `$casts` (JSON → array, enums → enums de PHP en `app/Enums`) y relaciones.
- [x] Seeders y factories de §5 (el CSV de UCI usa `;` como separador).
- [x] `php artisan migrate:fresh --seed` funciona sin errores.

### Fase 2: Proyecto raíz (modelo y servicio de predicción)
- [x] `php artisan ml:train`: entrena con `split = train`, evalúa con `split = test`, guarda modelo y métricas en `ml_models`, marca la versión activa.
- [x] `RiskPredictor`: carga el modelo activo y devuelve `{label, probability, model_version}`.
- [x] `POST /api/v1/predict` con `PredictRequest`, protegido con un token simple (`PREDICTION_API_TOKEN`). Registra en `predictions`.
- [x] Formulario web `/predictions` (la "app del primer parcial") que usa el mismo servicio.
- [x] Variable `PREDICTION_FORCE_FAIL=true` que hace responder 503 al endpoint (para el caso de prueba de fallo).
- [x] Pruebas de la API (válido, inválido, falla forzada).
- [x] Commit y **tag `base-v1.0`**: esta es la "versión del proyecto base" que pide el enunciado.

### Fase 3: Infraestructura del agente
- [x] `LlmClient::json(string $system, string $user, array $schemaHint)` y `LlmClient::text(...)`, con timeout, un reintento y conteo de tokens.
- [x] `AgentLogger`: abre `agent_runs`, agrega `agent_steps` con `pattern`, `type`, `name`, `input`, `output`, `duration_ms`, y cierra la ejecución.
- [x] `AgentLimits`: cuenta llamadas a herramientas y lanza `ToolLimitExceeded`.
- [x] Prompts centralizados en `Prompts.php`, en español, con ejemplos de salida JSON.

### Fase 4: Patrón Router y especialistas
- [x] `IntentRouter` con las 4 intenciones; si `confidence < 0.6`, pide aclaración (`ask_info`).
- [x] `OutOfScopeFlow` y el despacho en `AgentOrchestrator`.
- [x] Pruebas con `Http::fake()` para cada intención.

### Fase 5: Patrón Prompt chaining (ruta de riesgo y ruta documental)
- [x] `IngestDocuments` (`php artisan docs:ingest`) y al menos un reglamento de ejemplo en `storage/app/docs/` con secciones `##` (asistencia, recuperación, tutorías, hábitos de estudio).
- [x] `PredictRiskTool` llama al endpoint por HTTP (no a la clase directamente), para que el servicio sea una herramienta real y su falla sea visible.
- [x] `RiskAssessmentFlow` completo, incluido `pending_slots` para solicitudes incompletas.
- [x] `RegulationQueryFlow`.
- [x] Manejo de error del servicio → ruta `service_error` con mensaje claro.

### Fase 6: Interfaz web
- [x] `/chat`: lista de conversaciones y chat (formulario POST simple, sin JavaScript obligatorio).
- [x] `/runs` y `/runs/{id}`: tabla con ruta, estado y herramientas, y detalle paso a paso de `agent_steps`. Esta vista se usa en la defensa.
- [x] Mostrar en cada respuesta del agente un enlace "ver registro".

### Fase 7: Pruebas y evidencias
- [x] `php artisan agent:test-cases`: ejecuta los 5 casos de `test_cases`, guarda resultado observado, `agent_run_id` y `passed`.
- [x] Los cinco escenarios: (1) válido con modelo, (2) consulta de reglamento (otra ruta), (3) incompleto, (4) fuera de alcance, (5) fallo del servicio (`PREDICTION_FORCE_FAIL=true`).
- [x] Exportar la matriz como documentación técnica en Word: `docs/Matriz-de-pruebas.docx` (decisión de Luis: formal, en Word y no en Markdown). La evidencia cruda queda en `docs/evidencias/matriz-pruebas.json`.

### Fase 8: Entrega
- [x] README: requisito único Docker Desktop; pasos `docker compose up -d --build`, `migrate:fresh --seed`, `ml:train`, `docs:ingest`; cómo correr pruebas y casos (todo con `docker compose exec app`).
- [x] `docs/diagrama-flujo.md` (Mermaid, con enlaces a las imágenes) e informe técnico en Word `docs/Informe-tecnico.docx` (decisión de Luis: formal, en Word y no `informe.md`): justificación de patrones, dónde actúa cada uno, matriz de pruebas, declaración de uso de asistentes de IA.
- [x] Guion de defensa de 2 minutos: 1 caso de riesgo en vivo + vista de registro + 1 frase por patrón.

## 6. Entorno Docker y comandos

| Servicio | Imagen | Puerto en el host | Notas |
| --- | --- | --- | --- |
| `app` | PHP 8.3 CLI + pdo_pgsql, intl, zip, bcmath + Composer 2 | 8000 | código montado en `/var/www/html`, corre como el UID del host |
| `db` | postgres:16-alpine | 5433 | usuario/clave/base: `riesgo` / `riesgo` / `riesgo_academico`; datos en el volumen `pgdata` |

- El script `database/sql/schema-postgres.sql` es solo referencia: ya no se monta en el contenedor `db` (desde la fase 1 mandan las migraciones). Con la base vacía, `migrate:fresh --seed` crea todo. Nota: en Laravel 13 `migrate:fresh` solo borra tablas si ya existe la tabla `migrations`, por eso el script no debe cargarse automáticamente.
- Para empezar la base desde cero: `docker compose down -v && docker compose up -d`.
- Las variables `DB_*` del `docker-compose.yml` tienen prioridad sobre las del `.env`.
- Ejecuta **todos** los comandos de PHP, Composer y Artisan dentro del contenedor, nunca en el host.

```bash
docker compose up -d --build                     # levantar (primera vez o tras cambiar el Dockerfile)
docker compose exec app php artisan migrate:fresh --seed
docker compose exec app php artisan ml:train
docker compose exec app php artisan docs:ingest
docker compose exec app php artisan test
docker compose exec app php artisan agent:test-cases
docker compose exec app composer require rubix/ml
docker compose exec db psql -U riesgo -d riesgo_academico   # consola SQL
docker compose logs -f app
docker compose down                              # apagar (los datos quedan en el volumen)
```

## 7. Cómo trabajar conmigo (Claude)

- Antes de escribir código de una fase, resume en 3 a 5 líneas qué vas a crear.
- Cambios pequeños y verificables; no reescribas archivos que no son de la fase.
- Si algo del enunciado o de este archivo es ambiguo, pregunta en vez de suponer.
- Historial de autoría: commits pequeños y descriptivos; no reescribir historia.
- Al cerrar cada fase, actualiza este archivo (casillas, tabla de estado y notas del colaborador) antes del commit.

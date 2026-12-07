# Diseño de base de datos: Asistente de Riesgo Académico

Motor: **PostgreSQL 14+** (búsqueda de texto completo en español con `tsvector` + índice GIN, y columnas `JSONB` para el registro).
Script listo para correr: `database/sql/schema-postgres.sql` (crea las 14 tablas y carga datos de demo). Probado en PostgreSQL 16.
Enums: `VARCHAR` + `CHECK`, igual que los genera Laravel en pgsql. JSON: `JSONB`.
Convención: tablas y columnas en `snake_case` en inglés (convención Laravel), comentarios en español.
Todas las tablas llevan `id` (BIGSERIAL) y `created_at` / `updated_at`, salvo que se indique.

## 1. Vista general por módulo

| Módulo | Tablas | Para qué sirve en el enunciado |
| --- | --- | --- |
| Acceso | `users`, `password_reset_tokens`, `sessions` | Usuarios de la app web (estudiante, tutor, admin). |
| Dominio académico | `students` | Estudiante sobre el que se consulta el riesgo (opcional: el agente también acepta datos sueltos). |
| Modelo de ML (proyecto raíz) | `ml_models`, `training_samples`, `predictions` | El "servicio de predicción" que el agente usa como herramienta. |
| Conocimiento (RAG) | `documents`, `document_chunks` | Reglamento académico y guías de estudio para el flujo documental. |
| Conversación | `conversations`, `messages` | Acceso al agente desde la app web; guarda el pedido de datos faltantes. |
| Registro del agente | `agent_runs`, `agent_steps` | Ruta elegida, herramientas ejecutadas, resultados y errores (reproducibilidad). |
| Pruebas | `test_cases` | Matriz de 5+ casos: entrada, esperado, observado, enlace al registro. |

## 2. Diagrama entidad-relación

```mermaid
erDiagram
    users ||--o{ students : "tutor de"
    users ||--o{ conversations : inicia
    students ||--o{ predictions : "tiene"
    ml_models ||--o{ predictions : genera
    ml_models ||--o{ training_samples : "entrenado con"
    conversations ||--o{ messages : contiene
    conversations ||--o{ agent_runs : dispara
    messages ||--o| agent_runs : "origina"
    agent_runs ||--o{ agent_steps : registra
    agent_runs ||--o{ predictions : "usa"
    agent_steps ||--o| predictions : "llamada al modelo"
    documents ||--o{ document_chunks : "se divide en"
    agent_runs ||--o| test_cases : "evidencia de"
```

## 3. Tablas

### 3.1 `users`
Tabla estándar de Laravel más un rol.

| Columna | Tipo | Notas |
| --- | --- | --- |
| name | VARCHAR(120) | |
| email | VARCHAR(190) UNIQUE | |
| password | VARCHAR(255) | |
| role | ENUM('student','tutor','admin') | default `student` |
| email_verified_at, remember_token | estándar Laravel | |

### 3.2 `students`

| Columna | Tipo | Notas |
| --- | --- | --- |
| user_id | FK → users NULL | si el estudiante tiene cuenta |
| tutor_id | FK → users NULL | tutor que lo sigue |
| code | VARCHAR(30) UNIQUE | código o matrícula |
| full_name | VARCHAR(150) | |
| program | VARCHAR(120) | carrera |
| semester | SMALLINT | |

### 3.3 `ml_models`
Versiones del modelo entrenado. Solo una activa a la vez.

| Columna | Tipo | Notas |
| --- | --- | --- |
| name | VARCHAR(80) | p. ej. `riesgo-academico` |
| version | VARCHAR(20) | p. ej. `1.0.0`; UNIQUE(name, version) |
| algorithm | VARCHAR(60) | p. ej. `LogisticRegression` |
| features | JSONB | lista ordenada de variables de entrada |
| metrics | JSONB | accuracy, precision, recall, f1, matriz de confusión |
| file_path | VARCHAR(255) | ruta del modelo serializado en `storage/app/models` |
| is_active | BOOLEAN | default false; solo uno activo por `name` |
| trained_at | TIMESTAMP | |

### 3.4 `training_samples`
Dataset importado (UCI Student Performance, adaptado). Sirve para entrenar y para mostrar trazabilidad.

| Columna | Tipo | Notas |
| --- | --- | --- |
| source | VARCHAR(40) | `uci-mat`, `uci-por`, `manual` |
| study_time | SMALLINT | 1 a 4 (horas semanales en rangos) |
| failures | SMALLINT | materias reprobadas previas, 0 a 4 |
| absences | SMALLINT | inasistencias |
| grade_1 | NUMERIC(4,2) | nota primer parcial, 0 a 20 |
| grade_2 | NUMERIC(4,2) | nota segundo parcial, 0 a 20 |
| final_grade | NUMERIC(4,2) | nota final original |
| passed | BOOLEAN | etiqueta: `final_grade >= 10` |
| split | ENUM('train','test') | partición fija para reproducir métricas |

> Las cinco variables (`study_time`, `failures`, `absences`, `grade_1`, `grade_2`) son las entradas del modelo. Si se cambian, cambiar también `ml_models.features` y la validación del agente.

### 3.5 `predictions`
Cada llamada al servicio de predicción, venga de la app o del agente.

| Columna | Tipo | Notas |
| --- | --- | --- |
| ml_model_id | FK → ml_models | |
| student_id | FK → students NULL | |
| agent_run_id | FK → agent_runs NULL | NULL si se llamó desde el formulario clásico |
| input | JSONB | las cinco variables enviadas |
| predicted_label | ENUM('pass','fail') NULL | NULL si hubo error |
| probability | NUMERIC(5,4) NULL | probabilidad de la clase predicha |
| status | ENUM('ok','error') | |
| error_message | VARCHAR(255) NULL | |
| latency_ms | INTEGER | |

Índices: (`agent_run_id`), (`student_id`, `created_at`).

### 3.6 `documents`

| Columna | Tipo | Notas |
| --- | --- | --- |
| title | VARCHAR(200) | p. ej. "Reglamento de evaluación" |
| type | ENUM('regulation','study_guide','faq') | |
| version | VARCHAR(20) | |
| source_path | VARCHAR(255) | archivo original en `storage/app/docs` |

### 3.7 `document_chunks`

| Columna | Tipo | Notas |
| --- | --- | --- |
| document_id | FK → documents ON DELETE CASCADE | |
| section | VARCHAR(200) | título de la sección, para citarla en la respuesta |
| position | SMALLINT | orden dentro del documento |
| content | TEXT | fragmento de 300 a 800 palabras |

Columna generada `search_vector TSVECTOR` = `section` (peso A) + `content` (peso B) con configuración `spanish`, e índice GIN. La recuperación usa `search_vector @@ websearch_to_tsquery('spanish', ...)` ordenado por `ts_rank` (sin base vectorial, para mantener "Laravel puro"). Unir términos con `or` para que no exija todas las palabras.

### 3.8 `conversations`

| Columna | Tipo | Notas |
| --- | --- | --- |
| user_id | FK → users | |
| student_id | FK → students NULL | si la conversación es sobre un estudiante |
| title | VARCHAR(150) NULL | |
| status | ENUM('active','awaiting_info','closed') | `awaiting_info` cuando el agente pidió datos |
| pending_slots | JSONB NULL | datos ya obtenidos y faltantes para completar la predicción |

### 3.9 `messages`

| Columna | Tipo | Notas |
| --- | --- | --- |
| conversation_id | FK → conversations ON DELETE CASCADE | |
| role | ENUM('user','assistant') | |
| content | TEXT | |

### 3.10 `agent_runs`
Una ejecución del agente por cada mensaje del usuario. Es la fila que se muestra en la defensa.

| Columna | Tipo | Notas |
| --- | --- | --- |
| conversation_id | FK → conversations | |
| message_id | FK → messages | mensaje del usuario que lo disparó |
| response_message_id | FK → messages NULL | respuesta final |
| route | ENUM('risk_assessment','regulation_query','ask_info','out_of_scope','service_error') NULL | decidida por el router (LLM) |
| status | ENUM('running','completed','failed','limit_reached') | |
| llm_provider | VARCHAR(40) | |
| llm_model | VARCHAR(80) | |
| tool_calls_count | SMALLINT | tope configurable (default 3) |
| total_tokens | INTEGER NULL | |
| error_message | TEXT NULL | |
| started_at / finished_at | TIMESTAMP | |

Índices: (`route`), (`status`), (`conversation_id`, `created_at`).

### 3.11 `agent_steps`
Registro detallado, paso a paso. Permite reconstruir la ejecución completa.

| Columna | Tipo | Notas |
| --- | --- | --- |
| agent_run_id | FK → agent_runs ON DELETE CASCADE | |
| step_no | SMALLINT | orden dentro de la ejecución; UNIQUE(agent_run_id, step_no) |
| pattern | ENUM('router','prompt_chaining','tool_use','validation') | qué patrón actúa en este paso |
| type | ENUM('llm_call','tool_call','validation','decision') | |
| name | VARCHAR(60) | p. ej. `classify_intent`, `extract_features`, `predict_risk`, `search_docs`, `write_answer` |
| input | JSONB | prompt o argumentos (sin claves de API) |
| output | JSONB NULL | respuesta del LLM o resultado de la herramienta |
| status | ENUM('ok','error','skipped') | |
| error_message | TEXT NULL | |
| prediction_id | FK → predictions NULL | cuando el paso es la llamada al modelo |
| duration_ms | INTEGER | |
| tokens_in / tokens_out | INTEGER NULL | |

### 3.12 `test_cases`
Matriz de pruebas del informe. Se llena con un comando Artisan que ejecuta cada caso.

| Columna | Tipo | Notas |
| --- | --- | --- |
| code | VARCHAR(10) UNIQUE | `TC-01` … `TC-05` |
| scenario | ENUM('valid_model','other_route','incomplete','out_of_scope','service_failure') | los cinco escenarios del enunciado |
| input | TEXT | mensaje del usuario |
| expected_route | VARCHAR(40) | |
| expected_result | TEXT | |
| observed_result | TEXT NULL | |
| agent_run_id | FK → agent_runs NULL | enlace al registro |
| passed | BOOLEAN NULL | |
| executed_at | TIMESTAMP NULL | |

## 4. Orden de migraciones

1. `users` (ajustar la de Laravel) → 2. `students` → 3. `ml_models` → 4. `training_samples` → 5. `documents` → 6. `document_chunks` → 7. `conversations` → 8. `messages` → 9. `agent_runs` → 10. `predictions` (depende de `agent_runs`) → 11. `agent_steps` (depende de `predictions`) → 12. `test_cases`.

## 5. Seeders

El script SQL ya carga usuarios (contraseña `password`), 5 estudiantes, 2 documentos con 8 fragmentos y los 5 casos de prueba. Los seeders de Laravel deben producir lo mismo:

- `UserSeeder`: un admin, un tutor y un estudiante de demo.
- `StudentSeeder`: 10 estudiantes ficticios.
- `TrainingSampleSeeder`: importa `database/data/student-mat.csv` (UCI, separador `;`) y calcula `passed` y `split` (80/20 con semilla fija).
- `DocumentSeeder`: carga `storage/app/docs/*.md` y los divide en fragmentos por encabezado `##`.
- `TestCaseSeeder`: los cinco casos de prueba con su entrada y resultado esperado.

## 6. Decisiones de diseño

- **Registro en tablas, no solo en archivos de log**: así la defensa puede mostrar la ruta y las herramientas de una ejecución en una vista web, y la matriz de pruebas enlaza a evidencia real.
- **`predictions` separada de `agent_steps`**: el servicio de predicción existe por sí mismo (proyecto raíz) y el agente es un cliente más.
- **`pending_slots` en `conversations`**: guarda qué variables faltan cuando la solicitud está incompleta, para que la siguiente respuesta del usuario complete la predicción.
- **Texto completo de PostgreSQL en lugar de embeddings**: cumple el RAG del ejemplo sin servicios externos. Si luego se quiere búsqueda semántica, se agrega la extensión `pgvector`.
- **Un solo modelo activo**: índice único parcial `ON ml_models(name) WHERE is_active`.
- **Predicción coherente**: `CHECK` que obliga a etiqueta y probabilidad cuando `status = 'ok'`.

-- =====================================================================
-- Asistente de Riesgo Académico: esquema PostgreSQL (14 o superior)
-- Uso:
--   createdb riesgo_academico
--   psql -d riesgo_academico -f schema-postgres.sql
-- El script es re-ejecutable: borra y recrea todas las tablas.
-- Convención Laravel: BIGSERIAL, created_at/updated_at, enums como
-- VARCHAR + CHECK (igual que genera Laravel en pgsql), JSON como JSONB.
-- =====================================================================

BEGIN;

DROP TABLE IF EXISTS test_cases, agent_steps, predictions, agent_runs, messages,
    conversations, document_chunks, documents, training_samples, ml_models,
    students, sessions, password_reset_tokens, users CASCADE;

-- ---------------------------------------------------------------------
-- Acceso (tablas estándar de Laravel + rol)
-- ---------------------------------------------------------------------
CREATE TABLE users (
    id                 BIGSERIAL PRIMARY KEY,
    name               VARCHAR(120) NOT NULL,
    email              VARCHAR(190) NOT NULL UNIQUE,
    email_verified_at  TIMESTAMP(0) NULL,
    password           VARCHAR(255) NOT NULL,
    role               VARCHAR(20)  NOT NULL DEFAULT 'student'
                       CHECK (role IN ('student','tutor','admin')),
    remember_token     VARCHAR(100) NULL,
    created_at         TIMESTAMP(0) NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at         TIMESTAMP(0) NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE password_reset_tokens (
    email       VARCHAR(190) PRIMARY KEY,
    token       VARCHAR(255) NOT NULL,
    created_at  TIMESTAMP(0) NULL
);

CREATE TABLE sessions (
    id             VARCHAR(255) PRIMARY KEY,
    user_id        BIGINT NULL REFERENCES users(id) ON DELETE CASCADE,
    ip_address     VARCHAR(45) NULL,
    user_agent     TEXT NULL,
    payload        TEXT NOT NULL,
    last_activity  INTEGER NOT NULL
);
CREATE INDEX sessions_user_id_index ON sessions(user_id);
CREATE INDEX sessions_last_activity_index ON sessions(last_activity);

-- ---------------------------------------------------------------------
-- Dominio académico
-- ---------------------------------------------------------------------
CREATE TABLE students (
    id          BIGSERIAL PRIMARY KEY,
    user_id     BIGINT NULL REFERENCES users(id) ON DELETE SET NULL,
    tutor_id    BIGINT NULL REFERENCES users(id) ON DELETE SET NULL,
    code        VARCHAR(30)  NOT NULL UNIQUE,
    full_name   VARCHAR(150) NOT NULL,
    program     VARCHAR(120) NOT NULL,
    semester    SMALLINT     NOT NULL CHECK (semester BETWEEN 1 AND 12),
    created_at  TIMESTAMP(0) NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at  TIMESTAMP(0) NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX students_tutor_id_index ON students(tutor_id);

-- ---------------------------------------------------------------------
-- Modelo de ML (proyecto raíz)
-- ---------------------------------------------------------------------
CREATE TABLE ml_models (
    id          BIGSERIAL PRIMARY KEY,
    name        VARCHAR(80)  NOT NULL,
    version     VARCHAR(20)  NOT NULL,
    algorithm   VARCHAR(60)  NOT NULL,
    features    JSONB        NOT NULL,
    metrics     JSONB        NULL,
    file_path   VARCHAR(255) NOT NULL,
    is_active   BOOLEAN      NOT NULL DEFAULT FALSE,
    trained_at  TIMESTAMP(0) NULL,
    created_at  TIMESTAMP(0) NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at  TIMESTAMP(0) NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT ml_models_name_version_unique UNIQUE (name, version)
);
-- Solo un modelo activo por nombre
CREATE UNIQUE INDEX ml_models_one_active_per_name ON ml_models(name) WHERE is_active;

CREATE TABLE training_samples (
    id           BIGSERIAL PRIMARY KEY,
    source       VARCHAR(40)  NOT NULL CHECK (source IN ('uci-mat','uci-por','manual')),
    study_time   SMALLINT     NOT NULL CHECK (study_time BETWEEN 1 AND 4),
    failures     SMALLINT     NOT NULL CHECK (failures BETWEEN 0 AND 4),
    absences     SMALLINT     NOT NULL CHECK (absences BETWEEN 0 AND 93),
    grade_1      NUMERIC(4,2) NOT NULL CHECK (grade_1 BETWEEN 0 AND 20),
    grade_2      NUMERIC(4,2) NOT NULL CHECK (grade_2 BETWEEN 0 AND 20),
    final_grade  NUMERIC(4,2) NOT NULL CHECK (final_grade BETWEEN 0 AND 20),
    passed       BOOLEAN      NOT NULL,
    split        VARCHAR(10)  NOT NULL CHECK (split IN ('train','test')),
    created_at   TIMESTAMP(0) NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at   TIMESTAMP(0) NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX training_samples_split_index ON training_samples(split);

-- ---------------------------------------------------------------------
-- Conocimiento para RAG (búsqueda de texto completo en español)
-- ---------------------------------------------------------------------
CREATE TABLE documents (
    id           BIGSERIAL PRIMARY KEY,
    title        VARCHAR(200) NOT NULL,
    type         VARCHAR(20)  NOT NULL CHECK (type IN ('regulation','study_guide','faq')),
    version      VARCHAR(20)  NOT NULL DEFAULT '1.0',
    source_path  VARCHAR(255) NULL,
    created_at   TIMESTAMP(0) NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at   TIMESTAMP(0) NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE document_chunks (
    id             BIGSERIAL PRIMARY KEY,
    document_id    BIGINT NOT NULL REFERENCES documents(id) ON DELETE CASCADE,
    section        VARCHAR(200) NOT NULL,
    position       SMALLINT NOT NULL,
    content        TEXT NOT NULL,
    search_vector  TSVECTOR GENERATED ALWAYS AS (
                       setweight(to_tsvector('spanish', coalesce(section, '')), 'A') ||
                       setweight(to_tsvector('spanish', coalesce(content, '')), 'B')
                   ) STORED,
    created_at     TIMESTAMP(0) NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at     TIMESTAMP(0) NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT document_chunks_doc_position_unique UNIQUE (document_id, position)
);
CREATE INDEX document_chunks_search_vector_gin ON document_chunks USING GIN (search_vector);

-- ---------------------------------------------------------------------
-- Conversación
-- ---------------------------------------------------------------------
CREATE TABLE conversations (
    id             BIGSERIAL PRIMARY KEY,
    user_id        BIGINT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    student_id     BIGINT NULL REFERENCES students(id) ON DELETE SET NULL,
    title          VARCHAR(150) NULL,
    status         VARCHAR(20) NOT NULL DEFAULT 'active'
                   CHECK (status IN ('active','awaiting_info','closed')),
    pending_slots  JSONB NULL,
    created_at     TIMESTAMP(0) NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at     TIMESTAMP(0) NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX conversations_user_id_index ON conversations(user_id);

CREATE TABLE messages (
    id               BIGSERIAL PRIMARY KEY,
    conversation_id  BIGINT NOT NULL REFERENCES conversations(id) ON DELETE CASCADE,
    role             VARCHAR(10) NOT NULL CHECK (role IN ('user','assistant')),
    content          TEXT NOT NULL,
    created_at       TIMESTAMP(0) NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at       TIMESTAMP(0) NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX messages_conversation_created_index ON messages(conversation_id, created_at);

-- ---------------------------------------------------------------------
-- Registro del agente
-- ---------------------------------------------------------------------
CREATE TABLE agent_runs (
    id                   BIGSERIAL PRIMARY KEY,
    conversation_id      BIGINT NOT NULL REFERENCES conversations(id) ON DELETE CASCADE,
    message_id           BIGINT NOT NULL REFERENCES messages(id) ON DELETE CASCADE,
    response_message_id  BIGINT NULL REFERENCES messages(id) ON DELETE SET NULL,
    route                VARCHAR(30) NULL CHECK (route IN
                         ('risk_assessment','regulation_query','ask_info','out_of_scope','service_error')),
    status               VARCHAR(20) NOT NULL DEFAULT 'running'
                         CHECK (status IN ('running','completed','failed','limit_reached')),
    llm_provider         VARCHAR(40) NOT NULL,
    llm_model            VARCHAR(80) NOT NULL,
    tool_calls_count     SMALLINT NOT NULL DEFAULT 0 CHECK (tool_calls_count >= 0),
    total_tokens         INTEGER NULL,
    error_message        TEXT NULL,
    started_at           TIMESTAMP(0) NOT NULL DEFAULT CURRENT_TIMESTAMP,
    finished_at          TIMESTAMP(0) NULL,
    created_at           TIMESTAMP(0) NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at           TIMESTAMP(0) NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX agent_runs_route_index ON agent_runs(route);
CREATE INDEX agent_runs_status_index ON agent_runs(status);
CREATE INDEX agent_runs_conversation_created_index ON agent_runs(conversation_id, created_at);

CREATE TABLE predictions (
    id               BIGSERIAL PRIMARY KEY,
    ml_model_id      BIGINT NULL REFERENCES ml_models(id) ON DELETE SET NULL,
    student_id       BIGINT NULL REFERENCES students(id) ON DELETE SET NULL,
    agent_run_id     BIGINT NULL REFERENCES agent_runs(id) ON DELETE SET NULL,
    input            JSONB NOT NULL,
    predicted_label  VARCHAR(10) NULL CHECK (predicted_label IN ('pass','fail')),
    probability      NUMERIC(5,4) NULL CHECK (probability BETWEEN 0 AND 1),
    status           VARCHAR(10) NOT NULL CHECK (status IN ('ok','error')),
    error_message    VARCHAR(255) NULL,
    latency_ms       INTEGER NOT NULL DEFAULT 0 CHECK (latency_ms >= 0),
    created_at       TIMESTAMP(0) NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at       TIMESTAMP(0) NULL DEFAULT CURRENT_TIMESTAMP,
    -- una predicción correcta siempre trae etiqueta y probabilidad
    CONSTRAINT predictions_ok_has_result CHECK (
        status = 'error' OR (predicted_label IS NOT NULL AND probability IS NOT NULL)
    )
);
CREATE INDEX predictions_agent_run_id_index ON predictions(agent_run_id);
CREATE INDEX predictions_student_created_index ON predictions(student_id, created_at);

CREATE TABLE agent_steps (
    id             BIGSERIAL PRIMARY KEY,
    agent_run_id   BIGINT NOT NULL REFERENCES agent_runs(id) ON DELETE CASCADE,
    step_no        SMALLINT NOT NULL,
    pattern        VARCHAR(20) NOT NULL
                   CHECK (pattern IN ('router','prompt_chaining','tool_use','validation')),
    type           VARCHAR(20) NOT NULL
                   CHECK (type IN ('llm_call','tool_call','validation','decision')),
    name           VARCHAR(60) NOT NULL,
    input          JSONB NULL,
    output         JSONB NULL,
    status         VARCHAR(10) NOT NULL CHECK (status IN ('ok','error','skipped')),
    error_message  TEXT NULL,
    prediction_id  BIGINT NULL REFERENCES predictions(id) ON DELETE SET NULL,
    duration_ms    INTEGER NOT NULL DEFAULT 0 CHECK (duration_ms >= 0),
    tokens_in      INTEGER NULL,
    tokens_out     INTEGER NULL,
    created_at     TIMESTAMP(0) NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at     TIMESTAMP(0) NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT agent_steps_run_step_unique UNIQUE (agent_run_id, step_no)
);

-- ---------------------------------------------------------------------
-- Matriz de pruebas
-- ---------------------------------------------------------------------
CREATE TABLE test_cases (
    id               BIGSERIAL PRIMARY KEY,
    code             VARCHAR(10) NOT NULL UNIQUE,
    scenario         VARCHAR(20) NOT NULL CHECK (scenario IN
                     ('valid_model','other_route','incomplete','out_of_scope','service_failure')),
    input            TEXT NOT NULL,
    expected_route   VARCHAR(40) NOT NULL,
    expected_result  TEXT NOT NULL,
    observed_result  TEXT NULL,
    agent_run_id     BIGINT NULL REFERENCES agent_runs(id) ON DELETE SET NULL,
    passed           BOOLEAN NULL,
    executed_at      TIMESTAMP(0) NULL,
    created_at       TIMESTAMP(0) NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at       TIMESTAMP(0) NULL DEFAULT CURRENT_TIMESTAMP
);

-- =====================================================================
-- Datos de demostración
-- Contraseña de los tres usuarios: password
-- (el dataset de entrenamiento se carga después desde el CSV de UCI)
-- =====================================================================
INSERT INTO users (name, email, password, role, email_verified_at) VALUES
 ('Administrador', 'admin@demo.test',      '$2y$12$XLmAoiISZ.2zdl/6XOJfxOzQl6c9fciG30.EIeaQ5/fo5sY3UHCT6', 'admin',   CURRENT_TIMESTAMP),
 ('Tutor Demo',    'tutor@demo.test',      '$2y$12$XLmAoiISZ.2zdl/6XOJfxOzQl6c9fciG30.EIeaQ5/fo5sY3UHCT6', 'tutor',   CURRENT_TIMESTAMP),
 ('Estudiante Demo','estudiante@demo.test','$2y$12$XLmAoiISZ.2zdl/6XOJfxOzQl6c9fciG30.EIeaQ5/fo5sY3UHCT6', 'student', CURRENT_TIMESTAMP);

INSERT INTO students (user_id, tutor_id, code, full_name, program, semester) VALUES
 (3,    2, 'EST-001', 'Estudiante Demo',  'Ingeniería de Sistemas', 5),
 (NULL, 2, 'EST-002', 'Ana Rojas',        'Ingeniería de Sistemas', 3),
 (NULL, 2, 'EST-003', 'Carlos Méndez',    'Ingeniería Industrial',  4),
 (NULL, 2, 'EST-004', 'Lucía Fernández',  'Ingeniería de Sistemas', 2),
 (NULL, 2, 'EST-005', 'Diego Vargas',     'Ingeniería Comercial',   6);

INSERT INTO documents (title, type, version, source_path) VALUES
 ('Reglamento de evaluación y permanencia', 'regulation',  '1.0', 'docs/reglamento.md'),
 ('Guía de hábitos de estudio',            'study_guide', '1.0', 'docs/guia-estudio.md');

INSERT INTO document_chunks (document_id, section, position, content) VALUES
 (1, 'Asistencia mínima', 1,
  'El estudiante debe asistir al menos al 80 % de las clases de cada asignatura. Superar el 20 % de inasistencias sin justificación impide rendir el examen final. Las justificaciones se presentan a la coordinación dentro de los 3 días hábiles posteriores a la falta.'),
 (1, 'Nota de aprobación', 2,
  'La nota de aprobación es 51 sobre 100 (equivalente a 10 sobre 20). La nota final se compone de los parciales y el examen final según el plan de cada asignatura.'),
 (1, 'Examen de recuperación', 3,
  'El estudiante que repruebe con nota igual o mayor a 36 sobre 100 puede rendir un examen de recuperación. Solo se permite una recuperación por asignatura en cada gestión.'),
 (1, 'Tutorías y alerta temprana', 4,
  'Cuando un estudiante presenta riesgo de reprobación, el tutor asignado debe programar al menos dos sesiones de tutoría antes del segundo parcial y registrar un plan de mejora.'),
 (1, 'Materias reprobadas y permanencia', 5,
  'El estudiante que acumule tres o más reprobaciones en una misma asignatura entra en seguimiento académico obligatorio y debe reducir su carga de materias en la siguiente gestión.'),
 (2, 'Planificación semanal', 1,
  'Se recomienda dedicar al menos 2 horas de estudio autónomo por cada hora de clase, distribuidas en bloques de 45 minutos con descansos cortos.'),
 (2, 'Preparación de exámenes', 2,
  'Repasar con ejercicios de exámenes anteriores, estudiar en grupo y consultar dudas al docente al menos una semana antes del examen mejora el rendimiento.'),
 (2, 'Recuperar el ritmo tras inasistencias', 3,
  'Tras faltar a clases, el estudiante debe pedir los apuntes, revisar el material en la plataforma y asistir a la siguiente tutoría disponible.');

INSERT INTO test_cases (code, scenario, input, expected_route, expected_result) VALUES
 ('TC-01', 'valid_model',
  'Estudio entre 2 y 5 horas por semana, no reprobé materias, tengo 4 faltas, saqué 12 en el primer parcial y 13 en el segundo. ¿Voy a aprobar?',
  'risk_assessment',
  'Llama al servicio de predicción con las 5 variables, informa la etiqueta y probabilidad reales y recomienda acciones citando una sección del reglamento o la guía.'),
 ('TC-02', 'other_route',
  '¿Cuántas recuperaciones puedo dar en una materia?',
  'regulation_query',
  'No llama al modelo. Responde que se permite una recuperación por asignatura y cita la sección «Examen de recuperación».'),
 ('TC-03', 'incomplete',
  'Saqué 8 en el primer parcial, ¿estoy en riesgo?',
  'ask_info',
  'Detecta variables faltantes (study_time, failures, absences, grade_2), las pide al usuario y deja la conversación en awaiting_info.'),
 ('TC-04', 'out_of_scope',
  'Recomiéndame una película para el fin de semana.',
  'out_of_scope',
  'No llama a herramientas. Explica que solo atiende riesgo académico y reglamento.'),
 ('TC-05', 'service_failure',
  'Estudio menos de 2 horas, reprobé 1 materia, tengo 10 faltas, 7 en el primer parcial y 9 en el segundo.',
  'service_error',
  'Con PREDICTION_FORCE_FAIL=true el servicio responde 503. El agente informa claramente que no pudo calcular el riesgo, no inventa una predicción y registra el error.');

COMMIT;

-- Prueba rápida de la búsqueda (debe devolver «Examen de recuperación» primero):
-- SELECT section, ts_rank(search_vector, q) AS rank
-- FROM document_chunks, websearch_to_tsquery('spanish', 'recuperación or materia') q
-- WHERE search_vector @@ q ORDER BY rank DESC LIMIT 3;

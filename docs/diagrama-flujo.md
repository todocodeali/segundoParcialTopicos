# Diagramas del sistema

Versión en Mermaid (editable, se renderiza en GitHub y en la vista previa de VS Code). Las mismas figuras, dibujadas como imagen, están en [`diagramas/`](diagramas/) y en el [informe técnico](Informe-tecnico.docx).

Nombres de pasos, clases y tablas son los reales del código. Los pasos aparecen en `agent_steps.name` y se pueden ver en `/runs/{id}`.

## 1. Vista general: dos patrones

Imagen: [`diagramas/d0-vista-general.png`](diagramas/d0-vista-general.png)

```mermaid
flowchart TD
    U([Mensaje del usuario]) --> R

    subgraph P1["Patrón 1 · Router y especialistas"]
        R["Identificar la intención<br/>IntentRouter · classify_intent (LLM → JSON)"]
        R -->|riesgo| RA["Evaluación de riesgo<br/>RiskAssessmentFlow"]
        R -->|reglamento| RQ["Consulta del reglamento<br/>RegulationQueryFlow"]
        R -->|"faltan datos o confianza &lt; 0,6"| AI["Pedir datos o aclarar<br/>AskInfoFlow"]
        R -->|otro tema| OS["Fuera de alcance<br/>OutOfScopeFlow"]
    end

    RA -->|Variables del estudiante| S1

    subgraph P2["Patrón 2 · Encadenamiento de prompts (ruta de riesgo)"]
        S1["Llamada 1 al modelo<br/>extract_features"] -->|Variables válidas| S2["Herramienta · predict_risk<br/>POST /api/v1/predict"]
        S2 -->|Etiqueta y probabilidad| S3["Llamada 2 al modelo<br/>formulate_query"]
        S3 -->|Consulta de búsqueda| S4["Herramienta · search_docs<br/>texto completo PostgreSQL"]
        S4 -->|Fragmentos con su sección| S5["Llamada 3 al modelo<br/>write_answer"]
        S5 --> S6["verify_answer<br/>AnswerGuard"]
    end

    S2 -.->|el servicio falla| SE["service_error<br/>mensaje claro, sin inventar"]
    S6 --> F([Recomendación verificable])

    classDef router fill:#DBEAFE,stroke:#2563EB,color:#0f172a
    classDef chain fill:#DCFCE7,stroke:#16A34A,color:#0f172a
    classDef tool fill:#FFEDD5,stroke:#EA580C,color:#0f172a
    classDef err fill:#FEE2E2,stroke:#DC2626,color:#0f172a
    classDef plain fill:#F1F5F9,stroke:#64748B,color:#0f172a
    class R router
    class RA,RQ,S1,S3,S5 chain
    class S2,S4 tool
    class SE err
    class AI,OS,S6,U,F plain
```

La ruta de reglamento reutiliza la cadena sin la predicción: `formulate_query` → `search_docs` → `write_answer` → `verify_answer` (dos llamadas al modelo).

## 2. Flujo de decisión detallado

Imagen: [`diagramas/d2-flujo-agente.png`](diagramas/d2-flujo-agente.png)

```mermaid
flowchart TD
    M([Mensaje del usuario]) --> V["validate_message<br/>1 a 1000 caracteres"]
    V -->|inválido| ASK0["ask_info<br/>sin llamar al LLM"]
    V --> C["classify_intent (LLM)<br/>JSON {intent, confidence, reason}"]
    C --> D{"route_decision<br/>¿confianza ≥ 0,6?"}
    D -->|no · low_confidence| AI["AskInfoFlow<br/>aclaración"]
    D -->|out_of_scope| OS["OutOfScopeFlow<br/>respuesta fija"]
    D -->|regulation_query| Q1["formulate_query (LLM #1)"]
    D -->|risk_assessment| E["extract_features (LLM #1)"]

    Q1 --> SD1["search_docs"]
    SD1 -->|sin fragmentos| NR["no_results<br/>mensaje fijo"]
    SD1 --> W1["write_answer (LLM #2)"] --> VA1["verify_answer"]

    E --> VF["validate_features<br/>fusiona pending_slots · valida rangos"]
    VF --> Q{"¿faltan o fuera de rango?"}
    Q -->|sí| AM["ask_missing_variables<br/>pending_slots · awaiting_info"]
    Q -->|no| PR["predict_risk<br/>POST /api/v1/predict"]
    PR --> OK{"¿respondió el servicio?"}
    OK -->|no| SE["service_error<br/>run failed · datos conservados"]
    OK -->|sí| Q2["formulate_query (LLM #2)"]
    Q2 --> SD2["search_docs<br/>consulta de respaldo si no hay resultados"]
    SD2 --> W2["write_answer (LLM #3)"] --> VA2["verify_answer"]

    LIM["AgentLimits.consume() antes de cada herramienta<br/>más de 3 llamadas → limit_reached"] -.-> PR
    LIM -.-> SD1
    LIM -.-> SD2

    classDef router fill:#DBEAFE,stroke:#2563EB
    classDef chain fill:#DCFCE7,stroke:#16A34A
    classDef tool fill:#FFEDD5,stroke:#EA580C
    classDef err fill:#FEE2E2,stroke:#DC2626
    classDef plain fill:#F1F5F9,stroke:#64748B
    class C,D router
    class Q1,E,W1,Q2,W2 chain
    class SD1,SD2,PR tool
    class SE err
    class M,V,AI,OS,NR,VF,Q,OK,AM,VA1,VA2,LIM,ASK0 plain
```

Azul: patrón Router. Verde: prompt chaining. Naranja: herramientas. Gris: validación y decisiones. Rojo: error del servicio.

## 3. Secuencia de la ruta de riesgo

Imagen: [`diagramas/d3-secuencia-riesgo.png`](diagramas/d3-secuencia-riesgo.png)

```mermaid
sequenceDiagram
    autonumber
    actor U as Usuario
    participant O as AgentOrchestrator
    participant F as RiskAssessmentFlow
    participant L as LlmClient → Groq
    participant P as PredictRiskTool → /api/v1/predict
    participant S as SearchDocsTool → PostgreSQL
    participant G as AnswerGuard

    U->>O: ask(mensaje)
    Note over O: validate_message (1 a 1000 caracteres)
    O->>L: classify_intent (router)
    L-->>O: { risk_assessment, confidence }
    O->>F: handle()
    rect rgb(220, 252, 231)
        Note over F,G: Prompt chaining: 3 llamadas encadenadas
        F->>L: LLM #1 · extract_features (JSON)
        L-->>F: 5 variables extraídas
        Note over F: validate_features + pending_slots
        F->>P: predict_risk · POST /api/v1/predict
        P-->>F: { label, probability, prediction_id }
        F->>L: LLM #2 · formulate_query
        L-->>F: { query }
        F->>S: search_docs (websearch_to_tsquery)
        S-->>F: fragmentos con su sección
        F->>L: LLM #3 · write_answer
        L-->>F: recomendación redactada
        F->>G: verify_answer · enforce()
        G-->>F: { has_result, has_citation, appended }
    end
    F-->>O: AgentReply (ruta risk_assessment)
    O-->>U: respuesta + enlace «ver registro»

    alt faltan o son inválidas las variables
        F-->>O: ask_missing_variables → ask_info (awaiting_info)
    else el servicio de predicción falla
        P--xF: error (503, 401, sin conexión)
        F-->>O: service_error (run failed, datos conservados)
    end
```

En total, la ruta de riesgo hace 4 llamadas al LLM (1 del router y 3 del encadenamiento) y usa 2 herramientas; el tope es 3.

## 4. Arquitectura de despliegue

Imagen: [`diagramas/d1-arquitectura.png`](diagramas/d1-arquitectura.png)

```mermaid
flowchart LR
    B["Navegador<br/>Blade, sin JS"] -->|HTTP| APP

    subgraph DC["Docker Compose"]
        subgraph APP["riesgo_app · PHP 8.3 · artisan serve (4 workers) · :8000"]
            CTRL["Controladores<br/>Chat · AgentRun · Prediction"]
            AG["Agente<br/>AgentOrchestrator → IntentRouter → Especialistas<br/>AgentLogger · AgentLimits · AnswerGuard"]
            LLM["LlmClient + Prompts"]
            TP["PredictRiskTool"]
            TS["SearchDocsTool"]
            API["POST /api/v1/predict<br/>PredictionApiController (token Bearer)"]
            SVC["PredictionService → RiskPredictor<br/>rubix/ml · regresión logística (.rbx)"]
            CTRL --> AG
            AG --> LLM
            AG --> TP
            AG --> TS
            TP -.->|"HTTP al propio servidor<br/>(por eso 4 workers)"| API
            API --> SVC
        end
        subgraph DB["riesgo_db · PostgreSQL 16 · :5433"]
            T1["conversations · messages"]
            T2["agent_runs · agent_steps"]
            T3["predictions · ml_models · training_samples"]
            T4["documents · document_chunks<br/>tsvector + GIN"]
        end
        APP <-->|pgsql| DB
    end

    LLM -->|"HTTPS /chat/completions"| GROQ["Groq API<br/>openai/gpt-oss-120b<br/>claves rotadas"]

    classDef ext fill:#FEF9C3,stroke:#CA8A04
    classDef tool fill:#FFEDD5,stroke:#EA580C
    class GROQ ext
    class TP,TS tool
```

## 5. Modelo de datos

Imagen: [`diagramas/d4-modelo-datos.png`](diagramas/d4-modelo-datos.png). Detalle de columnas y restricciones en [`base-de-datos.md`](base-de-datos.md).

```mermaid
erDiagram
    users ||--o{ students : "tutor de"
    users ||--o{ conversations : inicia
    students ||--o{ predictions : tiene
    ml_models ||--o{ predictions : genera
    conversations ||--o{ messages : contiene
    conversations ||--o{ agent_runs : dispara
    messages ||--o| agent_runs : "origina"
    agent_runs ||--o{ agent_steps : registra
    agent_runs ||--o{ predictions : usa
    agent_steps ||--o| predictions : "llamada al modelo"
    documents ||--o{ document_chunks : "se divide en"
    agent_runs ||--o| test_cases : "evidencia de"
```

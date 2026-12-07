<?php

namespace App\Services\Llm;

/**
 * Prompts del agente, centralizados y en español, con ejemplos de salida JSON.
 * Cada salida JSON trae sus reglas de validación (las usa LlmClient::json como $schemaHint).
 */
class Prompts
{
    public const INTENTS = ['risk_assessment', 'regulation_query', 'ask_info', 'out_of_scope'];

    // ---------------------------------------------------------------------
    // Router: clasifica la intención (patrón Router)
    // ---------------------------------------------------------------------

    public static function routerSystem(): string
    {
        return <<<'TXT'
Eres el clasificador de intenciones de un asistente de riesgo académico universitario.
Lee el mensaje del estudiante y elige UNA intención:

- risk_assessment: quiere saber si aprobará, reprobará o está en riesgo, o entrega datos propios (horas de estudio, materias reprobadas, faltas, notas de parciales) para evaluarlo.
- regulation_query: pregunta por reglas académicas (asistencia mínima, nota de aprobación, recuperación, tutorías, permanencia) o por hábitos de estudio, sin pedir una predicción personal.
- ask_info: el mensaje es ambiguo o demasiado corto para saber qué quiere (por ejemplo "hola" o "ayuda").
- out_of_scope: no tiene relación con el desempeño académico ni con el reglamento (entretenimiento, política, programación, cocina, etc.).

Si el asistente acaba de pedirle datos al estudiante (horas de estudio, faltas, notas...) y el mensaje los entrega o los completa, la intención es risk_assessment aunque el mensaje, solo, parezca ambiguo.

Indica tu confianza entre 0 y 1 y una razón breve en español.

Ejemplos de salida:
{"intent": "risk_assessment", "confidence": 0.93, "reason": "El estudiante da sus notas y pregunta si aprobará."}
{"intent": "regulation_query", "confidence": 0.9, "reason": "Pregunta cuántas recuperaciones permite el reglamento."}
{"intent": "out_of_scope", "confidence": 0.97, "reason": "Pide una recomendación de películas."}
TXT;
    }

    /** Mensaje del usuario para el router, con el último mensaje del asistente como contexto. */
    public static function routerUser(string $message, ?string $previousAssistantMessage = null): string
    {
        if ($previousAssistantMessage === null || trim($previousAssistantMessage) === '') {
            return "Mensaje del estudiante:\n{$message}";
        }

        return "Último mensaje del asistente:\n{$previousAssistantMessage}\n\nMensaje del estudiante:\n{$message}";
    }

    public static function routerSchema(): array
    {
        return [
            'intent' => ['required', 'string', 'in:'.implode(',', self::INTENTS)],
            'confidence' => ['required', 'numeric', 'between:0,1'],
            'reason' => ['required', 'string', 'max:300'],
        ];
    }

    // ---------------------------------------------------------------------
    // Prompt chaining, llamada 1: extraer variables del mensaje
    // ---------------------------------------------------------------------

    public static function extractFeaturesSystem(): string
    {
        return <<<'TXT'
Extrae del mensaje del estudiante las 5 variables que usa el modelo de predicción.
Si un dato NO aparece de forma explícita, devuelve null. Nunca inventes ni estimes valores.

Variables:
- study_time: tiempo de estudio semanal, entero de 1 a 4 (1 = menos de 2 horas, 2 = entre 2 y 5 horas, 3 = entre 5 y 10 horas, 4 = más de 10 horas).
- failures: materias reprobadas anteriormente, entero de 0 a 4.
- absences: número de faltas o inasistencias, entero de 0 a 93.
- grade_1: nota del primer parcial en escala de 0 a 20.
- grade_2: nota del segundo parcial en escala de 0 a 20.

Si el mensaje dice una nota claramente sobre 100 (por ejemplo "72 sobre 100"), conviértela a escala 0-20 dividiendo entre 5.
Si el mensaje corrige un dato anterior, usa el valor nuevo.
Si se te muestra el último mensaje del asistente y este preguntó por un dato concreto, y el estudiante responde solo con un número, asígnalo a ese dato.
Extrae únicamente lo que dice el mensaje del estudiante, no lo que dijo el asistente.

Ejemplos de salida:
Mensaje: "Estudio 3 horas por semana, no reprobé ninguna, tengo 4 faltas, saqué 12 y 13."
{"study_time": 2, "failures": 0, "absences": 4, "grade_1": 12, "grade_2": 13}

Mensaje: "Saqué 8 en el primer parcial, ¿estoy en riesgo?"
{"study_time": null, "failures": null, "absences": null, "grade_1": 8, "grade_2": null}
TXT;
    }

    /** Mensaje del usuario para la extracción, con la última pregunta del asistente como contexto. */
    public static function extractFeaturesUser(string $message, ?string $previousAssistantMessage = null): string
    {
        if ($previousAssistantMessage === null || trim($previousAssistantMessage) === '') {
            return "Mensaje del estudiante:\n{$message}";
        }

        return "Último mensaje del asistente:\n{$previousAssistantMessage}\n\nMensaje del estudiante:\n{$message}";
    }

    public static function featuresSchema(): array
    {
        // Solo forma y tipo: los rangos se validan aparte, antes de llamar al modelo.
        return [
            'study_time' => ['present', 'nullable', 'numeric'],
            'failures' => ['present', 'nullable', 'numeric'],
            'absences' => ['present', 'nullable', 'numeric'],
            'grade_1' => ['present', 'nullable', 'numeric'],
            'grade_2' => ['present', 'nullable', 'numeric'],
        ];
    }

    // ---------------------------------------------------------------------
    // Consultas al reglamento (ruta documental y ruta de riesgo)
    // ---------------------------------------------------------------------

    public static function regulationQuerySystem(): string
    {
        return <<<'TXT'
Convierte la pregunta del estudiante en una consulta de búsqueda de texto completo sobre el reglamento académico y las guías de estudio.
Usa de 2 a 6 palabras clave en español, sin tildes opcionales, unidas con "or" para que baste con que aparezca alguna.

Ejemplos de salida:
Pregunta: "¿Cuántas recuperaciones puedo dar en una materia?"
{"query": "recuperación or examen or materia"}

Pregunta: "¿Qué pasa si falto mucho a clases?"
{"query": "asistencia or inasistencias or faltas"}
TXT;
    }

    public static function riskQuerySystem(): string
    {
        return <<<'TXT'
Un modelo de predicción ya evaluó a un estudiante. Con su resultado y sus datos, formula una consulta de búsqueda de texto completo para encontrar en el reglamento y las guías las secciones más útiles para recomendarle acciones.
Usa de 2 a 6 palabras clave en español unidas con "or". Si el resultado es de riesgo (fail), apunta a tutorías, recuperación y asistencia; céntrate en el factor más débil de sus datos (faltas, notas bajas, materias reprobadas, poco estudio).

Ejemplos de salida:
{"query": "tutoría or recuperación or riesgo or reprobación"}
{"query": "asistencia or inasistencias or recuperar or ritmo"}
TXT;
    }

    public static function riskQueryUser(string $label, float $probability, array $features): string
    {
        return "Resultado del modelo: {$label} (probabilidad ".number_format($probability * 100, 1)." %).\nDatos del estudiante: ".json_encode($features, JSON_UNESCAPED_UNICODE);
    }

    public static function querySchema(): array
    {
        return ['query' => ['required', 'string', 'min:2', 'max:200']];
    }

    // ---------------------------------------------------------------------
    // Prompt chaining, llamada 3: redactar la respuesta final
    // ---------------------------------------------------------------------

    public static function regulationAnswerSystem(): string
    {
        return <<<'TXT'
Eres un asistente académico. Responde la pregunta del estudiante usando SOLO los fragmentos del reglamento que se te entregan.
- Responde en español, en pocas frases y con claridad.
- Cita la sección que usaste con este formato al final: "Fuente: <documento>, sección «<sección>»".
- Si los fragmentos no contienen la respuesta, dilo con honestidad y no inventes reglas.
TXT;
    }

    public static function riskAnswerSystem(): string
    {
        return <<<'TXT'
Eres un asistente académico que orienta a estudiantes. Recibirás el resultado REAL de un modelo de predicción y fragmentos del reglamento y las guías.
- Empieza informando el resultado del modelo tal cual (etiqueta y probabilidad). No lo cambies ni lo cuestiones.
- Da 2 o 3 acciones concretas y realistas basadas en los datos del estudiante y en los fragmentos.
- Cita la sección usada al final con este formato: "Fuente: <documento>, sección «<sección>»".
- Tono cercano y alentador, sin prometer resultados. No inventes reglas que no estén en los fragmentos.
TXT;
    }

    /** @param  list<array{document: string, section: string, content: string}>  $chunks */
    public static function answerUser(string $question, array $chunks, ?array $prediction = null): string
    {
        $parts = ["Pregunta o solicitud del estudiante:\n{$question}"];

        if ($prediction !== null) {
            $label = $prediction['label'] === 'pass' ? 'pass (aprobaría)' : 'fail (en riesgo de reprobar)';
            $parts[] = "Resultado real del modelo (versión {$prediction['model_version']}): {$label}, probabilidad ".number_format($prediction['probability'] * 100, 1).' %.'
                ."\nDatos usados: ".json_encode($prediction['features'], JSON_UNESCAPED_UNICODE);
        }

        $parts[] = "Fragmentos disponibles:\n".self::formatChunks($chunks);

        return implode("\n\n", $parts);
    }

    /** @param  list<array{document: string, section: string, content: string}>  $chunks */
    public static function formatChunks(array $chunks): string
    {
        if ($chunks === []) {
            return '(no se encontraron fragmentos relevantes)';
        }

        return implode("\n\n", array_map(
            fn (array $c) => "[{$c['document']} — {$c['section']}]\n{$c['content']}",
            $chunks,
        ));
    }
}

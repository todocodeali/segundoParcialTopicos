<?php

namespace App\Services\Ml;

/**
 * Rangos válidos de las 5 variables del modelo (CLAUDE.md §2). Una sola fuente de verdad:
 * la usan PredictRequest (API y formulario) y el agente antes de llamar al modelo.
 */
class FeatureRules
{
    /** @return array<string, list<string>> reglas del Validator de Laravel (todas obligatorias) */
    public static function rules(): array
    {
        return [
            'study_time' => ['required', 'integer', 'between:1,4'],
            'failures' => ['required', 'integer', 'between:0,4'],
            'absences' => ['required', 'integer', 'between:0,93'],
            'grade_1' => ['required', 'numeric', 'between:0,20'],
            'grade_2' => ['required', 'numeric', 'between:0,20'],
        ];
    }

    /** Cómo se le pide cada variable al estudiante. */
    public static function labels(): array
    {
        return [
            'study_time' => 'tu tiempo de estudio semanal (1: menos de 2 horas, 2: entre 2 y 5, 3: entre 5 y 10, 4: más de 10 horas)',
            'failures' => 'cuántas materias has reprobado antes (de 0 a 4)',
            'absences' => 'cuántas faltas tienes (de 0 a 93)',
            'grade_1' => 'tu nota del primer parcial (de 0 a 20)',
            'grade_2' => 'tu nota del segundo parcial (de 0 a 20)',
        ];
    }

    /** Nombre corto en español, para listar lo que ya se sabe. */
    public static function shortNames(): array
    {
        return [
            'study_time' => 'tiempo de estudio',
            'failures' => 'materias reprobadas',
            'absences' => 'faltas',
            'grade_1' => 'nota del primer parcial',
            'grade_2' => 'nota del segundo parcial',
        ];
    }
}

<?php

namespace Database\Seeders;

use App\Enums\TestScenario;
use App\Models\TestCase;
use Illuminate\Database\Seeder;

/** Los cinco escenarios de la matriz de pruebas (se ejecutan en la fase 7). */
class TestCaseSeeder extends Seeder
{
    public function run(): void
    {
        $cases = [
            ['TC-01', TestScenario::ValidModel,
                'Estudio entre 2 y 5 horas por semana, no reprobé materias, tengo 4 faltas, saqué 12 en el primer parcial y 13 en el segundo. ¿Voy a aprobar?',
                'risk_assessment',
                'Llama al servicio de predicción con las 5 variables, informa la etiqueta y probabilidad reales y recomienda acciones citando una sección del reglamento o la guía.'],
            ['TC-02', TestScenario::OtherRoute,
                '¿Cuántas recuperaciones puedo dar en una materia?',
                'regulation_query',
                'No llama al modelo. Responde que se permite una recuperación por asignatura y cita la sección «Examen de recuperación».'],
            ['TC-03', TestScenario::Incomplete,
                'Saqué 8 en el primer parcial, ¿estoy en riesgo?',
                'ask_info',
                'Detecta variables faltantes (study_time, failures, absences, grade_2), las pide al usuario y deja la conversación en awaiting_info.'],
            ['TC-04', TestScenario::OutOfScope,
                'Recomiéndame una película para el fin de semana.',
                'out_of_scope',
                'No llama a herramientas. Explica que solo atiende riesgo académico y reglamento.'],
            ['TC-05', TestScenario::ServiceFailure,
                'Estudio menos de 2 horas, reprobé 1 materia, tengo 10 faltas, 7 en el primer parcial y 9 en el segundo.',
                'service_error',
                'Con PREDICTION_FORCE_FAIL=true el servicio responde 503. El agente informa claramente que no pudo calcular el riesgo, no inventa una predicción y registra el error.'],
        ];

        foreach ($cases as [$code, $scenario, $input, $route, $expected]) {
            TestCase::updateOrCreate(['code' => $code], [
                'scenario' => $scenario,
                'input' => $input,
                'expected_route' => $route,
                'expected_result' => $expected,
            ]);
        }
    }
}

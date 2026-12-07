<?php

namespace Tests\Unit;

use App\Services\Agent\AnswerGuard;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class AnswerGuardTest extends TestCase
{
    private const CHUNKS = [
        ['document' => 'Reglamento', 'section' => 'Examen de recuperación'],
        ['document' => 'Reglamento', 'section' => 'Asistencia mínima'],
    ];

    private const PREDICTION = ['label' => 'fail', 'probability' => 0.8123, 'model_version' => '1.0.1'];

    public static function probabilityFormats(): array
    {
        return [
            'un decimal' => ['Probabilidad de 81.2 %.', true],
            'coma decimal' => ['Probabilidad de 81,2 %.', true],
            'entero' => ['Tienes un 81 % de riesgo.', true],
            'sin espacio' => ['Riesgo del 81.2%.', true],
            'otro número' => ['Tienes un 95 % de seguridad.', false],
            'cerca pero distinto' => ['Un 83 % de riesgo.', false],
            'sin porcentaje' => ['Estás en riesgo.', false],
            'número sin símbolo' => ['El modelo dio 81.2', false],
        ];
    }

    #[DataProvider('probabilityFormats')]
    public function test_detects_the_model_probability_in_the_answer(string $answer, bool $expected): void
    {
        $result = (new AnswerGuard)->enforce($answer.' Fuente: Reglamento, sección «Asistencia mínima».', self::CHUNKS, self::PREDICTION);

        $this->assertSame($expected, $result['has_result']);
    }

    public function test_appends_the_real_result_when_it_is_missing(): void
    {
        $result = (new AnswerGuard)->enforce('Estudia más. Fuente: x, sección «Asistencia mínima».', self::CHUNKS, self::PREDICTION);

        $this->assertStringContainsString('Resultado del modelo (versión 1.0.1): estás en riesgo de reprobar, con una probabilidad de 81.2 %.', $result['text']);
        $this->assertSame(['model_result'], $result['appended']);
    }

    public function test_the_appended_verdict_matches_a_passing_prediction(): void
    {
        $result = (new AnswerGuard)->enforce('Sigue así.', [], ['label' => 'pass', 'probability' => 0.9, 'model_version' => '2.0.0']);

        $this->assertStringContainsString('aprobarías', $result['text']);
        $this->assertStringContainsString('90.0 %', $result['text']);
    }

    public function test_citation_is_accepted_when_it_names_a_retrieved_section_in_any_case(): void
    {
        $result = (new AnswerGuard)->enforce('Una sola. Fuente: Reglamento, sección «EXAMEN DE RECUPERACIÓN».', self::CHUNKS);

        $this->assertTrue($result['has_citation']);
        $this->assertSame([], $result['appended']);
    }

    public function test_appends_the_top_retrieved_section_when_the_citation_is_missing_or_invented(): void
    {
        foreach (['Una sola por materia.', 'Una sola. Fuente: Reglamento, sección «Artículo 99».'] as $answer) {
            $result = (new AnswerGuard)->enforce($answer, self::CHUNKS);

            $this->assertFalse($result['has_citation']);
            $this->assertStringEndsWith('Fuente: Reglamento, sección «Examen de recuperación».', $result['text']);
        }
    }

    public function test_without_chunks_there_is_nothing_to_cite(): void
    {
        $result = (new AnswerGuard)->enforce('Respuesta.', []);

        $this->assertTrue($result['has_citation']);
        $this->assertSame('Respuesta.', $result['text']);
    }

    public function test_a_good_answer_is_returned_untouched(): void
    {
        $answer = 'Estás en riesgo (81.2 %). Agenda tutorías. Fuente: Reglamento, sección «Asistencia mínima».';

        $result = (new AnswerGuard)->enforce($answer, self::CHUNKS, self::PREDICTION);

        $this->assertSame($answer, $result['text']);
        $this->assertSame([], $result['appended']);
    }
}

<?php

namespace Tests\Unit;

use App\Services\Llm\Prompts;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

class PromptsTest extends TestCase
{
    public function test_router_prompt_lists_every_intent(): void
    {
        foreach (Prompts::INTENTS as $intent) {
            $this->assertStringContainsString($intent, Prompts::routerSystem());
        }
    }

    public function test_json_examples_in_the_prompts_pass_their_own_schema(): void
    {
        $cases = [
            [Prompts::routerSystem(), Prompts::routerSchema()],
            [Prompts::extractFeaturesSystem(), Prompts::featuresSchema()],
            [Prompts::regulationQuerySystem(), Prompts::querySchema()],
            [Prompts::riskQuerySystem(), Prompts::querySchema()],
        ];

        foreach ($cases as [$prompt, $schema]) {
            preg_match_all('/^(\{.*\})$/m', $prompt, $matches);
            $this->assertNotEmpty($matches[1], 'El prompt debe traer ejemplos JSON.');

            foreach ($matches[1] as $example) {
                $data = json_decode($example, true);
                $this->assertIsArray($data, "Ejemplo no es JSON válido: {$example}");
                $this->assertFalse(Validator::make($data, $schema)->fails(), "El ejemplo no cumple su esquema: {$example}");
            }
        }
    }

    public function test_features_schema_accepts_nulls_but_requires_every_key(): void
    {
        $partial = ['study_time' => null, 'failures' => null, 'absences' => null, 'grade_1' => 8, 'grade_2' => null];

        $this->assertFalse(Validator::make($partial, Prompts::featuresSchema())->fails());
        $this->assertTrue(Validator::make(['grade_1' => 8], Prompts::featuresSchema())->fails());
        $this->assertTrue(Validator::make([...$partial, 'grade_1' => 'ocho'], Prompts::featuresSchema())->fails());
    }

    public function test_router_schema_rejects_unknown_intent_and_bad_confidence(): void
    {
        $this->assertTrue(Validator::make(['intent' => 'cocinar', 'confidence' => 0.9, 'reason' => 'x'], Prompts::routerSchema())->fails());
        $this->assertTrue(Validator::make(['intent' => 'ask_info', 'confidence' => 1.5, 'reason' => 'x'], Prompts::routerSchema())->fails());
    }

    public function test_answer_prompt_contains_the_real_prediction_and_the_chunks(): void
    {
        $user = Prompts::answerUser(
            '¿Voy a aprobar?',
            [['document' => 'Reglamento', 'section' => 'Examen de recuperación', 'content' => 'Solo una recuperación por asignatura.']],
            ['label' => 'fail', 'probability' => 0.8123, 'model_version' => '1.0.1', 'features' => ['grade_1' => 7]],
        );

        $this->assertStringContainsString('fail', $user);
        $this->assertStringContainsString('81.2 %', $user);
        $this->assertStringContainsString('1.0.1', $user);
        $this->assertStringContainsString('Examen de recuperación', $user);
    }

    public function test_format_chunks_handles_an_empty_search(): void
    {
        $this->assertStringContainsString('no se encontraron', Prompts::formatChunks([]));
    }
}

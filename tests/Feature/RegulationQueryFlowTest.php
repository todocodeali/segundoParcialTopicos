<?php

namespace Tests\Feature;

use App\Enums\AgentRoute;
use App\Enums\AgentRunStatus;
use App\Models\Prediction;
use App\Services\Agent\Specialists\RegulationQueryFlow;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\AsksAgent;
use Tests\Concerns\FakesLlm;
use Tests\TestCase;

class RegulationQueryFlowTest extends TestCase
{
    use AsksAgent, FakesLlm, RefreshDatabase;

    private const ANSWER = 'Solo se permite una recuperación por asignatura en cada gestión. Fuente: Reglamento de evaluación y permanencia, sección «Examen de recuperación».';

    protected function setUp(): void
    {
        parent::setUp();
        $this->configureAgentTest();
    }

    private function chain(string $answer = self::ANSWER, string $query = 'recuperación or examen or materia'): array
    {
        return [
            $this->routerReply('regulation_query', 0.92),
            $this->queryReply($query),
            $this->completion($answer, 250, 60),
        ];
    }

    // ---- otra ruta (TC-02) ----

    public function test_answers_from_the_regulation_citing_the_section_without_calling_the_model(): void
    {
        $this->fakeAgentServices($this->chain());
        $predictionsBefore = Prediction::count();

        [$answer, $run] = $this->ask('¿Cuántas recuperaciones puedo dar en una materia?');

        $this->assertSame(AgentRoute::RegulationQuery, $run->route);
        $this->assertSame(AgentRunStatus::Completed, $run->status);
        $this->assertSame(1, $run->tool_calls_count);
        $this->assertSame(self::ANSWER, $answer->content);
        $this->assertSame([
            'validate_message', 'classify_intent', 'route_decision',
            'formulate_query', 'search_docs', 'write_answer', 'verify_answer',
        ], $this->stepNames($run));

        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), 'predict.test'));
        $this->assertSame($predictionsBefore, Prediction::count());
        $this->assertNotContains('predict_risk', $this->stepNames($run));
    }

    public function test_the_recovery_section_is_the_top_search_result(): void
    {
        $this->fakeAgentServices($this->chain());

        [, $run] = $this->ask('¿Cuántas recuperaciones puedo dar en una materia?');

        $results = $run->steps->firstWhere('name', 'search_docs')->output['results'];
        $this->assertSame('Examen de recuperación', $results[0]['section']);
    }

    public function test_the_answer_prompt_carries_the_retrieved_text(): void
    {
        $this->fakeAgentServices($this->chain());

        $this->ask('¿Cuántas recuperaciones puedo dar en una materia?');

        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'llm.test')
            && str_contains($r['messages'][1]['content'], 'Solo se permite una recuperación por asignatura')
            && str_contains($r['messages'][1]['content'], 'Examen de recuperación'));
    }

    public function test_a_missing_citation_is_added_from_the_retrieved_sections(): void
    {
        $this->fakeAgentServices($this->chain('Solo puedes dar una recuperación por materia.'));

        [$answer, $run] = $this->ask('¿Cuántas recuperaciones puedo dar en una materia?');

        $this->assertStringContainsString('Fuente: Reglamento de evaluación y permanencia, sección «Examen de recuperación»', $answer->content);
        $this->assertSame(['citation'], $run->steps->firstWhere('name', 'verify_answer')->output['appended']);
    }

    public function test_an_invented_section_is_not_accepted_as_a_citation(): void
    {
        $this->fakeAgentServices($this->chain('Una por materia. Fuente: Reglamento, sección «Artículo 99».'));

        [$answer] = $this->ask('¿Cuántas recuperaciones puedo dar en una materia?');

        $this->assertStringContainsString('«Examen de recuperación»', $answer->content);
    }

    public function test_a_study_habits_question_finds_the_study_guide(): void
    {
        $this->fakeAgentServices([
            $this->routerReply('regulation_query', 0.9),
            $this->queryReply('estudio or horas or planificación'),
            $this->completion('Dedica 2 horas de estudio por cada hora de clase. Fuente: Guía de hábitos de estudio, sección «Planificación semanal».'),
        ]);

        [, $run] = $this->ask('¿Cuántas horas debería estudiar por semana?');

        $results = $run->steps->firstWhere('name', 'search_docs')->output['results'];
        $this->assertSame('Guía de hábitos de estudio', $results[0]['document']);
    }

    // ---- sin resultados ----

    public function test_no_results_gets_a_fixed_answer_without_inventing_rules(): void
    {
        $this->fakeAgentServices([
            $this->routerReply('regulation_query', 0.9),
            $this->queryReply('xyzxyz or qwerty'),
        ]);

        [$answer, $run] = $this->ask('¿Cuál es el color del uniforme?');

        $this->assertSame(RegulationQueryFlow::MSG_NOT_FOUND, $answer->content);
        $this->assertSame(AgentRunStatus::Completed, $run->status);
        $this->assertContains('no_results', $this->stepNames($run));
        $this->assertNotContains('write_answer', $this->stepNames($run));
        Http::assertSentCount(2); // router + consulta: no hay tercera llamada al LLM
    }

    public function test_search_tool_counts_against_the_limit(): void
    {
        config(['agent.max_tool_calls' => 0]);
        $this->fakeAgentServices([$this->routerReply('regulation_query', 0.9), $this->queryReply('recuperación')]);

        [, $run] = $this->ask('¿Cuántas recuperaciones puedo dar?');

        $this->assertSame(AgentRunStatus::LimitReached, $run->status);
        $this->assertSame(0, $run->tool_calls_count);
    }

    public function test_llm_failure_while_writing_fails_the_run_cleanly(): void
    {
        Http::fake(['llm.test/*' => Http::sequence()
            ->push($this->routerReply('regulation_query', 0.9))
            ->push($this->queryReply('recuperación or examen'))
            ->push(['error' => ['message' => 'caído']], 503)
            ->push(['error' => ['message' => 'caído']], 503),
        ]);

        [$answer, $run] = $this->ask('¿Cuántas recuperaciones puedo dar?');

        $this->assertSame(AgentRunStatus::Failed, $run->status);
        $this->assertSame(AgentRoute::RegulationQuery, $run->route);
        $this->assertStringContainsString('asistente de lenguaje', $answer->content);
    }
}

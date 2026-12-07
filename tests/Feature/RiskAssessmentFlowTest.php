<?php

namespace Tests\Feature;

use App\Enums\AgentRoute;
use App\Enums\AgentRunStatus;
use App\Enums\ConversationStatus;
use App\Enums\StepStatus;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Prediction;
use App\Models\Student;
use App\Services\Agent\AgentOrchestrator;
use App\Services\Agent\Specialists\RiskAssessmentFlow;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\AsksAgent;
use Tests\Concerns\FakesLlm;
use Tests\TestCase;

class RiskAssessmentFlowTest extends TestCase
{
    use AsksAgent, FakesLlm, RefreshDatabase;

    private const ANSWER = 'Según el modelo, estás en riesgo (81.2 %). Te conviene: 1) agendar tutorías, 2) reforzar el estudio semanal. Fuente: Reglamento de evaluación y permanencia, sección «Tutorías y alerta temprana».';

    protected function setUp(): void
    {
        parent::setUp();
        $this->configureAgentTest();
    }

    private function completeChain(string $answer = self::ANSWER, ?array $features = null): array
    {
        return [
            $this->routerReply('risk_assessment', 0.95),
            $features ?? $this->features(),
            $this->queryReply('tutoría or riesgo or reprobación'),
            $this->completion($answer, 300, 90),
        ];
    }

    // ---- caso válido con modelo (TC-01) ----

    public function test_complete_request_runs_the_whole_chain_with_the_real_prediction(): void
    {
        $prediction = $this->fakeAgentServices($this->completeChain());

        [$answer, $run] = $this->ask('Estudio 3 horas por semana, no reprobé ninguna, tengo 4 faltas, saqué 12 y 13. ¿Voy a aprobar?');

        $this->assertSame(AgentRoute::RiskAssessment, $run->route);
        $this->assertSame(AgentRunStatus::Completed, $run->status);
        $this->assertSame(2, $run->tool_calls_count);
        $this->assertSame(self::ANSWER, $answer->content);
        $this->assertSame([
            'validate_message', 'classify_intent', 'route_decision',
            'extract_features', 'validate_features', 'predict_risk',
            'formulate_query', 'search_docs', 'write_answer', 'verify_answer',
        ], $this->stepNames($run));

        // El paso de la herramienta queda enlazado a la predicción real.
        $this->assertSame($prediction->id, $run->steps->firstWhere('name', 'predict_risk')->prediction_id);
        $this->assertSame('fail', $run->steps->firstWhere('name', 'predict_risk')->output['label']);
        $this->assertSame(0.8123, $run->steps->firstWhere('name', 'predict_risk')->output['probability']);
    }

    public function test_prediction_is_requested_over_http_with_token_variables_and_run_id(): void
    {
        $this->fakeAgentServices($this->completeChain());

        [, $run] = $this->ask('Estudio 3 horas, 0 reprobadas, 4 faltas, 12 y 13.');

        Http::assertSent(fn (Request $r) => $r->url() === 'http://predict.test/api/v1/predict'
            && $r->hasHeader('Authorization', 'Bearer test-token')
            && $r['study_time'] === 2 && $r['failures'] === 0 && $r['absences'] === 4
            && $r['grade_1'] == 12 && $r['grade_2'] == 13
            && $r['agent_run_id'] === $run->id);
    }

    public function test_the_final_prompt_contains_the_real_result_and_the_retrieved_sections(): void
    {
        $this->fakeAgentServices($this->completeChain());

        $this->ask('Estudio 3 horas, 0 reprobadas, 4 faltas, 12 y 13.');

        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'llm.test')
            && str_contains($r['messages'][1]['content'], 'Resultado real del modelo')
            && str_contains($r['messages'][1]['content'], '81.2 %')
            && str_contains($r['messages'][1]['content'], 'fail')
            && str_contains($r['messages'][1]['content'], 'Tutorías y alerta temprana'));
    }

    public function test_the_query_to_the_regulation_uses_the_model_result(): void
    {
        $this->fakeAgentServices($this->completeChain());

        $this->ask('Estudio 3 horas, 0 reprobadas, 4 faltas, 12 y 13.');

        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'llm.test')
            && str_contains($r['messages'][0]['content'], 'consulta de búsqueda')
            && str_contains($r['messages'][1]['content'], 'Resultado del modelo: fail'));
    }

    public function test_guard_adds_the_real_result_and_citation_when_the_llm_omits_them(): void
    {
        $this->fakeAgentServices($this->completeChain('Te recomiendo estudiar más y asistir a tutorías.'));

        [$answer, $run] = $this->ask('Estudio 3 horas, 0 reprobadas, 4 faltas, 12 y 13.');

        $this->assertStringContainsString('Resultado del modelo (versión 1.0.1)', $answer->content);
        $this->assertStringContainsString('81.2 %', $answer->content);
        $this->assertStringContainsString('Fuente: ', $answer->content);
        $verify = $run->steps->firstWhere('name', 'verify_answer');
        $this->assertSame(['model_result', 'citation'], $verify->output['appended']);
    }

    public function test_the_llm_cannot_override_the_model_probability(): void
    {
        $this->fakeAgentServices($this->completeChain('Vas a aprobar con un 95 % de seguridad. Fuente: Reglamento de evaluación y permanencia, sección «Tutorías y alerta temprana».'));

        [$answer, $run] = $this->ask('Estudio 3 horas, 0 reprobadas, 4 faltas, 12 y 13.');

        $this->assertStringContainsString('81.2 %', $answer->content, 'Debe aparecer el resultado real del servicio.');
        $this->assertFalse($run->steps->firstWhere('name', 'verify_answer')->output['has_result']);
    }

    public function test_a_hallucinated_citation_is_replaced_by_a_retrieved_section(): void
    {
        $this->fakeAgentServices($this->completeChain('Estás en riesgo (81.2 %). Fuente: Reglamento, sección «Artículo inventado».'));

        [$answer, $run] = $this->ask('Estudio 3 horas, 0 reprobadas, 4 faltas, 12 y 13.');

        $this->assertStringContainsString('«Tutorías y alerta temprana»', $answer->content);
        $this->assertSame(['citation'], $run->steps->firstWhere('name', 'verify_answer')->output['appended']);
    }

    public function test_the_prediction_is_linked_to_the_conversation_student(): void
    {
        $this->fakeAgentServices($this->completeChain());
        $student = Student::factory()->create();
        $conversation = Conversation::factory()->create(['student_id' => $student->id]);

        $this->ask('Estudio 3 horas, 0 reprobadas, 4 faltas, 12 y 13.', $conversation);

        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'predict.test') && $r['student_id'] === $student->id);
    }

    // ---- solicitud incompleta (TC-03) ----

    public function test_incomplete_request_asks_for_the_missing_data_and_waits(): void
    {
        $this->fakeAgentServices([
            $this->routerReply('risk_assessment', 0.9),
            $this->completion('{"study_time":null,"failures":null,"absences":null,"grade_1":8,"grade_2":null}'),
        ]);
        $conversation = Conversation::factory()->create();

        [$answer, $run] = $this->ask('Saqué 8 en el primer parcial, ¿estoy en riesgo?', $conversation);

        $this->assertSame(AgentRoute::AskInfo, $run->route);
        $this->assertSame(AgentRunStatus::Completed, $run->status);
        $this->assertSame(0, $run->tool_calls_count);
        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), 'predict.test'));

        foreach (['tiempo de estudio', 'materias has reprobado', 'faltas', 'segundo parcial'] as $needed) {
            $this->assertStringContainsString($needed, $answer->content);
        }
        $this->assertStringNotContainsString('tu nota del primer parcial', $answer->content);
        $this->assertStringContainsString('nota del primer parcial = 8', $answer->content);

        $conversation->refresh();
        $this->assertSame(ConversationStatus::AwaitingInfo, $conversation->status);
        $this->assertEquals(8, $conversation->pending_slots['collected']['grade_1']);
        $this->assertSame(['study_time', 'failures', 'absences', 'grade_2'], $conversation->pending_slots['missing']);
    }

    public function test_follow_up_completes_the_request_with_the_pending_slots(): void
    {
        $conversation = Conversation::factory()->create([
            'status' => ConversationStatus::AwaitingInfo,
            'pending_slots' => ['collected' => ['grade_1' => 8], 'missing' => ['study_time', 'failures', 'absences', 'grade_2']],
        ]);
        Message::factory()->assistant()->create(['conversation_id' => $conversation->id, 'content' => 'Para estimar tu riesgo necesito...']);
        $this->fakeAgentServices([
            $this->routerReply('risk_assessment', 0.9),
            $this->completion('{"study_time":2,"failures":0,"absences":4,"grade_1":null,"grade_2":7}'),
            $this->queryReply('tutoría or riesgo'),
            $this->completion(self::ANSWER),
        ]);

        [$answer, $run] = $this->ask('Estudio unas 3 horas, no reprobé, 4 faltas y saqué 7 en el segundo', $conversation);

        $this->assertSame(AgentRunStatus::Completed, $run->status);
        $this->assertSame(self::ANSWER, $answer->content);
        // La nota del primer parcial (8) vino de pending_slots, no del mensaje nuevo.
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'predict.test') && $r['grade_1'] == 8 && $r['grade_2'] == 7);

        $conversation->refresh();
        $this->assertSame(ConversationStatus::Active, $conversation->status);
        $this->assertNull($conversation->pending_slots);
    }

    public function test_a_new_value_overrides_the_stored_one(): void
    {
        $conversation = Conversation::factory()->create([
            'status' => ConversationStatus::AwaitingInfo,
            'pending_slots' => ['collected' => ['grade_1' => 8, 'study_time' => 1], 'missing' => ['failures', 'absences', 'grade_2']],
        ]);
        $this->fakeAgentServices([
            $this->routerReply('risk_assessment', 0.9),
            $this->completion('{"study_time":null,"failures":0,"absences":4,"grade_1":11,"grade_2":13}'),
            $this->queryReply('tutoría'),
            $this->completion(self::ANSWER),
        ]);

        $this->ask('Corrijo: saqué 11 en el primero. 0 reprobadas, 4 faltas, 13 en el segundo', $conversation);

        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'predict.test')
            && $r['grade_1'] == 11 && $r['study_time'] === 1);
    }

    public function test_out_of_range_values_are_not_used_and_are_asked_again(): void
    {
        $this->fakeAgentServices([
            $this->routerReply('risk_assessment', 0.9),
            $this->features(studyTime: 9, g1: 25),
        ]);
        $conversation = Conversation::factory()->create();

        [$answer, $run] = $this->ask('Estudio 9 horas, saqué 25 y 13...', $conversation);

        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), 'predict.test'));
        $this->assertStringContainsString('no son válidos', $answer->content);
        $this->assertStringContainsString('«9»', $answer->content);
        $this->assertStringContainsString('«25»', $answer->content);
        $this->assertStringContainsString('tu tiempo de estudio semanal', $answer->content);
        $this->assertSame(AgentRoute::AskInfo, $run->route);

        $validation = $run->steps->firstWhere('name', 'validate_features');
        $this->assertSame(StepStatus::Error, $validation->status);
        $this->assertEqualsCanonicalizing(['study_time', 'grade_1'], array_keys($validation->output['invalid']));

        $slots = $conversation->fresh()->pending_slots['collected'];
        $this->assertArrayNotHasKey('study_time', $slots);
        $this->assertArrayNotHasKey('grade_1', $slots);
        $this->assertCount(3, $slots); // los 3 datos válidos quedan guardados
    }

    // ---- fallo del servicio (TC-05) ----

    public function test_service_failure_ends_in_service_error_without_inventing_a_prediction(): void
    {
        $this->fakeAgentServices(
            [$this->routerReply('risk_assessment', 0.95), $this->features()],
            Http::response(['message' => 'Servicio de predicción no disponible (falla forzada).'], 503),
        );
        $conversation = Conversation::factory()->create();
        $before = Prediction::count();

        [$answer, $run] = $this->ask('Estudio menos de 2 horas, reprobé 1 materia, tengo 10 faltas, 7 y 9.', $conversation);

        $this->assertSame(AgentRoute::ServiceError, $run->route);
        $this->assertSame(AgentRunStatus::Failed, $run->status);
        $this->assertSame(RiskAssessmentFlow::MSG_SERVICE_ERROR, $answer->content);
        $this->assertStringContainsString('no está disponible', $answer->content);
        $this->assertStringContainsString('503', $run->error_message);
        $this->assertSame(1, $run->tool_calls_count);
        $this->assertSame($before, Prediction::count(), 'No debe inventar ni guardar una predicción.');

        $tool = $run->steps->firstWhere('name', 'predict_risk');
        $this->assertSame(StepStatus::Error, $tool->status);
        $this->assertNull($tool->prediction_id);
        $this->assertNotContains('write_answer', $this->stepNames($run));
        $this->assertNotContains('search_docs', $this->stepNames($run));
        Http::assertSentCount(3); // router + extracción + el intento de predecir
    }

    public function test_service_failure_keeps_the_data_so_the_user_can_retry(): void
    {
        $this->fakeAgentServices(
            [$this->routerReply('risk_assessment', 0.95), $this->features()],
            Http::response([], 503),
        );
        $conversation = Conversation::factory()->create();

        $this->ask('Estudio 3 horas, 0 reprobadas, 4 faltas, 12 y 13.', $conversation);

        $conversation->refresh();
        $this->assertSame(ConversationStatus::Active, $conversation->status);
        $this->assertEquals(12, $conversation->pending_slots['collected']['grade_1']);
        $this->assertSame([], $conversation->pending_slots['missing']);
    }

    public function test_connection_failure_to_the_service_is_also_a_service_error(): void
    {
        $this->fakeAgentServices(
            [$this->routerReply('risk_assessment', 0.95), $this->features()],
            fn () => throw new ConnectionException('Connection refused'),
        );

        [$answer, $run] = $this->ask('Estudio 3 horas, 0 reprobadas, 4 faltas, 12 y 13.');

        $this->assertSame(AgentRoute::ServiceError, $run->route);
        $this->assertSame(RiskAssessmentFlow::MSG_SERVICE_ERROR, $answer->content);
        $this->assertStringContainsString('No se pudo conectar', $run->error_message);
    }

    public function test_a_rejected_token_is_reported_as_a_service_error(): void
    {
        $this->fakeAgentServices(
            [$this->routerReply('risk_assessment', 0.95), $this->features()],
            Http::response(['message' => 'Token de predicción inválido o ausente.'], 401),
        );

        [, $run] = $this->ask('Estudio 3 horas, 0 reprobadas, 4 faltas, 12 y 13.');

        $this->assertSame(AgentRoute::ServiceError, $run->route);
        $this->assertStringContainsString('401', $run->error_message);
    }

    // ---- herramientas y límites ----

    public function test_falls_back_to_a_generic_query_when_the_llm_query_finds_nothing(): void
    {
        $this->fakeAgentServices([
            $this->routerReply('risk_assessment', 0.95),
            $this->features(),
            $this->queryReply('zzzz or qqqq'),
            $this->completion(self::ANSWER),
        ]);

        [$answer, $run] = $this->ask('Estudio 3 horas, 0 reprobadas, 4 faltas, 12 y 13.');

        $searches = $run->steps->where('name', 'search_docs')->values();
        $this->assertCount(2, $searches);
        $this->assertSame(0, $searches[0]->output['count']);
        $this->assertSame(RiskAssessmentFlow::FALLBACK_QUERY, $searches[1]->input['query']);
        $this->assertGreaterThan(0, $searches[1]->output['count']);
        $this->assertSame(3, $run->tool_calls_count); // predecir + 2 búsquedas = el tope por defecto
        $this->assertSame(AgentRunStatus::Completed, $run->status);
    }

    public function test_tool_limit_stops_the_chain_with_limit_reached(): void
    {
        config(['agent.max_tool_calls' => 1]);
        $this->fakeAgentServices([
            $this->routerReply('risk_assessment', 0.95),
            $this->features(),
            $this->queryReply('tutoría'),
        ]);

        [$answer, $run] = $this->ask('Estudio 3 horas, 0 reprobadas, 4 faltas, 12 y 13.');

        $this->assertSame(AgentRunStatus::LimitReached, $run->status);
        $this->assertSame(1, $run->tool_calls_count);
        $this->assertStringContainsString('máximo 1', $answer->content);
        $this->assertNotContains('write_answer', $this->stepNames($run));
    }

    public function test_search_results_are_logged_without_the_full_text(): void
    {
        $this->fakeAgentServices($this->completeChain());

        [, $run] = $this->ask('Estudio 3 horas, 0 reprobadas, 4 faltas, 12 y 13.');

        $search = $run->steps->firstWhere('name', 'search_docs');
        $this->assertArrayHasKey('section', $search->output['results'][0]);
        $this->assertArrayNotHasKey('content', $search->output['results'][0]);
    }

    // ---- fallas del LLM ----

    public function test_invalid_extraction_json_fails_the_run_without_calling_the_model(): void
    {
        $this->fakeAgentServices([
            $this->routerReply('risk_assessment', 0.95),
            $this->completion('no es json'),
            $this->completion('sigue sin ser json'),
        ]);

        [$answer, $run] = $this->ask('Saqué 12 y 13');

        $this->assertSame(AgentOrchestrator::MSG_LLM_DOWN, $answer->content);
        $this->assertSame(AgentRunStatus::Failed, $run->status);
        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), 'predict.test'));
    }

    public function test_the_api_key_never_reaches_the_log_of_the_full_chain(): void
    {
        $this->fakeAgentServices($this->completeChain());

        [, $run] = $this->ask('Estudio 3 horas, 0 reprobadas, 4 faltas, 12 y 13.');

        $stored = json_encode($run->steps->toArray());
        $this->assertStringNotContainsString('clave-secreta-123', $stored);
        $this->assertStringNotContainsString('test-token', $stored);
    }
}

<?php

namespace Tests\Feature;

use App\Exceptions\ToolLimitExceeded;
use App\Models\Message;
use App\Services\Agent\AgentContext;
use App\Services\Agent\AgentLimits;
use App\Services\Agent\AgentLogger;
use App\Services\Agent\Tools\SearchDocsTool;
use Database\Seeders\DocumentSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SearchDocsToolTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DocumentSeeder::class);
    }

    public function test_ranks_the_recovery_exam_first(): void
    {
        $results = (new SearchDocsTool)->search('recuperación or materia');

        $this->assertSame('Examen de recuperación', $results[0]['section']);
        $this->assertSame('Reglamento de evaluación y permanencia', $results[0]['document']);
        $this->assertGreaterThan($results[1]['rank'] ?? 0, $results[0]['rank']);
    }

    public function test_a_word_in_the_section_title_weighs_more_than_one_in_the_body(): void
    {
        $results = (new SearchDocsTool)->search('tutorías');

        $this->assertSame('Tutorías y alerta temprana', $results[0]['section']);
    }

    public function test_respects_the_limit(): void
    {
        $this->assertCount(1, (new SearchDocsTool)->search('estudiante or clases or examen', 1));
        $this->assertLessThanOrEqual(3, count((new SearchDocsTool)->search('estudiante or clases or examen')));
    }

    public function test_returns_nothing_for_empty_or_unmatched_queries(): void
    {
        $tool = new SearchDocsTool;

        $this->assertSame([], $tool->search(''));
        $this->assertSame([], $tool->search('   '));
        $this->assertSame([], $tool->search('xyzxyz qwerty'));
    }

    public function test_hostile_input_is_handled_safely(): void
    {
        $tool = new SearchDocsTool;

        $this->assertSame([], $tool->search("'; DROP TABLE document_chunks; --"));
        $this->assertSame([], $tool->search('((( !!! ::: &&& )))'));
        $this->assertSame(8, \DB::table('document_chunks')->count());
    }

    public function test_each_result_has_the_fields_needed_to_cite_it(): void
    {
        $result = (new SearchDocsTool)->search('asistencia')[0];

        $this->assertSame(['chunk_id', 'document', 'section', 'content', 'rank'], array_keys($result));
        $this->assertSame('Asistencia mínima', $result['section']);
    }

    private function context(?AgentLimits $limits = null): AgentContext
    {
        config(['llm.provider' => 'groq', 'llm.model' => 'm']);
        $message = Message::factory()->create();
        $logger = new AgentLogger;
        $logger->start($message);

        return new AgentContext($message, $message->conversation, $logger, $limits ?? new AgentLimits(3));
    }

    public function test_call_spends_a_tool_call_and_logs_a_step_without_the_text(): void
    {
        $ctx = $this->context();

        $chunks = (new SearchDocsTool)->call($ctx, 'recuperación');

        $this->assertNotEmpty($chunks);
        $this->assertArrayHasKey('content', $chunks[0]); // el flujo sí recibe el texto
        $this->assertSame(1, $ctx->limits->count());
        $step = $ctx->logger->run()->steps->first();
        $this->assertSame('search_docs', $step->name);
        $this->assertSame('recuperación', $step->input['query']);
        $this->assertArrayNotHasKey('content', $step->output['results'][0]);
    }

    public function test_call_throws_when_the_limit_is_exhausted(): void
    {
        $ctx = $this->context(new AgentLimits(0));

        $this->expectException(ToolLimitExceeded::class);
        (new SearchDocsTool)->call($ctx, 'recuperación');
    }
}

<?php

namespace Tests\Feature;

use App\Enums\DocumentType;
use App\Models\Document;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class IngestDocumentsTest extends TestCase
{
    use RefreshDatabase;

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir().'/docs-ingest-'.uniqid();
        File::makeDirectory($this->dir);
        config(['agent.docs_path' => $this->dir]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);
        parent::tearDown();
    }

    private function write(string $name, string $content): void
    {
        File::put("{$this->dir}/{$name}", $content);
    }

    public function test_loads_every_markdown_file_split_by_sections(): void
    {
        $this->write('reglamento.md', "# Mi reglamento\n\nTexto previo que se ignora.\n\n## Asistencia\n\nSe exige 80 %.\n\n## Recuperación\n\nUna por materia.\n");
        $this->write('guia-estudio.md', "# Guía\n\n## Hábitos\n\nEstudiar a diario.\n");

        $this->artisan('docs:ingest')->assertSuccessful();

        $this->assertSame(2, Document::count());
        $reglamento = Document::where('source_path', 'docs/reglamento.md')->first();
        $this->assertSame('Mi reglamento', $reglamento->title);
        $this->assertSame(['Asistencia', 'Recuperación'], $reglamento->chunks->pluck('section')->all());
        $this->assertSame([1, 2], $reglamento->chunks->pluck('position')->all());
        $this->assertSame('Se exige 80 %.', $reglamento->chunks[0]->content);
        $this->assertStringNotContainsString('Texto previo', $reglamento->chunks->pluck('content')->implode(' '));
    }

    public function test_the_document_type_comes_from_the_file_name(): void
    {
        foreach (['reglamento.md', 'guia-estudio.md', 'faq-general.md', 'otro.md'] as $name) {
            $this->write($name, "# T\n\n## S\n\ncontenido\n");
        }

        $this->artisan('docs:ingest')->assertSuccessful();

        $types = Document::pluck('type', 'source_path')->map(fn ($t) => $t->value)->all();
        $this->assertSame('regulation', $types['docs/reglamento.md']);
        $this->assertSame('study_guide', $types['docs/guia-estudio.md']);
        $this->assertSame('faq', $types['docs/faq-general.md']);
        $this->assertSame('regulation', $types['docs/otro.md']);
    }

    public function test_running_it_twice_updates_instead_of_duplicating(): void
    {
        $this->write('reglamento.md', "# R\n\n## Uno\n\nA\n\n## Dos\n\nB\n");
        $this->artisan('docs:ingest')->assertSuccessful();
        $id = Document::first()->id;

        $this->write('reglamento.md', "# R2\n\n## Uno\n\nA cambiado\n");
        $this->artisan('docs:ingest')->assertSuccessful();

        $this->assertSame(1, Document::count());
        $document = Document::first();
        $this->assertSame($id, $document->id);
        $this->assertSame('R2', $document->title);
        $this->assertSame(['A cambiado'], $document->chunks->pluck('content')->all());
    }

    public function test_ingested_text_is_searchable(): void
    {
        $this->write('reglamento.md', "# R\n\n## Uniforme\n\nEl uniforme es obligatorio los lunes.\n");

        $this->artisan('docs:ingest')->assertSuccessful();

        $found = (new \App\Services\Agent\Tools\SearchDocsTool)->search('uniforme');
        $this->assertSame('Uniforme', $found[0]['section']);
    }

    public function test_fails_clearly_when_there_are_no_documents(): void
    {
        $this->artisan('docs:ingest')->assertFailed();
        $this->assertSame(0, Document::count());
    }

    public function test_the_real_project_documents_load_with_their_sections(): void
    {
        config(['agent.docs_path' => storage_path('app/docs')]);

        $this->artisan('docs:ingest')->assertSuccessful();

        $sections = Document::where('type', DocumentType::Regulation)->first()->chunks->pluck('section')->all();
        foreach (['Asistencia mínima', 'Examen de recuperación', 'Tutorías y alerta temprana'] as $expected) {
            $this->assertContains($expected, $sections);
        }
        $this->assertSame(1, Document::where('type', DocumentType::StudyGuide)->count());
    }
}

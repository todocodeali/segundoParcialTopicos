<?php

namespace App\Services\Docs;

use App\Enums\DocumentType;
use App\Models\Document;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Carga un documento Markdown y lo divide en fragmentos por encabezado `##`.
 * Lo usan el DocumentSeeder y, en la fase 5, el comando docs:ingest.
 */
class DocumentIngestor
{
    /** Tipo de documento según el nombre del archivo: reglamento*, guia*, faq*. Por defecto, reglamento. */
    public static function typeFor(string $filename): DocumentType
    {
        $name = mb_strtolower($filename);

        return match (true) {
            str_starts_with($name, 'guia'), str_starts_with($name, 'guía') => DocumentType::StudyGuide,
            str_starts_with($name, 'faq') => DocumentType::Faq,
            default => DocumentType::Regulation,
        };
    }

    /**
     * @param  string  $absolutePath  ruta del .md
     * @param  string  $sourcePath  ruta relativa a storage/app que se guarda en documents.source_path
     */
    public function ingest(string $absolutePath, string $sourcePath, DocumentType $type, string $version = '1.0'): Document
    {
        if (! is_file($absolutePath)) {
            throw new RuntimeException("No existe el documento: {$absolutePath}");
        }

        $markdown = str_replace("\r\n", "\n", file_get_contents($absolutePath));
        $title = $this->extractTitle($markdown) ?? pathinfo($absolutePath, PATHINFO_FILENAME);
        $sections = $this->splitSections($markdown);

        return DB::transaction(function () use ($title, $type, $version, $sourcePath, $sections) {
            $document = Document::updateOrCreate(
                ['source_path' => $sourcePath],
                ['title' => $title, 'type' => $type, 'version' => $version],
            );

            $document->chunks()->delete();

            foreach ($sections as $i => $section) {
                $document->chunks()->create([
                    'section' => $section['section'],
                    'position' => $i + 1,
                    'content' => $section['content'],
                ]);
            }

            return $document;
        });
    }

    private function extractTitle(string $markdown): ?string
    {
        return preg_match('/^# (.+)$/m', $markdown, $m) ? trim($m[1]) : null;
    }

    /** @return list<array{section: string, content: string}> */
    private function splitSections(string $markdown): array
    {
        $parts = preg_split('/^## (.+)$/m', $markdown, -1, PREG_SPLIT_DELIM_CAPTURE);
        array_shift($parts); // texto previo al primer `##` (título)

        $sections = [];
        for ($i = 0; $i + 1 < count($parts); $i += 2) {
            $content = trim($parts[$i + 1]);
            if ($content !== '') {
                $sections[] = ['section' => trim($parts[$i]), 'content' => $content];
            }
        }

        return $sections;
    }
}

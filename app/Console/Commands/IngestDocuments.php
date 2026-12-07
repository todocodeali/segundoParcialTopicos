<?php

namespace App\Console\Commands;

use App\Services\Docs\DocumentIngestor;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('docs:ingest')]
#[Description('Carga los .md de storage/app/docs en documents y document_chunks (uno por sección ##)')]
class IngestDocuments extends Command
{
    public function handle(DocumentIngestor $ingestor): int
    {
        $directory = (string) config('agent.docs_path');
        $files = glob($directory.DIRECTORY_SEPARATOR.'*.md') ?: [];
        sort($files);

        if ($files === []) {
            $this->error("No hay archivos .md en {$directory}.");

            return self::FAILURE;
        }

        $rows = [];
        foreach ($files as $file) {
            $name = basename($file);
            $document = $ingestor->ingest($file, "docs/{$name}", DocumentIngestor::typeFor($name));
            $rows[] = [$name, $document->title, $document->type->value, $document->chunks()->count()];
        }

        $this->table(['Archivo', 'Título', 'Tipo', 'Secciones'], $rows);
        $this->info(count($rows).' documento(s) cargado(s). Las consultas del agente usan estas secciones.');

        return self::SUCCESS;
    }
}

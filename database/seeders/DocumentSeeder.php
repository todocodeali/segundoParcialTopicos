<?php

namespace Database\Seeders;

use App\Enums\DocumentType;
use App\Services\Docs\DocumentIngestor;
use Illuminate\Database\Seeder;

class DocumentSeeder extends Seeder
{
    public function run(): void
    {
        $ingestor = new DocumentIngestor;

        $documents = [
            'docs/reglamento.md' => DocumentType::Regulation,
            'docs/guia-estudio.md' => DocumentType::StudyGuide,
        ];

        foreach ($documents as $relative => $type) {
            $ingestor->ingest(storage_path("app/{$relative}"), $relative, $type);
        }
    }
}

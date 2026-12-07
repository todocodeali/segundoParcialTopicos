<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('document_chunks', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('document_id');
            $table->string('section', 200);
            $table->smallInteger('position');
            $table->text('content');

            $table->foreign('document_id', 'document_chunks_document_id_fkey')->references('id')->on('documents')->cascadeOnDelete();
        });

        // Columna generada para la búsqueda de texto completo en español
        DB::statement(<<<'SQL'
            ALTER TABLE document_chunks ADD COLUMN search_vector TSVECTOR GENERATED ALWAYS AS (
                setweight(to_tsvector('spanish', coalesce(section, '')), 'A') ||
                setweight(to_tsvector('spanish', coalesce(content, '')), 'B')
            ) STORED
        SQL);

        // Los timestamps van después de search_vector para respetar el orden del script
        Schema::table('document_chunks', function (Blueprint $table) {
            $table->timestamp('created_at', 0)->nullable()->useCurrent();
            $table->timestamp('updated_at', 0)->nullable()->useCurrent();

            $table->unique(['document_id', 'position'], 'document_chunks_doc_position_unique');
        });

        DB::statement('CREATE INDEX document_chunks_search_vector_gin ON document_chunks USING GIN (search_vector)');
    }

    public function down(): void
    {
        Schema::dropIfExists('document_chunks');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('documents', function (Blueprint $table) {
            $table->id();
            $table->string('title', 200);
            $table->string('type', 20);
            $table->string('version', 20)->default('1.0');
            $table->string('source_path')->nullable();
            $table->timestamp('created_at', 0)->nullable()->useCurrent();
            $table->timestamp('updated_at', 0)->nullable()->useCurrent();
        });
        DB::statement("ALTER TABLE documents ADD CONSTRAINT documents_type_check CHECK (type IN ('regulation','study_guide','faq'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('documents');
    }
};

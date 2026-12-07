<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ml_models', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80);
            $table->string('version', 20);
            $table->string('algorithm', 60);
            $table->jsonb('features');
            $table->jsonb('metrics')->nullable();
            $table->string('file_path');
            $table->boolean('is_active')->default(false);
            $table->timestamp('trained_at', 0)->nullable();
            $table->timestamp('created_at', 0)->nullable()->useCurrent();
            $table->timestamp('updated_at', 0)->nullable()->useCurrent();

            $table->unique(['name', 'version'], 'ml_models_name_version_unique');
        });

        // Solo un modelo activo por nombre
        DB::statement('CREATE UNIQUE INDEX ml_models_one_active_per_name ON ml_models (name) WHERE is_active');
    }

    public function down(): void
    {
        Schema::dropIfExists('ml_models');
    }
};

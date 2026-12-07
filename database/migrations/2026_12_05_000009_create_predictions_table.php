<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('predictions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('ml_model_id')->nullable();
            $table->unsignedBigInteger('student_id')->nullable();
            $table->unsignedBigInteger('agent_run_id')->nullable()->index();
            $table->jsonb('input');
            $table->string('predicted_label', 10)->nullable();
            $table->decimal('probability', 5, 4)->nullable();
            $table->string('status', 10);
            $table->string('error_message')->nullable();
            $table->integer('latency_ms')->default(0);
            $table->timestamp('created_at', 0)->nullable()->useCurrent();
            $table->timestamp('updated_at', 0)->nullable()->useCurrent();

            $table->foreign('ml_model_id', 'predictions_ml_model_id_fkey')->references('id')->on('ml_models')->nullOnDelete();
            $table->foreign('student_id', 'predictions_student_id_fkey')->references('id')->on('students')->nullOnDelete();
            $table->foreign('agent_run_id', 'predictions_agent_run_id_fkey')->references('id')->on('agent_runs')->nullOnDelete();
            $table->index(['student_id', 'created_at'], 'predictions_student_created_index');
        });

        DB::statement("ALTER TABLE predictions ADD CONSTRAINT predictions_predicted_label_check CHECK (predicted_label IN ('pass','fail'))");
        DB::statement('ALTER TABLE predictions ADD CONSTRAINT predictions_probability_check CHECK (probability BETWEEN 0 AND 1)');
        DB::statement("ALTER TABLE predictions ADD CONSTRAINT predictions_status_check CHECK (status IN ('ok','error'))");
        DB::statement('ALTER TABLE predictions ADD CONSTRAINT predictions_latency_ms_check CHECK (latency_ms >= 0)');
        // una predicción correcta siempre trae etiqueta y probabilidad
        DB::statement("ALTER TABLE predictions ADD CONSTRAINT predictions_ok_has_result CHECK (status = 'error' OR (predicted_label IS NOT NULL AND probability IS NOT NULL))");
    }

    public function down(): void
    {
        Schema::dropIfExists('predictions');
    }
};

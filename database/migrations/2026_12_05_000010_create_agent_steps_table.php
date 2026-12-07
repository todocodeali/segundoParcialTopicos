<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('agent_steps', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('agent_run_id');
            $table->smallInteger('step_no');
            $table->string('pattern', 20);
            $table->string('type', 20);
            $table->string('name', 60);
            $table->jsonb('input')->nullable();
            $table->jsonb('output')->nullable();
            $table->string('status', 10);
            $table->text('error_message')->nullable();
            $table->unsignedBigInteger('prediction_id')->nullable();
            $table->integer('duration_ms')->default(0);
            $table->integer('tokens_in')->nullable();
            $table->integer('tokens_out')->nullable();
            $table->timestamp('created_at', 0)->nullable()->useCurrent();
            $table->timestamp('updated_at', 0)->nullable()->useCurrent();

            $table->foreign('agent_run_id', 'agent_steps_agent_run_id_fkey')->references('id')->on('agent_runs')->cascadeOnDelete();
            $table->foreign('prediction_id', 'agent_steps_prediction_id_fkey')->references('id')->on('predictions')->nullOnDelete();
            $table->unique(['agent_run_id', 'step_no'], 'agent_steps_run_step_unique');
        });

        DB::statement("ALTER TABLE agent_steps ADD CONSTRAINT agent_steps_pattern_check CHECK (pattern IN ('router','prompt_chaining','tool_use','validation'))");
        DB::statement("ALTER TABLE agent_steps ADD CONSTRAINT agent_steps_type_check CHECK (type IN ('llm_call','tool_call','validation','decision'))");
        DB::statement("ALTER TABLE agent_steps ADD CONSTRAINT agent_steps_status_check CHECK (status IN ('ok','error','skipped'))");
        DB::statement('ALTER TABLE agent_steps ADD CONSTRAINT agent_steps_duration_ms_check CHECK (duration_ms >= 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('agent_steps');
    }
};

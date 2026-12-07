<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('agent_runs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('conversation_id');
            $table->unsignedBigInteger('message_id');
            $table->unsignedBigInteger('response_message_id')->nullable();
            $table->string('route', 30)->nullable()->index();
            $table->string('status', 20)->default('running')->index();
            $table->string('llm_provider', 40);
            $table->string('llm_model', 80);
            $table->smallInteger('tool_calls_count')->default(DB::raw('0'));
            $table->integer('total_tokens')->nullable();
            $table->text('error_message')->nullable();
            $table->timestamp('started_at', 0)->useCurrent();
            $table->timestamp('finished_at', 0)->nullable();
            $table->timestamp('created_at', 0)->nullable()->useCurrent();
            $table->timestamp('updated_at', 0)->nullable()->useCurrent();

            $table->foreign('conversation_id', 'agent_runs_conversation_id_fkey')->references('id')->on('conversations')->cascadeOnDelete();
            $table->foreign('message_id', 'agent_runs_message_id_fkey')->references('id')->on('messages')->cascadeOnDelete();
            $table->foreign('response_message_id', 'agent_runs_response_message_id_fkey')->references('id')->on('messages')->nullOnDelete();
            $table->index(['conversation_id', 'created_at'], 'agent_runs_conversation_created_index');
        });

        DB::statement("ALTER TABLE agent_runs ADD CONSTRAINT agent_runs_route_check CHECK (route IN ('risk_assessment','regulation_query','ask_info','out_of_scope','service_error'))");
        DB::statement("ALTER TABLE agent_runs ADD CONSTRAINT agent_runs_status_check CHECK (status IN ('running','completed','failed','limit_reached'))");
        DB::statement('ALTER TABLE agent_runs ADD CONSTRAINT agent_runs_tool_calls_count_check CHECK (tool_calls_count >= 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('agent_runs');
    }
};

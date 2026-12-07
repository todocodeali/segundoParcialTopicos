<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('test_cases', function (Blueprint $table) {
            $table->id();
            $table->string('code', 10);
            $table->string('scenario', 20);
            $table->text('input');
            $table->string('expected_route', 40);
            $table->text('expected_result');
            $table->text('observed_result')->nullable();
            $table->unsignedBigInteger('agent_run_id')->nullable();
            $table->boolean('passed')->nullable();
            $table->timestamp('executed_at', 0)->nullable();
            $table->timestamp('created_at', 0)->nullable()->useCurrent();
            $table->timestamp('updated_at', 0)->nullable()->useCurrent();

            $table->unique('code', 'test_cases_code_key');
            $table->foreign('agent_run_id', 'test_cases_agent_run_id_fkey')->references('id')->on('agent_runs')->nullOnDelete();
        });
        DB::statement("ALTER TABLE test_cases ADD CONSTRAINT test_cases_scenario_check CHECK (scenario IN ('valid_model','other_route','incomplete','out_of_scope','service_failure'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('test_cases');
    }
};

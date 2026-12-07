<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('training_samples', function (Blueprint $table) {
            $table->id();
            $table->string('source', 40);
            $table->smallInteger('study_time');
            $table->smallInteger('failures');
            $table->smallInteger('absences');
            $table->decimal('grade_1', 4, 2);
            $table->decimal('grade_2', 4, 2);
            $table->decimal('final_grade', 4, 2);
            $table->boolean('passed');
            $table->string('split', 10)->index();
            $table->timestamp('created_at', 0)->nullable()->useCurrent();
            $table->timestamp('updated_at', 0)->nullable()->useCurrent();
        });

        foreach ([
            'source' => "source IN ('uci-mat','uci-por','manual')",
            'study_time' => 'study_time BETWEEN 1 AND 4',
            'failures' => 'failures BETWEEN 0 AND 4',
            'absences' => 'absences BETWEEN 0 AND 93',
            'grade_1' => 'grade_1 BETWEEN 0 AND 20',
            'grade_2' => 'grade_2 BETWEEN 0 AND 20',
            'final_grade' => 'final_grade BETWEEN 0 AND 20',
            'split' => "split IN ('train','test')",
        ] as $column => $check) {
            DB::statement("ALTER TABLE training_samples ADD CONSTRAINT training_samples_{$column}_check CHECK ({$check})");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('training_samples');
    }
};

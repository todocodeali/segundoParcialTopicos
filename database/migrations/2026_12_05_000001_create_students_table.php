<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('students', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->unsignedBigInteger('tutor_id')->nullable()->index();
            $table->string('code', 30);
            $table->string('full_name', 150);
            $table->string('program', 120);
            $table->smallInteger('semester');
            $table->timestamp('created_at', 0)->nullable()->useCurrent();
            $table->timestamp('updated_at', 0)->nullable()->useCurrent();

            $table->unique('code', 'students_code_key');
            $table->foreign('user_id', 'students_user_id_fkey')->references('id')->on('users')->nullOnDelete();
            $table->foreign('tutor_id', 'students_tutor_id_fkey')->references('id')->on('users')->nullOnDelete();
        });
        DB::statement('ALTER TABLE students ADD CONSTRAINT students_semester_check CHECK (semester BETWEEN 1 AND 12)');
    }

    public function down(): void
    {
        Schema::dropIfExists('students');
    }
};

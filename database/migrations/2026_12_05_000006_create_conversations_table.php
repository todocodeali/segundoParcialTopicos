<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('conversations', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->index();
            $table->unsignedBigInteger('student_id')->nullable();
            $table->string('title', 150)->nullable();
            $table->string('status', 20)->default('active');
            $table->jsonb('pending_slots')->nullable();
            $table->timestamp('created_at', 0)->nullable()->useCurrent();
            $table->timestamp('updated_at', 0)->nullable()->useCurrent();

            $table->foreign('user_id', 'conversations_user_id_fkey')->references('id')->on('users')->cascadeOnDelete();
            $table->foreign('student_id', 'conversations_student_id_fkey')->references('id')->on('students')->nullOnDelete();
        });
        DB::statement("ALTER TABLE conversations ADD CONSTRAINT conversations_status_check CHECK (status IN ('active','awaiting_info','closed'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('conversations');
    }
};

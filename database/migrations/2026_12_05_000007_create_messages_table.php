<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('messages', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('conversation_id');
            $table->string('role', 10);
            $table->text('content');
            $table->timestamp('created_at', 0)->nullable()->useCurrent();
            $table->timestamp('updated_at', 0)->nullable()->useCurrent();

            $table->foreign('conversation_id', 'messages_conversation_id_fkey')->references('id')->on('conversations')->cascadeOnDelete();
            $table->index(['conversation_id', 'created_at'], 'messages_conversation_created_index');
        });
        DB::statement("ALTER TABLE messages ADD CONSTRAINT messages_role_check CHECK (role IN ('user','assistant'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('messages');
    }
};

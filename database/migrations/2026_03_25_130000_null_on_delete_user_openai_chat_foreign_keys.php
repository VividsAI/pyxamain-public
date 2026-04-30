<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * When an openai_chat_category row is hard-deleted, set user_openai_chat.openai_chat_category_id
 * to null instead of cascading physical deletes on conversation rows.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('user_openai_chat', function (Blueprint $table) {
            $table->dropForeign(['openai_chat_category_id']);
            $table->foreign('openai_chat_category_id')
                ->references('id')
                ->on('openai_chat_category')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('user_openai_chat', function (Blueprint $table) {
            $table->dropForeign(['openai_chat_category_id']);
            $table->foreign('openai_chat_category_id')
                ->references('id')
                ->on('openai_chat_category')
                ->onDelete('cascade');
        });
    }
};

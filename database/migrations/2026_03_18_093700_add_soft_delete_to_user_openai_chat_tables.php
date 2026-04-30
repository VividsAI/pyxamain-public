<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('user_openai_chat', 'deleted_at')) {
            Schema::table('user_openai_chat', function (Blueprint $table) {
                $table->softDeletes();
            });
        }

        if (! Schema::hasColumn('user_openai_chat_messages', 'deleted_at')) {
            Schema::table('user_openai_chat_messages', function (Blueprint $table) {
                $table->softDeletes();
            });
        }
    }

    public function down(): void
    {
        Schema::table('user_openai_chat', function (Blueprint $table) {
            $table->dropSoftDeletes();
        });

        Schema::table('user_openai_chat_messages', function (Blueprint $table) {
            $table->dropSoftDeletes();
        });
    }
};

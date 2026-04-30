<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * Adds indexes for chat listing and message loading.
     */
    public function up(): void
    {
        Schema::table('user_openai_chat', function (Blueprint $table) {
            if (!$this->indexExists('user_openai_chat', 'user_openai_chat_openai_chat_category_updated_index')) {
                $table->index(['openai_chat_category_id', 'updated_at']);
            }
            if (!$this->indexExists('user_openai_chat', 'user_openai_chat_user_id_updated_at_index')) {
                $table->index(['user_id', 'updated_at']);
            }
            if (Schema::hasColumn('user_openai_chat', 'is_pinned') && !$this->indexExists('user_openai_chat', 'user_openai_chat_is_pinned_updated_at_index')) {
                $table->index(['is_pinned', 'updated_at']);
            }
        });

        Schema::table('user_openai_chat_messages', function (Blueprint $table) {
            if (!$this->indexExists('user_openai_chat_messages', 'user_openai_chat_messages_chat_id_created_index')) {
                $table->index(['user_openai_chat_id', 'created_at']);
            }
        });
    }

    public function down(): void
    {
        Schema::table('user_openai_chat', function (Blueprint $table) {
            $table->dropIndex(['openai_chat_category_id', 'updated_at']);
            $table->dropIndex(['user_id', 'updated_at']);
            if (Schema::hasColumn('user_openai_chat', 'is_pinned')) {
                $table->dropIndex(['is_pinned', 'updated_at']);
            }
        });

        Schema::table('user_openai_chat_messages', function (Blueprint $table) {
            $table->dropIndex(['user_openai_chat_id', 'created_at']);
        });
    }

    private function indexExists(string $table, string $name): bool
    {
        $driver = Schema::getConnection()->getDriverName();
        if ($driver === 'mysql') {
            $result = DB::select(
                'SELECT 1 FROM information_schema.statistics WHERE table_schema = ? AND table_name = ? AND index_name = ? LIMIT 1',
                [DB::getDatabaseName(), $table, $name]
            );
            return !empty($result);
        }
        return false;
    }
};

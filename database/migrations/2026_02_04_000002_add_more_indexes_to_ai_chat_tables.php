<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * Adds composite indexes for the main AI chat list and message queries.
     */
    public function up(): void
    {
        Schema::table('user_openai_chat', function (Blueprint $table) {
            // Main panel list: user + category + is_chatbot + order by is_pinned, updated_at
            $idxList = 'user_openai_chat_user_category_chatbot_pinned_updated_index';
            if (Schema::hasColumn('user_openai_chat', 'is_chatbot')
                && Schema::hasColumn('user_openai_chat', 'is_pinned')
                && !$this->indexExists('user_openai_chat', $idxList)) {
                $table->index(
                    ['user_id', 'openai_chat_category_id', 'is_chatbot', 'is_pinned', 'updated_at'],
                    $idxList
                );
            }

            // Team chat list: team_id + category + updated_at (when openai() uses orWhere('team_id'))
            if (Schema::hasColumn('user_openai_chat', 'team_id')) {
                $idxTeam = 'user_openai_chat_team_category_updated_index';
                if (!$this->indexExists('user_openai_chat', $idxTeam)) {
                    $table->index(['team_id', 'openai_chat_category_id', 'updated_at'], $idxTeam);
                }
            }
        });

        Schema::table('user_openai_chat_messages', function (Blueprint $table) {
            // Messages constrained by chat + user_id (e.g. chat->messages()->where('user_id', auth()->id()))
            $idxMsg = 'user_openai_chat_messages_chat_user_created_index';
            if (!$this->indexExists('user_openai_chat_messages', $idxMsg)) {
                $table->index(['user_openai_chat_id', 'user_id', 'created_at'], $idxMsg);
            }
        });
    }

    public function down(): void
    {
        Schema::table('user_openai_chat', function (Blueprint $table) {
            if ($this->indexExists('user_openai_chat', 'user_openai_chat_user_category_chatbot_pinned_updated_index')) {
                $table->dropIndex('user_openai_chat_user_category_chatbot_pinned_updated_index');
            }
            if (Schema::hasColumn('user_openai_chat', 'team_id')
                && $this->indexExists('user_openai_chat', 'user_openai_chat_team_category_updated_index')) {
                $table->dropIndex('user_openai_chat_team_category_updated_index');
            }
        });

        Schema::table('user_openai_chat_messages', function (Blueprint $table) {
            if ($this->indexExists('user_openai_chat_messages', 'user_openai_chat_messages_chat_user_created_index')) {
                $table->dropIndex('user_openai_chat_messages_chat_user_created_index');
            }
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

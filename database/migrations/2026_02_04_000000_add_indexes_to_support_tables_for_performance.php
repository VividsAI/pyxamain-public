<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * Adds indexes to support listing and view queries for large datasets.
     */
    public function up(): void
    {
        Schema::table('user_support', function (Blueprint $table) {
            if (!$this->indexExists('user_support', 'user_support_updated_at_index')) {
                $table->index('updated_at');
            }
            if (!$this->indexExists('user_support', 'user_support_ticket_id_index')) {
                $table->index('ticket_id');
            }
            if (!$this->indexExists('user_support', 'user_support_user_id_updated_at_index')) {
                $table->index(['user_id', 'updated_at']);
            }
        });

        Schema::table('user_support_messages', function (Blueprint $table) {
            if (!$this->indexExists('user_support_messages', 'user_support_messages_user_support_id_created_at_index')) {
                $table->index(['user_support_id', 'created_at']);
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('user_support', function (Blueprint $table) {
            $table->dropIndex(['updated_at']);
            $table->dropIndex(['ticket_id']);
            $table->dropIndex(['user_id', 'updated_at']);
        });

        Schema::table('user_support_messages', function (Blueprint $table) {
            $table->dropIndex(['user_support_id', 'created_at']);
        });
    }

    private function indexExists(string $table, string $name): bool
    {
        $driver = Schema::getConnection()->getDriverName();
        if ($driver === 'mysql') {
            $result = DB::select(
                "SELECT 1 FROM information_schema.statistics WHERE table_schema = ? AND table_name = ? AND index_name = ? LIMIT 1",
                [DB::getDatabaseName(), $table, $name]
            );
            return !empty($result);
        }
        return false;
    }
};

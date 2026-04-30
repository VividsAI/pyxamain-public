<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $driver = Schema::getConnection()->getDriverName();

        if ($driver !== 'mysql') {
            Schema::table('recent_search_keys', function (Blueprint $table) {
                $table->string('keyword', 500)->change();
            });

            return;
        }

        // MySQL: drop index then widen column (indexed varchar has length limit with utf8mb4)
        $indexName = 'recent_search_keys_keyword_index';
        $indexes = DB::select("SHOW INDEX FROM recent_search_keys WHERE Column_name = 'keyword'");
        if (! empty($indexes)) {
            $indexName = $indexes[0]->Key_name;
            DB::statement("ALTER TABLE recent_search_keys DROP INDEX `{$indexName}`");
        }

        DB::statement('ALTER TABLE recent_search_keys MODIFY keyword VARCHAR(500) NOT NULL');

        // Prefix index (191 chars) to stay under MySQL utf8mb4 index key limit
        DB::statement('ALTER TABLE recent_search_keys ADD INDEX recent_search_keys_keyword_index (keyword(191))');
    }

    public function down(): void
    {
        Schema::table('recent_search_keys', function (Blueprint $table) {
            $table->dropIndex(['keyword']);
        });

        DB::statement('ALTER TABLE recent_search_keys MODIFY keyword VARCHAR(255) NOT NULL');

        Schema::table('recent_search_keys', function (Blueprint $table) {
            $table->index('keyword');
        });
    }
};

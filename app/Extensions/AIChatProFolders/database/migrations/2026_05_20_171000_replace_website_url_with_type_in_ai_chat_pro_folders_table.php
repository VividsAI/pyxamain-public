<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('ai_chat_pro_folders', 'type')) {
            Schema::table('ai_chat_pro_folders', function (Blueprint $table) {
                $table->string('type')->default('chatpro')->after('name');
            });
        }

        if (Schema::hasColumn('ai_chat_pro_folders', 'website_url')) {
            DB::table('ai_chat_pro_folders')->update([
                'type' => DB::raw("COALESCE(NULLIF(website_url, ''), 'chatpro')"),
            ]);

            Schema::table('ai_chat_pro_folders', function (Blueprint $table) {
                $table->dropIndex('ai_chat_pro_folders_created_by_website_idx');
                $table->dropColumn('website_url');
            });
        }

        Schema::table('ai_chat_pro_folders', function (Blueprint $table) {
            $table->index(['created_by', 'type'], 'ai_chat_pro_folders_created_by_type_idx');
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('ai_chat_pro_folders', 'website_url')) {
            Schema::table('ai_chat_pro_folders', function (Blueprint $table) {
                $table->string('website_url')->default('chatpro')->after('name');
            });
        }

        if (Schema::hasColumn('ai_chat_pro_folders', 'type')) {
            DB::table('ai_chat_pro_folders')->update([
                'website_url' => DB::raw("COALESCE(NULLIF(type, ''), 'chatpro')"),
            ]);
        }

        Schema::table('ai_chat_pro_folders', function (Blueprint $table) {
            $table->dropIndex('ai_chat_pro_folders_created_by_type_idx');
        });

        if (Schema::hasColumn('ai_chat_pro_folders', 'type')) {
            Schema::table('ai_chat_pro_folders', function (Blueprint $table) {
                $table->dropColumn('type');
            });
        }

        Schema::table('ai_chat_pro_folders', function (Blueprint $table) {
            $table->index(['created_by', 'website_url'], 'ai_chat_pro_folders_created_by_website_idx');
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_chat_pro_folders', function (Blueprint $table) {
            $table->string('website_url')->default('chatpro')->after('name');
            $table->index(['created_by', 'website_url'], 'ai_chat_pro_folders_created_by_website_idx');
        });

        DB::table('ai_chat_pro_folders')
            ->whereNull('website_url')
            ->update(['website_url' => 'chatpro']);
    }

    public function down(): void
    {
        Schema::table('ai_chat_pro_folders', function (Blueprint $table) {
            $table->dropIndex('ai_chat_pro_folders_created_by_website_idx');
            $table->dropColumn('website_url');
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('user_openai_chat_messages', function (Blueprint $table) {
            if (! Schema::hasColumn('user_openai_chat_messages', 'shared_uuid_log')) {
                $table->text('shared_uuid_log')->nullable()->after('shared_uuid');
            }
        });
    }

    public function down(): void
    {
        Schema::table('user_openai_chat_messages', function (Blueprint $table) {
            if (Schema::hasColumn('user_openai_chat_messages', 'shared_uuid_log')) {
                $table->dropColumn('shared_uuid_log');
            }
        });
    }
};

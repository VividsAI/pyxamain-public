<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('openai_chat_category', 'deleted_at')) {
            Schema::table('openai_chat_category', function (Blueprint $table) {
                $table->softDeletes();
            });
        }
    }

    public function down(): void
    {
        Schema::table('openai_chat_category', function (Blueprint $table) {
            $table->dropSoftDeletes();
        });
    }
};

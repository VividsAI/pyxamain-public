<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('ext_chatbots')) {
            return;
        }

        if (! Schema::hasColumn('ext_chatbots', 'deleted_at')) {
            Schema::table('ext_chatbots', function (Blueprint $table) {
                $table->softDeletes();
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('ext_chatbots')) {
            return;
        }

        if (Schema::hasColumn('ext_chatbots', 'deleted_at')) {
            Schema::table('ext_chatbots', function (Blueprint $table) {
                $table->dropSoftDeletes();
            });
        }
    }
};


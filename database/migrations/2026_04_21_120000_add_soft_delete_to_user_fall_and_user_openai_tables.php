<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('user_fall', 'deleted_at')) {
            Schema::table('user_fall', function (Blueprint $table) {
                $table->softDeletes();
            });
        }

        if (! Schema::hasColumn('user_openai', 'deleted_at')) {
            Schema::table('user_openai', function (Blueprint $table) {
                $table->softDeletes();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('user_fall', 'deleted_at')) {
            Schema::table('user_fall', function (Blueprint $table) {
                $table->dropSoftDeletes();
            });
        }

        if (Schema::hasColumn('user_openai', 'deleted_at')) {
            Schema::table('user_openai', function (Blueprint $table) {
                $table->dropSoftDeletes();
            });
        }
    }
};

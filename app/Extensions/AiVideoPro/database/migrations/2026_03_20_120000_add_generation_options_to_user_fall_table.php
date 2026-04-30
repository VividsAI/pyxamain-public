<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('user_fall')) {
            return;
        }

        Schema::table('user_fall', function (Blueprint $table) {
            if (! Schema::hasColumn('user_fall', 'generation_options')) {
                $table->json('generation_options')->nullable();
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('user_fall')) {
            return;
        }

        Schema::table('user_fall', function (Blueprint $table) {
            if (Schema::hasColumn('user_fall', 'generation_options')) {
                $table->dropColumn('generation_options');
            }
        });
    }
};

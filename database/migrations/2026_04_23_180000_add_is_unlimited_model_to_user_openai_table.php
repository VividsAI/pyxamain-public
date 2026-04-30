<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('user_openai', function (Blueprint $table) {
            if (! Schema::hasColumn('user_openai', 'is_unlimited_model')) {
                $table->boolean('is_unlimited_model')->default(false)->after('model_credit_cost');
            }
        });
    }

    public function down(): void
    {
        Schema::table('user_openai', function (Blueprint $table) {
            if (Schema::hasColumn('user_openai', 'is_unlimited_model')) {
                $table->dropColumn('is_unlimited_model');
            }
        });
    }
};

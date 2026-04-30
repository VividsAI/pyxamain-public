<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('user_fall', function (Blueprint $table) {
            $table->unsignedInteger('model_credit_cost')->default(0)->after('model');
            $table->timestamp('video_credits_restored_at')->nullable()->after('model_credit_cost');
        });
    }

    public function down(): void
    {
        Schema::table('user_fall', function (Blueprint $table) {
            $table->dropColumn(['model_credit_cost', 'video_credits_restored_at']);
        });
    }
};

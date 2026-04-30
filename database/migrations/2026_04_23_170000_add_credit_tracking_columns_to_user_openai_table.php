<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('user_openai', function (Blueprint $table) {
            if (! Schema::hasColumn('user_openai', 'model_credit_cost')) {
                $table->unsignedInteger('model_credit_cost')->default(0)->after('model');
            }

            if (! Schema::hasColumn('user_openai', 'video_credits_restored_at')) {
                $table->timestamp('video_credits_restored_at')->nullable()->after('model_credit_cost');
            }
        });
    }

    public function down(): void
    {
        Schema::table('user_openai', function (Blueprint $table) {
            $drop = [];

            if (Schema::hasColumn('user_openai', 'model_credit_cost')) {
                $drop[] = 'model_credit_cost';
            }

            if (Schema::hasColumn('user_openai', 'video_credits_restored_at')) {
                $drop[] = 'video_credits_restored_at';
            }

            if (! empty($drop)) {
                $table->dropColumn($drop);
            }
        });
    }
};

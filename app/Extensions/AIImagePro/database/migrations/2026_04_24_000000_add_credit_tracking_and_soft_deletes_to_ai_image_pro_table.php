<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_image_pro', function (Blueprint $table) {
            if (! Schema::hasColumn('ai_image_pro', 'model_credit_cost')) {
                $table->unsignedInteger('model_credit_cost')->default(0)->after('engine');
            }
            if (! Schema::hasColumn('ai_image_pro', 'is_unlimited_model')) {
                $table->boolean('is_unlimited_model')->default(false)->after('model_credit_cost');
            }
            // Naming kept consistent with existing credit-restore logic in other modules (UserOpenai, AiVideoPro).
            if (! Schema::hasColumn('ai_image_pro', 'video_credits_restored_at')) {
                $table->timestamp('video_credits_restored_at')->nullable()->after('is_unlimited_model');
            }
            if (! Schema::hasColumn('ai_image_pro', 'deleted_at')) {
                $table->softDeletes();
            }
        });
    }

    public function down(): void
    {
        Schema::table('ai_image_pro', function (Blueprint $table) {
            $drop = [];
            foreach (['model_credit_cost', 'is_unlimited_model', 'video_credits_restored_at'] as $col) {
                if (Schema::hasColumn('ai_image_pro', $col)) {
                    $drop[] = $col;
                }
            }
            if ($drop !== []) {
                $table->dropColumn($drop);
            }
            if (Schema::hasColumn('ai_image_pro', 'deleted_at')) {
                $table->dropSoftDeletes();
            }
        });
    }
};


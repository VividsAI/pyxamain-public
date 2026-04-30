<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_chat_pro_image', function (Blueprint $table): void {
            if (! Schema::hasColumn('ai_chat_pro_image', 'model_credit_cost')) {
                $table->unsignedInteger('model_credit_cost')->default(0)->after('engine');
            }

            if (! Schema::hasColumn('ai_chat_pro_image', 'is_unlimited_model')) {
                $table->boolean('is_unlimited_model')->default(false)->after('model_credit_cost');
            }

            if (! Schema::hasColumn('ai_chat_pro_image', 'image_credits_restored_at')) {
                $table->timestamp('image_credits_restored_at')->nullable()->after('is_unlimited_model');
            }

            if (! Schema::hasColumn('ai_chat_pro_image', 'deleted_at')) {
                $table->softDeletes();
            }
        });
    }

    public function down(): void
    {
        Schema::table('ai_chat_pro_image', function (Blueprint $table): void {
            if (Schema::hasColumn('ai_chat_pro_image', 'deleted_at')) {
                $table->dropSoftDeletes();
            }

            if (Schema::hasColumn('ai_chat_pro_image', 'image_credits_restored_at')) {
                $table->dropColumn('image_credits_restored_at');
            }

            if (Schema::hasColumn('ai_chat_pro_image', 'is_unlimited_model')) {
                $table->dropColumn('is_unlimited_model');
            }

            if (Schema::hasColumn('ai_chat_pro_image', 'model_credit_cost')) {
                $table->dropColumn('model_credit_cost');
            }
        });
    }
};


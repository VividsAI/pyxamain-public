<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_image_pro', function (Blueprint $table) {
            if (! Schema::hasColumn('ai_image_pro', 'image_credits_restored_at')) {
                $table->timestamp('image_credits_restored_at')->nullable()->after('is_unlimited_model');
            }
        });

        // Backfill from the old column if it exists.
        if (Schema::hasColumn('ai_image_pro', 'video_credits_restored_at') && Schema::hasColumn('ai_image_pro', 'image_credits_restored_at')) {
            \Illuminate\Support\Facades\DB::table('ai_image_pro')
                ->whereNull('image_credits_restored_at')
                ->whereNotNull('video_credits_restored_at')
                ->update(['image_credits_restored_at' => \Illuminate\Support\Facades\DB::raw('video_credits_restored_at')]);
        }

        Schema::table('ai_image_pro', function (Blueprint $table) {
            if (Schema::hasColumn('ai_image_pro', 'video_credits_restored_at')) {
                $table->dropColumn('video_credits_restored_at');
            }
        });
    }

    public function down(): void
    {
        Schema::table('ai_image_pro', function (Blueprint $table) {
            if (! Schema::hasColumn('ai_image_pro', 'video_credits_restored_at')) {
                $table->timestamp('video_credits_restored_at')->nullable()->after('is_unlimited_model');
            }
        });

        if (Schema::hasColumn('ai_image_pro', 'image_credits_restored_at') && Schema::hasColumn('ai_image_pro', 'video_credits_restored_at')) {
            \Illuminate\Support\Facades\DB::table('ai_image_pro')
                ->whereNull('video_credits_restored_at')
                ->whereNotNull('image_credits_restored_at')
                ->update(['video_credits_restored_at' => \Illuminate\Support\Facades\DB::raw('image_credits_restored_at')]);
        }

        Schema::table('ai_image_pro', function (Blueprint $table) {
            if (Schema::hasColumn('ai_image_pro', 'image_credits_restored_at')) {
                $table->dropColumn('image_credits_restored_at');
            }
        });
    }
};


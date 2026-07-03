<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('ext_social_media_agent_posts')) {
            return;
        }

        Schema::table('ext_social_media_agent_posts', function (Blueprint $table) {
            $table->dropForeign(['agent_id']);
        });

        Schema::table('ext_social_media_agent_posts', function (Blueprint $table) {
            $table->unsignedBigInteger('agent_id')->nullable()->change();
            $table->foreign('agent_id')
                ->references('id')
                ->on('ext_social_media_agents')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('ext_social_media_agent_posts')) {
            return;
        }

        Schema::table('ext_social_media_agent_posts', function (Blueprint $table) {
            $table->dropForeign(['agent_id']);
        });

        Schema::table('ext_social_media_agent_posts', function (Blueprint $table) {
            $table->unsignedBigInteger('agent_id')->nullable(false)->change();
            $table->foreign('agent_id')
                ->references('id')
                ->on('ext_social_media_agents')
                ->cascadeOnDelete();
        });
    }
};

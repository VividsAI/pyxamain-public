<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('ext_social_media_agent_posts')) {
            return;
        }

        DB::statement("ALTER TABLE ext_social_media_agent_posts MODIFY COLUMN status ENUM(
            'draft',
            'pending_approval',
            'approved',
            'scheduled',
            'published',
            'partial',
            'failed'
        ) NOT NULL DEFAULT 'draft'");
    }

    public function down(): void
    {
        if (! Schema::hasTable('ext_social_media_agent_posts')) {
            return;
        }

        DB::table('ext_social_media_agent_posts')
            ->where('status', 'partial')
            ->update(['status' => 'published']);

        DB::statement("ALTER TABLE ext_social_media_agent_posts MODIFY COLUMN status ENUM(
            'draft',
            'pending_approval',
            'approved',
            'scheduled',
            'published',
            'failed'
        ) NOT NULL DEFAULT 'draft'");
    }
};

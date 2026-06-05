<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $exists = DB::table('menus')
            ->where('key', 'user_video_credit_usage')
            ->exists();

        if ($exists) {
            DB::table('menus')
                ->where('key', 'user_video_credit_usage')
                ->update([
                    'label' => 'Credit Usage',
                    'updated_at' => now(),
                ]);
            return;
        }

        $parent = DB::table('menus')
            ->select('id')
            ->where('key', 'user_management')
            ->first();

        if (! $parent) {
            return;
        }

        DB::table('menus')->insert([
            'parent_id' => $parent->id,
            'key' => 'user_video_credit_usage',
            'route' => 'dashboard.admin.users.video_credit_usage',
            'route_slug' => null,
            'label' => 'Credit Usage',
            'icon' => null,
            'svg' => null,
            'order' => 35,
            'is_active' => true,
            'params' => json_encode([]),
            'type' => 'item',
            'extension' => null,
            'letter_icon' => false,
            'letter_icon_bg' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('menus')
            ->where('key', 'user_video_credit_usage')
            ->delete();
    }
};

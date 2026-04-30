<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $exists = DB::table('menus')
            ->where('key', 'user_add_on_credit_logs')
            ->exists();

        if ($exists) {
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
            'key' => 'user_add_on_credit_logs',
            'route' => 'dashboard.admin.users.add_on_credit_logs',
            'route_slug' => null,
            'label' => 'Add On Credit Logs',
            'icon' => null,
            'svg' => null,
            'order' => 34,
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
            ->where('key', 'user_add_on_credit_logs')
            ->delete();
    }
};

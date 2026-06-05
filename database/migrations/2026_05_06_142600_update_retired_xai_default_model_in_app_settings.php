<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('app_settings')
            ->where('key', 'xai_default_model')
            ->whereIn('value', [
                'grok-4-1-fast-reasoning',
                'grok-4-1-fast-non-reasoning',
                'grok-4-fast-reasoning',
                'grok-4-fast-non-reasoning',
                'grok-4-0709',
                'grok-code-fast-1',
                'grok-3',
                'grok-imagine-image-pro',
            ])
            ->update(['value' => 'grok-4.3']);
    }

    public function down(): void
    {
        //
    }
};

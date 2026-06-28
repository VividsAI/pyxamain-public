<?php

declare(strict_types=1);

use App\Domains\Engine\Enums\EngineEnum;
use App\Enums\AITokenType;
use App\Enums\StatusEnum;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $now = now();

        $entityId = DB::table('entities')
            ->where('key', 'deepseek-v4-pro')
            ->value('id');

        if (! $entityId) {
            $entityId = DB::table('entities')->insertGetId([
                'key'            => 'deepseek-v4-pro',
                'title'          => 'DeepSeek V4 Pro',
                'selected_title' => 'DeepSeek V4 Pro',
                'engine'         => EngineEnum::DEEP_SEEK->value,
                'status'         => StatusEnum::ENABLED->value,
                'is_selected'    => true,
                'created_at'     => $now,
                'updated_at'     => $now,
            ]);
        } else {
            DB::table('entities')
                ->where('id', $entityId)
                ->update([
                    'title'          => 'DeepSeek V4 Pro',
                    'selected_title' => 'DeepSeek V4 Pro',
                    'engine'         => EngineEnum::DEEP_SEEK->value,
                    'status'         => StatusEnum::ENABLED->value,
                    'is_selected'    => true,
                    'updated_at'     => $now,
                ]);
        }

        $hasWordToken = DB::table('tokens')
            ->where('entity_id', $entityId)
            ->where('type', AITokenType::WORD->value)
            ->exists();

        if (! $hasWordToken) {
            DB::table('tokens')->insert([
                'entity_id'  => $entityId,
                'type'       => AITokenType::WORD->value,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        $planIds = DB::table('plans')->pluck('id')->all();

        foreach ($planIds as $planId) {
            $alreadyAttached = DB::table('ai_chat_model_plans')
                ->where('plan_id', $planId)
                ->where('entity_id', $entityId)
                ->exists();

            if (! $alreadyAttached) {
                DB::table('ai_chat_model_plans')->insert([
                    'plan_id'   => $planId,
                    'entity_id' => $entityId,
                ]);
            }
        }
    }

    public function down(): void
    {
        // Intentionally non-destructive.
    }
};

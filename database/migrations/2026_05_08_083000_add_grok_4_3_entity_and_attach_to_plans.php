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

        // 1) Ensure entity exists (used by AI Chat dropdowns + plan allocation).
        $entityId = DB::table('entities')
            ->where('key', 'grok-4.3')
            ->value('id');

        if (! $entityId) {
            $entityId = DB::table('entities')->insertGetId([
                'key' => 'grok-4.3',
                'title' => 'Grok 4.3',
                'selected_title' => 'Grok 4.3',
                'engine' => EngineEnum::X_AI->value,
                'status' => StatusEnum::ENABLED->value,
                'is_selected' => true, // show for no-plan users as well
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        } else {
            DB::table('entities')
                ->where('id', $entityId)
                ->update([
                    'engine' => EngineEnum::X_AI->value,
                    'status' => StatusEnum::ENABLED->value,
                    'is_selected' => true,
                    'updated_at' => $now,
                ]);
        }

        // 2) Ensure it has a WORD token record (AI Chat filters by tokens.type=word).
        $hasWordToken = DB::table('tokens')
            ->where('entity_id', $entityId)
            ->where('type', AITokenType::WORD->value)
            ->exists();

        if (! $hasWordToken) {
            DB::table('tokens')->insert([
                'entity_id' => $entityId,
                'type' => AITokenType::WORD->value,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        // 3) Attach to all subscription plans so plan users can see it.
        $planIds = DB::table('plans')
            ->where('type', 'subscription')
            ->pluck('id')
            ->all();

        foreach ($planIds as $planId) {
            $exists = DB::table('ai_chat_model_plans')
                ->where('plan_id', $planId)
                ->where('entity_id', $entityId)
                ->exists();

            if (! $exists) {
                DB::table('ai_chat_model_plans')->insert([
                    'plan_id' => $planId,
                    'entity_id' => $entityId,
                ]);
            }
        }
    }

    public function down(): void
    {
        // Intentionally left blank (non-destructive).
    }
};


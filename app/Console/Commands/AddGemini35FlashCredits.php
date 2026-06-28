<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domains\Engine\Enums\EngineEnum;
use App\Domains\Entity\Enums\EntityEnum;
use App\Enums\AITokenType;
use App\Enums\StatusEnum;
use App\Models\Plan;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class AddGemini35FlashCredits extends Command
{
    protected $signature = 'credits:add-gemini-3-5-flash
                            {--dry-run : Preview only, no database writes}
                            {--force : Overwrite existing plan credits for this model}
                            {--chunk=500 : Users per batch}
                            {--plan-chunk=200 : Plans per batch}';

    protected $description = 'Add Gemini 3.5 Flash (gemini-3.5-flash) to plans and users with default credits';

    private const MODEL = EntityEnum::GEMINI_3_5_FLASH;

    private const ENGINE = 'gemini';

    private const DEFAULT_CREDIT = 200_000;

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $force  = (bool) $this->option('force');

        $this->info('Adding Gemini 3.5 Flash (' . self::MODEL->value . ')');
        $this->line('  Engine     : ' . self::ENGINE);
        $this->line('  Credit key : ' . self::MODEL->slug());
        $this->line('  Credit     : ' . self::DEFAULT_CREDIT);

        if ($dryRun) {
            $this->warn('DRY RUN enabled — no data will be written.');
        }

        if ($force) {
            $this->warn('FORCE enabled — existing plan credits for this model will be overwritten.');
        }

        $entityId = $this->ensureEntity($dryRun);
        if ($entityId === null) {
            $this->error('Could not resolve Gemini 3.5 Flash entity.');

            return self::FAILURE;
        }

        $planLinks = $this->attachToChatModelPlans($entityId, $dryRun);
        $plansUpdated = $this->updatePlans($force, $dryRun);
        $usersUpdated = $this->updateUsers($dryRun);

        $this->newLine();
        $this->info('Gemini 3.5 Flash rollout completed.');
        $this->line('Entity ID              : ' . $entityId);
        $this->line('Chat model plan links  : ' . $planLinks);
        $this->line('Plans updated          : ' . $plansUpdated . ($dryRun ? ' (dry run)' : ''));
        $this->line('Users updated          : ' . $usersUpdated . ($dryRun ? ' (dry run)' : ''));

        return self::SUCCESS;
    }

    private function ensureEntity(bool $dryRun): ?int
    {
        $entityId = DB::table('entities')
            ->where('key', self::MODEL->value)
            ->value('id');

        if ($entityId) {
            if (! $dryRun) {
                DB::table('entities')
                    ->where('id', $entityId)
                    ->update([
                        'title'          => 'Gemini 3.5 Flash',
                        'selected_title' => 'Gemini 3.5 Flash',
                        'engine'         => EngineEnum::GEMINI->value,
                        'status'         => StatusEnum::ENABLED->value,
                        'is_selected'    => true,
                        'updated_at'     => now(),
                    ]);
            }

            $this->line('Entity already exists (ID ' . $entityId . ')');
        } elseif ($dryRun) {
            $this->line('Would create entity for ' . self::MODEL->value);

            return 0;
        } else {
            $now = now();
            $entityId = DB::table('entities')->insertGetId([
                'key'            => self::MODEL->value,
                'title'          => 'Gemini 3.5 Flash',
                'selected_title' => 'Gemini 3.5 Flash',
                'engine'         => EngineEnum::GEMINI->value,
                'status'         => StatusEnum::ENABLED->value,
                'is_selected'    => true,
                'created_at'     => $now,
                'updated_at'     => $now,
            ]);

            $this->line('Created entity (ID ' . $entityId . ')');
        }

        if ($entityId && ! $dryRun) {
            $hasWordToken = DB::table('tokens')
                ->where('entity_id', $entityId)
                ->where('type', AITokenType::WORD->value)
                ->exists();

            if (! $hasWordToken) {
                $now = now();
                DB::table('tokens')->insert([
                    'entity_id'  => $entityId,
                    'type'       => AITokenType::WORD->value,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }

        return $entityId ? (int) $entityId : null;
    }

    private function attachToChatModelPlans(int $entityId, bool $dryRun): int
    {
        if ($entityId === 0) {
            return DB::table('plans')->count();
        }

        $attached = 0;

        foreach (DB::table('plans')->pluck('id') as $planId) {
            $exists = DB::table('ai_chat_model_plans')
                ->where('plan_id', $planId)
                ->where('entity_id', $entityId)
                ->exists();

            if ($exists) {
                continue;
            }

            if (! $dryRun) {
                DB::table('ai_chat_model_plans')->insert([
                    'plan_id'   => $planId,
                    'entity_id' => $entityId,
                ]);
            }

            $attached++;
        }

        return $attached;
    }

    private function updatePlans(bool $force, bool $dryRun): int
    {
        $chunk = max(1, (int) $this->option('plan-chunk'));
        $updated = 0;

        Plan::query()
            ->select(['id', 'ai_models'])
            ->chunkById($chunk, function ($plans) use ($force, $dryRun, &$updated) {
                foreach ($plans as $plan) {
                    $aiModels = $plan->ai_models ?? [];

                    if (! is_array($aiModels)) {
                        continue;
                    }

                    if (! $force && $this->hasUsableCredit($aiModels[self::ENGINE][self::MODEL->slug()] ?? null)) {
                        continue;
                    }

                    $previous = $aiModels[self::ENGINE][self::MODEL->slug()] ?? [];

                    $aiModels[self::ENGINE] ??= [];
                    unset($aiModels[self::ENGINE][self::MODEL->value]);
                    $aiModels[self::ENGINE][self::MODEL->slug()] = [
                        'credit'      => (float) self::DEFAULT_CREDIT,
                        'isUnlimited' => is_array($previous) ? ($previous['isUnlimited'] ?? false) : false,
                    ];

                    $updated++;

                    if (! $dryRun) {
                        $plan->ai_models = $aiModels;
                        $plan->saveQuietly();
                    }
                }
            });

        return $updated;
    }

    private function updateUsers(bool $dryRun): int
    {
        $chunk = max(1, (int) $this->option('chunk'));
        $updated = 0;

        User::query()
            ->select(['id', 'entity_credits'])
            ->chunkById($chunk, function ($users) use ($dryRun, &$updated) {
                DB::transaction(function () use ($users, $dryRun, &$updated) {
                    foreach ($users as $user) {
                        $credits = $user->entity_credits;
                        if (! is_array($credits)) {
                            $credits = [];
                        }

                        $previous = $credits[self::ENGINE][self::MODEL->slug()] ?? [];

                        $credits[self::ENGINE] ??= [];
                        unset($credits[self::ENGINE][self::MODEL->value]);
                        $credits[self::ENGINE][self::MODEL->slug()] = [
                            'credit'      => self::DEFAULT_CREDIT,
                            'isUnlimited' => is_array($previous) ? ($previous['isUnlimited'] ?? false) : false,
                        ];

                        $updated++;

                        if (! $dryRun) {
                            $user->updateQuietly([
                                'entity_credits' => $credits,
                            ]);
                        }
                    }
                });
            });

        return $updated;
    }

    private function hasUsableCredit(mixed $entry): bool
    {
        if (! is_array($entry)) {
            return false;
        }

        return ($entry['isUnlimited'] ?? false) === true || (float) ($entry['credit'] ?? 0) > 0;
    }
}

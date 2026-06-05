<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class MigrateModelUpgradeCredits extends Command
{
    protected $signature = 'credits:migrate-model-upgrades
                            {--dry-run : Preview changes without saving}
                            {--chunk=500 : Users per batch}';

    protected $description = 'Move user entity_credits from retired models to their replacements (chunked)';

    /**
     * provider => [ sourceModel => targetModel ]
     */
    private const TRANSFERS = [
        'anthropic' => [
            'claude-sonnet-4-5-20250929' => 'claude-sonnet-4-6',
        ],
        'openai' => [
            'gpt-5__1'     => 'gpt-5__4',
            'gpt-4o-mini'  => 'gpt-5__4-mini',
        ],
        'gemini' => [
            'gemini-3-pro-preview' => 'gemini-3__1-pro-preview',
        ],
        'x_ai' => [
            'grok-4-1-fast-reasoning' => 'grok-4__3',
        ],
    ];

    public function handle(): int
    {
        $dryRun = $this->option('dry-run');
        $chunk  = (int) $this->option('chunk');

        $this->info('Starting model upgrade credit migration...');
        $this->table(
            ['Provider', 'From', 'To'],
            collect(self::TRANSFERS)->flatMap(
                fn (array $pairs, string $provider) => collect($pairs)->map(
                    fn (string $to, string $from) => [$provider, $from, $to]
                )
            )->values()->all()
        );

        if ($dryRun) {
            $this->warn('DRY RUN enabled — no data will be written.');
        }

        $scanned = 0;
        $updated = 0;
        $transferredCredits = 0;

        User::query()
            ->select(['id', 'entity_credits'])
            ->chunkById($chunk, function ($users) use (
                $dryRun,
                &$scanned,
                &$updated,
                &$transferredCredits
            ) {
                DB::transaction(function () use (
                    $users,
                    $dryRun,
                    &$scanned,
                    &$updated,
                    &$transferredCredits
                ) {
                    foreach ($users as $user) {
                        $scanned++;

                        $credits = $user->entity_credits;
                        if (! is_array($credits)) {
                            continue;
                        }

                        $changed = false;

                        foreach (self::TRANSFERS as $provider => $pairs) {
                            if (! isset($credits[$provider]) || ! is_array($credits[$provider])) {
                                continue;
                            }

                            foreach ($pairs as $sourceModel => $targetModel) {
                                if (! isset($credits[$provider][$sourceModel])) {
                                    continue;
                                }

                                $source = $credits[$provider][$sourceModel];
                                if (! is_array($source)) {
                                    continue;
                                }

                                $amount = (int) ($source['credit'] ?? 0);
                                $sourceUnlimited = ($source['isUnlimited'] ?? false) === true;

                                if ($amount <= 0 && ! $sourceUnlimited) {
                                    continue;
                                }

                                $credits[$provider][$targetModel] ??= [
                                    'credit'      => 0,
                                    'isUnlimited' => false,
                                ];

                                if ($amount > 0) {
                                    $credits[$provider][$targetModel]['credit'] = (int) ($credits[$provider][$targetModel]['credit'] ?? 0) + $amount;
                                    $credits[$provider][$sourceModel]['credit'] = 0;
                                    $transferredCredits += $amount;
                                }

                                if ($sourceUnlimited) {
                                    $credits[$provider][$targetModel]['isUnlimited'] = true;
                                    $credits[$provider][$sourceModel]['isUnlimited'] = false;
                                }

                                $changed = true;
                            }
                        }

                        if ($changed) {
                            $updated++;

                            if (! $dryRun) {
                                $user->updateQuietly([
                                    'entity_credits' => $credits,
                                ]);
                            }
                        }
                    }
                });
            });

        $this->newLine();
        $this->info("Users scanned          : {$scanned}");
        $this->info('Users updated          : ' . ($dryRun ? "{$updated} (dry run, not saved)" : (string) $updated));
        $this->info("Credits transferred    : {$transferredCredits}");
        $this->info('Model upgrade credit migration completed.');

        return self::SUCCESS;
    }
}

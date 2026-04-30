<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class MigrateUnlimitedFlags extends Command
{
    protected $signature = 'credits:migrate-unlimited-flags 
                            {--dry-run : Show changes without saving}
                            {--chunk=500 : Users per batch}';

    protected $description = 'Set isUnlimited=true for selected models for specific users';

    public function handle(): int
    {
        $dryRun = $this->option('dry-run');
        $chunk  = (int) $this->option('chunk');

        $emails = [
            'testuser003@gmail.com',
            'test2@gmail.com',
        ];

        $map = [
            'x_ai' => [
                'grok-4-1-fast-reasoning',
            ],
            'gemini' => [
                'gemini-3-pro-preview',
            ],
            'anthropic' => [
                'claude-sonnet-4-5-20250929',
            ],
            'openai' => [
                'gpt-5__1',
            ],
        ];

        $this->info('Starting unlimited-flag update for selected users...');
        if ($dryRun) {
            $this->warn('DRY RUN enabled — no data will be written.');
        }

        $scanned = 0;
        $updated = 0;

        User::whereIn('email', $emails)
            ->chunkById($chunk, function ($users) use (
                &$scanned,
                &$updated,
                $dryRun,
                $map
            ) {
                DB::transaction(function () use (
                    $users,
                    &$scanned,
                    &$updated,
                    $dryRun,
                    $map
                ) {
                    foreach ($users as $user) {
                        $scanned++;

                        $credits = $user->entity_credits;
                        if (!is_array($credits)) {
                            continue;
                        }

                        $changed = false;

                        foreach ($map as $provider => $models) {

                            if (!isset($credits[$provider])) {
                                continue;
                            }

                            foreach ($models as $model) {

                                if (!isset($credits[$provider][$model])) {
                                    continue;
                                }

                                if ($credits[$provider][$model]['isUnlimited'] !== true) {
                                    $credits[$provider][$model]['isUnlimited'] = true;
                                    $changed = true;
                                }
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
        $this->info("Users scanned : {$scanned}");
        $this->info("Users updated : {$updated}");
        $this->info('Unlimited flags set successfully.');

        return self::SUCCESS;
    }
}
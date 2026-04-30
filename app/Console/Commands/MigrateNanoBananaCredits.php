<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class MigrateNanoBananaCredits extends Command
{
    protected $signature = 'credits:migrate-nano-banana
                            {--dry-run : Preview changes without saving}
                            {--chunk=500 : Users per batch}';

    protected $description = 'Transfer image credits to nano-banana models and zero old credits';

    public function handle(): int
    {
        $dryRun = $this->option('dry-run');
        $chunk  = (int) $this->option('chunk');

        $this->info('Starting Nano Banana credit migration...');
        if ($dryRun) {
            $this->warn('DRY RUN enabled — no data will be written.');
        }

        $scanned = 0;
        $updated = 0;

        /**
         * sourceProvider => [ sourceModel => [targetProvider, targetModel] ]
         */
        $map = [
            'openai' => [
                'dall-e-3' => ['fal_ai', 'nano-banana'],
            ],
            'stable_diffusion' => [
                'stable-diffusion-xl-1024-v1-0' => ['fal_ai', 'nano-banana-pro'],
            ],
            'novita' => [
                'novita' => ['fal_ai', 'nano-banana/edit'],
            ],
        ];

        User::chunkById($chunk, function ($users) use (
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

                    foreach ($map as $sourceProvider => $pairs) {

                        if (!isset($credits[$sourceProvider])) {
                            continue;
                        }

                        foreach ($pairs as $sourceModel => [$targetProvider, $targetModel]) {

                            if (
                                empty($credits[$sourceProvider][$sourceModel]['credit']) ||
                                $credits[$sourceProvider][$sourceModel]['credit'] <= 0
                            ) {
                                continue;
                            }

                            // ensure target exists
                            if (
                                !isset($credits[$targetProvider]) ||
                                !isset($credits[$targetProvider][$targetModel])
                            ) {
                                continue;
                            }

                            $amount = (int) $credits[$sourceProvider][$sourceModel]['credit'];

                            // transfer credit
                            $credits[$targetProvider][$targetModel]['credit'] += $amount;

                            // zero old credit
                            $credits[$sourceProvider][$sourceModel]['credit'] = 0;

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
        $this->info("Users scanned : {$scanned}");
        $this->info("Users updated : {$updated}");
        $this->info('Nano Banana credit migration completed successfully.');

        return self::SUCCESS;
    }
}
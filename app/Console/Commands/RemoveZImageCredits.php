<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class RemoveZImageCredits extends Command
{
    protected $signature = 'credits:remove-zimage
                            {--dry-run : Preview without saving}
                            {--chunk=500 : Users per batch}';

    protected $description = 'Remove z-image credits from all users';

    public function handle(): int
    {
        $dryRun = $this->option('dry-run');
        $chunk  = (int) $this->option('chunk');

        $this->info('Removing fal_ai → z-image from all users');

        if ($dryRun) {
            $this->warn('DRY RUN enabled — no changes will be saved.');
        }

        $scanned = 0;
        $updated = 0;

        User::chunkById($chunk, function ($users) use (
            &$scanned,
            &$updated,
            $dryRun
        ) {
            DB::transaction(function () use (
                $users,
                &$scanned,
                &$updated,
                $dryRun
            ) {
                foreach ($users as $user) {
                    $scanned++;

                    $credits = $user->entity_credits;
                    if (!is_array($credits)) {
                        continue;
                    }

                    if (
                        isset($credits['fal_ai']) &&
                        array_key_exists('z-image', $credits['fal_ai'])
                    ) {
                        unset($credits['fal_ai']['z-image']);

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
        $this->info('z-image removal completed successfully.');

        return self::SUCCESS;
    }
}
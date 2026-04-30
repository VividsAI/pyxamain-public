<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class AddDalleCredits extends Command
{
    protected $signature = 'credits:add-dalle
                            {--amount=20 : Credits to add per user}
                            {--dry-run : Preview without saving}
                            {--chunk=500 : Users per batch}';

    protected $description = 'Add credits to dall-e-3 for all users';

    public function handle(): int
    {
        $amount = (int) $this->option('amount');
        $dryRun = $this->option('dry-run');
        $chunk  = (int) $this->option('chunk');

        $this->info("Adding {$amount} credits to dall-e-3 for all users");

        if ($dryRun) {
            $this->warn('DRY RUN enabled — no data will be written.');
        }

        $scanned = 0;
        $updated = 0;

        User::chunkById($chunk, function ($users) use (
            &$scanned,
            &$updated,
            $amount,
            $dryRun
        ) {
            DB::transaction(function () use (
                $users,
                &$scanned,
                &$updated,
                $amount,
                $dryRun
            ) {
                foreach ($users as $user) {
                    $scanned++;

                    $credits = $user->entity_credits;
                    if (!is_array($credits)) {
                        continue;
                    }

                    if (
                        !isset($credits['openai']['dall-e-3']) || $credits['openai']['dall-e-3']['credit'] > 0
                    ) {
                        continue;
                    }

                    $credits['openai']['dall-e-3']['credit'] =
                        ($credits['openai']['dall-e-3']['credit'] ?? 0) + $amount;

                    $updated++;

                    if (! $dryRun) {
                        $user->updateQuietly([
                            'entity_credits' => $credits,
                        ]);
                    }
                }
            });
        });

        $this->newLine();
        $this->info("Users scanned : {$scanned}");
        $this->info("Users updated : {$updated}");
        $this->info('DALL·E credit update completed.');

        return self::SUCCESS;
    }
}
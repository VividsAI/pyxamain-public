<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class AssignZImageCredits extends Command
{
    protected $signature = 'credits:assign-zimage
                            {--amount=100 : Credits to assign}
                            {--dry-run : Preview without saving}
                            {--chunk=500 : Users per batch}';

    protected $description = 'Assign Pyxal credits to all users';

    public function handle(): int
    {
        $amount = (int) $this->option('amount');
        $dryRun = $this->option('dry-run');
        $chunk  = (int) $this->option('chunk');

        $this->info("Assigning {$amount} credits to fal_ai → Pyxal");

        if ($dryRun) {
            $this->warn('DRY RUN mode enabled — no data will be written.');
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

                    // Ensure fal_ai exists
                    $credits['fal_ai'] ??= [];

                    // Assign pyxal credits
                    $credits['fal_ai']['pyxal'] = [
                        'credit' => $amount,
                        'isUnlimited' => false,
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

        $this->newLine();
        $this->info("Users scanned : {$scanned}");
        $this->info("Users updated : {$updated}");
        $this->info('Pyxal credit assignment completed.');

        return self::SUCCESS;
    }
}
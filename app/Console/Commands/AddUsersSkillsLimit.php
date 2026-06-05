<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class AddUsersSkillsLimit extends Command
{
    protected $signature = 'users:add-skills-limit
                            {--dry-run : Preview without saving}
                            {--chunk=500 : Users per batch}';

    protected $description = 'Add 5 to the skills_limit column for every user (processed in chunks).';

    private const AMOUNT = 5;

    public function handle(): int
    {
        $amount = self::AMOUNT;
        $dryRun = (bool) $this->option('dry-run');
        $chunk  = (int) $this->option('chunk');

        if ($chunk < 1) {
            $this->error('The --chunk option must be a positive integer.');

            return self::FAILURE;
        }

        $this->info("Adding {$amount} to skills_limit for all users (chunk size: {$chunk}).");

        if ($dryRun) {
            $this->warn('DRY RUN enabled — no data will be written.');
        }

        $scanned = 0;
        $updated = 0;

        User::query()
            ->select(['id', 'skills_limit'])
            ->chunkById($chunk, function ($users) use (&$scanned, &$updated, $amount, $dryRun) {
                DB::transaction(function () use ($users, &$scanned, &$updated, $amount, $dryRun) {
                    foreach ($users as $user) {
                        $scanned++;

                        $current = (int) ($user->skills_limit ?? 0);
                        $new     = max(0, $current + $amount);

                        if ($new === $current) {
                            continue;
                        }

                        $updated++;

                        if (! $dryRun) {
                            $user->updateQuietly([
                                'skills_limit' => $new,
                            ]);
                        }
                    }
                });
            });

        $this->newLine();
        $this->info("Users scanned : {$scanned}");
        $this->info("Users updated : {$updated}");
        $this->info('skills_limit update completed.');

        return self::SUCCESS;
    }
}

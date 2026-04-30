<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class AddLumaLabsCredits extends Command
{
    protected $signature = 'credits:add-luma-labs
                            {--dry-run : Preview only – no DB writes}
                            {--chunk=500 : Users per batch}';

    protected $description = 'Seed Luma Labs Ray-2 and Ray-Flash-2 model credits for all users';

    public function handle(): int
    {
        $dryRun = $this->option('dry-run');
        $chunk  = (int) $this->option('chunk');

        $this->info('Seeding Luma Labs (Ray-2 / Ray-Flash-2) model credits');

        if ($dryRun) {
            $this->warn('DRY RUN – no changes will be written.');
        }

        // Credits per granular entity key (stored under fal_ai engine in entity_credits)
        $models = [
            // Luma Labs – Ray-2 (540p → 4K, 5s / 9s)
            'luma-ray2-540p-5s'    => 80,
            'luma-ray2-540p-9s'    => 150,
            'luma-ray2-720p-5s'    => 150,
            'luma-ray2-720p-9s'    => 260,
            'luma-ray2-1080p-5s'   => 175,
            'luma-ray2-1080p-9s'   => 310,
            'luma-ray2-4k-5s'      => 200,
            'luma-ray2-4k-9s'      => 350,

            // Luma Labs – Ray-Flash-2 (faster / cheaper tier)
            'luma-ray-flash2-540p-5s'  => 30,
            'luma-ray-flash2-540p-9s'  => 50,
            'luma-ray-flash2-720p-5s'  => 50,
            'luma-ray-flash2-720p-9s'  => 90,
            'luma-ray-flash2-1080p-5s' => 80,
            'luma-ray-flash2-1080p-9s' => 150,
            'luma-ray-flash2-4k-5s'    => 100,
            'luma-ray-flash2-4k-9s'    => 180,
        ];

        $total   = 0;
        $updated = 0;

        User::chunkById($chunk, function ($users) use ($models, $dryRun, &$total, &$updated) {
            DB::transaction(function () use ($users, $models, $dryRun, &$total, &$updated) {
                foreach ($users as $user) {
                    $total++;
                    $credits = $user->entity_credits ?? [];
                    $credits['fal_ai'] ??= [];

                    foreach ($models as $key => $credit) {
                        $credits['fal_ai'][$key] = [
                            'credit'      => $credit,
                            'isUnlimited' => false,
                        ];
                    }

                    if (! $dryRun) {
                        $user->updateQuietly(['entity_credits' => $credits]);
                    }

                    $updated++;
                }
            });
        });

        $action = $dryRun ? 'Would update' : 'Updated';
        $this->info("{$action} {$updated} / {$total} users with " . count($models) . ' Luma Labs model entries.');

        return self::SUCCESS;
    }
}

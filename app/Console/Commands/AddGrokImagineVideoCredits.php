<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class AddGrokImagineVideoCredits extends Command
{
    protected $signature = 'credits:add-grok-imagine-video
                            {--dry-run : Preview only, no database writes}
                            {--chunk=500 : Users per batch}';

    protected $description = 'Set Grok Imagine Video TTV/ITV credits on all users (fal_ai engine in entity_credits)';

    private const ENGINE = 'fal_ai';

    private const MODELS = [
        'xai/grok-imagine-video/text-to-video'  => 60,
        'xai/grok-imagine-video/image-to-video' => 85,
    ];

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $chunk  = max(1, (int) $this->option('chunk'));

        $this->info('Updating Grok Imagine Video credits for all users');
        $this->line('  ' . self::ENGINE . ' → xai/grok-imagine-video/text-to-video: 10');
        $this->line('  ' . self::ENGINE . ' → xai/grok-imagine-video/image-to-video: 20');

        if ($dryRun) {
            $this->warn('DRY RUN enabled — no data will be written.');
        }

        $scanned = 0;
        $updated = 0;

        User::query()
            ->select(['id', 'entity_credits'])
            ->chunkById($chunk, function ($users) use ($dryRun, &$scanned, &$updated) {
                DB::transaction(function () use ($users, $dryRun, &$scanned, &$updated) {
                    foreach ($users as $user) {
                        $scanned++;

                        $credits = $user->entity_credits;
                        if (! is_array($credits)) {
                            $credits = [];
                        }

                        $credits[self::ENGINE] ??= [];

                        foreach (self::MODELS as $model => $credit) {
                            $credits[self::ENGINE][$model] = [
                                'credit'      => $credit,
                                'isUnlimited' => false,
                            ];
                        }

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
        $this->info('Users updated : ' . ($dryRun ? "{$updated} (dry run, not saved)" : (string) $updated));
        $this->info('Grok Imagine Video credits assignment completed.');

        return self::SUCCESS;
    }
}

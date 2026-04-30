<?php

namespace App\Console\Commands;

use App\Models\UserSupport;
use Carbon\Carbon;
use Illuminate\Console\Command;

class DeleteOldSupportTicketsCommand extends Command
{
    protected $signature = 'support:delete-old-tickets
                            {--months=2 : Delete tickets older than this many months}
                            {--dry-run : Show what would be deleted without deleting}';

    protected $description = 'Delete support tickets and their messages older than 2 months (configurable)';

    public function handle(): int
    {
        $months = (int) $this->option('months');
        $dryRun = $this->option('dry-run');

        $cutoff = Carbon::now()->subMonths($months);

        $query = UserSupport::where('created_at', '<', $cutoff);
        $count = $query->count();

        if ($count === 0) {
            $this->info("No support tickets older than {$months} month(s) found.");
            return self::SUCCESS;
        }

        if ($dryRun) {
            $this->warn("[Dry run] Would delete {$count} support ticket(s) (and their messages) created before {$cutoff->toDateString()}.");
            return self::SUCCESS;
        }

        if (! $this->confirm("Delete {$count} support ticket(s) and their messages? (created before {$cutoff->toDateString()})", false)) {
            $this->info('Cancelled.');
            return self::SUCCESS;
        }

        $query->delete();
        $this->info("Deleted {$count} support ticket(s) and their messages.");
        return self::SUCCESS;
    }
}

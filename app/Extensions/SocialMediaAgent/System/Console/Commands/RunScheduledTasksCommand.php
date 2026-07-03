<?php

declare(strict_types=1);

namespace App\Extensions\SocialMediaAgent\System\Console\Commands;

use App\Extensions\SocialMediaAgent\System\Support\SocialMediaAgentScheduler;
use Illuminate\Console\Command;

class RunScheduledTasksCommand extends Command
{
    protected $signature = 'social-media-agent:schedule-run
                            {--sync : Run due jobs synchronously instead of dispatching to the queue}';

    protected $description = 'Run due Social Media Agent scheduled tasks (extension-only scheduler)';

    public function handle(SocialMediaAgentScheduler $scheduler): int
    {
        if (! $scheduler->isEnabled()) {
            $this->comment('Social Media Agent scheduler is disabled (extension not active or demo mode).');

            return self::SUCCESS;
        }

        $dispatched = $scheduler->dispatchDueJobs((bool) $this->option('sync'));

        if ($dispatched === []) {
            $this->line('No Social Media Agent tasks were due.');

            return self::SUCCESS;
        }

        $mode = $this->option('sync') ? 'ran synchronously' : 'dispatched to queue';
        $this->info('Social Media Agent tasks ' . $mode . ': ' . implode(', ', $dispatched));

        return self::SUCCESS;
    }
}

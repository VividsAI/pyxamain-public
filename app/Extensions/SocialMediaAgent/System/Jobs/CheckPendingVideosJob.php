<?php

declare(strict_types=1);

namespace App\Extensions\SocialMediaAgent\System\Jobs;

use App\Extensions\SocialMediaAgent\System\Jobs\Concerns\SocialMediaAgentQueuedJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Artisan;

class CheckPendingVideosJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;
    use SocialMediaAgentQueuedJob;

    public function middleware(): array
    {
        return [
            (new WithoutOverlapping('social-media-agent:check-pending-videos'))
                ->expireAfter($this->timeout),
        ];
    }

    public function handle(): void
    {
        Artisan::call('social-media-agent:check-pending-videos', ['--no-ansi' => true]);
    }
}

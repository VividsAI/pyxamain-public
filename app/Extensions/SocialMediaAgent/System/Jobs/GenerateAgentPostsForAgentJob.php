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

class GenerateAgentPostsForAgentJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;
    use SocialMediaAgentQueuedJob;

    public function __construct(
        public readonly int $agentId,
        public readonly bool $force = false
    ) {}

    public function middleware(): array
    {
        return [
            (new WithoutOverlapping("social-media-agent:generate-posts:{$this->agentId}"))
                ->expireAfter($this->timeout),
        ];
    }

    public function handle(): void
    {
        $parameters = [
            '--agent'   => (string) $this->agentId,
            '--no-ansi' => true,
        ];

        if ($this->force) {
            $parameters['--force'] = true;
        }

        Artisan::call('social-media-agent:generate-posts', $parameters);
    }
}

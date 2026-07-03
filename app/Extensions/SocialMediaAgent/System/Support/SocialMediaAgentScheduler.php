<?php

declare(strict_types=1);

namespace App\Extensions\SocialMediaAgent\System\Support;

use App\Extensions\SocialMediaAgent\System\Jobs\CheckPendingImagesJob;
use App\Extensions\SocialMediaAgent\System\Jobs\CheckPendingVideosJob;
use App\Extensions\SocialMediaAgent\System\Jobs\GenerateAgentPostsJob;
use App\Helpers\Classes\Helper;
use App\Helpers\Classes\MarketplaceHelper;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

class SocialMediaAgentScheduler
{
    private const CACHE_PREFIX = 'social_media_agent:schedule:';

    /**
     * @var array<string, array{job: class-string, minutes: int}>
     */
    private const INTERVAL_TASKS = [
        'generate_posts'      => ['job' => GenerateAgentPostsJob::class, 'minutes' => 2],
        'check_pending_images'=> ['job' => CheckPendingImagesJob::class, 'minutes' => 15],
        'check_pending_videos'=> ['job' => CheckPendingVideosJob::class, 'minutes' => 15],
    ];

    public function __construct(
        protected Dispatcher $dispatcher
    ) {}

    public function isEnabled(): bool
    {
        return MarketplaceHelper::isRegistered('social-media-agent') && ! Helper::appIsDemo();
    }

    /**
     * @return array<int, string>
     */
    public function dispatchDueJobs(bool $sync = false): array
    {
        if (! $this->isEnabled()) {
            return [];
        }

        $dispatched = [];

        foreach (self::INTERVAL_TASKS as $name => $task) {
            if (! $this->isIntervalTaskDue($name, $task['minutes'])) {
                continue;
            }

            $this->dispatchJob($task['job'], $sync);
            $this->markIntervalTaskRun($name);
            $dispatched[] = $name;
        }

        return $dispatched;
    }

    protected function isIntervalTaskDue(string $name, int $minutes): bool
    {
        $lastRun = Cache::get(self::CACHE_PREFIX . 'interval:' . $name);

        if (! $lastRun) {
            return true;
        }

        return Carbon::parse($lastRun)->diffInMinutes(now()) >= $minutes;
    }

    protected function markIntervalTaskRun(string $name): void
    {
        Cache::put(self::CACHE_PREFIX . 'interval:' . $name, now()->toDateTimeString(), now()->addDay());
    }

    /**
     * @param  class-string  $jobClass
     */
    protected function dispatchJob(string $jobClass, bool $sync): void
    {
        $job = (new $jobClass)->onQueue('social-media-agent');

        if ($sync) {
            $this->dispatcher->dispatchSync($job);

            return;
        }

        $this->dispatcher->dispatch($job);
    }
}

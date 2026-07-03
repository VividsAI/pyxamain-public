<?php

declare(strict_types=1);

namespace App\Extensions\SocialMediaAgent\System\Jobs\Concerns;

trait SocialMediaAgentQueuedJob
{
    public int $tries = 1;

    public int $timeout = 900;
}

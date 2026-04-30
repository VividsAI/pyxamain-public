<?php

namespace App\Jobs;

use App\Extensions\SocialMedia\System\Enums\StatusEnum;
use App\Extensions\SocialMedia\System\Enums\LogStatusEnum;
use App\Extensions\SocialMedia\System\Models\SocialMediaPost;
use App\Extensions\SocialMedia\System\Models\SocialMediaSharedLog;
use App\Extensions\SocialMedia\System\Models\SocialMediaPlatform;
use App\Services\LateManager;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class SyncLatePostStatusJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public ?string $postId;
    public ?string $publishedAt;

    public function __construct(string $postId,?string $publishedAt )
    {
        $this->postId = $postId;
        $this->publishedAt = $publishedAt;

    }

    public function handle(): void
    {
        $post = SocialMediaPost::where('post_id', $this->postId)->where('status','scheduled')->first();
        if (! $post) {
            return;
        }
        $post->status = 'published';
        $post->posted_at = $this->publishedAt ?  \Carbon\Carbon::parse($this->publishedAt) : now();
      
        $post->save();
    }
}
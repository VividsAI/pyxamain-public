<?php

namespace App\Extensions\SocialMediaAgent\System\Console\Commands;

use App\Extensions\SocialMediaAgent\System\Models\SocialMediaAgentPost;
use App\Extensions\SocialMediaAgent\System\Services\ImageGenerationService;
use App\Extensions\SocialMediaAgent\System\Support\PlatformMediaSpec;
use App\Extensions\SocialMediaAgent\System\Support\SocialMediaAgentPollJobDispatcher;
use App\Extensions\SocialMediaAgent\System\Support\SocialMediaAgentSharedPostFactory;
use Exception;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class RegeneratePostImagesCommand extends Command
{
    protected $signature = 'social-media-agent:regenerate-images
                            {--agent= : Only process posts for a specific agent ID}
                            {--status= : Filter by post status (draft, scheduled, published)}
                            {--limit=0 : Maximum number of posts to process (0 = all)}
                            {--force : Regenerate all posts regardless of current image status}
                            {--delay=2 : Delay in seconds between API calls}';

    protected $description = 'Regenerate images for agent posts that have no images';

    protected ImageGenerationService $imageService;

    public function __construct(ImageGenerationService $imageService)
    {
        parent::__construct();
        $this->imageService = $imageService;
    }

    public function handle(): int
    {
        $agentId = $this->option('agent');
        $status = $this->option('status');
        $limit = (int) $this->option('limit');
        $force = $this->option('force');
        $delay = max(1, (int) $this->option('delay'));

        $this->info('Regenerating images for agent posts...');
        $this->info('Using model: ' . $this->imageService->getModel());

        if ($force) {
            $this->warn('Force mode: processing ALL posts regardless of image status.');
        }

        $query = SocialMediaAgentPost::query()
            ->whereHas('agent', fn ($q) => $q->where('has_image', true));

        if (! $force) {
            $query->whereIn('image_status', ['none', 'failed', '']);
        }

        if ($agentId) {
            $query->where('agent_id', $agentId);
        }

        if ($status) {
            $query->where('status', $status);
        }

        if ($limit > 0) {
            $query->limit($limit);
        }

        $posts = $query->with(['agent.user', 'platform'])->orderBy('id')->get()->filter(
            static fn (SocialMediaAgentPost $post): bool => ! data_get($post->ai_metadata, 'shared_content')
                || (bool) data_get($post->ai_metadata, 'shared_content_primary')
        )->values();

        if ($posts->isEmpty()) {
            $this->info('No posts found that need image regeneration.');

            return self::SUCCESS;
        }

        $this->info("Found {$posts->count()} post(s) to process.");
        $this->newLine();

        $bar = $this->output->createProgressBar($posts->count());
        $bar->start();

        $success = 0;
        $pending = 0;
        $failed = 0;

        foreach ($posts as $post) {
            try {
                $content = $post->content ?? '';

                if (empty($content)) {
                    $bar->advance();
                    $failed++;

                    continue;
                }

                $agent = $post->agent;
                $platformSlugs = $agent ? PlatformMediaSpec::platformSlugsForAgent($agent) : [];
                $usesSharedContent = count($agent?->platform_ids ?? []) > 1;
                $publishingType = $post->publishing_type?->value ?? $post->publishing_type ?? 'post';

                $result = $this->imageService->generateImageForPost($content, [
                    'tone'            => $agent?->tone,
                    'language'        => $agent?->language,
                    'user'            => $agent?->user,
                    'resolution'      => '1K',
                    'platform'        => $usesSharedContent ? null : $post->platform?->platform,
                    'publishing_type' => $publishingType,
                    'platform_slugs'  => $platformSlugs,
                    'aspect_ratio'    => $usesSharedContent
                        ? PlatformMediaSpec::compatibleImageAspectRatio($platformSlugs, $publishingType)
                        : PlatformMediaSpec::imageAspectRatio((string) $post->platform?->platform, $publishingType),
                ]);

                $imageModel = (string) ($result['image_model'] ?? $this->imageService->getModel());

                if (! $result['success']) {
                    $post->update([
                        'image_status' => 'failed',
                        'image_model'  => $imageModel,
                    ]);
                    $failed++;
                    Log::warning("RegenerateImages: Failed for post {$post->id}", [
                        'error' => $result['error'] ?? 'Unknown',
                    ]);
                    $bar->advance();
                    sleep($delay);

                    continue;
                }

                $updateData = [
                    'image_request_id' => $result['request_id'] ?? null,
                    'image_status'     => 'pending',
                    'image_model'      => $imageModel,
                ];

                if (! empty($result['image_url'])) {
                    $updateData['media_urls'] = [$result['image_url']];
                    $updateData['image_status'] = 'completed';
                    $success++;
                } else {
                    $pending++;
                }

                if ($usesSharedContent) {
                    SocialMediaAgentSharedPostFactory::applyPostAndSiblingUpdates($post, $updateData);
                } else {
                    $post->update($updateData);
                }

                SocialMediaAgentPollJobDispatcher::dispatchPollsForPost($post->fresh());
            } catch (Exception $e) {
                $failed++;
                $post->update(['image_status' => 'failed']);
                Log::error("RegenerateImages: Error for post {$post->id}: " . $e->getMessage());
            }

            $bar->advance();
            sleep($delay);
        }

        $bar->finish();
        $this->newLine(2);

        $this->info("Completed: {$success}");
        $this->info("Pending (polling needed): {$pending}");

        if ($failed > 0) {
            $this->warn("Failed: {$failed}");
        }

        if ($pending > 0) {
            $this->newLine();
            $this->info('Pending images are being polled via queue jobs on the social-media-agent queue.');
        }

        return self::SUCCESS;
    }
}

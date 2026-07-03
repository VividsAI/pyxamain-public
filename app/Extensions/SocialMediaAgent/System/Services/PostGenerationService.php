<?php

namespace App\Extensions\SocialMediaAgent\System\Services;

use App\Domains\Entity\Enums\EntityEnum;
use App\Extensions\SocialMedia\System\Models\SocialMediaPlatform;
use App\Extensions\SocialMediaAgent\System\Models\SocialMediaAgent;
use App\Extensions\SocialMediaAgent\System\Models\SocialMediaAgentPost;
use App\Extensions\SocialMediaAgent\System\Support\OpenAiChatClient;
use App\Extensions\SocialMediaAgent\System\Support\PlatformMediaSpec;
use App\Extensions\SocialMediaAgent\System\Support\PlatformPublishingCapability;
use App\Extensions\SocialMediaAgent\System\Support\SocialMediaAgentCreditService;
use App\Extensions\SocialMediaAgent\System\Support\SocialMediaAgentPollJobDispatcher;
use App\Extensions\SocialMediaAgent\System\Support\SocialMediaAgentSharedPostFactory;
use App\Helpers\Classes\ApiHelper;
use App\Models\User;
use Exception;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use JsonException;

class PostGenerationService
{
    protected string $model;

    protected ?ImageGenerationService $imageService = null;

    protected ?VideoGenerationService $videoService = null;

    public function __construct()
    {
        $this->model = EntityEnum::GPT_5_4_MINI->value;
    }

    protected array $industryKeywords = [
        'Fashion & Apparel'      => ['fashion', 'apparel', 'clothing', 'boutique', 'style', 'couture', 'streetwear', 'wardrobe', 'runway', 'designer'],
        'Beauty & Cosmetics'     => ['beauty', 'cosmetic', 'skincare', 'makeup', 'salon', 'spa', 'haircare', 'fragrance'],
        'Technology & SaaS'      => ['tech', 'technology', 'software', 'saas', 'app', 'platform', 'digital', 'ai', 'cloud', 'startup'],
        'Health & Wellness'      => ['wellness', 'health', 'fitness', 'gym', 'yoga', 'nutrition', 'healthcare', 'mental health'],
        'Food & Beverage'        => ['restaurant', 'cafe', 'food', 'beverage', 'catering', 'bakery', 'culinary', 'chef'],
        'Travel & Hospitality'   => ['travel', 'hotel', 'tourism', 'resort', 'hospitality', 'destination', 'tour'],
        'Finance & Consulting'   => ['finance', 'investment', 'consulting', 'accounting', 'banking', 'wealth'],
        'Education & Coaching'   => ['education', 'course', 'coaching', 'training', 'school', 'learning', 'mentorship'],
        'Real Estate'            => ['real estate', 'property', 'broker', 'realtor', 'housing', 'mortgage'],
        'Automotive & Mobility'  => ['auto', 'automotive', 'car', 'dealership', 'mobility', 'garage', 'vehicle'],
    ];

    protected array $postTypeGuidelines = [
        'announcements'      => [
            'label'        => 'Announcement',
            'instructions' => 'Highlight important company news, launches, or milestones with specific dates and next steps.',
        ],
        'product_promotions' => [
            'label'        => 'Product Promotion',
            'instructions' => 'Spotlight a specific product or offer, focus on benefits, and include a compelling call-to-action or incentive.',
        ],
        'informative'        => [
            'label'        => 'Informative',
            'instructions' => 'Share educational insights, explain key concepts, or provide valuable context that helps the audience learn something new.',
        ],
        'customer_stories'   => [
            'label'        => 'Customer Story',
            'instructions' => 'Tell a realistic customer success story with quotes, before/after results, or metrics that show impact.',
        ],
        'tips_and_tricks'    => [
            'label'        => 'Tips & Tricks',
            'instructions' => 'Offer practical, actionable tips or step-by-step advice the audience can apply immediately.',
        ],
    ];

    /**
     * Generate a social media post based on agent configuration
     */
    public function generatePost(SocialMediaAgent|Builder|Model $agent, array $options = []): array
    {
        try {
            ApiHelper::setOpenAiKey();

            $generationSettings = [
                'tone'             => $options['tone'] ?? $agent->tone,
                'language'         => $options['language'] ?? $agent->language,
                'hashtag_count'    => $options['hashtag_count'] ?? $agent->hashtag_count,
                'include_hashtags' => array_key_exists('include_hashtags', $options) ? (bool) $options['include_hashtags'] : true,
                'include_emojis'   => array_key_exists('include_emojis', $options) ? (bool) $options['include_emojis'] : null,
                'approximate_words'=> $options['approximate_words'] ?? $agent->approximate_words,
            ];

            $customPostTypes = null;
            if (isset($options['post_types']) && is_array($options['post_types'])) {
                $customPostTypes = $this->filterSupportedPostTypes($options['post_types']);
                if (empty($customPostTypes)) {
                    $customPostTypes = null;
                }
            }

            if ($generationSettings['include_hashtags'] === false) {
                $generationSettings['hashtag_count'] = 0;
            }

            $selectedPostType = $options['post_type'] ?? null;
            if ($selectedPostType && ! $this->isSupportedPostType($selectedPostType)) {
                $selectedPostType = null;
            }

            if ($customPostTypes && $selectedPostType && ! in_array($selectedPostType, $customPostTypes, true)) {
                $selectedPostType = null;
            }

            if (! $selectedPostType) {
                if ($customPostTypes) {
                    if ($agent->exists) {
                        $selectedPostType = $this->getNextPostTypeForAgent($agent, $customPostTypes);
                    } else {
                        $selectedPostType = $customPostTypes[0];
                    }
                } else {
                    $selectedPostType = $this->getNextPostTypeForAgent($agent);
                }
            }

            if ($selectedPostType) {
                $generationSettings['post_type'] = $selectedPostType;
            }

            $user = $this->resolveUser($agent, $options);
            $platformSlug = is_string($options['platform'] ?? null) ? strtolower($options['platform']) : null;
            $publishingType = (string) ($options['publishing_type'] ?? ($agent->publishing_type ?? 'post'));
            $videoOnlyPublishing = PlatformPublishingCapability::isVideoOnlyPublishingType($publishingType);
            $platformSlugs = $this->resolvePlatformSlugs($agent, $options);
            $platformIds = array_map('intval', $agent->platform_ids ?? []);
            $sharedAcrossPlatforms = array_key_exists('shared_across_platforms', $options)
                ? (bool) $options['shared_across_platforms']
                : count($platformIds) > 1;

            $prompt = $this->buildPrompt($agent, array_merge($options, [
                'platform_slugs'          => $platformSlugs,
                'shared_across_platforms' => $sharedAcrossPlatforms,
                'publishing_type'         => $publishingType,
            ]), $generationSettings);
            $textModel = EntityEnum::from($this->model);
            $billing = [
                'text_model'      => $textModel->value,
                'image_deducted'  => 0,
                'video_deducted'  => 0,
                'image_refunded'  => false,
                'video_refunded'  => false,
            ];
            $chargedTextSegments = [];

            if ($user !== null) {
                $affordabilityAgent = $agent instanceof SocialMediaAgent
                    ? $agent
                    : new SocialMediaAgent($agent->getAttributes());

                $affordability = SocialMediaAgentCreditService::canAffordPostGeneration(
                    $affordabilityAgent,
                    $user,
                    is_string($platformSlug) ? $platformSlug : null,
                    [
                        'image_resolution' => $options['image_resolution'] ?? '1K',
                        'platform_slugs'   => $sharedAcrossPlatforms ? $platformSlugs : [],
                    ]
                );

                if (! $affordability['can_afford']) {
                    return [
                        'success'              => false,
                        'insufficient_credits' => true,
                        'error'                => $affordability['error'] ?? __('You do not have enough credits to generate this post.'),
                    ];
                }
            }

            $result = OpenAiChatClient::complete(
                [
                    [
                        'role'    => 'system',
                        'content' => $this->getSystemPrompt($agent, $generationSettings),
                    ],
                    [
                        'role'    => 'user',
                        'content' => $prompt,
                    ],
                ],
                EntityEnum::from($this->model),
                1000,
                $this->getTemperature($agent->creativity),
                60,
                $user
            );

            if (! $result['success']) {
                Log::error('PostGenerationService API Error: ' . ($result['error'] ?? 'Unknown error'));

                return [
                    'success'              => false,
                    'insufficient_credits' => str_contains(strtolower((string) ($result['error'] ?? '')), 'credit'),
                    'error'                => $result['error'] ?? 'Failed to generate post',
                ];
            }

            $content = $result['content'];
            if ($user !== null) {
                $chargedTextSegments[] = $content;
            }

            $post = $this->parsePostContent($content, $agent, $generationSettings);

            if ($post['success'] && $selectedPostType) {
                $post['post_type'] = $selectedPostType;
                $post['metadata']['post_type'] = $selectedPostType;
            }

            // Generate image if agent has_image enabled (not for Reels / Spotlight)
            if ($post['success'] && $agent->has_image && ! $videoOnlyPublishing && ! ($options['skip_media_generation'] ?? false)) {
                $imageSourceContent = $post['content_without_hashtags'] ?? $post['content'];

                $imageResult = $this->getImageService()->generateImageForPost($imageSourceContent, [
                    'tone'            => $agent->tone,
                    'language'        => $agent->language,
                    'user'            => $user,
                    'resolution'      => $options['image_resolution'] ?? '1K',
                    'platform'        => $sharedAcrossPlatforms ? null : $platformSlug,
                    'publishing_type' => $publishingType,
                    'platform_slugs'  => $platformSlugs,
                    'aspect_ratio'    => $sharedAcrossPlatforms
                        ? PlatformMediaSpec::compatibleImageAspectRatio($platformSlugs, $publishingType)
                        : ($platformSlug
                            ? PlatformMediaSpec::imageAspectRatio($platformSlug, $publishingType)
                            : PlatformMediaSpec::compatibleImageAspectRatio($platformSlugs, $publishingType)),
                ]);

                $imageModel = $imageResult['image_model'] ?? $this->getImageService()->getModel();
                $billing['image_deducted'] = (int) ($imageResult['credits_deducted'] ?? 0);
                $billing['image_model'] = $imageModel;

                if (! empty($imageResult['charged_prompt'])) {
                    $chargedTextSegments[] = (string) $imageResult['charged_prompt'];
                }

                if ($imageResult['success']) {
                    $imageStatus = $this->normalizeImageStatus($imageResult['status'] ?? null);

                    if (! empty($imageResult['image_url'])) {
                        $post['image_url'] = $imageResult['image_url'];
                        $post['metadata']['image_generated'] = true;
                        $imageStatus = 'completed';
                    } else {
                        $post['metadata']['image_generated'] = false;
                    }

                    $imageRequestId = $imageResult['request_id'] ?? null;

                    $post['metadata']['image_request_id'] = $imageRequestId;
                    $post['metadata']['image_status'] = $imageStatus;
                    $post['metadata']['image_model'] = $imageModel;
                    $post['metadata']['image_prompt'] = $imageResult['prompt'] ?? null;
                    $post['metadata']['image_resolution'] = $options['image_resolution'] ?? '1K';

                    $post['image_request_id'] = $imageRequestId;
                    $post['image_status'] = $imageStatus ?? 'pending';
                    $post['image_model'] = $imageModel;
                    $post['image_prompt'] = $imageResult['prompt'] ?? null;
                } else {
                    $billing = $this->restoreMediaCreditsOnly($user, $billing);
                    $post = $this->applyFailedImageGeneration(
                        $post,
                        (string) ($imageResult['error'] ?? __('Image generation failed.'))
                    );
                }
            }

            if ($post['success'] && $user !== null && $agent instanceof SocialMediaAgent && ! ($options['skip_media_generation'] ?? false)) {
                $requiresVideo = $videoOnlyPublishing || (
                    $sharedAcrossPlatforms
                        ? SocialMediaAgentCreditService::agentRequiresVideoForAnyPlatform($agent, $platformSlugs)
                        : SocialMediaAgentCreditService::agentRequiresVideo($agent, is_string($platformSlug) ? $platformSlug : null)
                );

                if ($requiresVideo) {
                    $videoResult = $this->getVideoService()->generateVideoForPost(
                        $post['content_without_hashtags'] ?? $post['content'],
                        [
                            'platform'        => $sharedAcrossPlatforms ? ($platformSlugs[0] ?? '') : $platformSlug,
                            'publishing_type' => $publishingType,
                            'platform_slugs'  => $platformSlugs,
                            'user'            => $user,
                        ]
                    );

                    $billing['video_deducted'] = (int) ($videoResult['credits_deducted'] ?? 0);
                    $billing['video_model'] = $videoResult['video_model'] ?? VideoGenerationService::KIE_VEO_MODEL;

                    if ($videoResult['success']) {
                        $post['video_request_id'] = $videoResult['request_id'] ?? null;
                        $post['video_status'] = $videoResult['status'] ?? 'pending';
                        $post['video_urls'] = ! empty($videoResult['video_url']) ? [$videoResult['video_url']] : [];
                        $post['metadata']['video_status'] = $post['video_status'];
                        $post['metadata']['video_request_id'] = $post['video_request_id'];
                        $post['metadata']['video_model'] = $videoResult['video_model'] ?? VideoGenerationService::KIE_VEO_MODEL;

                        if (! empty($videoResult['prompt'])) {
                            $post['metadata']['video_prompt'] = $videoResult['prompt'];
                        }

                        if ($post['video_status'] === 'completed') {
                            $post['metadata']['video_generated'] = true;
                        }
                    } else {
                        $billing = $this->restoreMediaCreditsOnly($user, $billing);
                        $post = $this->applyFailedVideoGeneration(
                            $post,
                            (string) ($videoResult['error'] ?? __('Video generation failed.'))
                        );
                    }
                }
            }

            if ($post['success']) {
                $post['metadata'] = SocialMediaAgentCreditService::mergeBillingMetadata($billing, $post['metadata'] ?? []);
            }

            return $post;
        } catch (Exception $e) {
            Log::error('PostGenerationService Error: ' . $e->getMessage());

            return [
                'success' => false,
                'error'   => $e->getMessage(),
            ];
        }
    }

    /**
     * Get or create image service
     */
    protected function getImageService(): ImageGenerationService
    {
        if (! $this->imageService) {
            $this->imageService = new ImageGenerationService;
        }

        return $this->imageService;
    }

    protected function getVideoService(): VideoGenerationService
    {
        if (! $this->videoService) {
            $this->videoService = new VideoGenerationService;
        }

        return $this->videoService;
    }

    /**
     * @param  array<string, mixed>  $billing
     * @return array<string, mixed>
     */
    protected function restoreMediaCreditsOnly(?User $user, array $billing): array
    {
        if ($user === null) {
            return $billing;
        }

        if ((int) ($billing['image_deducted'] ?? 0) > 0) {
            SocialMediaAgentCreditService::restoreImageCredits($user, (int) $billing['image_deducted']);
            $billing['image_deducted'] = 0;
        }

        if ((int) ($billing['video_deducted'] ?? 0) > 0) {
            SocialMediaAgentCreditService::restoreVideoCredits($user, (int) $billing['video_deducted']);
            $billing['video_deducted'] = 0;
        }

        return $billing;
    }

    /**
     * @param  array<string, mixed>  $post
     * @return array<string, mixed>
     */
    protected function applyFailedImageGeneration(array $post, string $error): array
    {
        $post['image_status'] = 'failed';
        $post['image_request_id'] = null;
        $post['metadata']['image_status'] = 'failed';
        $post['metadata']['image_generated'] = false;
        $post['metadata']['image_request_id'] = null;
        $post['metadata']['media_error'] = $error;
        $post['error_message'] = $error;
        $post['media_generation_failed'] = true;

        return $post;
    }

    /**
     * @param  array<string, mixed>  $post
     * @return array<string, mixed>
     */
    protected function applyFailedVideoGeneration(array $post, string $error): array
    {
        $post['video_status'] = 'failed';
        $post['video_request_id'] = null;
        $post['video_urls'] = [];
        $post['metadata']['video_status'] = 'failed';
        $post['metadata']['video_generated'] = false;
        $post['metadata']['video_request_id'] = null;
        $post['metadata']['media_error'] = $error;
        $post['error_message'] = $error;
        $post['media_generation_failed'] = true;

        return $post;
    }

    /**
     * @param  array<int, string>  $chargedTextSegments
     * @param  array<string, mixed>  $billing
     */
    protected function rollbackChargedCredits(
        ?User $user,
        array $chargedTextSegments,
        array $billing,
        EntityEnum $textModel
    ): void {
        if ($user === null) {
            return;
        }

        foreach ($chargedTextSegments as $segment) {
            SocialMediaAgentCreditService::restoreTextCredits($user, $segment, $textModel);
        }

        if ((int) ($billing['image_deducted'] ?? 0) > 0) {
            SocialMediaAgentCreditService::restoreImageCredits($user, (int) $billing['image_deducted']);
        }

        if ((int) ($billing['video_deducted'] ?? 0) > 0) {
            SocialMediaAgentCreditService::restoreVideoCredits($user, (int) $billing['video_deducted']);
        }
    }

    protected function resolveUser(SocialMediaAgent|Builder|Model $agent, array $options = []): ?User
    {
        if (isset($options['user']) && $options['user'] instanceof User) {
            return $options['user'];
        }

        if ($agent instanceof SocialMediaAgent) {
            if ($agent->relationLoaded('user')) {
                return $agent->user;
            }

            if ($agent->user_id) {
                return $agent->user()->first();
            }
        }

        return Auth::user();
    }

    /**
     * @return array<int, string>
     */
    protected function resolvePlatformSlugs(SocialMediaAgent|Builder|Model $agent, array $options = []): array
    {
        if (! empty($options['platform_slugs']) && is_array($options['platform_slugs'])) {
            return array_values(array_filter(array_map(
                static fn ($slug) => strtolower(trim((string) $slug)),
                $options['platform_slugs']
            )));
        }

        if ($agent instanceof SocialMediaAgent && $agent->exists) {
            if ($agent->relationLoaded('platforms')) {
                return $agent->platforms
                    ->pluck('platform')
                    ->filter()
                    ->map(static fn ($slug) => strtolower((string) $slug))
                    ->values()
                    ->all();
            }

            return PlatformMediaSpec::platformSlugsForAgent($agent);
        }

        return [];
    }

    /**
     * Generate multiple posts at once
     */
    public function generateBulkPosts(SocialMediaAgent $agent, int $count = 5): array
    {
        $posts = [];

        for ($i = 0; $i < $count; $i++) {
            $post = $this->generatePost($agent, [
                'variation' => $i + 1,
            ]);

            if (isset($post['success']) && $post['success']) {
                $posts[] = $post;
            }

            // Add small delay to avoid rate limiting
            if ($i < $count - 1) {
                usleep(500000); // 0.5 seconds
            }
        }

        return $posts;
    }

    public function generateOnePost(SocialMediaAgent $agent, ?string $argsString = null): ?SocialMediaAgentPost
    {
        $payload = [];

        if ($argsString) {
            try {
                $decoded = json_decode($argsString, true, 512, JSON_THROW_ON_ERROR);
                if (is_array($decoded)) {
                    $payload = $decoded;
                }
            } catch (JsonException $e) {
                Log::error('generateOnePost payload error: ' . $e->getMessage());

                return null;
            }
        }

        $options = [];

        foreach (['topic', 'platform', 'tone', 'language', 'call_to_action', 'post_type'] as $key) {
            if (! empty($payload[$key])) {
                $options[$key] = $payload[$key];
            }
        }

        if (isset($payload['include_hashtags'])) {
            $includeHashtags = filter_var($payload['include_hashtags'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            if ($includeHashtags !== null) {
                $options['include_hashtags'] = $includeHashtags;
            }
        }

        if (isset($payload['include_emojis'])) {
            $includeEmojis = filter_var($payload['include_emojis'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            if ($includeEmojis !== null) {
                $options['include_emojis'] = $includeEmojis;
            }
        }

        $usesSharedContent = count($agent->platform_ids ?? []) > 1;

        $options['shared_across_platforms'] = $usesSharedContent;
        $options['user'] = $agent->user;
        $options['publishing_type'] = $agent->publishing_type ?? 'post';

        if ($usesSharedContent) {
            $options['platform_slugs'] = PlatformMediaSpec::platformSlugsForAgent($agent);
        }

        $result = $this->generatePost($agent, $options);

        if (! data_get($result, 'success')) {
            Log::warning('generateOnePost failed: ' . data_get($result, 'error', 'Unknown error'));

            return null;
        }

        $platformId = $this->resolvePlatformId($agent, $payload['platform'] ?? null);

        if (! $platformId) {
            Log::warning('generateOnePost: missing platform for agent ' . $agent->id);

            return null;
        }

        $mediaUrls = [];
        $imageRequestId = $result['image_request_id'] ?? data_get($result, 'metadata.image_request_id');
        $imageStatus = $result['image_status'] ?? data_get($result, 'metadata.image_status', 'none');

        if (! empty($result['image_url'])) {
            $mediaUrls[] = $result['image_url'];
            $imageStatus = 'completed';
        } elseif ($imageRequestId) {
            $imageStatus = $imageStatus !== 'none' ? $imageStatus : 'pending';
        } elseif ($imageStatus !== 'failed') {
            $imageStatus = 'none';
        }

        $metadata = array_filter(array_merge($result['metadata'] ?? [], [
            'source'                => 'chat_tool',
            'requested_topic'       => $payload['topic'] ?? null,
            'requested_platform'    => $payload['platform'] ?? null,
            'requested_cta'         => $payload['call_to_action'] ?? null,
        ]));

        if ($usesSharedContent) {
            $metadata = array_merge($metadata, [
                'shared_content'         => true,
                'shared_content_group'   => (string) Str::uuid(),
                'shared_content_primary' => true,
            ]);
        }

        [$videoUrls, $videoRequestId, $videoStatus, $videoMetadata] = SocialMediaAgentSharedPostFactory::prepareVideoData($result);
        $metadata = array_merge($metadata, array_filter($videoMetadata));

        $postType = $result['post_type'] ?? 'post';

        if ($videoRequestId || $videoUrls !== []) {
            $postType = SocialMediaAgentPost::TYPE_VIDEO;
        }

        $post = SocialMediaAgentPost::create([
            'agent_id'         => $agent->id,
            'platform_id'      => $platformId,
            'content'          => $result['full_text'],
            'post_type'        => $postType,
            'publishing_type'  => $agent->publishing_type ?? 'post',
            'media_urls'       => $mediaUrls,
            'image_request_id' => $imageRequestId,
            'image_status'     => $imageStatus,
            'video_urls'       => $videoUrls,
            'video_request_id' => $videoRequestId,
            'video_status'     => $videoStatus,
            'hashtags'         => $result['hashtags'] ?? [],
            'ai_metadata'      => $metadata,
            'error_message'    => $result['error_message'] ?? data_get($result, 'metadata.media_error'),
            'status'           => SocialMediaAgentPost::STATUS_DRAFT,
        ]);

        SocialMediaAgentPollJobDispatcher::dispatchPollsForPost($post);

        return $post->fresh(['platform']);
    }

    /**
     * Build the generation prompt
     */
    protected function buildPrompt(SocialMediaAgent $agent, array $options = [], array $generationSettings = []): string
    {
        $variation = $options['variation'] ?? 1;
        $baseContent = trim((string) ($options['base_content'] ?? ''));
        $requestedTopic = trim((string) ($options['topic'] ?? ''));
        $requestedPlatform = trim((string) ($options['platform'] ?? ''));
        $platformSlugs = array_values(array_filter(array_map(
            static fn ($slug) => strtolower(trim((string) $slug)),
            (array) ($options['platform_slugs'] ?? [])
        )));
        $sharedAcrossPlatforms = (bool) ($options['shared_across_platforms'] ?? false);
        $requestedCta = trim((string) ($options['call_to_action'] ?? ''));
        $task = $baseContent !== ''
            ? 'Rewrite the existing post content below into a refreshed, higher-performing variation while keeping the core message intact.'
            : 'Create an engaging social media post (variation #' . $variation . ') based on the following information:';

        if ($requestedTopic !== '' && $baseContent === '') {
            $task = 'Create an engaging social media post focused on: "' . $requestedTopic . '". Use the agent context below to stay on-brand.';
        }

        // Build context from agent data
        $context = [];

        if ($agent->site_description) {
            $context[] = "Business Description: {$agent->site_description}";
        }

        if ($agent->scraped_content && isset($agent->scraped_content['summary'])) {
            $context[] = "Website Summary: {$agent->scraped_content['summary']}";
        }

        if ($agent->branding_description) {
            $context[] = "Branding: {$agent->branding_description}";
        }

        if ($agent->target_audience) {
            $audiences = collect($agent->target_audience)->pluck('name')->toArray();
            $context[] = 'Target Audiences: ' . implode(', ', $audiences);
        }

        $industryGuidance = $this->buildIndustryGuidance($agent);

        if ($industryGuidance) {
            $context[] = $industryGuidance;
        }

        if ($agent->goals) {
            $context[] = 'Marketing Goals: ' . implode(', ', $agent->goals);
        }

        $industryGuidance = $this->buildIndustryGuidance($agent);

        if ($industryGuidance) {
            $context[] = $industryGuidance;
        }

        if ($sharedAcrossPlatforms && $platformSlugs !== []) {
            $labels = array_map(
                static fn (string $slug) => ucfirst(str_replace('-', ' ', $slug)),
                $platformSlugs
            );
            $context[] = 'Target Platforms (same content will be posted to all): ' . implode(', ', $labels);
        } elseif ($requestedPlatform) {
            $context[] = 'Target Platform: ' . ucfirst($requestedPlatform);
        }

        if ($requestedTopic) {
            $context[] = 'Requested Topic: ' . $requestedTopic;
        }

        $contextString = implode("\n", array_filter($context));

        $ctaTemplates = '';
        if ($agent->cta_templates && count($agent->cta_templates) > 0) {
            $ctaTemplates = "\nAvailable CTA Templates:\n" . implode("\n", array_filter($agent->cta_templates));
        }

        $existingContentBlock = '';

        if ($baseContent !== '') {
            $existingContentBlock = "\nExisting Post Content:\n\"\"\"\n{$baseContent}\n\"\"\"\n\nWhen rewriting, preserve the main value proposition but improve clarity, hook, and engagement. Avoid repeating sentences verbatim unless necessary.";
        }

        $tone = $generationSettings['tone'] ?? $agent->tone;
        $language = $generationSettings['language'] ?? $agent->language;
        $approximateWords = $generationSettings['approximate_words'] ?? $agent->approximate_words;
        $hashtagCount = $generationSettings['hashtag_count'] ?? $agent->hashtag_count;
        $includeHashtags = $generationSettings['include_hashtags'] ?? true;
        $includeEmojis = $generationSettings['include_emojis'] ?? null;
        $selectedPostType = $generationSettings['post_type'] ?? null;

        $requirements = [];

        if (! empty($tone)) {
            $requirements[] = '- Tone: ' . $tone;
        }

        if (! empty($approximateWords)) {
            $requirements[] = '- Target length: approximately ' . $approximateWords . ' words.';
        }

        if (! empty($language)) {
            $requirements[] = '- Language: ' . $language;
        }

        if ($sharedAcrossPlatforms && $platformSlugs !== []) {
            $requirements[] = '- Write one versatile post suitable for cross-posting on: '
                . implode(', ', array_map(
                    static fn (string $slug) => ucfirst(str_replace('-', ' ', $slug)),
                    $platformSlugs
                )) . '.';
        } elseif ($requestedPlatform) {
            $requirements[] = '- Optimize specifically for ' . ucfirst($requestedPlatform) . '.';
        }

        if ($requestedTopic) {
            $requirements[] = '- Keep the message tightly aligned with the requested topic.';
        }

        if ($requestedCta) {
            $requirements[] = '- Include or adapt this call-to-action: ' . $requestedCta;
        }

        if ($includeHashtags) {
            if (! empty($hashtagCount)) {
                $requirements[] = "- Include up to {$hashtagCount} relevant hashtags.";
            } else {
                $requirements[] = '- Include only highly relevant hashtags when they add value.';
            }
        } else {
            $requirements[] = '- Do not include hashtags.';
        }

        if ($includeEmojis === true) {
            $requirements[] = '- Emojis are allowed when they enhance clarity, but avoid overuse.';
        } elseif ($includeEmojis === false) {
            $requirements[] = '- Do not use emojis.';
        }

        if ($selectedPostType && isset($this->postTypeGuidelines[$selectedPostType])) {
            $guideline = $this->postTypeGuidelines[$selectedPostType];
            $requirements[] = '- Post Type: ' . ($guideline['label'] ?? ucfirst(str_replace('_', ' ', $selectedPostType))) . '. ' . ($guideline['instructions'] ?? 'Keep the content aligned with this format.');
        }

        $publishingType = strtolower((string) ($options['publishing_type'] ?? 'post'));
        $requirements[] = match ($publishingType) {
            'story' => '- Publishing format: Story. Keep copy minimal; stories are media-first and vertical (9:16).',
            'reel' => '- Publishing format: Reel. Write a short, engaging vertical video caption (9:16) with a strong hook.',
            'spotlight' => '- Publishing format: Snapchat Spotlight. Write a description up to 160 characters; hashtags are encouraged.',
            'video' => '- Publishing format: YouTube Video. Write a compelling title-worthy hook in the description; optimize for horizontal 16:9 long-form video.',
            'shorts' => '- Publishing format: YouTube Shorts. Keep the description concise for vertical 9:16 short-form video.',
            default => '- Publishing format: Standard feed post.',
        };

        if ($publishingType === 'spotlight') {
            $requirements[] = '- Keep the main caption under 160 characters because Spotlight descriptions are short.';
        }

        $requirementsString = empty($requirements)
            ? '- Follow the brand voice while keeping the copy concise and valuable.'
            : implode("\n", $requirements);
        $postTypeResponse = $selectedPostType ?? 'post';

        return <<<PROMPT
{$task}

{$contextString}
{$existingContentBlock}

Post Requirements:
{$requirementsString}
{$ctaTemplates}

Return the response in the following JSON format:
{
  "content": "The main post text without hashtags",
  "hashtags": ["hashtag1", "hashtag2", ...],
  "post_type": "post",
  "cta": "Call to action if applicable"
}

Make each variation unique and engaging. Focus on value for the target audience.
PROMPT;
    }

    /**
     * Get system prompt
     */
    protected function getSystemPrompt(SocialMediaAgent $agent, array $generationSettings = []): string
    {
        $tone = $generationSettings['tone'] ?? $agent->tone;
        $language = $generationSettings['language'] ?? $agent->language;

        return <<<SYSTEM
You are an expert social media content creator specialized in creating engaging posts for multiple platforms.

Your expertise includes:
- Writing compelling copy that resonates with target audiences
- Creating platform-optimized content
- Using effective hashtag strategies
- Incorporating strong calls-to-action
- Maintaining consistent brand voice
- Writing in multiple languages fluently

Tone to use: {$tone}
Language: {$language}

Guidelines:
- Keep the content authentic and engaging
- Use appropriate emojis sparingly (only if they enhance the message)
- Make every word count
- Focus on audience value
- Create scroll-stopping content
- Include a clear call-to-action when appropriate
- Always respond with properly formatted JSON, no additional text

Create content that would perform well on social media platforms.
SYSTEM;
    }

    /**
     * Parse the AI response
     */
    protected function parsePostContent(string $content, SocialMediaAgent $agent, array $generationSettings = []): array
    {
        try {
            // Clean the response
            $content = trim($content);
            $content = preg_replace('/```json\s*/', '', $content);
            $content = preg_replace('/```\s*/', '', $content);
            $content = trim($content);
            $data = json_decode($content, true);

            if (json_last_error() !== JSON_ERROR_NONE) {
                Log::warning('Failed to parse post content as JSON: ' . json_last_error_msg());

                return [
                    'success' => false,
                    'error'   => 'Invalid AI response format',
                ];
            }

            // Ensure all required fields are present
            $postContent = $data['content'] ?? '';
            $hashtags = $data['hashtags'] ?? [];
            $postType = $data['post_type'] ?? 'post';
            $cta = $data['cta'] ?? null;
            $postTypeOverride = $generationSettings['post_type'] ?? null;
            if ($postTypeOverride) {
                $postType = $postTypeOverride;
            }

            // Limit hashtags to the configured count
            $includeHashtags = $generationSettings['include_hashtags'] ?? true;
            $hashtagLimit = $generationSettings['hashtag_count'] ?? $agent->hashtag_count;

            if ($includeHashtags === false) {
                $hashtags = [];
            } elseif (count($hashtags) > $hashtagLimit) {
                $hashtags = array_slice($hashtags, 0, $hashtagLimit);
            }

            // Format hashtags properly (ensure they start with #)
            $hashtags = array_map(function ($tag) {
                $tag = trim($tag);

                return str_starts_with($tag, '#') ? $tag : '#' . $tag;
            }, $hashtags);

            $finalContent = $this->formatFullPost($postContent, $hashtags, $cta);

            return [
                'success'                 => true,
                'content'                 => $finalContent,
                'content_without_hashtags'=> $postContent,
                'hashtags'                => $hashtags,
                'post_type'               => $postType,
                'cta'                     => $cta,
                'full_text'               => $finalContent,
                'metadata'                => [
                    'model'           => $this->model,
                    'tone'            => $generationSettings['tone'] ?? $agent->tone,
                    'language'        => $generationSettings['language'] ?? $agent->language,
                    'generated_at'    => now()->toIso8601String(),
                    'include_hashtags'=> $includeHashtags,
                    'include_emojis'  => $generationSettings['include_emojis'] ?? null,
                    'post_type'       => $postType,
                ],
            ];
        } catch (Exception $e) {
            Log::error('Error parsing post content: ' . $e->getMessage());

            return [
                'success' => false,
                'error'   => 'Failed to parse post content',
            ];
        }
    }

    /**
     * Format the full post with content, CTA, and hashtags
     */
    protected function formatFullPost(string $content, array $hashtags, ?string $cta): string
    {
        $parts = [$content];

        if ($cta) {
            $parts[] = "\n\n" . $cta;
        }

        if (! empty($hashtags)) {
            $parts[] = "\n\n" . implode(' ', $hashtags);
        }

        return implode('', $parts);
    }

    /**
     * Get temperature based on creativity level
     */
    protected function getTemperature(?string $creativity): float
    {
        return match ($creativity) {
            'low'    => 0.3,
            'high'   => 0.9,
            default  => 0.7,
        };
    }

    protected function buildIndustryGuidance(SocialMediaAgent $agent): ?string
    {
        $contextSegments = [];

        if (is_array($agent->categories) && count($agent->categories)) {
            $contextSegments[] = implode(' ', $agent->categories);
        }

        $contextSegments[] = $agent->site_description ?? '';
        $contextSegments[] = $agent->branding_description ?? '';
        $contextSegments[] = data_get($agent->scraped_content, 'summary', '');

        if (is_array($agent->target_audience)) {
            foreach ($agent->target_audience as $audience) {
                $contextSegments[] = implode(' ', array_filter([
                    $audience['name'] ?? '',
                    $audience['segment'] ?? '',
                    $audience['description'] ?? '',
                ]));
            }
        }

        $contextText = strtolower(trim(implode(' ', array_filter($contextSegments))));

        $match = $this->matchIndustryFromText($contextText);

        if (! $match) {
            return null;
        }

        [$industryLabel, $keywords] = $match;

        return "Industry Focus: {$industryLabel}. Emphasize themes relevant to {$industryLabel} such as {$keywords}. Avoid topics unrelated to this industry.";
    }

    protected function resolvePlatformId(SocialMediaAgent $agent, ?string $requestedPlatform): ?int
    {
        $platformIds = $agent->platform_ids ?? [];

        $query = SocialMediaPlatform::query()
            ->where('user_id', $agent->user_id);

        if (! empty($platformIds)) {
            $query->whereIn('id', $platformIds);
        }

        if ($requestedPlatform) {
            $query->whereRaw('LOWER(platform) = ?', [strtolower($requestedPlatform)]);
        }

        $platform = $query->first();

        if ($platform) {
            return (int) $platform->id;
        }

        return $platformIds[0] ?? null;
    }

    protected function matchIndustryFromText(?string $text): ?array
    {
        if (! $text) {
            return null;
        }

        foreach ($this->industryKeywords as $label => $keywords) {
            foreach ($keywords as $keyword) {
                $keyword = strtolower($keyword);

                if ($keyword !== '' && str_contains($text, $keyword)) {
                    return [$label, implode(', ', $keywords)];
                }
            }
        }

        return null;
    }

    /**
     * Set the AI model to use
     */
    public function setModel(string $model): self
    {
        $this->model = $model;

        return $this;
    }

    protected function normalizeImageStatus(?string $status): ?string
    {
        if (! $status) {
            return null;
        }

        $normalized = strtolower($status);

        if (in_array($normalized, ['pending', 'processing', 'generating', 'queued'], true)) {
            return 'pending';
        }

        if (in_array($normalized, ['done', 'completed', 'success'], true)) {
            return 'completed';
        }

        if (in_array($normalized, ['failed', 'error'], true)) {
            return 'failed';
        }

        return $normalized;
    }

    public function getNextPostTypeForAgent(SocialMediaAgent $agent, ?array $overridePostTypes = null): ?string
    {
        $available = $overridePostTypes !== null
            ? $this->filterSupportedPostTypes($overridePostTypes)
            : $this->filterSupportedPostTypes($agent->post_types ?? []);

        if (empty($available)) {
            return null;
        }

        if (! $agent->exists) {
            return $available[0];
        }

        $status = $agent->post_generation_status ?? [];
        $currentIndex = (int) data_get($status, 'next_post_type_index', 0);

        $postType = $available[$currentIndex % count($available)];
        $nextIndex = ($currentIndex + 1) % count($available);

        $agent->update([
            'post_generation_status' => array_merge($status, [
                'next_post_type_index' => $nextIndex,
            ]),
        ]);

        $agent->refresh();

        return $postType;
    }

    protected function filterSupportedPostTypes(array $postTypes): array
    {
        $filtered = array_values(array_filter($postTypes, function ($type) {
            return is_string($type) && $this->isSupportedPostType($type);
        }));

        return $filtered;
    }

    protected function isSupportedPostType(string $postType): bool
    {
        return array_key_exists($postType, $this->postTypeGuidelines);
    }

    /**
     * Generate post with image description for image generation
     */
    public function generateWithImagePrompt(SocialMediaAgent $agent, array $options = []): array
    {
        $post = $this->generatePost($agent, $options);

        if (! $post['success']) {
            return $post;
        }

        // Generate image prompt based on the post content
        try {
            $imageSourceContent = $post['content_without_hashtags'] ?? $post['content'];
            $imagePrompt = "Create a visual description for a social media image that would accompany this post:\n\n{$imageSourceContent}\n\nDescribe an engaging, relevant image in 1-2 sentences. Focus on visual elements, colors, and composition.";

            $user = $this->resolveUser($agent, $options);

            $result = OpenAiChatClient::complete(
                [
                    [
                        'role'    => 'user',
                        'content' => $imagePrompt,
                    ],
                ],
                EntityEnum::GPT_5_4_MINI,
                150,
                $this->getTemperature($agent->creativity),
                30,
                $user
            );

            if ($result['success']) {
                $post['image_prompt'] = $result['content'];
            }
        } catch (Exception $e) {
            Log::warning('Failed to generate image prompt: ' . $e->getMessage());
        }

        return $post;
    }
}

<?php

namespace App\Extensions\SocialMediaAgent\System\Services;

use App\Domains\Entity\Enums\EntityEnum;
use App\Domains\Engine\Services\KieAIImageService;
use App\Extensions\SocialMediaAgent\System\Models\SocialMediaAgentPost;
use App\Extensions\SocialMediaAgent\System\Support\OpenAiChatClient;
use App\Extensions\SocialMediaAgent\System\Support\PlatformMediaSpec;
use App\Extensions\SocialMediaAgent\System\Support\SocialMediaAgentCreditService;
use App\Extensions\SocialMediaAgent\System\Support\SocialMediaAgentSharedPostFactory;
use App\Helpers\Classes\ApiHelper;
use App\Models\SettingTwo;
use App\Models\User;
use Exception;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

class ImageGenerationService
{
    public const FALLBACK_IMAGE_MODEL = 'nano-banana-pro';

    protected ?string $model = null;

    public function getModel(): string
    {
        if ($this->model === null) {
            $this->model = setting('social_media_agent_image_model', 'gpt-image-2-text-to-image');
        }

        return $this->model;
    }

    public function getFallbackModel(): string
    {
        return self::FALLBACK_IMAGE_MODEL;
    }

    public function isFallbackModel(string $modelSlug): bool
    {
        return str_starts_with($modelSlug, 'nano-banana-pro');
    }

    /**
     * Generate an image for a post via Kie.ai. Tries the configured primary model first,
     * then falls back to nano-banana-pro with a separate credit charge.
     */
    public function generateImageForPost(string $postContent, array $options = []): array
    {
        $primaryModel = (string) ($options['model'] ?? $this->getModel());
        $promptResult = $this->createImagePrompt($postContent, $options);

        $result = $this->attemptImageGeneration(
            $options,
            $primaryModel,
            $promptResult['prompt'],
            $promptResult['charged_prompt'] ?? null
        );

        if ($result['success'] || ! $this->shouldAttemptFallback($primaryModel, $result)) {
            return $result;
        }

        Log::info('SocialMediaAgent image generation falling back to nano-banana-pro', [
            'primary_model' => $primaryModel,
            'error'         => $result['error'] ?? null,
        ]);

        $fallbackResult = $this->attemptImageGeneration(
            $options,
            self::FALLBACK_IMAGE_MODEL,
            $promptResult['prompt'],
            null
        );

        $fallbackResult['used_fallback'] = true;
        $fallbackResult['primary_model'] = $primaryModel;
        $fallbackResult['primary_error'] = $result['error'] ?? null;

        return $fallbackResult;
    }

    /**
     * Retry a failed async image job with the Kie nano-banana-pro fallback model.
     */
    public function attemptFallbackForPost(SocialMediaAgentPost $post): bool
    {
        $post->loadMissing('agent.user', 'platform');

        $currentModel = (string) ($post->image_model ?? $this->getModel());

        if ($this->isFallbackModel($currentModel) || (bool) data_get($post->ai_metadata, 'image_fallback_attempted')) {
            return false;
        }

        $user = $post->agent?->user;

        if (! $user) {
            return false;
        }

        SocialMediaAgentCreditService::refundPostImageCredits($post);

        $agent = $post->agent;
        $platformSlug = $post->platform?->platform;
        $publishingType = (string) ($post->publishing_type?->value ?? $post->publishing_type ?? 'post');
        $platformSlugs = PlatformMediaSpec::platformSlugsForAgent($agent);
        $usesSharedContent = count($agent->platform_ids ?? []) > 1;

        $options = [
            'user'            => $user,
            'resolution'      => (string) data_get($post->ai_metadata, 'image_resolution', '1K'),
            'platform'        => $usesSharedContent ? null : $platformSlug,
            'publishing_type' => $publishingType,
            'platform_slugs'  => $platformSlugs,
            'aspect_ratio'    => $usesSharedContent
                ? PlatformMediaSpec::compatibleImageAspectRatio($platformSlugs, $publishingType)
                : PlatformMediaSpec::imageAspectRatio((string) $platformSlug, $publishingType),
        ];

        $prompt = (string) (data_get($post->ai_metadata, 'image_prompt') ?: $post->content);

        $result = $this->attemptImageGeneration(
            $options,
            self::FALLBACK_IMAGE_MODEL,
            $prompt,
            null
        );

        $metadata = $post->ai_metadata ?? [];
        $metadata['image_fallback_attempted'] = true;
        $metadata['image_fallback_from'] = $currentModel;

        if (! $result['success']) {
            $post->update(['ai_metadata' => $metadata]);

            return false;
        }

        $billingPost = SocialMediaAgentSharedPostFactory::resolveBillingPost($post);
        $isBillingPost = $billingPost->is($post);

        $metadata = SocialMediaAgentCreditService::mergeBillingMetadata([
            'image_deducted' => $isBillingPost ? (int) ($result['credits_deducted'] ?? 0) : 0,
            'image_model'    => (string) ($result['image_model'] ?? self::FALLBACK_IMAGE_MODEL),
            'image_refunded' => false,
            'shared_media'   => ! $isBillingPost,
        ], array_merge($post->ai_metadata ?? [], [
            'image_fallback_attempted' => true,
            'image_fallback_from'      => $currentModel,
            'image_prompt'             => $result['prompt'] ?? $prompt,
        ]));

        $imageStatus = ! empty($result['image_url'])
            ? 'completed'
            : ($result['status'] ?? 'pending');

        $updates = [
            'image_request_id' => $result['request_id'] ?? null,
            'image_status'     => $imageStatus,
            'image_model'      => (string) ($result['image_model'] ?? self::FALLBACK_IMAGE_MODEL),
            'error_message'    => null,
            'ai_metadata'      => $metadata,
        ];

        if (! empty($result['image_url'])) {
            $updates['media_urls'] = [$result['image_url']];
        }

        SocialMediaAgentSharedPostFactory::applyPostAndSiblingUpdates($post, $updates);

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    protected function attemptImageGeneration(
        array $options,
        string $modelSlug,
        string $imagePrompt,
        ?string $chargedPrompt = null
    ): array {
        $imageCreditsDeducted = 0;

        try {
            /** @var User|null $user */
            $user = $options['user'] ?? null;
            $resolution = (string) ($options['resolution'] ?? '1K');

            if ($user !== null) {
                $creditResult = SocialMediaAgentCreditService::chargeImageCredits(
                    $user,
                    $modelSlug,
                    $resolution
                );

                if (! $creditResult['success']) {
                    return [
                        'success'              => false,
                        'prompt'               => $imagePrompt,
                        'charged_prompt'       => $chargedPrompt,
                        'credits_deducted'     => 0,
                        'insufficient_credits' => true,
                        'error'                => $creditResult['error'] ?? __('You do not have enough image credits for the selected model.'),
                    ];
                }

                $imageCreditsDeducted = (int) ($creditResult['deducted'] ?? 0);
            }

            ApiHelper::setKieAIKey();

            $result = $this->submitToKieAi($imagePrompt, $options, $modelSlug);

            if (! $result['success']) {
                if ($user !== null && $imageCreditsDeducted > 0) {
                    SocialMediaAgentCreditService::restoreImageCredits($user, $imageCreditsDeducted);
                }

                return [
                    'success'              => false,
                    'prompt'               => $imagePrompt,
                    'charged_prompt'       => $chargedPrompt,
                    'credits_deducted'     => 0,
                    'insufficient_credits' => false,
                    'image_model'          => $modelSlug,
                    'error'                => $result['error'] ?? 'Failed to submit image generation',
                ];
            }

            return [
                'success'          => true,
                'request_id'       => $result['request_id'],
                'prompt'           => $imagePrompt,
                'charged_prompt'   => $chargedPrompt,
                'status'           => $result['status'] ?? 'pending',
                'image_url'        => $result['image_url'] ?? null,
                'image_model'      => $modelSlug,
                'credits_deducted' => $imageCreditsDeducted,
                'submitted_at'     => now()->toIso8601String(),
            ];
        } catch (Exception $e) {
            if (($options['user'] ?? null) instanceof User && $imageCreditsDeducted > 0) {
                SocialMediaAgentCreditService::restoreImageCredits($options['user'], $imageCreditsDeducted);
            }

            Log::error('ImageGenerationService Error: ' . $e->getMessage(), [
                'model' => $modelSlug,
            ]);

            return [
                'success'          => false,
                'prompt'           => $imagePrompt,
                'charged_prompt'   => $chargedPrompt,
                'credits_deducted' => 0,
                'image_model'      => $modelSlug,
                'error'            => $e->getMessage(),
            ];
        }
    }

    /**
     * @param  array<string, mixed>  $result
     */
    protected function shouldAttemptFallback(string $primaryModel, array $result): bool
    {
        if ($this->isFallbackModel($primaryModel)) {
            return false;
        }

        return ! ($result['success'] ?? false);
    }

    protected function submitToKieAi(string $prompt, array $options = [], ?string $modelSlug = null): array
    {
        try {
            $modelSlug = $modelSlug ?? $this->getModel();
            $userId = ($options['user'] ?? null) instanceof User ? (int) $options['user']->id : null;
            $aspectRatio = $options['aspect_ratio']
                ?? PlatformMediaSpec::imageAspectRatio(
                    isset($options['platform']) ? (string) $options['platform'] : null,
                    (string) ($options['publishing_type'] ?? 'post')
                );
            $resolution = $options['resolution'] ?? '1K';

            $taskId = $this->isFallbackModel($modelSlug)
                ? KieAIImageService::generateNanoBananaPro($prompt, [
                    'aspect_ratio' => $aspectRatio,
                    'resolution'   => $resolution,
                ])
                : KieAIImageService::generateGptImage2T2I($prompt, $resolution, $aspectRatio);
            $check = KieAIImageService::check($taskId);

            if ($this->isKieImageCompleted($check)) {
                $imageUrl = $check['image']['url'] ?? null;

                if ($imageUrl) {
                    $storedUrl = $this->storeImageFromUrl($imageUrl, $userId);

                    if ($storedUrl) {
                        return [
                            'success'    => true,
                            'request_id' => $taskId,
                            'status'     => 'completed',
                            'image_url'  => $storedUrl,
                        ];
                    }

                    return [
                        'success'    => true,
                        'request_id' => $taskId,
                        'status'     => 'pending',
                    ];
                }

                return [
                    'success'    => true,
                    'request_id' => $taskId,
                    'status'     => 'completed',
                ];
            }

            if ($this->isKieImageFailed($check)) {
                return [
                    'success' => false,
                    'error'   => $check['errorMsg'] ?? 'Image generation failed',
                ];
            }

            return [
                'success'    => true,
                'request_id' => $taskId,
                'status'     => 'pending',
            ];
        } catch (Exception $e) {
            Log::error('Kie.ai image submission error: ' . $e->getMessage());

            return [
                'success' => false,
                'error'   => $e->getMessage(),
            ];
        }
    }

    /**
     * Poll Kie.ai for image generation status.
     */
    public function checkStatus(string $requestId, ?int $userId = null): array
    {
        try {
            ApiHelper::setKieAIKey();

            $check = KieAIImageService::check($requestId);

            if ($check === null) {
                return [
                    'success'   => true,
                    'status'    => 'pending',
                    'transient' => true,
                ];
            }

            if ($this->isKieImageCompleted($check)) {
                $imageUrl = $check['image']['url'] ?? null;

                if ($imageUrl) {
                    $storedUrl = $this->storeImageFromUrl($imageUrl, $userId);

                    if ($storedUrl) {
                        return [
                            'success'   => true,
                            'status'    => 'completed',
                            'image_url' => $storedUrl,
                        ];
                    }

                    return [
                        'success' => true,
                        'status'  => 'pending',
                    ];
                }

                return [
                    'success' => true,
                    'status'  => 'completed',
                ];
            }

            if ($this->isKieImageFailed($check)) {
                return [
                    'success' => true,
                    'status'  => 'failed',
                    'error'   => $check['errorMsg'] ?? $check['failMsg'] ?? __('Image generation failed.'),
                ];
            }

            return [
                'success' => true,
                'status'  => 'pending',
            ];
        } catch (Exception $e) {
            Log::error('Kie.ai image status check error: ' . $e->getMessage());

            return [
                'success'   => true,
                'status'    => 'pending',
                'transient' => true,
            ];
        }
    }

    protected function isKieImageCompleted(?array $check): bool
    {
        return is_array($check)
            && ($check['state'] ?? '') === 'success'
            && ! empty($check['image']['url']);
    }

    protected function isKieImageFailed(?array $check): bool
    {
        return is_array($check) && ($check['state'] ?? '') === 'failed';
    }

    /**
     * @return array{prompt: string, charged_prompt: ?string}
     */
    protected function createImagePrompt(string $postContent, array $options = []): array
    {
        $fallback = 'Professional social media image, modern design, clean composition, vibrant colors';

        try {
            ApiHelper::setOpenAiKey();

            $systemPrompt = <<<'SYSTEM'
You are an expert at creating image prompts for AI image generation.
Create a detailed, visual prompt for a social media post image.

Guidelines:
- Focus on visual elements, composition, colors, and style
- Make it relevant to the post content
- Keep it concise but descriptive (max 100 words)
- Avoid text, logos, or brand names in the image
- Create professional, eye-catching imagery
- Use modern, clean aesthetics
SYSTEM;

            $userPrompt = <<<PROMPT
Create an image generation prompt for this social media post:

"{$postContent}"

PROMPT;

            $platform = isset($options['platform']) ? strtolower(trim((string) $options['platform'])) : '';
            $publishingType = (string) ($options['publishing_type'] ?? 'post');
            $platformSlugs = $options['platform_slugs'] ?? [];

            if (is_array($platformSlugs) && count($platformSlugs) > 1) {
                $userPrompt .= "\n" . PlatformMediaSpec::multiPlatformImageGuidance($platformSlugs, $publishingType);
            } elseif ($platform !== '') {
                $userPrompt .= "\n" . PlatformMediaSpec::imagePromptGuidance($platform, $publishingType);
            }

            $userPrompt .= "\n\nReturn only the image prompt, nothing else.";

            $result = OpenAiChatClient::complete(
                [
                    [
                        'role'    => 'system',
                        'content' => $systemPrompt,
                    ],
                    [
                        'role'    => 'user',
                        'content' => $userPrompt,
                    ],
                ],
                EntityEnum::GPT_5_4_MINI,
                200,
                0.7,
                30,
                ($options['user'] ?? null) instanceof User ? $options['user'] : null
            );

            if (! $result['success']) {
                Log::error('Failed to create image prompt: ' . ($result['error'] ?? 'Unknown error'));

                return [
                    'prompt'         => $fallback,
                    'charged_prompt' => null,
                ];
            }

            $prompt = trim((string) $result['content']);

            return [
                'prompt'         => $prompt !== '' ? $prompt : $fallback,
                'charged_prompt' => $prompt !== '' ? $prompt : null,
            ];
        } catch (Exception $e) {
            Log::warning('Error creating image prompt: ' . $e->getMessage());

            return [
                'prompt'         => $fallback,
                'charged_prompt' => null,
            ];
        }
    }

    /**
     * Download a Kie.ai image and persist it using the platform image storage setting.
     */
    public function storeImageFromUrl(string $url, ?int $userId = null): ?string
    {
        try {
            $response = Http::timeout(120)->get($url);

            if (! $response->successful()) {
                Log::error('SocialMediaAgent image download failed', [
                    'url'    => $url,
                    'status' => $response->status(),
                ]);

                return null;
            }

            $fileContent = $response->body();
            $mimeType = (string) ($response->header('Content-Type') ?? 'image/png');
            $extension = mimeToExtension($mimeType);

            if ($extension === '') {
                $extension = pathinfo((string) parse_url($url, PHP_URL_PATH), PATHINFO_EXTENSION) ?: 'png';
            }

            $directory = $userId ? "media/images/u-{$userId}" : 'guest';
            $relativePath = $directory . '/' . uniqid('sma_', true) . '.' . $extension;
            $imageStorage = SettingTwo::getCache()?->getAttribute('ai_image_storage');

            if ($imageStorage === 'r2') {
                Storage::disk('r2')->put($relativePath, $fileContent);

                return Storage::disk('r2')->url($relativePath);
            }

            if ($imageStorage === 's3') {
                Storage::disk('s3')->put($relativePath, $fileContent);

                return Storage::disk('s3')->url($relativePath);
            }

            Storage::disk('public')->put($relativePath, $fileContent);

            return '/uploads/' . $relativePath;
        } catch (Throwable $e) {
            Log::error('Failed to download/store social media agent image', [
                'url'     => $url,
                'user_id' => $userId,
                'error'   => $e->getMessage(),
            ]);

            return null;
        }
    }

    public function setModel(string $model): self
    {
        $this->model = $model;

        return $this;
    }
}

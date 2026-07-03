<?php

namespace App\Extensions\SocialMediaAgent\System\Services;

use App\Extensions\AiVideoPro\System\Services\KieAIService;
use App\Extensions\SocialMediaAgent\System\Support\PlatformMediaSpec;
use App\Extensions\SocialMediaAgent\System\Support\SocialMediaAgentCreditService;
use App\Helpers\Classes\ApiHelper;
use App\Models\User;
use Exception;
use Illuminate\Support\Facades\Log;

class VideoGenerationService
{
    public const KIE_VEO_MODEL = 'veo3.1/fast/text-to-video';

    public const KIE_VEO_STATUS_MODEL = 'veo3';

    /**
     * Submit a video generation request for a given post via Kie.ai Veo 3.1.
     */
    public function generateVideoForPost(string $postContent, array $options = []): array
    {
        $videoCreditsDeducted = 0;

        try {
            /** @var User|null $user */
            $user = $options['user'] ?? null;

            if ($user !== null) {
                $creditResult = SocialMediaAgentCreditService::chargeVideoCredits($user, self::KIE_VEO_MODEL);

                if (! $creditResult['success']) {
                    return [
                        'success'              => false,
                        'insufficient_credits' => true,
                        'error'                => $creditResult['error'] ?? __('You do not have enough video credits.'),
                    ];
                }

                $videoCreditsDeducted = (int) ($creditResult['deducted'] ?? 0);
            }

            ApiHelper::setKieAIKey();

            $platform = strtolower((string) ($options['platform'] ?? ''));
            $publishingType = (string) ($options['publishing_type'] ?? 'post');
            $platformSlugs = is_array($options['platform_slugs'] ?? null) ? $options['platform_slugs'] : [];
            $prompt = $this->buildPrompt($postContent, $platform, $publishingType, $platformSlugs);

            $aspectRatio = $options['aspect_ratio'] ?? (
                count($platformSlugs) > 1
                    ? PlatformMediaSpec::compatibleVideoAspectRatio($platformSlugs, $publishingType)
                    : PlatformMediaSpec::videoAspectRatio($platform, $publishingType)
            );

            $response = KieAIService::generateVeo([
                'prompt'       => $prompt,
                'model'        => self::KIE_VEO_MODEL,
                'aspect_ratio' => $aspectRatio,
            ]);

            $taskId = data_get($response, 'data.taskId');

            if (! $taskId) {
                if ($user !== null && $videoCreditsDeducted > 0) {
                    SocialMediaAgentCreditService::restoreVideoCredits($user, $videoCreditsDeducted);
                }

                Log::error('VideoGenerationService: Kie.ai did not return taskId', ['response' => $response]);

                return [
                    'success'          => false,
                    'credits_deducted' => 0,
                    'error'            => data_get($response, 'msg', 'Video generation request failed.'),
                ];
            }

            $result = [
                'success'          => true,
                'request_id'       => $taskId,
                'status'           => 'pending',
                'prompt'           => $prompt,
                'video_url'        => null,
                'platform'         => $platform,
                'video_model'      => self::KIE_VEO_MODEL,
                'credits_deducted' => $videoCreditsDeducted,
            ];

            $videoUrl = KieAIService::getVideo($taskId, self::KIE_VEO_STATUS_MODEL);

            if ($videoUrl) {
                $result['video_url'] = $videoUrl;
                $result['status'] = 'completed';
            }

            if (empty($result['video_url']) && ($result['status'] ?? '') === 'pending') {
                return $result;
            }

            if (empty($result['video_url'])) {
                if ($user !== null && $videoCreditsDeducted > 0) {
                    SocialMediaAgentCreditService::restoreVideoCredits($user, $videoCreditsDeducted);
                }

                return [
                    'success'          => false,
                    'credits_deducted' => 0,
                    'error'            => __('Video generation failed.'),
                ];
            }

            return $result;
        } catch (Exception $e) {
            if (($options['user'] ?? null) instanceof User && $videoCreditsDeducted > 0) {
                SocialMediaAgentCreditService::restoreVideoCredits($options['user'], $videoCreditsDeducted);
            }

            Log::error('VideoGenerationService error', ['error' => $e->getMessage()]);

            return [
                'success'          => false,
                'credits_deducted' => 0,
                'error'            => $e->getMessage(),
            ];
        }
    }

    /**
     * Poll Kie.ai for an existing Veo video task.
     */
    public function checkStatus(string $requestId): array
    {
        try {
            ApiHelper::setKieAIKey();

            $status = KieAIService::getStatus($requestId, null, self::KIE_VEO_STATUS_MODEL);

            if ($status === null || $status === []) {
                return [
                    'success'   => true,
                    'status'    => 'pending',
                    'transient' => true,
                ];
            }

            $state = strtolower((string) ($status['state'] ?? $status['status'] ?? 'processing'));

            if (in_array($state, ['success', 'complete', 'completed'], true)) {
                $videoUrl = KieAIService::getVideo($requestId, self::KIE_VEO_STATUS_MODEL);

                if ($videoUrl) {
                    return [
                        'success'   => true,
                        'status'    => 'completed',
                        'video_url' => $videoUrl,
                    ];
                }

                return [
                    'success'   => true,
                    'status'    => 'pending',
                    'transient' => true,
                ];
            }

            if (in_array($state, ['fail', 'failed', 'error'], true)) {
                return [
                    'success' => true,
                    'status'  => 'failed',
                    'error'   => $status['errorMsg'] ?? $status['failMsg'] ?? __('Video generation failed.'),
                ];
            }

            return [
                'success' => true,
                'status'  => 'pending',
            ];
        } catch (Exception $e) {
            Log::error('VideoGenerationService checkStatus error', ['error' => $e->getMessage()]);

            return [
                'success'   => true,
                'status'    => 'pending',
                'transient' => true,
            ];
        }
    }

    /**
     * @param  array<int, string>  $platformSlugs
     */
    protected function buildPrompt(string $content, string $platform, string $publishingType = 'post', array $platformSlugs = []): string
    {
        $platformSlugs = array_values(array_filter(array_map(
            static fn ($slug) => strtolower(trim((string) $slug)),
            $platformSlugs
        )));

        if ($platform === '' && $platformSlugs !== []) {
            $platform = $platformSlugs[0];
        }

        $aspectRatio = count($platformSlugs) > 1
            ? PlatformMediaSpec::compatibleVideoAspectRatio($platformSlugs, $publishingType)
            : PlatformMediaSpec::videoAspectRatio($platform, $publishingType);

        $audience = in_array($platform, ['youtube', 'youtube-shorts', 'tiktok', 'instagram'], true)
            || in_array('tiktok', $platformSlugs, true)
            || in_array('youtube-shorts', $platformSlugs, true)
            ? 'Create a dynamic vertical video optimized for short-form social media'
            : 'Create a cinematic social media video';

        $platformLabel = $platform !== ''
            ? ucfirst(str_replace('-', ' ', $platform))
            : 'social media';

        $platformScope = count($platformSlugs) > 1
            ? 'platforms: ' . implode(', ', array_map(
                static fn (string $slug) => ucfirst(str_replace('-', ' ', $slug)),
                $platformSlugs
            ))
            : "platform: {$platformLabel}";

        return <<<PROMPT
{$audience} for {$platformScope} ({$publishingType}, aspect ratio {$aspectRatio}). Keep it tightly synced to the following message:
"{$content}"

Focus on storytelling visuals, scene transitions, and pacing that matches the target platform best practices. Avoid on-screen text.
PROMPT;
    }

    public function getModel(): string
    {
        return self::KIE_VEO_MODEL;
    }
}

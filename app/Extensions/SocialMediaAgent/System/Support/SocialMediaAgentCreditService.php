<?php

declare(strict_types=1);

namespace App\Extensions\SocialMediaAgent\System\Support;

use App\Domains\Entity\Enums\EntityEnum;
use App\Domains\Entity\Facades\Entity;
use App\Extensions\SocialMediaAgent\System\Models\SocialMediaAgent;
use App\Extensions\SocialMediaAgent\System\Models\SocialMediaAgentPost;
use App\Extensions\SocialMedia\System\Support\PlatformPublishingCapability;
use App\Models\Usage;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Throwable;

class SocialMediaAgentCreditService
{
    /**
     * Plan ai_models slug used for per-video cost (matches PlanPerModelCreditMaps).
     */
    public const VIDEO_PLAN_CREDIT_SLUG = 'veo3__1/fast/text-to-video';

    public const DEFAULT_VIDEO_CREDIT_COST = 20;

    public static function defaultVideoEntity(): EntityEnum
    {
        return EntityEnum::VEO_3_1_TEXT_TO_VIDEO_FAST;
    }

    public static function resolveVideoEntity(?string $modelSlug = null): EntityEnum
    {
        if (is_string($modelSlug) && $modelSlug !== '') {
            $entity = EntityEnum::tryFrom($modelSlug);

            if ($entity instanceof EntityEnum) {
                return $entity;
            }

            try {
                return EntityEnum::fromSlug($modelSlug);
            } catch (Throwable) {
                // Fall back to the default Social Media Agent video model.
            }
        }

        return self::defaultVideoEntity();
    }

    /**
     * Resolve per-video cost from the user's entity_credits bucket (e.g. fal_ai → veo3__1/fast/text-to-video).
     *
     * @return array{cost: int, is_unlimited: bool, entity: EntityEnum}
     */
    public static function resolveUserVideoModelCredit(User $user, ?string $modelSlug = null): array
    {
        $entity = self::resolveVideoEntity($modelSlug);
        $credit = $user->getCredit($entity->engine()->slug(), $entity->slug());

        return [
            'cost'         => (int) ($credit['credit'] ?? 0),
            'is_unlimited' => (bool) ($credit['isUnlimited'] ?? false),
            'entity'       => $entity,
        ];
    }

    public static function resolveImageEntity(string $modelSlug, string $resolution = '1K'): EntityEnum
    {
        if (str_starts_with($modelSlug, 'gpt-image-2-text-to-image-')) {
            return EntityEnum::tryFrom($modelSlug) ?? EntityEnum::GPT_IMAGE_2_T2I_1K;
        }

        if ($modelSlug === 'gpt-image-2-text-to-image') {
            return match (strtoupper($resolution)) {
                '2K'    => EntityEnum::GPT_IMAGE_2_T2I_2K,
                '4K'    => EntityEnum::GPT_IMAGE_2_T2I_4K,
                default => EntityEnum::GPT_IMAGE_2_T2I_1K,
            };
        }

        if ($modelSlug === 'nano-banana-pro' || str_starts_with($modelSlug, 'nano-banana-pro/')) {
            return match (strtoupper($resolution)) {
                '2K'    => EntityEnum::NANO_BANANA_PRO_2K,
                '4K'    => EntityEnum::NANO_BANANA_PRO_4K,
                default => EntityEnum::NANO_BANANA_PRO_1K,
            };
        }

        return EntityEnum::tryFrom($modelSlug) ?? EntityEnum::GPT_IMAGE_2_T2I_1K;
    }

    /**
     * Resolve per-image cost from the user's entity_credits bucket (e.g. fal_ai → gpt-image-2-text-to-image-1k).
     *
     * @return array{cost: int, is_unlimited: bool, entity: EntityEnum}
     */
    public static function resolveUserImageModelCredit(User $user, string $modelSlug, string $resolution = '1K'): array
    {
        $entity = self::resolveImageEntity($modelSlug, $resolution);
        $credit = $user->getCredit($entity->engine()->slug(), $entity->slug());

        return [
            'cost'         => (int) ($credit['credit'] ?? 0),
            'is_unlimited' => (bool) ($credit['isUnlimited'] ?? false),
            'entity'       => $entity,
        ];
    }

    /**
     * @return array{cost: int, is_unlimited: bool}
     */
    public static function getImageCreditCost(User $user, string $modelSlug, string $resolution = '1K'): array
    {
        try {
            $credit = self::resolveUserImageModelCredit($user, $modelSlug, $resolution);

            if ($credit['is_unlimited']) {
                return ['cost' => 0, 'is_unlimited' => true];
            }

            return [
                'cost'         => $credit['cost'],
                'is_unlimited' => false,
            ];
        } catch (Throwable $exception) {
            Log::warning('SocialMediaAgentCreditService image cost lookup failed', [
                'user_id' => $user->id,
                'model'   => $modelSlug,
                'message' => $exception->getMessage(),
            ]);

            return ['cost' => 0, 'is_unlimited' => false];
        }
    }

    /**
     * @return array{cost: int, is_unlimited: bool}
     */
    public static function getVideoCreditCost(User $user, ?string $modelSlug = null): array
    {
        try {
            $credit = self::resolveUserVideoModelCredit($user, $modelSlug);

            if ($credit['is_unlimited']) {
                return ['cost' => 0, 'is_unlimited' => true];
            }

            return [
                'cost'         => $credit['cost'],
                'is_unlimited' => false,
            ];
        } catch (Throwable $exception) {
            Log::warning('SocialMediaAgentCreditService video cost lookup failed', [
                'user_id' => $user->id,
                'model'   => $modelSlug ?? self::defaultVideoEntity()->value,
                'message' => $exception->getMessage(),
            ]);

            return ['cost' => 0, 'is_unlimited' => false];
        }
    }

    public static function hasTextCredits(User $user, EntityEnum $model = EntityEnum::GPT_5_4_MINI): bool
    {
        try {
            return Entity::driver($model)->forUser($user)->hasCreditBalance();
        } catch (Throwable $exception) {
            Log::warning('SocialMediaAgentCreditService text balance check failed', [
                'user_id' => $user->id,
                'model'   => $model->value,
                'message' => $exception->getMessage(),
            ]);

            return false;
        }
    }

    /**
     * @return array{
     *     can_afford: bool,
     *     error?: string,
     *     insufficient_credits?: bool,
     *     requires_image?: bool,
     *     requires_video?: bool
     * }
     */
    public static function canAffordPostGeneration(
        SocialMediaAgent $agent,
        User $user,
        ?string $platformSlug = null,
        array $options = []
    ): array {
        $textModel = EntityEnum::from($options['text_model'] ?? EntityEnum::GPT_5_4_MINI->value);
        $resolution = (string) ($options['image_resolution'] ?? '1K');
        $imageModel = (string) ($options['image_model'] ?? setting('social_media_agent_image_model', 'gpt-image-2-text-to-image'));
        $requiresImage = (bool) ($agent->has_image ?? false);
        $publishingType = strtolower((string) ($agent->publishing_type?->value ?? $agent->publishing_type ?? 'post'));

        if (PlatformPublishingCapability::isVideoOnlyPublishingType($publishingType)) {
            $requiresImage = false;
        }

        $platformSlugs = array_values(array_filter(array_map(
            static fn ($slug) => is_string($slug) ? strtolower(trim($slug)) : '',
            (array) ($options['platform_slugs'] ?? [])
        )));

        $requiresVideo = PlatformPublishingCapability::isVideoOnlyPublishingType($publishingType)
            || ($platformSlugs !== []
                ? self::agentRequiresVideoForAnyPlatform($agent, $platformSlugs)
                : self::agentRequiresVideo($agent, $platformSlug));

        if (! self::hasTextCredits($user, $textModel)) {
            return [
                'can_afford'            => false,
                'insufficient_credits'  => true,
                'requires_image'        => $requiresImage,
                'requires_video'        => $requiresVideo,
                'error'                 => __('You do not have enough text credits to generate posts for ":agent". Please upgrade your plan or add more credits.', [
                    'agent' => $agent->name,
                ]),
            ];
        }

        if ($requiresImage) {
            $imageCost = self::getImageCreditCost($user, $imageModel, $resolution);

            if (! $imageCost['is_unlimited'] && ($imageCost['cost'] <= 0 || (int) $user->image_credits < $imageCost['cost'])) {
                return [
                    'can_afford'            => false,
                    'insufficient_credits'  => true,
                    'requires_image'        => true,
                    'requires_video'        => $requiresVideo,
                    'error'                 => __('You do not have enough image credits to generate posts for ":agent". You have :current credits but need :required credits.', [
                        'agent'    => $agent->name,
                        'current'  => $user->image_credits,
                        'required' => $imageCost['cost'],
                    ]),
                ];
            }
        }

        if ($requiresVideo) {
            $videoCost = self::getVideoCreditCost($user, self::defaultVideoEntity()->value);

            if (! $videoCost['is_unlimited'] && ($videoCost['cost'] <= 0 || (int) $user->video_credits < $videoCost['cost'])) {
                return [
                    'can_afford'            => false,
                    'insufficient_credits'  => true,
                    'requires_image'        => $requiresImage,
                    'requires_video'        => true,
                    'error'                 => __('You do not have enough video credits to generate posts for ":agent". You have :current credits but need :required credits.', [
                        'agent'    => $agent->name,
                        'current'  => $user->video_credits,
                        'required' => $videoCost['cost'],
                    ]),
                ];
            }
        }

        return [
            'can_afford'     => true,
            'requires_image' => $requiresImage,
            'requires_video' => $requiresVideo,
        ];
    }

    public static function agentRequiresVideo(SocialMediaAgent $agent, ?string $platformSlug): bool
    {
        if (! (bool) data_get($agent->settings, 'has_video', false) || ! $platformSlug) {
            return false;
        }

        $publishingType = strtolower((string) ($agent->publishing_type?->value ?? $agent->publishing_type ?? 'post'));

        return PlatformPublishingCapability::supports($platformSlug, 'video', $publishingType);
    }

    /**
     * @param  array<int, string>  $platformSlugs
     */
    public static function agentRequiresVideoForAnyPlatform(SocialMediaAgent $agent, array $platformSlugs): bool
    {
        foreach ($platformSlugs as $platformSlug) {
            if (self::agentRequiresVideo($agent, $platformSlug)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array{success: bool, error?: string}
     */
    public static function chargeTextCredits(
        User $user,
        string $text,
        EntityEnum $model = EntityEnum::GPT_5_4_MINI
    ): array {
        try {
            $driver = Entity::driver($model)->forUser($user);

            if ($driver->isUnlimitedCredit()) {
                return ['success' => true];
            }

            if (! $driver->hasCreditBalance()) {
                return [
                    'success' => false,
                    'error'   => __('You have no credits left. Please consider upgrading your plan.'),
                ];
            }

            $driver->input($text)->calculateCredit()->decreaseCredit();
            Usage::getSingle()->updateWordCounts($driver->calculate());

            return ['success' => true];
        } catch (Throwable $exception) {
            Log::error('SocialMediaAgentCreditService text charge failed', [
                'user_id' => $user->id,
                'model'   => $model->value,
                'message' => $exception->getMessage(),
            ]);

            return [
                'success' => false,
                'error'   => $exception->getMessage(),
            ];
        }
    }

    public static function restoreTextCredits(
        User $user,
        string $text,
        EntityEnum $model = EntityEnum::GPT_5_4_MINI
    ): void {
        try {
            $driver = Entity::driver($model)->forUser($user);

            if ($driver->isUnlimitedCredit() || trim($text) === '') {
                return;
            }

            $driver->input($text)->calculateCredit()->increaseCredit();
        } catch (Throwable $exception) {
            Log::error('SocialMediaAgentCreditService text restore failed', [
                'user_id' => $user->id,
                'model'   => $model->value,
                'message' => $exception->getMessage(),
            ]);
        }
    }

    /**
     * @return array{success: bool, error?: string, is_unlimited?: bool, deducted?: int}
     */
    public static function chargeImageCredits(
        User $user,
        string $modelSlug,
        string $resolution = '1K'
    ): array {
        try {
            $modelCredit = self::resolveUserImageModelCredit($user, $modelSlug, $resolution);

            if ($modelCredit['is_unlimited']) {
                return [
                    'success'      => true,
                    'is_unlimited' => true,
                    'deducted'     => 0,
                    'entity'       => $modelCredit['entity']->value,
                ];
            }

            $cost = $modelCredit['cost'];

            if ($cost <= 0) {
                return [
                    'success' => false,
                    'error'   => __('You have no credits left. Please consider upgrading your plan.'),
                ];
            }

            if ((int) $user->image_credits < $cost) {
                return [
                    'success' => false,
                    'error'   => __('You do not have enough image credits. You have :current credits but need :required credits.', [
                        'current'  => $user->image_credits,
                        'required' => $cost,
                    ]),
                ];
            }

            $user->decrement('image_credits', $cost);
            $user->refresh();

            return [
                'success'      => true,
                'is_unlimited' => false,
                'deducted'     => $cost,
                'entity'       => $modelCredit['entity']->value,
            ];
        } catch (Throwable $exception) {
            Log::error('SocialMediaAgentCreditService image charge failed', [
                'user_id' => $user->id,
                'model'   => $modelSlug,
                'message' => $exception->getMessage(),
            ]);

            return [
                'success' => false,
                'error'   => $exception->getMessage(),
            ];
        }
    }

    public static function restoreImageCredits(User $user, int $amount): void
    {
        if ($amount <= 0) {
            return;
        }

        try {
            $user->increment('image_credits', $amount);
        } catch (Throwable $exception) {
            Log::error('SocialMediaAgentCreditService image restore failed', [
                'user_id' => $user->id,
                'amount'  => $amount,
                'message' => $exception->getMessage(),
            ]);
        }
    }

    /**
     * @return array{success: bool, error?: string, is_unlimited?: bool, deducted?: int}
     */
    public static function chargeVideoCredits(User $user, ?string $modelSlug = null): array
    {
        try {
            $modelCredit = self::resolveUserVideoModelCredit($user, $modelSlug);

            if ($modelCredit['is_unlimited']) {
                return [
                    'success'      => true,
                    'is_unlimited' => true,
                    'deducted'     => 0,
                    'entity'       => $modelCredit['entity']->value,
                ];
            }

            $cost = $modelCredit['cost'];

            if ($cost <= 0) {
                return [
                    'success' => false,
                    'error'   => __('You have no credits left. Please consider upgrading your plan.'),
                ];
            }

            if ((int) $user->video_credits < $cost) {
                return [
                    'success' => false,
                    'error'   => __('You do not have enough video credits. You have :current credits but need :required credits.', [
                        'current'  => $user->video_credits,
                        'required' => $cost,
                    ]),
                ];
            }

            $user->decrement('video_credits', $cost);
            $user->refresh();

            return [
                'success'      => true,
                'is_unlimited' => false,
                'deducted'     => $cost,
                'entity'       => $modelCredit['entity']->value,
            ];
        } catch (Throwable $exception) {
            Log::error('SocialMediaAgentCreditService video charge failed', [
                'user_id' => $user->id,
                'model'   => $modelSlug ?? self::defaultVideoEntity()->value,
                'message' => $exception->getMessage(),
            ]);

            return [
                'success' => false,
                'error'   => $exception->getMessage(),
            ];
        }
    }

    public static function restoreVideoCredits(User $user, int $amount): void
    {
        if ($amount <= 0) {
            return;
        }

        try {
            $user->increment('video_credits', $amount);
        } catch (Throwable $exception) {
            Log::error('SocialMediaAgentCreditService video restore failed', [
                'user_id' => $user->id,
                'amount'  => $amount,
                'message' => $exception->getMessage(),
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $billing
     * @return array<string, mixed>
     */
    public static function mergeBillingMetadata(array $billing, array $existing = []): array
    {
        return array_merge($existing, ['billing' => array_merge($existing['billing'] ?? [], $billing)]);
    }

    public static function refundPostImageCredits(SocialMediaAgentPost $post): void
    {
        $post = SocialMediaAgentSharedPostFactory::resolveBillingPost($post->fresh(['agent.user']));
        self::refundPostMediaCredits($post, 'image');
    }

    public static function refundPostVideoCredits(SocialMediaAgentPost $post): void
    {
        $post = SocialMediaAgentSharedPostFactory::resolveBillingPost($post->fresh(['agent.user']));
        self::refundPostMediaCredits($post, 'video');
    }

    protected static function refundPostMediaCredits(SocialMediaAgentPost $post, string $type): void
    {
        $billing = data_get($post->ai_metadata, 'billing', []);
        $deductedKey = "{$type}_deducted";
        $refundedKey = "{$type}_refunded";

        if ((bool) data_get($billing, $refundedKey, false)) {
            return;
        }

        $amount = (int) data_get($billing, $deductedKey, 0);

        if ($amount <= 0) {
            return;
        }

        $user = $post->agent?->user;

        if (! $user) {
            return;
        }

        if ($type === 'image') {
            self::restoreImageCredits($user, $amount);
        } else {
            self::restoreVideoCredits($user, $amount);
        }

        $metadata = $post->ai_metadata ?? [];
        $metadata['billing'] = array_merge($billing, [$refundedKey => true]);
        $post->update(['ai_metadata' => $metadata]);
    }
}

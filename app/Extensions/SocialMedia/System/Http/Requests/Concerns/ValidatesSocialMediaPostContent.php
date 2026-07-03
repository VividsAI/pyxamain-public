<?php

declare(strict_types=1);

namespace App\Extensions\SocialMedia\System\Http\Requests\Concerns;

use App\Extensions\SocialMedia\System\Enums\PostTypeEnum;
use App\Extensions\SocialMedia\System\Models\SocialMediaPlatform;
use App\Extensions\SocialMedia\System\Support\PlatformContentValidator;
use App\Extensions\SocialMedia\System\Support\PlatformPublishingCapability;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Validator;

trait ValidatesSocialMediaPostContent
{
    protected function appendSocialMediaPostValidation(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $postType = strtolower((string) ($this->input('post_type') ?? PostTypeEnum::Post->value));
            $content = PlatformContentValidator::normalizeContent((string) $this->input('content', ''));
            $hasImage = $this->hasFile('image') || filled($this->input('image'));
            $hasVideo = $this->hasFile('video') || filled($this->input('video'));
            $platforms = $this->resolveValidationPlatforms();

            if ($platforms->isEmpty()) {
                return;
            }

            if (! PlatformPublishingCapability::validatePlatformSelection(
                $platforms->pluck('id')->map(fn ($id) => (int) $id)->all(),
                $platforms,
                $hasImage,
                $hasVideo,
                $postType
            )) {
                $validator->errors()->add(
                    $this->platformSelectionErrorKey(),
                    __('One or more selected platforms do not support your media and publishing type.')
                );
            }

            foreach ($platforms as $platform) {
                $slug = (string) $platform->platform;

                $mixedMediaError = PlatformPublishingCapability::mixedMediaValidationError($slug, $hasImage, $hasVideo);

                if ($mixedMediaError !== null) {
                    $validator->errors()->add('media', $mixedMediaError);
                    break;
                }
            }

            $contentError = PlatformContentValidator::validateContentForPlatforms($content, $platforms, $postType);

            if ($contentError !== null) {
                $validator->errors()->add('content', $contentError);
            }

            foreach ([
                'image' => $this->input('image'),
                'video' => $this->input('video'),
            ] as $field => $mediaValue) {
                if ($this->hasFile($field) || ! is_string($mediaValue) || $mediaValue === '') {
                    continue;
                }

                $baseUrl = rtrim((string) ($this->getSchemeAndHttpHost() ?? config('app.url')), '/');
                $mediaUrlError = PlatformContentValidator::validateMediaUrl($mediaValue, $baseUrl);

                if ($mediaUrlError !== null) {
                    $validator->errors()->add($field, $mediaUrlError);
                    break;
                }
            }
        });
    }

  /**
   * @return \Illuminate\Support\Collection<int, SocialMediaPlatform>
   */
    protected function resolveValidationPlatforms()
    {
        if (method_exists($this, 'resolveStoreValidationPlatforms')) {
            return $this->resolveStoreValidationPlatforms();
        }

        if (method_exists($this, 'resolveUpdateValidationPlatforms')) {
            return $this->resolveUpdateValidationPlatforms();
        }

        return collect();
    }

    protected function platformSelectionErrorKey(): string
    {
        return method_exists($this, 'resolveStoreValidationPlatforms')
            ? 'selectedUserPlatforms'
            : 'social_media_platform_id';
    }
}

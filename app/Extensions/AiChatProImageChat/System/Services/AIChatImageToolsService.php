<?php

declare(strict_types=1);

namespace App\Extensions\AiChatProImageChat\System\Services;

use App\Domains\Entity\Enums\EntityEnum;
use App\Domains\Entity\Facades\Entity;
use App\Enums\AiImageStatusEnum;
use App\Extensions\AiChatProImageChat\System\Jobs\GenerateAIChatProImageJob;
use App\Extensions\AiChatProImageChat\System\Models\AiChatProImageModel;
use App\Models\Usage;
use App\Services\Ai\PendingImageGenerationPollService;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use JsonException;
use Throwable;

class AIChatImageToolsService
{
    private static function availableTools(): array
    {
        return [
            [
                'type'        => 'function',
                'name'        => 'generate_edit_image',
                'description' => 'Generate a new image or edit an existing image based on the given prompt. When the user asks to edit, modify, change, or transform an image that was uploaded in the conversation, you MUST provide the image URL in the reference_image_url parameter.',
                'strict'      => true,
                'parameters'  => [
                    'type'       => 'object',
                    'properties' => [
                        'model' => [
                            'type'        => 'string',
                            'description' => 'The image generation or editing model to use.',
                        ],
                        'prompt' => [
                            'type'        => 'string',
                            'description' => 'The user\'s exact message. Pass it verbatim without rewriting or adding details.',
                        ],
                        'n' => [
                            'type'        => ['integer', 'null'],
                            'description' => 'The number of images to generate (default is 1).',
                        ],
                        'ratio' => [
                            'type'        => ['string', 'null'],
                            'description' => 'The ratio of the generated image.',
                        ],
                        'style' => [
                            'type'        => ['string', 'null'],
                            'description' => 'The style of the generated image.',
                        ],
                        'reference_image_url' => [
                            'type'        => ['string', 'null'],
                            'description' => 'The URL of the image to edit. REQUIRED when the user wants to edit/modify an existing image from the conversation. Use the image URL provided in the system message.',
                        ],
                    ],
                    'required'             => ['model', 'prompt', 'n', 'ratio', 'style', 'reference_image_url'],
                    'additionalProperties' => false,
                ],
            ],
        ];
    }

    public static function tools(): array
    {
        return self::availableTools();
    }

    public static function callFunction(?string $functionName, ?string $argsString, $chatParams, $driver): ?string
    {
        return match ($functionName) {
            'generate_edit_image' => self::generateOrEditImage($argsString, $chatParams, $driver),
            default               => null,
        };
    }

    public static function generateOrEditImage(?string $argsString, $chatParams, $driver): ?string
    {
        try {
            $args = json_decode($argsString, true, 512, JSON_THROW_ON_ERROR);

            if (! isset($args['prompt'])) {
                throw new JsonException('Invalid arguments: prompt is required');
            }

            // Map the arguments to match the expected format
            // Prioritize uploaded images from chatParams over LLM-provided reference_image_url
            $imageReference = $chatParams['image_reference'] ?? $args['reference_image_url'] ?? null;

            // Deduplicate image references if array
            if (is_array($imageReference)) {
                $imageReference = array_values(array_unique($imageReference));
                // Return single value if only one image
                if (count($imageReference) === 1) {
                    $imageReference = $imageReference[0];
                }
            }

            // Prefer concrete model key from the UI; fall back to grouped slug for normalization.
            $groupedSlug = (string) ($chatParams['slug'] ?? $chatParams['model'] ?? ($args['model'] ?? ''));
            $modelForGeneration = (string) ($chatParams['model'] ?? $groupedSlug);

            // Use the user's typed prompt from the form; the LLM often expands it unnecessarily.
            $userPrompt = trim((string) ($chatParams['prompt'] ?? $chatParams['reimagine_prompt'] ?? ''));
            $prompt = $userPrompt !== '' ? $userPrompt : trim((string) ($args['prompt'] ?? ''));

            $validated = AIChatImageService::normalizeChatImageGenerationParams([
                'model'              => $modelForGeneration,
                'slug'               => $groupedSlug,
                'prompt'             => $prompt,
                'image_count'        => $chatParams['image_count'] ?? ($args['n'] ?? 1),
                'aspect_ratio'       => $chatParams['aspect_ratio'] ?? ($args['ratio'] ?? null),
                'style'              => $chatParams['style'] ?? ($args['style'] ?? null),
                'quality'            => $chatParams['quality'] ?? null,
                'resolution'         => $chatParams['resolution'] ?? null,
                'rendering_speed'    => $chatParams['rendering_speed'] ?? null,
                'num_images'         => $chatParams['num_images'] ?? null,
                'image_size'         => $chatParams['image_size'] ?? null,
                'output_format'      => $chatParams['output_format'] ?? null,
                'google_search'      => $chatParams['google_search'] ?? null,
                'background'         => $chatParams['background'] ?? null,
                'negative_prompt'    => $chatParams['negative_prompt'] ?? null,
                'seed'               => $chatParams['seed'] ?? null,
                'expand_prompt'      => $chatParams['expand_prompt'] ?? null,
                'image_reference'    => $imageReference,
                'tier'               => $chatParams['tier'] ?? null,
                'enable_translation' => $chatParams['enable_translation'] ?? null,
                'prompt_upsampling'  => $chatParams['prompt_upsampling'] ?? null,
                'safety_tolerance'   => $chatParams['safety_tolerance'] ?? null,
                'n'                  => $chatParams['n'] ?? null,
                'enable_sequential'  => $chatParams['enable_sequential'] ?? null,
                'thinking_mode'      => $chatParams['thinking_mode'] ?? null,
                'watermark'          => $chatParams['watermark'] ?? null,
                'color_palette'      => $chatParams['color_palette'] ?? null,
            ]);

            $engine = '';
            try {
                $entityEnum = EntityEnum::fromSlug($validated['model'] ?? '');
                $engine = $entityEnum->engine()->value ?? '';
                $validated['engine'] = $engine;
            } catch (Throwable) {
                // Invalid model slug, continue with empty engine
            }

            // Dispatch the job and get the record ID immediately
            $recordId = self::dispatchImageGenerationJob($validated, $chatParams, $driver);

            // Return the record ID immediately so frontend can start polling
            return json_encode(['record_id' => $recordId]);
        } catch (JsonException|Throwable) {
            // Create a failed record so frontend gets feedback
            try {
                $failedRecord = AiChatProImageModel::create([
                    'user_id'    => $chatParams['user_id'] ?? null,
                    'message_id' => $chatParams['message_id'] ?? null,
                    'guest_ip'   => $chatParams['guest_ip'] ?? null,
                    'model'      => null,
                    'engine'     => null,
                    'prompt'     => $args['prompt'] ?? '',
                    'params'     => [],
                    'status'     => AiImageStatusEnum::FAILED,
                    'metadata'   => ['error' => __('Image generation failed. Please try again.')],
                ]);

                return json_encode(['record_id' => $failedRecord->id]);
            } catch (Throwable) {
                return null;
            }
        }
    }

    private static function dispatchImageGenerationJob(array $validated, $chatParams, $chatDriver): ?int
    {
        $record = null;

        try {
            $imageModel = EntityEnum::fromSlug($validated['model'] ?? '');
            $calculatedCostForRecord = 0;
            $isUnlimited = false;

            if (auth()->check() && $imageModel !== null) {
                $driver = Entity::driver($imageModel)->forUser(auth()->user());
                $isUnlimited = $driver->isUnlimitedCredit();
                $creditData = $driver->getCredit();
                $costPerImage = (int) ($creditData['credit'] ?? 0);
                $billableCount = max(1, (int) ($validated['image_count'] ?? 1));
                if (str_starts_with((string) ($validated['model'] ?? ''), 'wan/2-7-image-pro')) {
                    $billableCount = max(1, (int) ($validated['n'] ?? 1));
                }
                $calculatedCostForRecord = $costPerImage * $billableCount;

                if (! $isUnlimited) {
                    $deductedAmount = $calculatedCostForRecord;
                    if ((int) auth()->user()->image_credits < $deductedAmount || $deductedAmount <= 0) {
                        $record = AiChatProImageModel::create([
                            'user_id'    => $chatParams['user_id'] ?? null,
                            'message_id' => $chatParams['message_id'] ?? null,
                            'guest_ip'   => $chatParams['guest_ip'] ?? null,
                            'model'      => $validated['model'] ?? null,
                            'engine'     => $validated['engine'] ?? null,
                            'prompt'     => $validated['prompt'] ?? '',
                            'params'     => [
                                'style'           => $validated['style'] ?? null,
                                'aspect_ratio'    => $validated['aspect_ratio'] ?? null,
                                'image_count'     => $validated['image_count'] ?? 1,
                                'style_reference' => $validated['style_reference'] ?? null,
                                'image_reference' => $validated['image_reference'] ?? null,
                            ],
                            'status'     => AiImageStatusEnum::FAILED,
                            'metadata'   => [
                                'error' => __('You have no credits left. Please consider upgrading your plan.'),
                            ],
                        ]);

                        return $record->id;
                    }

                    auth()->user()->decrement('image_credits', $deductedAmount);
                }
            }

            // Create database record for tracking
            $record = AiChatProImageModel::create([
                'user_id'    => $chatParams['user_id'] ?? null,
                'message_id' => $chatParams['message_id'] ?? null,
                'guest_ip'   => $chatParams['guest_ip'] ?? null,
                'model'      => $validated['model'] ?? null,
                'engine'     => $validated['engine'] ?? null,
                'model_credit_cost' => $calculatedCostForRecord,
                'is_unlimited_model' => $isUnlimited,
                'image_credits_restored_at' => null,
                'prompt'     => $validated['prompt'] ?? '',
                'params'     => array_filter([
                    'style'           => $validated['style'] ?? null,
                    'aspect_ratio'    => $validated['aspect_ratio'] ?? null,
                    'image_count'     => $validated['image_count'] ?? 1,
                    'n'               => $validated['n'] ?? null,
                    'resolution'      => $validated['resolution'] ?? null,
                    'style_reference' => $validated['style_reference'] ?? null,
                    'image_reference' => $validated['image_reference'] ?? null,
                ], static fn ($value) => $value !== null && $value !== ''),
                'status'     => AiImageStatusEnum::PENDING,
            ]);

            // Attach record ID to job payload
            $payload = array_merge($validated, ['record_id' => $record->id]);

            Usage::getSingle()->updateImageCounts($validated['image_count'] ?? 1);

            // Dispatch image generation job with image driver
            dispatch(new GenerateAIChatProImageJob($payload, null))
                ->onQueue('ai-chat-image')
                ->delay(1);

            return $record->id;
        } catch (Throwable $e) {
            // If record was created, mark it as failed
            if ($record !== null) {
                $record->markAsFailed($e->getMessage());

                return $record->id;
            }

            // Create a failed record so frontend gets feedback
            try {
                $failedRecord = AiChatProImageModel::create([
                    'user_id'    => $chatParams['user_id'] ?? null,
                    'message_id' => $chatParams['message_id'] ?? null,
                    'guest_ip'   => $chatParams['guest_ip'] ?? null,
                    'model'      => $validated['model'] ?? null,
                    'engine'     => $validated['engine'] ?? null,
                    'prompt'     => $validated['prompt'] ?? '',
                    'params'     => [],
                    'status'     => AiImageStatusEnum::FAILED,
                    'metadata'   => ['error' => __('Image generation failed. Please try again.')],
                ]);

                return $failedRecord->id;
            } catch (Throwable) {
                return null;
            }
        }
    }

    /**
     * Check the status of an image generation job
     */
    public static function checkImageStatus(int $recordId): ?array
    {
        try {
            return app(PendingImageGenerationPollService::class)->getStatusResponse($recordId);
        } catch (Throwable $e) {
            Log::error(__('Failed to check image status'), [
                'record_id' => $recordId,
                'error'     => $e->getMessage(),
            ]);

            return null;
        }
    }

    private static function downloadAndSaveImage(string $remoteUrl): ?string
    {
        try {
            $contents = file_get_contents($remoteUrl);

            if ($contents === false) {
                return null;
            }

            $extension = pathinfo(parse_url($remoteUrl, PHP_URL_PATH), PATHINFO_EXTENSION) ?: 'png';
            $basePath = auth()->check()
                ? 'media/images/u-' . auth()->id()
                : 'media/images/guest';

            $fileName = $basePath . '/' . Str::uuid() . '.' . $extension;

            Storage::disk('public')->put($fileName, $contents);

            return '/uploads/' . $fileName;
        } catch (Throwable $e) {
            Log::error('Failed to download and save fal.ai image', [
                'url'   => $remoteUrl,
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }
}

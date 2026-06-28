<?php

namespace App\Extensions\AiChatProImageChat\System\Services;

use App\Domains\Entity\Enums\EntityEnum;
use App\Domains\Engine\Services\KieAIImageService;
use App\Extensions\AIImagePro\System\Services\AIImageProService;
use App\Extensions\AiChatProImageChat\System\Models\AiChatProImageModel;
use App\Helpers\Classes\ApiHelper;
use App\Helpers\Classes\Helper;
use App\Helpers\Classes\MarketplaceHelper;
use App\Helpers\Classes\OpenAiParamHelper;
use App\Models\UserOpenaiChat;
use App\Services\Stream\StreamService;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use OpenAI\Laravel\Facades\OpenAI;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AIChatImageService
{
    /**
     * Get all available AI image models with their configuration.
     */
    public static function getAllAvailableModels(): array
    {
        return AIImageProService::getActiveImageModels();
    }

    /**
     * Generate Laravel validation rules dynamically based on model definition.
     */
    public static function getValidationRulesFor(string $modelKey): array
    {
        $models = self::getAllAvailableModels();
        if (! isset($models[$modelKey])) {
            return [
                'model' => ['required', 'string', 'in:' . implode(',', array_keys($models))],
            ];
        }

        $rules = [
            'model' => ['required', 'string', 'in:' . implode(',', array_keys($models))],
        ];

        $inputs = $models[$modelKey]['inputs'] ?? [];

        foreach ($inputs as $input) {
            $name = $input['name'];
            $inputRules = [];
            $inputRules[] = ($input['required'] ?? false) ? 'required' : 'nullable';

            switch ($input['type']) {
                case 'text':
                case 'textarea':
                    $inputRules[] = 'string';
                    if (! empty($input['max'])) {
                        $inputRules[] = 'max:' . $input['max'];
                    }

                    break;

                case 'number':
                    $inputRules[] = 'numeric';
                    if (isset($input['min'])) {
                        $inputRules[] = 'min:' . $input['min'];
                    }
                    if (isset($input['max'])) {
                        $inputRules[] = 'max:' . $input['max'];
                    }

                    break;

                case 'select':
                    $values = array_column($input['options'] ?? [], 'value');
                    if ($values) {
                        $inputRules[] = 'in:' . implode(',', $values);
                    }

                    break;

                case 'modal':
                    $inputRules[] = 'string';

                    break;

                case 'file':
                case 'image':
                    // Handle both single file and array of files
                    if ($input['multiple'] ?? false) {
                        $inputRules = ['nullable', 'array'];
                        $rules[$name . '.*'] = ['file', 'image', 'mimes:jpeg,jpg,png,webp', 'max:25600'];
                    } else {
                        $inputRules[] = 'file';
                        if (isset($input['accept']) && str_contains($input['accept'], 'image')) {
                            $inputRules[] = 'image';
                            $inputRules[] = 'mimes:jpeg,jpg,png,webp';
                            $inputRules[] = 'max:25600'; // 25MB
                        }
                    }

                    break;
            }

            $rules[$name] = $inputRules;
        }

        return $rules;
    }

    public static function getSelectedModelSlugs(): array
    {
        $selectedModelSlugs = setting('ai_chat_pro_image_chat_selected_models', null);

        if (empty($selectedModelSlugs)) {
            return self::getDefaultSelectedModels();
        }

        if (is_string($selectedModelSlugs)) {
            $slugs = json_decode($selectedModelSlugs, true) ?? explode(',', $selectedModelSlugs);
        } else {
            $slugs = (array) $selectedModelSlugs;
        }

        return array_values($slugs);
    }

    public static function getActiveImageModels(): array
    {
        return self::getAllAvailableModels();
    }

    /**
     * Return only models that allow uploading image input.
     */
    public static function getChatModelsWithImageUpload(): array
    {
        $models = array_filter(
            self::getAllAvailableModels(),
            static fn (array $model): bool => self::modelHasImageUploadInput($model)
        );

        return array_map(static function (array $model): array {
            if (($model['slug'] ?? '') !== 'ideogram-character') {
                return $model;
            }

            $model['inputs'] = array_values(array_filter(
                $model['inputs'] ?? [],
                static fn (array $input): bool => ($input['name'] ?? '') !== 'num_images'
            ));

            return $model;
        }, $models);
    }

    private static function modelHasImageUploadInput(array $model): bool
    {
        foreach (($model['inputs'] ?? []) as $input) {
            if (! is_array($input)) {
                continue;
            }

            $type = (string) ($input['type'] ?? '');
            if ($type === 'image') {
                return true;
            }

            if ($type !== 'file') {
                continue;
            }

            $accept = strtolower((string) ($input['accept'] ?? ''));
            $name = strtolower((string) ($input['name'] ?? ''));

            if ($accept === '' || str_contains($accept, 'image') || str_contains($name, 'image')) {
                return true;
            }
        }

        return false;
    }

    public static function getDefaultSelectedModels(): array
    {
        return array_map(
            static fn ($model) => $model['slug'],
            self::getAllAvailableModels()
        );
    }

    public static function getModelsForTagInput(): array
    {
        $allModels = self::getAllAvailableModels();

        return array_map(static function ($model) {
            return [
                'value' => $model['slug'],
                'label' => $model['label'],
            ];
        }, $allModels);
    }

    // INPUT BUILDERS
    private static function promptInput(): array
    {
        return [
            'type'        => 'textarea',
            'name'        => 'prompt',
            'label'       => __('Image Description'),
            'placeholder' => __('Describe the image you want to generate...'),
            'required'    => true,
            'rows'        => 4,
            'max'         => 5000,
        ];
    }

    private static function imageCountSelect(array $availableCounts): array
    {
        $options = array_map(static fn ($count) => [
            'value' => (string) $count,
            'label' => (string) $count,
        ], $availableCounts);

        return [
            'type'      => 'select',
            'name'      => 'image_count',
            'label'     => __('Number of Images'),
            'required'  => true,
            'options'   => $options,
            'default'   => (string) $availableCounts[0],
        ];
    }

    private static function aspectRatioSelect(array $ratios): array
    {
        $ratioDescriptions = [
            '1:1'            => __('Square'),
            '256x256'        => __('Square'),
            '512x512'        => __('Square'),
            '1024x1024'      => __('Square'),
            'square'         => __('Square'),
            'square_hd'      => __('Square HD'),
            'auto'           => __('Auto'),
            'auto_2K'        => __('Auto 2K'),
            'auto_4K'        => __('Auto 4K'),
            '16:9'           => __('Landscape'),
            '21:9'           => __('Ultra Wide'),
            '4:3'            => __('Landscape'),
            '3:2'            => __('Landscape'),
            '5:4'            => __('Landscape'),
            '16:10'          => __('Landscape'),
            '1792x1024'      => __('Landscape'),
            '1536x1024'      => __('Landscape'),
            'landscape_16_9' => __('Landscape'),
            'landscape_4_3'  => __('Landscape'),
            '9:16'           => __('Portrait'),
            '9:21'           => __('Portrait'),
            '3:4'            => __('Portrait'),
            '2:3'            => __('Portrait'),
            '4:5'            => __('Portrait'),
            '10:16'          => __('Portrait'),
            '1:3'            => __('Portrait'),
            '3:1'            => __('Panorama'),
            '1024x1792'      => __('Portrait'),
            '1024x1536'      => __('Portrait'),
            'portrait_16_9'  => __('Portrait'),
            'portrait_4_3'   => __('Portrait'),
        ];

        $options = array_map(static function ($ratio) use ($ratioDescriptions) {
            $displayRatio = Str::title(str_replace(['_', 'x'], [':', ':'], $ratio));
            $description = $ratioDescriptions[$ratio] ?? '';

            return [
                'value' => $ratio,
                'label' => $description ? "{$displayRatio} {$description}" : $displayRatio,
            ];
        }, $ratios);

        return [
            'type'      => 'select',
            'name'      => 'aspect_ratio',
            'label'     => __('Aspect Ratio'),
            'required'  => true,
            'options'   => $options,
            'default'   => $ratios[0],
        ];
    }

    private static function background(array $bgOptions): array
    {
        $options = array_map(static fn ($option) => [
            'value' => $option,
            'label' => Str::title($option),
        ], $bgOptions);

        return [
            'type'      => 'select',
            'name'      => 'background',
            'label'     => __('Background'),
            'required'  => false,
            'options'   => $options,
            'default'   => $bgOptions[0],
        ];
    }

    private static function quality(array $qOptions): array
    {
        $options = array_map(static fn ($option) => [
            'value' => $option,
            'label' => Str::title($option),
        ], $qOptions);

        return [
            'type'      => 'select',
            'name'      => 'quality',
            'label'     => __('Quality'),
            'required'  => false,
            'options'   => $options,
            'default'   => $qOptions[0],
        ];
    }

    private static function styleSelect(bool $refImageAllowed = true): array
    {
        return [
            'type'      => 'modal',
            'name'      => 'style',
            'label'     => __('Style'),
            'required'  => false,
            'default'   => '',
            'component' => 'image-style-modal',
            'props'     => [
                'refImageAllowed' => $refImageAllowed,
            ],
        ];
    }

    private static function referenceImageInput(bool $multiple = false): array
    {
        return [
            'type'        => 'image',
            'name'        => 'image_reference',
            'label'       => null,
            'multiple'    => $multiple,
            'placeholder' => __('Upload an image to guide...'),
            'required'    => false,
            'accept'      => 'image/*',
        ];
    }

    private static function negativePromptInput(): array
    {
        return [
            'type'        => 'textarea',
            'name'        => 'negative_prompt',
            'label'       => __('Negative Prompt'),
            'placeholder' => __('What to avoid in the image...'),
            'required'    => false,
            'rows'        => 2,
            'max'         => 5000,
        ];
    }

    private static function seedInput(): array
    {
        return [
            'type'        => 'number',
            'name'        => 'seed',
            'label'       => __('Seed'),
            'placeholder' => __('Leave empty for random'),
            'tooltip'     => __('Optional: numeric seed for deterministic results'),
            'required'    => false,
            'min'         => 0,
        ];
    }

    private static function tablerIcon(string $iconName): string
    {
        return Blade::render("<x-tabler-{$iconName} class=\"size-4\" />");
    }

    public static function extractImageChatParameters(Request $request): array
    {
        $imageReference = self::processImageReferenceUpload($request);

        return [
            'style'               => $request->input('style'),
            'quality'             => $request->input('quality'),
            'resolution'          => $request->input('resolution'),
            'rendering_speed'     => $request->input('rendering_speed'),
            'num_images'          => $request->input('num_images'),
            'image_size'          => $request->input('image_size'),
            'output_format'       => $request->input('output_format'),
            'google_search'       => $request->input('google_search'),
            'background'          => $request->input('background'),
            'negative_prompt'     => $request->input('negative_prompt'),
            'seed'                => $request->input('seed'),
            'expand_prompt'       => $request->input('expand_prompt'),
            'style_id'            => $request->input('style_id'),
            'image_reference'     => $imageReference,
            'image_count'         => $request->input('image_count'),
            'aspect_ratio'        => $request->input('aspect_ratio'),
            'tier'                => $request->input('tier'),
            'enable_translation'  => $request->input('enable_translation'),
            'prompt_upsampling'   => $request->input('prompt_upsampling'),
            'safety_tolerance'    => $request->input('safety_tolerance'),
            'n'                   => $request->input('n'),
            'enable_sequential'   => $request->input('enable_sequential'),
            'thinking_mode'       => $request->input('thinking_mode'),
            'watermark'           => $request->input('watermark'),
            'color_palette'       => $request->input('color_palette'),
            'model'               => $request->input('model'),
            'engine'              => $request->input('engine'),
            'slug'                => $request->input('slug'),
            'user_id'             => auth()?->id(),
            'guest_ip'            => auth()->check() ? null : (request()?->header('cf-connecting-ip') ?? request()?->ip()),
            'reimagine_image_url' => $request->input('reimagine_image_url'),
            'reimagine_prompt'    => $request->input('reimagine_prompt'),
            'edit_tab'            => $request->input('edit_tab'),
            'edit_mode'           => $request->input('edit_mode'),
            'edit_has_highlights' => (bool) $request->input('edit_has_highlights', false),
        ];
    }

    public static function resolveModelForGeneration(array $params): string
    {
        $model = (string) ($params['model'] ?? '');

        if ($model === 'nano-banana-pro') {
            $resolution = strtolower(trim((string) ($params['resolution'] ?? '1K')));
            $resolution = in_array($resolution, ['1k', '2k', '4k'], true) ? $resolution : '1k';
            return "nano-banana-pro/{$resolution}";
        }

        if ($model === 'nano-banana-2') {
            $resolution = strtolower(trim((string) ($params['resolution'] ?? '1K')));
            $resolution = in_array($resolution, ['1k', '2k', '4k'], true) ? $resolution : '1k';
            return "nano-banana-2/{$resolution}";
        }

        if ($model === 'gpt-image') {
            $quality = strtolower(trim((string) ($params['quality'] ?? 'medium')));
            $quality = $quality === 'high' ? 'high' : 'medium';
            return "gpt-image-1.5/{$quality}";
        }

        if ($model === 'gpt-image-t2i') {
            $quality = strtolower(trim((string) ($params['quality'] ?? 'medium')));
            $quality = $quality === 'high' ? 'high' : 'medium';
            return "gpt-image-1.5-text-to-image/{$quality}";
        }

        if ($model === 'gpt-image-2-text-to-image' || str_starts_with($model, 'gpt-image-2-text-to-image-')) {
            return self::resolveGptImage2ConcreteModel($model, $params, 'gpt-image-2-text-to-image');
        }

        if ($model === 'gpt-image-2-image-to-image' || str_starts_with($model, 'gpt-image-2-image-to-image-')) {
            return self::resolveGptImage2ConcreteModel($model, $params, 'gpt-image-2-image-to-image');
        }

        if ($model === 'seedream/5-lite-text-to-image') {
            $quality = strtolower(trim((string) ($params['quality'] ?? 'basic')));
            $quality = $quality === 'high' ? 'high' : 'basic';

            return "seedream/5-lite-text-to-image-{$quality}";
        }

        if ($model === 'seedream/5-lite-image-to-image') {
            $quality = strtolower(trim((string) ($params['quality'] ?? 'basic')));
            $quality = $quality === 'high' ? 'high' : 'basic';

            return "seedream/5-lite-image-to-image-{$quality}";
        }

        if ($model === 'ideogram-v3') {
            $speed = strtoupper(trim((string) ($params['rendering_speed'] ?? 'BALANCED')));
            $speed = in_array($speed, ['TURBO', 'BALANCED', 'QUALITY'], true) ? $speed : 'BALANCED';
            return "ideogram/v3-text-to-image/{$speed}";
        }

        if ($model === 'ideogram-character') {
            $speed = strtolower(trim((string) ($params['rendering_speed'] ?? 'balanced')));
            $speed = in_array($speed, ['turbo', 'balanced', 'quality'], true) ? $speed : 'balanced';
            $numImages = (string) ($params['num_images'] ?? '1');
            $numImages = in_array($numImages, ['1', '2', '3', '4'], true) ? $numImages : '1';
            return "ideogram/character/{$speed}/{$numImages}";
        }

        if ($model === 'imagen-4-fast') {
            $numImages = (string) ($params['num_images'] ?? '1');
            $numImages = in_array($numImages, ['1', '2', '3', '4'], true) ? $numImages : '1';
            return "google/imagen4-fast/{$numImages}";
        }

        if ($model === 'flux1-kontext') {
            $tier = strtolower(trim((string) ($params['tier'] ?? 'pro')));

            return 'flux1-kontext-' . ($tier === 'max' ? 'max' : 'pro');
        }

        if ($model === 'wan/2-7-image-pro') {
            $resolution = strtolower(trim((string) ($params['resolution'] ?? '2K')));
            $resolution = in_array($resolution, ['1k', '2k', '4k'], true) ? $resolution : '2k';

            return "wan/2-7-image-pro-{$resolution}";
        }

        return $model;
    }

    /**
     * Normalize grouped chat model params before dispatching generation jobs.
     *
     * @param  array<string,mixed>  $params
     * @return array<string,mixed>
     */
    public static function normalizeChatImageGenerationParams(array $params): array
    {
        $slug = (string) ($params['slug'] ?? $params['model'] ?? '');
        $params['model'] = self::resolveModelForGeneration($params);

        if ($slug === 'flux1-kontext' || str_starts_with((string) $params['model'], 'flux1-kontext-')) {
            $hasInputImage = self::hasImageReference($params['image_reference'] ?? null);
            $params['safety_tolerance'] = KieAIImageService::normalizeFluxKontextSafetyTolerance(
                (int) ($params['safety_tolerance'] ?? 2),
                $hasInputImage
            );
            $aspectRatio = (string) ($params['aspect_ratio'] ?? '16:9');
            if (! $hasInputImage && ($aspectRatio === '' || $aspectRatio === 'original')) {
                $params['aspect_ratio'] = '16:9';
            }
            $params['image_count'] = 1;
        }

        if ($slug === 'wan/2-7-image-pro' || str_starts_with((string) $params['model'], 'wan/2-7-image-pro')) {
            $hasImages = self::hasImageReference($params['image_reference'] ?? null);
            $resolution = strtoupper(trim((string) ($params['resolution'] ?? '2K')));
            if (! in_array($resolution, ['1K', '2K', '4K'], true)) {
                $resolution = '2K';
            }
            if ($hasImages && $resolution === '4K') {
                $resolution = '2K';
            }

            $palette = $params['color_palette'] ?? [];
            if (is_string($palette)) {
                $decoded = json_decode($palette, true);
                $palette = is_array($decoded) ? $decoded : [];
            }

            $params['resolution'] = $resolution;
            $params['model'] = 'wan/2-7-image-pro-' . strtolower($resolution);
            $params['image_count'] = 1;
            $params['n'] = 1;
            $params['enable_sequential'] = false;
            $params['thinking_mode'] = false;
            $params['seed'] = KieAIImageService::normalizeWan27Seed($params['seed'] ?? 0);
            $params['color_palette'] = KieAIImageService::normalizeWan27ColorPalette(is_array($palette) ? $palette : []);
            unset($params['aspect_ratio']);
        }

        return $params;
    }

    /**
     * @param  array<string,mixed>  $params
     */
    private static function resolveGptImage2ConcreteModel(string $model, array $params, string $prefix): string
    {
        if ($model !== $prefix) {
            return $model;
        }

        $resolution = strtolower(trim((string) ($params['resolution'] ?? '1K')));
        if (! in_array($resolution, ['1k', '2k', '4k'], true)) {
            $resolution = '1k';
        }

        $aspectRatio = (string) ($params['aspect_ratio'] ?? '1:1');
        $normalizedResolution = KieAIImageService::normalizeGptImage2ResolutionForAspectRatio(
            strtoupper($resolution),
            $aspectRatio
        );

        return "{$prefix}-" . strtolower($normalizedResolution);
    }

    private static function hasImageReference(mixed $imageReference): bool
    {
        if (is_array($imageReference)) {
            return array_filter($imageReference, static fn ($entry) => is_string($entry) && trim($entry) !== '') !== [];
        }

        return is_string($imageReference) && trim($imageReference) !== '';
    }

    /**
     * Build a contextual prompt for image editing based on the selected tab and mode.
     *
     * @param  string  $rawPrompt  The user's raw prompt text
     * @param  string|null  $tab  The selected editing tab (smart_edit, restyle, remove_background, replace_background, reimagine)
     * @param  string  $mode  The editing mode (visual or text)
     * @param  bool  $hasHighlights  Whether the user has painted highlight areas on the image
     */
    public static function buildEditPrompt(string $rawPrompt, ?string $tab, string $mode = 'text', bool $hasHighlights = false): string
    {
        $userPrompt = trim($rawPrompt);

        return match ($tab) {
            'smart_edit' => $mode === 'visual' && $hasHighlights
                ? ($userPrompt !== ''
                    ? "Keep the original image exactly as it is. Only fill the transparent masked area with: {$userPrompt}. Make it blend naturally with the rest of the image, matching the lighting, perspective, and style."
                    : '')
                : $userPrompt,

            'restyle' => $userPrompt !== ''
                ? "Restyle this image with the following style: {$userPrompt}"
                : '',

            'remove_background' => 'Remove the background from this image and make it transparent or white.',

            'replace_background' => $userPrompt !== ''
                ? "Replace the background of this image with: {$userPrompt}"
                : '',

            'reimagine' => $userPrompt !== ''
                ? "Reimagine this image: {$userPrompt}"
                : '',

            default => $userPrompt,
        };
    }

    /**
     * Process uploaded image reference files and return URL(s).
     */
    protected static function processImageReferenceUpload(Request $request): string|array|null
    {
        $urls = [];
        $processedFiles = []; // Track processed files by name+size to avoid duplicates

        // Check for file uploads - Laravel handles both 'image_reference' and 'image_reference[]'
        $files = $request->file('image_reference');

        if ($files) {
            // Normalize to array
            $files = is_array($files) ? $files : [$files];

            foreach ($files as $file) {
                if ($file && $file->isValid()) {
                    // Create unique key based on file name and size to detect duplicates
                    $fileKey = $file->getClientOriginalName() . '-' . $file->getSize();

                    if (in_array($fileKey, $processedFiles, true)) {
                        continue; // Skip duplicate
                    }
                    $processedFiles[] = $fileKey;

                    $url = self::saveUploadedImage($file);
                    if ($url) {
                        $urls[] = $url;
                    }
                }
            }
        }

        // If we have uploaded files, return them
        if (! empty($urls)) {
            return count($urls) === 1 ? $urls[0] : $urls;
        }

        // Fall back to input value (could be a URL or path string)
        return $request->input('image_reference');
    }

    /**
     * Save an uploaded image file and return its URL.
     */
    protected static function saveUploadedImage($file): ?string
    {
        try {
            $basePath = auth()->check() ? 'media/images/u-' . auth()->id() : 'media/images/guest-' . (request()?->header('cf-connecting-ip') ?? request()?->ip());
            $path = processSecureFileUpload($file, $basePath);

            if (! $path) {
                return null;
            }

            // Return full URL for the AI to use
            return url($path);
        } catch (Exception $e) {
            Log::error('Failed to save chat image reference', [
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }

    public static function chatImageStream($chat_bot, $history, $main_message, $chatParams, StreamService $mainStreamService): ?StreamedResponse
    {
        ApiHelper::setOpenAiKey();
        $tools = AIChatImageToolsService::tools();
        $mainStreamService->prepareStreamEnvironment();

        $model = EntityEnum::fromSlug($chat_bot) ?? EntityEnum::fromSlug(Helper::setting('openai_default_model'));
        $driver = auth()->check() ? $mainStreamService->createDriver($model) : null;
        $resolvedModel = self::resolveModelForGeneration($chatParams);
        $availableModels = self::getAllAvailableModels();

        if (! isset($availableModels[$chatParams['model'] ?? '']) && ! isset($availableModels[$resolvedModel])) {
            throw new RuntimeException(__('The selected image generation model is not available.'));
        }

        // Extract image URLs from the conversation history for editing
        $conversationImages = self::extractImagesFromHistory($history, $chatParams);

        // Build extra prompt with parameters
        $modelDefinitionKey = isset($availableModels[$chatParams['model'] ?? '']) ? ($chatParams['model'] ?? '') : $resolvedModel;
        $extraPrompt = 'You are an AI assistant that can generate and edit images. {only and only if needed use the following parameters to generate the image otherwise ignore this part: | Model: ' . $resolvedModel;
        foreach ($availableModels[$modelDefinitionKey]['inputs'] ?? [] as $input) {
            $inputName = $input['name'];
            if ($inputName === 'prompt') {
                continue;
            }
            if (isset($chatParams[$inputName])) {
                $value = $chatParams[$inputName];
                // Skip arrays (like image_reference) - they're handled separately
                if (is_array($value)) {
                    continue;
                }
                $extraPrompt .= " | {$inputName}: " . $value;
            }
        }
        $extraPrompt .= '. Do not use any other parameters not listed here}';
        $extraPrompt .= "\n\nIMPORTANT: When calling generate_edit_image, pass the user's latest message exactly as the prompt. Do not rewrite, expand, or add creative details to it.";

        // Check for reimagine_image_url (silently passed from frontend for reimagine action)
        $reimagineImageUrl = $chatParams['reimagine_image_url'] ?? null;
        if (! empty($reimagineImageUrl)) {
            // When reimagining, the specific image URL takes priority
            $extraPrompt .= "\n\nIMAGE EDITING CONTEXT:\n";
            $extraPrompt .= "- IMPORTANT: The user wants to create a variation of this specific image: {$reimagineImageUrl}\n";
            $extraPrompt .= "- You MUST use this URL as the reference_image_url parameter when calling the generate_edit_image function.\n";
            $extraPrompt .= '- This is a reimagine/variation request - generate a creative variation of the referenced image.';
        } elseif (! empty($conversationImages)) {
            // Only include the most recent image (last in array) unless user specifies a URL
            $mostRecentImage = end($conversationImages);
            $extraPrompt .= "\n\nIMAGE EDITING CONTEXT:\n";
            $extraPrompt .= "- Most recent image in conversation: {$mostRecentImage}\n";
            $extraPrompt .= "- When the user asks to edit, modify, vary, or change 'the image' or 'this image', use the most recent image URL above.\n";
            $extraPrompt .= "- If the user provides a specific image URL in their message (e.g., 'edit this: http://...'), use THAT exact URL as reference_image_url.\n";
            $extraPrompt .= "- For 'reimagine' or 'create a variation' requests, use the image URL mentioned in the user's message if provided, otherwise use the most recent image.";
        }

        array_unshift($history, [
            'role'    => 'system',
            'content' => $extraPrompt,
        ]);

        $total_used_tokens = 0;
        $output = '';
        $responsedText = '';
        $chat_id = $main_message->user_openai_chat_id;
        $chat = UserOpenaiChat::whereId($chat_id)->first();

        return response()->stream(static function () use ($chatParams, $model, $chat, &$total_used_tokens, &$output, &$responsedText, $driver, $mainStreamService, $tools, $history, $main_message) {
            // Add message_id to chatParams for linking image records
            $chatParams['message_id'] = $main_message->id;

            echo "event: message\n";
            echo 'data: ' . $main_message->id . "\n\n";
            $mainStreamService->safeFlush();
            $signalSent = false;
            $recordIdSent = false;

            if ($driver && ! $driver->hasCreditBalance()) {
                echo PHP_EOL;
                echo "event: data\n";
                echo 'data: ' . __('You have no credits left. Please buy more credits to continue.');
                echo "\n\n";
                $mainStreamService->safeFlush();
                echo "event: stop\n";
                echo 'data: [DONE]';
                echo "\n\n";
                $mainStreamService->safeFlush();

                return null;
            }

            $currentHistory = $history;

            // Initial API call
            $options = [
                'model'  => $model->value,
                'stream' => true,
                'tools'  => $tools,
                'input'  => $currentHistory,
            ];

            $options = array_merge($options, OpenAiParamHelper::reasoningEffortOptions($model));
            if (! isset($options['reasoning'])) {
                $options['temperature'] = 1.0;
            }

            try {
                $stream = OpenAiParamHelper::createResponsesStream($options);
            } catch (Exception $e) {
                $msg = str_starts_with($e->getMessage(), 'Incorrect API key provided')
                    ? __('The AI service API key is invalid. Please contact the administrator.')
                    : $e->getMessage();

                echo PHP_EOL;
                echo "event: data\n";
                echo 'data: ' . __('An error occurred while processing your request: ') . $msg;
                echo "\n\n";
                $mainStreamService->safeFlush();
                echo "event: stop\n";
                echo 'data: [DONE]';
                echo "\n\n";
                $mainStreamService->safeFlush();

                return null;
            }

            foreach ($stream as $response) {
                if (! isset($response->event)) {
                    continue;
                }

                if (connection_aborted()) {
                    break;
                }

                if (! empty($tools) && $response->event === 'response.completed' && isset($response->response->output)) {
                    $calls = $response->response->output;
                    foreach ($calls ?? [] as $call) {
                        if ($call instanceof \OpenAI\Responses\Responses\Output\OutputFunctionToolCall) {
                            // Check daily limit for guests
                            if (Helper::appIsDemo() || ! auth()->check()) {
                                $limitCheck = self::checkGuestDailyLimit(request(), $chatParams['image_count'] ?? 1);

                                if (! $limitCheck['allowed']) {
                                    echo PHP_EOL;
                                    echo "event: data\n";
                                    echo 'data: ' . $limitCheck['message'];
                                    echo "\n\n";
                                    $mainStreamService->safeFlush();
                                    echo "event: stop\n";
                                    echo 'data: [DONE]';
                                    echo "\n\n";
                                    $mainStreamService->safeFlush();

                                    return null;
                                }
                            }

                            $functionName = $call?->name;
                            $argumentsString = $call?->arguments;

                            // Send function_call event first
                            if (! empty($functionName) && ! $signalSent) {
                                echo PHP_EOL;
                                echo "event: function_call\n";
                                echo 'data: ' . $functionName . "\n\n";
                                $mainStreamService->safeFlush();
                                $signalSent = true;
                            }

                            $result = AIChatImageToolsService::callFunction(
                                $functionName,
                                $argumentsString,
                                $chatParams,
                                $driver
                            );

                            if (! $recordIdSent && $result) {
                                $resultData = json_decode($result, true);
                                if (isset($resultData['record_id'])) {
                                    echo PHP_EOL;
                                    echo "event: image_record\n";
                                    echo 'data: ' . $resultData['record_id'] . "\n\n";
                                    $mainStreamService->safeFlush();
                                    $recordIdSent = true;
                                }
                            }
                        }
                    }
                }

                if ((isset($response->response->delta) && $response->event === 'response.output_text.delta')) {
                    $text = $response->response->delta;
                    $messageFix = str_replace(["\r\n", "\r", "\n"], '<br/>', $text);
                    $output .= $messageFix;
                    $responsedText .= $text;
                    $total_used_tokens += countWords($text);
                    $mainStreamService->emitStreamDataChunk($messageFix);
                }
            }

            $mainStreamService->saveStreamResponse($main_message, $chat, $responsedText, $output, $total_used_tokens, $driver);
        }, 200, [
            'Cache-Control'     => 'no-cache',
            'X-Accel-Buffering' => 'no',
            'Connection'        => 'keep-alive',
            'Content-Type'      => 'text/event-stream',
        ]);
    }

    /**
     * Check if guest user can generate the requested number of images based on daily limit.
     * Uses cache locking to prevent race conditions.
     */
    protected static function checkGuestDailyLimit(Request $request, int $requestedImageCount): array
    {
        $dailyGuestLimit = (int) setting('ai_chat_pro_image_chat:guest_daily_limit', 2);

        // If limit is negative, no restrictions
        if ($dailyGuestLimit < 0) {
            return ['allowed' => true];
        }

        // If limit is zero, generation is not allowed for guests
        if ($dailyGuestLimit === 0) {
            return [
                'allowed' => false,
                'message' => __('Image generation is not allowed for guest users. Please create an account to continue.'),
            ];
        }

        $userIp = $request->header('cf-connecting-ip') ?? $request->ip();
        $lockKey = "_guest_limit_check:{$userIp}";
        $cacheKey = "_guest_daily_count:{$userIp}:" . now()->toDateString();

        // Acquire lock with 10 second timeout
        $lock = Cache::lock($lockKey, 10);

        try {
            // Wait up to 10 seconds to acquire the lock
            $lock->block(10);

            // Get or calculate today's generated image count
            $todayGeneratedCount = Cache::remember($cacheKey, 3600, function () use ($userIp) {
                $todayRecords = AiChatProImageModel::where('guest_ip', $userIp)
                    ->whereDate('created_at', now()->toDateString())
                    ->get(['generated_images', 'params']);

                return $todayRecords->sum(function ($record) {
                    // Count actual generated images (completed)
                    $generatedCount = count($record->generated_images ?? []);

                    // If no generated images yet, count the requested amount
                    if ($generatedCount === 0) {
                        $generatedCount = (int) ($record->params['image_count'] ?? 1);
                    }

                    return $generatedCount;
                });
            });

            // Check if user can generate the requested images
            $totalAfterRequest = $todayGeneratedCount + $requestedImageCount;

            if ($totalAfterRequest > $dailyGuestLimit) {
                $remaining = max(0, $dailyGuestLimit - $todayGeneratedCount);

                return [
                    'allowed' => false,
                    'message' => __('Daily limit exceeded. You have generated :count out of :limit images today. You can generate :remaining more image(s). Please create an account to continue.', [
                        'count'     => $todayGeneratedCount,
                        'limit'     => $dailyGuestLimit,
                        'remaining' => $remaining,
                    ]),
                    'current_count' => $todayGeneratedCount,
                    'limit'         => $dailyGuestLimit,
                    'remaining'     => $remaining,
                ];
            }

            // Update cache with new count (optimistic update)
            Cache::put($cacheKey, $totalAfterRequest, 3600);

            return [
                'allowed'       => true,
                'current_count' => $todayGeneratedCount,
                'limit'         => $dailyGuestLimit,
                'remaining'     => $dailyGuestLimit - $totalAfterRequest,
            ];

        } catch (\Illuminate\Contracts\Cache\LockTimeoutException $e) {
            Log::warning('Failed to acquire lock for guest limit check', [
                'ip'    => $userIp,
                'error' => $e->getMessage(),
            ]);

            return [
                'allowed' => false,
                'message' => __('Too many requests. Please try again in a moment.'),
            ];
        } finally {
            // Always release the lock
            optional($lock)->release();
        }
    }

    /**
     * Extract image URLs from the chat history and current message for editing purposes.
     *
     * @param  array  $history  The chat history array
     * @param  array  $chatParams  The chat parameters including current images
     *
     * @return array Array of image URLs available for editing
     */
    protected static function extractImagesFromHistory(array $history, array $chatParams): array
    {
        $images = [];

        // Extract generated images from ai_chat_pro_image table for this chat
        if (! empty($chatParams['chat_id'])) {
            $generatedImages = self::getGeneratedImagesForChat($chatParams['chat_id']);
            foreach ($generatedImages as $imagePath) {
                if (! Str::startsWith($imagePath, ['http://', 'https://'])) {
                    $imagePath = ltrim($imagePath, '/');
                    $imagePath = url($imagePath);
                }
                $images[] = $imagePath;
            }
        }

        // Extract images from history messages
        foreach ($history as $message) {
            if (! isset($message['content']) || ! is_array($message['content'])) {
                continue;
            }

            foreach ($message['content'] as $content) {
                if (! is_array($content)) {
                    continue;
                }

                // Check for input_image type (OpenAI vision format)
                if (isset($content['type']) && $content['type'] === 'input_image' && isset($content['image_url'])) {
                    $imageUrl = $content['image_url'];

                    // Skip base64 images - we need actual URLs for the image editing API
                    if (Str::startsWith($imageUrl, 'data:')) {
                        continue;
                    }

                    $images[] = $imageUrl;
                }
            }
        }

        // Add current message images if they exist (from chatParams)
        if (! empty($chatParams['images'])) {
            $currentImages = is_array($chatParams['images'])
                ? $chatParams['images']
                : explode(',', $chatParams['images']);

            foreach ($currentImages as $image) {
                $image = trim($image);
                if (empty($image)) {
                    continue;
                }

                // Convert relative paths to absolute URLs
                if (! Str::startsWith($image, ['http://', 'https://'])) {
                    $image = ltrim($image, '/');
                    $image = url($image);
                }

                // Skip base64 images
                if (Str::startsWith($image, 'data:')) {
                    continue;
                }

                $images[] = $image;
            }
        }

        // Add image_reference from form if provided
        if (! empty($chatParams['image_reference'])) {
            $refImages = $chatParams['image_reference'];
            $refImages = is_array($refImages) ? $refImages : [$refImages];

            foreach ($refImages as $refImage) {
                if (Str::startsWith($refImage, 'data:')) {
                    continue;
                }
                if (! Str::startsWith($refImage, ['http://', 'https://'])) {
                    $refImage = ltrim($refImage, '/');
                    $refImage = url($refImage);
                }
                $images[] = $refImage;
            }
        }

        // Return unique images, most recent last
        return array_values(array_unique($images));
    }

    /**
     * Get generated images for a chat from the ai_chat_pro_image table.
     * Only returns the most recent image to avoid confusing the AI with too many images.
     *
     * @param  int  $chatId  The chat ID
     *
     * @return array Array of image paths (most recent only)
     */
    protected static function getGeneratedImagesForChat(int $chatId): array
    {
        // Get only the most recent completed image record
        $imageRecord = AiChatProImageModel::query()
            ->whereHas('message', function ($query) use ($chatId) {
                $query->where('user_openai_chat_id', $chatId);
            })
            ->where('status', \App\Enums\AiImageStatusEnum::COMPLETED)
            ->orderBy('created_at', 'desc')
            ->first();

        $generatedImages = $imageRecord->generated_images ?? [];

        if (empty($generatedImages)) {
            return [];
        }

        // Return only the first image from the most recent generation
        $firstImage = reset($generatedImages);

        return $firstImage ? [$firstImage] : [];
    }
}

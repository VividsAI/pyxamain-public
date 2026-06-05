<?php

namespace App\Extensions\Midjourney\System\Services;

use App\Domains\Entity\Enums\EntityEnum;
use App\Helpers\Classes\ApiHelper;
use App\Helpers\Classes\Helper;
use App\Helpers\Classes\RemoteImageDownloader;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class PiAPIService
{
    public static function sanitizePrompt(string $prompt): string
    {
        // Replace em dash (—) and en dash (–) with a regular hyphen surrounded by spaces
        // to prevent PiAPI from treating them as Midjourney parameter flags (--)
        $prompt = str_replace(['—', '–'], ' - ', $prompt);

        // PiAPI "imagine" rejects Midjourney-style parameters like: --q2, --s250, --ar 1:1, etc.
        // Strip any token that starts with `--` (optionally preceded by punctuation/whitespace).
        $prompt = preg_replace('/(?:^|[\s,;])--[^\s,;]+/u', ' ', $prompt);

        // Strip common Midjourney model tokens that are frequently appended to prompts.
        // Examples: "niji5", "niji 5", "niji-5".
        $prompt = preg_replace('/\b(niji)\s*[- ]?\s*\d+\b/iu', ' ', $prompt);

        // Collapse any multiple spaces that may have been introduced
        $prompt = preg_replace('/\s{2,}/u', ' ', $prompt);

        // Clean up duplicate separators (commas/semicolons) left behind after stripping tokens
        $prompt = preg_replace('/\s*([,;])\s*(?=[,;])/u', '$1 ', $prompt);
        $prompt = preg_replace('/^[\s,;]+|[\s,;]+$/u', '', $prompt);

        return trim($prompt);
    }

    public static function generate(string $prompt, ?string $aspectRatio = '1:1'): string
    {
        $prompt = self::sanitizePrompt($prompt);

        $http = Http::withHeaders([
            'x-api-key'    => ApiHelper::setPiAPIKey(),
            'Content-Type' => 'application/json',
        ])->timeout(20)->retry(1, 300)->post('https://api.piapi.ai/api/v1/task', [
            'model'     => EntityEnum::MIDJOURNEY->value,
            'task_type' => 'imagine',
            'input'     => [
                'prompt'           => $prompt,
                'aspect_ratio'     => $aspectRatio ?? '1:1',
                'process_mode'     => 'fast',
                'skip_prompt_check'=> true,
            ],
        ]);

        if ($http->ok() && $http->json('code') === 200) {
            return $http->json('data.task_id');
        }

        if ($http->json('code') === 500 && $http->json('data.error.raw_message')) {
            throw new RuntimeException($http->json('data.error.raw_message'));
        }

        throw new RuntimeException(__('Check your PiAPI key.'));
    }

    public static function check($taskId)
    {
        try {
            $http = Http::withHeaders([
                'x-api-key'    => ApiHelper::setPiAPIKey(),
                'Content-Type' => 'application/json',
            ])
                ->timeout(15)
                ->connectTimeout(5)
                ->retry(0)
                ->get('https://api.piapi.ai/api/v1/task/' . $taskId);

            $status = $http->status();

            // Handle 400 Bad Request - task is invalid/expired
            if ($status === 400) {
                return ['error' => 'INVALID_TASK', 'status' => 400];
            }

            // Handle 404 Not Found - task doesn't exist
            if ($status === 404) {
                return ['error' => 'TASK_NOT_FOUND', 'status' => 404];
            }

            // Handle successful response
            if ($http->ok() && $http->json('code') === 200) {
                $taskStatus = strtolower((string) $http->json('data.status', ''));

                // Check if task failed
                if ($taskStatus === 'failed') {
                    $errorData = $http->json('data.error');
                    $errorMessage = is_array($errorData)
                        ? ($errorData['raw_message'] ?? $errorData['message'] ?? 'Task failed')
                        : (string) $errorData;

                    return [
                        'error' => 'TASK_FAILED',
                        'status' => 'failed',
                        'message' => $errorMessage,
                    ];
                }

                // Check if task is still running/queued.
                if (in_array($taskStatus, ['pending', 'queued', 'running', 'processing', 'in_progress', 'staged'], true)) {
                    return null;
                }

                // Completed payload can come in different keys depending on provider version.
                $output = $http->json('data.output', []);
                if (! is_array($output)) {
                    $output = [];
                }

                // Prefer direct Midjourney CDN URLs (stable, works with browser headers on download).
                $primaryUrls = self::collectOutputUrls([
                    $output['discord_image_url'] ?? null,
                    $output['image_url'] ?? null,
                    $output['url'] ?? null,
                ]);

                // PiAPI proxy / grid tiles — fallback or when "variations" mode is enabled.
                $variationUrls = self::collectOutputUrls([
                    $output['image_urls'] ?? null,
                    $output['temporary_image_urls'] ?? null,
                    $output['images'] ?? null,
                    $output['output_images'] ?? null,
                ]);

                if ($primaryUrls === [] && $variationUrls === []) {
                    $primaryUrls = self::collectOutputUrls([
                        $http->json('data.discord_image_url'),
                        $http->json('data.image_url'),
                    ]);
                    $variationUrls = self::collectOutputUrls([
                        $http->json('data.image_urls'),
                        $http->json('data.temporary_image_urls'),
                    ]);
                }

                $midjourney_variation = (string) setting('midjourney_variation', '0');

                if ($midjourney_variation === '1' && $variationUrls !== []) {
                    return $variationUrls;
                }

                // Default: first individual tile (image_urls[0]), not the 2x2 grid (image_url).
                if ($variationUrls !== []) {
                    return [Arr::first($variationUrls)];
                }

                if ($primaryUrls !== []) {
                    return [Arr::first($primaryUrls)];
                }

                if (in_array($taskStatus, ['completed', 'success', 'finished', 'done'], true)) {
                    return [
                        'error'   => 'TASK_COMPLETED_NO_OUTPUT',
                        'status'  => 'failed',
                        'message' => __('PiAPI marked the task complete but returned no image URL.'),
                    ];
                }

                return null;
            }

            // Other HTTP errors (5xx, etc.) - return null to retry later
            return null;
        } catch (\Illuminate\Http\Client\ConnectionException $e) {
            // Connection errors are temporary, don't mark as failed
            return null;
        } catch (\Exception $e) {
            // Only log unexpected errors that aren't HTTP 400/404
            $message = $e->getMessage();
            if (strpos($message, '400') === false && strpos($message, '404') === false) {
                Log::warning('Midjourney API unexpected error', [
                    'task_id' => $taskId,
                    'error' => $message,
                ]);
            }
            return null;
        }
    }

    public static function downloadImageToStorage($url = null, $filename = null)
    {
        if (! $url) {
            return null;
        }

        $payload = RemoteImageDownloader::fetch($url);
        if ($payload) {
            $fileContent = $payload['binary'];

            // Dosya uzantısını belirleyin
            $extension = pathinfo($url, PATHINFO_EXTENSION);

            // Eğer dosya adı verilmemişse, bir dosya adı oluşturun
            if (! $filename) {
                $filename = uniqid('image_') . '.' . $extension;
            } else {
                $filename .= '.' . $extension;
            }

            $image_storage = Helper::settingTwo('ai_image_storage');

            if ($image_storage === 'r2') {
                Storage::disk('r2')->put($filename, $fileContent);

                return Storage::disk('r2')->url($filename);
            } elseif ($image_storage === 's3') {

                Storage::disk('s3')->put($filename, $fileContent);

                return Storage::disk('s3')->url($filename);
            }

            // save file on local storage or aws s3
            Storage::disk('thumbs')->put($filename, $fileContent);

            $dump = Storage::disk('public')->put($filename, $fileContent);

            if ($dump) {
                return '/uploads/' . $filename;
            }

            return 'error';
        }

        return null;
    }

    /**
     * @param  array<int, mixed>  $candidates
     * @return array<int, string>
     */
    private static function collectOutputUrls(array $candidates): array
    {
        $urls = [];

        foreach ($candidates as $candidate) {
            if (is_string($candidate) && trim($candidate) !== '') {
                $urls[] = trim($candidate);
            } elseif (is_array($candidate)) {
                foreach ($candidate as $item) {
                    if (is_string($item) && trim($item) !== '') {
                        $urls[] = trim($item);
                    } elseif (is_array($item)) {
                        $maybeUrl = $item['url'] ?? $item['image_url'] ?? null;
                        if (is_string($maybeUrl) && trim($maybeUrl) !== '') {
                            $urls[] = trim($maybeUrl);
                        }
                    }
                }
            }
        }

        return array_values(array_unique(array_filter($urls)));
    }
}

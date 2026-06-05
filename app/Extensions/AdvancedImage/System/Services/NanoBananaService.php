<?php

namespace App\Extensions\AdvancedImage\System\Services;

use App\Domains\Entity\Enums\EntityEnum;
use App\Extensions\AdvancedImage\System\Services\Traits\HasDownloadImage;
use App\Extensions\AdvancedImage\System\Services\Traits\HasNanoBanana;
use App\Extensions\AdvancedImage\System\Services\Traits\UseImage;
use App\Helpers\Classes\ApiHelper;
use App\Models\UserOpenai;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class NanoBananaService
{
    use HasDownloadImage;
    use HasNanoBanana;
    use UseImage;

    public string $tool;

    public Request $request;

    public function generate($isPro = false, $isNanoBanana2 = false): ?array
    {
        $entry = EntityEnum::NANO_BANANA_EDIT;

        if ($isNanoBanana2) {
            $entry = EntityEnum::NANO_BANANA_2_EDIT;
        } elseif ($isPro) {
            $entry = EntityEnum::NANO_BANANA_PRO_EDIT;
        }

        return match ($this->tool) {
            'edit_with_ai'                 => $this->edit_with_ai($entry),
            'reimagine'                    => $this->reimagine($entry),
            'remove_background'            => $this->remove_background($entry),
            'inpainting'                   => $this->inpainting($entry),
            'remove_text'                  => $this->remove_text($entry),
            'sketch_to_image'              => $this->sketch_to_image($entry),
            'replace_background'           => $this->replace_background($entry),
            'cleanup'                      => $this->cleanup($entry),
            'style_transfer'               => $this->style_transfer($entry),
            'image_relight'                => $this->image_relight($entry),
            default                        => [
                'status'  => 'error',
                'message' => 'Unable to process action.',
            ]
        };
    }

    /**
     images: [
               'https://betamagicai.liquid-themes.com/uploads/ordek.jpg',
     ]
     */
    public function sketch_to_image(EntityEnum $entity): array
    {
        try {
            $images = [];
            if ($this->request->hasFile('sketch_file')) {
                $images = self::createImageUrls([
                    $this->request->file('sketch_file'),
                ]);
            }

            $response = self::generateImage(
                prompt: 'Turn this sketch into a photorealistic image. Prompt: ' . $this->request->get('description'),
                entity: $entity,
                images: $images
            );

            return $this->responseArray($response);

        } catch (Exception $exception) {
            return [
                'status'  => 'error',
                'message' => $exception->getMessage() ?? 'Unable to process action.',
            ];
        }
    }

    public function edit_with_ai(EntityEnum $entity): array
    {
        $this->request->validate([
            'description' => 'required',
        ]);

        try {
            $response = self::generateImage(
                prompt: $this->request->get('description'),
                entity: $entity,
                images: self::createImageUrls([
                    $this->request->file('uploaded_image'),
                ])
            );

            return $this->responseArray($response);

        } catch (Exception $exception) {
            return [
                'status'  => 'error',
                'message' => $exception->getMessage() ?? 'Unable to process action.',
            ];
        }
    }

    public function remove_background(EntityEnum $entity): array
    {
        try {
            $response = self::generateImage(
                prompt: 'Remove the background, keeping only the main subject.',
                entity: $entity,
                images: self::createImageUrls([
                    $this->request->file('uploaded_image'),
                ])
            );

            return $this->responseArray($response);

        } catch (Exception $exception) {
            return [
                'status'  => 'error',
                'message' => $exception->getMessage() ?? 'Unable to process action.',
            ];
        }
    }

    public function cleanup(EntityEnum $entity): array
    {
        $this->request->validate([
            'description' => 'required',
        ]);

        try {
            $response = self::generateImage(
                prompt: $this->request->get('description'),
                entity: $entity,
                images: self::createImageUrls([
                    $this->request->file('uploaded_image'),
                ])
            );

            return $this->responseArray($response);

        } catch (Exception $exception) {
            return [
                'status'  => 'error',
                'message' => $exception->getMessage() ?? 'Unable to process action.',
            ];
        }
    }

    public function remove_text(EntityEnum $entity): array
    {
        try {
            $response = self::generateImage(
                prompt: 'Remove all visible text while preserving the image content.',
                entity: $entity,
                images: self::createImageUrls([
                    $this->request->file('uploaded_image'),
                ])
            );

            return $this->responseArray($response);

        } catch (Exception $exception) {
            return [
                'status'  => 'error',
                'message' => $exception->getMessage() ?? 'Unable to process action.',
            ];
        }
    }

    public function inpainting(EntityEnum $entity): array
    {
        try {
            $response = self::generateImage(
                prompt: $this->request->get('description') . ' Blend naturally with the rest of the image.',
                entity: $entity,
                images: self::createImageUrls([
                    $this->request->file('uploaded_image'),
                ])
            );

            return $this->responseArray($response);

        } catch (Exception $exception) {
            return [
                'status'  => 'error',
                'message' => $exception->getMessage() ?? 'Unable to process action.',
            ];
        }
    }

    public function replace_background(EntityEnum $entity): array
    {
        try {
            $response = self::generateImage(
                prompt: 'Replace the background with: ' . $this->request->get('description'),
                entity: $entity,
                images: self::createImageUrls([
                    $this->request->file('uploaded_image'),
                ])
            );

            return $this->responseArray($response);

        } catch (Exception $exception) {
            return [
                'status'  => 'error',
                'message' => $exception->getMessage() ?? 'Unable to process action.',
            ];
        }
    }

    public function reimagine(EntityEnum $entity): array
    {
        try {
            $response = self::generateImage(
                prompt: 'Reimagine this image as: ' . $this->request->get('description'),
                entity: $entity,
                images: self::createImageUrls([
                    $this->request->file('uploaded_image'),
                ])
            );

            return $this->responseArray($response);

        } catch (Exception $exception) {
            return [
                'status'  => 'error',
                'message' => $exception->getMessage() ?? 'Unable to process action.',
            ];
        }
    }

    public function style_transfer(EntityEnum $entity): array
    {
        $this->request->validate([
            'uploaded_image'   => 'required|image',
            'reference_image'  => 'required|image',
        ]);

        try {
            $response = self::generateImage(
                prompt: 'Apply the general visual style of: [image 1] to [image 2].' . $this->request->get('description'),
                entity: $entity,
                images: self::createImageUrls([
                    $this->request->file('uploaded_image'),
                    $this->request->file('reference_image'),
                ])
            );

            return $this->responseArray($response);

        } catch (Exception $exception) {
            return [
                'status'  => 'error',
                'message' => $action['message'] ?? 'Unable to process action.',
            ];
        }
    }

    public function image_relight(EntityEnum $entity): array
    {
        $this->request->validate([
            'uploaded_image' => 'required|image',
            'image_relight'  => 'required|image',
        ]);

        try {
            $response = self::generateImage(
                prompt: 'Adjust image lighting to: [image 1] to [image 2]. Prompt: ' . $this->request->get('description') . ' style: ' . $this->request->get('style'),
                entity: $entity,
                images: self::createImageUrls([
                    $this->request->file('uploaded_image'),
                    $this->request->file('image_relight'),
                ])
            );

            return $this->responseArray($response);

        } catch (Exception $exception) {
            return [
                'status'  => 'error',
                'message' => $exception->getMessage() ?? 'Unable to process action.',
            ];
        }
    }

    public function responseArray($response): array
    {
        $responseData = $response->json() ?? [];
        $taskId = $responseData['data']['taskId'] ?? $responseData['taskId'] ?? null;

        return [
            'task_id'     => $taskId,
            'photo'       => '',
            'status'      => 'success',
            'task_status' => 'IN_PROGRESS',
            'message'     => 'Task is processing.',
            'link'        => $taskId,
        ];
    }

    public function checkStatus(UserOpenai $task): UserOpenai
    {
        $taskId = $task['payload']['link'] ?? $task['payload']['task_id'] ?? null;

        if (! $taskId) {
            Log::warning('NanoBananaService: Task ID not found', [
                'task_id' => $task->id,
                'payload' => $task->payload ?? null,
            ]);
            return $task;
        }

        try {
            $endpoint = 'https://api.kie.ai/api/v1/jobs/recordInfo?taskId=' . urlencode($taskId);
            $apiKey = ApiHelper::setKieAIKey();

            $response = Http::withHeaders([
                'Authorization' => 'Bearer ' . $apiKey,
                'Accept'        => 'application/json',
            ])->timeout(300)->get($endpoint);

            $statusCode = $response->status();
            $responseData = $response->json() ?? [];

            if ($response->failed() || ! isset($responseData['code']) || $responseData['code'] !== 200) {
                Log::error('Kie.ai Nano Banana status check response', [
                    'taskId' => $taskId,
                    'task_id' => $task->id,
                    'http_status' => $statusCode,
                    'response_code' => $responseData['code'] ?? null,
                    'response_data' => $responseData,
                    'response_body' => $response->body(),
                ]);
            } else {
                Log::debug('Kie.ai Nano Banana status check response', [
                    'taskId' => $taskId,
                    'task_id' => $task->id,
                    'http_status' => $statusCode,
                    'response_code' => $responseData['code'] ?? null,
                    'state' => $responseData['data']['state'] ?? 'unknown',
                ]);
            }

            if ($response->failed()) {
                $errorMessage = $responseData['msg'] ?? $responseData['message'] ?? $responseData['error'] ?? __('API request failed');

                Log::error('Kie.ai Nano Banana status check HTTP error', [
                    'status_code' => $statusCode,
                    'taskId' => $taskId,
                    'task_id' => $task->id,
                    'response' => $responseData,
                    'error' => $errorMessage,
                ]);

                $payload = $task->payload ?? [];
                $payload['failMsg'] = $errorMessage;

                if ($statusCode === 404) {
                    $task->update([
                        'status' => 'FAILED',
                        'payload' => $payload,
                    ]);
                } elseif ($statusCode === 401 || $statusCode === 403) {
                    // Auth error might be temporary.
                } elseif ($statusCode >= 500) {
                    // Keep in progress for retry on server errors.
                } else {
                    $task->update([
                        'status' => 'FAILED',
                        'payload' => $payload,
                    ]);
                }

                return $task;
            }

            $responseCode = $responseData['code'] ?? null;
            if ($responseCode !== null && $responseCode !== 200) {
                $errorMessage = $responseData['msg'] ?? $responseData['message'] ?? $responseData['error'] ?? __('API returned error code');

                Log::error('Kie.ai Nano Banana status check API error', [
                    'api_code' => $responseCode,
                    'http_status' => $statusCode,
                    'taskId' => $taskId,
                    'task_id' => $task->id,
                    'response' => $responseData,
                    'error' => $errorMessage,
                ]);

                if ($responseCode >= 400 && $responseCode < 500) {
                    $payload = $task->payload ?? [];
                    $payload['failMsg'] = $errorMessage;
                    $payload['failCode'] = $responseCode;

                    $task->update([
                        'status' => 'FAILED',
                        'payload' => $payload,
                    ]);
                }

                return $task;
            }

            $data = $responseData['data'] ?? [];
            $state = $data['state'] ?? 'unknown';

            if ($state === 'success') {
                $imageUrl = null;

                $resultJson = $data['resultJson'] ?? null;
                if ($resultJson) {
                    if (is_string($resultJson)) {
                        $resultJson = json_decode($resultJson, true);
                    }

                    if (is_array($resultJson)) {
                        $imageUrl = $resultJson['resultUrls'][0]
                            ?? $resultJson['url']
                            ?? $resultJson['image_url']
                            ?? $resultJson['output']
                            ?? (is_array($resultJson['resultUrls'] ?? null) && ! empty($resultJson['resultUrls']) ? $resultJson['resultUrls'][0] : null)
                            ?? null;
                    }
                }

                if (! $imageUrl) {
                    $imageUrl = $data['resultUrls'][0]
                        ?? $data['url']
                        ?? $data['image_url']
                        ?? $data['output']
                        ?? (is_array($data['resultUrls'] ?? null) && ! empty($data['resultUrls']) ? $data['resultUrls'][0] : null)
                        ?? null;
                }

                if ($imageUrl) {
                    try {
                        $path = $this->downloadAndSaveImageFromUrl($imageUrl);

                        $task->update([
                            'title'   => $this->title($path),
                            'status'  => 'COMPLETED',
                            'output'  => $path,
                        ]);
                    } catch (Exception $e) {
                        Log::error('Kie.ai Nano Banana: Failed to download image', [
                            'taskId' => $taskId,
                            'task_id' => $task->id,
                            'imageUrl' => $imageUrl,
                            'error' => $e->getMessage(),
                            'trace' => $e->getTraceAsString(),
                        ]);

                        $payload = $task->payload ?? [];
                        $payload['failMsg'] = __('Failed to download generated image: ') . $e->getMessage();

                        $task->update([
                            'status' => 'FAILED',
                            'payload' => $payload,
                        ]);
                    }
                } else {
                    Log::error('Kie.ai Nano Banana: Image URL not found in success response', [
                        'taskId' => $taskId,
                        'task_id' => $task->id,
                        'resultJson' => $resultJson,
                        'data' => $data,
                        'full_response' => $responseData,
                    ]);

                    $payload = $task->payload ?? [];
                    $payload['failMsg'] = __('Image generation completed but no image URL was returned.');

                    $task->update([
                        'status' => 'FAILED',
                        'payload' => $payload,
                    ]);
                }
            } elseif (in_array($state, ['failed', 'fail', 'error', 'cancelled', 'canceled'], true)) {
                $errorMessage = $data['failMsg']
                    ?? $data['error']
                    ?? $data['message']
                    ?? $data['errorMessage']
                    ?? __('Task failed');

                Log::error('Kie.ai Nano Banana: Task in failed state', [
                    'taskId' => $taskId,
                    'task_id' => $task->id,
                    'state' => $state,
                    'failCode' => $data['failCode'] ?? null,
                    'failMsg' => $data['failMsg'] ?? null,
                    'error' => $errorMessage,
                    'data' => $data,
                ]);

                $payload = $task->payload ?? [];
                $payload['failMsg'] = $errorMessage;
                $payload['failCode'] = $data['failCode'] ?? null;

                $task->update([
                    'status' => 'FAILED',
                    'payload' => $payload,
                ]);
            } elseif (in_array($state, ['pending', 'processing', 'in_progress', 'queued'], true)) {
                // Still processing; keep existing status.
            } else {
                $createdAt = $task->created_at ?? now();
                $minutesSinceCreation = now()->diffInMinutes($createdAt);

                Log::warning('Kie.ai Nano Banana: Unknown task state', [
                    'taskId' => $taskId,
                    'task_id' => $task->id,
                    'state' => $state,
                    'data' => $data,
                    'minutes_since_creation' => $minutesSinceCreation,
                ]);

                if ($minutesSinceCreation > 10) {
                    Log::error('Kie.ai Nano Banana: Task in unknown state for too long, marking as failed', [
                        'taskId' => $taskId,
                        'task_id' => $task->id,
                        'state' => $state,
                        'minutes_since_creation' => $minutesSinceCreation,
                    ]);

                    $task->update([
                        'status' => 'FAILED',
                    ]);
                }
            }

            return $task;
        } catch (Exception $e) {
            Log::error('Kie.ai Nano Banana status check exception', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
                'taskId' => $taskId ?? null,
                'task_id' => $task->id,
            ]);

            $createdAt = $task->created_at ?? now();
            $minutesSinceCreation = now()->diffInMinutes($createdAt);

            if ($minutesSinceCreation > 15) {
                Log::error('Kie.ai Nano Banana: Task exception after extended time, marking as failed', [
                    'taskId' => $taskId ?? null,
                    'task_id' => $task->id,
                    'minutes_since_creation' => $minutesSinceCreation,
                    'error' => $e->getMessage(),
                ]);

                $task->update([
                    'status' => 'FAILED',
                ]);
            }

            return $task;
        }
    }

    public function setTool(string $tool): self
    {
        $this->tool = $tool;

        return $this;
    }

    public function setRequest(Request $request): NanoBananaService
    {
        $this->request = $request;

        return $this;
    }
}

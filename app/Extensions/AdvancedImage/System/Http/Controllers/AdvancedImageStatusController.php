<?php

namespace App\Extensions\AdvancedImage\System\Http\Controllers;

use App\Extensions\AdvancedImage\System\Services\AdvancedFreepikService;
use App\Extensions\AdvancedImage\System\Services\AdvancedNovitaService;
use App\Extensions\AdvancedImage\System\Services\FalAIService;
use App\Extensions\AdvancedImage\System\Services\NanoBananaService;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\UserOpenai;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Throwable;

class AdvancedImageStatusController extends Controller
{
    private const PENDING_STATUSES = ['CREATED', 'IN_PROGRESS', 'IN_QUEUE'];

    public function __construct(
        private readonly AdvancedNovitaService $novitaService,
        private readonly AdvancedFreepikService $freepikService,
        private readonly FalAIService $falaiService,
        private readonly NanoBananaService $nanoBananaService
    ) {}

    public function __invoke(int $id): JsonResponse
    {
        $task = UserOpenai::findOrFail($id);

        if ($this->shouldCheckStatus($task)) {
            $task = match (data_get($task->payload, 'model')) {
                'freepik'          => $this->freepikService->checkStatus($task),
                'novita'           => $this->novitaService->checkStatus($task),
                'flux-pro/kontext', 'flux-2-flex', 'flux-2-flex/edit', 'xai/grok-imagine-image', 'xai/grok-imagine-image/edit' => $this->falaiService->checkStatus($task),
                'nano-banana/edit', 'nano-banana-pro/edit', 'nano-banana-2/edit' => $this->nanoBananaService->checkStatus($task),
                default            => $task,
            };
        }

        // Preserve existing failure handling for async providers.
        if ($task->status === 'FAILED') {
            $this->restoreImageCreditsIfNeeded($task);
            $errorMessage = $this->extractErrorMessage($task);

            $response = [
                'message' => $errorMessage ?: __('Image generation failed. Please try again.'),
                'status'  => 'error',
                'type'    => 'error',
                'data'    => $task,
            ];

            if (Auth::check()) {
                $response['image_credits'] = (int) (Auth::user()->refresh()->image_credits ?? 0);
            }

            return response()->json($response, 400);
        }

        if ($task->output) {
            $task->output = $task->output_url;
        }

        $response = [
            'message' => __('Generated Successfully'),
            'status'  => 'success',
            'data'    => $task,
        ];

        if (Auth::check()) {
            $response['image_credits'] = (int) (Auth::user()->image_credits ?? 0);
        }

        return response()->json($response);
    }

    private function restoreImageCreditsIfNeeded(UserOpenai $task): void
    {
        if (! $task->user_id || $task->video_credits_restored_at !== null) {
            return;
        }

        if ($task->is_unlimited_model) {
            $task->forceFill(['video_credits_restored_at' => now()])->saveQuietly();

            return;
        }

        $amount = max(0, (int) ($task->model_credit_cost ?? 0));
        if ($amount <= 0) {
            return;
        }

        try {
            $user = User::find($task->user_id);
            if ($user) {
                $user->increment('image_credits', $amount);
                $task->forceFill(['video_credits_restored_at' => now()])->saveQuietly();
            }
        } catch (Throwable) {
            // Do not break status polling if refund fails.
        }
    }

    private function shouldCheckStatus(UserOpenai $task): bool
    {
        return in_array($task->status, self::PENDING_STATUSES, true);
    }

    private function extractErrorMessage(UserOpenai $task): ?string
    {
        $payload = $task->payload ?? [];

        $errorMessage = $payload['failMsg']
            ?? $payload['error']
            ?? $payload['message']
            ?? $payload['errorMessage']
            ?? null;

        if (is_array($errorMessage)) {
            $errorMessage = $errorMessage['message'] ?? $errorMessage['msg'] ?? null;
        }

        return is_string($errorMessage) && $errorMessage !== '' ? $errorMessage : null;
    }
}

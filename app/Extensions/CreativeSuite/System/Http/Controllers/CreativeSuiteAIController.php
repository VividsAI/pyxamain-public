<?php

namespace App\Extensions\CreativeSuite\System\Http\Controllers;

use App\Domains\Engine\Services\FalAIService;
use App\Domains\Entity\Enums\EntityEnum;
use App\Domains\Entity\Facades\Entity;
use App\Extensions\AdvancedImage\System\Services\NanoBananaService;
use App\Extensions\CreativeSuite\System\Http\Requests\CreativeSuiteAIRequest;
use App\Helpers\Classes\Helper;
use App\Helpers\Classes\RateLimiter\RateLimiter;
use App\Http\Controllers\Controller;
use App\Models\OpenAIGenerator;
use App\Models\Usage;
use App\Models\User;
use App\Models\UserOpenai;
use Exception;
use Throwable;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class CreativeSuiteAIController extends Controller
{
    private const PENDING_STATUSES = ['CREATED', 'IN_PROGRESS', 'IN_QUEUE'];

    private const NANO_BANANA_MODEL = 'nano-banana/edit';

    public function __construct(
        private readonly NanoBananaService $nanoBananaService,
    ) {}

    public function editor(CreativeSuiteAIRequest $request): JsonResponse
    {
        if (Helper::appIsDemo()) {
            $rateLimiter = new RateLimiter('creative_suite_demo_rate_limit', 1);
            $clientIp = Helper::getRequestIp();

            if (! $rateLimiter->attempt($clientIp)) {
                return $this->errorResponse(__('You have reached the daily limit of 1 request. Please try again tomorrow.'));
            }
        }

        $lockKey = $request->lock_key ?? 'cs-ai-' . now()->timestamp . '-' . Auth::id();

        if (! Cache::lock($lockKey, 10)->get()) {
            return response()->json(['message' => __('Another editing in progress. Please try again later.')], 409);
        }

        $entity = $this->getEntity();
        $driver = Entity::driver($entity)->inputImageCount(1)->calculateCredit();
        $creditPrep = $this->prepareImageCredits($entity);

        if ($creditPrep['error'] !== null) {
            Cache::lock($lockKey)->release();

            return response()->json([
                'status'  => 'error',
                'type'    => 'error',
                'message' => $creditPrep['error'],
            ], 403);
        }

        try {
            $prompt = $this->buildPrompt($request);

            if ($this->isNanoBananaModel($entity)) {
                $photoData = $this->handleNanoBanana($request);

                if (($photoData['status'] ?? null) === 'error') {
                    throw new Exception($photoData['message'] ?? __('Unable to process action.'));
                }

                $requestId = $photoData['task_id'] ?? '';
                $data = $this->createUserOpenai($request, $requestId, $entity, $creditPrep, $photoData['link'] ?? $requestId);
            } else {
                $requestId = FalAIService::generateKontext(
                    $prompt,
                    $entity,
                    [$request->file('uploaded_image')]
                );

                $data = $this->createUserOpenai($request, $requestId, $entity, $creditPrep);
            }

            $userOpenai = UserOpenai::query()->create($data);

            Usage::getSingle()->updateImageCounts($driver->calculate());

            Cache::lock($lockKey)->release();

            $response = [
                'message' => __('Generated Successfully'),
                'status'  => 'success',
                'data'    => array_merge($data, [
                    'id'      => $userOpenai->getKey(),
                    'output'  => $userOpenai->output_url,
                    'lockKey' => $lockKey,
                ]),
            ];

            if (Auth::check()) {
                $response['image_credits'] = (int) (Auth::user()->refresh()->image_credits ?? 0);
            }

            return response()->json($response);
        } catch (Exception $e) {
            Cache::lock($lockKey)->release();
            $this->refundImageCredits($creditPrep);

            return $this->errorResponse($e->getMessage());
        }
    }

    public function status(int $id): JsonResponse
    {
        $task = UserOpenai::findOrFail($id);

        if (in_array($task->status, self::PENDING_STATUSES, true)) {
            $model = data_get($task->payload, 'model', $task->model);

            if ($model === self::NANO_BANANA_MODEL) {
                $task = $this->nanoBananaService->checkStatus($task);
            } else {
                $entity = EntityEnum::fromSlug($model) ?? $this->getEntity();
                $result = FalAIService::check($task->request_id, $entity);

                if ($result && isset($result['image']['url'])) {
                    $path = $this->downloadAndStore($result['image']['url']);

                    if ($path) {
                        $task->update([
                            'status' => 'COMPLETED',
                            'output' => $path,
                        ]);
                    }
                } elseif ($result && isset($result['status']) && $result['status'] === 'FAILED') {
                    $task->update(['status' => 'FAILED']);
                }
            }
        }

        if ($task->status === 'FAILED') {
            $this->restoreImageCreditsIfNeeded($task);

            $payload = $task->payload ?? [];
            $errorMessage = $payload['failMsg']
                ?? $payload['error']
                ?? $payload['message']
                ?? __('Image generation failed. Please try again.');

            return response()->json([
                'message' => is_string($errorMessage) ? $errorMessage : __('Image generation failed. Please try again.'),
                'status'  => 'error',
                'type'    => 'error',
                'data'    => $task,
            ], 400);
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

    private function getEntity(?string $model = null): EntityEnum
    {
        $model ??= request('ai_model') ?: setting('creative_suite_ai_model', 'flux-pro/kontext');

        if ($model === self::NANO_BANANA_MODEL) {
            return EntityEnum::NANO_BANANA_EDIT;
        }

        try {
            return EntityEnum::fromSlug($model);
        } catch (Exception) {
            return EntityEnum::FLUX_PRO_KONTEXT;
        }
    }

    private function isNanoBananaModel(EntityEnum $entity): bool
    {
        return $entity === EntityEnum::NANO_BANANA_EDIT;
    }

    private function handleNanoBanana(CreativeSuiteAIRequest $request): array
    {
        if ($request->validated('selected_tool') === 'reimagine' && ! $request->filled('description')) {
            $request->merge(['description' => $this->buildPrompt($request)]);
        }

        $response = $this->nanoBananaService
            ->setTool($request->validated('selected_tool'))
            ->setRequest($request)
            ->generate();

        if (($response['status'] ?? null) === 'error') {
            return [
                'status'  => 'error',
                'message' => $response['message'] ?? __('Unable to process action.'),
            ];
        }

        return [
            'task_id' => $response['task_id'] ?? '',
            'link'    => $response['link'] ?? ($response['task_id'] ?? ''),
        ];
    }

    private function buildPrompt(CreativeSuiteAIRequest $request): string
    {
        $description = $request->validated('description', '');

        return match ($request->validated('selected_tool')) {
            'edit_with_ai'      => $description,
            'reimagine'         => 'Reimagine this image with a fresh creative interpretation. Keep the core subject but transform the style, mood, and artistic direction into something new and visually striking.',
            'remove_background' => 'Remove the background, keeping only the main subject. Transparent.',
        };
    }

    /**
     * @return array{cost: int, is_unlimited: bool, error: string|null}
     */
    private function prepareImageCredits(EntityEnum $entity): array
    {
        if (! Auth::check()) {
            return ['cost' => 0, 'is_unlimited' => false, 'error' => null];
        }

        $driver = Entity::driver($entity)->forUser(Auth::user());
        $isUnlimited = $driver->isUnlimitedCredit();
        $costPerImage = (int) ($driver->getCredit()['credit'] ?? 0);

        if ($isUnlimited) {
            return ['cost' => $costPerImage, 'is_unlimited' => true, 'error' => null];
        }

        if ($costPerImage <= 0) {
            return [
                'cost'         => 0,
                'is_unlimited' => false,
                'error'        => __('You have no credits left. Please consider upgrading your plan.'),
            ];
        }

        if ((int) Auth::user()->image_credits < $costPerImage) {
            return [
                'cost'         => $costPerImage,
                'is_unlimited' => false,
                'error'        => __('You do not have enough image credits for the selected model.'),
            ];
        }

        Auth::user()->decrement('image_credits', $costPerImage);

        return ['cost' => $costPerImage, 'is_unlimited' => false, 'error' => null];
    }

    /**
     * @param  array{cost: int, is_unlimited: bool, error: string|null}  $creditPrep
     */
    private function refundImageCredits(array $creditPrep): void
    {
        if (! Auth::check() || ($creditPrep['is_unlimited'] ?? false)) {
            return;
        }

        $amount = max(0, (int) ($creditPrep['cost'] ?? 0));
        if ($amount > 0) {
            Auth::user()->increment('image_credits', $amount);
        }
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

    /**
     * @param  array{cost: int, is_unlimited: bool, error: string|null}  $creditPrep
     */
    private function createUserOpenai(CreativeSuiteAIRequest $request, string $requestId, EntityEnum $entity, array $creditPrep, ?string $taskLink = null): array
    {
        $openai = OpenAIGenerator::query()->where('slug', 'ai_image_generator')->firstOrFail();

        $payload = [
            'taskId' => $requestId,
            'tool'   => $request->validated('selected_tool'),
            'model'  => $entity->value,
        ];

        if ($taskLink) {
            $payload['link'] = $taskLink;
        }

        return [
            'request_id'        => $requestId,
            'team_id'           => Auth::user()?->teamId(),
            'title'             => Str::limit($request->validated('description'), 20) ?: __('Creative Suite AI'),
            'slug'              => Str::random(7) . Str::slug(Auth::user()?->fullName()) . '-workbook',
            'user_id'           => Auth::id(),
            'openai_id'         => $openai->getKey(),
            'input'             => $request->validated('description') ?? 'Unknown',
            'response'          => 'CD',
            'output'            => '',
            'hash'              => Str::random(256),
            'credits'           => 1,
            'words'             => 0,
            'storage'           => 'public',
            'payload'           => $payload,
            'status'              => 'IN_PROGRESS',
            'model'               => $entity->value,
            'engine'              => $entity->engine()?->value,
            'model_credit_cost'   => (int) ($creditPrep['cost'] ?? 0),
            'is_unlimited_model'  => (bool) ($creditPrep['is_unlimited'] ?? false),
        ];
    }

    private function downloadAndStore(string $url): ?string
    {
        $response = Http::get($url);

        if (! $response->successful()) {
            return null;
        }

        $extension = pathinfo(parse_url($url, PHP_URL_PATH), PATHINFO_EXTENSION) ?: 'png';
        $fileName = Str::uuid() . '.' . $extension;
        $path = 'creative-suite/' . $fileName;

        Storage::disk('uploads')->put($path, $response->body());

        return '/uploads/' . $path;
    }

    private function errorResponse(string $message): JsonResponse
    {
        return response()->json([
            'status'  => 'error',
            'type'    => 'error',
            'message' => $message,
        ]);
    }
}

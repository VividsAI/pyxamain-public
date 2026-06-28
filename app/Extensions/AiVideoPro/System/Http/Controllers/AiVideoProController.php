<?php

namespace App\Extensions\AiVideoPro\System\Http\Controllers;

use App\Domains\Engine\Services\FalAIService;
use App\Domains\Entity\Enums\EntityEnum;
use App\Domains\Entity\Facades\Entity;
use App\Extensions\AiVideoPro\System\Http\Requests\StoreAiVideoProRequest;
use App\Extensions\AiVideoPro\System\Models\UserFall;
use App\Extensions\AiVideoPro\System\Support\GeminiOmniAudioVoices;
use App\Extensions\AiVideoPro\System\Support\VideoGenerationUserMessages;
use App\Extensions\AiVideoPro\System\Services\KieAIService;
use App\Extensions\AiVideoPro\System\Services\PiAPIService;
use App\Extensions\AiVideoPro\System\Services\ModelConfigurationService;
use App\Extensions\AiVideoPro\System\Services\FalService;
use App\Extensions\AiVideoPro\System\Services\LumaLabsService;
use App\Helpers\Classes\ApiHelper;
use App\Helpers\Classes\Helper;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Packages\FalAI\FalAIService as PackageFalAIService;
use App\Support\PlanPerModelCreditMaps;
use Carbon\Carbon;
use Exception;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class AiVideoProController extends Controller
{
    private const UPLOAD_DISK = 'r2';

    private const RANDOM_STRING_LENGTH = 12;

    /**
     * Extra video pool credits debited when Luma Labs “AI audio” is enabled (add-audio step).
     * Change this value to adjust pricing site-wide.
     */
    private const LUMA_LABS_AI_AUDIO_EXTRA_VIDEO_CREDITS = 30;

    /**
     * When `assets.video` still equals the pre–add-audio URL, only treat the job as done if we
     * have seen a queued/dreaming phase after add-audio (mux), or after this fallback wait (in case
     * Luma muxes in place without exposing those states).
     */
    private const LUMA_LABS_AUDIO_SAME_URL_MAX_WAIT_SECONDS = 900;

    private PackageFalAIService $falAIService;

    public function __construct()
    {
        $this->falAIService = new PackageFalAIService(ApiHelper::setFalAIKey());
    }

    public static function lumaLabsAudioExtraVideoCredits(): int
    {
        return self::LUMA_LABS_AI_AUDIO_EXTRA_VIDEO_CREDITS;
    }

    /**
     * Display a listing of the resource.
     */
    public function index(Request $request): View
    {
        // Get per page from request, validate and set default
        $perPageOptions = [10, 20, 30, 50, 100];
        $perPage = $request->input('per_page', 10);
        $perPage = in_array((int)$perPage, $perPageOptions, true) ? (int)$perPage : 24;
        
        $list = UserFall::query()
            ->where('user_id', auth()->user()->id)
            ->orderBy('created_at', 'desc')
            ->paginate($perPage)
            ->withPath(route('dashboard.user.ai-video-pro.index'))
            ->appends($request->only('per_page'));

        // Collect entries that are still in progress so the frontend will poll their status.
        // Include legacy Synthesia statuses plus new ones from Kie.ai and PiAPI (pending/processing).
        $inProgress = $list->getCollection()
            ->filter(function ($entry) {
                $status = strtolower($entry->status ?? '');

                return in_array($status, [
                    'in_queue',
                    'queued',
                    'pending',
                    'processing',
                ], true);
            })
            ->pluck('id')
            ->toArray();

        $models = ModelConfigurationService::getConfig();

        // Build video model metadata (drivers, credits, logos, feature sub-options)
        [
            'uniqueVideoDrivers' => $uniqueVideoDrivers,
            'userVideoCredits'   => $userVideoCredits,
            'modelCreditsMap'    => $modelCreditsMap,
            'modelUnlimitedMap'  => $modelUnlimitedMap,
            'modelLogos'         => $modelLogos,
            'featureSubOptions'  => $featureSubOptions,
        ] = $this->buildVideoModelMetadata($models);

        $lumaLabsAudioExtraCredits = self::LUMA_LABS_AI_AUDIO_EXTRA_VIDEO_CREDITS;
        $geminiOmniAudioVoices = GeminiOmniAudioVoices::all();

        return view('ai-video-pro::index', compact([
            'list',
            'inProgress',
            'models',
            'uniqueVideoDrivers',
            'userVideoCredits',
            'modelCreditsMap',
            'modelUnlimitedMap',
            'modelLogos',
            'featureSubOptions',
            'lumaLabsAudioExtraCredits',
            'geminiOmniAudioVoices',
        ]));
    }

    public function delete(string $id): RedirectResponse
    {
        if (Helper::appIsDemo()) {
            return back()->with(['message' => 'This feature is disabled in demo mode.', 'type' => 'error']);
        }

        $model = UserFall::query()
            ->where('id', $id)
            ->where('user_id', auth()->id())
            ->firstOrFail();

        $model->delete();

        return back()->with(['message' => 'Deleted Successfully.', 'type' => 'success']);
    }

    /**
     * Build video model metadata needed for the Ai Video Pro index view:
     * - unique drivers and their credits
     * - per-entity credit/unlimited maps
     * - model logos
     * - feature sub-options (duration / resolution / aspect)
     */
    private function buildVideoModelMetadata(array $models): array
    {
        // Collect all unique video EntityEnum values from models config
        $videoEntityEnums = collect();
        foreach ($models as $model) {
            if (! isset($model['subModels'])) {
                continue;
            }

            foreach ($model['subModels'] as $subModel) {
                if (! isset($subModel['features'])) {
                    continue;
                }

                foreach ($subModel['features'] as $featureKey => $feature) {
                    try {
                        $entityEnum = EntityEnum::tryFrom($featureKey) ?? EntityEnum::fromSlug($featureKey);
                        if ($entityEnum) {
                            $videoEntityEnums->push($entityEnum);
                        }
                    } catch (\Exception $e) {
                        // Skip invalid EntityEnum values
                    }
                }
            }
        }

        // For Sora: credit by duration only (no size mapping)
        $videoEntityEnums->push(EntityEnum::SORA_2_10S);
        $videoEntityEnums->push(EntityEnum::SORA_2_15S);
        $videoEntityEnums->push(EntityEnum::SORA_2_PRO_10S);
        $videoEntityEnums->push(EntityEnum::SORA_2_PRO_15S);
        $videoEntityEnums->push(EntityEnum::SORA_2_PRO_STORYBOARD_10S);
        $videoEntityEnums->push(EntityEnum::SORA_2_PRO_STORYBOARD_15S);
        $videoEntityEnums->push(EntityEnum::SORA_2_PRO_STORYBOARD_25S);

        // For Fal Sora 2: add all granular entities (duration × resolution) so credits show per sub‑model
        $videoEntityEnums->push(EntityEnum::FAL_SORA2_I2V_720_4S);
        $videoEntityEnums->push(EntityEnum::FAL_SORA2_I2V_720_8S);
        $videoEntityEnums->push(EntityEnum::FAL_SORA2_I2V_720_12S);
        $videoEntityEnums->push(EntityEnum::FAL_SORA2_TTV_720_4S);
        $videoEntityEnums->push(EntityEnum::FAL_SORA2_TTV_720_8S);
        $videoEntityEnums->push(EntityEnum::FAL_SORA2_TTV_720_12S);
        $videoEntityEnums->push(EntityEnum::FAL_SORA2_PRO_I2V_720_4S);
        $videoEntityEnums->push(EntityEnum::FAL_SORA2_PRO_I2V_720_8S);
        $videoEntityEnums->push(EntityEnum::FAL_SORA2_PRO_I2V_720_12S);
        $videoEntityEnums->push(EntityEnum::FAL_SORA2_PRO_I2V_1080_4S);
        $videoEntityEnums->push(EntityEnum::FAL_SORA2_PRO_I2V_1080_8S);
        $videoEntityEnums->push(EntityEnum::FAL_SORA2_PRO_I2V_1080_12S);
        $videoEntityEnums->push(EntityEnum::FAL_SORA2_PRO_TTV_720_4S);
        $videoEntityEnums->push(EntityEnum::FAL_SORA2_PRO_TTV_720_8S);
        $videoEntityEnums->push(EntityEnum::FAL_SORA2_PRO_TTV_720_12S);
        $videoEntityEnums->push(EntityEnum::FAL_SORA2_PRO_TTV_1080_4S);
        $videoEntityEnums->push(EntityEnum::FAL_SORA2_PRO_TTV_1080_8S);
        $videoEntityEnums->push(EntityEnum::FAL_SORA2_PRO_TTV_1080_12S);

        // For VEO 3.1: add parent entities only (3 models for credits, no aspect-ratio mapping)
        $videoEntityEnums->push(EntityEnum::VEO_3_1_TEXT_TO_VIDEO_FAST);
        $videoEntityEnums->push(EntityEnum::VEO_3_1_IMAGE_TO_VIDEO_FAST);
        $videoEntityEnums->push(EntityEnum::VEO_3_1_TEXT_TO_VIDEO_QUALITY);
        $videoEntityEnums->push(EntityEnum::VEO_3_1_IMAGE_TO_VIDEO_QUALITY);
        $videoEntityEnums->push(EntityEnum::VEO_3_1_REFERENCE_TO_VIDEO_FAST);

        // For Luma: add duration-only entities (5s, 10s – no aspect-ratio mapping)
        $videoEntityEnums->push(EntityEnum::LUMA_DREAM_MACHINE_5S);
        $videoEntityEnums->push(EntityEnum::LUMA_DREAM_MACHINE_10S);

        // Luma Labs Ray-2 and Ray-Flash-2: model × resolution × duration
        foreach ([
            EntityEnum::LUMA_RAY2_540P_5S, EntityEnum::LUMA_RAY2_540P_9S,
            EntityEnum::LUMA_RAY2_720P_5S, EntityEnum::LUMA_RAY2_720P_9S,
            EntityEnum::LUMA_RAY2_1080P_5S, EntityEnum::LUMA_RAY2_1080P_9S,
            EntityEnum::LUMA_RAY2_4K_5S, EntityEnum::LUMA_RAY2_4K_9S,
            EntityEnum::LUMA_RAY_FLASH2_540P_5S, EntityEnum::LUMA_RAY_FLASH2_540P_9S,
            EntityEnum::LUMA_RAY_FLASH2_720P_5S, EntityEnum::LUMA_RAY_FLASH2_720P_9S,
            EntityEnum::LUMA_RAY_FLASH2_1080P_5S, EntityEnum::LUMA_RAY_FLASH2_1080P_9S,
            EntityEnum::LUMA_RAY_FLASH2_4K_5S, EntityEnum::LUMA_RAY_FLASH2_4K_9S,
        ] as $e) {
            $videoEntityEnums->push($e);
        }

        // For Kling: add duration+mode entities only (no aspect-ratio mapping)
        $videoEntityEnums->push(EntityEnum::KLING_2_5_TURBO_PRO_TTV_5S_STD);
        $videoEntityEnums->push(EntityEnum::KLING_2_5_TURBO_PRO_TTV_5S_PRO);
        $videoEntityEnums->push(EntityEnum::KLING_2_5_TURBO_PRO_TTV_10S_STD);
        $videoEntityEnums->push(EntityEnum::KLING_2_5_TURBO_PRO_TTV_10S_PRO);
        $videoEntityEnums->push(EntityEnum::KLING_2_5_TURBO_PRO_ITV_5S_STD);
        $videoEntityEnums->push(EntityEnum::KLING_2_5_TURBO_PRO_ITV_5S_PRO);
        $videoEntityEnums->push(EntityEnum::KLING_2_5_TURBO_PRO_ITV_10S_STD);
        $videoEntityEnums->push(EntityEnum::KLING_2_5_TURBO_PRO_ITV_10S_PRO);

        // For Wan 2.6 TTV: add granular entities (duration × resolution)
        foreach ([5, 10, 15] as $seconds) {
            foreach (['720p', '1080p'] as $resolution) {
                $granular = ModelConfigurationService::getWanGranularEntity($seconds, $resolution);
                if ($granular) {
                    $videoEntityEnums->push($granular);
                }
            }
        }

        // For Wan 2.6 I2V: add granular entities (duration × resolution)
        foreach ([5, 10, 15] as $seconds) {
            foreach (['720p', '1080p'] as $resolution) {
                $granular = ModelConfigurationService::getWanI2VGranularEntity($seconds, $resolution);
                if ($granular) {
                    $videoEntityEnums->push($granular);
                }
            }
        }

        // For Wan 2.6 V2V: add granular entities (duration × resolution; V2V supports 5s and 10s only)
        foreach ([5, 10] as $seconds) {
            foreach (['720p', '1080p'] as $resolution) {
                $granular = ModelConfigurationService::getWanV2VGranularEntity($seconds, $resolution);
                if ($granular) {
                    $videoEntityEnums->push($granular);
                }
            }
        }

        // For Gemini Omni Video: duration × resolution granular entities
        foreach ([4, 6, 8, 10] as $seconds) {
            foreach (['720p', '1080p', '4k'] as $resolution) {
                $granular = ModelConfigurationService::getGeminiOmniVideoGranularEntity($seconds, $resolution);
                if ($granular) {
                    $videoEntityEnums->push($granular);
                }
            }
        }

        // For Infinitalk From Audio: add granular entities (480p, 720p)
        foreach (['480p', '720p'] as $resolution) {
            $granular = ModelConfigurationService::getInfinitalkGranularEntity($resolution);
            if ($granular) {
                $videoEntityEnums->push($granular);
            }
        }

        // For Runway: add TTV and I2V duration+resolution entities (10s 1080p not supported by API)
        $videoEntityEnums->push(
            EntityEnum::RUNWAY_TTV_5S_720P,
            EntityEnum::RUNWAY_TTV_5S_1080P,
            EntityEnum::RUNWAY_TTV_10S_720P,
            EntityEnum::RUNWAY_ITV_5S_720P,
            EntityEnum::RUNWAY_ITV_5S_1080P,
            EntityEnum::RUNWAY_ITV_10S_720P,
        );

        // For HappyHorse: resolution-only entities (credits per second)
        $videoEntityEnums->push(
            EntityEnum::HAPPYHORSE_TEXT_TO_VIDEO_720P,
            EntityEnum::HAPPYHORSE_TEXT_TO_VIDEO_1080P,
            EntityEnum::HAPPYHORSE_IMAGE_TO_VIDEO_720P,
            EntityEnum::HAPPYHORSE_IMAGE_TO_VIDEO_1080P,
            EntityEnum::HAPPYHORSE_REFERENCE_TO_VIDEO_720P,
            EntityEnum::HAPPYHORSE_REFERENCE_TO_VIDEO_1080P,
            EntityEnum::HAPPYHORSE_VIDEO_EDIT_720P,
            EntityEnum::HAPPYHORSE_VIDEO_EDIT_1080P,
            EntityEnum::WAN_2_7_TEXT_TO_VIDEO_720P,
            EntityEnum::WAN_2_7_TEXT_TO_VIDEO_1080P,
            EntityEnum::WAN_2_7_IMAGE_TO_VIDEO_720P,
            EntityEnum::WAN_2_7_IMAGE_TO_VIDEO_1080P,
            EntityEnum::WAN_2_7_R2V_720P,
            EntityEnum::WAN_2_7_R2V_1080P,
            EntityEnum::WAN_2_7_VIDEO_EDIT_720P,
            EntityEnum::WAN_2_7_VIDEO_EDIT_1080P,
        );

        // For Kling AI Avatar: add both Standard and Pro
        foreach ([EntityEnum::KLING_AI_AVATAR_STANDARD, EntityEnum::KLING_AI_AVATAR_PRO] as $entity) {
            $videoEntityEnums->push($entity);
        }

        // For Kling 2.6 Motion Control: add granular (character_orientation × mode)
        foreach (['image', 'video'] as $orientation) {
            foreach (['720p', '1080p'] as $mode) {
                $granular = ModelConfigurationService::getKlingMotionControlGranularEntity($orientation, $mode);
                if ($granular) {
                    $videoEntityEnums->push($granular);
                }
            }
        }

        // Midjourney API Image to Video (single model)
        $videoEntityEnums->push(EntityEnum::MJ_API_IMAGE_TO_VIDEO);

        // Bytedance V1 Pro Image to Video: add granular entities (duration × resolution)
        foreach ([5, 10] as $seconds) {
            foreach (['480p', '720p', '1080p'] as $resolution) {
                $granular = ModelConfigurationService::getBytedanceV1ProGranularEntity($seconds, $resolution);
                if ($granular) {
                    $videoEntityEnums->push($granular);
                }
            }
        }

        // Bytedance V1 Pro Text to Video: add duration+resolution entities (no aspect in credit key)
        $videoEntityEnums->push(
            EntityEnum::BYTEDANCE_V1_PRO_TTV_5S_480P,
            EntityEnum::BYTEDANCE_V1_PRO_TTV_5S_720P,
            EntityEnum::BYTEDANCE_V1_PRO_TTV_5S_1080P,
            EntityEnum::BYTEDANCE_V1_PRO_TTV_10S_480P,
            EntityEnum::BYTEDANCE_V1_PRO_TTV_10S_720P,
            EntityEnum::BYTEDANCE_V1_PRO_TTV_10S_1080P,
        );

        // Bytedance V1 Pro Fast Image to Video: add granular entities (duration × resolution)
        foreach ([5, 10] as $seconds) {
            foreach (['480p', '720p', '1080p'] as $resolution) {
                $granular = ModelConfigurationService::getBytedanceV1ProFastGranularEntity($seconds, $resolution);
                if ($granular) {
                    $videoEntityEnums->push($granular);
                }
            }
        }

        // Bytedance V1 Lite Image to Video: add granular entities (duration × resolution)
        foreach ([5, 10] as $seconds) {
            foreach (['480p', '720p', '1080p'] as $resolution) {
                $granular = ModelConfigurationService::getBytedanceV1LiteGranularEntity($seconds, $resolution);
                if ($granular) {
                    $videoEntityEnums->push($granular);
                }
            }
        }

        // Bytedance V1 Lite Text to Video: add duration+resolution entities (no aspect in credit key)
        $videoEntityEnums->push(
            EntityEnum::BYTEDANCE_V1_LITE_TTV_5S_480P,
            EntityEnum::BYTEDANCE_V1_LITE_TTV_5S_720P,
            EntityEnum::BYTEDANCE_V1_LITE_TTV_5S_1080P,
            EntityEnum::BYTEDANCE_V1_LITE_TTV_10S_480P,
            EntityEnum::BYTEDANCE_V1_LITE_TTV_10S_720P,
            EntityEnum::BYTEDANCE_V1_LITE_TTV_10S_1080P,
        );

        // Get unique drivers for video models
        $uniqueVideoDrivers = collect();
        foreach ($videoEntityEnums->unique() as $entityEnum) {
            try {
                $driver = Entity::driver($entityEnum)->forUser(auth()->user());
                $uniqueVideoDrivers->push([
                    'entityEnum' => $entityEnum,
                    'driver'     => $driver,
                    'key'        => $entityEnum->value, // Use value, not slug, to match selectedFeature
                ]);
            } catch (\Exception $e) {
                // Skip if driver doesn't exist
            }
        }

        // Get user's video credits
        $userVideoCredits = auth()->user()->video_credits ?? 0;

        // Get model credits from user's entity_credits
        $modelCreditsMap   = [];
        $modelUnlimitedMap = [];
        $defaultVideoCredits = PlanPerModelCreditMaps::videoModelCredits()['fal_ai'] ?? [];

        foreach ($uniqueVideoDrivers as $driverInfo) {
            try {
                $entityEnum = $driverInfo['entityEnum'];
                $driver     = $driverInfo['driver'];
                $credit     = $driver->getCredit();

                // Get credit value (already an integer from entity_credits)
                $creditValue = (int) ($credit['credit'] ?? 0);
                if ($creditValue === 0 && isset($defaultVideoCredits[$entityEnum->value])) {
                    $creditValue = (int) $defaultVideoCredits[$entityEnum->value];
                }
                $isUnlimited = $credit['isUnlimited'] ?? false;

                $modelCreditsMap[$entityEnum->value]   = $creditValue;
                $modelUnlimitedMap[$entityEnum->value] = $isUnlimited;
            } catch (\Exception $e) {
                // Skip if error
                continue;
            }
        }

        // Local platform logos: PNG or SVG in public/themes/default/assets/img/ai-video-models/
        // Prefer .png if present (e.g. from download-logos.sh), else use .svg placeholders.
        $logoDir   = public_path('themes/default/assets/img/ai-video-models');
        $modelLogos = [];
        foreach (array_keys($models) as $key) {
            $png = $logoDir . DIRECTORY_SEPARATOR . $key . '.png';
            $svg = $logoDir . DIRECTORY_SEPARATOR . $key . '.svg';
            $ext = is_file($png) ? 'png' : (is_file($svg) ? 'svg' : null);
            if ($ext !== null) {
                $modelLogos[$key] = asset('themes/default/assets/img/ai-video-models/' . $key . '.' . $ext);
            }
        }
        // Reuse Kling logo for Kling 3 Video (config key is kling-3-video; file is kling.png/svg)
        if (! isset($modelLogos['kling-3-video'])) {
            $klingPng = $logoDir . DIRECTORY_SEPARATOR . 'kling.png';
            $klingSvg = $logoDir . DIRECTORY_SEPARATOR . 'kling.svg';
            $klingExt = is_file($klingPng) ? 'png' : (is_file($klingSvg) ? 'svg' : null);
            if ($klingExt !== null) {
                $modelLogos['kling-3-video'] = asset('themes/default/assets/img/ai-video-models/kling.' . $klingExt);
            }
        }
        // Reuse Luma Dream Machine logo for Luma Labs (config key is luma-labs; file is luma-dream-machine.png/svg)
        if (! isset($modelLogos['luma-labs'])) {
            $lumaPng = $logoDir . DIRECTORY_SEPARATOR . 'luma-dream-machine.png';
            $lumaSvg = $logoDir . DIRECTORY_SEPARATOR . 'luma-dream-machine.svg';
            $lumaExt = is_file($lumaPng) ? 'png' : (is_file($lumaSvg) ? 'svg' : null);
            if ($lumaExt !== null) {
                $modelLogos['luma-labs'] = asset('themes/default/assets/img/ai-video-models/luma-dream-machine.' . $lumaExt);
            }
        }
        // Reuse Sora logo for Fal Sora / Sora 2 (config key is fal-sora; file is sora.png/svg)
        if (! isset($modelLogos['fal-sora'])) {
            $soraPng = $logoDir . DIRECTORY_SEPARATOR . 'sora.png';
            $soraSvg = $logoDir . DIRECTORY_SEPARATOR . 'sora.svg';
            $soraExt = is_file($soraPng) ? 'png' : (is_file($soraSvg) ? 'svg' : null);
            if ($soraExt !== null) {
                $modelLogos['fal-sora'] = asset('themes/default/assets/img/ai-video-models/sora.' . $soraExt);
            }
        }
        if (! isset($modelLogos['wan-2-7'])) {
            $wanPng = $logoDir . DIRECTORY_SEPARATOR . 'wan.png';
            $wanSvg = $logoDir . DIRECTORY_SEPARATOR . 'wan.svg';
            $wanExt = is_file($wanPng) ? 'png' : (is_file($wanSvg) ? 'svg' : null);
            if ($wanExt !== null) {
                $modelLogos['wan-2-7'] = asset('themes/default/assets/img/ai-video-models/wan.' . $wanExt);
            }
        }
        if (! isset($modelLogos['gemini-omni'])) {
            foreach (['gemini-omni', 'veo', 'gemini'] as $logoKey) {
                $png = $logoDir . DIRECTORY_SEPARATOR . $logoKey . '.png';
                $svg = $logoDir . DIRECTORY_SEPARATOR . $logoKey . '.svg';
                $ext = is_file($png) ? 'png' : (is_file($svg) ? 'svg' : null);
                if ($ext !== null) {
                    $modelLogos['gemini-omni'] = asset('themes/default/assets/img/ai-video-models/' . $logoKey . '.' . $ext);
                    break;
                }
            }
        }

        // Per-feature sub-options (duration, resolution, aspect ratio) for Select Feature picker
        $featureSubOptions = ModelConfigurationService::getFeatureSubOptions($models);

        return [
            'uniqueVideoDrivers' => $uniqueVideoDrivers,
            'userVideoCredits'   => $userVideoCredits,
            'modelCreditsMap'    => $modelCreditsMap,
            'modelUnlimitedMap'  => $modelUnlimitedMap,
            'modelLogos'         => $modelLogos,
            'featureSubOptions'  => $featureSubOptions,
        ];
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreAiVideoProRequest $request): RedirectResponse
    {
        if (Helper::appIsDemo()) {
            return $this->errorResponse(__('This feature is disabled in demo mode.'));
        }

        $validated = $request->validated();

        KieAIService::prepareLongRunningRequest();

        // Kling AI Avatar Pro uses "audio_url*" / "image_url*"; normalize to "audio_url" / "image_url" for controller/handlers
        if (($validated['action'] ?? '') === 'kling-ai-avatar') {
            $audioFile = $validated['audio_url'] ?? $validated['audio_url*'] ?? $request->file('audio_url*') ?? $request->file('audio_url');
            if ($audioFile instanceof UploadedFile) {
                $validated['audio_url'] = $audioFile;
            }
            $imageFile = $validated['image_url'] ?? $validated['image_url*'] ?? $request->file('image_url*') ?? $request->file('image_url');
            if ($imageFile instanceof UploadedFile) {
                $validated['image_url'] = $imageFile;
            }
        }

        if (($validated['action'] ?? '') === 'veo') {
            foreach (['first_frame_url', 'last_frame_url', 'reference_image_1_url', 'reference_image_2_url', 'reference_image_3_url'] as $field) {
                $file = $validated[$field] ?? $request->file($field);
                if ($file instanceof UploadedFile) {
                    $validated[$field] = $file;
                }
            }
        }

        if (($validated['action'] ?? '') === 'happyhorse' && str_contains((string) ($validated['feature'] ?? ''), 'reference-to-video')) {
            $referenceImages = $validated['happyhorse_reference_image'] ?? $request->file('happyhorse_reference_image') ?? [];
            if (! is_array($referenceImages)) {
                $referenceImages = $referenceImages ? [$referenceImages] : [];
            }
            $referenceImages = array_values(array_filter($referenceImages));
            if (! empty($referenceImages)) {
                $validated['happyhorse_reference_image'] = $referenceImages;
            }
        }

        if (($validated['action'] ?? '') === 'gemini-omni') {
            $referenceImages = $validated['gemini_omni_image_urls'] ?? $request->file('gemini_omni_image_urls') ?? [];
            if (! is_array($referenceImages)) {
                $referenceImages = $referenceImages ? [$referenceImages] : [];
            }
            $referenceImages = array_values(array_filter($referenceImages));
            if (! empty($referenceImages)) {
                $validated['gemini_omni_image_urls'] = $referenceImages;
            }
        }

        if (($validated['action'] ?? '') === 'wan-2-7' && str_contains((string) ($validated['feature'] ?? ''), '2-7-r2v')) {
            foreach (['wan27_reference_image', 'wan27_reference_video'] as $field) {
                $files = $validated[$field] ?? $request->file($field) ?? [];
                if (! is_array($files)) {
                    $files = $files ? [$files] : [];
                }
                $files = array_values(array_filter($files));
                if (! empty($files)) {
                    $validated[$field] = $files;
                }
            }
        }

        if (($validated['action'] ?? '') === 'happyhorse' && str_contains((string) ($validated['feature'] ?? ''), 'video-edit')) {
            $editReferenceImages = $validated['happyhorse_edit_reference_image'] ?? $request->file('happyhorse_edit_reference_image') ?? [];
            if (! is_array($editReferenceImages)) {
                $editReferenceImages = $editReferenceImages ? [$editReferenceImages] : [];
            }
            $editReferenceImages = array_values(array_filter($editReferenceImages));
            if (! empty($editReferenceImages)) {
                $validated['happyhorse_edit_reference_image'] = $editReferenceImages;
            }
        }

        if (($validated['action'] ?? '') === 'luma-labs') {
            foreach (['luma_labs_audio', 'luma_labs_audio_prompt', 'luma_labs_audio_negative_prompt'] as $field) {
                if ($request->has($field)) {
                    $validated[$field] = $request->input($field);
                }
            }
        }

        // Check API key based on action
        $action = $validated['action'] ?? null;
        if (in_array($action, ['sora', 'veo', 'wan', 'wan-2-7', 'gemini-omni', 'infinitalk', 'kling-ai-avatar', 'kling-motion-control', 'mj-api', 'bytedance-v1-pro', 'bytedance-v1-pro-fast', 'bytedance-v1-lite', 'runway', 'happyhorse'], true)) {
            if (! ApiHelper::setKieAIKey() || ApiHelper::setKieAIKey() === 'empty') {
                return $this->errorResponse(__('Please set Kie.ai API key.'));
            }
        } elseif ($action === 'luma-labs') {
            $lumaKey = ApiHelper::setLumaLabsKey();
            if ($lumaKey === '' || $lumaKey === 'empty') {
                return $this->errorResponse(__('Please set Luma Labs API key.'));
            }
        } elseif (! ApiHelper::setFalAIKey()) {
            return $this->errorResponse(__('Please set FAL AI key.'));
        }

        // Resolve entity for credits: Sora/VEO use granular (feature + duration/ratio); others use feature as-is
        $entityEnum = $this->resolveEntityForCredits($validated);

        // Kling AI Avatar / Infinitalk: validate audio duration and compute credits = duration_seconds * credit_per_second
        $creditOverride = null;
        if ($action === 'kling-ai-avatar') {
            $audioValidation = $this->validateKlingAiAvatarAudioDuration($validated);
            if ($audioValidation['error'] !== null) {
                return $this->errorResponse($audioValidation['error']);
            }
            $creditOverride = $audioValidation['credits_required'];
        }
        if ($action === 'infinitalk') {
            $featureKey = $entityEnum->value; // infinitalk-from-audio-480p or infinitalk-from-audio-720p
            $audioValidation = $this->validateAudioDurationForGeneration(
                $validated,
                'audio_url',
                $featureKey,
                null,
                null,
                __('Infinitalk From Audio')
            );
            if ($audioValidation['error'] !== null) {
                return $this->errorResponse($audioValidation['error']);
            }
            $creditOverride = $audioValidation['credits_required'];
        }

        // Kling 2.6 Motion Control: validate reference video duration and compute credits = duration × credit_per_second
        if ($action === 'kling-motion-control') {
            $refVideoResult = $this->validateKlingMotionControlReferenceVideo($validated);
            if ($refVideoResult['error'] !== null) {
                return $this->errorResponse($refVideoResult['error']);
            }
            $creditOverride = $refVideoResult['credits_required'];
        }

        if ($action === 'wan-2-7') {
            $wan27Feature = (string) ($validated['feature'] ?? '');
            if (str_contains($wan27Feature, 'videoedit')) {
                $videoEditResult = $this->validateWan27VideoEditForCredits($validated);
                if ($videoEditResult['error'] !== null) {
                    return $this->errorResponse($videoEditResult['error']);
                }
                $creditOverride = $videoEditResult['credits_required'];
            } else {
                $wan27MaxDuration = str_contains($wan27Feature, '2-7-r2v') ? 10 : 15;
                $duration = (int) ($validated['wan27_duration'] ?? 5);
                if ($duration < 2 || $duration > $wan27MaxDuration) {
                    return $this->errorResponse(
                        $wan27MaxDuration === 10
                            ? __('Duration must be between 2 and 10 seconds for Wan 2.7 Reference to Video.')
                            : __('Duration must be between 2 and 15 seconds for Wan 2.7.')
                    );
                }
                $driverForWan27 = Entity::driver($entityEnum)->forUser(auth()->user());
                if ($driverForWan27->isUnlimitedCredit()) {
                    $creditOverride = 0;
                } else {
                    $creditData = $driverForWan27->getCredit();
                    $creditPerSecond = (int) ($creditData['credit'] ?? 0);
                    $creditOverride = (int) round($duration) * $creditPerSecond;
                }
            }
        }

        // HappyHorse: duration-based credits = round(duration) × credit_per_second (by resolution)
        if ($action === 'happyhorse') {
            $happyhorseFeature = (string) ($validated['feature'] ?? '');
            if (str_contains($happyhorseFeature, 'video-edit')) {
                $videoEditResult = $this->validateHappyhorseVideoEditForCredits($validated);
                if ($videoEditResult['error'] !== null) {
                    return $this->errorResponse($videoEditResult['error']);
                }
                $creditOverride = $videoEditResult['credits_required'];
            } else {
                $duration = (int) ($validated['happyhorse_duration'] ?? 5);
                if ($duration < 3 || $duration > 15) {
                    return $this->errorResponse(__('Duration must be between 3 and 15 seconds for HappyHorse.'));
                }
                $driverForHappyhorse = Entity::driver($entityEnum)->forUser(auth()->user());
                if ($driverForHappyhorse->isUnlimitedCredit()) {
                    $creditOverride = 0;
                } else {
                    $creditData = $driverForHappyhorse->getCredit();
                    $creditPerSecond = (int) ($creditData['credit'] ?? 0);
                    $creditOverride = (int) round($duration) * $creditPerSecond;
                }
            }
        }

        // Kling 3 Video: duration-based credits (single-shot = default 5s, or sum of multi_shots durations)
        if ($action === 'kling-3-video') {
            $totalSeconds = 0.0;
            if (! empty($validated['kling3_shots']) && is_array($validated['kling3_shots'])) {
                foreach ($validated['kling3_shots'] as $shot) {
                    $totalSeconds += (float) ($shot['duration'] ?? 0);
                }
            }

            // Fallback to 5s if no valid durations provided
            if ($totalSeconds <= 0) {
                $totalSeconds = 5.0;
            }

            if ($totalSeconds <= 0) {
                return $this->errorResponse(__('Please provide a valid duration (in seconds) for Kling 3.'));
            }

            $driverForKling3 = Entity::driver($entityEnum)->forUser(auth()->user());
            if ($driverForKling3->isUnlimitedCredit()) {
                $creditOverride = 0;
            } else {
                $creditData = $driverForKling3->getCredit();
                $creditPerSecond = (int) ($creditData['credit'] ?? 0);
                $billedSeconds = (int) round($totalSeconds);
                $creditOverride = $billedSeconds * $creditPerSecond;
            }
        }

        // Luma Labs direct API: base model credits + optional AI audio add-on
        if ($action === 'luma-labs') {
            $driverLuma = Entity::driver($entityEnum)->forUser(auth()->user());
            if ($driverLuma->isUnlimitedCredit()) {
                $creditOverride = 0;
            } else {
                $baseCost = (int) ($driverLuma->getCredit()['credit'] ?? 0);
                $creditOverride = $baseCost + ($this->isLumaLabsAudioEnabled($validated)
                    ? self::LUMA_LABS_AI_AUDIO_EXTRA_VIDEO_CREDITS
                    : 0);
            }
        }

        // Check and deduct video credits based on model credit limit (or override for Kling AI Avatar)
        $creditDeductionResult = $this->checkAndDeductVideoCredits($entityEnum, $creditOverride);
        
        if ($creditDeductionResult['error'] !== null) {
            return $this->errorResponse($creditDeductionResult['error']);
        }

        $driver = Entity::driver($entityEnum)->forUser(auth()->user());
   
        try {
            return $this->processGeneration($validated, $entityEnum, $driver, $creditDeductionResult['deductedAmount']);
        } catch (Throwable $e) {
            return $this->handleUncaughtGenerationFailure(
                $e,
                $validated,
                $creditDeductionResult['deductedAmount']
            );
        }
    }

    private function processGeneration(array $validated, EntityEnum $entityEnum, $driver, int $modelCreditCost = 0): RedirectResponse
    {
        KieAIService::prepareLongRunningRequest();

        $handlers = [
            'sora'                 => 'handleSora',
            'veo'                  => 'handleVeo',
            'grok-imagine-video'   => 'handleGrokImagineVideo',
            'wan'                  => 'handleWan',
            'wan-2-7'              => 'handleWan27',
            'gemini-omni'          => 'handleGeminiOmni',
            'infinitalk'           => 'handleInfinitalk',
            'kling-ai-avatar'      => 'handleKlingAiAvatar',
            'kling-motion-control' => 'handleKlingMotionControl',
            'kling-3-video'        => 'handleKling3Video',
            'mj-api'               => 'handleMjApi',
            'bytedance-v1-pro'     => 'handleBytedanceV1Pro',
            'bytedance-v1-pro-fast'=> 'handleBytedanceV1ProFast',
            'bytedance-v1-lite'    => 'handleBytedanceV1Lite',
            'runway'               => 'handleRunway',
            'happyhorse'           => 'handleHappyhorse',
            'kling'                => 'handleKling',
            'luma-dream-machine'   => 'handleLumaDreamMachine',
            'luma-labs'            => 'handleLumaLabs',
            'minimax'              => 'handleMinimax',
            'fal-sora'             => 'handleFalSora',
        ];

        $action = $validated['action'];

        if (! isset($handlers[$action])) {
            return $this->errorResponse(__('Invalid AI model selected.'));
        }

        return $this->{$handlers[$action]}($validated, $entityEnum, $driver, $modelCreditCost);
    }

    /**
     * Resolve entity for credits/driver: Sora = feature + duration + size; VEO = feature + aspect_ratio; else feature.
     */
    private function resolveEntityForCredits(array $validated): EntityEnum
    {
        $action = $validated['action'] ?? '';
        $feature = $validated['feature'] ?? '';

        if ($action === 'sora') {
            $base = $feature;
            $seconds = (int) ($validated['sora_seconds'] ?? 10);
            $durationEntity = ModelConfigurationService::getSoraDurationEntity($base, $seconds);

            return $durationEntity ?? EntityEnum::fromSlug($base);
        }

        if ($action === 'fal-sora') {
            // Decide whether this is I2V (basic/pro) or TTV based on feature/entity key
            $isText = str_contains($feature, 'text-to-video');
            $isProText = str_contains($feature, 'text-to-video/pro');
            $isProImage = str_contains($feature, 'image-to-video/pro');

            if ($isProText) {
                $seconds    = (int) ($validated['fal_sora_pro_ttv_duration'] ?? 4);
                $resolution = $validated['fal_sora_pro_ttv_resolution'] ?? '720p';
                $granular   = ModelConfigurationService::getFalSoraProTTVGranularEntity($seconds, $resolution);

                return $granular ?? EntityEnum::fromSlug($feature);
            }

            if ($isText) {
                $seconds    = (int) ($validated['fal_sora_ttv_duration'] ?? 4);
                $resolution = $validated['fal_sora_ttv_resolution'] ?? '720p';
                $granular   = ModelConfigurationService::getFalSoraTTVGranularEntity($seconds, $resolution);

                return $granular ?? EntityEnum::fromSlug($feature);
            }

            if ($isProImage) {
                $seconds    = (int) ($validated['fal_sora_pro_duration'] ?? 4);
                $resolution = $validated['fal_sora_pro_resolution'] ?? '720p';
                $granular   = ModelConfigurationService::getFalSoraProI2VGranularEntity($seconds, $resolution);

                return $granular ?? EntityEnum::fromSlug($feature);
            }

            $seconds    = (int) ($validated['fal_sora_duration'] ?? 4);
            $resolution = $validated['fal_sora_resolution'] ?? '720p';
            $granular   = ModelConfigurationService::getFalSoraI2VGranularEntity($seconds, $resolution);

            return $granular ?? EntityEnum::fromSlug($feature);
        }

        if ($action === 'veo') {
            // VEO 3.1: credit by parent feature only (no aspect-ratio mapping)
            return EntityEnum::fromSlug($feature);
        }

        if ($action === 'luma-dream-machine') {
            $seconds = (int) ($validated['luma_duration'] ?? 5);
            $durationEntity = ModelConfigurationService::getLumaDurationEntity($seconds);

            return $durationEntity ?? EntityEnum::fromSlug($feature);
        }

        if ($action === 'luma-labs') {
            $resolution = $validated['luma_resolution'] ?? '540p';
            $duration   = $validated['luma_duration'] ?? '5s';
            // Strip trailing 's' if user form sends just the digit (e.g. '5' vs '5s')
            if (is_numeric($duration)) {
                $duration = $duration . 's';
            }
            $isFlash = str_contains($feature, 'flash');
            $prefix  = $isFlash ? 'luma-ray-flash2' : 'luma-ray2';
            $slug    = $prefix . '-' . $resolution . '-' . $duration;
            return EntityEnum::tryFrom($slug) ?? EntityEnum::fromSlug($feature);
        }

        if ($action === 'kling') {
            $seconds = (int) ($validated['kling25turbo_duration'] ?? 5);
            $mode = $validated['kling_mode'] ?? 'pro';
            $durationModeEntity = ModelConfigurationService::getKlingDurationModeEntity($feature, $seconds, $mode);

            return $durationModeEntity ?? EntityEnum::fromSlug($feature);
        }

        if ($action === 'wan') {
            $seconds = (int) ($validated['wan_duration'] ?? 5);
            $resolution = $validated['wan_resolution'] ?? '1080p';
            $granular = match (true) {
                str_contains($feature, 'video-to-video') => ModelConfigurationService::getWanV2VGranularEntity($seconds, $resolution),
                str_contains($feature, 'image-to-video') => ModelConfigurationService::getWanI2VGranularEntity($seconds, $resolution),
                default => ModelConfigurationService::getWanGranularEntity($seconds, $resolution),
            };

            return $granular ?? EntityEnum::fromSlug($feature);
        }

        if ($action === 'infinitalk') {
            $resolution = $validated['infinitalk_resolution'] ?? '720p';
            $granular = ModelConfigurationService::getInfinitalkGranularEntity($resolution);

            return $granular ?? EntityEnum::fromSlug($feature);
        }

        if ($action === 'kling-ai-avatar') {
            return EntityEnum::tryFrom($feature) ?? EntityEnum::fromSlug($feature);
        }

        if ($action === 'runway') {
            $seconds = (int) ($validated['runway_duration'] ?? 5);
            $resolution = $validated['runway_resolution'] ?? '720p';
            $granular = str_contains($feature, 'image-to-video')
                ? ModelConfigurationService::getRunwayItvDurationResolutionEntity($seconds, $resolution)
                : ModelConfigurationService::getRunwayTtvDurationResolutionEntity($seconds, $resolution);

            return $granular ?? EntityEnum::fromSlug($feature);
        }

        if ($action === 'happyhorse') {
            $resolution = $validated['happyhorse_resolution'] ?? '1080p';
            $granular = ModelConfigurationService::getHappyhorseGranularEntity($feature, $resolution);

            return $granular ?? EntityEnum::fromSlug($feature);
        }

        if ($action === 'wan-2-7') {
            $resolution = $validated['wan27_resolution'] ?? '1080p';
            $granular = ModelConfigurationService::getWan27GranularEntity($feature, $resolution);

            return $granular ?? EntityEnum::fromSlug($feature);
        }

        if ($action === 'gemini-omni') {
            $seconds = (int) ($validated['gemini_omni_duration'] ?? 8);
            $resolution = $validated['gemini_omni_resolution'] ?? '720p';
            $granular = ModelConfigurationService::getGeminiOmniVideoGranularEntity($seconds, $resolution);

            return $granular ?? EntityEnum::fromSlug($feature);
        }

        if ($action === 'kling-motion-control') {
            $characterOrientation = $validated['character_orientation'] ?? 'image';
            $mode = $validated['kling26_mode'] ?? '720p';
            $granular = ModelConfigurationService::getKlingMotionControlGranularEntity($characterOrientation, $mode);

            return $granular ?? EntityEnum::fromSlug($feature);
        }

        if ($action === 'mj-api') {
            return EntityEnum::MJ_API_IMAGE_TO_VIDEO;
        }

        if ($action === 'bytedance-v1-pro') {
            $seconds    = (int) ($validated['bytedance_duration'] ?? 5);
            $resolution = $validated['bytedance_resolution'] ?? '720p';

            if (str_contains($feature, 'text-to-video')) {
                $granular = ModelConfigurationService::getBytedanceV1ProTextDurationResolutionEntity($seconds, $resolution);
            } else {
                $granular = ModelConfigurationService::getBytedanceV1ProGranularEntity($seconds, $resolution);
            }

            return $granular ?? EntityEnum::fromSlug($feature);
        }

        if ($action === 'bytedance-v1-pro-fast') {
            $seconds    = (int) ($validated['bytedance_fast_duration'] ?? 5);
            $resolution = $validated['bytedance_fast_resolution'] ?? '720p';
            $granular   = ModelConfigurationService::getBytedanceV1ProFastGranularEntity($seconds, $resolution);

            return $granular ?? EntityEnum::fromSlug($feature);
        }

        if ($action === 'bytedance-v1-lite') {
            $seconds    = (int) ($validated['bytedance_lite_duration'] ?? 5);
            $resolution = $validated['bytedance_lite_resolution'] ?? '720p';

            if (str_contains($feature, 'text-to-video')) {
                $granular = ModelConfigurationService::getBytedanceV1LiteTextDurationResolutionEntity($seconds, $resolution);
            } else {
                $granular = ModelConfigurationService::getBytedanceV1LiteGranularEntity($seconds, $resolution);
            }

            return $granular ?? EntityEnum::fromSlug($feature);
        }

        return EntityEnum::fromSlug($feature);
    }

    /**
     * Check and deduct video credits based on model credit limit.
     *
     * @param EntityEnum $entityEnum The entity enum for the selected model
     * @param int|null $overrideAmount If set (e.g. for Kling AI Avatar duration-based credits), use this instead of entity credit
     * @return array Returns ['isUnlimited' => bool, 'deductedAmount' => int, 'error' => string|null]
     */
    private function checkAndDeductVideoCredits(EntityEnum $entityEnum, ?int $overrideAmount = null): array
    {
        $user = auth()->user();

        try {

            // Get driver to check credit status
            $driver = Entity::driver($entityEnum)->forUser($user);

            // If model has unlimited credits, never deduct (even when override is set for duration-based billing)
            if ($driver->isUnlimitedCredit()) {
                return [
                    'isUnlimited' => true,
                    'deductedAmount' => 0,
                    'error' => null,
                ];
            }

            // Use override amount (e.g. Kling AI Avatar: duration * credit_per_second) or entity credit
            $modelCreditCost = $overrideAmount !== null
                ? $overrideAmount
                : (int) ($driver->getCredit()['credit'] ?? 0);

            // Check if user has enough video credits
            if ($user->video_credits < $modelCreditCost) {
                return [
                    'isUnlimited' => false,
                    'deductedAmount' => 0,
                    'error' => __('You do not have enough video credits. You have :current credits but need :required credits.', [
                        'current' => $user->video_credits,
                        'required' => $modelCreditCost,
                    ]),
                ];
            }

            // Deduct video credits
            $user->decrement('video_credits', $modelCreditCost);

            return [
                'isUnlimited' => false,
                'deductedAmount' => $modelCreditCost,
                'error' => null,
            ];

        } catch (Exception $e) {
            Log::error('Video credits check failed', [
                'error'     => $e->getMessage(),
                'entity'    => $entityEnum->value,
                'user_id'   => $user->id,
            ]);

            return [
                'isUnlimited' => false,
                'deductedAmount' => 0,
                'error' => __('Failed to check video credits: ') . $e->getMessage(),
            ];
        }
    }

    /** Default tolerance so small rounding (e.g. 10.4 from getID3) is still accepted. */
    private const AUDIO_DURATION_TOLERANCE_DEFAULT = 0.5;

    /**
     * Per-feature audio duration validation: max_seconds (limit) and optional tolerance.
     * Add entries here for any model that uses duration-based audio validation.
     *
     * @var array<string, array{max_seconds: int|float, tolerance?: float}>
     */
    private const AUDIO_DURATION_VALIDATION_CONFIG = [
        'kling-ai-avatar-standard'   => ['max_seconds' => 10, 'tolerance' => 0.5],
        'kling-ai-avatar-pro'        => ['max_seconds' => 10, 'tolerance' => 0.5],
        'infinitalk-from-audio-480p' => ['max_seconds' => 15, 'tolerance' => 0.5],
        'infinitalk-from-audio-720p' => ['max_seconds' => 15, 'tolerance' => 0.5],
    ];

    /**
     * Get audio duration validation config for a feature (entity key). Returns null if feature has no config.
     *
     * @return array{max_seconds: int|float, tolerance: float}|null
     */
    private function getAudioDurationValidationConfig(string $featureKey): ?array
    {
        $config = self::AUDIO_DURATION_VALIDATION_CONFIG[$featureKey] ?? null;
        if ($config === null) {
            return null;
        }
        $config['tolerance'] = $config['tolerance'] ?? self::AUDIO_DURATION_TOLERANCE_DEFAULT;

        return $config;
    }

    /**
     * Generic: validate audio file duration for generation (used in store()).
     * Ensures duration <= max_seconds + tolerance and returns credits_required = round(duration) * credit_per_second.
     *
     * @param  array  $validated  Validated request data (must contain $audioField and 'feature')
     * @param  string  $audioField  Key in $validated for the uploaded audio file (e.g. 'audio_url')
     * @param  string  $featureKey  Entity/feature key for credit lookup (e.g. 'kling-ai-avatar-standard')
     * @param  float|null  $maxSeconds  Max allowed seconds; if null, looked up from AUDIO_DURATION_VALIDATION_CONFIG
     * @param  float|null  $tolerance  Extra seconds allowed; if null, from config or default
     * @param  string  $contextLabel  Label for error messages (e.g. 'Audio', 'Kling AI Avatar audio')
     * @return array{error: string|null, credits_required: int}
     */
    private function validateAudioDurationForGeneration(
        array $validated,
        string $audioField,
        string $featureKey,
        ?float $maxSeconds = null,
        ?float $tolerance = null,
        string $contextLabel = 'Audio'
    ): array {
        $audioFile = $validated[$audioField] ?? null;
        if (is_array($audioFile)) {
            $audioFile = $audioFile[0] ?? null;
        }
        if (! $audioFile instanceof UploadedFile) {
            return ['error' => __($contextLabel . ' is required.'), 'credits_required' => 0];
        }

        $path = $audioFile->getRealPath();
        if (! $path || ! is_readable($path)) {
            return ['error' => __('Could not read the uploaded audio file.'), 'credits_required' => 0];
        }

        $durationSeconds = getAudioDurationSeconds($path);
        if ($durationSeconds === null) {
            return ['error' => __('Could not detect audio duration. Please use a supported format (e.g. MP3, WAV).'), 'credits_required' => 0];
        }

        $config = $this->getAudioDurationValidationConfig($featureKey);
        if ($maxSeconds === null) {
            $maxSeconds = $config['max_seconds'] ?? null;
        }
        if ($tolerance === null) {
            $tolerance = $config['tolerance'] ?? self::AUDIO_DURATION_TOLERANCE_DEFAULT;
        }
        if ($maxSeconds === null) {
            return ['error' => __('Audio duration validation is not configured for this model.'), 'credits_required' => 0];
        }

        $maxAllowed = $maxSeconds + $tolerance;
        if ($durationSeconds > $maxAllowed) {
            return [
                'error' => __($contextLabel . ' must not exceed :max seconds. Your file is :duration seconds.', [
                    'max'      => (int) $maxSeconds,
                    'duration' => round($durationSeconds, 1),
                ]),
                'credits_required' => 0,
            ];
        }

        $entityEnum = EntityEnum::tryFrom($featureKey) ?? EntityEnum::fromSlug($featureKey);
        $driver = Entity::driver($entityEnum)->forUser(auth()->user());
        if ($driver->isUnlimitedCredit()) {
            return ['error' => null, 'credits_required' => 0];
        }
        $creditData = $driver->getCredit();
        $creditPerSecond = (int) ($creditData['credit'] ?? 0);
        $billedSeconds = (int) round($durationSeconds);
        $creditsRequired = $billedSeconds * $creditPerSecond;

        return ['error' => null, 'credits_required' => $creditsRequired];
    }

    /**
     * Kling AI Avatar: validate audio duration (delegates to generic method).
     *
     * @return array{error: string|null, credits_required: int}
     */
    private function validateKlingAiAvatarAudioDuration(array $validated): array
    {
        $feature = $validated['feature'] ?? '';

        return $this->validateAudioDurationForGeneration(
            $validated,
            'audio_url',
            $feature,
            null,
            null,
            'Kling AI Avatar audio'
        );
    }

    /**
     * Per-feature video duration validation: min_seconds, max_seconds (or max_seconds_by for param-based), tolerance.
     * Add entries here for any model that validates reference/source video duration.
     *
     * - min_seconds / max_seconds: fixed range.
     * - max_seconds_by: ['param' => 'request_key', 'value1' => max1, 'value2' => max2] to resolve max from request (e.g. character_orientation).
     *
     * @var array<string, array{min_seconds: int, max_seconds?: int, max_seconds_by?: array{param: string, [k: string]: int}, tolerance?: float}>
     */
    private const VIDEO_DURATION_VALIDATION_CONFIG = [
        'kling-motion-control' => [
            'min_seconds'     => 3,
            'max_seconds_by'  => ['param' => 'character_orientation', 'image' => 10, 'video' => 30],
            'tolerance'       => 0.5,
        ],
        'happyhorse-video-edit' => [
            'min_seconds' => 3,
            'max_seconds' => 60,
            'tolerance'   => 0.5,
            'label'       => 'Source video',
        ],
        'wan27-video-edit' => [
            'min_seconds' => 2,
            'max_seconds' => 10,
            'tolerance'   => 0.5,
            'label'       => 'Source video',
        ],
    ];

    private const VIDEO_DURATION_TOLERANCE_DEFAULT = 0.5;

    /**
     * Get video duration validation config for a feature. Optional $params (e.g. ['character_orientation' => 'image']) resolve max_seconds from max_seconds_by.
     *
     * @param  array<string, mixed>  $params  Request params used when config has max_seconds_by
     * @return array{min_seconds: int, max_seconds: int, tolerance: float}|null
     */
    private function getVideoDurationValidationConfig(string $featureKey, array $params = []): ?array
    {
        $config = self::VIDEO_DURATION_VALIDATION_CONFIG[$featureKey] ?? null;
        if ($config === null) {
            return null;
        }

        $minSeconds = (int) ($config['min_seconds'] ?? 0);
        $maxSeconds = null;

        if (isset($config['max_seconds'])) {
            $maxSeconds = (int) $config['max_seconds'];
        } elseif (isset($config['max_seconds_by']['param'])) {
            $paramKey = $config['max_seconds_by']['param'];
            $paramValue = strtolower((string) ($params[$paramKey] ?? ''));
            $byMap = $config['max_seconds_by'];
            $maxSeconds = isset($byMap[$paramValue]) ? (int) $byMap[$paramValue] : null;
            if ($maxSeconds === null) {
                $firstVal = array_values(array_diff_key($byMap, ['param' => 0]))[0] ?? null;
                $maxSeconds = $firstVal !== null ? (int) $firstVal : 10;
            }
        }

        if ($maxSeconds === null) {
            return null;
        }

        $tolerance = (float) ($config['tolerance'] ?? self::VIDEO_DURATION_TOLERANCE_DEFAULT);

        return [
            'min_seconds' => $minSeconds,
            'max_seconds' => $maxSeconds,
            'tolerance'    => $tolerance,
        ];
    }

    /**
     * Detect reference video duration, preferring a local media-library path over a re-uploaded temp file.
     */
    private function detectReferenceVideoDurationSeconds(string $uploadedPath, ?string $videoUrl = null, ?float $knownDuration = null): ?float
    {
        $paths = [];

        if ($videoUrl !== null && $videoUrl !== '') {
            $localPath = resolveLocalUploadPathFromUrl($videoUrl);
            if ($localPath !== null) {
                $paths[] = $localPath;
            }
        }

        if ($uploadedPath !== '' && is_readable($uploadedPath)) {
            $paths[] = $uploadedPath;
        }

        foreach ($paths as $path) {
            $duration = getVideoDurationSeconds($path);
            if ($duration !== null && $duration > 0) {
                return $duration;
            }
        }

        if ($knownDuration !== null && $knownDuration > 0 && $videoUrl !== null && $videoUrl !== '' && resolveLocalUploadPathFromUrl($videoUrl) !== null) {
            return $knownDuration;
        }

        return null;
    }

    /**
     * Validate video file duration against config. Returns error message or null if valid.
     *
     * @param  string  $path  Real path to uploaded video file
     * @param  array{min_seconds: int, max_seconds: int, tolerance: float}  $config
     * @param  string|null  $orientationLabel  Optional label for error (e.g. "Image" / "Video") when max depends on orientation
     */
    private function validateVideoDurationWithConfig(string $path, array $config, ?string $orientationLabel = null, ?string $videoUrl = null, ?float $knownDuration = null): ?string
    {
        $durationSeconds = $this->detectReferenceVideoDurationSeconds($path, $videoUrl, $knownDuration);
        if ($durationSeconds === null) {
            return __('Could not detect reference video duration. Please use MP4 or MOV.');
        }

        $minSeconds = $config['min_seconds'];
        $maxSeconds = $config['max_seconds'];
        $maxAllowed = $maxSeconds + $config['tolerance'];
        $videoLabel = $config['label'] ?? __('Reference video');

        if ($durationSeconds < $minSeconds) {
            return __(':label must be at least :min seconds. Your file is :duration seconds.', [
                'label'    => $videoLabel,
                'min'      => $minSeconds,
                'duration' => round($durationSeconds, 1),
            ]);
        }
        if ($durationSeconds > $maxAllowed) {
            $replace = [
                'label'    => $videoLabel,
                'max'      => $maxSeconds,
                'duration' => round($durationSeconds, 1),
            ];
            if ($orientationLabel !== null) {
                $replace['orientation'] = $orientationLabel;
            }

            return $orientationLabel !== null
                ? __(':label must not exceed :max seconds for :orientation orientation. Your file is :duration seconds.', $replace)
                : __(':label must not exceed :max seconds. Your file is :duration seconds.', $replace);
        }

        return null;
    }

    /**
     * Validate Kling 2.6 Motion Control reference video (for store()). Uses VIDEO_DURATION_VALIDATION_CONFIG.
     * Returns credits_required = round(duration_seconds) * credit_per_second for the resolved entity.
     *
     * @return array{error: string|null, duration_seconds: float|null, credits_required: int|null}
     */
    private function validateKlingMotionControlReferenceVideo(array $validated): array
    {
        $videoFile = $validated['kling26_video'] ?? null;
        if (is_array($videoFile)) {
            $videoFile = $videoFile[0] ?? null;
        }
        if (! $videoFile instanceof UploadedFile) {
            return [
                'error'            => __('Reference video is required for Kling 2.6 Motion Control.'),
                'duration_seconds' => null,
                'credits_required' => null,
            ];
        }

        $path = $videoFile->getRealPath();
        if (! $path || ! is_readable($path)) {
            return [
                'error'            => __('Could not read the uploaded reference video.'),
                'duration_seconds' => null,
                'credits_required' => null,
            ];
        }

        $params = ['character_orientation' => $validated['character_orientation'] ?? 'image'];
        $config = $this->getVideoDurationValidationConfig('kling-motion-control', $params);
        if ($config === null) {
            return [
                'error'            => __('Video duration validation is not configured for this model.'),
                'duration_seconds' => null,
                'credits_required' => null,
            ];
        }

        $orientation = strtolower((string) $params['character_orientation']);
        $orientationLabel = $orientation === 'video' ? __('Video') : __('Image');
        $videoUrl = request()->input('kling26_video_url') ?: request()->input('video_urls.0');
        $knownDuration = request()->input('kling26_video_known_duration');
        $knownDuration = is_numeric($knownDuration) ? (float) $knownDuration : null;
        $error = $this->validateVideoDurationWithConfig($path, $config, $orientationLabel, is_string($videoUrl) ? $videoUrl : null, $knownDuration);
        if ($error !== null) {
            $durationSeconds = $this->detectReferenceVideoDurationSeconds($path, is_string($videoUrl) ? $videoUrl : null, $knownDuration);

            return [
                'error'            => $error,
                'duration_seconds' => $durationSeconds !== null ? round($durationSeconds, 2) : null,
                'credits_required' => null,
            ];
        }

        $durationSeconds = $this->detectReferenceVideoDurationSeconds($path, is_string($videoUrl) ? $videoUrl : null, $knownDuration);
        if ($durationSeconds === null) {
            return [
                'error'            => __('Could not detect reference video duration.'),
                'duration_seconds' => null,
                'credits_required' => null,
            ];
        }

        $entityEnum = $this->resolveEntityForCredits($validated);
        $driver = Entity::driver($entityEnum)->forUser(auth()->user());
        if ($driver->isUnlimitedCredit()) {
            return [
                'error'            => null,
                'duration_seconds' => round($durationSeconds, 2),
                'credits_required' => 0,
            ];
        }
        $creditData = $driver->getCredit();
        $creditPerSecond = (int) ($creditData['credit'] ?? 0);
        $billedSeconds = (int) round($durationSeconds);
        $creditsRequired = $billedSeconds * $creditPerSecond;

        return [
            'error'            => null,
            'duration_seconds' => round($durationSeconds, 2),
            'credits_required' => $creditsRequired,
        ];
    }

    /**
     * HappyHorse Video Edit: validate source video duration and compute credits.
     * Billing: credit_per_second × source video duration (same as other HappyHorse models).
     *
     * @return array{error: ?string, duration_seconds: ?float, credits_required: ?int}
     */
    private function validateHappyhorseVideoEditForCredits(array $validated): array
    {
        $videoFile = $validated['happyhorse_video'] ?? null;
        if (! $videoFile instanceof UploadedFile) {
            return [
                'error'            => __('Source video is required for HappyHorse Video Edit.'),
                'duration_seconds' => null,
                'credits_required' => null,
            ];
        }

        $path = $videoFile->getRealPath();
        if (! $path || ! is_readable($path)) {
            return [
                'error'            => __('Could not read the uploaded source video.'),
                'duration_seconds' => null,
                'credits_required' => null,
            ];
        }

        $config = $this->getVideoDurationValidationConfig('happyhorse-video-edit');
        if ($config === null) {
            return [
                'error'            => __('Video duration validation is not configured for this model.'),
                'duration_seconds' => null,
                'credits_required' => null,
            ];
        }

        $videoUrl = request()->input('happyhorse_video_url') ?: request()->input('video_url');
        $knownDuration = request()->input('happyhorse_video_known_duration');
        $knownDuration = is_numeric($knownDuration) ? (float) $knownDuration : null;
        $error = $this->validateVideoDurationWithConfig($path, $config, null, is_string($videoUrl) ? $videoUrl : null, $knownDuration);
        if ($error !== null) {
            $durationSeconds = $this->detectReferenceVideoDurationSeconds($path, is_string($videoUrl) ? $videoUrl : null, $knownDuration);

            return [
                'error'            => $error,
                'duration_seconds' => $durationSeconds !== null ? round($durationSeconds, 2) : null,
                'credits_required' => null,
            ];
        }

        $durationSeconds = $this->detectReferenceVideoDurationSeconds($path, is_string($videoUrl) ? $videoUrl : null, $knownDuration);
        if ($durationSeconds === null) {
            return [
                'error'            => __('Could not detect source video duration.'),
                'duration_seconds' => null,
                'credits_required' => null,
            ];
        }

        $entityEnum = $this->resolveEntityForCredits($validated);
        $driver = Entity::driver($entityEnum)->forUser(auth()->user());
        if ($driver->isUnlimitedCredit()) {
            return [
                'error'            => null,
                'duration_seconds' => round($durationSeconds, 2),
                'credits_required' => 0,
            ];
        }

        $creditData = $driver->getCredit();
        $creditPerSecond = (int) ($creditData['credit'] ?? 0);
        $billedSeconds = (int) round($durationSeconds);

        return [
            'error'            => null,
            'duration_seconds' => round($durationSeconds, 2),
            'credits_required' => $billedSeconds * $creditPerSecond,
        ];
    }

    /**
     * Wan 2.7 Video Edit: validate source video and compute credits from billed output duration.
     *
     * @return array{error: ?string, duration_seconds: ?float, credits_required: ?int, billed_seconds: ?int}
     */
    private function validateWan27VideoEditForCredits(array $validated): array
    {
        $videoFile = $validated['wan27_video'] ?? null;
        if (! $videoFile instanceof UploadedFile) {
            return [
                'error'            => __('Source video is required for Wan 2.7 Video Edit.'),
                'duration_seconds' => null,
                'credits_required' => null,
                'billed_seconds'   => null,
            ];
        }

        $path = $videoFile->getRealPath();
        if (! $path || ! is_readable($path)) {
            return [
                'error'            => __('Could not read the uploaded source video.'),
                'duration_seconds' => null,
                'credits_required' => null,
                'billed_seconds'   => null,
            ];
        }

        $config = $this->getVideoDurationValidationConfig('wan27-video-edit');
        if ($config === null) {
            return [
                'error'            => __('Video duration validation is not configured for this model.'),
                'duration_seconds' => null,
                'credits_required' => null,
                'billed_seconds'   => null,
            ];
        }

        $videoUrl = request()->input('wan27_video_url') ?: request()->input('video_url');
        $knownDuration = request()->input('wan27_video_known_duration');
        $knownDuration = is_numeric($knownDuration) ? (float) $knownDuration : null;
        $error = $this->validateVideoDurationWithConfig($path, $config, null, is_string($videoUrl) ? $videoUrl : null, $knownDuration);
        if ($error !== null) {
            $durationSeconds = $this->detectReferenceVideoDurationSeconds($path, is_string($videoUrl) ? $videoUrl : null, $knownDuration);

            return [
                'error'            => $error,
                'duration_seconds' => $durationSeconds !== null ? round($durationSeconds, 2) : null,
                'credits_required' => null,
                'billed_seconds'   => null,
            ];
        }

        $durationSeconds = $this->detectReferenceVideoDurationSeconds($path, is_string($videoUrl) ? $videoUrl : null, $knownDuration);
        if ($durationSeconds === null) {
            return [
                'error'            => __('Could not detect source video duration.'),
                'duration_seconds' => null,
                'credits_required' => null,
                'billed_seconds'   => null,
            ];
        }

        $outputDuration = (int) ($validated['wan27_duration'] ?? 5);
        $sourceSeconds = (int) round($durationSeconds);
        if ($outputDuration > 0) {
            $billedSeconds = min($outputDuration, $sourceSeconds);
        } else {
            $billedSeconds = $sourceSeconds;
        }

        $entityEnum = $this->resolveEntityForCredits($validated);
        $driver = Entity::driver($entityEnum)->forUser(auth()->user());
        if ($driver->isUnlimitedCredit()) {
            return [
                'error'            => null,
                'duration_seconds' => round($durationSeconds, 2),
                'credits_required' => 0,
                'billed_seconds'   => $billedSeconds,
            ];
        }

        $creditData = $driver->getCredit();
        $creditPerSecond = (int) ($creditData['credit'] ?? 0);

        return [
            'error'            => null,
            'duration_seconds' => round($durationSeconds, 2),
            'credits_required' => $billedSeconds * $creditPerSecond,
            'billed_seconds'   => $billedSeconds,
        ];
    }

    /**
     * Generic route: validate audio file duration and return duration + credits required.
     * Request: audio (file), feature (string, entity key). Optional: max_seconds (number), tolerance (number).
     * If max_seconds not provided, it is looked up from AUDIO_DURATION_VALIDATION_CONFIG for the given feature.
     */
    public function validateAudioDuration(Request $request): JsonResponse
    {
        if (Helper::appIsDemo()) {
            return response()->json(['error' => __('This feature is disabled in demo mode.')], 422);
        }

        $request->validate([
            'audio'        => 'required|file|mimes:mp3',
            'feature'      => 'required|string',
            'max_seconds'   => 'nullable|numeric|min:1|max:300',
            'tolerance'     => 'nullable|numeric|min:0|max:10',
        ]);

        $featureKey = $request->input('feature');
        $config = $this->getAudioDurationValidationConfig($featureKey);
        $maxSeconds = $request->has('max_seconds') ? (float) $request->input('max_seconds') : ($config['max_seconds'] ?? null);
        $tolerance = $request->has('tolerance') ? (float) $request->input('tolerance') : ($config['tolerance'] ?? self::AUDIO_DURATION_TOLERANCE_DEFAULT);

        if ($maxSeconds === null) {
            return response()->json([
                'error'             => __('Audio duration validation is not configured for this model.'),
                'duration_seconds'  => null,
                'credits_required'   => null,
                'max_seconds'       => null,
            ], 422);
        }

        $audioFile = $request->file('audio');
        $path = $audioFile->getRealPath();
        if (! $path || ! is_readable($path)) {
            return response()->json([
                'error'             => __('Could not read the uploaded audio file.'),
                'duration_seconds'  => null,
                'credits_required'   => null,
                'max_seconds'       => (int) $maxSeconds,
            ], 422);
        }

        $durationSeconds = getAudioDurationSeconds($path);
        if ($durationSeconds === null) {
            return response()->json([
                'error'             => __('Could not detect audio duration. Please use a supported format (e.g. MP3, WAV).'),
                'duration_seconds'  => null,
                'credits_required'  => null,
                'max_seconds'       => (int) $maxSeconds,
            ], 422);
        }

        $maxAllowed = $maxSeconds + $tolerance;
        if ($durationSeconds > $maxAllowed) {
            return response()->json([
                'error' => __('Audio must not exceed :max seconds. Your file is :duration seconds.', [
                    'max'      => (int) $maxSeconds,
                    'duration' => round($durationSeconds, 1),
                ]),
                'duration_seconds' => round($durationSeconds, 2),
                'credits_required' => null,
                'max_seconds'      => (int) $maxSeconds,
            ], 422);
        }

        $entityEnum = EntityEnum::tryFrom($featureKey) ?? EntityEnum::fromSlug($featureKey);
        $driver = Entity::driver($entityEnum)->forUser(auth()->user());
        $creditsRequired = 0;
        if (! $driver->isUnlimitedCredit()) {
            $creditData = $driver->getCredit();
            $creditPerSecond = (int) ($creditData['credit'] ?? 0);
            $billedSeconds = (int) round($durationSeconds);
            $creditsRequired = $billedSeconds * $creditPerSecond;
        }

        return response()->json([
            'duration_seconds' => round($durationSeconds, 2),
            'credits_required' => $creditsRequired,
            'max_seconds'      => (int) $maxSeconds,
        ]);
    }

    /**
     * Validate Kling AI Avatar audio (legacy route). Delegates to generic validateAudioDuration logic.
     */
    public function validateKlingAiAvatarAudio(Request $request): JsonResponse
    {
        $request->validate([
            'audio'   => 'required|file|mimes:mp3',
            'feature' => 'required|string|in:kling-ai-avatar-standard,kling-ai-avatar-pro',
        ]);

        return $this->validateAudioDuration($request);
    }

    /**
     * Generic route: validate video file duration. Uses VIDEO_DURATION_VALIDATION_CONFIG.
     * Request: video (file), feature (string, e.g. 'kling-motion-control'). Optional params (e.g. character_orientation) are forwarded to config when feature uses max_seconds_by.
     */
    public function validateVideoDuration(Request $request): JsonResponse
    {
        if (Helper::appIsDemo()) {
            return response()->json(['error' => __('This feature is disabled in demo mode.')], 422);
        }

        $request->validate([
            'video'                       => 'required|file|mimes:mp4,mov,avi,wmv,flv,webm',
            'feature'                     => 'required|string',
            'character_orientation'       => 'nullable|string|in:image,video',
            'kling26_mode'                => 'nullable|string|in:720p,1080p',
            'video_url'                   => 'nullable|string|max:2048',
            'kling26_video_known_duration' => 'nullable|numeric|min:0|max:600',
            'happyhorse_resolution'        => 'nullable|string|in:720p,1080p',
            'happyhorse_video_known_duration' => 'nullable|numeric|min:0|max:60',
            'wan27_resolution'             => 'nullable|string|in:720p,1080p',
            'wan27_duration'               => 'nullable|integer|min:0|max:10',
            'wan27_video_known_duration'   => 'nullable|numeric|min:0|max:10',
        ]);

        $featureKey = $request->input('feature');
        $params = array_filter([
            'character_orientation' => $request->input('character_orientation'),
            'kling26_mode'          => $request->input('kling26_mode'),
        ], fn ($v) => $v !== null && $v !== '');
        $config = $this->getVideoDurationValidationConfig($featureKey, $params);
        if ($config === null) {
            return response()->json([
                'error'            => __('Video duration validation is not configured for this feature.'),
                'duration_seconds' => null,
            ], 422);
        }

        $videoFile = $request->file('video');
        $path = $videoFile->getRealPath();
        if (! $path || ! is_readable($path)) {
            return response()->json([
                'error'            => __('Could not read the uploaded reference video.'),
                'duration_seconds' => null,
            ], 422);
        }

        $orientationLabel = null;
        if (isset($params['character_orientation'])) {
            $orientationLabel = strtolower($params['character_orientation']) === 'video' ? __('Video') : __('Image');
        }
        $videoUrl = $request->input('video_url');
        $knownDuration = $request->input('kling26_video_known_duration');
        $knownDuration = is_numeric($knownDuration) ? (float) $knownDuration : null;
        $error = $this->validateVideoDurationWithConfig($path, $config, $orientationLabel, is_string($videoUrl) ? $videoUrl : null, $knownDuration);
        if ($error !== null) {
            $durationSeconds = $this->detectReferenceVideoDurationSeconds($path, is_string($videoUrl) ? $videoUrl : null, $knownDuration);

            return response()->json([
                'error'            => $error,
                'duration_seconds' => $durationSeconds !== null ? round($durationSeconds, 2) : null,
            ], 422);
        }

        $durationSeconds = $this->detectReferenceVideoDurationSeconds($path, is_string($videoUrl) ? $videoUrl : null, $knownDuration);

        $payload = [
            'duration_seconds' => $durationSeconds !== null ? round($durationSeconds, 2) : null,
            'valid'            => true,
        ];

        // For kling-motion-control: return credits_required = round(duration) × credit_per_second (0 if unlimited)
        if ($featureKey === 'kling-motion-control' && $durationSeconds !== null) {
            $validatedForEntity = [
                'action'               => 'kling-motion-control',
                'feature'              => EntityEnum::KLING_26_MOTION_CONTROL->value,
                'character_orientation' => $params['character_orientation'] ?? 'image',
                'kling26_mode'         => $params['kling26_mode'] ?? '720p',
            ];
            $entityEnum = $this->resolveEntityForCredits($validatedForEntity);
            $driver = Entity::driver($entityEnum)->forUser(auth()->user());
            if (! $driver->isUnlimitedCredit()) {
                $creditData = $driver->getCredit();
                $creditPerSecond = (int) ($creditData['credit'] ?? 0);
                $billedSeconds = (int) round($durationSeconds);
                $payload['credits_required'] = $billedSeconds * $creditPerSecond;
            } else {
                $payload['credits_required'] = 0;
            }
        }

        // HappyHorse Video Edit: credits = rate × source video duration
        if ($featureKey === 'happyhorse-video-edit' && $durationSeconds !== null) {
            $validatedForEntity = [
                'action'               => 'happyhorse',
                'feature'              => EntityEnum::HAPPYHORSE_VIDEO_EDIT->value,
                'happyhorse_resolution'=> $request->input('happyhorse_resolution', '1080p'),
            ];
            $entityEnum = $this->resolveEntityForCredits($validatedForEntity);
            $driver = Entity::driver($entityEnum)->forUser(auth()->user());
            $billedSeconds = (int) round($durationSeconds);
            $payload['billed_seconds'] = $billedSeconds;
            if (! $driver->isUnlimitedCredit()) {
                $creditData = $driver->getCredit();
                $creditPerSecond = (int) ($creditData['credit'] ?? 0);
                $payload['credits_required'] = $billedSeconds * $creditPerSecond;
            } else {
                $payload['credits_required'] = 0;
            }
        }

        // Wan 2.7 Video Edit: credits = rate × billed output duration (clip or full source)
        if ($featureKey === 'wan27-video-edit' && $durationSeconds !== null) {
            $validatedForEntity = [
                'action'          => 'wan-2-7',
                'feature'         => EntityEnum::WAN_2_7_VIDEO_EDIT->value,
                'wan27_resolution'=> $request->input('wan27_resolution', '1080p'),
                'wan27_duration'  => $request->input('wan27_duration', 5),
            ];
            $entityEnum = $this->resolveEntityForCredits($validatedForEntity);
            $driver = Entity::driver($entityEnum)->forUser(auth()->user());
            $outputDuration = (int) ($request->input('wan27_duration') ?? 5);
            $sourceSeconds = (int) round($durationSeconds);
            $billedSeconds = $outputDuration > 0 ? min($outputDuration, $sourceSeconds) : $sourceSeconds;
            $payload['billed_seconds'] = $billedSeconds;
            if (! $driver->isUnlimitedCredit()) {
                $creditData = $driver->getCredit();
                $creditPerSecond = (int) ($creditData['credit'] ?? 0);
                $payload['credits_required'] = $billedSeconds * $creditPerSecond;
            } else {
                $payload['credits_required'] = 0;
            }
        }

        return response()->json($payload);
    }

    /**
     * Kling Motion Control: validate reference video. Delegates to generic validateVideoDuration.
     */
    public function validateKlingMotionRefVideo(Request $request): JsonResponse
    {
        $request->validate([
            'video'                       => 'required|file|mimes:mp4,mov,avi,wmv,flv,webm',
            'character_orientation'       => 'required|string|in:image,video',
            'kling26_mode'                => 'nullable|string|in:720p,1080p',
            'video_url'                   => 'nullable|string|max:2048',
            'kling26_video_known_duration' => 'nullable|numeric|min:0|max:600',
        ]);
        $request->merge(['feature' => 'kling-motion-control']);

        return $this->validateVideoDuration($request);
    }

    private function calculateCredits(string $action, EntityEnum $entityEnum, array $validated)
    {
        if ($action === 'sora') {
            $seconds = (int) ($validated['sora_seconds'] ?? 4);

            return Entity::driver($entityEnum)->inputSecond($seconds)->calculateCredit();
        }

        return Entity::driver($entityEnum)->inputVideoCount(1)->calculateCredit();
    }

    private function handleSora(array $validated, EntityEnum $entityEnum, $driver, int $modelCreditCost = 0): RedirectResponse
    {
        // Upload image to R2 first and get URL (upload once, use for both API and DB)
        $imageFile = $validated['image_url'] ?? null;
        $uploadedImageUrl = $imageFile ? $this->uploadSingleFile($validated, 'image_url', true) : null;

        // UI uses parent feature + separate Duration/Aspect Ratio; use form values for API
        $base = $validated['feature'] ?? $entityEnum->value;
        $seconds = (int) ($validated['sora_seconds'] ?? 10);
        $size = $this->normalizeSoraSizeForApi($validated['sora_size'] ?? '720x1280');

        // Map base model to Kie.ai format
        $hasImage = !empty($uploadedImageUrl);
        if ($base === 'sora-2-pro') {
            $model = $hasImage ? 'sora-2-pro-image-to-video' : 'sora-2-pro-text-to-video';
        } elseif ($base === 'sora-2-pro-storyboard') {
            $model = 'sora-2-pro-storyboard';
        } elseif ($base === 'sora-2') {
            // Map sora-2 to sora-2-pro-text-to-video (Kie.ai doesn't support basic sora-2)
            $model = $hasImage ? 'sora-2-image-to-video-stable' : 'sora-2-text-to-video-stable';
        } else {
            $model = $base;
        }
        $params = [
            'prompt'         => $validated['prompt'],
            'model'          => $model,
            'original_model' => $base,
            'seconds'        => $seconds,
            'size'           => $size,
            'size_quality'   => $validated['sora_size_quality'] ?? 'standard',
            'image_url'      => $uploadedImageUrl,
            'remove_watermark' => filter_var($validated['remove_watermark'] ?? '0', FILTER_VALIDATE_BOOLEAN),
        ];
        
        // Handle shots for sora-2-pro-storyboard if provided
        if ($model === 'sora-2-pro-storyboard' && isset($validated['shots']) && is_array($validated['shots'])) {
            // Format shots array - ensure Scene and duration are properly set
            $formattedShots = [];
            foreach ($validated['shots'] as $shot) {
                if (isset($shot['Scene']) && isset($shot['duration'])) {
                    $scene = trim($shot['Scene']);
                    $duration = (float) $shot['duration'];
                    
                    // Only include shots with non-empty scene and positive duration
                    if (!empty($scene) && $duration > 0) {
                        $formattedShots[] = [
                            'Scene' => $scene,
                            'duration' => $duration,
                        ];
                    }
                }
            }
            
            // Only set shots if we have valid shots, otherwise let it build from prompt
            if (!empty($formattedShots)) {
                $params['shots'] = $formattedShots;
            }
        }
        


        // Use Kie.ai service for Sora generation
        try {
            $response = KieAIService::generateSora($params);
        } catch (Exception $e) {
            return $this->errorResponse(__('Generation Failed: ') . $e->getMessage());
        }

        if ($this->isErrorResponse($response)) {
            return $this->errorResponse(
                $response['error']['message'] ?? $response['message'] ?? $response['msg'] ?? __('Generation Failed')
            );
        }
        
        // Normalize Kie.ai response format to match expected format
        // Kie.ai returns: {"code":200,"msg":"success","data":{"taskId":"...","recordId":"..."}}
        $normalizedResponse = $response;
        if (isset($response['data']['taskId'])) {
            $normalizedResponse['request_id'] = $response['data']['taskId'];
            $normalizedResponse['status'] = 'IN_QUEUE';
            // Store recordId in response_url field for status checks (Kie.ai might use recordId)
            if (isset($response['data']['recordId'])) {
                $normalizedResponse['response_url'] = $response['data']['recordId'];
            }
        }

        // Use the already uploaded image URL (uploaded once before API call)
        $this->createUserFall(
            auth()->id(),
            $validated['prompt'],
            $entityEnum->value,
            $normalizedResponse,
            $uploadedImageUrl,
            $modelCreditCost
        );

        return $this->successResponse(__('Created Successfully.'));
    }

    /**
     * Normalize size for Kie.ai API (uses unicode × for 1024×1792 and 1792×1024).
     */
    private function normalizeSoraSizeForApi(string $size): string
    {
        return match ($size) {
            '1024x1792' => '1024×1792',
            '1792x1024' => '1792×1024',
            default => $size,
        };
    }

    private function handleVeo(array $validated, EntityEnum $entityEnum, $driver, int $modelCreditCost = 0): RedirectResponse
    {
        $feature = $validated['feature'] ?? '';
        if (str_contains($feature, 'image-to-video') && ! str_contains($feature, 'reference-to-video')) {
            $missingFrames = [];
            foreach (['first_frame_url' => __('first frame image'), 'last_frame_url' => __('last frame image')] as $field => $label) {
                $file = $validated[$field] ?? null;
                if (! $file instanceof UploadedFile) {
                    $missingFrames[] = $label;
                }
            }
            if (! empty($missingFrames)) {
                return $this->errorResponse(
                    __('Please upload the :frames.', ['frames' => implode(' and ', $missingFrames)])
                );
            }
        }

        // Use Kie.ai service for all Veo models
        $payload = $this->buildVeoPayload($validated);
        
        // Use the feature value as model (it contains the full model identifier)
        $model = $validated['feature'] ?? $entityEnum->value;
        $payload['model'] = $model;

        try {

            $response = KieAIService::generateVeo($payload);
        } catch (Exception $e) {
            Log::error('Kie.ai Veo generation failed', [
                'error'   => $e->getMessage(),
                'user_id' => auth()->id(),
            ]);

            return $this->errorResponse(__('VEO generation failed: ') . $e->getMessage());
        }

        if ($this->isErrorResponse($response)) {
            return $this->errorResponse(
                $response['error']['message'] ?? $response['message'] ?? $response['msg'] ?? __('VEO generation failed')
            );
        }
        
        // Normalize Kie.ai response format to match expected format
        // Kie.ai returns: {"code":200,"msg":"success","data":{"taskId":"...","recordId":"..."}}
        $normalizedResponse = $response;
        if (isset($response['data']['taskId'])) {
            $normalizedResponse['request_id'] = $response['data']['taskId'];
            $normalizedResponse['status'] = 'IN_QUEUE';
        }

        // Store granular entity value in fall entry so status/credits use correct model
        $this->createUserFall(
            auth()->id(),
            $validated['prompt'],
            $entityEnum->value,
            $normalizedResponse,
            null,
            $modelCreditCost
        );

        return $this->successResponse(__('Video generation started successfully.'));
    }

    private function handleFalSora(array $validated, EntityEnum $entityEnum, $driver, int $modelCreditCost = 0): RedirectResponse
    {
        // Decide based on entity whether this is image-to-video or text-to-video
        if (in_array($entityEnum, [
            EntityEnum::FAL_SORA2_TTV_720_4S,
            EntityEnum::FAL_SORA2_TTV_720_8S,
            EntityEnum::FAL_SORA2_TTV_720_12S,
        ], true)) {
            return $this->handleFalSoraText($validated, $entityEnum, $driver, $modelCreditCost);
        }

        if (in_array($entityEnum, [
            EntityEnum::FAL_SORA2_PRO_TTV_720_4S,
            EntityEnum::FAL_SORA2_PRO_TTV_720_8S,
            EntityEnum::FAL_SORA2_PRO_TTV_720_12S,
            EntityEnum::FAL_SORA2_PRO_TTV_1080_4S,
            EntityEnum::FAL_SORA2_PRO_TTV_1080_8S,
            EntityEnum::FAL_SORA2_PRO_TTV_1080_12S,
        ], true)) {
            return $this->handleFalSoraProText($validated, $entityEnum, $driver, $modelCreditCost);
        }

        if (in_array($entityEnum, [
            EntityEnum::FAL_SORA2_PRO_I2V_720_4S,
            EntityEnum::FAL_SORA2_PRO_I2V_720_8S,
            EntityEnum::FAL_SORA2_PRO_I2V_720_12S,
            EntityEnum::FAL_SORA2_PRO_I2V_1080_4S,
            EntityEnum::FAL_SORA2_PRO_I2V_1080_8S,
            EntityEnum::FAL_SORA2_PRO_I2V_1080_12S,
        ], true)) {
            return $this->handleFalSoraProImage($validated, $entityEnum, $driver, $modelCreditCost);
        }

        // Image-to-video flow
        $uploadedImageUrl = $this->uploadSingleFile($validated, 'image_url', true);

        $seconds    = (int) ($validated['fal_sora_duration'] ?? 4);
        $resolution = $validated['fal_sora_resolution'] ?? '720p';
        $aspect     = $validated['fal_sora_aspect_ratio'] ?? '16:9';

        try {
            $response = FalService::generate(
                'fal-ai/sora-2/image-to-video',
                [
                    'prompt'       => $validated['prompt'],
                    'image_url'    => $uploadedImageUrl,
                    'duration'     => $seconds,
                    'resolution'   => $resolution,
                    'aspect_ratio' => $aspect,
                    'model'        => 'sora-2-2025-10-06',
                    'delete_video' => false,
                ]
            );
        } catch (Exception $e) {
            return $this->errorResponse(__('Fal Sora 2 generation failed: ') . $e->getMessage());
        }

        $normalizedResponse = $response;
        if (isset($response['request_id']) && ! isset($response['status'])) {
            $normalizedResponse['status'] = 'IN_QUEUE';
        }

        $this->createUserFall(
            auth()->id(),
            $validated['prompt'],
            $entityEnum->value,
            $normalizedResponse,
            $uploadedImageUrl,
            $modelCreditCost
        );

        return $this->successResponse(__('Video generation started successfully.'));
    }

    private function handleFalSoraProText(array $validated, EntityEnum $entityEnum, $driver, int $modelCreditCost = 0): RedirectResponse
    {
        $seconds    = (int) ($validated['fal_sora_pro_ttv_duration'] ?? 4);
        $resolution = $validated['fal_sora_pro_ttv_resolution'] ?? '720p';
        $aspect     = $validated['fal_sora_pro_ttv_aspect_ratio'] ?? '16:9';

        try {
            $response = FalService::generate(
                'fal-ai/sora-2/text-to-video/pro',
                [
                    'prompt'       => $validated['prompt'],
                    'duration'     => $seconds,
                    'resolution'   => $resolution,
                    'aspect_ratio' => $aspect,
                    'model'        => 'sora-2-pro-2025-10-06',
                    'delete_video' => false,
                ]
            );
        } catch (Exception $e) {
            return $this->errorResponse(__('Fal Sora 2 Pro text-to-video generation failed: ') . $e->getMessage());
        }

        $normalizedResponse = $response;
        if (isset($response['request_id']) && ! isset($response['status'])) {
            $normalizedResponse['status'] = 'IN_QUEUE';
        }

        $this->createUserFall(
            auth()->id(),
            $validated['prompt'],
            $entityEnum->value,
            $normalizedResponse,
            null,
            $modelCreditCost
        );

        return $this->successResponse(__('Video generation started successfully.'));
    }

    private function handleFalSoraProImage(array $validated, EntityEnum $entityEnum, $driver, int $modelCreditCost = 0): RedirectResponse
    {
        $uploadedImageUrl = $this->uploadSingleFile($validated, 'image_url', true);

        $seconds    = (int) ($validated['fal_sora_pro_duration'] ?? 4);
        $resolution = $validated['fal_sora_pro_resolution'] ?? '720p';
        $aspect     = $validated['fal_sora_pro_aspect_ratio'] ?? '16:9';

        try {
            $response = FalService::generate(
                'fal-ai/sora-2/image-to-video/pro',
                [
                    'prompt'       => $validated['prompt'],
                    'image_url'    => $uploadedImageUrl,
                    'duration'     => $seconds,
                    'resolution'   => $resolution,
                    'aspect_ratio' => $aspect,
                    'model'        => 'sora-2-pro-2025-10-06',
                    'delete_video' => false,
                ]
            );
        } catch (Exception $e) {
            return $this->errorResponse(__('Fal Sora 2 Pro image-to-video generation failed: ') . $e->getMessage());
        }

        $normalizedResponse = $response;
        if (isset($response['request_id']) && ! isset($response['status'])) {
            $normalizedResponse['status'] = 'IN_QUEUE';
        }

        $this->createUserFall(
            auth()->id(),
            $validated['prompt'],
            $entityEnum->value,
            $normalizedResponse,
            $uploadedImageUrl,
            $modelCreditCost
        );

        return $this->successResponse(__('Video generation started successfully.'));
    }

    private function handleFalSoraText(array $validated, EntityEnum $entityEnum, $driver, int $modelCreditCost = 0): RedirectResponse
    {
        $seconds    = (int) ($validated['fal_sora_ttv_duration'] ?? 4);
        $resolution = $validated['fal_sora_ttv_resolution'] ?? '720p';
        $aspect     = $validated['fal_sora_ttv_aspect_ratio'] ?? '16:9';

        try {
            $response = FalService::generate(
                'fal-ai/sora-2/text-to-video',
                [
                    'prompt'       => $validated['prompt'],
                    'duration'     => $seconds,
                    'resolution'   => $resolution,
                    'aspect_ratio' => $aspect,
                    'model'        => 'sora-2-2025-10-06',
                    'delete_video' => false,
                ]
            );
        } catch (Exception $e) {
            return $this->errorResponse(__('Fal Sora 2 text-to-video generation failed: ') . $e->getMessage());
        }

        $normalizedResponse = $response;
        if (isset($response['request_id']) && ! isset($response['status'])) {
            $normalizedResponse['status'] = 'IN_QUEUE';
        }

        $this->createUserFall(
            auth()->id(),
            $validated['prompt'],
            $entityEnum->value,
            $normalizedResponse,
            null,
            $modelCreditCost
        );

        return $this->successResponse(__('Video generation started successfully.'));
    }

    private function handleWan(array $validated, EntityEnum $entityEnum, $driver, int $modelCreditCost = 0): RedirectResponse
    {
        $feature = $validated['feature'] ?? '';
        $isI2V = str_contains($feature, 'image-to-video');
        $isV2V = str_contains($feature, 'video-to-video');

        $payload = [
            'prompt'         => $validated['prompt'],
            'wan_duration'   => (int) ($validated['wan_duration'] ?? 5),
            'wan_resolution' => $validated['wan_resolution'] ?? '1080p',
        ];

        if ($isI2V) {
            $imageFile = $validated['image_url'] ?? null;
            if (! $imageFile instanceof UploadedFile) {
                return $this->errorResponse(__('Image is required for Wan 2.6 Image to Video.'));
            }
            try {
                $payload['image_url'] = KieAIService::uploadWanI2VImage($imageFile);
            } catch (RuntimeException $e) {
                return $this->errorResponse($e->getMessage());
            }
        }

        if ($isV2V) {
            $videoUrls = [];
            foreach (['wan_video_1', 'wan_video_2', 'wan_video_3'] as $field) {
                if (! empty($validated[$field]) && $validated[$field] instanceof UploadedFile) {
                    try {
                        $videoUrls[] = KieAIService::uploadWanV2VVideo($validated[$field]);
                    } catch (RuntimeException $e) {
                        return $this->errorResponse($e->getMessage());
                    }
                }
            }
            if (empty($videoUrls)) {
                return $this->errorResponse(__('At least one video is required for Wan 2.6 Video to Video.'));
            }
            if (count($videoUrls) > 3) {
                return $this->errorResponse(__('Maximum 3 videos allowed for Wan 2.6 Video to Video.'));
            }
            $payload['video_urls'] = $videoUrls;
        }

        try {
            $response = $isV2V
                ? KieAIService::generateWanV2V($payload)
                : ($isI2V
                    ? KieAIService::generateWanI2V($payload)
                    : KieAIService::generateWan($payload));
        } catch (Exception $e) {
            Log::error('Kie.ai Wan generation failed', [
                'error'   => $e->getMessage(),
                'user_id' => auth()->id(),
                'mode'    => $isV2V ? 'v2v' : ($isI2V ? 'i2v' : 'ttv'),
            ]);

            return $this->errorResponse(__('Wan 2.6 generation failed: ') . $e->getMessage());
        }

        if ($this->isErrorResponse($response)) {
            return $this->errorResponse(
                $response['error']['message'] ?? $response['message'] ?? $response['msg'] ?? __('Wan 2.6 generation failed')
            );
        }

        $normalizedResponse = $response;
        if (isset($response['data']['taskId'])) {
            $normalizedResponse['request_id'] = $response['data']['taskId'];
            $normalizedResponse['status'] = 'IN_QUEUE';
        }

        $this->createUserFall(
            auth()->id(),
            $validated['prompt'],
            $entityEnum->value,
            $normalizedResponse,
            $isI2V ? ($payload['image_url'] ?? null) : null,
            $modelCreditCost
        );

        return $this->successResponse(__('Wan 2.6 video generation started successfully.'));
    }

    private function handleGeminiOmni(array $validated, EntityEnum $entityEnum, $driver, int $modelCreditCost = 0): RedirectResponse
    {
        $prompt = trim($validated['prompt'] ?? '');
        if ($prompt === '') {
            return $this->failedGenerationResponse(__('Prompt is required for Gemini Omni Video.'), $modelCreditCost);
        }

        $payload = [
            'prompt'                  => $prompt,
            'gemini_omni_duration'    => $validated['gemini_omni_duration'] ?? '8',
            'gemini_omni_resolution'  => $validated['gemini_omni_resolution'] ?? '720p',
            'gemini_omni_aspect_ratio'=> $validated['gemini_omni_aspect_ratio'] ?? '16:9',
            'gemini_omni_audio_ids'   => $validated['gemini_omni_audio_ids'] ?? null,
            'gemini_omni_character_ids' => $validated['gemini_omni_character_ids'] ?? null,
            'gemini_omni_video_start' => $validated['gemini_omni_video_start'] ?? 0,
            'gemini_omni_video_end'   => $validated['gemini_omni_video_end'] ?? 10,
        ];

        if (isset($validated['gemini_omni_seed']) && $validated['gemini_omni_seed'] !== '' && $validated['gemini_omni_seed'] !== null) {
            $payload['gemini_omni_seed'] = $validated['gemini_omni_seed'];
        }

        $referenceImages = [];
        $rawImages = $validated['gemini_omni_image_urls'] ?? [];
        if (! is_array($rawImages)) {
            $rawImages = $rawImages ? [$rawImages] : [];
        }
        foreach (array_slice(array_values(array_filter($rawImages)), 0, 7) as $file) {
            if ($file instanceof UploadedFile) {
                try {
                    $referenceImages[] = KieAIService::uploadGeminiOmniVideoImage($file);
                } catch (RuntimeException $e) {
                    return $this->failedGenerationResponse($e->getMessage(), $modelCreditCost);
                }
            }
        }
        if ($referenceImages !== []) {
            $payload['gemini_omni_image_urls'] = $referenceImages;
        }

        $videoFile = $validated['gemini_omni_video'] ?? null;
        if ($videoFile instanceof UploadedFile) {
            try {
                $payload['gemini_omni_video_url'] = KieAIService::uploadGeminiOmniVideoSource($videoFile);
            } catch (RuntimeException $e) {
                return $this->failedGenerationResponse($e->getMessage(), $modelCreditCost);
            }
        }

        try {
            $response = KieAIService::generateGeminiOmniVideo($payload);
        } catch (Exception $e) {
            Log::error('Kie.ai Gemini Omni Video generation failed', [
                'error'   => $e->getMessage(),
                'user_id' => auth()->id(),
            ]);

            return $this->failedGenerationResponse(__('Gemini Omni Video generation failed: ') . $e->getMessage(), $modelCreditCost);
        }

        if ($this->isErrorResponse($response)) {
            return $this->failedGenerationResponse(
                $response['error']['message'] ?? $response['message'] ?? $response['msg'] ?? __('Gemini Omni Video generation failed'),
                $modelCreditCost
            );
        }

        $normalizedResponse = $response;
        if (isset($response['data']['taskId'])) {
            $normalizedResponse['request_id'] = $response['data']['taskId'];
            $normalizedResponse['status'] = 'IN_QUEUE';
        }

        $previewUrl = $payload['gemini_omni_image_urls'][0] ?? $payload['gemini_omni_video_url'] ?? null;

        $this->createUserFall(
            auth()->id(),
            $validated['prompt'] ?? null,
            $entityEnum->value,
            $normalizedResponse,
            $previewUrl,
            $modelCreditCost
        );

        return $this->successResponse(__('Gemini Omni Video generation started successfully.'));
    }

    private function handleWan27(array $validated, EntityEnum $entityEnum, $driver, int $modelCreditCost = 0): RedirectResponse
    {
        $feature = (string) ($validated['feature'] ?? EntityEnum::WAN_2_7_TEXT_TO_VIDEO->value);
        if (str_contains($feature, '2-7-r2v')) {
            return $this->handleWan27R2v($validated, $entityEnum, $modelCreditCost);
        }
        if (str_contains($feature, 'videoedit')) {
            return $this->handleWan27VideoEdit($validated, $entityEnum, $modelCreditCost);
        }
        if (str_contains($feature, 'image-to-video')) {
            return $this->handleWan27ImageToVideo($validated, $entityEnum, $modelCreditCost);
        }

        return $this->handleWan27TextToVideo($validated, $entityEnum, $modelCreditCost);
    }

    private function handleWan27TextToVideo(array $validated, EntityEnum $entityEnum, int $modelCreditCost = 0): RedirectResponse
    {
        $duration = (int) ($validated['wan27_duration'] ?? 5);
        if ($duration < 2 || $duration > 15) {
            return $this->failedGenerationResponse(__('Duration must be between 2 and 15 seconds for Wan 2.7.'), $modelCreditCost);
        }

        $prompt = trim($validated['prompt'] ?? '');
        if ($prompt === '') {
            return $this->failedGenerationResponse(__('Prompt is required for Wan 2.7 Text to Video.'), $modelCreditCost);
        }

        $payload = [
            'feature'               => $validated['feature'] ?? EntityEnum::WAN_2_7_TEXT_TO_VIDEO->value,
            'prompt'                => $prompt,
            'wan27_duration'        => $duration,
            'wan27_resolution'      => $validated['wan27_resolution'] ?? '1080p',
            'wan27_ratio'           => $validated['wan27_ratio'] ?? '16:9',
            'wan27_negative_prompt' => $validated['wan27_negative_prompt'] ?? '',
            'wan27_watermark'       => $validated['wan27_watermark'] ?? false,
        ];

        if (isset($validated['wan27_seed']) && $validated['wan27_seed'] !== '' && $validated['wan27_seed'] !== null) {
            $payload['wan27_seed'] = $validated['wan27_seed'];
        }

        $audioFile = $validated['wan27_audio_url'] ?? null;
        if ($audioFile instanceof UploadedFile) {
            try {
                $payload['wan27_audio_url'] = KieAIService::uploadWan27Audio($audioFile);
            } catch (RuntimeException $e) {
                return $this->failedGenerationResponse($e->getMessage(), $modelCreditCost);
            }
        }

        try {
            $response = KieAIService::generateWan27TextToVideo($payload);
        } catch (Exception $e) {
            Log::error('Kie.ai Wan 2.7 generation failed', [
                'error'   => $e->getMessage(),
                'user_id' => auth()->id(),
            ]);

            return $this->failedGenerationResponse(__('Wan 2.7 generation failed: ') . $e->getMessage(), $modelCreditCost);
        }

        if ($this->isErrorResponse($response)) {
            return $this->failedGenerationResponse(
                $response['error']['message'] ?? $response['message'] ?? $response['msg'] ?? __('Wan 2.7 generation failed'),
                $modelCreditCost
            );
        }

        $normalizedResponse = $response;
        if (isset($response['data']['taskId'])) {
            $normalizedResponse['request_id'] = $response['data']['taskId'];
            $normalizedResponse['status'] = 'IN_QUEUE';
        }

        $this->createUserFall(
            auth()->id(),
            $validated['prompt'] ?? null,
            $entityEnum->value,
            $normalizedResponse,
            null,
            $modelCreditCost
        );

        return $this->successResponse(__('Wan 2.7 video generation started successfully.'));
    }

    private function handleWan27ImageToVideo(array $validated, EntityEnum $entityEnum, int $modelCreditCost = 0): RedirectResponse
    {
        $duration = (int) ($validated['wan27_duration'] ?? 5);
        if ($duration < 2 || $duration > 15) {
            return $this->failedGenerationResponse(__('Duration must be between 2 and 15 seconds for Wan 2.7.'), $modelCreditCost);
        }

        $prompt = trim($validated['prompt'] ?? '');
        if ($prompt === '') {
            return $this->failedGenerationResponse(__('Prompt is required for Wan 2.7 Image to Video.'), $modelCreditCost);
        }

        $payload = [
            'feature'               => $validated['feature'] ?? EntityEnum::WAN_2_7_IMAGE_TO_VIDEO->value,
            'prompt'                => $prompt,
            'wan27_duration'        => $duration,
            'wan27_resolution'      => $validated['wan27_resolution'] ?? '1080p',
            'wan27_negative_prompt' => $validated['wan27_negative_prompt'] ?? '',
            'wan27_watermark'       => $validated['wan27_watermark'] ?? false,
        ];

        if (isset($validated['wan27_seed']) && $validated['wan27_seed'] !== '' && $validated['wan27_seed'] !== null) {
            $payload['wan27_seed'] = $validated['wan27_seed'];
        }

        $firstFrame = $validated['wan27_first_frame_url'] ?? null;
        if ($firstFrame instanceof UploadedFile) {
            try {
                $payload['wan27_first_frame_url'] = KieAIService::uploadWan27I2VImage($firstFrame);
            } catch (RuntimeException $e) {
                return $this->failedGenerationResponse($e->getMessage(), $modelCreditCost);
            }
        }

        $lastFrame = $validated['wan27_last_frame_url'] ?? null;
        if ($lastFrame instanceof UploadedFile) {
            try {
                $payload['wan27_last_frame_url'] = KieAIService::uploadWan27I2VImage($lastFrame);
            } catch (RuntimeException $e) {
                return $this->failedGenerationResponse($e->getMessage(), $modelCreditCost);
            }
        }

        $firstClip = $validated['wan27_first_clip_url'] ?? null;
        if ($firstClip instanceof UploadedFile) {
            try {
                $payload['wan27_first_clip_url'] = KieAIService::uploadWan27I2VClip($firstClip);
            } catch (RuntimeException $e) {
                return $this->failedGenerationResponse($e->getMessage(), $modelCreditCost);
            }
        }

        $drivingAudio = $validated['wan27_driving_audio_url'] ?? null;
        if ($drivingAudio instanceof UploadedFile) {
            try {
                $payload['wan27_driving_audio_url'] = KieAIService::uploadWan27DrivingAudio($drivingAudio);
            } catch (RuntimeException $e) {
                return $this->failedGenerationResponse($e->getMessage(), $modelCreditCost);
            }
        }

        try {
            $response = KieAIService::generateWan27ImageToVideo($payload);
        } catch (Exception $e) {
            Log::error('Kie.ai Wan 2.7 Image to Video generation failed', [
                'error'   => $e->getMessage(),
                'user_id' => auth()->id(),
            ]);

            return $this->failedGenerationResponse(__('Wan 2.7 generation failed: ') . $e->getMessage(), $modelCreditCost);
        }

        if ($this->isErrorResponse($response)) {
            return $this->failedGenerationResponse(
                $response['error']['message'] ?? $response['message'] ?? $response['msg'] ?? __('Wan 2.7 generation failed'),
                $modelCreditCost
            );
        }

        $normalizedResponse = $response;
        if (isset($response['data']['taskId'])) {
            $normalizedResponse['request_id'] = $response['data']['taskId'];
            $normalizedResponse['status'] = 'IN_QUEUE';
        }

        $imageUrl = $payload['wan27_first_frame_url'] ?? $payload['wan27_last_frame_url'] ?? null;

        $this->createUserFall(
            auth()->id(),
            $validated['prompt'] ?? null,
            $entityEnum->value,
            $normalizedResponse,
            $imageUrl,
            $modelCreditCost
        );

        return $this->successResponse(__('Wan 2.7 video generation started successfully.'));
    }

    private function handleWan27R2v(array $validated, EntityEnum $entityEnum, int $modelCreditCost = 0): RedirectResponse
    {
        $duration = (int) ($validated['wan27_duration'] ?? 5);
        if ($duration < 2 || $duration > 10) {
            return $this->failedGenerationResponse(__('Duration must be between 2 and 10 seconds for Wan 2.7 Reference to Video.'), $modelCreditCost);
        }

        $prompt = trim($validated['prompt'] ?? '');
        if ($prompt === '') {
            return $this->failedGenerationResponse(__('Prompt is required for Wan 2.7 Reference to Video.'), $modelCreditCost);
        }

        $payload = [
            'feature'               => $validated['feature'] ?? EntityEnum::WAN_2_7_R2V->value,
            'prompt'                => $prompt,
            'wan27_duration'        => $duration,
            'wan27_resolution'      => $validated['wan27_resolution'] ?? '1080p',
            'wan27_ratio'           => $validated['wan27_ratio'] ?? '16:9',
            'wan27_negative_prompt' => $validated['wan27_negative_prompt'] ?? '',
            'wan27_watermark'       => $validated['wan27_watermark'] ?? false,
        ];

        if (isset($validated['wan27_seed']) && $validated['wan27_seed'] !== '' && $validated['wan27_seed'] !== null) {
            $payload['wan27_seed'] = $validated['wan27_seed'];
        }

        $referenceImages = [];
        $rawImages = $validated['wan27_reference_image'] ?? [];
        if (! is_array($rawImages)) {
            $rawImages = $rawImages ? [$rawImages] : [];
        }
        foreach (array_slice($rawImages, 0, 5) as $file) {
            if ($file instanceof UploadedFile) {
                try {
                    $referenceImages[] = KieAIService::uploadWan27R2VImage($file);
                } catch (RuntimeException $e) {
                    return $this->failedGenerationResponse($e->getMessage(), $modelCreditCost);
                }
            }
        }
        if ($referenceImages !== []) {
            $payload['wan27_reference_image'] = $referenceImages;
        }

        $referenceVideos = [];
        $rawVideos = $validated['wan27_reference_video'] ?? [];
        if (! is_array($rawVideos)) {
            $rawVideos = $rawVideos ? [$rawVideos] : [];
        }
        foreach (array_slice($rawVideos, 0, 5) as $file) {
            if ($file instanceof UploadedFile) {
                try {
                    $referenceVideos[] = KieAIService::uploadWan27R2VVideo($file);
                } catch (RuntimeException $e) {
                    return $this->failedGenerationResponse($e->getMessage(), $modelCreditCost);
                }
            }
        }
        if ($referenceVideos !== []) {
            $payload['wan27_reference_video'] = $referenceVideos;
        }

        if (count($referenceImages) + count($referenceVideos) < 1) {
            return $this->failedGenerationResponse(__('At least one reference image or reference video is required.'), $modelCreditCost);
        }

        $firstFrame = $validated['wan27_first_frame'] ?? null;
        if ($firstFrame instanceof UploadedFile) {
            try {
                $payload['wan27_first_frame'] = KieAIService::uploadWan27R2VFirstFrame($firstFrame);
            } catch (RuntimeException $e) {
                return $this->failedGenerationResponse($e->getMessage(), $modelCreditCost);
            }
        }

        $referenceVoice = $validated['wan27_reference_voice'] ?? null;
        if ($referenceVoice instanceof UploadedFile) {
            try {
                $payload['wan27_reference_voice'] = KieAIService::uploadWan27R2VVoice($referenceVoice);
            } catch (RuntimeException $e) {
                return $this->failedGenerationResponse($e->getMessage(), $modelCreditCost);
            }
        }

        try {
            $response = KieAIService::generateWan27R2v($payload);
        } catch (Exception $e) {
            Log::error('Kie.ai Wan 2.7 Reference to Video generation failed', [
                'error'   => $e->getMessage(),
                'user_id' => auth()->id(),
            ]);

            return $this->failedGenerationResponse(__('Wan 2.7 generation failed: ') . $e->getMessage(), $modelCreditCost);
        }

        if ($this->isErrorResponse($response)) {
            return $this->failedGenerationResponse(
                $response['error']['message'] ?? $response['message'] ?? $response['msg'] ?? __('Wan 2.7 generation failed'),
                $modelCreditCost
            );
        }

        $normalizedResponse = $response;
        if (isset($response['data']['taskId'])) {
            $normalizedResponse['request_id'] = $response['data']['taskId'];
            $normalizedResponse['status'] = 'IN_QUEUE';
        }

        $imageUrl = $payload['wan27_first_frame'] ?? ($referenceImages[0] ?? null);

        $this->createUserFall(
            auth()->id(),
            $validated['prompt'] ?? null,
            $entityEnum->value,
            $normalizedResponse,
            $imageUrl,
            $modelCreditCost
        );

        return $this->successResponse(__('Wan 2.7 video generation started successfully.'));
    }

    private function handleWan27VideoEdit(array $validated, EntityEnum $entityEnum, int $modelCreditCost = 0): RedirectResponse
    {
        $videoFile = $validated['wan27_video'] ?? null;
        if (! $videoFile instanceof UploadedFile) {
            return $this->failedGenerationResponse(__('Source video is required for Wan 2.7 Video Edit.'), $modelCreditCost);
        }

        $videoEditDurationConfig = $this->getVideoDurationValidationConfig('wan27-video-edit');
        if ($videoEditDurationConfig !== null) {
            $videoPath = $videoFile->getRealPath();
            $videoUrl = request()->input('wan27_video_url') ?: request()->input('video_url');
            $knownDuration = request()->input('wan27_video_known_duration');
            $knownDuration = is_numeric($knownDuration) ? (float) $knownDuration : null;
            if (is_string($videoPath) && $videoPath !== '') {
                $durationError = $this->validateVideoDurationWithConfig(
                    $videoPath,
                    $videoEditDurationConfig,
                    null,
                    is_string($videoUrl) ? $videoUrl : null,
                    $knownDuration
                );
                if ($durationError !== null) {
                    return $this->failedGenerationResponse($durationError, $modelCreditCost);
                }
            }
        }

        $duration = (int) ($validated['wan27_duration'] ?? 5);
        if ($duration !== 0 && ($duration < 2 || $duration > 10)) {
            return $this->failedGenerationResponse(__('Output duration must be 0 (full video) or between 2 and 10 seconds.'), $modelCreditCost);
        }

        $payload = [
            'feature'               => $validated['feature'] ?? EntityEnum::WAN_2_7_VIDEO_EDIT->value,
            'wan27_duration'        => $duration,
            'wan27_resolution'      => $validated['wan27_resolution'] ?? '1080p',
            'wan27_ratio'           => $validated['wan27_ratio'] ?? '16:9',
            'wan27_negative_prompt' => $validated['wan27_negative_prompt'] ?? '',
            'wan27_audio_setting'   => $validated['wan27_audio_setting'] ?? 'auto',
            'wan27_watermark'       => $validated['wan27_watermark'] ?? false,
        ];

        $prompt = trim($validated['prompt'] ?? '');
        if ($prompt !== '') {
            $payload['prompt'] = $prompt;
        }

        if (isset($validated['wan27_seed']) && $validated['wan27_seed'] !== '' && $validated['wan27_seed'] !== null) {
            $payload['wan27_seed'] = $validated['wan27_seed'];
        }

        try {
            $payload['wan27_video_url'] = KieAIService::uploadWan27VideoEditVideo($videoFile);
        } catch (RuntimeException $e) {
            return $this->failedGenerationResponse($e->getMessage(), $modelCreditCost);
        }

        $referenceImage = $validated['wan27_reference_image'] ?? null;
        if ($referenceImage instanceof UploadedFile) {
            try {
                $payload['wan27_reference_image'] = KieAIService::uploadWan27VideoEditReferenceImage($referenceImage);
            } catch (RuntimeException $e) {
                return $this->failedGenerationResponse($e->getMessage(), $modelCreditCost);
            }
        }

        try {
            $response = KieAIService::generateWan27VideoEdit($payload);
        } catch (Exception $e) {
            Log::error('Kie.ai Wan 2.7 Video Edit generation failed', [
                'error'   => $e->getMessage(),
                'user_id' => auth()->id(),
            ]);

            return $this->failedGenerationResponse(__('Wan 2.7 generation failed: ') . $e->getMessage(), $modelCreditCost);
        }

        if ($this->isErrorResponse($response)) {
            return $this->failedGenerationResponse(
                $response['error']['message'] ?? $response['message'] ?? $response['msg'] ?? __('Wan 2.7 generation failed'),
                $modelCreditCost
            );
        }

        $normalizedResponse = $response;
        if (isset($response['data']['taskId'])) {
            $normalizedResponse['request_id'] = $response['data']['taskId'];
            $normalizedResponse['status'] = 'IN_QUEUE';
        }

        $this->createUserFall(
            auth()->id(),
            $validated['prompt'] ?? null,
            $entityEnum->value,
            $normalizedResponse,
            $payload['wan27_reference_image'] ?? null,
            $modelCreditCost
        );

        return $this->successResponse(__('Wan 2.7 video generation started successfully.'));
    }

    private function handleInfinitalk(array $validated, EntityEnum $entityEnum, $driver, int $modelCreditCost = 0): RedirectResponse
    {
        $imageFile = $validated['image_url'] ?? null;
        $audioFile = $validated['audio_url'] ?? null;
        if (! $imageFile) {
            return $this->errorResponse(__('Image is required for Infinitalk From Audio.'));
        }
        if (! $audioFile) {
            return $this->errorResponse(__('Audio is required for Infinitalk From Audio.'));
        }

        $uploadedImageUrl = $this->uploadSingleFile($validated, 'image_url', true);
        $uploadedAudioUrl = $this->uploadSingleFile($validated, 'audio_url', true);
        if (! $uploadedImageUrl) {
            return $this->errorResponse(__('Failed to upload image.'));
        }
        if (! $uploadedAudioUrl) {
            return $this->errorResponse(__('Failed to upload audio.'));
        }

        $payload = [
            'prompt'               => $validated['prompt'],
            'image_url'            => $uploadedImageUrl,
            'audio_url'            => $uploadedAudioUrl,
            'infinitalk_resolution' => $validated['infinitalk_resolution'] ?? '720p',
        ];

        try {
            $response = KieAIService::generateInfinitalk($payload);
        } catch (Exception $e) {
            Log::error('Kie.ai Infinitalk generation failed', [
                'error'   => $e->getMessage(),
                'user_id' => auth()->id(),
            ]);

            return $this->errorResponse(__('Infinitalk generation failed: ') . $e->getMessage());
        }

        if ($this->isErrorResponse($response)) {
            return $this->errorResponse(
                $response['error']['message'] ?? $response['message'] ?? $response['msg'] ?? __('Infinitalk generation failed')
            );
        }

        $normalizedResponse = $response;
        if (isset($response['data']['taskId'])) {
            $normalizedResponse['request_id'] = $response['data']['taskId'];
            $normalizedResponse['status'] = 'IN_QUEUE';
        }

        $this->createUserFall(
            auth()->id(),
            $validated['prompt'],
            $entityEnum->value,
            $normalizedResponse,
            null,
            $modelCreditCost
        );

        return $this->successResponse(__('Infinitalk video generation started successfully.'));
    }

    private function handleKlingAiAvatar(array $validated, EntityEnum $entityEnum, $driver, int $modelCreditCost = 0): RedirectResponse
    {
        $feature = $validated['feature'] ?? '';
        $isPro = $feature === EntityEnum::KLING_AI_AVATAR_PRO->value;
        $model = $isPro ? 'kling/ai-avatar-pro' : 'kling/ai-avatar-standard';

        $imageFile = $validated['image_url'] ?? null;
        $audioFile = $validated['audio_url'] ?? null;
        if (! $imageFile) {
            return $this->errorResponse(__('Image is required for Kling AI Avatar.'));
        }
        if (! $audioFile) {
            return $this->errorResponse(__('Audio is required for Kling AI Avatar.'));
        }

        $uploadedImageUrl = $this->uploadSingleFile($validated, 'image_url', true);
        $uploadedAudioUrl = $this->uploadSingleFile($validated, 'audio_url', true);
        if (! $uploadedImageUrl) {
            return $this->errorResponse(__('Failed to upload image.'));
        }
        if (! $uploadedAudioUrl) {
            return $this->errorResponse(__('Failed to upload audio.'));
        }

        $payload = [
            'model'     => $model,
            'prompt'    => $validated['prompt'] ?? '',
            'image_url' => $uploadedImageUrl,
            'audio_url' => $uploadedAudioUrl,
        ];

        try {
            $response = KieAIService::generateKlingAiAvatar($payload);
        } catch (Exception $e) {
            Log::error('Kie.ai Kling AI Avatar generation failed', [
                'error'   => $e->getMessage(),
                'user_id' => auth()->id(),
            ]);

            return $this->errorResponse(__('Kling AI Avatar generation failed: ') . $e->getMessage());
        }

        if ($this->isErrorResponse($response)) {
            return $this->errorResponse(
                $response['error']['message'] ?? $response['message'] ?? $response['msg'] ?? __('Kling AI Avatar generation failed')
            );
        }

        // Kie.ai returns: {"code":200,"msg":"success","data":{"taskId":"...","recordId":"..."}}
        $normalizedResponse = $response;
        if (isset($response['data']['taskId'])) {
            $normalizedResponse['request_id'] = $response['data']['taskId'];
            $normalizedResponse['status'] = 'IN_QUEUE';
            if (isset($response['data']['recordId'])) {
                $normalizedResponse['response_url'] = $response['data']['recordId'];
            }
        }

        $this->createUserFall(
            auth()->id(),
            $validated['prompt'] ?? '',
            $entityEnum->value,
            $normalizedResponse,
            null,
            $modelCreditCost
        );

        return $this->successResponse(__('Kling AI Avatar video generation started successfully.'));
    }

    private function handleKlingMotionControl(array $validated, EntityEnum $entityEnum, $driver, int $modelCreditCost = 0): RedirectResponse
    {
        try {
            $imageFile = $validated['image_url'] ?? null;
            $videoFile = $validated['kling26_video'] ?? null;

            // Prefer direct URLs when present in payload.
            $directImageUrl = request()->input('input_urls.0') ?: request()->input('image_url');
            $directVideoUrl = request()->input('video_urls.0') ?: request()->input('kling26_video_url');
            $directImageUrl = is_string($directImageUrl) && filter_var($directImageUrl, FILTER_VALIDATE_URL) ? $directImageUrl : null;
            $directVideoUrl = is_string($directVideoUrl) && filter_var($directVideoUrl, FILTER_VALIDATE_URL) ? $directVideoUrl : null;

            $uploadedImageUrl = $directImageUrl;
            $uploadedVideoUrl = $directVideoUrl;

            // If direct URLs are not provided, upload motion-control media via dedicated helper.
            if ((! $uploadedImageUrl && $imageFile) || (! $uploadedVideoUrl && $videoFile)) {
                $batchUploads = $this->uploadKlingMotionControlMedia($validated);
                $uploadedImageUrl = $uploadedImageUrl ?: ($batchUploads['image_url'] ?? null);
                $uploadedVideoUrl = $uploadedVideoUrl ?: ($batchUploads['kling26_video'] ?? null);
            }

            if (! $uploadedImageUrl) {
                return $this->errorResponse(__('Reference image is required for Kling 2.6 Motion Control.'));
            }
            if (! $uploadedVideoUrl) {
                return $this->errorResponse(__('Reference video is required for Kling 2.6 Motion Control.'));
            }
        } catch (Exception $e) {
            Log::error('Kling motion-control media preparation failed', [
                'error'   => $e->getMessage(),
                'user_id' => auth()->id(),
            ]);

            return $this->errorResponse(__('Failed to prepare media for Kling 2.6 Motion Control.'));
        }

        $payload = [
            'prompt'                => $validated['prompt'],
            'image_url'             => $uploadedImageUrl,
            'input_urls'            => [$uploadedImageUrl],
            'kling26_video_url'     => $uploadedVideoUrl,
            'video_urls'            => [$uploadedVideoUrl],
            'character_orientation' => $validated['character_orientation'] ?? 'image',
            'kling26_mode'          => $validated['kling26_mode'] ?? '720p',
        ];

        try {
            $response = KieAIService::generateKlingMotionControl($payload);
        } catch (Exception $e) {
            Log::error('Kie.ai Kling 2.6 Motion Control generation failed', [
                'error'   => $e->getMessage(),
                'user_id' => auth()->id(),
            ]);

            return $this->errorResponse(__('Kling 2.6 Motion Control generation failed: ') . $e->getMessage());
        }

        if ($this->isErrorResponse($response)) {
            return $this->errorResponse(
                $response['error']['message'] ?? $response['message'] ?? $response['msg'] ?? __('Kling 2.6 Motion Control generation failed')
            );
        }

        $normalizedResponse = $response;
        if (isset($response['data']['taskId'])) {
            $normalizedResponse['request_id'] = $response['data']['taskId'];
            $normalizedResponse['status'] = 'IN_QUEUE';
        }

        $this->createUserFall(
            auth()->id(),
            $validated['prompt'],
            $entityEnum->value,
            $normalizedResponse,
            $uploadedImageUrl,
            $modelCreditCost
        );

        return $this->successResponse(__('Kling 2.6 Motion Control video generation started successfully.'));
    }

    private function handleKling3Video(array $validated, EntityEnum $entityEnum, $driver, int $modelCreditCost = 0): RedirectResponse
    {
        $totalSeconds = 0.0;
        $hasShots = ! empty($validated['kling3_shots']) && is_array($validated['kling3_shots']);
        if ($hasShots) {
            foreach ($validated['kling3_shots'] as $shot) {
                $totalSeconds += (float) ($shot['duration'] ?? 0);
            }
        }

        // Fallback to 5s if no valid durations provided
        if ($totalSeconds <= 0) {
            $totalSeconds = 5.0;
        }

        if ($totalSeconds <= 0) {
            return $this->errorResponse(__('Please provide a valid duration (in seconds) for Kling 3.'));
        }

        $kling3Shots = $validated['kling3_shots'] ?? [];
        $shotCount = is_array($kling3Shots) ? count($kling3Shots) : 0;
        $multiToggle = ! empty($validated['multi_shots']);
        // Treat as true multi-shots only when toggle is ON and there are at least 2 scenes.
        $isMultiShots = $multiToggle && $shotCount > 1;

        // Optional global Kling elements (outside scenes)
        $klingElementsPayload = [];
        $rawElements = request()->input('kling_elements', []);
        $rawElementMedia = request()->file('kling_elements_media', []);
        if (is_array($rawElements) && ! empty($rawElements)) {
            foreach ($rawElements as $idx => $element) {
                $name = trim((string) ($element['name'] ?? ''));
                $description = trim((string) ($element['description'] ?? ''));
                $images = [];
                $videos = [];
                if (isset($rawElementMedia[$idx])) {
                    $files = $rawElementMedia[$idx];
                    if (! is_array($files)) {
                        $files = [$files];
                    }
                    foreach (array_slice($files, 0, 4) as $file) {
                        if (! $file instanceof \Illuminate\Http\UploadedFile) {
                            continue;
                        }
                        $mime = $file->getMimeType() ?? '';

                        try {
                            // Upload element media to KIE (kieai.redpandaai.co), same as other Kie-backed models.
                            if (str_starts_with($mime, 'video/')) {
                                $videos[] = KieAIService::uploadFileStream($file, 'videos/kling-3-elements', 50 * 1024 * 1024);
                            } elseif (str_starts_with($mime, 'image/')) {
                                $images[] = KieAIService::uploadFileStream($file, 'images/kling-3-elements', 10 * 1024 * 1024);
                            }
                        } catch (Exception $e) {
                            Log::error('Kling 3 element media upload to KIE failed', [
                                'error'   => $e->getMessage(),
                                'user_id' => auth()->id(),
                            ]);

                            return $this->errorResponse(__('Failed to upload element media: ') . $e->getMessage());
                        }
                    }
                }
                if ($name === '' && $description === '' && empty($images) && empty($videos)) {
                    continue;
                }
                $entry = ['name' => $name];
                if ($description !== '') {
                    $entry['description'] = $description;
                }
                if (! empty($images)) {
                    $entry['element_input_urls'] = array_values($images);
                }
                if (! empty($videos)) {
                    $entry['element_input_video_urls'] = [reset($videos)];
                }
                $klingElementsPayload[] = $entry;
            }
        }

        $payload = [
            'prompt'               => $validated['prompt'] ?? '',
            'duration'             => $totalSeconds,
            'aspect_ratio'         => $validated['aspect_ratio'] ?? '16:9',
            'feature'              => $validated['feature'] ?? $entityEnum->value,
            // Explicit sound flag from the form (checkbox); this must override
            // any inference from the feature slug so that no-audio variants
            // correctly send sound = false.
            'sound'                => $validated['sound'] ?? false,
            'multi_shots'          => $isMultiShots,
            'kling3_shots'         => $kling3Shots,
        ];

        if (! empty($klingElementsPayload)) {
            $payload['kling_elements'] = $klingElementsPayload;
        }

        // Optional start/end frame images
        $imageUrl = null;
        $imageTailUrl = null;
        if (! empty($validated['image_url'])) {
            $imageUrl = $this->uploadSingleFile($validated, 'image_url', true);
        }
        if (! empty($validated['image_tail_url'])) {
            $imageTailUrl = $this->uploadSingleFile($validated, 'image_tail_url', true);
        }
        if ($imageUrl) {
            $payload['image_url'] = $imageUrl;
        }
        if ($imageTailUrl) {
            $payload['image_tail_url'] = $imageTailUrl;
        }

        try {
            $response = KieAIService::generateKling3Video($payload);
        } catch (Exception $e) {
            Log::error('Kie.ai Kling 3 Video generation failed', [
                'error'   => $e->getMessage(),
                'user_id' => auth()->id(),
            ]);

            return $this->errorResponse(__('Kling 3 Video generation failed: ') . $e->getMessage());
        }

        if ($this->isErrorResponse($response)) {
            return $this->errorResponse(
                $response['error']['message'] ?? $response['message'] ?? $response['msg'] ?? __('Kling 3 Video generation failed')
            );
        }

        $normalizedResponse = $response;
        if (isset($response['data']['taskId'])) {
            $normalizedResponse['request_id'] = $response['data']['taskId'];
            $normalizedResponse['status'] = $response['data']['status'] ?? 'IN_QUEUE';
        }

        $this->createUserFall(
            auth()->id(),
            $validated['prompt'] ?? '',
            $entityEnum->value,
            $normalizedResponse,
            null,
            $modelCreditCost
        );

        return $this->successResponse(__('Kling 3 Video generation started successfully.'));
    }

    private function handleBytedanceV1Pro(array $validated, EntityEnum $entityEnum, $driver, int $modelCreditCost = 0): RedirectResponse
    {
        $feature = $validated['feature'] ?? '';

        // Image-to-Video
        if (str_contains($feature, 'image-to-video')) {
            $imageFile = $validated['image_url'] ?? null;
            if (! $imageFile) {
                return $this->errorResponse(__('Image is required for Bytedance V1 Pro Image to Video.'));
            }

            $uploadedImageUrl = $this->uploadSingleFile($validated, 'image_url', true);
            if (! $uploadedImageUrl) {
                return $this->errorResponse(__('Failed to upload image.'));
            }

            $payload = [
                'prompt'                      => $validated['prompt'],
                'image_url'                   => $uploadedImageUrl,
                'bytedance_duration'          => (int) ($validated['bytedance_duration'] ?? 5),
                'bytedance_resolution'        => $validated['bytedance_resolution'] ?? '720p',
                'bytedance_seed'              => $validated['bytedance_seed'] ?? -1,
                'bytedance_enable_safety_checker' => $validated['bytedance_enable_safety_checker'] ?? 'true',
            ];

            try {
                $response = KieAIService::generateBytedanceV1ProImageToVideo($payload);
            } catch (Exception $e) {
                Log::error('Kie.ai Bytedance V1 Pro Image to Video generation failed', [
                    'error'   => $e->getMessage(),
                    'user_id' => auth()->id(),
                ]);

                return $this->errorResponse(__('Bytedance V1 Pro Image to Video generation failed: ') . $e->getMessage());
            }

            if ($this->isErrorResponse($response)) {
                return $this->errorResponse(
                    $response['error']['message'] ?? $response['message'] ?? $response['msg'] ?? __('Bytedance V1 Pro Image to Video generation failed')
                );
            }

            $normalizedResponse = $response;
            if (isset($response['data']['taskId'])) {
                $normalizedResponse['request_id'] = $response['data']['taskId'];
                $normalizedResponse['status'] = 'IN_QUEUE';
            }

            $this->createUserFall(
                auth()->id(),
                $validated['prompt'],
                $entityEnum->value,
                $normalizedResponse,
                $uploadedImageUrl,
                $modelCreditCost
            );

            return $this->successResponse(__('Bytedance V1 Pro Image to Video generation started successfully.'));
        }

        // Text-to-Video
        $payload = [
            'prompt'                      => $validated['prompt'],
            'bytedance_aspect_ratio'      => $validated['bytedance_aspect_ratio'] ?? '16:9',
            'bytedance_duration'          => (int) ($validated['bytedance_duration'] ?? 5),
            'bytedance_resolution'        => $validated['bytedance_resolution'] ?? '720p',
            'bytedance_camera_fixed'      => $validated['bytedance_camera_fixed'] ?? 'false',
            'bytedance_seed'              => $validated['bytedance_seed'] ?? -1,
            'bytedance_enable_safety_checker' => $validated['bytedance_enable_safety_checker'] ?? 'true',
        ];

        try {
            $response = KieAIService::generateBytedanceV1ProTextToVideo($payload);
        } catch (Exception $e) {
            Log::error('Kie.ai Bytedance V1 Pro Text to Video generation failed', [
                'error'   => $e->getMessage(),
                'user_id' => auth()->id(),
            ]);

            return $this->errorResponse(__('Bytedance V1 Pro Text to Video generation failed: ') . $e->getMessage());
        }

        if ($this->isErrorResponse($response)) {
            return $this->errorResponse(
                $response['error']['message'] ?? $response['message'] ?? $response['msg'] ?? __('Bytedance V1 Pro Text to Video generation failed')
            );
        }

        $normalizedResponse = $response;
        if (isset($response['data']['taskId'])) {
            $normalizedResponse['request_id'] = $response['data']['taskId'];
            $normalizedResponse['status'] = 'IN_QUEUE';
        }

        $this->createUserFall(
            auth()->id(),
            $validated['prompt'],
            $entityEnum->value,
            $normalizedResponse,
            null,
            $modelCreditCost
        );

        return $this->successResponse(__('Bytedance V1 Pro Text to Video generation started successfully.'));
    }

    private function handleBytedanceV1ProFast(array $validated, EntityEnum $entityEnum, $driver, int $modelCreditCost = 0): RedirectResponse
    {
        $imageFile = $validated['image_url'] ?? null;
        if (! $imageFile) {
            return $this->errorResponse(__('Image is required for Bytedance V1 Pro Fast Image to Video.'));
        }

        $uploadedImageUrl = $this->uploadSingleFile($validated, 'image_url', true);
        if (! $uploadedImageUrl) {
            return $this->errorResponse(__('Failed to upload image.'));
        }

        $payload = [
            'prompt'                    => $validated['prompt'],
            'image_url'                 => $uploadedImageUrl,
            'bytedance_fast_duration'   => (int) ($validated['bytedance_fast_duration'] ?? 5),
            'bytedance_fast_resolution' => $validated['bytedance_fast_resolution'] ?? '720p',
        ];

        try {
            $response = KieAIService::generateBytedanceV1ProFastImageToVideo($payload);
        } catch (Exception $e) {
            Log::error('Kie.ai Bytedance V1 Pro Fast Image to Video generation failed', [
                'error'   => $e->getMessage(),
                'user_id' => auth()->id(),
            ]);

            return $this->errorResponse(__('Bytedance V1 Pro Fast Image to Video generation failed: ') . $e->getMessage());
        }

        if ($this->isErrorResponse($response)) {
            return $this->errorResponse(
                $response['error']['message'] ?? $response['message'] ?? $response['msg'] ?? __('Bytedance V1 Pro Fast Image to Video generation failed')
            );
        }

        $normalizedResponse = $response;
        if (isset($response['data']['taskId'])) {
            $normalizedResponse['request_id'] = $response['data']['taskId'];
            $normalizedResponse['status'] = 'IN_QUEUE';
        }

        $this->createUserFall(
            auth()->id(),
            $validated['prompt'],
            $entityEnum->value,
            $normalizedResponse,
            $uploadedImageUrl,
            $modelCreditCost
        );

        return $this->successResponse(__('Bytedance V1 Pro Fast Image to Video generation started successfully.'));
    }

    private function handleBytedanceV1Lite(array $validated, EntityEnum $entityEnum, $driver, int $modelCreditCost = 0): RedirectResponse
    {
        $feature = $validated['feature'] ?? '';

        // Image-to-Video
        if (str_contains($feature, 'image-to-video')) {
            $imageFile = $validated['image_url'] ?? null;
            if (! $imageFile) {
                return $this->errorResponse(__('Image is required for Bytedance V1 Lite Image to Video.'));
            }

            $uploadedImageUrl = $this->uploadSingleFile($validated, 'image_url', true);
            if (! $uploadedImageUrl) {
                return $this->errorResponse(__('Failed to upload image.'));
            }

            $payload = [
                'prompt'                      => $validated['prompt'],
                'image_url'                   => $uploadedImageUrl,
                'bytedance_lite_duration'     => (int) ($validated['bytedance_lite_duration'] ?? 5),
                'bytedance_lite_resolution'   => $validated['bytedance_lite_resolution'] ?? '720p',
                'bytedance_lite_camera_fixed' => $validated['bytedance_lite_camera_fixed'] ?? 'false',
                'bytedance_lite_seed'         => $validated['bytedance_lite_seed'] ?? -1,
            ];
            if (isset($validated['end_image_url']) && $validated['end_image_url']) {
                $endImageUrl = $this->uploadSingleFile($validated, 'end_image_url', true);
                if ($endImageUrl) {
                    $payload['end_image_url'] = $endImageUrl;
                }
            }

            try {
                $response = KieAIService::generateBytedanceV1LiteImageToVideo($payload);
            } catch (Exception $e) {
                Log::error('Kie.ai Bytedance V1 Lite Image to Video generation failed', [
                    'error'   => $e->getMessage(),
                    'user_id' => auth()->id(),
                ]);

                return $this->errorResponse(__('Bytedance V1 Lite Image to Video generation failed: ') . $e->getMessage());
            }

            if ($this->isErrorResponse($response)) {
                return $this->errorResponse(
                    $response['error']['message'] ?? $response['message'] ?? $response['msg'] ?? __('Bytedance V1 Lite Image to Video generation failed')
                );
            }

            $normalizedResponse = $response;
            if (isset($response['data']['taskId'])) {
                $normalizedResponse['request_id'] = $response['data']['taskId'];
                $normalizedResponse['status'] = 'IN_QUEUE';
            }

            $this->createUserFall(
                auth()->id(),
                $validated['prompt'],
                $entityEnum->value,
                $normalizedResponse,
                $uploadedImageUrl,
                $modelCreditCost
            );

            return $this->successResponse(__('Bytedance V1 Lite Image to Video generation started successfully.'));
        }

        // Text-to-Video
        $payload = [
            'prompt'                          => $validated['prompt'],
            'bytedance_lite_aspect_ratio'     => $validated['bytedance_lite_aspect_ratio'] ?? '16:9',
            'bytedance_lite_duration'         => (int) ($validated['bytedance_lite_duration'] ?? 5),
            'bytedance_lite_resolution'       => $validated['bytedance_lite_resolution'] ?? '720p',
            'bytedance_lite_camera_fixed'     => $validated['bytedance_lite_camera_fixed'] ?? 'false',
            'bytedance_lite_seed'             => $validated['bytedance_lite_seed'] ?? -1,
            'bytedance_lite_enable_safety_checker' => $validated['bytedance_lite_enable_safety_checker'] ?? 'true',
        ];

        try {
            $response = KieAIService::generateBytedanceV1LiteTextToVideo($payload);
        } catch (Exception $e) {
            Log::error('Kie.ai Bytedance V1 Lite Text to Video generation failed', [
                'error'   => $e->getMessage(),
                'user_id' => auth()->id(),
            ]);

            return $this->errorResponse(__('Bytedance V1 Lite Text to Video generation failed: ') . $e->getMessage());
        }

        if ($this->isErrorResponse($response)) {
            return $this->errorResponse(
                $response['error']['message'] ?? $response['message'] ?? $response['msg'] ?? __('Bytedance V1 Lite Text to Video generation failed')
            );
        }

        $normalizedResponse = $response;
        if (isset($response['data']['taskId'])) {
            $normalizedResponse['request_id'] = $response['data']['taskId'];
            $normalizedResponse['status'] = 'IN_QUEUE';
        }

        $this->createUserFall(
            auth()->id(),
            $validated['prompt'],
            $entityEnum->value,
            $normalizedResponse,
            null,
            $modelCreditCost
        );

        return $this->successResponse(__('Bytedance V1 Lite Text to Video generation started successfully.'));
    }

    private function handleMjApi(array $validated, EntityEnum $entityEnum, $driver, int $modelCreditCost = 0): RedirectResponse
    {
        $imageFile = $validated['image_url'] ?? null;
        if (! $imageFile) {
            return $this->errorResponse(__('Reference image is required for Midjourney API Image to Video.'));
        }

        $uploadedImageUrl = $this->uploadSingleFile($validated, 'image_url', true);
        if (! $uploadedImageUrl) {
            return $this->errorResponse(__('Failed to upload reference image.'));
        }

        $payload = [
            'prompt'             => $validated['prompt'],
            'image_url'          => $uploadedImageUrl,
            'fileUrl'            => $uploadedImageUrl,
            'mj_api_watermark'   => $validated['mj_api_watermark'] ?? '',
            'enableTranslation'  => filter_var($validated['enable_translation'] ?? '0', FILTER_VALIDATE_BOOLEAN),
        ];

        try {
            $response = KieAIService::generateMjApiImageToVideo($payload);
        } catch (Exception $e) {
            Log::error('Kie.ai Midjourney API Image to Video generation failed', [
                'error'   => $e->getMessage(),
                'user_id' => auth()->id(),
            ]);

            return $this->errorResponse(__('Midjourney API Image to Video generation failed: ') . $e->getMessage());
        }

        if ($this->isErrorResponse($response)) {
            return $this->errorResponse(
                $response['error']['message'] ?? $response['message'] ?? $response['msg'] ?? __('Midjourney API Image to Video generation failed')
            );
        }

        $normalizedResponse = $response;
        if (isset($response['data']['taskId'])) {
            $normalizedResponse['request_id'] = $response['data']['taskId'];
            $normalizedResponse['status'] = 'IN_QUEUE';
        }

        $this->createUserFall(
            auth()->id(),
            $validated['prompt'],
            $entityEnum->value,
            $normalizedResponse,
            $uploadedImageUrl,
            $modelCreditCost
        );

        return $this->successResponse(__('Midjourney API Image to Video generation started successfully.'));
    }

    private function handleRunway(array $validated, EntityEnum $entityEnum, $driver, int $modelCreditCost = 0): RedirectResponse
    {
        $duration = (int) ($validated['runway_duration'] ?? 5);
        $resolution = $validated['runway_resolution'] ?? '720p';
        if ($duration === 10 && $resolution === '1080p') {
            return $this->errorResponse(__('Runway does not support 10 seconds with 1080p. Please use 720p for 10s or 5s for 1080p.'));
        }

        $feature = $validated['feature'] ?? '';
        $isI2V = str_contains($feature, 'image-to-video');

        $payload = [
            'prompt'           => $validated['prompt'],
            'runway_duration'  => (int) ($validated['runway_duration'] ?? 5),
            'runway_resolution'=> $validated['runway_resolution'] ?? '720p',
            'aspect_ratio'     => $validated['aspect_ratio'] ?? '16:9',
        ];

        if ($isI2V) {
            $imageFile = $validated['image_url'] ?? null;
            if (! $imageFile) {
                return $this->errorResponse(__('Image is required for Runway Image to Video.'));
            }
            $uploadedImageUrl = $this->uploadSingleFile($validated, 'image_url', true);
            if (! $uploadedImageUrl) {
                return $this->errorResponse(__('Failed to upload image.'));
            }
            $payload['image_url'] = $uploadedImageUrl;
        }

        try {
            $response = $isI2V
                ? KieAIService::generateRunwayI2V($payload)
                : KieAIService::generateRunwayTTV($payload);
        } catch (Exception $e) {
            Log::error('Kie.ai Runway generation failed', [
                'error'   => $e->getMessage(),
                'user_id' => auth()->id(),
                'mode'    => $isI2V ? 'i2v' : 'ttv',
            ]);

            return $this->errorResponse(__('Runway generation failed: ') . $e->getMessage());
        }

        if ($this->isErrorResponse($response)) {
            return $this->errorResponse(
                $response['error']['message'] ?? $response['message'] ?? $response['msg'] ?? __('Runway generation failed')
            );
        }

        $normalizedResponse = $response;
        if (isset($response['data']['taskId'])) {
            $normalizedResponse['request_id'] = $response['data']['taskId'];
            $normalizedResponse['status'] = 'IN_QUEUE';
        }

        $this->createUserFall(
            auth()->id(),
            $validated['prompt'],
            $entityEnum->value,
            $normalizedResponse,
            $isI2V ? ($payload['image_url'] ?? null) : null,
            $modelCreditCost
        );

        return $this->successResponse(__('Runway video generation started successfully.'));
    }

    private function handleHappyhorse(array $validated, EntityEnum $entityEnum, $driver, int $modelCreditCost = 0): RedirectResponse
    {
        $feature = $validated['feature'] ?? '';
        $isVideoEdit = str_contains($feature, 'video-edit');
        $isR2V = str_contains($feature, 'reference-to-video');
        $isI2V = str_contains($feature, 'image-to-video') && ! $isR2V && ! $isVideoEdit;

        $payload = [
            'feature'              => $feature,
            'happyhorse_resolution'=> $validated['happyhorse_resolution'] ?? '1080p',
        ];

        $uploadedImageUrl = null;
        $uploadedVideoUrl = null;

        if ($isVideoEdit) {
            $prompt = trim($validated['prompt'] ?? '');
            if ($prompt === '') {
                return $this->failedGenerationResponse(__('Prompt is required for HappyHorse Video Edit.'), $modelCreditCost);
            }

            $videoFile = $validated['happyhorse_video'] ?? null;
            if (! $videoFile instanceof UploadedFile) {
                return $this->failedGenerationResponse(__('Source video is required for HappyHorse Video Edit.'), $modelCreditCost);
            }

            $videoEditDurationConfig = $this->getVideoDurationValidationConfig('happyhorse-video-edit');
            if ($videoEditDurationConfig !== null) {
                $videoPath = $videoFile->getRealPath();
                $videoUrl = request()->input('happyhorse_video_url') ?: request()->input('video_url');
                $knownDuration = request()->input('happyhorse_video_known_duration');
                $knownDuration = is_numeric($knownDuration) ? (float) $knownDuration : null;
                if (is_string($videoPath) && $videoPath !== '') {
                    $durationError = $this->validateVideoDurationWithConfig(
                        $videoPath,
                        $videoEditDurationConfig,
                        null,
                        is_string($videoUrl) ? $videoUrl : null,
                        $knownDuration
                    );
                    if ($durationError !== null) {
                        return $this->failedGenerationResponse($durationError, $modelCreditCost);
                    }
                }
            }

            try {
                $uploadedVideoUrl = KieAIService::uploadHappyhorseVideoEditVideo($videoFile);
            } catch (RuntimeException $e) {
                return $this->failedGenerationResponse($e->getMessage(), $modelCreditCost);
            }

            $referenceImages = [];
            $rawFiles = $validated['happyhorse_edit_reference_image'] ?? [];
            if (! is_array($rawFiles)) {
                $rawFiles = $rawFiles ? [$rawFiles] : [];
            }
            $rawFiles = array_values(array_filter($rawFiles, fn ($file) => $file instanceof UploadedFile));
            if (count($rawFiles) > 5) {
                return $this->failedGenerationResponse(__('You can upload at most 5 reference images.'), $modelCreditCost);
            }
            foreach (array_slice($rawFiles, 0, 5) as $file) {
                try {
                    $referenceImages[] = KieAIService::uploadHappyhorseVideoEditReferenceImage($file);
                } catch (RuntimeException $e) {
                    return $this->failedGenerationResponse($e->getMessage(), $modelCreditCost);
                }
            }

            $payload['prompt'] = $prompt;
            $payload['video_url'] = $uploadedVideoUrl;
            if (! empty($referenceImages)) {
                $payload['happyhorse_edit_reference_image'] = $referenceImages;
            }
            $payload['happyhorse_audio_setting'] = $validated['happyhorse_audio_setting'] ?? 'auto';
        } elseif ($isR2V) {
            $duration = (int) ($validated['happyhorse_duration'] ?? 5);
            if ($duration < 3 || $duration > 15) {
                return $this->failedGenerationResponse(__('Duration must be between 3 and 15 seconds for HappyHorse.'), $modelCreditCost);
            }
            $payload['happyhorse_duration'] = $duration;
            $prompt = trim($validated['prompt'] ?? '');
            if ($prompt === '') {
                return $this->failedGenerationResponse(__('Prompt is required for HappyHorse Reference to Video.'), $modelCreditCost);
            }

            $rawFiles = $validated['happyhorse_reference_image'] ?? [];
            if (! is_array($rawFiles)) {
                $rawFiles = $rawFiles ? [$rawFiles] : [];
            }
            $rawFiles = array_values(array_filter($rawFiles, fn ($file) => $file instanceof UploadedFile));
            if (empty($rawFiles)) {
                return $this->failedGenerationResponse(__('At least one reference image is required for HappyHorse Reference to Video.'), $modelCreditCost);
            }
            if (count($rawFiles) > 9) {
                return $this->failedGenerationResponse(__('You can upload at most 9 reference images.'), $modelCreditCost);
            }

            $referenceImages = [];
            foreach (array_slice($rawFiles, 0, 9) as $file) {
                try {
                    $referenceImages[] = KieAIService::uploadHappyhorseReferenceImage($file);
                } catch (RuntimeException $e) {
                    return $this->failedGenerationResponse($e->getMessage(), $modelCreditCost);
                }
            }

            $payload['prompt'] = $prompt;
            $payload['happyhorse_reference_image'] = $referenceImages;
            $payload['aspect_ratio'] = $validated['aspect_ratio'] ?? '16:9';
            $uploadedImageUrl = $referenceImages[0] ?? null;
        } elseif ($isI2V) {
            $duration = (int) ($validated['happyhorse_duration'] ?? 5);
            if ($duration < 3 || $duration > 15) {
                return $this->failedGenerationResponse(__('Duration must be between 3 and 15 seconds for HappyHorse.'), $modelCreditCost);
            }
            $payload['happyhorse_duration'] = $duration;
            $imageFile = $validated['image_url'] ?? null;
            if (! $imageFile instanceof UploadedFile) {
                return $this->failedGenerationResponse(__('Image is required for HappyHorse Image to Video.'), $modelCreditCost);
            }
            try {
                $uploadedImageUrl = KieAIService::uploadHappyhorseI2VImage($imageFile);
            } catch (RuntimeException $e) {
                return $this->failedGenerationResponse($e->getMessage(), $modelCreditCost);
            }
            $payload['image_url'] = $uploadedImageUrl;
            $prompt = trim($validated['prompt'] ?? '');
            if ($prompt !== '') {
                $payload['prompt'] = $prompt;
            }
        } else {
            $duration = (int) ($validated['happyhorse_duration'] ?? 5);
            if ($duration < 3 || $duration > 15) {
                return $this->failedGenerationResponse(__('Duration must be between 3 and 15 seconds for HappyHorse.'), $modelCreditCost);
            }
            $payload['happyhorse_duration'] = $duration;
            $prompt = trim($validated['prompt'] ?? '');
            if ($prompt === '') {
                return $this->failedGenerationResponse(__('Prompt is required for HappyHorse Text to Video.'), $modelCreditCost);
            }
            $payload['prompt'] = $prompt;
            $payload['aspect_ratio'] = $validated['aspect_ratio'] ?? '16:9';
        }

        if (isset($validated['happyhorse_seed']) && $validated['happyhorse_seed'] !== '' && $validated['happyhorse_seed'] !== null) {
            $payload['happyhorse_seed'] = $validated['happyhorse_seed'];
        }

        $mode = $isVideoEdit ? 'vedit' : ($isR2V ? 'r2v' : ($isI2V ? 'i2v' : 'ttv'));

        try {
            $response = match ($mode) {
                'vedit' => KieAIService::generateHappyhorseVideoEdit($payload),
                'r2v' => KieAIService::generateHappyhorseReferenceToVideo($payload),
                'i2v' => KieAIService::generateHappyhorseImageToVideo($payload),
                default => KieAIService::generateHappyhorseTextToVideo($payload),
            };
        } catch (Exception $e) {
            Log::error('Kie.ai HappyHorse generation failed', [
                'error'   => $e->getMessage(),
                'user_id' => auth()->id(),
                'mode'    => $mode,
            ]);

            return $this->failedGenerationResponse(__('HappyHorse generation failed: ') . $e->getMessage(), $modelCreditCost);
        }

        if ($this->isErrorResponse($response)) {
            return $this->failedGenerationResponse(
                $response['error']['message'] ?? $response['message'] ?? $response['msg'] ?? __('HappyHorse generation failed'),
                $modelCreditCost
            );
        }

        $normalizedResponse = $response;
        if (isset($response['data']['taskId'])) {
            $normalizedResponse['request_id'] = $response['data']['taskId'];
            $normalizedResponse['status'] = 'IN_QUEUE';
        }

        $this->createUserFall(
            auth()->id(),
            $validated['prompt'] ?? null,
            $entityEnum->value,
            $normalizedResponse,
            $uploadedImageUrl ?? $uploadedVideoUrl,
            $modelCreditCost
        );

        return $this->successResponse(__('HappyHorse video generation started successfully.'));
    }

    private function handleKling(array $validated, EntityEnum $entityEnum, $driver, int $modelCreditCost = 0): RedirectResponse
    {
        // Use PiAPI service for Kling models
        $payload = $this->buildKling25Payload($validated);
        // $payload['model'] = $validated['feature'] ?? $entityEnum->value;
        $payload['version'] = '2.5';
        $payload['model'] = 'kling';

        try {
            $response = PiAPIService::generateKling($payload);
        } catch (Exception $e) {
            Log::error('PiAPI Kling generation failed', [
                'error'   => $e->getMessage(),
                'user_id' => auth()->id(),
            ]);

            return $this->errorResponse(__('Kling generation failed: ') . $e->getMessage());
        }

        if ($this->isErrorResponse($response)) {
            return $this->errorResponse(
                $response['error']['message'] ?? $response['message'] ?? $response['msg'] ?? __('Kling generation failed')
            );
        }
        
        // Normalize PiAPI response format to match expected format
        // PiAPI returns: {"code":200,"msg":"success","data":{"taskId":"...","status":"processing"}}
        $normalizedResponse = $response;
        if (isset($response['data']['taskId'])) {
            $normalizedResponse['request_id'] = $response['data']['taskId'];
            $normalizedResponse['status'] = $response['data']['status'] ?? 'IN_QUEUE';
        }

        // Store granular entity value in fall entry so status/credits use correct model
        $this->createUserFall(
            auth()->id(),
            $validated['prompt'],
            $entityEnum->value,
            $normalizedResponse,
            $payload['image_url'] ?? null,
            $modelCreditCost
        );

        return $this->successResponse(__('Kling video generation started successfully.'));
    }

    private function handleLumaDreamMachine(array $validated, EntityEnum $entityEnum, $driver, int $modelCreditCost = 0): RedirectResponse
    {
        // Use PiAPI service for Luma Dream Machine
        $payload = [
            'prompt' => $validated['prompt'],
        ];

        // Handle frames array for key_frames (image-to-video)
        // Only frame0 and frame1 are allowed per API specification
        // Access raw request data for nested file arrays
        $request = request();
        $uploadedImageUrl = null;
        
        // Get luma_frames from raw request data (nested structure: luma_frames[0][image], luma_frames[0][frame_key])
        $lumaFramesInput = $request->input('luma_frames', []);
        $lumaFramesFiles = $request->file('luma_frames', []);
        
        if ((is_array($lumaFramesInput) && !empty($lumaFramesInput)) || (is_array($lumaFramesFiles) && !empty($lumaFramesFiles))) {
            $frames = [];
            $allowedFrameKeys = ['frame0', 'frame1'];
            
            // Determine the maximum index to iterate
            $maxIndex = max(
                is_array($lumaFramesInput) ? count($lumaFramesInput) : 0,
                is_array($lumaFramesFiles) ? count($lumaFramesFiles) : 0
            );
            
            for ($index = 0; $index < $maxIndex; $index++) {
                // Get frame_key from input data
                $frameKey = null;
                if (isset($lumaFramesInput[$index]['frame_key'])) {
                    $frameKey = $lumaFramesInput[$index]['frame_key'];
                }
                
                // Validate frame_key
                if (!$frameKey || !in_array($frameKey, $allowedFrameKeys, true)) {
                    Log::warning('Invalid or missing frame key for Luma Dream Machine', [
                        'index' => $index,
                        'frame_key' => $frameKey,
                        'allowed_keys' => $allowedFrameKeys,
                    ]);
                    continue;
                }
                
                // Get the uploaded file from the files array
                $uploadedFile = null;
                if (isset($lumaFramesFiles[$index]['image']) && $lumaFramesFiles[$index]['image'] instanceof UploadedFile) {
                    $uploadedFile = $lumaFramesFiles[$index]['image'];
                } elseif (isset($lumaFramesFiles[$index]) && $lumaFramesFiles[$index] instanceof UploadedFile) {
                    // Fallback: if file is directly at index
                    $uploadedFile = $lumaFramesFiles[$index];
                }
                
                if (!$uploadedFile) {
                    // Skip if no file uploaded for this frame
                    continue;
                }
                
                $uploadedUrl = $this->uploadSingleFile(['image' => $uploadedFile], 'image', true);
                if ($uploadedUrl) {
                    $frames[$frameKey] = [
                        'type' => 'image',
                        'url' => $uploadedUrl,
                    ];
                    // Store first frame URL for createUserFall
                    if ($frameKey === 'frame0' && !$uploadedImageUrl) {
                        $uploadedImageUrl = $uploadedUrl;
                    }
                }
            }
            
            if (!empty($frames)) {
                $payload['luma_frames'] = $frames;
            }
        }

        // Backward compatibility: Handle single image_url if provided
        if (!isset($payload['luma_frames']) && isset($validated['image_url']) && $validated['image_url']) {
            $uploadedImageUrl = $this->uploadSingleFile($validated, 'image_url', true);
            if ($uploadedImageUrl) {
                $payload['luma_frames'] = [
                    'frame0' => [
                        'type' => 'image',
                        'url' => $uploadedImageUrl,
                    ],
                ];
            }
        }

        // model_name: ray-v1 or ray-v2 (default: ray-v1)
        if (isset($validated['luma_model_name'])) {
            $payload['model_name'] = $validated['luma_model_name'];
        }

        // duration: 5 or 10 (default: 5, 10 can only be used in txt2video)
        if (isset($validated['luma_duration'])) {
            $payload['duration'] = (int) $validated['luma_duration'];
        }

        // aspect_ratio: 9:16, 3:4, 1:1, 4:3, 16:9, 21:9 (default: 16:9)
        if (isset($validated['luma_aspect_ratio'])) {
            $payload['aspect_ratio'] = $validated['luma_aspect_ratio'];
        }

        // Handle expand_prompt (enhance prompt feature)
        if (isset($validated['expand_prompt'])) {
            $payload['expand_prompt'] = filter_var($validated['expand_prompt'], FILTER_VALIDATE_BOOLEAN);
        }

        try {
            $response = PiAPIService::generateLumaDreamMachine($payload);
        } catch (Exception $e) {
            Log::error('PiAPI Luma Dream Machine generation failed', [
                'error'   => $e->getMessage(),
                'user_id' => auth()->id(),
            ]);

            return $this->errorResponse(__('Luma Dream Machine generation failed: ') . $e->getMessage());
        }

        if ($this->isErrorResponse($response)) {
            return $this->errorResponse(
                $response['error']['message'] ?? $response['message'] ?? $response['msg'] ?? __('Luma Dream Machine generation failed')
            );
        }
        
        // Normalize PiAPI response format to match expected format
        // PiAPI returns: {"code":200,"msg":"success","data":{"taskId":"...","status":"processing"}}
        $normalizedResponse = $response;
        if (isset($response['data']['taskId'])) {
            $normalizedResponse['request_id'] = $response['data']['taskId'];
            $normalizedResponse['status'] = $response['data']['status'] ?? 'IN_QUEUE';
        }

        // Store granular entity value in fall entry so status/credits use correct model
        $this->createUserFall(
            auth()->id(),
            $validated['prompt'],
            $entityEnum->value,
            $normalizedResponse,
            $uploadedImageUrl,
            $modelCreditCost
        );

        return $this->successResponse(__('Video generation started successfully.'));
    }

    private function handleLumaLabs(array $validated, EntityEnum $entityEnum, $driver, int $modelCreditCost = 0): RedirectResponse
    {
        $feature    = $validated['feature'] ?? '';
        $isFlash    = str_contains($feature, 'flash');
        $modelApi   = $isFlash ? 'ray-flash-2' : 'ray-2';
        $resolution = $validated['luma_resolution'] ?? '540p';
        $duration   = $validated['luma_duration'] ?? '5s';
        if (is_numeric($duration)) {
            $duration .= 's';
        }

        $payload = [
            'prompt'      => $validated['prompt'] ?? '',
            'model'       => $modelApi,
            'resolution'  => $resolution,
            'duration'    => $duration,
            'aspect_ratio'=> $validated['luma_aspect_ratio'] ?? '16:9',
        ];

        if (isset($validated['luma_loop'])) {
            $payload['loop'] = filter_var($validated['luma_loop'], FILTER_VALIDATE_BOOLEAN);
        }

        // Build keyframes for image-to-video (start / end frame)
        $keyframes = [];
        $uploadedImageUrl = null;

        if (! empty($validated['image_url'])) {
            $url = $this->uploadSingleFile($validated, 'image_url', true);
            if ($url) {
                $keyframes['frame0'] = ['type' => 'image', 'url' => $url];
                $uploadedImageUrl    = $url;
            }
        }
        if (! empty($validated['image_tail_url'])) {
            $url = $this->uploadSingleFile($validated, 'image_tail_url', true);
            if ($url) {
                $keyframes['frame1'] = ['type' => 'image', 'url' => $url];
            }
        }
        if (! empty($keyframes)) {
            $payload['keyframes'] = $keyframes;
        }

        try {
            $response = LumaLabsService::generate($payload);
        } catch (Exception $e) {
            Log::error('Luma Labs generation failed', [
                'error'   => $e->getMessage(),
                'user_id' => auth()->id(),
            ]);

            return $this->errorResponse(__('Luma Labs generation failed: ') . $e->getMessage());
        }

        if ($this->isErrorResponse($response)) {
            return $this->errorResponse(
                $response['message'] ?? $response['error'] ?? __('Luma Labs generation failed')
            );
        }

        // Normalise response; Luma direct API returns { id, state, ... }
        $generationId = $response['id'] ?? null;
        $normalizedResponse = array_merge($response, [
            'request_id' => $generationId,
            'status'     => $response['state'] ?? 'IN_QUEUE',
        ]);

        $audioEnabled = $this->isLumaLabsAudioEnabled($validated);
        if ($audioEnabled) {
            $audioResolution = $this->resolveLumaLabsAudioPrompt($validated);
            if ($audioResolution['error'] !== null) {
                return $this->errorResponse($audioResolution['error']);
            }
        } else {
            $audioResolution = [
                'prompt'          => '',
                'negative_prompt' => '',
                'used_fallback'   => false,
                'error'           => null,
            ];
        }

        $generationOptions = [
            'luma_labs' => [
                'audio_enabled'         => $audioEnabled,
                'audio_prompt'          => $audioResolution['prompt'],
                'audio_negative_prompt' => $audioResolution['negative_prompt'],
                'audio_used_fallback'   => $audioResolution['used_fallback'],
                'audio_request_sent'    => false,
            ],
        ];

        $this->createUserFall(
            auth()->id(),
            $validated['prompt'] ?? '',
            $entityEnum->value,
            $normalizedResponse,
            $uploadedImageUrl,
            $modelCreditCost,
            $generationOptions
        );

        return $this->successResponse(__('Luma Labs video generation started successfully.'));
    }

    private function handleMinimax(array $validated, EntityEnum $entityEnum, $driver, int $modelCreditCost = 0): RedirectResponse
    {
        $response = FalAIService::minimaxGenerate($validated['prompt']);

        if ($this->isErrorResponse($response)) {
            return $this->errorResponse($response['message'] ?? __('Generation Failed'));
        }

        $this->createUserFall(
            auth()->id(),
            $validated['prompt'],
            $validated['feature'],
            $response,
            null,
            $modelCreditCost
        );

        return $this->successResponse(__('Created Successfully.'));
    }

    private function handleGrokImagineVideo(array $validated, EntityEnum $entityEnum, $driver, int $modelCreditCost = 0): RedirectResponse
    {
        $payload = $this->buildGrokImagineVideoPayload($validated);
        $response = $this->falAIService->textToVideoModel($entityEnum)->submit($payload);
        $resData = $response->getData();

        if (isset($resData->status) && $resData->status === 'error') {
            return $this->errorResponse($resData->message ?? __('Grok Imagine Video generation failed'));
        }

        $this->createUserFall(
            auth()->id(),
            $validated['prompt'] ?? null,
            $validated['feature'],
            (array) ($resData->resData ?? []),
            $payload['image_url'] ?? null,
            $modelCreditCost
        );

        return $this->successResponse(__('Grok Imagine Video generation started successfully.'));
    }

    // ============== PAYLOAD BUILDERS ==============

    private function buildVeoPayload(array $validated): array
    {
        $payload = ['prompt' => $validated['prompt']];

        // Aspect ratio: for granular VEO (feature contains /16-9 or /9-16), derive from feature; else use form
        $aspectRatio = $this->resolveVeoAspectRatio($validated);
        if ($aspectRatio !== null) {
            $payload['aspect_ratio'] = $aspectRatio;
        }

        // Handle file uploads
        $payload = $this->addVeoFileUploads($payload, $validated);

        // Add seed if provided
        if (isset($validated['seed']) && $validated['seed'] !== '') {
            $payload['seed'] = (int) $validated['seed'];
        }

        return $this->removeEmptyValues($payload);
    }

    /**
     * Resolve aspect ratio for VEO: granular entities (e.g. .../16-9, .../9-16) encode it in feature; else use form.
     */
    private function resolveVeoAspectRatio(array $validated): ?string
    {
        $feature = $validated['feature'] ?? '';
        if (str_ends_with($feature, '/16-9')) {
            return '16:9';
        }
        if (str_ends_with($feature, '/9-16')) {
            return '9:16';
        }
        return $validated['aspect_ratio'] ?? null;
    }

    private function addVeoFileUploads(array $payload, array $validated): array
    {
        $feature = $validated['feature'];

        // Image-to-video: first frame + last frame (only set keys when upload succeeds)
        if (str_contains($feature, 'image-to-video') && ! str_contains($feature, 'reference-to-video')) {
            $firstFrameUrl = $this->uploadSingleFile($validated, 'first_frame_url', true);
            if ($firstFrameUrl) {
                $payload['first_frame_url'] = $firstFrameUrl;
            }
            $lastFrameUrl = $this->uploadSingleFile($validated, 'last_frame_url', true);
            if ($lastFrameUrl) {
                $payload['last_frame_url'] = $lastFrameUrl;
            }
        }
        // Reference to Video: three reference images
        elseif (str_contains($feature, 'reference-to-video')) {
            $urls = [];
            foreach (['reference_image_1_url', 'reference_image_2_url', 'reference_image_3_url'] as $key) {
                $url = $this->uploadSingleFile($validated, $key, true);
                if ($url) {
                    $urls[] = $url;
                }
            }
            if (! empty($urls)) {
                $payload['image_urls'] = $urls;
            }
        }
        // Legacy reference-to-video (single image)
        elseif (str_contains($feature, 'reference-to-video')) {
            $imageUrl = $this->uploadSingleFile($validated, 'image_url', true);
            if ($imageUrl) {
                $payload['image_urls'] = [$imageUrl];
            }
        }

        return $payload;
    }

    private function addAdvancedOptions(array $payload, array $validated): array
    {
        $booleanFields = ['enhance_prompt', 'auto_fix'];
        foreach ($booleanFields as $field) {
            if (isset($validated[$field])) {
                $payload[$field] = filter_var($validated[$field], FILTER_VALIDATE_BOOLEAN);
            }
        }

        if (isset($validated['seed']) && $validated['seed'] !== '') {
            $payload['seed'] = (int) $validated['seed'];
        }

        if (! empty($validated['negative_prompt'])) {
            $payload['negative_prompt'] = $validated['negative_prompt'];
        }

        return $payload;
    }

    private function buildKling25Payload(array $validated): array
    {
        $payload = [
            'prompt' => $validated['prompt'],
        ];

        // Add negative_prompt if provided
        if (isset($validated['negative_prompt']) && !empty(trim($validated['negative_prompt']))) {
            $payload['negative_prompt'] = trim($validated['negative_prompt']);
        }

        // Add duration
        if (isset($validated['kling25turbo_duration'])) {
            $payload['duration'] = (int) $validated['kling25turbo_duration'];
        } else {
            $payload['duration'] = 5; // Default
        }

        // Add aspect_ratio (only required in text-to-video task)
        // Check both possible field names
        $aspectRatio = $validated['aspect_ratio'] ?? $validated['kling25turbo_aspect_ratio'] ?? '16:9';
        $payload['aspect_ratio'] = $aspectRatio;

        // Add cfg_scale (string, float between 0 and 1, strongly recommended: 0.5)
            if (isset($validated['cfg_scale'])) {
            $scale = (float) $validated['cfg_scale'];
            // If cfg_scale is greater than 1, clamp it to the recommended 0.5
            if ($scale > 1) {
                $scale = 0.5;
            }
            $payload['cfg_scale'] = (string) $scale;
        }

        // Handle image_url - only required in image-to-video task
        if (isset($validated['image_url']) && $validated['image_url']) {
            $uploadedUrl = $this->uploadSingleFile($validated, 'image_url', true);
            if ($uploadedUrl) {
                $payload['image_url'] = $uploadedUrl;
            }
        }

        // Handle image_tail_url - end frame of the video, need to be used with image_url
        if (isset($validated['image_tail_url']) && $validated['image_tail_url']) {
            $uploadedUrl = $this->uploadSingleFile($validated, 'image_tail_url', true);
            if ($uploadedUrl) {
                $payload['image_tail_url'] = $uploadedUrl;
            }
        }

        // Handle video upload - include if provided (for KLING_VIDEO enhancement mode)
        if (isset($validated['video']) && $validated['video']) {
            $uploadedUrl = $this->uploadSingleFile($validated, 'video', true);
            if ($uploadedUrl) {
                $payload['video_url'] = $uploadedUrl;
            } else {
                Log::warning('Video upload returned null URL', [
                    'field' => 'video',
                ]);
            }
        }

        // Handle Kling mode (std/pro) and version (1.5, 1.6, 2.1, 2.5, 2.6) as top-level fields
        if (!empty($validated['kling_mode'])) {
            $payload['mode'] = $validated['kling_mode'];
        }

        // If mode is not pro, clear negative_prompt (only allowed in pro mode)
        if (($validated['kling_mode'] ?? 'std') !== 'pro') {
            unset($payload['negative_prompt']);
            unset($payload['image_tail_url']);
        }

        return $this->removeEmptyValues($payload);
    }

    private function buildGrokImagineVideoPayload(array $validated): array
    {
        $payload = ['prompt' => $validated['prompt']];

        if (str_contains((string) $validated['feature'], 'image-to-video') && isset($validated['image_url'])) {
            $payload['image_url'] = $this->uploadSingleFile($validated, 'image_url', true);
        }

        if (isset($validated['grok_video_duration'])) {
            $payload['duration'] = (int) $validated['grok_video_duration'];
        }

        if (isset($validated['aspect_ratio'])) {
            $payload['aspect_ratio'] = $validated['aspect_ratio'];
        }

        if (isset($validated['grok_video_resolution'])) {
            $payload['resolution'] = $validated['grok_video_resolution'];
        }

        return $this->removeEmptyValues($payload);
    }

    // ============== FILE UPLOAD HELPERS ==============

    private function uploadSingleFile(array $validated, string $fieldName, bool $returnUrl = false): ?string
    {
        if (! isset($validated[$fieldName]) || ! ($validated[$fieldName] instanceof UploadedFile)) {
            Log::warning('File upload skipped - field not found or not an UploadedFile', [
                'field' => $fieldName,
                'exists' => isset($validated[$fieldName]),
                'type' => isset($validated[$fieldName]) ? gettype($validated[$fieldName]) : 'not set',
            ]);
            return null;
        }

        $file = $validated[$fieldName];
        $fileName = null;

        try {
            $fileName = $this->generateUniqueFileName($file);
            $path = $file->getRealPath();
            $content = file_get_contents($path);
            $fileSize = $file->getSize();

            $disk = Storage::disk(self::UPLOAD_DISK);
            $putResult = $disk->put($fileName, $content);

            if (! $putResult) {
                Log::error('Storage put returned false', [
                    'field'    => $fieldName,
                    'fileName' => $fileName,
                    'disk'     => self::UPLOAD_DISK,
                    'size'     => $fileSize,
                ]);
                throw new RuntimeException(
                    __('File upload failed: Storage put operation failed. Check that the :disk disk (e.g. Cloudflare R2) is configured in .env (credentials, bucket, endpoint).', ['disk' => self::UPLOAD_DISK])
                );
            }

            if ($returnUrl) {
                // Use Storage URL method for R2 disk to get the correct public URL
                $url = $disk->url($fileName);
                return $url;
            }

            return $fileName;
        } catch (Exception $e) {
            Log::error('File upload failed', [
                'field' => $fieldName,
                'fileName' => $fileName ?? 'unknown',
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            throw new RuntimeException(__('File upload failed: ') . $e->getMessage());
        }
    }

    private function uploadMultipleFiles(array $validated, string $fieldName): array
    {
        if (! isset($validated[$fieldName]) || ! is_array($validated[$fieldName])) {
            return [];
        }

        $urls = [];
        foreach ($validated[$fieldName] as $file) {
            if ($file instanceof UploadedFile) {
                try {
                    $fileName = $this->generateUniqueFileName($file);
                    $content = file_get_contents($file->getRealPath());

                    Storage::disk(self::UPLOAD_DISK)->put($fileName, $content);
                    $urls[] = Helper::parseUrl(config('app.url') . '/uploads/' . $fileName);
                } catch (Exception $e) {
                    Log::warning('Multiple file upload - single file failed', [
                        'field' => $fieldName,
                        'error' => $e->getMessage(),
                    ]);
                }
            }
        }

        return $urls;
    }

    /**
     * Upload Kling motion-control image + video media.
     *
     * R2 stores each object separately, so this still results in one write per file.
     *
     * @return array<string, string>
     */
    private function uploadKlingMotionControlMedia(array $validated): array
    {
        $results = [];

        if (isset($validated['image_url']) && $validated['image_url'] instanceof UploadedFile) {
            $uploadedImage = $this->uploadSingleFile($validated, 'image_url', true);
            if (is_string($uploadedImage) && $uploadedImage !== '') {
                $results['image_url'] = $uploadedImage;
            }
        }

        if (isset($validated['kling26_video']) && $validated['kling26_video'] instanceof UploadedFile) {
            $uploadedVideo = $this->uploadSingleFile($validated, 'kling26_video', true);
            if (is_string($uploadedVideo) && $uploadedVideo !== '') {
                $results['kling26_video'] = $uploadedVideo;
            }
        }

        return $results;
    }

    private function generateUniqueFileName(UploadedFile $file): string
    {
        return Str::random(self::RANDOM_STRING_LENGTH) . '.' . $file->guessExtension();
    }

    private function isErrorResponse($response): bool
    {
        if (! is_array($response)) {
            return false;
        }

        // Check for error code (Kie.ai uses 'code' field, non-200 codes indicate errors)
        if (isset($response['code'])) {
            $code = (int) $response['code'];
            // 200 is success, anything else is an error
            if ($code !== 200) {
                return true;
            }
        }

        // Check for error field
        if (isset($response['error'])) {
            return true;
        }

        // Check for status field indicating error
        if (isset($response['status'])) {
            $status = $response['status'];
            if (in_array($status, ['error', 'failed', 'ERROR', 'FAILED'], true)) {
                return true;
            }
        }

        // Check for message indicating error (Kie.ai uses 'msg' field)
        if (isset($response['msg']) && !empty($response['msg'])) {
            $msg = strtolower($response['msg']);
            if (in_array($msg, ['error', 'failed', 'failure'], true)) {
                return true;
            }
        }

            return false;
    }

    private function removeEmptyValues(array $data): array
    {
        return array_filter($data, static function ($value) {
            if (is_null($value) || $value === '') {
                return false;
            }
            if (is_array($value) && empty($value)) {
                return false;
            }

            return true;
        });
    }

    private function successResponse(string $message): RedirectResponse
    {
        // Always redirect back to the AI Video Pro index so the toast message
        // is rendered consistently from the main panel layout.
        return redirect()
            ->route('dashboard.user.ai-video-pro.index')
            ->with([
            // 'message' => $message,
            'message' => 'Added to the queue. Grab a coffee and check back in a few minutes',
            'type'    => 'success',
        ]);
    }

    private function errorResponse(string $message): RedirectResponse
    {
        return redirect()
            ->route('dashboard.user.ai-video-pro.index')
            ->with([
            'message' => KieAIService::mapUserFacingError($message),
            'type'    => 'error',
        ]);
    }

    private function failedGenerationResponse(string $message, int $refundAmount = 0): RedirectResponse
    {
        if ($refundAmount > 0 && auth()->check()) {
            auth()->user()->increment('video_credits', $refundAmount);
        }

        return $this->errorResponse($message);
    }

    private function handleUncaughtGenerationFailure(Throwable $e, array $validated, int $refundAmount): RedirectResponse
    {
        Log::error('Video generation failed', [
            'error'   => $e->getMessage(),
            'action'  => $validated['action'] ?? null,
            'feature' => $validated['feature'] ?? null,
            'user_id' => auth()->id(),
        ]);

        if ($refundAmount > 0 && auth()->check()) {
            auth()->user()->increment('video_credits', $refundAmount);
        }

        return $this->errorResponse($this->formatGenerationErrorMessage($e));
    }

    private function formatGenerationErrorMessage(Throwable $e): string
    {
        if ($e instanceof ConnectionException) {
            return __('Generation failed: The operation took too long. Please try again.');
        }

        $message = $e->getMessage();
        if (stripos($message, 'maximum execution time') !== false || stripos($message, 'timed out') !== false) {
            return __('Generation failed: The operation took too long. Please try again.');
        }

        $mapped = KieAIService::mapUserFacingError($message);
        if ($mapped !== $message) {
            return $mapped;
        }

        return __('Generation failed: ') . $message;
    }

    private function createUserFall(
        int $userId,
        string $prompt,
        string $action,
        array $response,
        ?string $imageUrl = null,
        int $modelCreditCost = 0,
        ?array $generationOptions = null
    ): void {
        UserFall::create([
            'user_id'             => $userId,
            'prompt'              => $prompt,
            'prompt_image_url'    => $imageUrl,
            'status'              => $response['status'] ?? 'IN_QUEUE',
            'request_id'          => $response['request_id'] ?? $response['id'] ?? null,
            'response_url'        => $response['response_url'] ?? null,
            'model'               => $action,
            'model_credit_cost'   => max(0, $modelCreditCost),
            'generation_options'  => $generationOptions,
        ]);
    }

    private function isLumaLabsAudioEnabled(array $validated): bool
    {
        $v = $validated['luma_labs_audio'] ?? '0';

        return $v === true || $v === 1 || $v === '1';
    }

    /**
     * Resolve Luma add-audio prompt. When AI audio is on, the audio description box must be used
     * (not silently replaced by the video prompt) so language instructions are honored.
     *
     * @return array{prompt: string, negative_prompt: string, used_fallback: bool, error: ?string}
     */
    private function resolveLumaLabsAudioPrompt(array $validated): array
    {
        $custom = trim((string) ($validated['luma_labs_audio_prompt'] ?? ''));
        $negative = trim((string) ($validated['luma_labs_audio_negative_prompt'] ?? ''));

        if ($custom === '') {
            return [
                'prompt'          => '',
                'negative_prompt' => $negative,
                'used_fallback'   => false,
                'error'           => __('Audio description is required when AI audio is enabled. Include the language you want (e.g. “Urdu dialogue: …”).'),
            ];
        }

        return [
            'prompt'          => $this->formatLumaLabsAudioPromptForApi($custom),
            'negative_prompt' => $negative,
            'used_fallback'   => false,
            'error'           => null,
        ];
    }

    /**
     * Luma has no separate language parameter; reinforce language/locale in the text prompt.
     */
    private function formatLumaLabsAudioPromptForApi(string $userPrompt): string
    {
        $userPrompt = trim($userPrompt);
        if ($userPrompt === '') {
            return '';
        }

        return 'Generate all audio (music, dialogue, narration, and effects) strictly according to the following description. '
            . 'Match any specified language, accent, lyrics, or speech style exactly: '
            . $userPrompt;
    }

    public function checkVideoStatus(Request $request): JsonResponse
    {
        $userId = auth()->id();
        $ids = (array) $request->get('ids', []);

        $entries = UserFall::where('user_id', $userId)
            ->where('status', '!=', 'complete')
            ->where('status', '!=', 'failed') // Exclude failed entries from status checking
            ->whereIn('id', $ids)
            ->get();

        if ($entries->isEmpty()) {
            return response()->json(['data' => []]);
        }

        $data = collect();

        foreach ($entries as $entry) {
            try {
                $status = strtolower($entry->status ?? '');

                // If the entry is already in a terminal failed state, just render the failed card
                if (in_array($status, ['failed', 'error', 'cancelled', 'canceled'], true)) {
                    $data->push($this->renderFailedVideoItem($entry));
                    continue;
                }

                // If the entry is already complete with a video URL, render the completed card
                if (in_array($status, ['complete', 'completed'], true) && !empty($entry->video_url)) {
                    $data->push($this->renderVideoItem($entry, $entry->video_url));
                    continue;
                }

                // Otherwise, delegate to the appropriate handler based on model
                $model = strtolower($entry->model ?? '');

                $result = match (true) {
                    // Fal.ai Sora 2 (all variants: image-to-video, text-to-video, pro, etc.)
                    str_starts_with($model, 'fal-ai/sora-2')              => $this->handleFalEntry($entry,$model),
                    // kie models with unified KieAIService status endpoint
                    str_starts_with($model, 'sora')                    => $this->handleKieEntry($entry),
                    str_starts_with($model, 'veo')                     => $this->handleKieEntry($entry),
                    str_starts_with($model, 'wan')                     => $this->handleKieEntry($entry),
                    str_starts_with($model, 'infinitalk')               => $this->handleKieEntry($entry),
                    str_starts_with($model, 'kling-ai-avatar')           => $this->handleKieEntry($entry),
                    str_starts_with($model, 'kling-2.6/motion-control')  => $this->handleKieEntry($entry),
                    str_starts_with($model, 'features/mj-api')           => $this->handleKieEntry($entry),
                    str_starts_with($model, 'bytedance/v1-pro-image-to-video') => $this->handleKieEntry($entry),
                    str_starts_with($model, 'bytedance/v1-pro-fast-image-to-video') => $this->handleKieEntry($entry),
                    str_starts_with($model, 'bytedance/v1-lite-image-to-video') => $this->handleKieEntry($entry),
                    str_starts_with($model, 'runway')                    => $this->handleKieEntry($entry),
                    str_starts_with($model, 'happyhorse/')               => $this->handleKieEntry($entry),
                    str_starts_with($model, 'kling-3')                   => $this->handleKieEntry($entry),
                    str_starts_with($model, 'xai/grok-imagine-video/')  => $this->handleGrokImagineVideoEntry($entry),
                    // Other Kling models (2.5, etc.) use PiAPI for status
                    str_contains($model, 'kling')                         => $this->handleKling25Entry($entry),
                    str_starts_with($model, 'luma-ray')                  => $this->handleLumaLabsEntry($entry),
                str_contains($model, 'luma-dream-machine')          => $this->handleLumaDreamMachineEntry($entry),
                    default                                             => $this->handleKieEntry($entry),
                };

                if ($result) {
                    $data->push($result);
                }
            } catch (Exception $e) {
                Log::error('checkVideoStatus entry failed', [
                    'error'      => $e->getMessage(),
                    'entry_id'   => $entry->id ?? null,
                    'model'      => $entry->model ?? null,
                    'status'     => $entry->status ?? null,
                ]);
                // Do not throw; skip this entry so the server doesn't crash.
                continue;
            }
        }

        return response()->json(['data' => $data]);
    }

    /**
     * Single Kie.ai status check for Sora, Veo, Wan, Infinitalk, Kling AI Avatar,
     * Kling Motion Control, MJ API, Bytedance, Runway, Kling 3. Dispatches to the
     * shared completion/failure/credit-restore logic.
     */
    private function handleKieEntry($entry): ?array
    {
        $model = $entry->model ?? '';

        try {
            $response = KieAIService::getStatus($entry->request_id, $entry->response_url, $model);
        } catch (Exception $e) {
            Log::error('Kie.ai status check failed', [
                'error'      => $e->getMessage(),
                'request_id' => $entry->request_id,
                'model'      => $model,
            ]);

            return null;
        }

        $status = $response['state'] ?? $response['status'] ?? $response['data']['state'] ?? $response['data']['status'] ?? null;

        if (str_starts_with($model, 'veo')) {
            if ($status === null && isset($response['successFlag'])) {
                $status = $response['successFlag'] == 1 ? 'success' : 'processing';
            } elseif ($status === null && isset($response['data']['successFlag'])) {
                $status = $response['data']['successFlag'] == 1 ? 'success' : 'processing';
            }
            if ($status === null && isset($response['code']) && $response['code'] === 200) {
                $hasResult = (isset($response['response']['resultUrls']) && !empty($response['response']['resultUrls']))
                    || (isset($response['resultUrls']) && !empty($response['resultUrls']))
                    || (isset($response['resultJson']) && !empty($response['resultJson']));
                $status = $hasResult ? 'success' : 'processing';
            }
        }

        $statusLower = strtolower($status ?? '');

        $isCompleted = in_array($statusLower, ['completed', 'complete', 'success'], true)
            || (str_starts_with($model, 'veo') && (
                (isset($response['successFlag']) && $response['successFlag'] == 1)
                || (isset($response['data']['successFlag']) && $response['data']['successFlag'] == 1)
                || (isset($response['response']['resultUrls']) && !empty($response['response']['resultUrls']))
                || (isset($response['resultUrls']) && !empty($response['resultUrls']))
                || (isset($response['resultJson']) && !empty($response['resultJson']))
            ))
            || (str_contains($model, 'runway') && $status === 'complete');

        if ($isCompleted) {
            $videoUrl = null;

            if (str_contains($model, 'runway')) {
                $videoUrl = $response['video_url'] ?? $response['videoInfo']['videoUrl'] ?? null;
            } elseif (str_starts_with($model, 'veo')) {
                if (isset($response['resultUrls']) && is_array($response['resultUrls']) && !empty($response['resultUrls'])) {
                    $videoUrl = $response['resultUrls'][0];
                }
                if (!$videoUrl && isset($response['response']['resultUrls']) && is_array($response['response']['resultUrls']) && !empty($response['response']['resultUrls'])) {
                    $videoUrl = $response['response']['resultUrls'][0];
                }
                if (!$videoUrl && isset($response['data']['response']['resultUrls']) && is_array($response['data']['response']['resultUrls']) && !empty($response['data']['response']['resultUrls'])) {
                    $videoUrl = $response['data']['response']['resultUrls'][0];
                }
            }

            if (!$videoUrl && isset($response['resultJson'])) {
                $resultJson = is_string($response['resultJson']) ? json_decode($response['resultJson'], true) : $response['resultJson'];
                if (isset($resultJson['resultUrls']) && is_array($resultJson['resultUrls']) && !empty($resultJson['resultUrls'])) {
                    $videoUrl = $resultJson['resultUrls'][0];
                }
            }

            if (!$videoUrl) {
                try {
                    $videoUrl = KieAIService::getVideo($entry->request_id, $model ?: 'sora');
                } catch (Exception $e) {
                    Log::error('Kie.ai video retrieval failed', ['error' => $e->getMessage(), 'request_id' => $entry->request_id, 'model' => $model]);
                    return null;
                }
            }

            if ($videoUrl) {
                $entry->update(['status' => 'complete', 'video_url' => $videoUrl]);
                return $this->renderVideoItem($entry, $videoUrl);
            }

            $this->restoreCreditForEntry($entry);
            $entry->update(['status' => 'failed', 'fail_msg' => 'Video generation completed but no video URL was found.', 'video_url' => null]);
            return $this->renderFailedVideoItem($entry);
        }

        $successFlagValue = $response['successFlag'] ?? $response['data']['successFlag'] ?? null;
        $isFailed = !empty($response['failCode']) || !empty($response['failMsg'])
            || !empty($response['errorCode']) || !empty($response['errorMessage'])
            || !empty($response['data']['failCode']) || !empty($response['data']['failMsg'])
            || !empty($response['data']['errorCode']) || !empty($response['data']['errorMessage'])
            || (isset($successFlagValue) && (string) $successFlagValue === '3')
            || in_array($statusLower, ['failed', 'error', 'failure', 'not_found', 'notfound'], true)
            || (str_contains($model, 'runway') && $status === 'failed');

        if ($isFailed) {
            $failMsg = KieAIService::mapUserFacingError(
                (string) ($response['errorMessage'] ?? $response['data']['errorMessage']
                    ?? $response['failMsg'] ?? $response['msg'] ?? $response['message'] ?? $response['data']['failMsg'] ?? __('Generation failed'))
            );
            $this->restoreCreditForEntry($entry);
            $entry->update(['status' => 'failed', 'fail_msg' => $failMsg, 'video_url' => null]);
            return $this->renderFailedVideoItem($entry);
        }

        return null;
    }

    private function restoreCreditForEntry(UserFall $entry): void
    {
        try {
            DB::transaction(function () use ($entry): void {
                $row = UserFall::query()
                    ->whereKey($entry->id)
                    ->lockForUpdate()
                    ->first();

                if (! $row || $row->video_credits_restored_at !== null) {
                    return;
                }

                $amount = max(0, (int) ($row->model_credit_cost ?? 0));
                if ($amount > 0) {
                    User::query()
                        ->whereKey($row->user_id)
                        ->lockForUpdate()
                        ->increment('video_credits', $amount);
                }

                $row->forceFill(['video_credits_restored_at' => now()])->saveQuietly();
            });
            $entry->refresh();
        } catch (Exception $e) {
            Log::warning('restoreCreditForEntry failed', [
                'entry_id' => $entry->id,
                'error'    => $e->getMessage(),
            ]);
        }
    }

    /**
     * Fal.ai queue handler: single getResult() call per poll.
     * Response: "Request is still in progress" → return null; video.url → complete; else → failed.
     */
    private function handleFalEntry($entry, string $endpointId): ?array
    {
        if (! $entry->request_id) {
            return null;
        }

        try {
            $response = FalService::getResult($endpointId, $entry->request_id);
        } catch (Exception $e) {
            Log::error('Fal get result failed', [
                'error'      => $e->getMessage(),
                'request_id' => $entry->request_id,
                'endpoint'   => $endpointId,
            ]);

            $this->restoreCreditForEntry($entry);
            $entry->update([
                'status'   => 'failed',
                'fail_msg' => $e->getMessage(),
                'video_url'=> null,
            ]);

            return $this->renderFailedVideoItem($entry);
        }

        // Still in progress — keep polling.
        $detail = $response['detail'] ?? null;
        if (is_string($detail) && stripos($detail, 'still in progress') !== false) {
            return null;
        }

        $videoNode = $response['video'] ?? $response['data']['video'] ?? null;

        $videoUrl = null;
        if (is_array($videoNode)) {
            $videoUrl = $videoNode['url'] ?? null;
        } elseif (is_string($videoNode) && filter_var($videoNode, FILTER_VALIDATE_URL)) {
            $videoUrl = $videoNode;
        }

        if ($videoUrl) {
            $entry->update([
                'status'    => 'complete',
                'video_url' => $videoUrl,
            ]);

            return $this->renderVideoItem($entry, $videoUrl);
        }

        // No video: explicit failure from Fal or unknown response.
        $raw = $response['message'] ?? $response['error'] ?? $response['detail'] ?? __('Video generation completed but no video URL was found.');
        $failMsg = is_array($raw) ? json_encode($raw, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : (string) $raw;

        $this->restoreCreditForEntry($entry);
        $entry->update([
            'status'   => 'failed',
            'fail_msg' => $failMsg,
            'video_url'=> null,
        ]);

        return $this->renderFailedVideoItem($entry);
    }

    private function handleKling25Entry($entry): ?array
    {
        // Use PiAPI service for Kling (2.5 etc.) status checking; Kling 3 uses handleKieEntry (Kie.ai)
        $klingModel = $entry->model ?? 'unknown';
        
        try {
            $response = PiAPIService::getKlingStatus($entry->request_id);
            
            // Extract status from PiAPI response
            $status = $response['status'] 
                ?? $response['state'] 
                ?? $response['data']['status'] 
                ?? $response['data']['state'] 
                ?? null;
            
            Log::info('PiAPI Kling status check', [
                'model'       => $klingModel,
                'request_id'  => $entry->request_id,
                'status'      => $status ?? 'unknown',
            ]);
        } catch (Exception $e) {
            Log::error('PiAPI Kling status check failed', [
                'error'       => $e->getMessage(),
                'model'       => $klingModel,
                'request_id'  => $entry->request_id,
            ]);

            return null;
        }

        // Check for completed status
        $statusLower = strtolower($status ?? '');
        $isCompleted = in_array($statusLower, ['completed', 'complete', 'success', 'finished'], true);

        if ($isCompleted) {
            // Extract video URL from PiAPI response
            $videoUrl = $response['video_url'] 
                ?? $response['url'] 
                ?? $response['video']
                ?? $response['data']['video_url'] 
                ?? $response['data']['url'] 
                ?? null;
            
            // Fallback: try getVideo method
            if (!$videoUrl) {
                try {
                    $videoUrl = PiAPIService::getVideo($entry->request_id, $klingModel);
                } catch (Exception $e) {
                    Log::error('PiAPI Kling video retrieval failed', [
                        'error'      => $e->getMessage(),
                        'model'      => $klingModel,
                        'request_id' => $entry->request_id,
                    ]);

                    return null;
                }
            }

            if ($videoUrl) {
                $entry->update(['status' => 'complete', 'video_url' => $videoUrl]);
                
                Log::info('PiAPI Kling video generation completed', [
                    'model'      => $klingModel,
                    'request_id' => $entry->request_id,
                    'video_url'  => $videoUrl,
                ]);

                return $this->renderVideoItem($entry, $videoUrl);
            }
            
            // Video marked as completed but no URL found - mark as failed and restore credit
            Log::warning('PiAPI Kling video completed but no URL found', [
                'model'      => $klingModel,
                'request_id' => $entry->request_id,
                'response'   => $response,
            ]);

            $this->restoreCreditForEntry($entry);

            $entry->update([
                'status' => 'failed',
                'fail_msg' => 'Video generation completed but no video URL was found.',
                'video_url' => null,
            ]);

            // Return failed video item HTML so JavaScript can update the UI
            return $this->renderFailedVideoItem($entry);
        }

        // Check for failed status
        $isFailed = in_array($statusLower, ['failed', 'error', 'failure'], true);

        if ($isFailed) {
            // Restore credit when video generation fails
            // Priority: error.raw_message > error.message > error > message > 'Unknown error'
            $technicalError = $response['error']['raw_message'] 
                ?? $response['error']['message'] 
                ?? (is_string($response['error']) ? $response['error'] : ($response['message'] ?? 'Unknown error'));
            
            // Convert technical error to user-friendly message for database
            $userFriendlyError = $this->getUserFriendlyErrorMessage($technicalError);
            
            Log::warning('PiAPI Kling video generation failed', [
                'response' => $response,
                'model'      => $klingModel,
                'request_id' => $entry->request_id,
                'technical_error' => $technicalError,
                'user_friendly_error' => $userFriendlyError,
                'status'     => $status,
            ]);

            $this->restoreCreditForEntry($entry);
            
            // Mark as failed with user-friendly message for database
            $entry->update([
                'status' => 'failed',
                'fail_msg' => $userFriendlyError,
                'video_url' => null,
            ]);

            // Return failed video item HTML so JavaScript can update the UI
            return $this->renderFailedVideoItem($entry);
        }

        return null;
    }

    private function handleGrokImagineVideoEntry($entry): ?array
    {
        $entity = str_contains((string) $entry->model, '/text-to-video')
            ? EntityEnum::GROK_IMAGINE_VIDEO_TTV
            : EntityEnum::GROK_IMAGINE_VIDEO_ITV;

        $check = $this->falAIService->textToVideoModel($entity)->checkStatus($entry->request_id)->getData();
        $status = strtoupper((string) (data_get($check, 'resData.status') ?? ''));

        if (in_array($status, ['FAILED', 'ERROR', 'CANCELLED', 'CANCELED', 'NOT_FOUND'], true)) {
            $failMsg = data_get($check, 'resData.error.message')
                ?? data_get($check, 'resData.message')
                ?? __('Grok Imagine Video generation failed.');
            $this->restoreCreditForEntry($entry);
            $entry->update(['status' => 'failed', 'fail_msg' => (string) $failMsg, 'video_url' => null]);

            return $this->renderFailedVideoItem($entry);
        }

        if ($status !== 'COMPLETED') {
            return null;
        }

        $result = $this->falAIService->textToVideoModel($entity)->getResult($entry->request_id)->getData();
        if (($result->status ?? null) === 'success') {
            $videoUrl = data_get($result, 'resData.video.url');
            if ($videoUrl) {
                $entry->update(['status' => 'complete', 'video_url' => $videoUrl, 'fail_msg' => null]);

                return $this->renderVideoItem($entry, $videoUrl);
            }
        }

        $this->restoreCreditForEntry($entry);
        $entry->update([
            'status' => 'failed',
            'fail_msg' => __('Grok Imagine Video completed but no video URL was returned.'),
            'video_url' => null,
        ]);

        return $this->renderFailedVideoItem($entry);
    }

    private function handleLumaLabsEntry($entry): ?array
    {
        if (! $entry->request_id) {
            return null;
        }

        try {
            $response = LumaLabsService::getStatus($entry->request_id);
        } catch (Exception $e) {
            Log::error('Luma Labs status check failed', [
                'error'      => $e->getMessage(),
                'request_id' => $entry->request_id,
                'model'      => $entry->model ?? 'unknown',
            ]);

            return null;
        }

        $opts = is_array($entry->generation_options ?? null)
            ? ($entry->generation_options['luma_labs'] ?? [])
            : [];
        $audioEnabled = ! empty($opts['audio_enabled']);
        $audioSent    = ! empty($opts['audio_request_sent']);

        $state = strtolower((string) ($response['state'] ?? $response['status'] ?? ''));

        if (in_array($state, ['failed', 'error'], true)) {
            $failMsg = $response['failure_reason'] ?? $response['message'] ?? __('Generation failed');

            $this->restoreCreditForEntry($entry);
            $entry->update([
                'status'   => 'failed',
                'fail_msg' => is_array($failMsg) ? json_encode($failMsg) : (string) $failMsg,
                'video_url'=> null,
            ]);

            return $this->renderFailedVideoItem($entry);
        }

        $videoUrl = $this->resolveLumaLabsVideoUrlFromStatusResponse($response);

        // Video is ready, but user asked for AI audio — call Luma add-audio once, then keep polling
        if ($state === 'completed' && $audioEnabled && ! $audioSent && $videoUrl) {
            $audioPayload = [
                'prompt' => (string) ($opts['audio_prompt'] ?? $entry->prompt ?? ''),
            ];
            $neg = trim((string) ($opts['audio_negative_prompt'] ?? ''));
            if ($neg !== '') {
                $audioPayload['negative_prompt'] = $neg;
            }

            try {
                $addAudioResponse = LumaLabsService::addAudioToGeneration($entry->request_id, $audioPayload);
            } catch (Exception $e) {
                Log::error('Luma Labs add-audio failed', [
                    'error'       => $e->getMessage(),
                    'request_id'  => $entry->request_id,
                    'user_id'     => $entry->user_id,
                ]);
                $this->restoreCreditForEntry($entry);
                $entry->update([
                    'status'    => 'failed',
                    'fail_msg'  => __('AI audio step failed: ') . $e->getMessage(),
                    'video_url' => null,
                ]);

                return $this->renderFailedVideoItem($entry);
            }

            $postState = strtolower((string) ($addAudioResponse['state'] ?? ''));
            $sawMuxFromPost = in_array($postState, ['dreaming', 'queued'], true);

            // Luma often returns a NEW generation id in the add-audio response; status must be polled on that id.
            // Polling the original video id keeps returning the old completed silent asset.
            $previousGenerationId = (string) $entry->request_id;
            $returnedId           = isset($addAudioResponse['id']) ? trim((string) $addAudioResponse['id']) : '';
            $pollGenerationId     = $previousGenerationId;
            $lumaOptsExtra        = [];
            if ($returnedId !== '' && Str::isUuid($returnedId) && $returnedId !== $previousGenerationId) {
                $pollGenerationId                         = $returnedId;
                $lumaOptsExtra['pre_audio_generation_id'] = $previousGenerationId;
            } elseif ($returnedId !== '' && ! Str::isUuid($returnedId)) {
                Log::warning('Luma Labs add-audio returned non-UUID id; keeping previous request_id', [
                    'previous_id' => $previousGenerationId,
                    'returned_id' => $returnedId,
                ]);
            } elseif ($returnedId === '') {
                Log::warning('Luma Labs add-audio response missing id; continuing to poll original generation', [
                    'previous_id' => $previousGenerationId,
                    'state'       => $postState,
                ]);
            }

            Log::info('Luma Labs add-audio POST returned', [
                'previous_generation_id' => $previousGenerationId,
                'response_id'            => $returnedId !== '' ? $returnedId : null,
                'poll_generation_id'     => $pollGenerationId,
                'state'                  => $postState,
            ]);

            $next = $entry->generation_options ?? [];
            $next['luma_labs'] = array_merge(
                is_array($opts) ? $opts : [],
                [
                    'audio_request_sent'         => true,
                    'pre_audio_video_url'        => $videoUrl,
                    'audio_requested_at'         => now()->toIso8601String(),
                    'post_audio_processing_seen' => $sawMuxFromPost,
                ],
                $lumaOptsExtra
            );

            $entry->update([
                'request_id'         => $pollGenerationId,
                'generation_options' => $next,
                'status'             => 'processing',
                'video_url'          => null,
            ]);

            return null;
        }

        // After add-audio, persist when Luma re-enters queued/dreaming so we don't finalize on a stale
        // "completed + same assets.video" snapshot while the silent file is still CDN-visible.
        if ($audioEnabled && $audioSent && in_array($state, ['dreaming', 'queued'], true)) {
            if (empty($opts['post_audio_processing_seen'])) {
                $next = $entry->generation_options ?? [];
                $next['luma_labs'] = array_merge(
                    is_array($opts) ? $opts : [],
                    ['post_audio_processing_seen' => true]
                );
                $entry->update(['generation_options' => $next]);
            }

            return null;
        }

        if ($state !== 'completed') {
            return null;
        }

        // Muxed output is tied to the generation id returned by POST /audio (nested `request.generation_type` = add_audio).
        // If `request_id` was never switched, GET still hits the original video job → silent MP4; do not mark complete.
        if ($audioEnabled && $audioSent) {
            $reqGenType = strtolower((string) data_get($response, 'request.generation_type', ''));
            if ($reqGenType === 'video') {
                Log::warning('Luma Labs: still polling video-only generation after add-audio; update request_id to POST /audio response id', [
                    'user_fall_id' => $entry->id,
                    'request_id'   => $entry->request_id,
                ]);

                return null;
            }
        }

        if ($audioEnabled && $audioSent && $videoUrl) {
            $preAudioUrl = isset($opts['pre_audio_video_url']) ? trim((string) $opts['pre_audio_video_url']) : '';
            if ($preAudioUrl !== '' && $videoUrl === $preAudioUrl) {
                $sawProcessing = ! empty($opts['post_audio_processing_seen']);
                $age           = self::LUMA_LABS_AUDIO_SAME_URL_MAX_WAIT_SECONDS;
                $requestedRaw  = $opts['audio_requested_at'] ?? null;
                if (is_string($requestedRaw) && $requestedRaw !== '') {
                    try {
                        $age = Carbon::parse($requestedRaw)->diffInSeconds(now());
                    } catch (\Throwable) {
                        $age = self::LUMA_LABS_AUDIO_SAME_URL_MAX_WAIT_SECONDS;
                    }
                }

                if (! $sawProcessing && $age < self::LUMA_LABS_AUDIO_SAME_URL_MAX_WAIT_SECONDS) {
                    return null;
                }
            }
        }

        if (! $videoUrl) {
            // Post–add-audio: transient empty assets while muxing; avoid failing the job.
            if ($audioEnabled && $audioSent) {
                return null;
            }

            $this->restoreCreditForEntry($entry);
            $entry->update([
                'status'   => 'failed',
                'fail_msg' => __('Generation completed but no video URL found.'),
                'video_url'=> null,
            ]);

            return $this->renderFailedVideoItem($entry);
        }

        $entry->update(['status' => 'complete', 'video_url' => $videoUrl]);

        return $this->renderVideoItem($entry, $videoUrl);
    }

    /**
     * @param  array<string, mixed>  $response
     */
    private function resolveLumaLabsVideoUrlFromStatusResponse(array $response): ?string
    {
        $assets = $response['assets'] ?? [];
        $node   = $assets['video'] ?? $response['video_url'] ?? $response['url'] ?? null;
        if (is_string($node) && filter_var($node, FILTER_VALIDATE_URL)) {
            return $node;
        }
        if (is_array($node)) {
            $u = $node['url'] ?? $node['href'] ?? null;

            return is_string($u) && filter_var($u, FILTER_VALIDATE_URL) ? $u : null;
        }

        return null;
    }

    private function handleLumaDreamMachineEntry($entry): ?array
    {
        // Use PiAPI service for Luma Dream Machine status checking
        $lumaModel = $entry->model ?? 'unknown';
        
        try {
            $response = PiAPIService::getLumaStatus($entry->request_id);
            
            // Extract status from PiAPI response
            $status = $response['status'] 
                ?? $response['state'] 
                ?? $response['data']['status'] 
                ?? $response['data']['state'] 
                ?? null;
            
            Log::info('PiAPI Luma Dream Machine status check', [
                'model'       => $lumaModel,
                'request_id'  => $entry->request_id,
                'status'      => $status ?? 'unknown',
            ]);
        } catch (Exception $e) {
            Log::error('PiAPI Luma Dream Machine status check failed', [
                'error'       => $e->getMessage(),
                'model'       => $lumaModel,
                'request_id'  => $entry->request_id,
            ]);

            return null;
        }

        // Check for completed status
        $statusLower = strtolower($status ?? '');
        $isCompleted = in_array($statusLower, ['completed', 'complete', 'success', 'finished'], true);

        if ($isCompleted) {
            // Extract video URL from PiAPI response (Luma can return output.video as string or output.video.url as object)
            $outputVideo = $response['output']['video'] ?? $response['data']['output']['video'] ?? null;
            $videoUrl = $response['video_url'] 
                ?? $response['url'] 
                ?? $response['video']
                ?? (is_string($outputVideo) ? $outputVideo : null)
                ?? $response['data']['video_url'] 
                ?? $response['data']['url'] 
                ?? (isset($response['data']['output']['video_raw']['url']) ? $response['data']['output']['video_raw']['url'] : null)
                ?? (isset($response['data']['output']['video']['url']) ? $response['data']['output']['video']['url'] : null)
                ?? (isset($response['output']['video_raw']['url']) ? $response['output']['video_raw']['url'] : null)
                ?? (isset($response['output']['video']['url']) ? $response['output']['video']['url'] : null)
                ?? null;
            
            if ($videoUrl) {
                $entry->update(['status' => 'complete', 'video_url' => $videoUrl]);
                
                Log::info('PiAPI Luma Dream Machine video generation completed', [
                    'model'      => $lumaModel,
                    'request_id' => $entry->request_id,
                    'video_url'  => $videoUrl,
                ]);

                return $this->renderVideoItem($entry, $videoUrl);
            }
            
            // Video marked as completed but no URL found - mark as failed and restore credit
            Log::warning('PiAPI Luma Dream Machine video completed but no URL found', [
                'model'      => $lumaModel,
                'request_id' => $entry->request_id,
                'response'   => $response,
            ]);

            $this->restoreCreditForEntry($entry);

            $entry->update([
                'status' => 'failed',
                'fail_msg' => 'Video generation completed but no video URL was found.',
                'video_url' => null,
            ]);

            // Return failed video item HTML so JavaScript can update the UI
            return $this->renderFailedVideoItem($entry);
        }

        // Check for failed status
        $isFailed = in_array($statusLower, ['failed', 'error', 'failure'], true);

        if ($isFailed) {
            // Restore credit when video generation fails
            $failMsg = $response['message'] ?? ($response['error']['message'] ?? $response['error'] ?? null);
            // Some PiAPI failures still return a generic "success" message – make the error clearer for users
            if (! $failMsg || strtolower(trim($failMsg)) === 'success') {
                $failMsg = __('Luma Dream Machine service is currently unavailable. Please try again later.');
            }
            
            Log::warning('PiAPI Luma Dream Machine video generation failed', [
                'model'      => $lumaModel,
                'request_id' => $entry->request_id,
                'fail_msg'   => $failMsg,
                'status'     => $status,
            ]);

            $this->restoreCreditForEntry($entry);
            
            // Mark as failed instead of deleting
            $entry->update([
                'status' => 'failed',
                'fail_msg' => $failMsg,
                'video_url' => null,
            ]);

            // Return failed video item HTML so JavaScript can update the UI
            return $this->renderFailedVideoItem($entry);
        }

        return null;
    }

    private function renderVideoItem($entry, string $url): array
    {
        $entry->video_url = $url;
        $entry->status = 'complete';

        return [
            'divId'  => "video-{$entry->id}",
            'html'   => view('ai-video-pro::partials.video-item', ['entry' => $entry])->render(),
            'status' => $entry->status,
        ];
    }

    private function renderFailedVideoItem($entry): array
    {
        // Refresh the entry to get the latest fail_msg
        $entry->refresh();

        return [
            'divId'  => "video-{$entry->id}",
            'html'   => view('ai-video-pro::partials.video-item', ['entry' => $entry])->render(),
            'status' => strtolower($entry->status ?? 'failed'),
        ];
    }

    /**
     * Convert technical error messages to user-friendly messages
     * 
     * @param string $technicalError The raw technical error message
     * @return string User-friendly error message
     */
    private function getUserFriendlyErrorMessage(string $technicalError): string
    {
        return VideoGenerationUserMessages::map($technicalError);
    }

    /**
     * Download video by proxying external URL through server
     * This fixes CORS issues when downloading videos from external domains
     */
    public function downloadVideo($id): \Symfony\Component\HttpFoundation\StreamedResponse|\Illuminate\Http\RedirectResponse
    {
        $entry = UserFall::where('id', $id)
            ->where('user_id', auth()->id())
            ->first();

        if (!$entry || !$entry->video_url) {
            abort(404, __('Video not found'));
        }

        $videoUrl = $entry->video_url;

        // If it's already a local URL, serve it directly
        if (str_starts_with($videoUrl, config('app.url')) || str_starts_with($videoUrl, '/uploads/')) {
            return redirect($videoUrl);
        }

        // For external URLs, proxy through server
        try {
            // Generate filename from prompt or use default
            $filename = 'video_' . $entry->id . '_' . time() . '.mp4';
            if ($entry->prompt) {
                $sanitized = preg_replace('/[^a-zA-Z0-9_-]/', '_', substr($entry->prompt, 0, 30));
                $filename = $sanitized . '_' . $entry->id . '.mp4';
            }

            // Stream the video directly without loading it all into memory
            return response()->streamDownload(function () use ($videoUrl) {
                // Use fopen with stream context for efficient streaming
                $context = stream_context_create([
                    'http' => [
                        'method' => 'GET',
                        'timeout' => 300,
                        'follow_location' => true,
                        'max_redirects' => 5,
                    ],
                ]);

                $handle = @fopen($videoUrl, 'rb', false, $context);
                if (!$handle) {
                    throw new RuntimeException('Failed to open video URL');
                }

                // Stream in chunks to avoid memory issues
                while (!feof($handle)) {
                    $chunk = fread($handle, 8192); // 8KB chunks
                    if ($chunk !== false) {
                        echo $chunk;
                        flush();
                    }
                }

                fclose($handle);
            }, $filename, [
                'Content-Type' => 'video/mp4',
                'Content-Disposition' => 'attachment; filename="' . $filename . '"',
                'Cache-Control' => 'no-cache, no-store, must-revalidate',
                'Pragma' => 'no-cache',
                'Expires' => '0',
            ]);
        } catch (Exception $e) {
            Log::error('Video download failed', [
                'error' => $e->getMessage(),
                'video_url' => $videoUrl,
                'entry_id' => $id,
            ]);

            abort(500, __('Failed to download video: ') . $e->getMessage());
        }
    }

}

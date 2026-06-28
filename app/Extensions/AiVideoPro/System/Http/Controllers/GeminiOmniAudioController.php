<?php

namespace App\Extensions\AiVideoPro\System\Http\Controllers;

use App\Extensions\AiVideoPro\System\Http\Requests\StoreGeminiOmniAudioRequest;
use App\Extensions\AiVideoPro\System\Models\UserGeminiOmniAudio;
use App\Extensions\AiVideoPro\System\Services\KieAIService;
use App\Helpers\Classes\ApiHelper;
use App\Http\Controllers\Controller;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

class GeminiOmniAudioController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $items = UserGeminiOmniAudio::query()
            ->where('user_id', auth()->id())
            ->where('status', 'complete')
            ->orderByDesc('id')
            ->limit(100)
            ->get([
                'id',
                'kie_audio_id',
                'preset_voice',
                'name',
                'voice_description',
                'example_dialogue',
                'created_at',
            ]);

        return response()->json(['data' => $items]);
    }

    public function store(StoreGeminiOmniAudioRequest $request): JsonResponse
    {
        if (! ApiHelper::setKieAIKey() || ApiHelper::setKieAIKey() === 'empty') {
            return response()->json(['message' => __('Please set Kie.ai API key.')], 422);
        }

        $validated = $request->validated();

        try {
            $result = KieAIService::createGeminiOmniAudio($validated);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        } catch (Exception $e) {
            return response()->json(['message' => __('Gemini Omni Audio generation failed.')], 500);
        }

        $record = UserGeminiOmniAudio::query()->create([
            'user_id'            => auth()->id(),
            'kie_audio_id'       => $result['kie_audio_id'],
            'preset_voice'       => $validated['preset_voice'],
            'name'               => $result['name'] ?? $validated['name'],
            'voice_description'  => $validated['voice_description'] ?? null,
            'example_dialogue'   => $validated['example_dialogue'] ?? null,
            'status'             => 'complete',
        ]);

        return response()->json([
            'message' => __('Audio voice created successfully.'),
            'data'    => $record,
        ], 201);
    }

    public function destroy(int $id): JsonResponse
    {
        $record = UserGeminiOmniAudio::query()
            ->where('user_id', auth()->id())
            ->where('id', $id)
            ->first();

        if ($record === null) {
            return response()->json(['message' => __('Audio not found.')], 404);
        }

        $record->delete();

        return response()->json(['message' => __('Audio removed.')]);
    }
}

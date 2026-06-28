<?php

namespace App\Extensions\AiVideoPro\System\Http\Controllers;

use App\Extensions\AiVideoPro\System\Http\Requests\StoreGeminiOmniCharacterRequest;
use App\Extensions\AiVideoPro\System\Models\UserGeminiOmniAudio;
use App\Extensions\AiVideoPro\System\Models\UserGeminiOmniCharacter;
use App\Extensions\AiVideoPro\System\Services\KieAIService;
use App\Helpers\Classes\ApiHelper;
use App\Http\Controllers\Controller;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

class GeminiOmniCharacterController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $items = UserGeminiOmniCharacter::query()
            ->where('user_id', auth()->id())
            ->where('status', 'complete')
            ->orderByDesc('id')
            ->limit(100)
            ->get([
                'id',
                'kie_character_id',
                'character_name',
                'descriptions',
                'image_url',
                'audio_ids',
                'created_at',
            ]);

        return response()->json(['data' => $items]);
    }

    public function store(StoreGeminiOmniCharacterRequest $request): JsonResponse
    {
        if (! ApiHelper::setKieAIKey() || ApiHelper::setKieAIKey() === 'empty') {
            return response()->json(['message' => __('Please set Kie.ai API key.')], 422);
        }

        $validated = $request->validated();
        $audioIds = [];

        if (! empty($validated['audio_id'])) {
            $audio = UserGeminiOmniAudio::query()
                ->where('user_id', auth()->id())
                ->where('kie_audio_id', $validated['audio_id'])
                ->where('status', 'complete')
                ->first();

            if ($audio === null) {
                return response()->json(['message' => __('Selected audio was not found in your library.')], 422);
            }

            $audioIds = [$audio->kie_audio_id];
        }

        try {
            $imageUrl = KieAIService::uploadGeminiOmniCharacterImage($request->file('reference_image'));
            $result = KieAIService::createGeminiOmniCharacter([
                'descriptions'    => $validated['descriptions'],
                'image_urls'      => [$imageUrl],
                'character_name'  => $validated['character_name'] ?? null,
                'audio_ids'       => $audioIds,
            ]);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        } catch (Exception $e) {
            return response()->json(['message' => __('Gemini Omni Character generation failed.')], 500);
        }

        $record = UserGeminiOmniCharacter::query()->create([
            'user_id'          => auth()->id(),
            'kie_character_id' => $result['kie_character_id'],
            'character_name'   => $result['character_name'] ?? ($validated['character_name'] ?? null),
            'descriptions'     => $validated['descriptions'],
            'image_url'        => $result['image_url'] ?? $imageUrl,
            'audio_ids'        => $audioIds !== [] ? $audioIds : null,
            'status'           => 'complete',
        ]);

        return response()->json([
            'message' => __('Character created successfully.'),
            'data'    => $record,
        ], 201);
    }

    public function destroy(int $id): JsonResponse
    {
        $record = UserGeminiOmniCharacter::query()
            ->where('user_id', auth()->id())
            ->where('id', $id)
            ->first();

        if ($record === null) {
            return response()->json(['message' => __('Character not found.')], 404);
        }

        $record->delete();

        return response()->json(['message' => __('Character removed.')]);
    }
}

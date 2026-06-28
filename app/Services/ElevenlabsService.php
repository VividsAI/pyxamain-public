<?php

namespace App\Services;

use App\Models\SettingTwo;
use App\Models\Voice\ElevenlabVoice;
use GuzzleHttp\Exception\GuzzleException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;

class ElevenlabsService
{
    public const URL = 'https://api.elevenlabs.io/v1/voices';
    public const COLLECTIONS_URL = 'https://api.elevenlabs.io/v1/collections';

    public const COLLECTION_ID = 'FbLSvEqYeUGkbU44ktBB';

    protected ?string $apiKey;

    public function __construct()
    {
        $this->apiKey = SettingTwo::query()->first()?->elevenlabs_api_key;
    }

    public function getVoices(): array|Collection
    {
        $response = Http::withHeaders([
            'xi-api-key' => $this->apiKey,
        ])->timeout(30)
            ->get(self::URL);

        if ($response->failed()) {
            return [];
        }

        $data = $response->json();

        return collect($data['voices'])->map(function ($voice) {
            return [
                'voice_id'    => $voice['voice_id'],
                'name'        => $voice['name'],
                'preview_url' => $voice['preview_url'],
                'category'    => $voice['category'],
            ];
        });
    }
    public function getCollection(): array
    {
        $url = 'https://api.elevenlabs.io/v2/voices';
        $pageSize = 100;

        $allVoices = [];
        $params = [
            'collection_id' => self::COLLECTION_ID,
            'page_size'     => $pageSize,
        ];

        do {
            $response = Http::withHeaders([
                'xi-api-key' => $this->apiKey,
                'Accept'     => 'application/json',
            ])->timeout(30)->get($url, $params);

            if ($response->failed()) {
                // Stop early and return whatever we fetched so far
                break;
            }

            $data = $response->json();

            // Append voices from this page
            foreach ($data['voices'] ?? [] as $voice) {
                $allVoices[$voice['voice_id']] = [
                    'voice_id'    => $voice['voice_id'] ?? null,
                    'name'        => $voice['name'] ?? null,
                    'preview_url' => $voice['preview_url'] ?? null,
                    'category'    => $voice['category'] ?? null,
                ];
            }

            // Check if more pages are available
            $hasMore = $data['has_more'] ?? false;
            $nextCursor = $data['next_cursor'] ?? $data['cursor'] ?? null;

            if ($hasMore && $nextCursor) {
                // Add cursor for the next request
                $params['cursor'] = $nextCursor;
            } else {
                break; // No more data
            }

        } while (true);

        // Return plain array of all unique voices
        return array_values($allVoices);
    }

    /**
     * @return array<string, true>
     */
    public function getVoiceIdSet(): array
    {
        $ids = [];

        foreach ($this->getVoices() as $voice) {
            if ($id = $voice['voice_id'] ?? null) {
                $ids[$id] = true;
            }
        }

        foreach ($this->getCollection() as $voice) {
            if ($id = $voice['voice_id'] ?? null) {
                $ids[$id] = true;
            }
        }

        return $ids;
    }

    public function isVoiceAvailable(string $voiceId): bool
    {
        return isset($this->getVoiceIdSet()[$voiceId]);
    }

    /**
     * @return array{elevenlabs: Collection, elevenlabServiceVoice: array<int, array<string, mixed>>}
     */
    public function resolveVoiceoverVoices(int $userId): array
    {
        $userClonedVoices = ElevenlabVoice::query()
            ->select('voice_id', 'name')
            ->where('status', 1)
            ->where('user_id', $userId)
            ->whereNotNull('voice_id')
            ->get();

        $apiVoices = collect($this->getVoices());
        $collectionVoices = $this->getCollection();
        $canValidate = $apiVoices->isNotEmpty() || $collectionVoices !== [];

        if (! $canValidate) {
            return [
                'elevenlabs'            => $userClonedVoices,
                'elevenlabServiceVoice' => $collectionVoices,
            ];
        }

        $availableIds = [];
        foreach ($apiVoices as $voice) {
            if ($id = $voice['voice_id'] ?? null) {
                $availableIds[$id] = true;
            }
        }
        foreach ($collectionVoices as $voice) {
            if ($id = $voice['voice_id'] ?? null) {
                $availableIds[$id] = true;
            }
        }

        $userVoiceIds = $userClonedVoices->pluck('voice_id')->toArray();

        $validUserClonedVoices = $userClonedVoices
            ->filter(fn (ElevenlabVoice $voice) => isset($availableIds[$voice->voice_id]))
            ->values();

        $filteredServiceVoices = [];
        foreach ($apiVoices as $voice) {
            $voiceId = $voice['voice_id'] ?? null;
            $category = $voice['category'] ?? null;

            if (! $voiceId || ! isset($availableIds[$voiceId])) {
                continue;
            }

            if (in_array($voiceId, $userVoiceIds, true) || $category === 'premade') {
                $filteredServiceVoices[] = [
                    'voice_id'    => $voiceId,
                    'name'        => $voice['name'] ?? null,
                    'preview_url' => $voice['preview_url'] ?? null,
                    'category'    => $category,
                ];
            }
        }

        $validCollectionVoices = array_values(array_filter(
            $collectionVoices,
            fn (array $voice) => isset($availableIds[$voice['voice_id'] ?? ''])
        ));

        return [
            'elevenlabs'            => $validUserClonedVoices,
            'elevenlabServiceVoice' => array_merge($filteredServiceVoices, $validCollectionVoices),
        ];
    }

    public static function resolveApiErrorMessage(GuzzleException $exception): string
    {
        if (method_exists($exception, 'getResponse') && $exception->getResponse()) {
            $body = $exception->getResponse()->getBody()->getContents();
            $data = json_decode($body, true);

            if (data_get($data, 'detail.code') === 'voice_not_found') {
                return __('The selected voice is no longer available. Please choose a different voice and try again.');
            }

            $message = data_get($data, 'detail.message');

            if (is_string($message) && $message !== '') {
                return __('ElevenLabs error: :message', ['message' => $message]);
            }
        }

        return __('Failed to connect to the AI service') . ': ' . $exception->getMessage();
    }
}

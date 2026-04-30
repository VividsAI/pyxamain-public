<?php

namespace App\Services\Youtube;

use Exception;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class YoutubeTranscriptService
{
    public string $searchapi = 'https://www.searchapi.io/api/v1/search';

    /** Timeout in seconds for SearchAPI transcript requests (SearchAPI can be slow; 0 bytes = no response in time). */
    public int $searchapiTimeout = 120;

    public function getTranscript($videoUrl, $defaultLang = 'en'): JsonResponse|array
    {
        $videoUrl = is_string($videoUrl) ? $this->normalizeYouTubeUrl($videoUrl) : $videoUrl;

        if (setting('searchapi_api_for_youtube')) {
            try {
                $captions = $this->generateTranscript($videoUrl, $defaultLang);

                return response()->json([
                    'captions'    => $captions,
                    'status_code' => 200,
                ]);
            } catch (Exception $e) {
                Log::error('YouTube transcript (SearchAPI) failed', [
                    'video_url' => $videoUrl,
                    'message'   => $e->getMessage(),
                    'exception' => get_class($e),
                ]);
                if ($e->getPrevious()) {
                    Log::debug('YouTube transcript previous exception', [
                        'previous' => $e->getPrevious()->getMessage(),
                    ]);
                }

                return response()->json([
                    'error'       => $e->getMessage(),
                    'status_code' => 500,
                ]);
            }
        }

        try {
            return $this->fetchTranscriptFromYouTube($videoUrl, $defaultLang);
        } catch (Exception $e) {
            Log::error('YouTube transcript (direct fetch) failed', [
                'video_url' => $videoUrl,
                'message'   => $e->getMessage(),
                'exception' => get_class($e),
            ]);

            return response()->json(['error' => $e->getMessage(), 'status_code' => 500]);
        }
    }

    /**
     * Fetch transcript directly from YouTube (no SearchAPI).
     */
    protected function fetchTranscriptFromYouTube(string $videoUrl, string $defaultLang = 'en'): JsonResponse
    {
        try {
            $response = Http::timeout(30)->get($videoUrl)
                ->onError(function ($response) {
                    return ['error' => 'IP blocked', 'status_code' => $response->getState()];
                })->body();

            $matches = [];
            preg_match('/"captionTracks":(\[.*?])/', $response, $matches);
            if (isset($matches[1])) {
                $captionTracks = json_decode($matches[1], true, 512, JSON_THROW_ON_ERROR);
                $captionTrack = collect($captionTracks)->firstWhere('languageCode', $defaultLang);

                if (! $captionTrack && isset($captionTracks[0]['baseUrl'])) {
                    $captionTrack = $captionTracks[0];
                }

                if ($captionTrack && isset($captionTrack['baseUrl'])) {
                    $baseUrl = html_entity_decode($captionTrack['baseUrl'], ENT_QUOTES, 'UTF-8');
                    $captionResponse = Http::timeout(30)->get($baseUrl);
                    $captions = $captionResponse->body();

                    return response()->json([
                        'captions'    => $this->cleanYouTubeTranscript($captions)['text'],
                        'status_code' => 200,
                    ]);
                }

                return response()->json(['error' => __('No caption tracks found.'), 'status_code' => 404]);
            }

            return response()->json(['error' => __('No captionTracks found in the response.'), 'status_code' => 404]);
        } catch (Exception $e) {
            Log::warning('YouTube direct fetch exception', [
                'video_url' => $videoUrl,
                'message'   => $e->getMessage(),
                'exception' => get_class($e),
            ]);

            return response()->json(['error' => $e->getMessage(), 'status_code' => 500]);
        }
    }

    public function cleanYouTubeTranscript(string $xmlString): array
    {
        $xml = @simplexml_load_string($xmlString, 'SimpleXMLElement', LIBXML_NOCDATA);

        if ($xml === false) {
            return [
                'array' => [],
                'text'  => '',
            ];
        }

        $transcriptArray = [];
        $cleanedTranscript = '';

        foreach ($xml->text as $textElement) {
            $start = (string) $textElement['start'];
            $dur = (string) $textElement['dur'];
            $text = trim((string) $textElement);

            $text = htmlspecialchars_decode($text, ENT_QUOTES);
            $text = preg_replace('/\s+/', ' ', $text);

            $transcriptArray[] = [
                'start'    => $start,
                'duration' => $dur,
                'text'     => $text,
            ];

            $cleanedTranscript .= $text . ' ';
        }

        return [
            'array' => $transcriptArray,
            'text'  => trim($cleanedTranscript),
        ];
    }

    /**
     * Generate transcript via SearchAPI. Returns transcript string or throws on failure.
     * Uses only_available=true so the API returns the first available transcript if the requested language is not available.
     *
     * @throws Exception
     */
    public function generateTranscript(string $videoUrl, string $lang = 'en'): string
    {
        $lang = trim($lang);
        if ($lang === '') {
            $lang = 'en';
        }

        $videoId = $this->getYouTubeVideoId($videoUrl);

        if (! $videoId) {
            Log::warning('YouTube transcript: video not found', ['video_url' => $videoUrl]);
            throw new Exception(__('Video not found.'));
        }

        $apiKey = setting('searchapi_api_key');

        if (empty($apiKey)) {
            Log::warning('YouTube transcript: SearchAPI key not set');
            throw new Exception(__('Searchapi API key is not set.'));
        }

        try {
            $http = Http::timeout($this->searchapiTimeout)->get($this->searchapi, [
                'api_key'        => $apiKey,
                'engine'         => 'youtube_transcripts',
                'video_id'       => $videoId,
                'lang'           => $lang,
                'only_available' => 'true',
            ]);
        } catch (ConnectionException $e) {
            Log::error('YouTube transcript: SearchAPI connection/timeout', [
                'video_id' => $videoId,
                'message'  => $e->getMessage(),
            ]);
            throw new Exception(__('The transcript service timed out. Please try again.'), 0, $e);
        } catch (Exception $e) {
            Log::error('YouTube transcript: SearchAPI request exception', [
                'video_id' => $videoId,
                'message'  => $e->getMessage(),
                'exception' => get_class($e),
            ]);
            throw new Exception(__('Transcript request error: :message', ['message' => $e->getMessage()]), 0, $e);
        }

        if (! $http->successful()) {
            $message = __('Transcript request failed. Please try again.');
            if ($http->status() === 429) {
                $message = __('Too many requests. Please try again later.');
            }
            Log::warning('YouTube transcript: SearchAPI non-success response', [
                'video_id' => $videoId,
                'status'   => $http->status(),
            ]);
            throw new Exception($message);
        }

        $body = $http->json();

        if (! is_array($body)) {
            Log::warning('YouTube transcript: invalid response body', ['video_id' => $videoId]);
            throw new Exception(__('Invalid response from transcript service.'));
        }

        if (! empty($body['error'])) {
            Log::warning('YouTube transcript: API returned error', [
                'video_id' => $videoId,
                'error'    => $body['error'],
            ]);
            throw new Exception($body['error']);
        }

        $transcripts = $body['transcripts'] ?? null;

        if (! is_array($transcripts) || empty($transcripts)) {
            $available = $body['available_languages'] ?? [];
            if (! empty($available)) {
                $langs = implode(', ', Arr::pluck($available, 'name'));
                Log::info('YouTube transcript: no transcript for requested language', [
                    'video_id' => $videoId,
                    'available_languages' => $langs,
                ]);
                throw new Exception(__('No transcript for the selected language. Available: :langs', ['langs' => $langs]));
            }
            Log::info('YouTube transcript: no transcript found', ['video_id' => $videoId]);
            throw new Exception(__('No transcript found.'));
        }

        $transcriptTexts = Arr::pluck($transcripts, 'text');
        $transcriptTexts = array_filter(array_map('trim', $transcriptTexts));

        if (empty($transcriptTexts)) {
            Log::info('YouTube transcript: transcript array empty after pluck', ['video_id' => $videoId]);
            throw new Exception(__('No transcript found.'));
        }

        return implode(' ', $transcriptTexts);
    }

    /**
     * Test the SearchAPI request (curl-style) and return detailed debug info.
     * Use this to verify API key, URL, and response without running full generate.
     *
     * @param  string  $videoId  YouTube video ID (e.g. from URL)
     * @param  string  $lang  Language code (e.g. 'en')
     * @return array{request_url: string, status_code: int|null, success: bool, response_body: string|array, error: string|null, duration_seconds: float|null}
     */
    public function testSearchApiRequest(string $videoId, string $lang = 'en'): array
    {
        $apiKey = setting('searchapi_api_key');
        $lang = trim($lang);
        if ($lang === '') {
            $lang = 'en';
        }

        $params = [
            'api_key'        => $apiKey,
            'engine'         => 'youtube_transcripts',
            'video_id'       => $videoId,
            'lang'           => $lang,
            'only_available' => 'true',
        ];
        $paramsForDisplay = array_merge($params, ['api_key' => $apiKey ? '[REDACTED]' : '(not set)']);
        $fullUrl = $this->searchapi . '?' . http_build_query($params);
        $result = [
            'request_url'      => $this->searchapi . '?' . http_build_query($paramsForDisplay),
            'curl_command'      => sprintf('curl -v -m %d %s', $this->searchapiTimeout, escapeshellarg($fullUrl)),
            'status_code'       => null,
            'success'          => false,
            'response_body'     => '',
            'error'            => null,
            'duration_seconds' => null,
        ];

        $start = microtime(true);
        try {
            $http = Http::timeout($this->searchapiTimeout)->get($this->searchapi, $params);
            $result['duration_seconds'] = round(microtime(true) - $start, 2);
            $result['status_code'] = $http->status();

            $body = $http->body();
            $decoded = json_decode($body, true);
            $result['response_body'] = $decoded !== null ? $decoded : $body;
            $result['success'] = $http->successful();
        } catch (ConnectionException $e) {
            $result['duration_seconds'] = round(microtime(true) - $start, 2);
            $result['error'] = 'ConnectionException: ' . $e->getMessage();
            Log::error('YouTube transcript test: connection failed', [
                'video_id' => $videoId,
                'message'  => $e->getMessage(),
            ]);
        } catch (Exception $e) {
            $result['duration_seconds'] = round(microtime(true) - $start, 2);
            $result['error'] = get_class($e) . ': ' . $e->getMessage();
            Log::error('YouTube transcript test: exception', [
                'video_id'  => $videoId,
                'message'   => $e->getMessage(),
                'exception' => get_class($e),
            ]);
        }

        return $result;
    }

    /**
     * Extract video ID from any common YouTube URL format.
     */
    public function getYouTubeVideoId($url)
    {
        if (empty($url) || ! is_string($url)) {
            return null;
        }

        $url = trim($url);
        $parts = parse_url($url);

        if (isset($parts['query'])) {
            parse_str($parts['query'], $query);
            if (! empty($query['v'])) {
                return $query['v'];
            }
        }

        if (isset($parts['path'])) {
            $pathParts = array_filter(explode('/', trim($parts['path'], '/')));
            $last = end($pathParts);
            if ($last !== '' && preg_match('/^[a-zA-Z0-9_-]{10,}$/', $last)) {
                return $last;
            }
        }

        return null;
    }

    /**
     * Normalize any YouTube URL to the canonical watch URL for consistent fetching.
     */
    public function normalizeYouTubeUrl(string $videoUrl): string
    {
        $videoId = $this->getYouTubeVideoId($videoUrl);

        return $videoId
            ? 'https://www.youtube.com/watch?v=' . $videoId
            : $videoUrl;
    }

    public function getSearchapi(): string
    {
        return $this->searchapi;
    }
}

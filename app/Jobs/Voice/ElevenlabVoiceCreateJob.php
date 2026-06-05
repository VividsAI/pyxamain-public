<?php

namespace App\Jobs\Voice;

use App\Models\SettingTwo;
use App\Models\Voice\ElevenlabVoice;
use CURLFile;
use Exception;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class ElevenlabVoiceCreateJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public function __construct(
        public int $eloquentId
    ) {}

    public function handle(): void
    {
        $elevenlabVoice = ElevenlabVoice::query()->find($this->eloquentId);

        if (! $elevenlabVoice) {
            throw new RuntimeException('Elevenlab voice record not found.');
        }

        $path = storage_path('app/' . $elevenlabVoice->getAttribute('path'));

        if (! is_file($path)) {
            throw new RuntimeException('Voice audio file not found.');
        }

        $apiKey = SettingTwo::getCache()?->getAttribute('elevenlabs_api_key');

        if (empty($apiKey)) {
            throw new RuntimeException('ElevenLabs API key is not configured.');
        }

        try {
            $mimeType = mime_content_type($path) ?: $this->mimeTypeFromPath($path);
            $fileName = basename($path);

            $ch = curl_init();

            curl_setopt($ch, CURLOPT_URL, 'https://api.elevenlabs.io/v1/voices/add');
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_MAXREDIRS, 10);
            curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 30);
            curl_setopt($ch, CURLOPT_TIMEOUT, 600);
            curl_setopt($ch, CURLOPT_HTTPHEADER, [
                'Xi-api-key: ' . $apiKey,
            ]);

            $postFields = [
                'files' => new CURLFile($path, $mimeType, $fileName),
                'name'  => $elevenlabVoice->getAttribute('name'),
            ];

            curl_setopt($ch, CURLOPT_POSTFIELDS, $postFields);

            $result = curl_exec($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $curlError = curl_error($ch);

            curl_close($ch);

            if ($result === false) {
                throw new RuntimeException('ElevenLabs request failed: ' . $curlError);
            }

            $data = json_decode($result, true);

            if ($httpCode < 200 || $httpCode >= 300) {
                Log::error('ElevenLabs voice clone failed', [
                    'voice_record_id' => $this->eloquentId,
                    'http_code'       => $httpCode,
                    'response'        => $data ?? $result,
                ]);

                throw new RuntimeException($this->extractApiErrorMessage($data));
            }

            if ($voiceId = data_get($data, 'voice_id')) {
                $elevenlabVoice->setAttribute('voice_id', $voiceId);
                $elevenlabVoice->save();

                return;
            }

            Log::error('ElevenLabs voice clone returned no voice_id', [
                'voice_record_id' => $this->eloquentId,
                'response'        => $data ?? $result,
            ]);

            throw new RuntimeException(__('ElevenLabs did not return a voice ID.'));
        } catch (RuntimeException $e) {
            throw $e;
        } catch (Exception $e) {
            Log::error('ElevenLabs voice clone exception', [
                'voice_record_id' => $this->eloquentId,
                'message'         => $e->getMessage(),
            ]);

            throw new RuntimeException($e->getMessage(), 0, $e);
        }
    }

    private function mimeTypeFromPath(string $path): string
    {
        return match (strtolower(pathinfo($path, PATHINFO_EXTENSION))) {
            'mp3'  => 'audio/mpeg',
            'wav'  => 'audio/wav',
            'ogg'  => 'audio/ogg',
            'flac' => 'audio/flac',
            'webm' => 'audio/webm',
            'mp4'  => 'video/mp4',
            'm4a'  => 'audio/mp4',
            default => 'application/octet-stream',
        };
    }

    private function extractApiErrorMessage(mixed $data): string
    {
        if (! is_array($data)) {
            return __('ElevenLabs voice clone request failed.');
        }

        $message = data_get($data, 'detail.message')
            ?? data_get($data, 'detail.msg')
            ?? data_get($data, 'message')
            ?? data_get($data, 'error');

        if (is_string($message) && $message !== '') {
            return $message;
        }

        $detail = data_get($data, 'detail');

        if (is_string($detail) && $detail !== '') {
            return $detail;
        }

        if (is_array($detail)) {
            $nested = $detail['message'] ?? $detail['msg'] ?? null;

            if (is_string($nested) && $nested !== '') {
                return $nested;
            }
        }

        return __('ElevenLabs voice clone request failed.');
    }
}

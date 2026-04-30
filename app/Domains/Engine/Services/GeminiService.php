<?php

namespace App\Domains\Engine\Services;

use App\Domains\Entity\Enums\EntityEnum;
use App\Helpers\Classes\ApiHelper;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

class GeminiService
{
    public array $history = [];

    public array $tools = [];

    public const ENDPOINT = 'https://generativelanguage.googleapis.com/v1beta/models/';

    public function streamGenerateContent($entity = EntityEnum::GEMINI_3_FLASH->value): PromiseInterface|Response
    {
        ApiHelper::setGeminiKey();

        $client = $this->client();
        $body = [
            'contents' => $this->getHistory(),
        ];

        if (! empty($this->tools)) {
            $body['tools'] = $this->tools;
            $body['toolConfig'] = ['functionCallingConfig' => ['mode' => 'AUTO']];
        }

        $url = sprintf('%s%s:streamGenerateContent?key=%s', self::ENDPOINT, $entity, config('gemini.api_key'));

        // timeout(0) disables the read timeout so thinking-model silent phases
        // don't trigger a premature ConnectionException. connect_timeout still
        // guards against a truly unreachable host.
        return $client
            ->withOptions([
                'stream'          => true,
                'connect_timeout' => 30,
                'timeout'         => 0,
            ])
            ->post($url, $body);
    }

    public function generateContent($entity = EntityEnum::GEMINI_3_FLASH->value): PromiseInterface|Response
    {

        ApiHelper::setGeminiKey();

        $client = $this->client();
        $body = [
            'contents' => $this->getHistory(),
        ];

        $url = sprintf('%s%s:generateContent?key=%s', self::ENDPOINT, $entity, config('gemini.api_key'));

        return $client->post($url, $body);
    }

    public function client(): PendingRequest
    {
        return Http::withHeaders([
            'Content-Type' => 'application/json',
        ])->timeout(config('gemini.request_timeout', 120));
    }

    /**
     * Read a complete JSON object from the stream by tracking brace depth,
     * ignoring braces inside quoted strings and escaped characters.
     */
    public function readLine($stream): ?string
    {
        $buffer = '';
        $depth = 0;
        $inString = false;
        $escaped = false;

        while (! $stream->eof()) {
            $char = $stream->read(1);
            $buffer .= $char;

            if ($escaped) {
                $escaped = false;

                continue;
            }

            if ($char === '\\' && $inString) {
                $escaped = true;

                continue;
            }

            if ($char === '"') {
                $inString = ! $inString;

                continue;
            }

            if (! $inString) {
                if ($char === '{') {
                    $depth++;
                } elseif ($char === '}') {
                    $depth--;
                }

                if ($depth === 0 && ! empty(trim($buffer))) {
                    return $buffer;
                }
            }
        }

        return null;
    }

    public function getHistory(): array
    {
        return $this->history;
    }

    public function setHistory(array $history): self
    {
        $this->history = $history;

        return $this;
    }

    public function setTools(array $tools): self
    {
        $this->tools = $tools;

        return $this;
    }
}

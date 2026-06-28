<?php

declare(strict_types=1);

namespace App\Domains\Engine\Services;

use App\Domains\Entity\Enums\EntityEnum;
use App\Helpers\Classes\ApiHelper;
use App\Helpers\Classes\Helper;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use JsonException;
use Psr\Http\Message\StreamInterface;

class AnthropicService
{
    public ?string $key = null;

    public bool $stream = false;

    public array $messages = [];

    public ?string $system = null;

    public ?string $model = null;
    public array $tools = [];

    public ?int $maxTokens = null;

    public const ENDPOINT = 'https://api.anthropic.com/v1/messages';

    public function stream(): PromiseInterface|Response
    {
        return $this->sendRequest();
    }

    /**
     * POST with HTTP streaming and invoke $onEvent for each Anthropic SSE payload.
     */
    public function streamEvents(callable $onEvent): Response
    {
        $response = $this->sendRequest(httpStream: true);

        if (! $response->successful()) {
            return $response;
        }

        $stream = $response->toPsrResponse()->getBody();

        while (! $stream->eof()) {
            if (connection_aborted()) {
                break;
            }

            $line = self::readStreamLine($stream);

            if ($line === '') {
                continue;
            }

            $event = self::parseStreamLine($line);

            if ($event !== null) {
                $onEvent($event);
            }
        }

        return $response;
    }

    public static function parseStreamLine(string $line): ?object
    {
        if (! str_contains($line, 'data:')) {
            return null;
        }

        $data = trim(substr($line, strpos($line, 'data:') + strlen('data:')));

        if ($data === '' || $data === '[DONE]') {
            return null;
        }

        try {
            return json_decode($data, false, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return null;
        }
    }

    private function sendRequest(bool $httpStream = false): PromiseInterface|Response
    {
        $client = $this->client();

        if ($httpStream) {
            $client = $client
                ->withOptions(['stream' => true])
                ->timeout(max(120, (int) setting('anthropic_timeout', 30)));
        }

        return $client->post(self::ENDPOINT, $this->buildRequestBody());
    }

    /**
     * @return array<string, mixed>
     */
    private function buildRequestBody(): array
    {
        $system = (bool) $this->system;
        $hasTools = ! empty($this->tools);

        $body = Helper::arrayMerge($system, [
            'model'      => $this->resolveModel(),
            'max_tokens' => $this->maxTokens ?? max(4096, (int) setting('anthropic_max_output_length', 4096)),
            'messages'   => $this->messages,
            'stream'     => $this->isStream(),
        ], [
            'system' => $this->system,
        ]);

        if ($hasTools) {
            $body['tools'] = $this->tools;
        }

        return $body;
    }

    private static function readStreamLine(StreamInterface $stream): string
    {
        $buffer = '';

        while (! $stream->eof()) {
            if ('' === ($byte = $stream->read(1))) {
                return $buffer;
            }

            $buffer .= $byte;

            if ($byte === "\n") {
                break;
            }
        }

        return $buffer;
    }

    public function client(): PendingRequest
    {
        $timeout = (int) setting('anthropic_timeout', 30);

        return Http::withHeaders([
            'x-api-key'         => $this->getKey(),
            'Accept'            => 'application/json',
            'Content-Type'      => 'application/json',
            'anthropic-version' => '2023-06-01',
        ])
            ->connectTimeout(10)
            ->timeout($timeout)
            // Keep 4xx responses available for model fallback handling.
            ->retry(2, 1000, null, false);
    }

    public function setKey(string $key): self
    {
        $this->key = $key;

        return $this;
    }

    public function getKey(): ?string
    {
        return $this->key ?? ApiHelper::setAnthropicKey();
    }

    public function isStream(): bool
    {
        return $this->stream;
    }

    public function setStream(bool $stream): self
    {
        $this->stream = $stream;

        return $this;
    }

    public function getMessages(): array
    {
        return $this->messages;
    }

    public function setMessages(array $messages): self
    {
        $this->messages = $messages;

        return $this;
    }

    public function setSystem(?string $system): self
    {
        $this->system = $system;

        return $this;
    }

    public function setModel(string $model): self
    {
        $this->model = $model;

        return $this;
    }

    public function setMaxTokens(int $maxTokens): self
    {
        $this->maxTokens = $maxTokens;

        return $this;
    }

    public function setTools(array $tools): self
    {
        $this->tools = $tools;

        return $this;
    }

    private function resolveModel(): string
    {
        $model = $this->model ?? (string) setting('anthropic_default_model');

        return EntityEnum::fromSlug($model)?->value ?? $model;
    }

}

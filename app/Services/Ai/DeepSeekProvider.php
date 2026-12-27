<?php

namespace App\Services\Ai;

use App\Services\Ai\Data\AiConfig;
use App\Services\Ai\Exceptions\AiException;
use App\Services\Ai\Exceptions\AiNotConfiguredException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * DeepSeek chat provider (OpenAI-compatible Chat Completions API).
 *
 * Supports streaming SSE, multimodal (base64 image) user messages, thinking mode and
 * a lightweight model-list check for the admin "Test connection" button.
 */
class DeepSeekProvider
{
    /**
     * @return array<int, string>
     */
    public function listModels(AiConfig $config): array
    {
        $this->ensureConfigured($config);

        try {
            $response = Http::withToken($config->apiKey)
                ->acceptJson()
                ->timeout(min($config->timeout, 45))
                ->connectTimeout($config->connectTimeout)
                ->get($this->endpoint($config, '/models'));
        } catch (ConnectionException $e) {
            throw $this->connectionError($e);
        } catch (Throwable $e) {
            throw new AiException('DeepSeek se connect nahi ho paya: '.$e->getMessage(), 0, null, $e);
        }

        if ($response->status() >= 400) {
            throw $this->httpError($response->status(), $this->responseBody($response), 'DeepSeek models request failed');
        }

        $payload = $response->json();
        $models = [];

        if (is_array($payload['data'] ?? null)) {
            foreach ($payload['data'] as $item) {
                $id = is_array($item) ? ($item['id'] ?? null) : null;

                if (is_string($id) && $id !== '') {
                    $models[] = $id;
                }
            }
        }

        return array_values(array_unique($models));
    }

    /**
     * Send a chat completion. Passing $onDelta streams the answer token by token.
     * Returning false from either callback cancels reading the upstream stream.
     *
     * @param  array<int, array<string, mixed>>  $messages
     * @param  array<int, array<string, mixed>>|null  $tools
     * @return array{content: string, reasoning: ?string, usage: array<string, mixed>, finish_reason: ?string, model: string, refusal: ?string, tool_calls: array<int, array<string, mixed>>, duration_ms: int}
     */
    public function chat(AiConfig $config, array $messages, ?callable $onDelta = null, ?callable $onReasoning = null, ?array $tools = null): array
    {
        $this->ensureConfigured($config);

        $startedAt = microtime(true);
        $streaming = $onDelta !== null;

        $payload = [
            'model' => $config->model,
            'messages' => $messages,
            'stream' => $streaming,
            'max_tokens' => $config->maxTokens,
            'thinking' => ['type' => $config->thinking ? 'enabled' : 'disabled'],
        ];

        if ($config->thinking) {
            $payload['reasoning_effort'] = 'high';
        } else {
            $payload['temperature'] = $config->temperature;
        }

        if (is_array($tools) && $tools !== []) {
            $payload['tools'] = array_values($tools);
        }

        if ($streaming) {
            $payload['stream_options'] = ['include_usage' => true];
        }

        $request = Http::withToken($config->apiKey)
            ->acceptJson()
            ->asJson()
            ->timeout($config->timeout)
            ->connectTimeout($config->connectTimeout);

        if ($streaming) {
            $request = $request->withOptions([
                'stream' => true,
                'read_timeout' => $config->timeout,
            ]);
        }

        try {
            $response = $request->post($this->endpoint($config, '/chat/completions'), $payload);
        } catch (ConnectionException $e) {
            throw $this->connectionError($e);
        } catch (Throwable $e) {
            throw new AiException('DeepSeek request failed: '.$e->getMessage(), 0, null, $e);
        }

        if ($response->status() >= 400) {
            throw $this->httpError($response->status(), $this->responseBody($response), 'DeepSeek request failed');
        }

        $result = $streaming
            ? $this->readStream($response, $config, $onDelta, $onReasoning)
            : $this->readJson($response, $config);

        $result['duration_ms'] = (int) round((microtime(true) - $startedAt) * 1000);

        return $result;
    }

    /**
     * @return array{content: string, reasoning: ?string, usage: array<string, mixed>, finish_reason: ?string, model: string, refusal: ?string, tool_calls: array<int, array<string, mixed>>}
     */
    protected function readJson(Response $response, AiConfig $config): array
    {
        $payload = $response->json();

        if (! is_array($payload)) {
            throw new AiException('DeepSeek se invalid response mila. Dobara try karo.', $response->status());
        }

        if (isset($payload['error'])) {
            throw $this->httpError(400, json_encode($payload) ?: '', 'DeepSeek error');
        }

        $choice = is_array($payload['choices'][0] ?? null) ? $payload['choices'][0] : [];
        $message = is_array($choice['message'] ?? null) ? $choice['message'] : [];

        return [
            'content' => (string) ($message['content'] ?? ''),
            'reasoning' => isset($message['reasoning_content']) ? (string) $message['reasoning_content'] : null,
            'usage' => is_array($payload['usage'] ?? null) ? $payload['usage'] : [],
            'finish_reason' => isset($choice['finish_reason']) ? (string) $choice['finish_reason'] : null,
            'model' => (string) ($payload['model'] ?? $config->model),
            'refusal' => isset($message['refusal']) ? (string) $message['refusal'] : null,
            'tool_calls' => $this->normalizeToolCalls($message['tool_calls'] ?? []),
        ];
    }

    /**
     * @return array{content: string, reasoning: ?string, usage: array<string, mixed>, finish_reason: ?string, model: string, refusal: ?string, tool_calls: array<int, array<string, mixed>>}
     */
    protected function readStream(Response $response, AiConfig $config, callable $onDelta, ?callable $onReasoning): array
    {
        $state = [
            'content' => '',
            'reasoning' => '',
            'usage' => [],
            'finish_reason' => null,
            'model' => $config->model,
            'refusal' => null,
            'tool_calls' => [],
            'done' => false,
            'cancelled' => false,
        ];

        $handleData = function (string $data) use (&$state, $onDelta, $onReasoning): void {
            $data = trim($data);

            if ($data === '') {
                return;
            }

            if ($data === '[DONE]') {
                $state['done'] = true;

                return;
            }

            $json = json_decode($data, true);

            if (! is_array($json)) {
                return;
            }

            if (isset($json['error'])) {
                $error = $json['error'];
                $message = is_array($error) ? ($error['message'] ?? 'DeepSeek stream error') : (string) $error;

                throw new AiException('DeepSeek error: '.Str::limit((string) $message, 220), 0, (string) $message);
            }

            if (isset($json['model']) && is_string($json['model']) && $json['model'] !== '') {
                $state['model'] = $json['model'];
            }

            if (isset($json['usage']) && is_array($json['usage'])) {
                $state['usage'] = $json['usage'];
            }

            $choice = is_array($json['choices'][0] ?? null) ? $json['choices'][0] : null;

            if (! $choice) {
                return;
            }

            if (! empty($choice['finish_reason'])) {
                $state['finish_reason'] = (string) $choice['finish_reason'];
            }

            $delta = is_array($choice['delta'] ?? null) ? $choice['delta'] : [];

            if (isset($delta['content']) && is_string($delta['content']) && $delta['content'] !== '') {
                $state['content'] .= $delta['content'];

                if ($onDelta($delta['content']) === false) {
                    $state['cancelled'] = true;

                    return;
                }
            }

            if (isset($delta['reasoning_content']) && is_string($delta['reasoning_content']) && $delta['reasoning_content'] !== '') {
                $state['reasoning'] .= $delta['reasoning_content'];

                if ($onReasoning && $onReasoning($delta['reasoning_content']) === false) {
                    $state['cancelled'] = true;

                    return;
                }
            }

            if (isset($delta['refusal']) && is_string($delta['refusal']) && $delta['refusal'] !== '') {
                $state['refusal'] = $delta['refusal'];
            }

            if (isset($delta['tool_calls']) && is_array($delta['tool_calls'])) {
                foreach ($delta['tool_calls'] as $toolCall) {
                    if (! is_array($toolCall)) {
                        continue;
                    }

                    $index = isset($toolCall['index']) ? (int) $toolCall['index'] : count($state['tool_calls']);

                    if (! isset($state['tool_calls'][$index])) {
                        $state['tool_calls'][$index] = [
                            'id' => '',
                            'type' => 'function',
                            'function' => ['name' => '', 'arguments' => ''],
                        ];
                    }

                    if (! empty($toolCall['id'])) {
                        $state['tool_calls'][$index]['id'] = (string) $toolCall['id'];
                    }

                    if (! empty($toolCall['type'])) {
                        $state['tool_calls'][$index]['type'] = (string) $toolCall['type'];
                    }

                    $function = is_array($toolCall['function'] ?? null) ? $toolCall['function'] : [];

                    if (isset($function['name']) && is_string($function['name'])) {
                        $state['tool_calls'][$index]['function']['name'] .= $function['name'];
                    }

                    if (isset($function['arguments'])) {
                        $arguments = $function['arguments'];

                        if (is_array($arguments)) {
                            $arguments = json_encode($arguments) ?: '';
                        }

                        if (is_string($arguments)) {
                            $state['tool_calls'][$index]['function']['arguments'] .= $arguments;
                        }
                    }
                }
            }
        };

        $body = $response->toPsrResponse()->getBody();
        $buffer = '';

        try {
            while (! $body->eof() && ! $state['done'] && ! $state['cancelled']) {
                $chunk = $body->read(4096);

                if ($chunk === '') {
                    if ($body->eof()) {
                        break;
                    }

                    usleep(5000);

                    continue;
                }

                $buffer .= $chunk;

                while (($pos = strpos($buffer, "\n")) !== false) {
                    $line = rtrim(substr($buffer, 0, $pos), "\r");
                    $buffer = substr($buffer, $pos + 1);

                    if (! str_starts_with($line, 'data:')) {
                        continue;
                    }

                    $handleData(substr($line, 5));

                    if ($state['done'] || $state['cancelled']) {
                        break;
                    }
                }
            }

            if (! $state['done'] && ! $state['cancelled'] && trim($buffer) !== '') {
                $line = trim($buffer);

                if (str_starts_with($line, 'data:')) {
                    $handleData(substr($line, 5));
                }
            }
        } finally {
            try {
                $body->close();
            } catch (Throwable) {
                // Already closed.
            }
        }

        $toolCalls = $state['tool_calls'];
        ksort($toolCalls);

        return [
            'content' => $state['content'],
            'reasoning' => $state['reasoning'] !== '' ? $state['reasoning'] : null,
            'usage' => $state['usage'],
            'finish_reason' => $state['finish_reason'],
            'model' => $state['model'],
            'refusal' => $state['refusal'],
            'tool_calls' => $this->normalizeToolCalls($toolCalls),
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function normalizeToolCalls(mixed $raw): array
    {
        if (! is_array($raw)) {
            return [];
        }

        $calls = [];

        foreach ($raw as $index => $item) {
            if (! is_array($item)) {
                continue;
            }

            $function = is_array($item['function'] ?? null) ? $item['function'] : [];
            $name = $function['name'] ?? null;

            if (! is_string($name) || $name === '') {
                continue;
            }

            $arguments = $function['arguments'] ?? '';

            if (is_array($arguments)) {
                $arguments = json_encode($arguments) ?: '';
            }

            $calls[] = [
                'id' => (string) (! empty($item['id']) ? $item['id'] : 'call_'.count($calls)),
                'type' => (string) ($item['type'] ?? 'function'),
                'function' => [
                    'name' => $name,
                    'arguments' => (string) $arguments,
                ],
            ];
        }

        return $calls;
    }

    protected function ensureConfigured(AiConfig $config): void
    {
        if (! $config->configured()) {
            throw new AiNotConfiguredException('Mijan AI configure nahi hua. Admin → AI Settings me DeepSeek API key aur model set karo.');
        }
    }

    protected function endpoint(AiConfig $config, string $path): string
    {
        return rtrim($config->baseUrl, '/').'/'.ltrim($path, '/');
    }

    protected function responseBody(Response $response): string
    {
        try {
            return Str::limit((string) $response->body(), 4000, '');
        } catch (Throwable) {
            return '';
        }
    }

    protected function httpError(int $status, string $body, string $fallback): AiException
    {
        $json = json_decode($body, true);
        $providerMessage = is_array($json) ? ($json['error']['message'] ?? ($json['message'] ?? null)) : null;

        if (is_array($providerMessage)) {
            $providerMessage = json_encode($providerMessage);
        }

        $providerMessage = is_string($providerMessage) && trim($providerMessage) !== ''
            ? trim($providerMessage)
            : null;

        Log::warning('DeepSeek request failed', [
            'status' => $status,
            'provider_message' => $providerMessage ? Str::limit($providerMessage, 500) : null,
        ]);

        $friendly = match (true) {
            $status === 400 => 'DeepSeek request reject kar diya'.($providerMessage ? ': '.Str::limit($providerMessage, 220) : '.'),
            $status === 401 => 'DeepSeek API key invalid ya expired lag rahi hai. Admin → AI Settings me key update karo.',
            $status === 402 => 'DeepSeek account me balance insufficient hai. Platform pe credits add karo.',
            $status === 403 => 'DeepSeek ne is key ko is model ke liye allow nahi kiya.',
            $status === 404 => 'DeepSeek model ya endpoint nahi mila. Admin → AI Settings me model ID check karo.',
            $status === 422 => 'DeepSeek ne request data reject kiya'.($providerMessage ? ': '.Str::limit($providerMessage, 220) : '.'),
            $status === 429 => 'DeepSeek rate limit hit hua. Thodi der baad try karo.',
            $status >= 500 => 'DeepSeek service abhi busy hai. Thodi der baad try karo.',
            default => $providerMessage ? 'DeepSeek error: '.Str::limit($providerMessage, 220) : $fallback,
        };

        return new AiException($friendly, $status, $providerMessage);
    }

    protected function connectionError(ConnectionException $e): AiException
    {
        $raw = $e->getMessage();

        Log::warning('DeepSeek connection failed', ['error' => Str::limit($raw, 400)]);

        $lower = strtolower($raw);
        $friendly = str_contains($lower, 'timed out') || str_contains($lower, 'timeout')
            ? 'DeepSeek response timeout ho gaya. Dobara try karo ya chhota prompt bhejo.'
            : 'DeepSeek se connect nahi ho paya. Internet / base URL check karo.';

        return new AiException($friendly, 0, Str::limit($raw, 300), $e);
    }
}

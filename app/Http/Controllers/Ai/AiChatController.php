<?php

namespace App\Http\Controllers\Ai;

use App\Http\Controllers\Controller;
use App\Http\Requests\Ai\AiChatRequest;
use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Services\Ai\AiAccessService;
use App\Services\Ai\AiChatService;
use App\Services\Ai\AiSettingsService;
use App\Services\Ai\Data\AiConfig;
use App\Services\Ai\Exceptions\AiException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class AiChatController extends Controller
{
    public function chat(AiChatRequest $request, AiSettingsService $settings, AiChatService $chat, AiAccessService $access): JsonResponse|StreamedResponse
    {
        $config = $settings->config();

        if (! $config->configured()) {
            // Never expose provider/model details to traders — keep the Mijan AI white-label experience.
            return response()->json(['message' => 'Mijan AI abhi available nahi hai. Thodi der baad try karo.'], 503);
        }

        $prompt = trim((string) $request->input('message', ''));
        $images = array_values((array) $request->input('images', []));
        $toolResults = array_values((array) $request->input('tool_results', []));
        $context = (array) $request->input('context', []);
        $candles = array_values((array) $request->input('candles', []));
        $detailedErrors = (bool) $request->user()?->isAdmin();

        if ($toolResults !== []) {
            try {
                // Tool-round continuations belong to a prompt that was already counted; don't consume quota again.
                $access->assertCanUseBot($request->user());
            } catch (AiException $e) {
                return response()->json(['message' => $e->getMessage()], $e->status ?: 403);
            }

            $conversationId = $request->integer('conversation_id') ?: null;
            $conversation = $conversationId ? $chat->findOwnedConversation($request->user(), $conversationId) : null;

            if (! $conversation) {
                return response()->json(['message' => 'Conversation nahi mili. Page refresh karke dobara try karo.'], 422);
            }

            $chat->recordToolResults($conversation, $toolResults);
            $messages = $chat->buildMessages($conversation, '', [], $context, $candles, null, false);

            return $this->streamResponse($config, $conversation, null, $messages, $chat, $detailedErrors);
        }

        // Validates data URLs / file signatures; throws 422 on invalid attachments.
        $normalizedImages = $chat->normalizeImages($images);

        try {
            $access->consumePrompt($request->user());
        } catch (AiException $e) {
            return response()->json(['message' => $e->getMessage()], $e->status ?: 403);
        }

        $conversation = $chat->resolveConversation($request->user(), $request->integer('conversation_id') ?: null);
        $localReply = $normalizedImages === [] ? $chat->localGreetingReply($prompt, $request->user()) : null;

        if ($localReply !== null) {
            $userMessage = $chat->recordUserMessage($conversation, $prompt, []);
            $assistant = $chat->completeLocalAssistantMessage($conversation, $localReply);

            return $this->streamLocalReply($conversation, $userMessage, $assistant, $localReply);
        }

        $messages = $chat->buildMessages($conversation, $prompt, $normalizedImages, $context, $candles);
        $userMessage = $chat->recordUserMessage($conversation, $prompt, $normalizedImages);

        return $this->streamResponse($config, $conversation, $userMessage, $messages, $chat, $detailedErrors);
    }

    protected function streamLocalReply(AiConversation $conversation, AiMessage $userMessage, AiMessage $assistant, string $reply): StreamedResponse
    {
        return response()->stream(function () use ($conversation, $userMessage, $assistant, $reply) {
            $emit = function (string $event, array $data): bool {
                $encoded = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE) ?: '{}';

                echo 'event: '.$event."\n";
                echo 'data: '.$encoded."\n\n";

                if (! app()->runningUnitTests()) {
                    if (ob_get_level() > 0) {
                        @ob_flush();
                    }

                    flush();
                }

                return ! connection_aborted();
            };

            $emit('meta', [
                'conversation_id' => $conversation->id,
                'user_message_id' => $userMessage->id,
                'model' => 'mijan-local',
            ]);
            $emit('delta', ['text' => $reply]);
            $emit('done', [
                'conversation_id' => $conversation->id,
                'message_id' => $assistant->id,
                'model' => 'mijan-local',
                'finish_reason' => 'local',
                'usage' => [],
            ]);
        }, 200, [
            'Content-Type' => 'text/event-stream; charset=UTF-8',
            'Cache-Control' => 'no-cache, no-transform',
            'X-Accel-Buffering' => 'no',
            'Connection' => 'keep-alive',
        ]);
    }

    /**
     * @param  array<int, array<string, mixed>>  $messages
     */
    protected function streamResponse(
        AiConfig $config,
        AiConversation $conversation,
        ?AiMessage $userMessage,
        array $messages,
        AiChatService $chat,
        bool $detailedErrors = false,
    ): StreamedResponse {
        return response()->stream(function () use ($config, $conversation, $userMessage, $messages, $chat, $detailedErrors) {
            ignore_user_abort(true);
            @ini_set('zlib.output_compression', '0');

            $emit = function (string $event, array $data): bool {
                $encoded = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE) ?: '{}';

                echo 'event: '.$event."\n";
                echo 'data: '.$encoded."\n\n";

                if (! app()->runningUnitTests()) {
                    if (ob_get_level() > 0) {
                        @ob_flush();
                    }

                    flush();
                }

                return ! connection_aborted();
            };

            $emit('meta', [
                'conversation_id' => $conversation->id,
                'user_message_id' => $userMessage?->id,
                'model' => $config->model,
            ]);

            try {
                $result = $chat->streamReply($conversation, $config, $messages, $emit);
                $toolCalls = is_array($result['tool_calls'] ?? null) ? array_values($result['tool_calls']) : [];

                if ($toolCalls !== []) {
                    $assistant = $chat->completeToolCallMessage($conversation, $result);

                    $emit('tool_calls', [
                        'conversation_id' => $conversation->id,
                        'assistant_message_id' => $assistant->id,
                        'tool_calls' => $toolCalls,
                        'model' => $result['model'] ?? $config->model,
                    ]);

                    return;
                }

                $assistant = $chat->completeAssistantMessage($conversation, $result);

                $emit('done', [
                    'conversation_id' => $conversation->id,
                    'message_id' => $assistant->id,
                    'model' => $result['model'] ?? $config->model,
                    'finish_reason' => $result['finish_reason'] ?? null,
                    'usage' => $result['usage'] ?? [],
                ]);
            } catch (Throwable $e) {
                $message = ($detailedErrors && $e instanceof AiException)
                    ? $e->getMessage()
                    : 'Mijan AI abhi jawab nahi de paya. Thodi der baad try karo.';

                Log::error('Mijan AI chat failed', [
                    'conversation_id' => $conversation->id,
                    'error' => Str::limit($e->getMessage(), 500),
                ]);

                $emit('error', ['message' => $message]);
            }
        }, 200, [
            'Content-Type' => 'text/event-stream; charset=UTF-8',
            'Cache-Control' => 'no-cache, no-transform',
            'X-Accel-Buffering' => 'no',
            'Connection' => 'keep-alive',
        ]);
    }
}

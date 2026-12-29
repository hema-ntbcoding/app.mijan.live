<?php

namespace Tests\Feature\Ai;

use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Models\User;
use App\Services\Ai\AiChatService;
use App\Services\Ai\AiSettingsService;
use App\Services\Ai\AiToolCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AiChatTest extends TestCase
{
    use RefreshDatabase;

    private User $trader;

    protected function setUp(): void
    {
        parent::setUp();

        $this->trader = User::factory()->create(['role' => 'trader']);
        config()->set('ai.providers.deepseek.api_key', null);
        config()->set('ai.providers.deepseek.base_url', 'https://api.deepseek.com');
        config()->set('ai.providers.deepseek.model', 'deepseek-flash');
    }

    private function configureAi(array $overrides = []): void
    {
        app(AiSettingsService::class)->save(array_merge([
            'api_key' => 'sk-test-key',
            'model' => 'deepseek-flash',
            'base_url' => 'https://api.deepseek.com',
            'thinking_enabled' => false,
            'is_enabled' => true,
        ], $overrides));
    }

    private function pngDataUrl(): string
    {
        return 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAusB9Y9Z8WQAAAAASUVORK5CYII=';
    }

    /**
     * @param  array<int, array<string, mixed>>  $deltas
     */
    private function sseBody(array $deltas, ?array $usage = null, string $model = 'deepseek-flash'): string
    {
        $lines = [];

        foreach ($deltas as $delta) {
            $lines[] = 'data: '.json_encode([
                'id' => 'chatcmpl-test',
                'object' => 'chat.completion.chunk',
                'model' => $model,
                'choices' => [['index' => 0, 'delta' => $delta, 'finish_reason' => null]],
            ], JSON_UNESCAPED_UNICODE);
            $lines[] = '';
        }

        $lines[] = 'data: '.json_encode([
            'id' => 'chatcmpl-test',
            'object' => 'chat.completion.chunk',
            'model' => $model,
            'choices' => [['index' => 0, 'delta' => [], 'finish_reason' => 'stop']],
            'usage' => $usage ?? ['prompt_tokens' => 20, 'completion_tokens' => 8, 'total_tokens' => 28],
        ], JSON_UNESCAPED_UNICODE);
        $lines[] = '';
        $lines[] = 'data: [DONE]';
        $lines[] = '';

        return implode("\n", $lines);
    }

    /**
     * @param  array<int, array{id: string, name: string, arguments: array<string, mixed>|string}>  $calls
     */
    private function toolCallSseBody(array $calls, ?string $preamble = null, string $model = 'deepseek-flash'): string
    {
        $lines = [];

        if ($preamble !== null) {
            $lines[] = 'data: '.json_encode([
                'id' => 'chatcmpl-test',
                'object' => 'chat.completion.chunk',
                'model' => $model,
                'choices' => [['index' => 0, 'delta' => ['role' => 'assistant', 'content' => $preamble], 'finish_reason' => null]],
            ], JSON_UNESCAPED_UNICODE);
            $lines[] = '';
        }

        foreach ($calls as $index => $call) {
            $arguments = is_array($call['arguments']) ? json_encode($call['arguments'], JSON_UNESCAPED_UNICODE) : (string) $call['arguments'];
            $half = intdiv(strlen($arguments), 2);

            foreach ([substr($arguments, 0, $half), substr($arguments, $half)] as $chunkIndex => $chunk) {
                $toolCallDelta = [
                    'index' => $index,
                    'type' => 'function',
                    'function' => ['arguments' => $chunk],
                ];

                if ($chunkIndex === 0) {
                    $toolCallDelta['id'] = $call['id'];
                    $toolCallDelta['function']['name'] = $call['name'];
                }

                $lines[] = 'data: '.json_encode([
                    'id' => 'chatcmpl-test',
                    'object' => 'chat.completion.chunk',
                    'model' => $model,
                    'choices' => [['index' => 0, 'delta' => ['tool_calls' => [$toolCallDelta]], 'finish_reason' => null]],
                ], JSON_UNESCAPED_UNICODE);
                $lines[] = '';
            }
        }

        $lines[] = 'data: '.json_encode([
            'id' => 'chatcmpl-test',
            'object' => 'chat.completion.chunk',
            'model' => $model,
            'choices' => [['index' => 0, 'delta' => [], 'finish_reason' => 'tool_calls']],
            'usage' => ['prompt_tokens' => 30, 'completion_tokens' => 12, 'total_tokens' => 42],
        ], JSON_UNESCAPED_UNICODE);
        $lines[] = '';
        $lines[] = 'data: [DONE]';
        $lines[] = '';

        return implode("\n", $lines);
    }

    /**
     * @return array<int, array{event: string, data: mixed}>
     */
    private function parseSse(string $content): array
    {
        $events = [];

        foreach (preg_split('/\n\n+/', trim($content)) ?: [] as $block) {
            $event = 'message';
            $data = null;

            foreach (explode("\n", $block) as $line) {
                if (str_starts_with($line, 'event:')) {
                    $event = trim(substr($line, 6));
                } elseif (str_starts_with($line, 'data:')) {
                    $data = json_decode(trim(substr($line, 5)), true);
                }
            }

            $events[] = ['event' => $event, 'data' => $data];
        }

        return $events;
    }

    /**
     * @return array<string, mixed>
     */
    private function chartPayload(string $message = 'SBIN ka trend batao'): array
    {
        return [
            'message' => $message,
            'context' => [
                'instrument' => 'symbol:1',
                'instrumentMeta' => ['code' => 'NSE:SBIN-EQ', 'name' => 'State Bank of India'],
                'timeframe' => '5m',
                'digits' => 2,
                'candleCount' => 2,
                'latestCandle' => [
                    'time' => 1792900000,
                    'open' => 800.5,
                    'high' => 805.25,
                    'low' => 799.1,
                    'close' => 803.4,
                    'volume' => 12000,
                ],
                'firstVisibleCandleTime' => 1792899700,
                'lastVisibleCandleTime' => 1792900000,
                'drawings' => [
                    ['id' => 1, 'tool' => 'hline', 'label' => 'Resistance', 'points' => [['time' => 1792900000, 'price' => 805]]],
                ],
            ],
            'candles' => [
                ['time' => 1792899700, 'open' => 798.2, 'high' => 801.0, 'low' => 797.5, 'close' => 800.5, 'volume' => 9000],
                ['time' => 1792900000, 'open' => 800.5, 'high' => 805.25, 'low' => 799.1, 'close' => 803.4, 'volume' => 12000],
            ],
        ];
    }

    public function test_guests_are_redirected_to_login_from_chat_endpoint(): void
    {
        $this->post(route('ai.chat'), ['message' => 'Hello'])->assertRedirect(route('auth.login'));
    }

    public function test_unconfigured_or_disabled_ai_returns_503(): void
    {
        $this->actingAs($this->trader)
            ->postJson(route('ai.chat'), ['message' => 'Hello'])
            ->assertStatus(503)
            ->assertJsonPath('message', 'Mijan AI abhi available nahi hai. Thodi der baad try karo.');

        $this->configureAi(['is_enabled' => false]);

        $this->actingAs($this->trader)
            ->postJson(route('ai.chat'), ['message' => 'Hello'])
            ->assertStatus(503)
            ->assertJsonPath('message', 'Mijan AI abhi available nahi hai. Thodi der baad try karo.');
    }

    public function test_chat_request_validates_prompt_and_image_payloads(): void
    {
        $this->configureAi();
        Http::fake();

        $this->actingAs($this->trader)
            ->postJson(route('ai.chat'), ['message' => '   '])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['message']);

        $this->actingAs($this->trader)
            ->postJson(route('ai.chat'), [
                'message' => 'Read this',
                'images' => ['data:image/png;base64,bm90LWFuLWltYWdl'],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['images.0']);

        $this->actingAs($this->trader)
            ->postJson(route('ai.chat'), [
                'message' => 'Too many images',
                'images' => array_fill(0, 5, $this->pngDataUrl()),
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['images']);

        $this->actingAs($this->trader)
            ->postJson(route('ai.chat'), [
                'message' => 'Bad candle shape',
                'candles' => [['time' => 1792900000, 'open' => 'abc', 'high' => 1, 'low' => 1, 'close' => 1]],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['candles.0.open']);

        Http::assertNothingSent();
        $this->assertDatabaseCount('ai_conversations', 0);
    }

    public function test_chat_streams_real_reply_with_chart_context_and_persists_history(): void
    {
        $this->configureAi();

        Http::fake([
            'https://api.deepseek.com/chat/completions' => Http::response(
                $this->sseBody([
                    ['role' => 'assistant', 'content' => 'Namaste '],
                    ['role' => 'assistant', 'content' => '**SBIN** bullish structure dikh raha hai.'],
                ]),
                200,
                ['Content-Type' => 'text/event-stream'],
            ),
        ]);

        $response = $this->actingAs($this->trader)->postJson(route('ai.chat'), $this->chartPayload());

        $response->assertOk();
        $this->assertStringContainsString('text/event-stream', strtolower((string) $response->headers->get('content-type')));

        $events = $this->parseSse($response->streamedContent());
        $names = array_column($events, 'event');

        $this->assertSame(['meta', 'delta', 'delta', 'done'], $names);
        $this->assertSame('Namaste ', $events[1]['data']['text']);
        $this->assertSame('**SBIN** bullish structure dikh raha hai.', $events[2]['data']['text']);
        $this->assertSame(28, $events[3]['data']['usage']['total_tokens']);
        $this->assertSame('deepseek-flash', $events[3]['data']['model']);

        $conversation = AiConversation::query()->firstOrFail();

        $this->assertSame($this->trader->id, $conversation->user_id);
        $this->assertSame('SBIN ka trend batao', $conversation->title);
        $this->assertSame($conversation->id, $events[0]['data']['conversation_id']);
        $this->assertSame($conversation->id, $events[3]['data']['conversation_id']);

        $messages = AiMessage::query()->where('ai_conversation_id', $conversation->id)->orderBy('id')->get();

        $this->assertSame(['user', 'assistant'], $messages->pluck('role')->all());
        $this->assertSame('SBIN ka trend batao', $messages[0]->content);
        $this->assertSame('Namaste **SBIN** bullish structure dikh raha hai.', $messages[1]->content);
        $this->assertSame(28, $messages[1]->metadata['usage']['total_tokens']);
        $this->assertSame('stop', $messages[1]->metadata['finish_reason']);

        Http::assertSent(function ($request) {
            if ($request->url() !== 'https://api.deepseek.com/chat/completions') {
                return false;
            }

            if (! $request->hasHeader('Authorization', 'Bearer sk-test-key')) {
                return false;
            }

            $data = $request->data();
            $system = $data['messages'][0]['content'] ?? '';
            $last = end($data['messages']);

            return $data['model'] === 'deepseek-flash'
                && $data['stream'] === true
                && $data['stream_options']['include_usage'] === true
                && $data['thinking'] === ['type' => 'disabled']
                && array_key_exists('temperature', $data)
                && is_array($data['tools'] ?? null)
                && count($data['tools']) === 20
                && in_array('create_drawings', array_map(fn ($tool) => $tool['function']['name'] ?? '', $data['tools']), true)
                && in_array('scan_fvgs', array_map(fn ($tool) => $tool['function']['name'] ?? '', $data['tools']), true)
                && $data['max_tokens'] === 800
                && str_contains($system, 'Chart tools ARE connected')
                && str_contains($system, '## Chart tools')
                && str_contains($system, '## Drawing tools — complete customization reference')
                && str_contains($system, 'scan_fvgs')
                && ! str_contains($system, 'No chart tools were selected for this message')
                && ! str_contains($system, 'NOT connected yet')
                && str_contains($system, 'You are Mijan AI')
                && str_contains($system, 'Trader Bot')
                && ! str_contains(strtolower($system), 'copilot')
                && str_contains($system, '## Scope lock')
                && str_contains($system, 'Your one and only job is to help the user with trading and markets.')
                && str_contains($system, 'REFUSE every non-trading request')
                && str_contains($system, 'Never say or imply that you can help with account details')
                && str_contains($system, 'The only personal detail you know about the signed-in user is their first name: '.$this->trader->first_name)
                && str_contains($system, '- First name: '.$this->trader->first_name)
                && str_contains($system, 'You do not know any other account details')
                && ! str_contains($system, 'Username:')
                && ! str_contains($system, 'User code')
                && ! str_contains($system, 'Role: Trader')
                && ! str_contains($system, 'Account status')
                && ! str_contains($system, (string) $this->trader->email)
                && str_contains($system, 'NSE:SBIN-EQ')
                && str_contains($system, 'State Bank of India')
                && str_contains($system, 'Timeframe: 5m')
                && str_contains($system, 'H 805.25')
                && str_contains($system, 'Resistance')
                && str_contains($system, 'SMC swing levels (MQL5 SMC Visual Engine): 0 active')
                && str_contains($system, 'FVG / imbalance zones (MQL5 SMC Imbalance Engine): 0 zones')
                && str_contains($system, 'SMC blocks (MQL5 SMC OrderBlock Engine): 0 blocks')
                && str_contains($system, 'time_epoch 1792900000')
                && str_contains($system, '1792899700,')
                && str_contains($system, '798.2,801,797.5,800.5,9000')
                && $last['role'] === 'user'
                && $last['content'] === 'SBIN ka trend batao';
        });
    }

    public function test_greeting_and_thanks_are_answered_locally_with_zero_tokens_and_no_provider_call(): void
    {
        $this->configureAi();
        Http::fake();

        $first = $this->actingAs($this->trader)->postJson(route('ai.chat'), ['message' => 'Hi']);
        $first->assertOk();
        $this->assertStringContainsString('text/event-stream', strtolower((string) $first->headers->get('content-type')));

        $events = $this->parseSse($first->streamedContent());
        $this->assertSame(['meta', 'delta', 'done'], array_column($events, 'event'));
        $greeting = 'Hi '.$this->trader->first_name.'! Koi chart ya trade setup ke baare me poochho, main help kar dunga.';
        $this->assertSame($greeting, $events[1]['data']['text']);
        $this->assertSame('mijan-local', $events[2]['data']['model']);
        $this->assertSame('local', $events[2]['data']['finish_reason']);
        $this->assertSame([], $events[2]['data']['usage']);

        $conversationId = $events[0]['data']['conversation_id'];
        $second = $this->actingAs($this->trader)->postJson(route('ai.chat'), ['message' => 'Thanks!', 'conversation_id' => $conversationId]);
        $second->assertOk();
        $secondEvents = $this->parseSse($second->streamedContent());
        $this->assertSame(['meta', 'delta', 'done'], array_column($secondEvents, 'event'));
        $this->assertSame('Welcome '.$this->trader->first_name.'! Kabhi bhi chart ya trade setup ke baare me poochho, main help kar dunga.', $secondEvents[1]['data']['text']);

        Http::assertNothingSent();
        $this->assertDatabaseCount('ai_conversations', 1);
        $this->assertDatabaseCount('ai_messages', 4);
        $this->assertDatabaseCount('ai_usage_records', 0);
        $this->assertDatabaseMissing('ai_usage_records', ['ai_conversation_id' => $conversationId]);

        $assistantMessages = AiMessage::query()->where('role', 'assistant')->orderBy('id')->get();
        $this->assertCount(2, $assistantMessages);
        $this->assertSame('mijan-local', $assistantMessages[0]->metadata['model']);
        $this->assertSame('local', $assistantMessages[0]->metadata['finish_reason']);
        $this->assertArrayNotHasKey('usage', $assistantMessages[0]->metadata);
    }

    public function test_greeting_fast_path_does_not_hijack_real_prompts(): void
    {
        $service = app(AiChatService::class);

        foreach (['Hi', 'Hello!', 'hii bhai', 'Good morning', 'Thanks', 'thank you so much', 'ok thanks', 'Hi Mijan'] as $greeting) {
            $this->assertNotNull($service->localGreetingReply($greeting, $this->trader), "Expected local reply for: {$greeting}");
        }

        foreach (['Hi chart 15m karo', 'hello FVG mark karo', 'SBIN ka trend batao', 'Thanks, ab 15m chart karo', 'Hi, STH mark karo'] as $prompt) {
            $this->assertNull($service->localGreetingReply($prompt, $this->trader), "Must go to AI provider: {$prompt}");
        }
    }

    public function test_provider_tool_schemas_and_system_guide_are_compact(): void
    {
        $full = AiToolCatalog::definitions();
        $provider = AiToolCatalog::definitionsForFeatures(['levels', 'fvg', 'blocks', 'replay']);
        $fullJson = json_encode($full, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $providerJson = json_encode($provider, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $guide = AiToolCatalog::systemGuide();

        $this->assertCount(20, $provider);
        $this->assertSame(array_column(array_column($full, 'function'), 'name'), array_column(array_column($provider, 'function'), 'name'));
        $this->assertLessThan(strlen($fullJson) * 0.65, strlen($providerJson));
        $this->assertLessThan(23000, strlen($providerJson));
        $this->assertLessThan(12000, strlen($guide));
        $this->assertStringContainsString('## Chart tools', $guide);
        $this->assertStringContainsString('## Drawing tools — complete customization reference', $guide);
        $this->assertStringContainsString('Feature permissions are mandatory', $guide);
        $this->assertStringContainsString('exact 300-candle server window', $guide);

        $create = collect($provider)->first(fn (array $definition) => $definition['function']['name'] === 'create_drawings')['function'];
        $this->assertStringContainsString('extendRight', $create['description']);
        $this->assertStringContainsString('extendRight', $create['parameters']['properties']['drawings']['items']['properties']['settings']['description']);
        $this->assertStringNotContainsString('Optional short compact label', $create['parameters']['properties']['drawings']['items']['properties']['label']['description']);
        $this->assertSame(400, $create['parameters']['properties']['drawings']['items']['properties']['points']['maxItems']);
    }

    public function test_reference_images_are_sent_to_vision_and_only_metadata_is_stored(): void
    {
        $this->configureAi();

        Http::fake([
            'https://api.deepseek.com/chat/completions' => Http::response(
                $this->sseBody([['role' => 'assistant', 'content' => 'Image me **do FVG zones** dikh rahe hain.']]),
                200,
                ['Content-Type' => 'text/event-stream'],
            ),
        ]);

        $response = $this->actingAs($this->trader)->postJson(route('ai.chat'), [
            'message' => '',
            'images' => [$this->pngDataUrl()],
            'context' => ['instrumentMeta' => ['code' => 'NSE:SBIN-EQ'], 'timeframe' => '5m'],
            'candles' => [],
        ]);

        $response->assertOk();
        $events = $this->parseSse($response->streamedContent());
        $this->assertSame('done', end($events)['event']);

        $recorded = Http::recorded();
        $requestData = $recorded->last()[0]->data();
        $last = end($requestData['messages']);

        $this->assertSame('user', $last['role']);
        $this->assertIsArray($last['content']);
        $this->assertSame('text', $last['content'][0]['type']);
        $this->assertNotSame('', trim($last['content'][0]['text']));
        $this->assertSame('image_url', $last['content'][1]['type']);
        $this->assertSame($this->pngDataUrl(), $last['content'][1]['image_url']['url']);

        $userMessage = AiMessage::query()->where('role', 'user')->firstOrFail();
        $this->assertSame(1, count($userMessage->attachments));
        $this->assertSame('image/png', $userMessage->attachments[0]['mime']);
        $this->assertGreaterThan(0, $userMessage->attachments[0]['bytes']);
        $this->assertStringNotContainsString('base64', json_encode($userMessage->attachments));
    }

    public function test_conversation_continues_with_history_and_is_scoped_to_the_owner(): void
    {
        $this->configureAi();

        Http::fake(function () {
            return Http::response(
                $this->sseBody([['role' => 'assistant', 'content' => 'Pehla jawab.']]),
                200,
                ['Content-Type' => 'text/event-stream'],
            );
        });

        $first = $this->actingAs($this->trader)->postJson(route('ai.chat'), ['message' => 'Pehla sawal']);
        $firstEvents = $this->parseSse($first->streamedContent());
        $conversationId = $firstEvents[0]['data']['conversation_id'];

        $second = $this->actingAs($this->trader)->postJson(route('ai.chat'), [
            'message' => 'Dusra sawal',
            'conversation_id' => $conversationId,
        ]);
        $second->assertOk();
        // Streamed responses run their callback lazily; consume it before asserting persistence.
        $this->parseSse($second->streamedContent());

        $this->assertDatabaseCount('ai_conversations', 1);
        $this->assertDatabaseCount('ai_messages', 4);

        $recorded = Http::recorded();
        $secondData = $recorded->last()[0]->data();
        $roles = array_column($secondData['messages'], 'role');

        $this->assertSame(['system', 'user', 'assistant', 'user'], $roles);
        $this->assertSame('Pehla sawal', $secondData['messages'][1]['content']);
        $this->assertSame('Pehla jawab.', $secondData['messages'][2]['content']);
        $this->assertSame('Dusra sawal', $secondData['messages'][3]['content']);

        $otherTrader = User::factory()->create(['role' => 'trader']);

        $otherResponse = $this->actingAs($otherTrader)->postJson(route('ai.chat'), [
            'message' => 'Mera sawal',
            'conversation_id' => $conversationId,
        ]);
        $otherEvents = $this->parseSse($otherResponse->streamedContent());
        $otherConversationId = $otherEvents[0]['data']['conversation_id'];

        $this->assertNotSame($conversationId, $otherConversationId);
        $this->assertDatabaseCount('ai_conversations', 2);
        $this->assertSame($otherTrader->id, AiConversation::query()->findOrFail($otherConversationId)->user_id);

        $otherData = Http::recorded()->last()[0]->data();
        $this->assertSame(['system', 'user'], array_column($otherData['messages'], 'role'));
    }

    public function test_provider_errors_are_streamed_as_error_event_without_assistant_message(): void
    {
        $this->configureAi();

        Http::fake([
            'https://api.deepseek.com/chat/completions' => Http::response(
                ['error' => ['message' => 'Authentication Fails, Your api key is invalid']],
                401,
                ['Content-Type' => 'application/json'],
            ),
        ]);

        $response = $this->actingAs($this->trader)->postJson(route('ai.chat'), ['message' => 'Chart trend batao']);

        $response->assertOk();
        $events = $this->parseSse($response->streamedContent());

        $this->assertSame(['meta', 'error'], array_column($events, 'event'));
        $this->assertSame('Mijan AI abhi jawab nahi de paya. Thodi der baad try karo.', $events[1]['data']['message']);
        $this->assertStringNotContainsString('DeepSeek', $events[1]['data']['message']);

        $this->assertDatabaseCount('ai_conversations', 1);
        $this->assertDatabaseCount('ai_messages', 1);
        $this->assertSame('user', AiMessage::query()->firstOrFail()->role);
    }

    public function test_thinking_mode_streams_reasoning_and_uses_thinking_payload(): void
    {
        $this->configureAi(['thinking_enabled' => true]);

        Http::fake([
            'https://api.deepseek.com/chat/completions' => Http::response(
                $this->sseBody([
                    ['role' => 'assistant', 'reasoning_content' => 'Pehle structure dekhta hu.'],
                    ['role' => 'assistant', 'content' => 'Structure **bullish** hai.'],
                ]),
                200,
                ['Content-Type' => 'text/event-stream'],
            ),
        ]);

        $response = $this->actingAs($this->trader)->postJson(route('ai.chat'), ['message' => 'Structure samjhao']);

        $response->assertOk();
        $events = $this->parseSse($response->streamedContent());

        $this->assertSame(['meta', 'reasoning', 'delta', 'done'], array_column($events, 'event'));
        $this->assertSame('Pehle structure dekhta hu.', $events[1]['data']['text']);
        $this->assertSame('Structure **bullish** hai.', $events[2]['data']['text']);

        $data = Http::recorded()->last()[0]->data();

        $this->assertSame(['type' => 'enabled'], $data['thinking']);
        $this->assertSame('high', $data['reasoning_effort']);
        $this->assertArrayNotHasKey('temperature', $data);

        $assistant = AiMessage::query()->where('role', 'assistant')->firstOrFail();
        $this->assertTrue($assistant->metadata['reasoning'] ?? false);
        $this->assertSame('Pehle structure dekhta hu.', $assistant->metadata['reasoning_content'] ?? null);
    }

    public function test_chat_streams_tool_calls_and_persists_pending_assistant_turn(): void
    {
        $this->configureAi();

        $arguments = [
            'drawings' => [[
                'tool' => 'candle_marker',
                'points' => [['time' => 1792900000, 'price' => 805.25]],
                'settings' => ['direction' => 'bearish', 'pattern' => 'hammer', 'label' => 'STH 805.25'],
            ]],
        ];

        Http::fake([
            'https://api.deepseek.com/chat/completions' => Http::response(
                $this->toolCallSseBody([
                    ['id' => 'call_abc', 'name' => 'create_drawings', 'arguments' => $arguments],
                ], 'Chart pe mark kar raha hu.'),
                200,
                ['Content-Type' => 'text/event-stream'],
            ),
        ]);

        $response = $this->actingAs($this->trader)->postJson(route('ai.chat'), $this->chartPayload('Latest STH mark karo'));

        $response->assertOk();
        $events = $this->parseSse($response->streamedContent());

        $this->assertSame(['meta', 'delta', 'tool_calls'], array_column($events, 'event'));
        $this->assertSame('Chart pe mark kar raha hu.', $events[1]['data']['text']);

        $toolEvent = $events[2]['data'];
        $conversation = AiConversation::query()->firstOrFail();

        $this->assertSame($conversation->id, $toolEvent['conversation_id']);
        $this->assertCount(1, $toolEvent['tool_calls']);
        $this->assertSame('call_abc', $toolEvent['tool_calls'][0]['id']);
        $this->assertSame('create_drawings', $toolEvent['tool_calls'][0]['function']['name']);
        $this->assertSame($arguments, json_decode($toolEvent['tool_calls'][0]['function']['arguments'], true));

        $messages = AiMessage::query()->where('ai_conversation_id', $conversation->id)->orderBy('id')->get();

        $this->assertSame(['user', 'assistant'], $messages->pluck('role')->all());
        $this->assertSame('Chart pe mark kar raha hu.', $messages[1]->content);
        $this->assertSame($toolEvent['assistant_message_id'], $messages[1]->id);
        $this->assertSame('tool_calls', $messages[1]->metadata['finish_reason']);
        $this->assertSame('call_abc', $messages[1]->metadata['tool_calls'][0]['id']);
        $this->assertSame('create_drawings', $messages[1]->metadata['tool_calls'][0]['function']['name']);
        $this->assertDatabaseCount('ai_messages', 2);

        $data = Http::recorded()->last()[0]->data();
        $expectedTools = array_map(fn (array $tool) => $tool['function']['name'], AiToolCatalog::definitions());

        $this->assertSame($expectedTools, array_map(fn ($tool) => $tool['function']['name'], $data['tools']));
        $this->assertContains('create_drawings', $expectedTools);
        $this->assertContains('scan_swings', $expectedTools);
        $this->assertContains('scan_fvgs', $expectedTools);
        $this->assertContains('control_replay', $expectedTools);
        $this->assertSame(2048, $data['max_tokens']);
        $this->assertStringContainsString('Chart tools ARE connected', $data['messages'][0]['content']);
        $this->assertStringContainsString('## Chart tools', $data['messages'][0]['content']);
        $this->assertStringContainsString('## Drawing tools — complete customization reference', $data['messages'][0]['content']);
    }

    public function test_tool_results_continue_chat_with_tool_role_messages_and_final_reply(): void
    {
        $this->configureAi();

        Http::fake([
            'https://api.deepseek.com/chat/completions' => Http::sequence()
                ->push(
                    $this->toolCallSseBody([
                        ['id' => 'call_abc', 'name' => 'create_drawings', 'arguments' => ['drawings' => []]],
                    ]),
                    200,
                    ['Content-Type' => 'text/event-stream'],
                )
                ->push(
                    $this->sseBody([['role' => 'assistant', 'content' => 'Ho gaya — 1 STH mark kar diya.']]),
                    200,
                    ['Content-Type' => 'text/event-stream'],
                ),
        ]);

        $first = $this->actingAs($this->trader)->postJson(route('ai.chat'), $this->chartPayload('Latest STH mark karo'));
        $firstEvents = $this->parseSse($first->streamedContent());
        $conversationId = $firstEvents[0]['data']['conversation_id'];
        $this->assertSame(['meta', 'tool_calls'], array_column($firstEvents, 'event'));

        $resultPayload = [
            'ok' => true,
            'created_count' => 1,
            'drawings' => [['id' => 91, 'tool' => 'candle_marker', 'points' => [['time' => 1792900000, 'price' => 805.25]]]],
        ];

        $payload = array_merge($this->chartPayload(''), [
            'message' => '',
            'conversation_id' => $conversationId,
            'tool_results' => [[
                'tool_call_id' => 'call_abc',
                'name' => 'create_drawings',
                'result' => $resultPayload,
            ]],
        ]);

        $second = $this->actingAs($this->trader)->postJson(route('ai.chat'), $payload);

        $second->assertOk();
        $secondEvents = $this->parseSse($second->streamedContent());

        $this->assertSame(['meta', 'delta', 'done'], array_column($secondEvents, 'event'));
        $this->assertSame($conversationId, $secondEvents[2]['data']['conversation_id']);
        $this->assertSame('Ho gaya — 1 STH mark kar diya.', $secondEvents[1]['data']['text']);

        $conversation = AiConversation::query()->findOrFail($conversationId);
        $messages = AiMessage::query()->where('ai_conversation_id', $conversation->id)->orderBy('id')->get();

        $this->assertSame(['user', 'assistant', 'tool', 'assistant'], $messages->pluck('role')->all());
        $this->assertSame('call_abc', $messages[2]->metadata['tool_call_id']);
        $this->assertSame('create_drawings', $messages[2]->metadata['name']);
        $this->assertSame($resultPayload, json_decode($messages[2]->content, true));
        $this->assertSame('Ho gaya — 1 STH mark kar diya.', $messages[3]->content);
        $this->assertDatabaseCount('ai_conversations', 1);

        $secondRequest = Http::recorded()->last()[0]->data();
        $roles = array_column($secondRequest['messages'], 'role');

        $this->assertSame(['system', 'user', 'assistant', 'tool'], $roles);

        $assistantTurn = $secondRequest['messages'][2];
        $toolTurn = $secondRequest['messages'][3];

        $this->assertArrayHasKey('tool_calls', $assistantTurn);
        $this->assertNull($assistantTurn['content']);
        $this->assertSame('call_abc', $assistantTurn['tool_calls'][0]['id']);
        $this->assertSame('call_abc', $toolTurn['tool_call_id']);
        $this->assertSame($resultPayload, json_decode($toolTurn['content'], true));
    }

    public function test_tool_results_must_match_the_pending_tool_calls(): void
    {
        $this->configureAi();

        Http::fake([
            'https://api.deepseek.com/chat/completions' => Http::response(
                $this->toolCallSseBody([
                    ['id' => 'call_abc', 'name' => 'delete_drawings', 'arguments' => ['scope' => 'latest']],
                ]),
                200,
                ['Content-Type' => 'text/event-stream'],
            ),
        ]);

        $first = $this->actingAs($this->trader)->postJson(route('ai.chat'), ['message' => 'Last drawing hatao']);
        $conversationId = $this->parseSse($first->streamedContent())[0]['data']['conversation_id'];

        $wrong = $this->actingAs($this->trader)->postJson(route('ai.chat'), [
            'conversation_id' => $conversationId,
            'tool_results' => [['tool_call_id' => 'call_wrong', 'name' => 'delete_drawings', 'result' => ['ok' => true]]],
        ]);

        $wrong->assertStatus(422)->assertJsonValidationErrors('tool_results.0.tool_call_id');

        $missing = $this->actingAs($this->trader)->postJson(route('ai.chat'), [
            'conversation_id' => $conversationId,
            'tool_results' => [],
        ]);

        $missing->assertStatus(422)->assertJsonValidationErrors('message');

        $this->assertSame(0, AiMessage::query()->where('role', 'tool')->count());
        $this->assertDatabaseCount('ai_conversations', 1);
    }

    public function test_interrupted_tool_round_is_skipped_in_later_provider_history(): void
    {
        $this->configureAi();

        $conversation = AiConversation::create([
            'user_id' => $this->trader->id,
            'provider' => 'deepseek',
            'model' => 'deepseek-flash',
            'title' => 'Old chat',
        ]);

        AiMessage::create([
            'ai_conversation_id' => $conversation->id,
            'role' => 'user',
            'content' => 'Draw karo',
        ]);

        AiMessage::create([
            'ai_conversation_id' => $conversation->id,
            'role' => 'assistant',
            'content' => null,
            'metadata' => [
                'finish_reason' => 'tool_calls',
                'tool_calls' => [[
                    'id' => 'call_orphan',
                    'type' => 'function',
                    'function' => ['name' => 'create_drawings', 'arguments' => '{}'],
                ]],
            ],
        ]);

        Http::fake([
            'https://api.deepseek.com/chat/completions' => Http::response(
                $this->sseBody([['role' => 'assistant', 'content' => 'Fresh reply.']]),
                200,
                ['Content-Type' => 'text/event-stream'],
            ),
        ]);

        $response = $this->actingAs($this->trader)->postJson(route('ai.chat'), [
            'message' => 'Naya sawal',
            'conversation_id' => $conversation->id,
        ]);

        $response->assertOk();
        $this->parseSse($response->streamedContent());

        $data = Http::recorded()->last()[0]->data();
        $roles = array_column($data['messages'], 'role');

        $this->assertSame(['system', 'user', 'user'], $roles);
        $this->assertStringNotContainsString('call_orphan', json_encode($data['messages']));
    }

    public function test_disabled_bot_access_blocks_chat_without_consuming_quota_or_calling_provider(): void
    {
        $this->configureAi();
        $this->trader->update(['ai_access_enabled' => false, 'ai_prompt_limit' => 10, 'ai_prompts_used' => 2]);

        $response = $this->actingAs($this->trader)->postJson(route('ai.chat'), ['message' => 'Hello']);

        $response->assertStatus(403)
            ->assertJsonPath('message', 'Trader Bot access aapke account ke liye disabled hai. Admin se contact karo.');

        Http::assertNothingSent();
        $this->assertDatabaseCount('ai_conversations', 0);
        $this->assertDatabaseCount('ai_messages', 0);
        $this->assertSame(2, $this->trader->fresh()->ai_prompts_used);
    }

    public function test_prompt_quota_is_enforced_per_user_and_counts_accepted_prompts(): void
    {
        $this->configureAi();
        $this->trader->update(['ai_prompt_limit' => 2, 'ai_prompts_used' => 0]);

        Http::fake(function () {
            return Http::response(
                $this->sseBody([['role' => 'assistant', 'content' => 'Ok.']]),
                200,
                ['Content-Type' => 'text/event-stream'],
            );
        });

        $one = $this->actingAs($this->trader)->postJson(route('ai.chat'), ['message' => 'One'])->assertOk();
        $this->parseSse($one->streamedContent());

        $two = $this->actingAs($this->trader)->postJson(route('ai.chat'), ['message' => 'Two'])->assertOk();
        $this->parseSse($two->streamedContent());

        $this->assertSame(2, $this->trader->fresh()->ai_prompts_used);

        $blocked = $this->actingAs($this->trader)->postJson(route('ai.chat'), ['message' => 'Three']);

        $blocked->assertStatus(429)
            ->assertJsonPath('message', 'Aapki Trader Bot prompt limit poori ho gayi hai (2/2). Admin se limit badhwane ke liye contact karo.');

        $this->assertSame(2, $this->trader->fresh()->ai_prompts_used);
        $this->assertDatabaseCount('ai_conversations', 2);
        $this->assertDatabaseCount('ai_messages', 4);
        Http::assertSentCount(2);

        $otherTrader = User::factory()->create(['ai_access_enabled' => true, 'ai_prompt_limit' => 5]);
        $this->actingAs($otherTrader)->postJson(route('ai.chat'), ['message' => 'Other user prompt'])->assertOk();
        $this->assertSame(1, $otherTrader->fresh()->ai_prompts_used);
    }

    public function test_tool_round_continuation_does_not_consume_extra_quota(): void
    {
        $this->configureAi();
        $this->trader->update(['ai_prompt_limit' => 1, 'ai_prompts_used' => 0]);

        Http::fake([
            'https://api.deepseek.com/chat/completions' => Http::sequence()
                ->push(
                    $this->toolCallSseBody([
                        ['id' => 'call_quota', 'name' => 'get_drawings', 'arguments' => ['limit' => 5]],
                    ]),
                    200,
                    ['Content-Type' => 'text/event-stream'],
                )
                ->push(
                    $this->sseBody([['role' => 'assistant', 'content' => 'Chart pe koi drawing nahi hai.']]),
                    200,
                    ['Content-Type' => 'text/event-stream'],
                ),
        ]);

        $first = $this->actingAs($this->trader)->postJson(route('ai.chat'), ['message' => 'Drawings dikhao']);
        $events = $this->parseSse($first->streamedContent());
        $conversationId = $events[0]['data']['conversation_id'];

        $this->assertSame(['meta', 'tool_calls'], array_column($events, 'event'));
        $this->assertSame(1, $this->trader->fresh()->ai_prompts_used);

        $continuation = $this->actingAs($this->trader)->postJson(route('ai.chat'), [
            'conversation_id' => $conversationId,
            'tool_results' => [[
                'tool_call_id' => 'call_quota',
                'name' => 'get_drawings',
                'result' => ['ok' => true, 'drawings' => []],
            ]],
        ]);

        $continuation->assertOk();
        $continuationEvents = $this->parseSse($continuation->streamedContent());
        $this->assertSame(['meta', 'delta', 'done'], array_column($continuationEvents, 'event'));
        $this->assertSame(1, $this->trader->fresh()->ai_prompts_used);

        $blocked = $this->actingAs($this->trader)->postJson(route('ai.chat'), ['message' => 'Ek aur sawal']);

        $blocked->assertStatus(429);
        $this->assertSame(1, $this->trader->fresh()->ai_prompts_used);
        Http::assertSentCount(2);
    }

    public function test_admin_bot_access_bypasses_trader_quota_and_toggle(): void
    {
        $this->configureAi();
        $admin = User::factory()->admin()->create([
            'ai_access_enabled' => false,
            'ai_prompt_limit' => 0,
            'ai_prompts_used' => 0,
        ]);

        Http::fake([
            'https://api.deepseek.com/chat/completions' => Http::response(
                $this->sseBody([['role' => 'assistant', 'content' => 'Admin ok.']]),
                200,
                ['Content-Type' => 'text/event-stream'],
            ),
        ]);

        $this->actingAs($admin)->postJson(route('ai.chat'), ['message' => 'Admin test'])->assertOk();
        $this->assertSame(0, $admin->fresh()->ai_prompts_used);
    }

    public function test_ai_chat_rate_limit_is_enforced_per_user(): void
    {
        config()->set('ai.chat.rate_limit_per_minute', 2);
        $this->configureAi();

        Http::fake(function () {
            return Http::response(
                $this->sseBody([['role' => 'assistant', 'content' => 'Ok.']]),
                200,
                ['Content-Type' => 'text/event-stream'],
            );
        });

        $this->actingAs($this->trader)->postJson(route('ai.chat'), ['message' => 'One'])->assertOk();
        $this->actingAs($this->trader)->postJson(route('ai.chat'), ['message' => 'Two'])->assertOk();
        $this->actingAs($this->trader)->postJson(route('ai.chat'), ['message' => 'Three'])->assertStatus(429);

        $otherTrader = User::factory()->create(['role' => 'trader']);
        $this->actingAs($otherTrader)->postJson(route('ai.chat'), ['message' => 'Other user'])->assertOk();
    }

    public function test_chart_context_includes_detected_smc_swing_levels(): void
    {
        $base = 1700000000;
        $highPeaks = [110, 120, 115, 130, 119, 125, 112];
        $lowTroughs = [95, 90, 93, 85, 92, 88, 96];
        $turning = [];

        for ($k = 0; $k < 7; $k++) {
            $turning[] = ['high' => (float) $highPeaks[$k], 'low' => (float) ($highPeaks[$k] - 2)];
            $turning[] = ['high' => (float) ($lowTroughs[$k] + 3), 'low' => (float) $lowTroughs[$k]];
        }

        $bars = [0 => ['high' => 108.0, 'low' => 104.0]];

        foreach ($turning as $t => $bar) {
            $bars[1 + 2 * $t] = $bar;

            if (isset($turning[$t + 1])) {
                $next = $turning[$t + 1];
                $bars[2 + 2 * $t] = [
                    'high' => ($bar['high'] + $next['high']) / 2,
                    'low' => ($bar['low'] + $next['low']) / 2,
                ];
            }
        }

        $bars[28] = ['high' => 104.0, 'low' => 100.0];
        $bars[29] = ['high' => 104.0, 'low' => 100.0];
        ksort($bars);

        $candles = [];

        foreach ($bars as $i => $bar) {
            $candles[] = [
                'time' => $base + $i * 60,
                'open' => $bar['low'],
                'high' => $bar['high'],
                'low' => $bar['low'],
                'close' => $bar['high'],
                'volume' => 1,
            ];
        }

        $service = app(AiChatService::class);
        $method = new \ReflectionMethod($service, 'formatContext');
        $method->setAccessible(true);
        $text = $method->invoke($service, [
            'instrument' => 'symbol:1',
            'instrumentMeta' => ['code' => 'TEST'],
            'timeframe' => '1m',
            'digits' => 2,
        ], $candles);

        $this->assertStringContainsString('SMC swing levels (MQL5 SMC Visual Engine): 14 active — STH 4 | STL 4 | ITH 2 | ITL 2 | LTH 1 | LTL 1', $text);
        $this->assertStringContainsString('- LTH @ 130 | time_epoch '.($base + 13 * 60).' → mitigation_epoch '.($base + 29 * 60).' | unmitigated', $text);
        $this->assertStringContainsString('- LTL @ 85 | time_epoch '.($base + 15 * 60).' → mitigation_epoch '.($base + 29 * 60).' | unmitigated', $text);
        $this->assertSame(6, substr_count($text, '- STH @ ') + substr_count($text, '- STL @ ') + substr_count($text, '- ITH @ ') + substr_count($text, '- ITL @ ') + substr_count($text, '- LTH @ ') + substr_count($text, '- LTL @ '));
    }

    public function test_chart_context_includes_detected_fvg_and_imbalance_zones(): void
    {
        $base = 1700000000;
        $bars = [
            [99, 100, 98, 99],
            [99, 100, 99, 99.5],
            [105, 110, 104, 109],
            [109, 116, 105, 115],
            [115, 118, 106, 117],
            [117, 120, 107, 119],
            [119, 121, 108, 120],
            [120, 122, 109, 121],
        ];
        $candles = [];

        foreach ($bars as $i => $bar) {
            $candles[] = [
                'time' => $base + $i * 60,
                'open' => $bar[0],
                'high' => $bar[1],
                'low' => $bar[2],
                'close' => $bar[3],
                'volume' => 1,
            ];
        }

        $service = app(AiChatService::class);
        $method = new \ReflectionMethod($service, 'formatContext');
        $method->setAccessible(true);
        $text = $method->invoke($service, [
            'instrument' => 'symbol:1',
            'instrumentMeta' => ['code' => 'TEST'],
            'timeframe' => '1m',
            'digits' => 2,
        ], $candles);

        $this->assertStringContainsString('FVG / imbalance zones (MQL5 SMC Imbalance Engine): 1 zones — FVG [Buy] 1 | FVG [Sell] 0 | IFVG [Support] 0 | IFVG [Resist] 0 | VI 0', $text);
        $this->assertStringContainsString('- FVG [Buy] @ 105–100 | CE 102.5 | time_epoch '.($base + 2 * 60).' → mitigation_epoch '.($base + 7 * 60).' | unmitigated (open)', $text);
    }

    public function test_chart_context_includes_detected_smc_blocks(): void
    {
        $base = 1700000000;
        $bars = [];

        for ($i = 0; $i < 20; $i++) {
            $bars[$i] = [100, 101, 100, 101];
        }

        $bars[5] = [100, 101, 98, 99];
        $bars[6] = [104, 106, 103, 105];
        $bars[7] = [105, 109, 103, 108];
        ksort($bars);

        $candles = [];

        foreach ($bars as $i => $bar) {
            $candles[] = [
                'time' => $base + $i * 60,
                'open' => $bar[0],
                'high' => $bar[1],
                'low' => $bar[2],
                'close' => $bar[3],
                'volume' => 1,
            ];
        }

        $service = app(AiChatService::class);
        $method = new \ReflectionMethod($service, 'formatContext');
        $method->setAccessible(true);
        $text = $method->invoke($service, [
            'instrument' => 'symbol:1',
            'instrumentMeta' => ['code' => 'TEST'],
            'timeframe' => '1m',
            'digits' => 2,
        ], $candles);

        $this->assertStringContainsString('SMC blocks (MQL5 SMC OrderBlock Engine): 3 blocks', $text);
        $this->assertStringContainsString('OB [Demand] 1 | OB [Supply] 2 | BB [Support] 0 | BB [Resist] 0 | RB [Wick Demand] 0 | RB [Wick Supply] 0', $text);
        $this->assertStringContainsString('- OB [Demand] @ 100', $text);
        $this->assertStringContainsString('| Mean 99 | time_epoch '.($base + 5 * 60).' ', $text);
        $this->assertStringContainsString('mitigation_epoch '.($base + 8 * 60).' | mitigated', $text);
    }

    public function test_all_allowed_tool_definitions_are_always_exposed_for_every_prompt(): void
    {
        $allNames = array_map(
            fn (array $tool) => $tool['function']['name'],
            AiToolCatalog::definitions(),
        );

        $this->assertCount(20, $allNames);
        $this->assertContains('create_drawings', $allNames);
        $this->assertContains('scan_swings', $allNames);
        $this->assertContains('scan_fvgs', $allNames);
        $this->assertContains('control_replay', $allNames);
        $this->assertContains('set_candle_type', $allNames);
        $this->assertContains('configure_canvas', $allNames);

        $prompts = [
            'SBIN ka trend batao',
            'Structure samjhao',
            'Latest STH mark karo',
            'Latest drawing ka color change karo',
            '5m timeframe pe switch karo',
            'Clean kro',
            'FVG off kardo',
            'kya levels on hai',
            '1 H ki candle ka sth, stl mark kro or phir 15m ki fvg mark kro 1m k timeframe pe chart ko clean rkhte hue',
            'sirf STH mark karo mere Levels customization ke according',
        ];

        foreach ($prompts as $prompt) {
            $names = array_map(
                fn (array $tool) => $tool['function']['name'],
                AiToolCatalog::definitionsForPrompt($prompt),
            );

            $this->assertSame($allNames, $names, "Prompt must not filter tools: {$prompt}");
        }
    }

    public function test_drawing_tool_catalog_exposes_all_sidebar_tools_and_full_customization_settings(): void
    {
        $definitions = collect(AiToolCatalog::definitions())->keyBy(fn (array $definition) => $definition['function']['name']);
        $create = $definitions['create_drawings']['function'];
        $itemProperties = $create['parameters']['properties']['drawings']['items']['properties'];

        $this->assertSame([
            'trend_line',
            'horizontal_line',
            'vertical_line',
            'price_range',
            'long_position',
            'short_position',
            'fib_retracement',
            'rectangle',
            'circle',
            'brush',
            'pin_point',
            'fvg_zone',
            'candle_marker',
            'text',
        ], $itemProperties['tool']['enum']);
        $this->assertSame(400, $itemProperties['points']['maxItems']);
        $this->assertTrue($itemProperties['settings']['additionalProperties']);

        $guide = AiToolCatalog::systemGuide();

        foreach ($itemProperties['tool']['enum'] as $tool) {
            $this->assertStringContainsString($tool, $guide, "Drawing guide missing tool {$tool}.");
        }

        foreach (['fibLevels', 'qty', 'leverage', 'slMode', 'tpMode', 'showAxisLabels', 'extendLeft', 'extendRight', 'showPriceLabels', 'autoColor', 'showDiagonal', 'showPercent', 'showPriceDiff', 'showBars', 'showDuration', 'labelPosition', 'showHLine', 'showVLine', 'hLineColor', 'vLineColor', 'labelBg', 'fontSize', 'pattern', 'textAlign', 'fillOpacity', 'midline', 'locked'] as $setting) {
            $this->assertStringContainsString($setting, $guide, "Drawing guide missing setting {$setting}.");
        }

        $this->assertStringContainsString('The scanner tools automatically apply the account\'s saved Levels/FVG/Blocks customization', $guide);
        $this->assertStringContainsString('preserve an existing or user-requested extendRight:false', $guide);
        $this->assertStringContainsString('honor explicit extendRight:false', $itemProperties['settings']['description']);
        $updateSettings = $definitions['update_drawing']['function']['parameters']['properties']['patch']['properties']['settings']['description'];
        $this->assertStringContainsString('never force extendRight back to true', $updateSettings);
    }

    public function test_header_chart_tools_expose_candle_type_canvas_view_replay_and_instrument_customization(): void
    {
        $definitions = collect(AiToolCatalog::definitions())->keyBy(fn (array $definition) => $definition['function']['name']);
        $this->assertCount(20, $definitions);

        $candleType = $definitions['set_candle_type']['function']['parameters']['properties'];
        $this->assertSame(['time', 'ticks', 'range'], $candleType['type']['enum']);
        foreach (['size', 'ticks', 'range_multiplier', 'save', 'remove_saved'] as $field) {
            $this->assertArrayHasKey($field, $candleType);
        }

        $canvas = $definitions['configure_canvas']['function']['parameters']['properties'];
        foreach (['show_timer', 'show_spread', 'show_ask', 'show_bid', 'up_color', 'down_color', 'preset', 'reset'] as $field) {
            $this->assertArrayHasKey($field, $canvas);
        }
        $this->assertSame(['classic', 'mint', 'ocean', 'violet'], $canvas['preset']['enum']);

        $view = $definitions['set_chart_view']['function']['parameters']['properties'];
        foreach (['mode', 'jump_to_latest', 'show_volume', 'show_ohlc_legend', 'fullscreen'] as $field) {
            $this->assertArrayHasKey($field, $view);
        }
        $this->assertArrayNotHasKey('measure_mode', $view);

        $instrument = $definitions['set_instrument']['function']['parameters']['properties'];
        $this->assertArrayHasKey('source', $instrument);
        $this->assertArrayHasKey('type', $instrument);

        $customTimeframe = $definitions['set_custom_timeframe']['function']['parameters']['properties'];
        $this->assertArrayHasKey('remove_saved', $customTimeframe);

        $indicator = $definitions['configure_indicator']['function']['parameters']['properties'];
        $this->assertArrayHasKey('reset', $indicator);

        $replay = $definitions['control_replay']['function']['parameters']['properties'];
        $this->assertArrayHasKey('at_ms', $replay);
        $this->assertStringContainsString('oldest', $replay['at']['description']);
        $this->assertStringContainsString('1y', $replay['at']['description']);

        $guide = AiToolCatalog::systemGuide();
        $this->assertStringContainsString('set_candle_type', $guide);
        $this->assertStringContainsString('configure_canvas', $guide);
        $this->assertStringNotContainsString('measure_mode', $guide);
        $this->assertStringContainsString('fullscreen', $guide);
        $this->assertStringContainsString('candle_type_details', $guide);

        $workspace = file_get_contents(resource_path('js/chart/workspace.js'));
        $prompt = file_get_contents(resource_path('js/chart/magic-prompt.js'));
        $this->assertStringContainsString('selectCandleTypeForAi', $workspace);
        $this->assertStringContainsString('configureCanvasForAi', $workspace);
        $this->assertStringContainsString('setFullscreenForAi', $workspace);
        $this->assertStringContainsString('getInstrumentFiltersForAi', $workspace);
        $this->assertStringContainsString("case 'set_candle_type'", $prompt);
        $this->assertStringContainsString("case 'configure_canvas'", $prompt);
    }

    public function test_scan_tools_expose_source_timeframe_for_multi_timeframe_scanning(): void
    {
        $definitions = collect(AiToolCatalog::definitions())->keyBy(fn (array $definition) => $definition['function']['name']);

        foreach (['scan_fvgs', 'scan_blocks', 'scan_swings', 'scan_levels', 'scan_candle_patterns'] as $tool) {
            $properties = $definitions[$tool]['function']['parameters']['properties'] ?? [];
            $this->assertArrayHasKey('source_timeframe', $properties, "{$tool} must expose source_timeframe.");
            $this->assertArrayNotHasKey('timeframe', $properties, "{$tool} must not confuse source timeframe with drawing visibility.");
        }

        $guide = AiToolCatalog::systemGuide();
        $this->assertStringContainsString('1H candle ka STH/STL mark karo aur 15m ki FVG mark karo 1m chart pe', $guide);
        $this->assertStringContainsString('configure_indicator indicator:"all", enabled:false', $guide);
        $this->assertStringContainsString('short and compact', $guide);
        $this->assertStringContainsString('settings.extendRight:true', $guide);
    }

    public function test_chart_parity_scanners_expose_exact_chart_algorithms_and_higher_limits(): void
    {
        $definitions = collect(AiToolCatalog::definitions())->keyBy(fn (array $definition) => $definition['function']['name']);

        $this->assertCount(20, $definitions);

        $fvg = $definitions['scan_fvgs']['function'];
        $this->assertSame(50, $fvg['parameters']['properties']['count']['maximum']);
        $this->assertSame(['FVG_BULL', 'FVG_BEAR', 'IFVG_BULL', 'IFVG_BEAR', 'VOL_IMB'], $fvg['parameters']['properties']['types']['items']['enum']);
        $this->assertStringContainsString('EXACT MQL-parity chart FVG algorithm', $fvg['description']);
        $this->assertStringContainsString('unused_only:true only when the user asks', $fvg['description']);
        $this->assertStringContainsString('Requires FVG feature permission', $fvg['description']);

        $swings = $definitions['scan_swings']['function'];
        $this->assertSame(50, $swings['parameters']['properties']['count']['maximum']);
        $this->assertSame(['STH', 'STL', 'ITH', 'ITL', 'LTH', 'LTL'], $swings['parameters']['properties']['types']['items']['enum']);
        $this->assertArrayNotHasKey('pivot_strength', $swings['parameters']['properties']);
        $this->assertStringContainsString('EXACT chart Levels algorithm', $swings['description']);
        $this->assertStringContainsString('exact 300-candle server window', $swings['description']);
        $this->assertStringContainsString('Requires Levels feature permission', $swings['description']);

        $blocks = $definitions['scan_blocks']['function'];
        $this->assertSame(50, $blocks['parameters']['properties']['count']['maximum']);
        $this->assertSame(['OB_BULL', 'OB_BEAR', 'BREAKER_BULL', 'BREAKER_BEAR', 'REJECT_BULL', 'REJECT_BEAR'], $blocks['parameters']['properties']['types']['items']['enum']);
        $this->assertStringContainsString('EXACT MQL-parity chart Blocks algorithm', $blocks['description']);
        $this->assertStringContainsString('Requires Blocks feature permission', $blocks['description']);

        $this->assertSame(20, $definitions['scan_levels']['function']['parameters']['properties']['count_per_side']['maximum']);
        $this->assertStringContainsString('Requires Levels feature permission', $definitions['scan_levels']['function']['description']);
        $this->assertSame(20, $definitions['scan_candle_patterns']['function']['parameters']['properties']['count']['maximum']);

        $guide = AiToolCatalog::systemGuide();
        $this->assertStringContainsString('EXACT same MQL-parity algorithms as the chart overlays', $guide);
        $this->assertStringContainsString('exact 300-candle server window', $guide);
        $this->assertStringContainsString('scan_blocks', $guide);
        $this->assertStringContainsString('types:["STH","STL"]', $guide);
        $this->assertStringContainsString('count:10', $guide);
        $this->assertStringContainsString('Feature permissions are mandatory', $guide);
        $this->assertStringContainsString('do not retry with another marking tool', $guide);
    }

    public function test_tool_schemas_encode_empty_properties_as_json_object(): void
    {
        $definitions = AiToolCatalog::definitions();
        $encoded = json_encode($definitions, JSON_THROW_ON_ERROR);

        $this->assertStringNotContainsString('"properties":[]', $encoded);

        $decoded = json_decode($encoded, false, 512, JSON_THROW_ON_ERROR);

        foreach ($decoded as $definition) {
            $this->assertIsObject(
                $definition->function->parameters->properties,
                $definition->function->name.' parameters.properties must encode as a JSON object for provider schema validation.',
            );
        }

        $state = collect($definitions)->first(fn (array $definition) => $definition['function']['name'] === 'get_chart_state');
        $this->assertSame('{}', json_encode($state['function']['parameters']['properties']));
    }

    public function test_tool_definitions_filter_restricted_feature_scanners(): void
    {
        $names = fn (string $prompt, ?array $features) => array_map(
            fn (array $tool) => $tool['function']['name'],
            AiToolCatalog::definitionsForPrompt($prompt, $features),
        );

        $levelsOnly = $names('15m FVG aur order blocks aur STH/STL mark karo', ['levels']);
        $this->assertContains('scan_swings', $levelsOnly);
        $this->assertContains('scan_levels', $levelsOnly);
        $this->assertContains('create_drawings', $levelsOnly);
        $this->assertNotContains('scan_fvgs', $levelsOnly);
        $this->assertNotContains('scan_blocks', $levelsOnly);
        $this->assertNotContains('control_replay', $levelsOnly);

        $fvgOnly = $names('15m FVG aur order blocks aur STH/STL mark karo', ['fvg']);
        $this->assertContains('scan_fvgs', $fvgOnly);
        $this->assertContains('create_drawings', $fvgOnly);
        $this->assertNotContains('scan_swings', $fvgOnly);
        $this->assertNotContains('scan_blocks', $fvgOnly);
        $this->assertNotContains('control_replay', $fvgOnly);

        $none = $names('FVG mark karo', []);
        $this->assertNotContains('scan_fvgs', $none);
        $this->assertNotContains('scan_blocks', $none);
        $this->assertNotContains('scan_swings', $none);
        $this->assertContains('create_drawings', $none);

        $all = $names('FVG mark karo', ['levels', 'fvg', 'blocks', 'replay']);
        $this->assertContains('scan_fvgs', $all);
        $this->assertContains('scan_fvgs', $names('FVG mark karo', null));
    }

    public function test_conversation_tool_definitions_use_user_feature_permissions(): void
    {
        $user = User::factory()->create(['role' => 'trader', 'feature_access' => ['levels']]);
        $conversation = AiConversation::create([
            'user_id' => $user->id,
            'provider' => 'deepseek',
            'model' => 'deepseek-flash',
            'title' => 'Restricted scanners',
        ]);

        $names = array_map(
            fn (array $tool) => $tool['function']['name'],
            app(AiChatService::class)->toolDefinitionsFor($conversation, '15m FVG aur order blocks aur STH/STL mark karo'),
        );

        $this->assertContains('scan_swings', $names);
        $this->assertNotContains('scan_fvgs', $names);
        $this->assertNotContains('scan_blocks', $names);
    }

    public function test_chart_context_withholds_blocked_feature_data_and_respects_server_permissions(): void
    {
        $base = 1700000000;
        $bars = [
            [99, 100, 98, 99],
            [99, 100, 99, 99.5],
            [105, 110, 104, 109],
            [109, 116, 105, 115],
            [115, 118, 106, 117],
            [117, 120, 107, 119],
            [119, 121, 108, 120],
            [120, 122, 109, 121],
        ];
        $candles = [];

        foreach ($bars as $i => $bar) {
            $candles[] = [
                'time' => $base + $i * 60,
                'open' => $bar[0],
                'high' => $bar[1],
                'low' => $bar[2],
                'close' => $bar[3],
                'volume' => 1,
            ];
        }

        $service = app(AiChatService::class);
        $method = new \ReflectionMethod($service, 'formatContext');
        $method->setAccessible(true);
        $context = [
            'instrument' => 'symbol:1',
            'instrumentMeta' => ['code' => 'TEST'],
            'timeframe' => '1m',
            'digits' => 2,
            'indicators' => [
                'levels' => ['allowed' => true, 'settings' => ['enabled' => true]],
                'fvg' => ['allowed' => true, 'settings' => ['enabled' => true]],
                'blocks' => ['allowed' => true, 'settings' => ['enabled' => true]],
            ],
        ];

        $user = User::factory()->create(['role' => 'trader', 'feature_access' => ['levels']]);
        $restricted = $method->invoke($service, $context, $candles, $user);

        $this->assertStringContainsString('- SMC swing levels (MQL5 SMC Visual Engine):', $restricted);
        $this->assertStringNotContainsString('- FVG / imbalance zones (MQL5 SMC Imbalance Engine):', $restricted);
        $this->assertStringNotContainsString('- FVG [Buy] @', $restricted);
        $this->assertStringNotContainsString('- SMC blocks (MQL5 SMC OrderBlock Engine):', $restricted);
        $this->assertStringContainsString('- FVG / imbalance zones: unavailable — FVG feature is blocked for this account', $restricted);
        $this->assertStringContainsString('- SMC blocks: unavailable — Blocks feature is blocked for this account', $restricted);

        $context['indicators']['fvg']['allowed'] = false;
        $clientBlocked = $method->invoke($service, $context, $candles);
        $this->assertStringNotContainsString('- FVG [Buy] @', $clientBlocked);
        $this->assertStringContainsString('- FVG / imbalance zones: unavailable', $clientBlocked);
    }

    public function test_system_prompt_includes_permission_refusal_rules_even_without_tools(): void
    {
        $user = User::factory()->create(['role' => 'trader', 'feature_access' => []]);
        $service = app(AiChatService::class);
        $method = new \ReflectionMethod($service, 'systemPrompt');
        $method->setAccessible(true);

        $system = $method->invoke($service, [], [], $user, false);

        $this->assertStringContainsString('Feature permissions are enforced', $system);
        $this->assertStringContainsString('Refuse in ONE short sentence', $system);
        $this->assertStringContainsString('Do NOT mention admin, Traders permissions, how to enable it', $system);
        $this->assertStringContainsString('never suggest turning it on', $system);
        $this->assertStringContainsString('HARD DEFAULT: keep replies VERY SHORT', $system);
        $this->assertStringContainsString('maximum 2-4 short lines (~60 words)', $system);
        $this->assertStringContainsString('Never use markdown tables', $system);
        $this->assertStringContainsString('No chart tools were selected for this message', $system);
        $this->assertStringContainsString('Never claim that chart tools do not exist in general', $system);
    }

    public function test_format_context_includes_indicator_replay_and_custom_timeframe_state(): void
    {
        $service = app(AiChatService::class);
        $method = new \ReflectionMethod($service, 'formatContext');
        $method->setAccessible(true);

        $text = $method->invoke($service, [
            'instrument' => 'symbol:1',
            'instrumentMeta' => ['code' => 'TEST'],
            'timeframe' => '7m',
            'digits' => 2,
            'availableTimeframes' => ['1m', '5m', '1h'],
            'customTimeframes' => ['enabled' => true, 'saved' => ['7m', '90m']],
            'indicators' => [
                'levels' => ['allowed' => true, 'settings' => ['enabled' => true]],
                'fvg' => ['allowed' => false, 'settings' => ['enabled' => false]],
                'blocks' => ['allowed' => true, 'settings' => ['enabled' => false]],
            ],
            'replay' => ['allowed' => true, 'active' => true, 'playing' => false, 'cursor_utc' => '2026-12-24T12:01:00.000Z', 'speed' => 1.5, 'at_end' => false],
            'viewMode' => 'free',
            'volumeVisible' => false,
            'legendVisible' => true,
        ], []);

        $this->assertStringContainsString('- Available timeframes: 1m, 5m, 1h', $text);
        $this->assertStringContainsString('- Saved custom timeframes: 7m, 90m', $text);
        $this->assertStringContainsString('- Chart indicators: Levels: ON | FVG: blocked for this account | Blocks: OFF', $text);
        $this->assertStringContainsString('- Replay: active/paused at 2026-12-24T12:01:00.000Z · speed 1.5x', $text);
        $this->assertStringContainsString('- Chart view: free mode · volume off · OHLC legend on', $text);
    }

    public function test_candle_snapshot_is_capped_and_compact(): void
    {
        $candles = [];

        for ($i = 0; $i < 120; $i++) {
            $candles[] = [
                'time' => 1700000000 + $i * 60,
                'open' => 100 + $i,
                'high' => 101 + $i,
                'low' => 99 + $i,
                'close' => 100.5 + $i,
                'volume' => 10,
            ];
        }

        $service = app(AiChatService::class);
        $method = new \ReflectionMethod($service, 'formatCandles');
        $method->setAccessible(true);
        $csv = $method->invoke($service, $candles, 2);

        $rows = explode("\n", $csv);
        $this->assertCount(80, $rows);
        $this->assertStringStartsWith('1700002400,140,141,139,140.5,10', $rows[0]);
        $this->assertStringStartsWith('1700007140,219,220,218,219.5,10', end($rows));
        $this->assertStringNotContainsString('time_utc', $csv);
    }

    public function test_history_is_limited_and_previous_tool_results_are_compacted(): void
    {
        $conversation = AiConversation::create([
            'user_id' => $this->trader->id,
            'provider' => 'deepseek',
            'model' => 'deepseek-flash',
        ]);

        for ($i = 1; $i <= 10; $i++) {
            AiMessage::create([
                'ai_conversation_id' => $conversation->id,
                'role' => 'user',
                'content' => "Sawal {$i}",
            ]);
            AiMessage::create([
                'ai_conversation_id' => $conversation->id,
                'role' => 'assistant',
                'content' => "Jawab {$i}",
            ]);
        }

        $service = app(AiChatService::class);
        $messages = $service->buildMessages($conversation, 'Naya sawal', [], [], []);

        $this->assertCount(10, $messages);
        $this->assertSame('system', $messages[0]['role']);
        $this->assertSame('Sawal 7', $messages[1]['content']);
        $this->assertSame('Jawab 10', $messages[8]['content']);
        $this->assertSame('Naya sawal', $messages[9]['content']);

        $toolConversation = AiConversation::create([
            'user_id' => $this->trader->id,
            'provider' => 'deepseek',
            'model' => 'deepseek-flash',
        ]);

        $hugeResult = [
            'ok' => true,
            'found' => 40,
            'zones' => array_fill(0, 40, [
                'type' => 'FVG_BULL',
                'top' => 1234.56,
                'bottom' => 1230.12,
                'mid' => 1232.34,
                'time' => 1700000000,
                'mitigation_time' => 1700000600,
                'mitigated' => false,
            ]),
        ];

        AiMessage::create([
            'ai_conversation_id' => $toolConversation->id,
            'role' => 'user',
            'content' => 'FVG mark karo',
        ]);
        AiMessage::create([
            'ai_conversation_id' => $toolConversation->id,
            'role' => 'assistant',
            'content' => null,
            'metadata' => [
                'tool_calls' => [[
                    'id' => 'call_old',
                    'type' => 'function',
                    'function' => ['name' => 'scan_fvgs', 'arguments' => '{"plot":true}'],
                ]],
            ],
        ]);
        AiMessage::create([
            'ai_conversation_id' => $toolConversation->id,
            'role' => 'tool',
            'content' => json_encode($hugeResult),
            'metadata' => ['tool_call_id' => 'call_old', 'name' => 'scan_fvgs'],
        ]);
        AiMessage::create([
            'ai_conversation_id' => $toolConversation->id,
            'role' => 'assistant',
            'content' => 'Ho gaya.',
        ]);

        $replayed = $service->buildMessages($toolConversation, 'Ab trend batao', [], [], []);
        $toolMessage = collect($replayed)->firstWhere('role', 'tool');

        $this->assertNotNull($toolMessage);
        $this->assertLessThanOrEqual(1200, strlen($toolMessage['content']));
        $decoded = json_decode($toolMessage['content'], true);
        $this->assertIsArray($decoded);
        $this->assertTrue($decoded['ok']);
        $this->assertSame(40, $decoded['found']);
        $this->assertCount(7, $decoded['zones']);
        $this->assertArrayHasKey('_truncated', end($decoded['zones']));

        $continuation = $service->buildMessages($toolConversation, '', [], [], [], null, false);
        $currentToolMessage = collect($continuation)->firstWhere('role', 'tool');

        $this->assertNotNull($currentToolMessage);
        $this->assertGreaterThan(4000, strlen($currentToolMessage['content']));
        $this->assertCount(40, json_decode($currentToolMessage['content'], true)['zones']);
    }
}

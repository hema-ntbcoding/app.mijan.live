<?php

namespace Tests\Feature\Ai;

use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Models\User;
use App\Services\Ai\AiSettingsService;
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
                && ! array_key_exists('tools', $data)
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
                && str_contains($system, '798.2,801,797.5,800.5,9000')
                && $last['role'] === 'user'
                && $last['content'] === 'SBIN ka trend batao';
        });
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

        $response = $this->actingAs($this->trader)->postJson(route('ai.chat'), ['message' => 'Hello']);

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
}

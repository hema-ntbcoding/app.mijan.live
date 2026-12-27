<?php

namespace Tests\Feature\Ai;

use App\Livewire\Panels\Admin\Prompts\AiConversationsPage;
use App\Livewire\Panels\Admin\Prompts\AiPromptsPage;
use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Models\AiPricingRate;
use App\Models\AiSetting;
use App\Models\AiUsageRecord;
use App\Models\User;
use App\Services\Ai\AiChatService;
use App\Services\Ai\AiPricingService;
use App\Services\Ai\AiPromptHistoryService;
use App\Services\Ai\AiUsageService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class AiUsageAccountingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('ai.default_provider', 'deepseek');
        config()->set('ai.providers.deepseek.model', 'deepseek-flash');
    }

    private function setRates(float $hit = 0.1, float $miss = 0.5, float $output = 2.0, string $currency = 'USD'): void
    {
        AiSetting::query()->updateOrCreate(
            ['provider' => 'deepseek'],
            [
                'model' => 'deepseek-flash',
                'base_url' => 'https://api.deepseek.com',
                'thinking_enabled' => false,
                'is_enabled' => true,
                'currency' => $currency,
                'pricing_updated_at' => now(),
            ],
        );

        foreach (['deepseek-flash', 'deepseek-v4-pro'] as $model) {
            foreach (['off_peak', 'peak'] as $tier) {
                AiPricingRate::query()->updateOrCreate(
                    ['provider' => 'deepseek', 'model' => $model, 'tier' => $tier],
                    [
                        'input_cache_hit_rate' => $hit,
                        'input_cache_miss_rate' => $miss,
                        'output_rate' => $output,
                    ],
                );
            }
        }
    }

    private function makeConversation(User $trader, string $title): AiConversation
    {
        return AiConversation::create([
            'user_id' => $trader->id,
            'title' => $title,
            'provider' => 'deepseek',
            'model' => 'deepseek-flash',
            'last_message_at' => now(),
        ]);
    }

    /**
     * @param  array<string, mixed>|null  $metadata
     */
    private function addMessage(AiConversation $conversation, string $role, ?string $content, ?array $metadata = null): AiMessage
    {
        return AiMessage::create([
            'ai_conversation_id' => $conversation->id,
            'role' => $role,
            'content' => $content,
            'metadata' => $metadata,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function usage(int $prompt, int $completion, int $total, int $cached, int $miss): array
    {
        return [
            'prompt_tokens' => $prompt,
            'completion_tokens' => $completion,
            'total_tokens' => $total,
            'prompt_cache_hit_tokens' => $cached,
            'prompt_cache_miss_tokens' => $miss,
        ];
    }

    public function test_pricing_service_normalizes_usage_and_calculates_cache_aware_cost(): void
    {
        $this->setRates();

        $pricing = app(AiPricingService::class);

        $calculated = $pricing->calculate([
            'prompt_tokens' => 1000,
            'completion_tokens' => 100,
            'total_tokens' => 1100,
            'prompt_cache_hit_tokens' => 800,
            'prompt_cache_miss_tokens' => 200,
            'completion_tokens_details' => ['reasoning_tokens' => 40],
        ]);

        $this->assertTrue($calculated['has_usage']);
        $this->assertSame(800, $calculated['cached_tokens']);
        $this->assertSame(200, $calculated['cache_miss_tokens']);
        $this->assertSame(40, $calculated['reasoning_tokens']);
        $this->assertEqualsWithDelta(0.00008, $calculated['cache_hit_cost'], 0.000000000001);
        $this->assertEqualsWithDelta(0.0001, $calculated['cache_miss_cost'], 0.000000000001);
        $this->assertEqualsWithDelta(0.0002, $calculated['output_cost'], 0.000000000001);
        $this->assertEqualsWithDelta(0.00038, $calculated['total_cost'], 0.000000000001);
        $this->assertSame('USD 0.000380', $pricing->formatCost($calculated['total_cost'], 'USD'));

        $fallback = $pricing->normalizeUsage([
            'prompt_tokens' => 500,
            'completion_tokens' => 20,
            'prompt_tokens_details' => ['cached_tokens' => 300],
        ]);

        $this->assertSame(300, $fallback['cached_tokens']);
        $this->assertSame(200, $fallback['cache_miss_tokens']);
        $this->assertSame(520, $fallback['total_tokens']);

        $missing = $pricing->calculate([]);

        $this->assertFalse($missing['has_usage']);
        $this->assertSame(0, $missing['total_tokens']);
        $this->assertSame('USD 0.000000', $pricing->formatCost($missing['total_cost']));
    }

    public function test_model_and_peak_off_peak_rates_match_deepseek_schedule_and_holidays(): void
    {
        $pricing = app(AiPricingService::class);

        $flashPeak = $pricing->ratesFor('deepseek-flash', '2026-12-23 02:00:00');
        $this->assertSame('peak', $flashPeak['tier']);
        $this->assertSame('deepseek-flash', $flashPeak['pricing_model']);
        $this->assertEqualsWithDelta(0.006, $flashPeak['input_cache_hit_rate'], 0.0000000001);
        $this->assertEqualsWithDelta(0.3, $flashPeak['input_cache_miss_rate'], 0.0000000001);
        $this->assertEqualsWithDelta(1.2, $flashPeak['output_rate'], 0.0000000001);

        $flashOffPeak = $pricing->ratesFor('deepseek-flash', '2026-12-23 05:00:00');
        $this->assertSame('off_peak', $flashOffPeak['tier']);
        $this->assertEqualsWithDelta(0.003, $flashOffPeak['input_cache_hit_rate'], 0.0000000001);
        $this->assertEqualsWithDelta(0.15, $flashOffPeak['input_cache_miss_rate'], 0.0000000001);
        $this->assertEqualsWithDelta(0.6, $flashOffPeak['output_rate'], 0.0000000001);

        $proPeak = $pricing->ratesFor('deepseek-v4-pro', '2026-12-23 02:00:00');
        $this->assertSame('peak', $proPeak['tier']);
        $this->assertEqualsWithDelta(0.044, $proPeak['input_cache_hit_rate'], 0.0000000001);
        $this->assertEqualsWithDelta(1.32, $proPeak['input_cache_miss_rate'], 0.0000000001);
        $this->assertEqualsWithDelta(3.96, $proPeak['output_rate'], 0.0000000001);

        $proOffPeak = $pricing->ratesFor('deepseek-v4-pro', '2026-12-23 05:00:00');
        $this->assertSame('off_peak', $proOffPeak['tier']);
        $this->assertEqualsWithDelta(0.022, $proOffPeak['input_cache_hit_rate'], 0.0000000001);
        $this->assertEqualsWithDelta(0.66, $proOffPeak['input_cache_miss_rate'], 0.0000000001);
        $this->assertEqualsWithDelta(1.98, $proOffPeak['output_rate'], 0.0000000001);

        $this->assertSame('peak', $pricing->tierFor('2026-12-23 01:00:00'));
        $this->assertSame('off_peak', $pricing->tierFor('2026-12-23 04:00:00'));
        $this->assertSame('peak', $pricing->tierFor('2026-12-23 06:00:00'));
        $this->assertSame('off_peak', $pricing->tierFor('2026-12-23 10:00:00'));
        $this->assertSame('peak', $pricing->tierFor('2026-12-25 02:00:00'), 'Friday peak window');
        $this->assertSame('off_peak', $pricing->tierFor('2026-12-26 02:00:00'), 'Saturday is off-peak');
        $this->assertSame('off_peak', $pricing->tierFor('2026-12-27 02:00:00'), 'Sunday is off-peak');
        $this->assertSame('off_peak', $pricing->tierFor('2026-02-17 02:00:00'), 'Chinese public holiday is off-peak');

        $alias = $pricing->ratesFor('deepseek-v4-flash', '2026-12-23 02:00:00');
        $this->assertSame('deepseek-flash', $alias['pricing_model']);
        $this->assertEqualsWithDelta(0.006, $alias['input_cache_hit_rate'], 0.0000000001);
    }

    public function test_mixed_peak_and_off_peak_calls_use_each_models_rate_in_prompt_cost(): void
    {
        $admin = User::factory()->admin()->create();
        $trader = User::factory()->create(['first_name' => 'Rahul', 'username' => 'rahul']);
        $conversation = $this->makeConversation($trader, 'Peak and off-peak pricing');
        $prompt = $this->addMessage($conversation, 'user', 'Mixed tier pricing check');

        $peakAssistant = $this->addMessage($conversation, 'assistant', null, [
            'provider' => 'deepseek',
            'model' => 'deepseek-flash',
            'finish_reason' => 'tool_calls',
            'usage' => $this->usage(1000, 100, 1100, 800, 200),
        ]);
        AiMessage::whereKey($peakAssistant->id)->update(['created_at' => '2026-12-23 02:00:00']);
        $peakAssistant->refresh();

        $offPeakAssistant = $this->addMessage($conversation, 'assistant', 'Mixed tier reply', [
            'provider' => 'deepseek',
            'model' => 'deepseek-v4-pro',
            'finish_reason' => 'stop',
            'usage' => $this->usage(1000, 100, 1100, 800, 200),
        ]);
        AiMessage::whereKey($offPeakAssistant->id)->update(['created_at' => '2026-12-23 05:00:00']);
        $offPeakAssistant->refresh();

        $usageService = app(AiUsageService::class);
        $peakRecord = $usageService->recordForAssistantMessage($peakAssistant);
        $offPeakRecord = $usageService->recordForAssistantMessage($offPeakAssistant);

        $this->assertSame('peak', $peakRecord->pricing_tier);
        $this->assertSame('off_peak', $offPeakRecord->pricing_tier);
        $this->assertEqualsWithDelta(0.0001848, (float) $peakRecord->total_cost, 0.000000000001);
        $this->assertEqualsWithDelta(0.0003476, (float) $offPeakRecord->total_cost, 0.000000000001);

        $row = app(AiPromptHistoryService::class)->paginate('', 10)->getCollection()->firstWhere('id', $prompt->id);

        $this->assertNotNull($row);
        $this->assertSame(2, $row['api_calls']);
        $this->assertSame(1, $row['usage_calls'][0]['pricing_tier'] === 'peak' ? 1 : 0);
        $this->assertSame('off_peak', $row['usage_calls'][1]['pricing_tier']);
        $this->assertEqualsWithDelta(0.0005324, $row['total_cost'], 0.000000000001);
        $this->assertSame('USD 0.000532', $row['cost_display']);

        Livewire::actingAs($admin)
            ->test(AiPromptsPage::class)
            ->assertSee('USD 0.000532')
            ->assertSee('USD 0.000185')
            ->assertSee('USD 0.000348')
            ->assertSeeHtml('data-ai-usage-tier="peak"')
            ->assertSeeHtml('data-ai-usage-tier="off_peak"')
            ->assertViewHas('stats', fn ($stats) => $stats['api_calls'] === 2
                && $stats['peak_calls'] === 1
                && $stats['off_peak_calls'] === 1);
    }

    public function test_recording_each_assistant_call_links_to_prompt_and_keeps_rate_snapshot_consistent(): void
    {
        $this->setRates();
        $trader = User::factory()->create(['first_name' => 'Rahul', 'username' => 'rahul']);
        $conversation = $this->makeConversation($trader, 'Usage ledger test');
        $prompt = $this->addMessage($conversation, 'user', 'BTC structure batao');

        $toolAssistant = $this->addMessage($conversation, 'assistant', null, [
            'provider' => 'deepseek',
            'model' => 'deepseek-flash',
            'finish_reason' => 'tool_calls',
            'usage' => $this->usage(1000, 100, 1100, 800, 200),
        ]);
        $finalAssistant = $this->addMessage($conversation, 'assistant', 'BTC bullish structure me hai.', [
            'provider' => 'deepseek',
            'model' => 'deepseek-flash',
            'finish_reason' => 'stop',
            'usage' => $this->usage(500, 20, 520, 300, 200),
        ]);

        $usageService = app(AiUsageService::class);
        $first = $usageService->recordForAssistantMessage($toolAssistant, null, 420);
        $second = $usageService->recordForAssistantMessage($finalAssistant, null, 310);

        $this->assertNotNull($first);
        $this->assertNotNull($second);
        $this->assertDatabaseCount('ai_usage_records', 2);
        $this->assertSame($conversation->id, $first->ai_conversation_id);
        $this->assertSame($prompt->id, $first->ai_user_message_id);
        $this->assertSame($prompt->id, $second->ai_user_message_id);
        $this->assertSame($trader->id, $first->user_id);
        $this->assertSame($toolAssistant->id, $first->ai_assistant_message_id);
        $this->assertSame(1, $first->call_index);
        $this->assertSame(2, $second->call_index);
        $this->assertSame('tool_calls', $first->finish_reason);
        $this->assertSame(1100, $first->total_tokens);
        $this->assertEqualsWithDelta(0.00038, (float) $first->total_cost, 0.000000000001);
        $this->assertSame(420, $first->duration_ms);
        $this->assertSame(['prompt_tokens' => 1000, 'completion_tokens' => 100, 'total_tokens' => 1100, 'prompt_cache_hit_tokens' => 800, 'prompt_cache_miss_tokens' => 200], $first->raw_usage);

        $this->setRates(0.2, 1.0, 4.0);
        $usageService->recordForAssistantMessage($toolAssistant, null, null);

        $first->refresh();

        $this->assertDatabaseCount('ai_usage_records', 2);
        $this->assertEqualsWithDelta(0.2, (float) $first->cache_hit_rate, 0.0000000001);
        $this->assertEqualsWithDelta(0.00076, (float) $first->total_cost, 0.000000000001);
        $this->assertSame(420, $first->duration_ms, 'Re-recording without duration must not wipe the original duration.');
    }

    public function test_missing_usage_is_recorded_as_flagged_row_not_silently_dropped(): void
    {
        $trader = User::factory()->create(['first_name' => 'Aman', 'username' => 'aman']);
        $conversation = $this->makeConversation($trader, 'Missing usage test');
        $prompt = $this->addMessage($conversation, 'user', 'Chart clear karo');
        $assistant = $this->addMessage($conversation, 'assistant', 'Done');

        $usageService = app(AiUsageService::class);
        $record = $usageService->recordForAssistantMessage($assistant, [], 150);

        $this->assertNotNull($record);
        $this->assertTrue($record->usage_missing);
        $this->assertSame($prompt->id, $record->ai_user_message_id);
        $this->assertSame(0, $record->total_tokens);
        $this->assertNull($record->raw_usage);

        $summary = $usageService->summarizeMessages(collect([$assistant]));

        $this->assertFalse($summary['has_usage']);
        $this->assertSame(1, $summary['api_calls']);
        $this->assertNull($summary['total_tokens']);
        $this->assertTrue($summary['calls'][0]['usage_missing']);
    }

    public function test_chat_completion_methods_write_one_usage_row_per_api_call(): void
    {
        $this->setRates();
        $trader = User::factory()->create(['first_name' => 'Rahul', 'username' => 'rahul']);
        $conversation = $this->makeConversation($trader, 'Chat hooks test');
        $prompt = $this->addMessage($conversation, 'user', 'latest 3 STH mark karo');

        $chat = app(AiChatService::class);

        $toolAssistant = $chat->completeToolCallMessage($conversation, [
            'content' => '',
            'model' => 'deepseek-flash',
            'finish_reason' => 'tool_calls',
            'usage' => $this->usage(1000, 100, 1100, 800, 200),
            'duration_ms' => 640,
            'tool_calls' => [[
                'id' => 'call_1',
                'type' => 'function',
                'function' => ['name' => 'scan_swings', 'arguments' => '{}'],
            ]],
        ]);

        $finalAssistant = $chat->completeAssistantMessage($conversation, [
            'content' => 'Teen STH mark kar diye.',
            'model' => 'deepseek-flash',
            'finish_reason' => 'stop',
            'usage' => $this->usage(500, 20, 520, 300, 200),
            'duration_ms' => 280,
        ]);

        $records = AiUsageRecord::query()->orderBy('call_index')->get();

        $this->assertCount(2, $records);
        $this->assertSame($prompt->id, $records[0]->ai_user_message_id);
        $this->assertSame($prompt->id, $records[1]->ai_user_message_id);
        $this->assertSame($toolAssistant->id, $records[0]->ai_assistant_message_id);
        $this->assertSame($finalAssistant->id, $records[1]->ai_assistant_message_id);
        $this->assertSame([1, 2], $records->pluck('call_index')->all());
        $this->assertSame([640, 280], $records->pluck('duration_ms')->all());
        $this->assertSame(['tool_calls', 'stop'], $records->pluck('finish_reason')->all());
        $this->assertEqualsWithDelta(0.00038, (float) $records[0]->total_cost, 0.000000000001);
        $this->assertSame(520, $records[1]->total_tokens);
    }

    public function test_prompt_history_aggregates_every_api_call_in_a_prompt_and_renders_cost_breakdown(): void
    {
        $this->setRates();
        $admin = User::factory()->admin()->create();
        $trader = User::factory()->create([
            'first_name' => 'Rahul',
            'last_name' => 'Sharma',
            'username' => 'rahul.sharma',
            'email' => 'rahul@example.com',
        ]);
        $conversation = $this->makeConversation($trader, 'Multi-call prompt');
        $prompt = $this->addMessage($conversation, 'user', 'latest 3 STH mark karo');

        $toolAssistant = $this->addMessage($conversation, 'assistant', null, [
            'provider' => 'deepseek',
            'model' => 'deepseek-flash',
            'finish_reason' => 'tool_calls',
            'usage' => $this->usage(9500, 16, 9516, 9000, 500),
            'tool_calls' => [[
                'id' => 'call_1',
                'type' => 'function',
                'function' => ['name' => 'scan_swings', 'arguments' => '{}'],
            ]],
        ]);
        $this->addMessage($conversation, 'tool', '{"ok":true}', ['tool_call_id' => 'call_1', 'name' => 'scan_swings']);
        $finalAssistant = $this->addMessage($conversation, 'assistant', 'Teen STH mark kar diye.', [
            'provider' => 'deepseek',
            'model' => 'deepseek-flash',
            'finish_reason' => 'stop',
            'usage' => $this->usage(9543, 28, 9571, 9344, 199),
        ]);

        $usage = app(AiUsageService::class);
        $usage->recordForAssistantMessage($toolAssistant);
        $usage->recordForAssistantMessage($finalAssistant);

        $history = app(AiPromptHistoryService::class);
        $row = $history->paginate('', 10)->getCollection()->firstWhere('id', $prompt->id);

        $this->assertNotNull($row);
        $this->assertSame(19087, $row['total_tokens']);
        $this->assertSame(19043, $row['prompt_tokens']);
        $this->assertSame(44, $row['completion_tokens']);
        $this->assertSame(18344, $row['cached_tokens']);
        $this->assertSame(699, $row['cache_miss_tokens']);
        $this->assertSame(2, $row['api_calls']);
        $this->assertEqualsWithDelta(0.0022719, $row['total_cost'], 0.000000000001);
        $this->assertSame('USD 0.002272', $row['cost_display']);
        $this->assertCount(2, $row['usage_calls']);
        $this->assertSame(['tool_decision', 'final_reply'], array_column($row['usage_calls'], 'kind'));

        $stats = $history->stats();

        $this->assertSame(1, $stats['total_prompts']);
        $this->assertSame(2, $stats['api_calls']);
        $this->assertSame(19087, $stats['total_tokens']);
        $this->assertEqualsWithDelta(0.0022719, $stats['total_cost'], 0.000000000001);

        Livewire::actingAs($admin)
            ->test(AiPromptsPage::class)
            ->assertSee('19,087 tokens')
            ->assertSee('2 API calls')
            ->assertSee('USD 0.002272')
            ->assertSee('USD 0.001182')
            ->assertSee('USD 0.001090')
            ->assertSeeHtml('data-ai-usage-call="1"')
            ->assertSeeHtml('data-ai-usage-call="2"')
            ->assertSeeHtml('data-ai-prompt-cost=');
    }

    public function test_prompt_history_range_filter_limits_rows_and_stats(): void
    {
        $this->setRates();
        $admin = User::factory()->admin()->create();
        $trader = User::factory()->create(['first_name' => 'Rahul', 'username' => 'rahul']);
        $conversation = $this->makeConversation($trader, 'Range filter');

        $oldPrompt = $this->addMessage($conversation, 'user', 'old prompt outside 30 days');
        $oldAssistant = $this->addMessage($conversation, 'assistant', 'old reply', [
            'model' => 'deepseek-flash',
            'finish_reason' => 'stop',
            'usage' => $this->usage(100, 10, 110, 50, 50),
        ]);
        $recentPrompt = $this->addMessage($conversation, 'user', 'recent prompt this week');
        $recentAssistant = $this->addMessage($conversation, 'assistant', 'recent reply', [
            'model' => 'deepseek-flash',
            'finish_reason' => 'stop',
            'usage' => $this->usage(200, 20, 220, 100, 100),
        ]);

        $oldDate = now()->subDays(45)->toDateTimeString();

        AiMessage::whereKey($oldPrompt->id)->update(['created_at' => $oldDate]);
        AiMessage::whereKey($oldAssistant->id)->update(['created_at' => $oldDate]);

        $usage = app(AiUsageService::class);
        $usage->recordForAssistantMessage($oldAssistant);
        $usage->recordForAssistantMessage($recentAssistant);

        $component = Livewire::actingAs($admin)->test(AiPromptsPage::class);

        $component->assertSee('old prompt outside 30 days')
            ->assertSee('recent prompt this week')
            ->assertViewHas('stats', fn ($stats) => $stats['total_prompts'] === 2 && $stats['api_calls'] === 2);

        $component->set('range', '30d')
            ->assertSee('recent prompt this week')
            ->assertDontSee('old prompt outside 30 days')
            ->assertViewHas('stats', fn ($stats) => $stats['total_prompts'] === 1
                && $stats['api_calls'] === 1
                && $stats['total_tokens'] === 220);

        $component->set('range', 'today')
            ->assertSee('recent prompt this week')
            ->assertDontSee('old prompt outside 30 days')
            ->assertViewHas('stats', fn ($stats) => $stats['total_prompts'] === 1);

        $component->set('range', 'not-a-range')
            ->assertSet('range', 'all')
            ->assertSee('old prompt outside 30 days');
    }

    public function test_ai_conversations_page_lists_conversations_and_shows_message_level_cost(): void
    {
        $this->setRates();
        $admin = User::factory()->admin()->create();
        $rahul = User::factory()->create([
            'first_name' => 'Rahul',
            'last_name' => 'Sharma',
            'username' => 'rahul.sharma',
            'email' => 'rahul@example.com',
        ]);
        $priya = User::factory()->create([
            'first_name' => 'Priya',
            'last_name' => 'Patel',
            'username' => 'priya.patel',
            'email' => 'priya@example.com',
        ]);

        $btc = $this->makeConversation($rahul, 'BTC structure planning');
        $prompt = $this->addMessage($btc, 'user', 'BTC ka structure batao');
        $toolAssistant = $this->addMessage($btc, 'assistant', null, [
            'model' => 'deepseek-flash',
            'finish_reason' => 'tool_calls',
            'usage' => $this->usage(9500, 16, 9516, 9000, 500),
        ]);
        $this->addMessage($btc, 'tool', '{"ok":true}', ['name' => 'scan_swings']);
        $finalAssistant = $this->addMessage($btc, 'assistant', 'BTC abhi bullish structure me hai.', [
            'model' => 'deepseek-flash',
            'finish_reason' => 'stop',
            'usage' => $this->usage(9543, 28, 9571, 9344, 199),
        ]);

        $gold = $this->makeConversation($priya, 'Gold scalping setup');
        $this->addMessage($gold, 'user', 'Gold setup batao');
        $goldAssistant = $this->addMessage($gold, 'assistant', 'Gold resistance ke paas hai.', [
            'model' => 'deepseek-flash',
            'finish_reason' => 'stop',
            'usage' => $this->usage(1000, 100, 1100, 800, 200),
        ]);

        $usage = app(AiUsageService::class);
        $usage->recordForAssistantMessage($toolAssistant);
        $usage->recordForAssistantMessage($finalAssistant);
        $usage->recordForAssistantMessage($goldAssistant);

        $component = Livewire::actingAs($admin)->test(AiConversationsPage::class);

        $component->assertSee('AI Conversations')
            ->assertSee('BTC structure planning')
            ->assertSee('Gold scalping setup')
            ->assertSee('Rahul Sharma')
            ->assertSee('Priya Patel')
            ->assertSee('19,087')
            ->assertSee('USD 0.002272')
            ->assertSee('USD 0.000380')
            ->assertSeeHtml('data-ai-conversation-row="'.$btc->id.'"')
            ->assertSeeHtml('data-ai-conversation-row="'.$gold->id.'"');

        $component->set('search', 'Rahul')
            ->assertSee('BTC structure planning')
            ->assertDontSee('Gold scalping setup')
            ->assertViewHas('conversations', fn ($conversations) => $conversations->total() === 1);

        $component->call('clearSearch')
            ->assertSet('search', '')
            ->assertSee('Gold scalping setup');

        $component->call('openConversation', $btc->id)
            ->assertSet('conversation', $btc->id)
            ->assertSee('BTC ka structure batao')
            ->assertSee('BTC abhi bullish structure me hai.')
            ->assertSee('USD 0.001182')
            ->assertSee('USD 0.001090')
            ->assertSeeHtml('data-ai-conversation-turn="'.$prompt->id.'"')
            ->assertSeeHtml('data-ai-usage-call="1"')
            ->assertSeeHtml('data-ai-usage-call="2"')
            ->assertViewHas('totals', fn ($totals) => $totals['prompts'] === 1
                && $totals['api_calls'] === 2
                && $totals['total_tokens'] === 19087
                && $totals['cost_display'] === 'USD 0.002272');

        $component->call('backToList')
            ->assertSet('conversation', null)
            ->assertSeeHtml('data-ai-conversations-page');
    }

    public function test_ai_conversations_route_is_admin_only_and_supports_direct_detail_link(): void
    {
        $admin = User::factory()->admin()->create();
        $trader = User::factory()->create(['role' => 'trader', 'first_name' => 'Rahul', 'username' => 'rahul']);
        $conversation = $this->makeConversation($trader, 'Direct link conversation');
        $this->addMessage($conversation, 'user', 'Direct detail prompt');
        $this->addMessage($conversation, 'assistant', 'Direct detail reply', [
            'model' => 'deepseek-flash',
            'finish_reason' => 'stop',
            'usage' => $this->usage(100, 10, 110, 50, 50),
        ]);

        $this->get(route('admin.ai-conversations'))->assertRedirect(route('auth.login'));
        $this->actingAs($trader)->get(route('admin.ai-conversations'))->assertRedirect(route('trader.dashboard'));

        $this->actingAs($admin)
            ->get(route('admin.ai-conversations'))
            ->assertOk()
            ->assertSee('AI Conversations')
            ->assertSee('Direct link conversation');

        $this->actingAs($admin)
            ->get(route('admin.ai-conversations', ['c' => $conversation->id]))
            ->assertOk()
            ->assertSee('Direct detail prompt')
            ->assertSee('Direct detail reply');
    }

    public function test_backfill_command_creates_usage_rows_from_legacy_metadata_and_is_idempotent(): void
    {
        $this->setRates();
        $trader = User::factory()->create(['first_name' => 'Rahul', 'username' => 'rahul']);
        $conversation = $this->makeConversation($trader, 'Legacy conversation');
        $prompt = $this->addMessage($conversation, 'user', 'Legacy prompt');

        $toolAssistant = $this->addMessage($conversation, 'assistant', null, [
            'provider' => 'deepseek',
            'model' => 'deepseek-flash',
            'finish_reason' => 'tool_calls',
            'usage' => $this->usage(9500, 16, 9516, 9000, 500),
        ]);
        $this->addMessage($conversation, 'tool', '{"ok":true}', ['name' => 'scan_swings']);
        $finalAssistant = $this->addMessage($conversation, 'assistant', 'Legacy reply', [
            'provider' => 'deepseek',
            'model' => 'deepseek-flash',
            'finish_reason' => 'stop',
            'usage' => $this->usage(9543, 28, 9571, 9344, 199),
        ]);
        $this->addMessage($conversation, 'assistant', null, ['tool_calls' => []]);

        $this->artisan('ai:usage:backfill')
            ->expectsOutputToContain('recorded 2 usage rows')
            ->assertSuccessful();

        $records = AiUsageRecord::query()->orderBy('call_index')->get();

        $this->assertCount(2, $records);
        $this->assertSame($prompt->id, $records[0]->ai_user_message_id);
        $this->assertSame($prompt->id, $records[1]->ai_user_message_id);
        $this->assertSame($toolAssistant->id, $records[0]->ai_assistant_message_id);
        $this->assertSame($finalAssistant->id, $records[1]->ai_assistant_message_id);
        $this->assertSame([9516, 9571], $records->pluck('total_tokens')->all());
        $this->assertSame([1, 2], $records->pluck('call_index')->all());

        $this->artisan('ai:usage:backfill')
            ->expectsOutputToContain('recorded 2 usage rows')
            ->assertSuccessful();

        $this->assertDatabaseCount('ai_usage_records', 2);
        $this->assertSame(19087, (int) AiUsageRecord::query()->sum('total_tokens'));
    }
}

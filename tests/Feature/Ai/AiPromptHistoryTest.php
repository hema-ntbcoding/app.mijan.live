<?php

namespace Tests\Feature\Ai;

use App\Livewire\Panels\Admin\Prompts\AiPromptsPage;
use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class AiPromptHistoryTest extends TestCase
{
    use RefreshDatabase;

    private function exchange(
        User $trader,
        string $prompt,
        string $response,
        array $options = [],
    ): array {
        $conversation = $options['conversation'] ?? AiConversation::create([
            'user_id' => $trader->id,
            'title' => mb_substr($prompt, 0, 70),
            'provider' => 'deepseek',
            'model' => $options['model'] ?? 'deepseek-flash',
            'last_message_at' => now(),
        ]);

        $userMessage = AiMessage::create([
            'ai_conversation_id' => $conversation->id,
            'role' => 'user',
            'content' => $prompt,
            'attachments' => $options['attachments'] ?? null,
        ]);

        foreach ($options['tool_calls'] ?? [] as $index => $tool) {
            $callId = 'call_'.($index + 1).'_'.$userMessage->id;
            $name = is_array($tool) ? $tool['name'] : (string) $tool;
            $toolCount = is_array($tool) ? (int) ($tool['count'] ?? 1) : 1;

            AiMessage::create([
                'ai_conversation_id' => $conversation->id,
                'role' => 'assistant',
                'content' => null,
                'metadata' => [
                    'model' => $options['model'] ?? 'deepseek-flash',
                    'tool_calls' => array_map(fn ($i) => [
                        'id' => $callId.'_'.$i,
                        'type' => 'function',
                        'function' => ['name' => $name, 'arguments' => '{}'],
                    ], range(1, $toolCount)),
                ],
            ]);

            AiMessage::create([
                'ai_conversation_id' => $conversation->id,
                'role' => 'tool',
                'content' => '{"ok":true}',
                'metadata' => ['tool_call_id' => $callId, 'name' => $name],
            ]);
        }

        $assistant = null;

        if ($response !== '') {
            $assistant = AiMessage::create([
                'ai_conversation_id' => $conversation->id,
                'role' => 'assistant',
                'content' => $response,
                'metadata' => [
                    'model' => $options['model'] ?? 'deepseek-flash',
                    'usage' => ['total_tokens' => $options['tokens'] ?? 100],
                ],
            ]);
        }

        return [
            'conversation' => $conversation,
            'user_message' => $userMessage,
            'assistant' => $assistant,
        ];
    }

    public function test_admin_prompt_history_lists_prompts_with_paired_responses_and_trader_details(): void
    {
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

        $first = $this->exchange($rahul, 'latest 3 STH mark karo', 'Teen STH mark kar diye ✅', [
            'tool_calls' => [['name' => 'scan_swings'], ['name' => 'create_drawings', 'count' => 2]],
            'attachments' => [['name' => 'chart.png', 'mime' => 'image/png', 'bytes' => 1200]],
            'tokens' => 321,
        ]);
        $second = $this->exchange($rahul, 'chart clear karo', 'Chart clear kar diya.', [
            'conversation' => $first['conversation'],
        ]);
        $this->exchange($priya, 'BTC ka trend batao', 'BTC abhi bullish structure me hai.');

        $component = Livewire::actingAs($admin)
            ->test(AiPromptsPage::class)
            ->assertSee('AI Prompt History')
            ->assertSee('Rahul Sharma')
            ->assertSee('Priya Patel')
            ->assertSee('latest 3 STH mark karo')
            ->assertSee('Teen STH mark kar diye')
            ->assertSee('chart clear karo')
            ->assertSee('Chart clear kar diya.')
            ->assertSee('BTC ka trend batao')
            ->assertSee('BTC abhi bullish structure me hai.')
            ->assertSeeHtml('data-ai-prompt-row="'.$first['user_message']->id.'"')
            ->assertSeeHtml('data-ai-prompt-row="'.$second['user_message']->id.'"');

        $component->assertViewHas('prompts', function ($prompts) use ($first, $second, $rahul) {
            $rows = $prompts->getCollection()->keyBy('id');
            $one = $rows[$first['user_message']->id];
            $two = $rows[$second['user_message']->id];
            $priyaRow = $rows->first(fn ($row) => $row['prompt'] === 'BTC ka trend batao');

            return $one['response'] === 'Teen STH mark kar diye ✅'
                && $one['tools'] === ['scan_swings' => 1, 'create_drawings' => 2]
                && $one['total_tokens'] === 321
                && $one['attachments_count'] === 1
                && $one['trader']['name'] === 'Rahul Sharma'
                && $one['trader']['username'] === 'rahul.sharma'
                && $one['trader']['email'] === 'rahul@example.com'
                && $one['trader']['user_code'] === $rahul->user_code
                && $two['response'] === 'Chart clear kar diya.'
                && $priyaRow !== null
                && $priyaRow['response'] === 'BTC abhi bullish structure me hai.';
        });

        $component->assertSee('scan_swings')
            ->assertSee('create_drawings')
            ->assertSee('×2')
            ->assertSee('321 tokens')
            ->assertSee('1 image');
    }

    public function test_interrupted_prompt_without_reply_shows_clear_empty_response_state(): void
    {
        $admin = User::factory()->admin()->create();
        $trader = User::factory()->create(['first_name' => 'Aman', 'username' => 'aman']);

        $pending = $this->exchange($trader, 'pending question', '');
        AiMessage::create([
            'ai_conversation_id' => $pending['conversation']->id,
            'role' => 'assistant',
            'content' => null,
            'metadata' => ['tool_calls' => [['id' => 'call_1', 'type' => 'function', 'function' => ['name' => 'get_drawings']]]],
        ]);

        $component = Livewire::actingAs($admin)->test(AiPromptsPage::class);

        $component->assertSee('pending question')
            ->assertSee('No response saved — request interrupted before a reply was delivered.')
            ->assertViewHas('prompts', function ($prompts) use ($pending) {
                $row = $prompts->getCollection()->firstWhere('id', $pending['user_message']->id);

                return $row
                    && $row['has_response'] === false
                    && $row['response'] === null
                    && $row['tools'] === ['get_drawings' => 1];
            });
    }

    public function test_live_search_matches_trader_name_username_email_code_and_prompt(): void
    {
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

        $this->exchange($rahul, 'latest 3 STH mark karo', 'Teen STH mark kar diye.');
        $this->exchange($rahul, 'chart clear karo', 'Chart clear kar diya.');
        $this->exchange($priya, 'BTC ka trend batao', 'BTC abhi bullish structure me hai.');

        $component = Livewire::actingAs($admin)->test(AiPromptsPage::class);

        $component->set('search', 'rahul')
            ->assertSee('latest 3 STH mark karo')
            ->assertSee('chart clear karo')
            ->assertDontSee('BTC ka trend batao')
            ->assertSeeHtml('data-ai-prompt-total="2"')
            ->assertSee('Matching current search')
            ->assertSee('Unique accounts in matches')
            ->assertViewHas('stats', fn ($stats) => $stats['total_prompts'] === 2
                && $stats['unique_users'] === 1
                && $stats['today_prompts'] === 2
                && $stats['last_prompt_at'] !== null);

        $component->set('search', 'RAHUL SHARMA')
            ->assertSee('latest 3 STH mark karo')
            ->assertDontSee('BTC ka trend batao')
            ->assertViewHas('stats', fn ($stats) => $stats['total_prompts'] === 2 && $stats['unique_users'] === 1);

        $component->set('search', 'rahul.sharma')
            ->assertSee('chart clear karo')
            ->assertDontSee('BTC ka trend batao');

        $component->set('search', 'rahul@example.com')
            ->assertSee('latest 3 STH mark karo')
            ->assertDontSee('BTC ka trend batao');

        $component->set('search', $priya->user_code)
            ->assertSee('BTC ka trend batao')
            ->assertDontSee('latest 3 STH mark karo');

        $component->set('search', 'BTC')
            ->assertSee('BTC ka trend batao')
            ->assertDontSee('latest 3 STH mark karo')
            ->assertSeeHtml('data-ai-prompt-total="1"')
            ->assertViewHas('stats', fn ($stats) => $stats['total_prompts'] === 1
                && $stats['unique_users'] === 1
                && $stats['today_prompts'] === 1);

        $component->set('search', 'STH')
            ->assertSee('latest 3 STH mark karo')
            ->assertDontSee('chart clear karo')
            ->assertDontSee('BTC ka trend batao')
            ->assertViewHas('stats', fn ($stats) => $stats['total_prompts'] === 1 && $stats['unique_users'] === 1);

        $component->set('search', '  <b>STH</b>  ')
            ->assertSet('search', 'STH')
            ->assertSee('latest 3 STH mark karo')
            ->assertDontSee('<b>STH</b>', false);

        $component->set('search', 'no-such-prompt-xyz')
            ->assertSee('No prompts found')
            ->assertSee('No matching prompts')
            ->assertSeeHtml('data-ai-prompt-empty')
            ->assertSeeHtml('data-ai-prompt-total="0"')
            ->assertViewHas('stats', fn ($stats) => $stats['total_prompts'] === 0
                && $stats['unique_users'] === 0
                && $stats['today_prompts'] === 0
                && $stats['last_prompt_at'] === null);

        $component->call('clearSearch')
            ->assertSet('search', '')
            ->assertSee('latest 3 STH mark karo')
            ->assertSee('BTC ka trend batao')
            ->assertSee('All-time Trader Bot prompts')
            ->assertViewHas('stats', fn ($stats) => $stats['total_prompts'] === 3
                && $stats['unique_users'] === 2
                && $stats['today_prompts'] === 3);
    }

    public function test_stats_follow_search_and_today_counts_only_matching_prompts(): void
    {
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

        $rahulToday = $this->exchange($rahul, 'today rahul prompt', 'today rahul reply');
        $rahulOld = $this->exchange($rahul, 'old rahul prompt', 'old rahul reply');
        $this->exchange($priya, 'today priya prompt', 'today priya reply');

        $oldDate = now()->subDay()->setTime(10, 30)->toDateTimeString();
        AiMessage::whereKey($rahulOld['user_message']->id)->update(['created_at' => $oldDate]);

        $component = Livewire::actingAs($admin)->test(AiPromptsPage::class);

        $component->assertViewHas('stats', fn ($stats) => $stats['total_prompts'] === 3
                && $stats['unique_users'] === 2
                && $stats['today_prompts'] === 2
                && $stats['last_prompt_at'] !== null);

        $component->set('search', 'rahul')
            ->assertViewHas('stats', fn ($stats) => $stats['total_prompts'] === 2
                && $stats['unique_users'] === 1
                && $stats['today_prompts'] === 1
                && str_starts_with((string) $stats['last_prompt_at'], now()->toDateString()));

        $component->set('search', 'old')
            ->assertViewHas('stats', fn ($stats) => $stats['total_prompts'] === 1
                && $stats['unique_users'] === 1
                && $stats['today_prompts'] === 0
                && $stats['last_prompt_at'] === $oldDate);

        $component->set('search', 'priya')
            ->assertViewHas('stats', fn ($stats) => $stats['total_prompts'] === 1
                && $stats['unique_users'] === 1
                && $stats['today_prompts'] === 1);

        $component->set('search', 'zzzz-no-match')
            ->assertViewHas('stats', fn ($stats) => $stats['total_prompts'] === 0
                && $stats['unique_users'] === 0
                && $stats['today_prompts'] === 0
                && $stats['last_prompt_at'] === null);
    }

    public function test_prompt_history_paginates_latest_prompts_first(): void
    {
        $admin = User::factory()->admin()->create();
        $trader = User::factory()->create(['first_name' => 'Rahul', 'username' => 'rahul']);

        $messages = [];

        for ($i = 1; $i <= 12; $i++) {
            $messages[$i] = $this->exchange($trader, 'prompt number '.$i, 'reply number '.$i)['user_message'];
        }

        $component = Livewire::actingAs($admin)->test(AiPromptsPage::class);

        $component->assertViewHas('prompts', fn ($prompts) => $prompts->total() === 12
            && $prompts->count() === 10
            && $prompts->getCollection()->first()['prompt'] === 'prompt number 12'
            && $prompts->getCollection()->last()['prompt'] === 'prompt number 3')
            ->assertSee('prompt number 12');

        $component->call('setPage', 2)
            ->assertViewHas('prompts', fn ($prompts) => $prompts->currentPage() === 2
                && $prompts->count() === 2
                && $prompts->getCollection()->first()['prompt'] === 'prompt number 2'
                && $prompts->getCollection()->last()['prompt'] === 'prompt number 1')
            ->assertSee('prompt number 2')
            ->assertSee('prompt number 1')
            ->assertSee('reply number 1');
    }
}

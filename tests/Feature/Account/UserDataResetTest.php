<?php

namespace Tests\Feature\Account;

use App\Enums\DatasetStatus;
use App\Enums\DatasetVisibility;
use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Models\ChartDataset;
use App\Models\ChartDatasetCandle;
use App\Models\ChartDrawing;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UserDataResetTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_cannot_run_hard_reset(): void
    {
        $this->postJson(route('app.hard-reset'))->assertUnauthorized();
    }

    public function test_hard_reset_clears_only_the_current_users_data_and_preferences(): void
    {
        $user = User::factory()->create([
            'role' => 'trader',
            'first_name' => 'Keep',
            'settings' => ['density' => 'compact'],
            'preferred_currency' => 'EUR',
            'timezone' => 'Asia/Kolkata',
            'login_redirect' => '/trader/chart',
            'market_access' => ['forex'],
            'ai_access_enabled' => false,
        ]);

        $other = User::factory()->create([
            'settings' => ['density' => 'cozy'],
            'preferred_currency' => 'GBP',
            'timezone' => 'Europe/London',
        ]);

        $drawing = ChartDrawing::create([
            'user_id' => $user->id,
            'instrument_key' => 'symbol:1',
            'tool' => 'horizontal_line',
            'points' => [['time' => 1798126564, 'price' => 3641.03]],
            'settings' => ['color' => '#64748b', 'width' => 1],
            'timeframe' => null,
            'source' => 'user',
        ]);

        $otherDrawing = ChartDrawing::create([
            'user_id' => $other->id,
            'instrument_key' => 'symbol:1',
            'tool' => 'horizontal_line',
            'points' => [['time' => 1798126564, 'price' => 3641.03]],
            'settings' => ['color' => '#64748b', 'width' => 1],
            'timeframe' => null,
            'source' => 'user',
        ]);

        $conversation = AiConversation::create(['user_id' => $user->id, 'title' => 'Mine']);
        $message = AiMessage::create(['ai_conversation_id' => $conversation->id, 'role' => 'user', 'content' => 'hello']);

        $otherConversation = AiConversation::create(['user_id' => $other->id, 'title' => 'Other']);
        $otherMessage = AiMessage::create(['ai_conversation_id' => $otherConversation->id, 'role' => 'user', 'content' => 'hello']);

        $privateDataset = ChartDataset::create([
            'user_id' => $user->id,
            'name' => 'Private set',
            'visibility' => DatasetVisibility::Private,
            'status' => DatasetStatus::Ready,
        ]);
        $candle = ChartDatasetCandle::create([
            'chart_dataset_id' => $privateDataset->id,
            'time' => now(),
            'open' => 1,
            'high' => 2,
            'low' => 0.5,
            'close' => 1.5,
        ]);

        $publicDataset = ChartDataset::create([
            'user_id' => $user->id,
            'name' => 'Shared set',
            'visibility' => DatasetVisibility::Public,
            'status' => DatasetStatus::Ready,
        ]);

        $otherDataset = ChartDataset::create([
            'user_id' => $other->id,
            'name' => 'Other private set',
            'visibility' => DatasetVisibility::Private,
            'status' => DatasetStatus::Ready,
        ]);

        $response = $this->actingAs($user)->postJson(route('app.hard-reset'));

        $response->assertOk()
            ->assertJsonPath('reset', true)
            ->assertJsonPath('deleted.drawings', 1)
            ->assertJsonPath('deleted.conversations', 1)
            ->assertJsonPath('deleted.datasets', 1);

        $this->assertDatabaseMissing('chart_drawings', ['id' => $drawing->id]);
        $this->assertDatabaseHas('chart_drawings', ['id' => $otherDrawing->id]);
        $this->assertDatabaseMissing('ai_conversations', ['id' => $conversation->id]);
        $this->assertDatabaseMissing('ai_messages', ['id' => $message->id]);
        $this->assertDatabaseHas('ai_conversations', ['id' => $otherConversation->id]);
        $this->assertDatabaseHas('ai_messages', ['id' => $otherMessage->id]);
        $this->assertDatabaseMissing('chart_datasets', ['id' => $privateDataset->id]);
        $this->assertDatabaseMissing('chart_dataset_candles', ['id' => $candle->id]);
        $this->assertDatabaseHas('chart_datasets', ['id' => $publicDataset->id]);
        $this->assertDatabaseHas('chart_datasets', ['id' => $otherDataset->id]);

        $user->refresh();
        $this->assertNull($user->settings);
        $this->assertSame('USD', $user->preferred_currency);
        $this->assertSame('auto', $user->timezone);
        $this->assertNull($user->login_redirect);
        $this->assertSame('Keep', $user->first_name);
        $this->assertSame('trader', $user->role);
        $this->assertSame(['forex'], $user->market_access);
        $this->assertFalse($user->ai_access_enabled);
        $this->assertAuthenticatedAs($user);

        $other->refresh();
        $this->assertSame(['density' => 'cozy'], $other->settings);
        $this->assertSame('GBP', $other->preferred_currency);
        $this->assertSame('Europe/London', $other->timezone);
    }
}

<?php

namespace App\Services\Account;

use App\Enums\DatasetVisibility;
use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Models\ChartDataset;
use App\Models\ChartDatasetCandle;
use App\Models\ChartDrawing;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Clears all personal app data and preferences for one user while keeping
 * account identity, access rules, AI quota and the current login session.
 */
class UserDataResetService
{
    /**
     * @return array{drawings: int, conversations: int, datasets: int}
     */
    public function reset(User $user): array
    {
        return DB::transaction(function () use ($user) {
            $conversationIds = AiConversation::query()
                ->where('user_id', $user->id)
                ->pluck('id');

            if ($conversationIds->isNotEmpty()) {
                AiMessage::query()->whereIn('ai_conversation_id', $conversationIds)->delete();
            }

            $conversations = AiConversation::query()->where('user_id', $user->id)->delete();
            $drawings = ChartDrawing::query()->where('user_id', $user->id)->delete();

            $datasetIds = ChartDataset::query()
                ->where('user_id', $user->id)
                ->where('visibility', DatasetVisibility::Private->value)
                ->pluck('id');

            $datasets = 0;

            if ($datasetIds->isNotEmpty()) {
                ChartDatasetCandle::query()->whereIn('chart_dataset_id', $datasetIds)->delete();
                $datasets = ChartDataset::query()->whereIn('id', $datasetIds)->delete();
            }

            $user->forceFill([
                'settings' => null,
                'preferred_currency' => 'USD',
                'timezone' => 'auto',
                'login_redirect' => null,
            ])->save();

            return [
                'drawings' => $drawings,
                'conversations' => $conversations,
                'datasets' => $datasets,
            ];
        });
    }
}

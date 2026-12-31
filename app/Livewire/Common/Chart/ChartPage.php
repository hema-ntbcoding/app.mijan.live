<?php

namespace App\Livewire\Common\Chart;

use App\Livewire\Panels\CorePanelComponent;
use App\Models\TradingAccount;
use App\Services\Ai\AiAccessService;
use App\Services\Chart\ChartDataService;

class ChartPage extends CorePanelComponent
{
    public function render()
    {
        $user = auth()->user();
        $config = app(ChartDataService::class)->chartConfig($user);
        $config['dataUrl'] = route('chart.data.candles');
        $config['liveUrl'] = route('chart.data.live');
        $config['replayUrl'] = route('chart.data.replay');
        $config['replayBoundsUrl'] = route('chart.data.replay.bounds');
        $config['replayAvailabilityUrl'] = route('chart.data.replay.availability');
        $config['searchUrl'] = route('chart.data.search');
        $config['drawingsUrl'] = route('chart.data.drawings.index');
        $config['timezoneUrl'] = route('chart.data.timezone');
        $config['aiChatUrl'] = route('ai.chat');
        $config['paper'] = $this->paperConfig($user);

        return view('livewire.common.chart.chart-page', [
            'chartConfig' => $config,
            'aiBotAllowed' => $user ? app(AiAccessService::class)->isAllowed($user) : false,
        ]);
    }

    /**
     * Paper trading deck bootstrap: active paper accounts + API base (no provider details).
     *
     * @return array<string, mixed>
     */
    protected function paperConfig(?\App\Models\User $user): array
    {
        $base = [
            'apiBase' => url('/trader/paper/accounts'),
            'accountsUrl' => route('trader.paper-accounts'),
            'pollMs' => (int) config('paper.deck.poll_ms', 1500),
            'selected' => null,
            'accounts' => [],
        ];

        if (! $user) {
            return $base;
        }

        $accounts = TradingAccount::query()
            ->where('user_id', $user->id)
            ->where('status', TradingAccount::STATUS_ACTIVE)
            ->orderByDesc('id')
            ->get();

        $requested = trim((string) request()->query('account', ''));

        return array_merge($base, [
            'selected' => $accounts->firstWhere('account_no', $requested)?->account_no,
            'accounts' => $accounts->map(fn (TradingAccount $account) => array_merge($account->toTraderPayload(), [
                'currency_symbol' => $account->currencySymbol(),
            ]))->values()->all(),
        ]);
    }
}

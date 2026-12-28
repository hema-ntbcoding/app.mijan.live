<?php

namespace App\Livewire\Common\Chart;

use App\Livewire\Panels\CorePanelComponent;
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

        return view('livewire.common.chart.chart-page', [
            'chartConfig' => $config,
            'aiBotAllowed' => $user ? app(AiAccessService::class)->isAllowed($user) : false,
        ]);
    }
}

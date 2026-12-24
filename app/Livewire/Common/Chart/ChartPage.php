<?php

namespace App\Livewire\Common\Chart;

use App\Livewire\Panels\CorePanelComponent;
use App\Services\Chart\ChartDataService;

class ChartPage extends CorePanelComponent
{
    public function render()
    {
        $config = app(ChartDataService::class)->chartConfig(auth()->user());
        $config['dataUrl'] = route('chart.data.candles');
        $config['liveUrl'] = route('chart.data.live');
        $config['searchUrl'] = route('chart.data.search');
        $config['drawingsUrl'] = route('chart.data.drawings.index');
        $config['aiChatUrl'] = route('ai.chat');

        return view('livewire.common.chart.chart-page', [
            'chartConfig' => $config,
        ]);
    }
}

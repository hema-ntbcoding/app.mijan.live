<?php

namespace Tests\Feature\Chart;

use Symfony\Component\Process\Process;
use Tests\TestCase;

class MovingAverageIndicatorTest extends TestCase
{
    public function test_moving_average_indicator_is_wired_into_toolbar_mobile_sheet_and_chart(): void
    {
        $blade = file_get_contents(resource_path('views/livewire/common/chart/chart-page.blade.php'));
        $css = file_get_contents(resource_path('css/chart.css'));
        $workspace = file_get_contents(resource_path('js/chart/workspace.js'));

        foreach ([
            'data-chart-ma-toggle',
            'aria-controls="chart-ma-popup"',
            'name="chart-ma"',
            'data-chart-ma-enabled',
            'data-chart-ma-summary',
            'data-chart-ma-add',
            'data-chart-ma-list',
            'data-chart-ma-empty',
            'data-chart-ma-reset',
            'data-chart-indicators-open="ma"',
            'data-chart-indicator-state="ma"',
        ] as $needle) {
            $this->assertStringContainsString($needle, $blade);
        }

        foreach ([
            '.chart-ma-toggle.is-active',
            '.chart-ma-card',
            '.chart-ma-grid',
            '.chart-ma-color-input',
            '.chart-ma-empty',
        ] as $needle) {
            $this->assertStringContainsString($needle, $css);
        }

        foreach ([
            "from './indicators/moving-averages'",
            "const MA_STORAGE_KEY = 'mijan:chart:moving-averages';",
            "const MA_POPUP = 'chart-ma';",
            'this.initMovingAverages();',
            'loadMovingAverageSettings()',
            'openMovingAveragesPopup()',
            'addMovingAverage()',
            'removeMovingAverage(id)',
            'refreshMovingAverages()',
            'chart.addSeries(LineSeries, {',
            'chart.removeSeries(entry.series);',
            'const map = { volume: this.volumeToggleBtn, levels: this.levelsToggleBtn, fvg: this.fvgToggleBtn, blocks: this.blocksToggleBtn, ma: this.maToggleBtn, fib: this.fibToggleBtn };',
            "const isAllowed = (feature) => (feature === 'volume' || feature === 'ma' || feature === 'fib' ? true : this.isFeatureAllowed(feature));",
            'const targets = { levels: this.levelsToggleBtn, fvg: this.fvgToggleBtn, blocks: this.blocksToggleBtn, ma: this.maToggleBtn, fib: this.fibToggleBtn };',
        ] as $needle) {
            $this->assertStringContainsString($needle, $workspace);
        }

        $this->assertStringContainsString(
            "this.volumeSeries.setData(this.volumeData());\n        });\n        this.refreshMovingAverages();",
            $workspace
        );
        $this->assertGreaterThanOrEqual(
            2,
            substr_count($workspace, "this.refreshBlockZones();\n            this.refreshMovingAverages();")
        );
        $this->assertStringContainsString(
            "this.refreshBlockZones();\n        this.refreshMovingAverages();\n        this.maybeRefreshAutoFibLiveSource();\n        this.refreshAutoFibonacci();\n        this.engine?.onCandlesChanged();",
            $workspace
        );
    }

    public function test_moving_average_module_computes_sma_and_ema_with_sources_and_validates_settings(): void
    {
        $moduleUrl = 'file:///'.str_replace('\\', '/', resource_path('js/chart/indicators/moving-averages.js'));
        $script = <<<JS
import { computeMovingAverage, movingAverageLabel, normalizeMovingAveragesSettings } from '{$moduleUrl}';

const candles = [
    { time: 1, open: 1, high: 2, low: 0, close: 1 },
    { time: 2, open: 2, high: 3, low: 1, close: 2 },
    { time: 3, open: 3, high: 4, low: 2, close: 3 },
    { time: 4, open: 4, high: 10, low: 3, close: 10 },
    { time: 5, open: 5, high: 6, low: 4, close: 5 },
];

const defaults = normalizeMovingAveragesSettings(null);
const normalized = normalizeMovingAveragesSettings({
    enabled: true,
    items: [
        { id: 'bad" id', type: 'ema', period: 5000, source: 'hlc3', color: '#abc123', width: 99, style: 3, lastValue: false, priceLine: true },
        { id: 'second', type: 'nope', period: -4, source: 'median', color: 'red', width: 4, style: 9 },
    ],
});

console.log(JSON.stringify({
    defaultEnabled: defaults.enabled,
    defaultTypes: defaults.items.map((item) => item.type),
    sma: computeMovingAverage(candles, { type: 'sma', period: 3, source: 'close' }),
    ema: computeMovingAverage(candles, { type: 'ema', period: 3, source: 'close' }),
    hl2: computeMovingAverage(candles, { type: 'sma', period: 2, source: 'hl2' }),
    tooLong: computeMovingAverage(candles, { type: 'sma', period: 6, source: 'close' }),
    empty: computeMovingAverage([], { type: 'ema', period: 2, source: 'close' }),
    normalized,
    label: movingAverageLabel(normalized.items[0]),
}));
JS;
        $process = new Process(['node', '--input-type=module', '-e', $script]);
        $process->mustRun();
        $result = json_decode($process->getOutput(), true, 512, JSON_THROW_ON_ERROR);

        $this->assertFalse($result['defaultEnabled']);
        $this->assertSame(['sma', 'ema'], $result['defaultTypes']);

        $this->assertSame([
            ['time' => 3, 'value' => 2.0],
            ['time' => 4, 'value' => 5.0],
            ['time' => 5, 'value' => 6.0],
        ], $this->roundPoints($result['sma']));

        $this->assertSame([
            ['time' => 3, 'value' => 2.0],
            ['time' => 4, 'value' => 6.0],
            ['time' => 5, 'value' => 5.5],
        ], $this->roundPoints($result['ema']));

        $this->assertSame([
            ['time' => 2, 'value' => 1.5],
            ['time' => 3, 'value' => 2.5],
            ['time' => 4, 'value' => 4.75],
            ['time' => 5, 'value' => 5.75],
        ], $this->roundPoints($result['hl2']));

        $this->assertSame([], $result['tooLong']);
        $this->assertSame([], $result['empty']);

        $first = $result['normalized']['items'][0];
        $this->assertSame('badid', $first['id']);
        $this->assertSame('ema', $first['type']);
        $this->assertSame(1000, $first['period']);
        $this->assertSame('hlc3', $first['source']);
        $this->assertSame('#ABC123', $first['color']);
        $this->assertSame(2, $first['width']);
        $this->assertSame(3, $first['style']);
        $this->assertFalse($first['lastValue']);
        $this->assertTrue($first['priceLine']);

        $second = $result['normalized']['items'][1];
        $this->assertSame('second', $second['id']);
        $this->assertSame('sma', $second['type']);
        $this->assertSame(1, $second['period']);
        $this->assertSame('close', $second['source']);
        $this->assertSame('#F59E0B', $second['color']);
        $this->assertSame(4, $second['width']);
        $this->assertSame(0, $second['style']);
        $this->assertSame('EMA 1000 · HLC3', $result['label']);
    }

    private function roundPoints(array $points): array
    {
        return array_map(
            fn (array $point) => ['time' => $point['time'], 'value' => round((float) $point['value'], 6)],
            $points
        );
    }
}

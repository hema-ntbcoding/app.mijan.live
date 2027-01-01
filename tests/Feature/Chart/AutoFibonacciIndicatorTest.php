<?php

namespace Tests\Feature\Chart;

use Symfony\Component\Process\Process;
use Tests\TestCase;

class AutoFibonacciIndicatorTest extends TestCase
{
    public function test_auto_fibonacci_is_wired_into_toolbar_mobile_sheet_engine_and_chart_updates(): void
    {
        $blade = file_get_contents(resource_path('views/livewire/common/chart/chart-page.blade.php'));
        $css = file_get_contents(resource_path('css/chart.css'));
        $workspace = file_get_contents(resource_path('js/chart/workspace.js'));
        $engine = file_get_contents(resource_path('js/chart/drawings/engine.js'));

        foreach ([
            'data-chart-fib-toggle',
            'aria-controls="chart-auto-fib-popup"',
            'name="chart-auto-fib"',
            'data-chart-fib-enabled',
            'data-chart-fib-summary',
            'data-chart-fib-ohlc',
            'data-chart-fib-templates',
            'data-chart-fib-template-name',
            'data-chart-fib-save-template',
            'data-chart-fib-template-message',
            'data-chart-fib-source-timeframe',
            'data-chart-fib-lookback',
            'data-chart-fib-lookback-chip',
            'data-chart-fib-anchor-mode',
            'data-chart-fib-pair-wrap',
            'data-chart-fib-from-field',
            'data-chart-fib-to-field',
            'data-chart-fib-extend-mode',
            'data-chart-fib-extend-bars',
            'data-chart-fib-label-side',
            'data-chart-fib-swing-line',
            'data-chart-fib-swing-markers',
            'data-chart-fib-show-labels',
            'data-chart-fib-show-ratios',
            'data-chart-fib-show-prices',
            'data-chart-fib-levels-list',
            'data-chart-fib-add-level',
            'data-chart-fib-zones-list',
            'data-chart-fib-add-zone',
            'data-chart-fib-reset',
            'data-chart-indicators-open="fib"',
            'data-chart-indicator-state="fib"',
        ] as $needle) {
            $this->assertStringContainsString($needle, $blade);
        }

        foreach ([
            '.chart-fib-toggle.is-active',
            '.chart-fib-chip.is-active',
            '.chart-fib-row',
            '.chart-fib-switch',
            '.chart-fib-zone-label',
            '.chart-fib-template-message',
            '.chart-fib-ohlc-line',
            '.chart-fib-pair-wrap',
            '.chart-fib-pair-note',
            '.chart-fib-label-controls',
            '.chart-fib-label-master',
        ] as $needle) {
            $this->assertStringContainsString($needle, $css);
        }

        foreach ([
            "from './indicators/auto-fibonacci'",
            "const AUTO_FIB_STORAGE_KEY = 'mijan:chart:auto-fib';",
            "const AUTO_FIB_TEMPLATES_STORAGE_KEY = 'mijan:chart:auto-fib:templates';",
            "const AUTO_FIB_POPUP = 'chart-auto-fib';",
            'this.initAutoFibonacci();',
            'loadAutoFibSettings()',
            'openAutoFibPopup()',
            'addAutoFibLevel()',
            'removeAutoFibZone(id)',
            'applyAutoFibTemplateById(id)',
            'saveAutoFibTemplate()',
            'deleteAutoFibTemplate(id)',
            'resetAutoFibDefaults()',
            'refreshAutoFibonacci()',
            'function timeframeTokenSeconds(token)',
            'autoFibAllowedSourceTimeframes()',
            'autoFibSourceOption()',
            'loadAutoFibSourceCandles({ force = false } = {})',
            'handleAutoFibSourceContextChanged()',
            'maybeRefreshAutoFibLiveSource()',
            'maybeRefreshAutoFibSourceForReplay()',
            'nextAutoFibSourceRefreshAt(token)',
            'this.fibSourceMeta = {',
            'fetchReplay(this.replayUrl, {',
            'fetchCandles(this.dataUrl, {',
            'state.showRatioLabels !== false',
            'state.showPriceLabels !== false',
            'this.engine?.setAutoFibonacci(this.fibModel, this.fibState);',
            "const isAllowed = (feature) => (feature === 'volume' || feature === 'ma' || feature === 'fib' ? true : this.isFeatureAllowed(feature));",
            'const map = { volume: this.volumeToggleBtn, levels: this.levelsToggleBtn, fvg: this.fvgToggleBtn, blocks: this.blocksToggleBtn, ma: this.maToggleBtn, fib: this.fibToggleBtn };',
            'const targets = { levels: this.levelsToggleBtn, fvg: this.fvgToggleBtn, blocks: this.blocksToggleBtn, ma: this.maToggleBtn, fib: this.fibToggleBtn };',
        ] as $needle) {
            $this->assertStringContainsString($needle, $workspace);
        }

        $this->assertStringContainsString(
            "this.refreshMovingAverages();\n        this.refreshAutoFibonacci();\n        this.scheduleFutureTimelineRefresh();",
            $workspace
        );
        $this->assertGreaterThanOrEqual(
            2,
            substr_count($workspace, "this.refreshMovingAverages();\n            this.maybeRefreshAutoFibSourceForReplay();\n            this.refreshAutoFibonacci();\n            this.renderLastLegend();")
        );
        $this->assertStringContainsString(
            "this.refreshBlockZones();\n        this.refreshMovingAverages();\n        this.maybeRefreshAutoFibLiveSource();\n        this.refreshAutoFibonacci();\n        this.engine?.onCandlesChanged();",
            $workspace
        );
        $this->assertGreaterThanOrEqual(2, substr_count($workspace, 'this.handleAutoFibSourceContextChanged();'));

        foreach ([
            "import { paintAutoFibonacci } from '../indicators/auto-fibonacci';",
            'setAutoFibonacci(model = null, settings = null)',
            'this.autoFibModel = model;',
            'this.autoFibSettings = settings;',
            'this.autoFibModel = null;',
            'paintAutoFibonacci(ctx, this.autoFibModel, env, this.autoFibSettings);',
        ] as $needle) {
            $this->assertStringContainsString($needle, $engine);
        }
    }

    public function test_auto_fibonacci_uses_latest_closed_candles_and_supports_templates_and_customization(): void
    {
        $moduleUrl = 'file:///'.str_replace('\\', '/', resource_path('js/chart/indicators/auto-fibonacci.js'));
        $script = <<<JS
import {
    applyAutoFibTemplate,
    computeAutoFibonacci,
    extractAutoFibTemplateSettings,
    normalizeAutoFibSettings,
    normalizeCustomFibTemplates,
    paintAutoFibonacci,
    summarizeAutoFibonacci,
    AUTO_FIB_BUILTIN_TEMPLATES,
} from '{$moduleUrl}';

const candles = [
    { time: 1, open: 10, high: 12, low: 8, close: 11, is_final: true },
    { time: 2, open: 11, high: 16, low: 9, close: 15, is_final: true },
    { time: 3, open: 15, high: 18, low: 13, close: 14, is_final: true },
    { time: 4, open: 14, high: 30, low: 2, close: 29, is_final: false },
];

const defaults = normalizeAutoFibSettings(null);
const oneClosed = computeAutoFibonacci(candles, { enabled: true, lookback: 1 });
const three = computeAutoFibonacci(candles, { enabled: true, lookback: 3 });
const openClose = computeAutoFibonacci(candles, { enabled: true, lookback: 3, anchorMode: 'manual', fromField: 'open', toField: 'close' });
const highLow = computeAutoFibonacci(candles, { enabled: true, lookback: 3, anchorMode: 'manual', fromField: 'high', toField: 'low' });
const sameField = computeAutoFibonacci(candles, { enabled: true, lookback: 3, anchorMode: 'manual', fromField: 'open', toField: 'open' });
const dojiCandles = [{ time: 1, open: 5, high: 8, low: 2, close: 5, is_final: true }];
const dojiNoRange = computeAutoFibonacci(dojiCandles, { enabled: true, lookback: 1, anchorMode: 'manual', fromField: 'open', toField: 'close' });
const golden = applyAutoFibTemplate(defaults, 'golden');
const goldenModel = computeAutoFibonacci(candles, { ...golden, lookback: 3 });
const ote = applyAutoFibTemplate(defaults, 'ote');
const sourceTemplate = extractAutoFibTemplateSettings({
    ...golden,
    sourceTimeframe: '15m',
    lookback: 5,
    anchorMode: 'manual',
    fromField: 'high',
    toField: 'close',
    showLabels: true,
    showRatioLabels: false,
    showPriceLabels: true,
});
const customList = normalizeCustomFibTemplates([{ id: 'custom-demo', name: ' My Golden 5 ', settings: sourceTemplate }]);
const customApplied = applyAutoFibTemplate(defaults, 'custom-demo', customList);
const resetToClassic = applyAutoFibTemplate(customApplied, 'classic');
const invalidSource = normalizeAutoFibSettings({ sourceTimeframe: 'bogus' });
const badSourceToken = normalizeAutoFibSettings({ sourceTimeframe: '15x' });
const cleaned = normalizeAutoFibSettings({
    enabled: true,
    sourceTimeframe: ' 15m ',
    lookback: 9999,
    anchorMode: 'weird',
    fromField: 'median',
    toField: 'close',
    showLabels: false,
    showRatioLabels: false,
    showPriceLabels: false,
    extendMode: 'weird',
    extendBars: 0,
    labelSide: 'top',
    levels: [{ id: 'bad" id', ratio: 9, label: '', color: 'red', width: 9, style: 9 }],
    zones: [{ id: 'z', from: 0.7, to: 0.6, label: ' ', color: '#abc123', opacity: 99, showLabel: false }],
});
const levelPrices = (model) => Object.fromEntries(model.levels.map((level) => [String(level.ratio), level.price]));

const makeCtx = () => {
    const ctx = new Proxy({ texts: [] }, {
        get(target, prop) {
            if (prop === 'measureText') {
                return (text) => ({ width: String(text).length * 6 });
            }
            if (prop === 'fillText') {
                return (text) => { target.texts.push(String(text)); };
            }
            if (prop in target) {
                return target[prop];
            }
            return () => {};
        },
        set(target, prop, value) {
            target[prop] = value;
            return true;
        },
    });
    return ctx;
};
const env = {
    mapper: { timeToX: (time) => 10 + (time - 1) * 30, priceToY: (price) => 320 - (price - 8) * 10 },
    paneWidth: 420,
    paneHeight: 420,
    digits: 2,
    insetLeft: 0,
    dark: false,
};
const baseLabelSettings = normalizeAutoFibSettings({ enabled: true, lookback: 3, showSwingLine: false, showSwingMarkers: false });
const classicLabelModel = computeAutoFibonacci(candles, baseLabelSettings);
const withLabels = (overrides = {}) => normalizeAutoFibSettings({ ...baseLabelSettings, ...overrides });
const paintLabels = (settings, model = classicLabelModel) => {
    const ctx = makeCtx();
    paintAutoFibonacci(ctx, model, env, settings);
    return ctx.texts;
};
const customLevels = normalizeAutoFibSettings(null).levels.map((level) => ({ ...level }));
customLevels.find((level) => level.ratio === 0.618).showRatio = false;
customLevels.find((level) => level.ratio === 0.5).showRatio = false;
customLevels.find((level) => level.ratio === 0.5).showPrice = false;
const perLevelSettings = withLabels({ levels: customLevels });
const perLevelModel = computeAutoFibonacci(candles, perLevelSettings);
const goldenLabelSettings = normalizeAutoFibSettings({
    ...golden,
    enabled: true,
    lookback: 3,
    showSwingLine: false,
    showSwingMarkers: false,
    showLabels: false,
});
const goldenLabelModel = computeAutoFibonacci(candles, goldenLabelSettings);

console.log(JSON.stringify({
    defaults: {
        enabled: defaults.enabled,
        sourceTimeframe: defaults.sourceTimeframe,
        lookback: defaults.lookback,
        anchorMode: defaults.anchorMode,
        fromField: defaults.fromField,
        toField: defaults.toField,
        showLabels: defaults.showLabels,
        showRatioLabels: defaults.showRatioLabels,
        showPriceLabels: defaults.showPriceLabels,
        active: defaults.activeTemplateId,
        levels: defaults.levels.length,
        zones: defaults.zones.length,
    },
    oneClosed: {
        valid: oneClosed.valid,
        used: oneClosed.actualLookback,
        excluded: oneClosed.excludedForming,
        open: oneClosed.open,
        high: oneClosed.high,
        low: oneClosed.low,
        close: oneClosed.close,
        fromField: oneClosed.fromField,
        toField: oneClosed.toField,
        direction: oneClosed.direction,
        lastTime: oneClosed.endTime,
        prices: levelPrices(oneClosed),
    },
    three: {
        used: three.actualLookback,
        open: three.open,
        high: three.high,
        low: three.low,
        close: three.close,
        range: three.range,
        fromField: three.fromField,
        toField: three.toField,
        direction: three.direction,
        firstTime: three.startTime,
        lastTime: three.endTime,
        prices: levelPrices(three),
        points: {
            open: [three.points.open.time, three.points.open.price],
            high: [three.points.high.time, three.points.high.price],
            low: [three.points.low.time, three.points.low.price],
            close: [three.points.close.time, three.points.close.price],
        },
    },
    openClose: {
        valid: openClose.valid,
        fromField: openClose.fromField,
        toField: openClose.toField,
        fromPrice: openClose.fromPrice,
        toPrice: openClose.toPrice,
        direction: openClose.direction,
        openTime: openClose.points.open.time,
        closeTime: openClose.points.close.time,
        prices: levelPrices(openClose),
    },
    highLow: {
        direction: highLow.direction,
        prices: levelPrices(highLow),
    },
    sameField: {
        valid: sameField.valid,
        reason: sameField.reason,
        used: sameField.actualLookback,
        open: sameField.open,
        high: sameField.high,
        low: sameField.low,
        close: sameField.close,
        fromField: sameField.fromField,
        toField: sameField.toField,
    },
    dojiNoRange: {
        valid: dojiNoRange.valid,
        reason: dojiNoRange.reason,
        used: dojiNoRange.actualLookback,
        open: dojiNoRange.open,
        high: dojiNoRange.high,
        low: dojiNoRange.low,
        close: dojiNoRange.close,
    },
    golden: {
        active: golden.activeTemplateId,
        enabled: golden.enabled,
        sourceTimeframe: golden.sourceTimeframe,
        anchorMode: golden.anchorMode,
        fromField: golden.fromField,
        toField: golden.toField,
        lookback: golden.lookback,
        levels: golden.levels.length,
        w618: golden.levels.find((level) => level.ratio === 0.618)?.width,
        showRatioLabels: golden.showRatioLabels,
        showPriceLabels: golden.showPriceLabels,
        zones: golden.zones.map((zone) => ({ label: zone.label, from: zone.from, to: zone.to, color: zone.color })),
        modelZones: goldenModel.zones.map((zone) => ({ top: Number(zone.top.toFixed(3)), bottom: Number(zone.bottom.toFixed(3)) })),
    },
    ote: { levels: ote.levels.map((level) => level.ratio), zone: ote.zones[0]?.label },
    builtinIds: AUTO_FIB_BUILTIN_TEMPLATES.map((template) => template.id),
    customList: customList.map((template) => ({
        id: template.id,
        name: template.name,
        lookback: template.settings.lookback,
        sourceTimeframe: template.settings.sourceTimeframe,
        anchorMode: template.settings.anchorMode,
        fromField: template.settings.fromField,
        toField: template.settings.toField,
        showRatioLabels: template.settings.showRatioLabels,
        showPriceLabels: template.settings.showPriceLabels,
    })),
    customApplied: {
        active: customApplied.activeTemplateId,
        enabled: customApplied.enabled,
        lookback: customApplied.lookback,
        sourceTimeframe: customApplied.sourceTimeframe,
        anchorMode: customApplied.anchorMode,
        fromField: customApplied.fromField,
        toField: customApplied.toField,
        showRatioLabels: customApplied.showRatioLabels,
        showPriceLabels: customApplied.showPriceLabels,
        zone: customApplied.zones[0]?.label,
    },
    resetToClassic: {
        active: resetToClassic.activeTemplateId,
        enabled: resetToClassic.enabled,
        lookback: resetToClassic.lookback,
        sourceTimeframe: resetToClassic.sourceTimeframe,
        anchorMode: resetToClassic.anchorMode,
        fromField: resetToClassic.fromField,
        toField: resetToClassic.toField,
        showRatioLabels: resetToClassic.showRatioLabels,
        showPriceLabels: resetToClassic.showPriceLabels,
        zone: resetToClassic.zones[0]?.label ?? null,
    },
    sourceFallbacks: [invalidSource.sourceTimeframe, badSourceToken.sourceTimeframe],
    cleaned: {
        sourceTimeframe: cleaned.sourceTimeframe,
        lookback: cleaned.lookback,
        anchorMode: cleaned.anchorMode,
        fromField: cleaned.fromField,
        toField: cleaned.toField,
        showLabels: cleaned.showLabels,
        showRatioLabels: cleaned.showRatioLabels,
        showPriceLabels: cleaned.showPriceLabels,
        extendMode: cleaned.extendMode,
        extendBars: cleaned.extendBars,
        labelSide: cleaned.labelSide,
        level: cleaned.levels[0],
        zone: cleaned.zones[0],
    },
    summaries: {
        one: summarizeAutoFibonacci(oneClosed, 3).label,
        three: summarizeAutoFibonacci(three, 3).label,
        openClose: summarizeAutoFibonacci(openClose, 3).label,
        sameField: summarizeAutoFibonacci(sameField, 3),
        doji: summarizeAutoFibonacci(dojiNoRange, 3).label,
    },
    labels: {
        all: paintLabels(withLabels()),
        off: paintLabels(withLabels({ showLabels: false })),
        ratioOff: paintLabels(withLabels({ showRatioLabels: false })),
        priceOff: paintLabels(withLabels({ showPriceLabels: false })),
        perLevel: paintLabels(perLevelSettings, perLevelModel),
        zoneOnly: paintLabels(goldenLabelSettings, goldenLabelModel),
    },
}));
JS;
        $scriptPath = sys_get_temp_dir().DIRECTORY_SEPARATOR.'mijan-fib-'.uniqid('', true).'.mjs';
        file_put_contents($scriptPath, $script);

        try {
            $process = new Process(['node', $scriptPath]);
            $process->mustRun();
        } finally {
            @unlink($scriptPath);
        }

        $result = json_decode($process->getOutput(), true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame([
            'enabled' => false,
            'sourceTimeframe' => 'chart',
            'lookback' => 1,
            'anchorMode' => 'auto',
            'fromField' => 'low',
            'toField' => 'high',
            'showLabels' => true,
            'showRatioLabels' => true,
            'showPriceLabels' => true,
            'active' => 'classic',
            'levels' => 7,
            'zones' => 0,
        ], $result['defaults']);

        $this->assertTrue($result['oneClosed']['valid']);
        $this->assertSame(1, $result['oneClosed']['used']);
        $this->assertTrue($result['oneClosed']['excluded']);
        $this->assertSame(15, $result['oneClosed']['open']);
        $this->assertSame(18, $result['oneClosed']['high']);
        $this->assertSame(13, $result['oneClosed']['low']);
        $this->assertSame(14, $result['oneClosed']['close']);
        $this->assertSame('high', $result['oneClosed']['fromField']);
        $this->assertSame('low', $result['oneClosed']['toField']);
        $this->assertSame('bearish', $result['oneClosed']['direction']);
        $this->assertSame(3, $result['oneClosed']['lastTime']);
        $this->assertEqualsWithDelta(13.0, $result['oneClosed']['prices']['0'], 0.0001);
        $this->assertEqualsWithDelta(18.0, $result['oneClosed']['prices']['1'], 0.0001);
        $this->assertEqualsWithDelta(16.09, $result['oneClosed']['prices']['0.618'], 0.0001);

        $this->assertSame(3, $result['three']['used']);
        $this->assertSame(10, $result['three']['open']);
        $this->assertSame(18, $result['three']['high']);
        $this->assertSame(8, $result['three']['low']);
        $this->assertSame(14, $result['three']['close']);
        $this->assertSame(10, $result['three']['range']);
        $this->assertSame('low', $result['three']['fromField']);
        $this->assertSame('high', $result['three']['toField']);
        $this->assertSame('bullish', $result['three']['direction']);
        $this->assertSame(1, $result['three']['firstTime']);
        $this->assertSame(3, $result['three']['lastTime']);
        $this->assertEqualsWithDelta(18.0, $result['three']['prices']['0'], 0.0001);
        $this->assertEqualsWithDelta(8.0, $result['three']['prices']['1'], 0.0001);
        $this->assertEqualsWithDelta(11.82, $result['three']['prices']['0.618'], 0.0001);
        $this->assertSame(['open' => [1, 10], 'high' => [3, 18], 'low' => [1, 8], 'close' => [3, 14]], $result['three']['points']);

        $this->assertTrue($result['openClose']['valid']);
        $this->assertSame('open', $result['openClose']['fromField']);
        $this->assertSame('close', $result['openClose']['toField']);
        $this->assertEqualsWithDelta(10.0, $result['openClose']['fromPrice'], 0.0001);
        $this->assertEqualsWithDelta(14.0, $result['openClose']['toPrice'], 0.0001);
        $this->assertSame('bullish', $result['openClose']['direction']);
        $this->assertSame(1, $result['openClose']['openTime']);
        $this->assertSame(3, $result['openClose']['closeTime']);
        $this->assertEqualsWithDelta(14.0, $result['openClose']['prices']['0'], 0.0001);
        $this->assertEqualsWithDelta(10.0, $result['openClose']['prices']['1'], 0.0001);
        $this->assertEqualsWithDelta(11.528, $result['openClose']['prices']['0.618'], 0.0001);

        $this->assertSame('bearish', $result['highLow']['direction']);
        $this->assertEqualsWithDelta(8.0, $result['highLow']['prices']['0'], 0.0001);
        $this->assertEqualsWithDelta(18.0, $result['highLow']['prices']['1'], 0.0001);
        $this->assertEqualsWithDelta(14.18, $result['highLow']['prices']['0.618'], 0.0001);

        $this->assertSame([
            'valid' => false,
            'reason' => 'same-field',
            'used' => 3,
            'open' => 10,
            'high' => 18,
            'low' => 8,
            'close' => 14,
            'fromField' => 'open',
            'toField' => 'open',
        ], $result['sameField']);

        $this->assertSame([
            'valid' => false,
            'reason' => 'no-range',
            'used' => 1,
            'open' => 5,
            'high' => 8,
            'low' => 2,
            'close' => 5,
        ], $result['dojiNoRange']);

        $this->assertSame('golden', $result['golden']['active']);
        $this->assertTrue($result['golden']['enabled']);
        $this->assertSame('chart', $result['golden']['sourceTimeframe']);
        $this->assertSame('auto', $result['golden']['anchorMode']);
        $this->assertSame('low', $result['golden']['fromField']);
        $this->assertSame('high', $result['golden']['toField']);
        $this->assertSame(1, $result['golden']['lookback']);
        $this->assertSame(7, $result['golden']['levels']);
        $this->assertSame(2, $result['golden']['w618']);
        $this->assertTrue($result['golden']['showRatioLabels']);
        $this->assertTrue($result['golden']['showPriceLabels']);
        $this->assertSame([['label' => 'Golden Zone', 'from' => 0.618, 'to' => 0.786, 'color' => '#F59E0B']], $result['golden']['zones']);
        $this->assertCount(1, $result['golden']['modelZones']);
        $this->assertEqualsWithDelta(11.82, $result['golden']['modelZones'][0]['top'], 0.0001);
        $this->assertEqualsWithDelta(10.14, $result['golden']['modelZones'][0]['bottom'], 0.0001);
        $this->assertSame([0, 0.236, 0.382, 0.5, 0.618, 0.705, 0.786, 0.79, 1], $result['ote']['levels']);
        $this->assertSame('OTE Zone', $result['ote']['zone']);

        $this->assertSame(['classic', 'golden', 'ote', 'scalp', 'extensions', 'full'], $result['builtinIds']);
        $this->assertSame([[
            'id' => 'custom-demo',
            'name' => 'My Golden 5',
            'lookback' => 5,
            'sourceTimeframe' => '15m',
            'anchorMode' => 'manual',
            'fromField' => 'high',
            'toField' => 'close',
            'showRatioLabels' => false,
            'showPriceLabels' => true,
        ]], $result['customList']);
        $this->assertSame([
            'active' => 'custom-demo',
            'enabled' => true,
            'lookback' => 5,
            'sourceTimeframe' => '15m',
            'anchorMode' => 'manual',
            'fromField' => 'high',
            'toField' => 'close',
            'showRatioLabels' => false,
            'showPriceLabels' => true,
            'zone' => 'Golden Zone',
        ], $result['customApplied']);
        $this->assertSame([
            'active' => 'classic',
            'enabled' => true,
            'lookback' => 1,
            'sourceTimeframe' => 'chart',
            'anchorMode' => 'auto',
            'fromField' => 'low',
            'toField' => 'high',
            'showRatioLabels' => true,
            'showPriceLabels' => true,
            'zone' => null,
        ], $result['resetToClassic']);
        $this->assertSame(['chart', 'chart'], $result['sourceFallbacks']);

        $cleaned = $result['cleaned'];
        $this->assertSame('15m', $cleaned['sourceTimeframe']);
        $this->assertSame(500, $cleaned['lookback']);
        $this->assertSame('auto', $cleaned['anchorMode']);
        $this->assertSame('low', $cleaned['fromField']);
        $this->assertSame('close', $cleaned['toField']);
        $this->assertFalse($cleaned['showLabels']);
        $this->assertFalse($cleaned['showRatioLabels']);
        $this->assertFalse($cleaned['showPriceLabels']);
        $this->assertSame('chart', $cleaned['extendMode']);
        $this->assertSame(1, $cleaned['extendBars']);
        $this->assertSame('right', $cleaned['labelSide']);
        $this->assertSame('badid', $cleaned['level']['id']);
        $this->assertSame(5, $cleaned['level']['ratio']);
        $this->assertSame('5', $cleaned['level']['label']);
        $this->assertSame('#3B82F6', $cleaned['level']['color']);
        $this->assertSame(1, $cleaned['level']['width']);
        $this->assertSame(0, $cleaned['level']['style']);
        $this->assertTrue($cleaned['level']['showRatio']);
        $this->assertTrue($cleaned['level']['showPrice']);
        $this->assertSame(0.7, $cleaned['zone']['from']);
        $this->assertSame(0.6, $cleaned['zone']['to']);
        $this->assertSame('Zone', $cleaned['zone']['label']);
        $this->assertSame('#ABC123', $cleaned['zone']['color']);
        $this->assertSame(60, $cleaned['zone']['opacity']);
        $this->assertFalse($cleaned['zone']['showLabel']);

        $this->assertSame('Closed 1 candle · Auto · High → Low · H 18.000 / L 13.000', $result['summaries']['one']);
        $this->assertSame('Closed 3 candles · Auto · Low → High · H 18.000 / L 8.000', $result['summaries']['three']);
        $this->assertSame('Closed 3 candles · Open → Close · H 18.000 / L 8.000', $result['summaries']['openClose']);
        $this->assertSame('From aur To same OHLC field — alag fields choose karein', $result['summaries']['sameField']['label']);
        $this->assertFalse($result['summaries']['sameField']['valid']);
        $this->assertSame('Combined OHLC range zero — alag From / To choose karein', $result['summaries']['doji']);

        $labels = $result['labels'];
        $this->assertCount(7, $labels['all']);
        $this->assertContains('0 · 18.00', $labels['all']);
        $this->assertContains('0.618 · 11.82', $labels['all']);
        $this->assertSame([], $labels['off']);
        $this->assertCount(7, $labels['ratioOff']);
        $this->assertContains('11.82', $labels['ratioOff']);
        $this->assertNotContains('0.618', $labels['ratioOff']);
        $this->assertCount(7, $labels['priceOff']);
        $this->assertContains('0.618', $labels['priceOff']);
        $this->assertNotContains('11.82', $labels['priceOff']);
        $this->assertCount(6, $labels['perLevel']);
        $this->assertContains('11.82', $labels['perLevel']);
        $this->assertNotContains('0.618', $labels['perLevel']);
        $this->assertNotContains('13.00', $labels['perLevel']);
        $this->assertSame(['Golden Zone'], $labels['zoneOnly']);
    }
}

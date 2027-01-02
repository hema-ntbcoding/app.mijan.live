<?php

namespace Tests\Feature\Chart;

use App\Livewire\Common\Chart\ChartPage;
use App\Models\User;
use App\Services\Chart\ChartDataService;
use Database\Seeders\MarketDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ChartPageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(MarketDataSeeder::class);
    }

    public function test_guests_are_redirected_to_login_from_chart_pages(): void
    {
        $this->get('/trader/chart')->assertRedirect(route('auth.login'));
        $this->get('/admin/chart')->assertRedirect(route('auth.login'));
    }

    public function test_theme_toggle_icons_are_css_driven_and_never_blank_after_refresh(): void
    {
        $trader = User::factory()->create(['role' => 'trader']);
        $response = $this->actingAs($trader)->get('/trader/chart');

        $response->assertOk()
            ->assertSee('theme-toggle__icon--light', false)
            ->assertSee('theme-toggle__icon--dark', false)
            ->assertSee('theme-toggle__icon--system', false)
            ->assertDontSee('x-show="$store.theme.mode', false);

        $css = file_get_contents(resource_path('css/app.css'));

        $this->assertStringContainsString('.theme-toggle__icon {', $css);
        $this->assertStringContainsString('html[data-theme="light"] .theme-toggle__icon--light', $css);
        $this->assertStringContainsString('html[data-theme="dark"] .theme-toggle__icon--dark', $css);
        $this->assertStringContainsString('html:not([data-theme="light"]):not([data-theme="dark"]) .theme-toggle__icon--system', $css);
    }

    public function test_minimized_drawing_dock_state_is_applied_before_first_paint(): void
    {
        $trader = User::factory()->create(['role' => 'trader']);
        $response = $this->actingAs($trader)->get('/trader/chart');

        $response->assertOk()
            ->assertSee('restoreDrawDockState', false)
            ->assertSee('mijan:chart:draw-dock', false)
            ->assertSee('data-draw-dock-collapsed', false);

        $css = file_get_contents(resource_path('css/chart.css'));
        $this->assertStringContainsString('html[data-draw-dock-collapsed] .chart-draw-dock', $css);
        $this->assertStringContainsString("bottom: 2.25rem;\n    --tw-translate-x: 0px;\n    --tw-translate-y: 0px;", str_replace("\r\n", "\n", $css));
        $this->assertStringContainsString('html[data-draw-dock-collapsed] .chart-dock-scroll', $css);
        $this->assertStringContainsString('html[data-draw-dock-collapsed] [data-chart-dock-collapse-icon]', $css);
        $this->assertStringContainsString('html[data-draw-dock-collapsed] [data-chart-dock-expand-icon]', $css);

        $js = file_get_contents(resource_path('js/chart/workspace.js'));
        $this->assertStringContainsString("toggleAttribute('data-draw-dock-collapsed', !open)", $js);
    }

    public function test_desktop_drawing_dock_is_fixed_full_height_while_mobile_keeps_minimize(): void
    {
        $css = str_replace("\r\n", "\n", file_get_contents(resource_path('css/chart.css')));
        $this->assertStringContainsString('@media (min-width: 901px)', $css);
        $this->assertStringContainsString('html[data-draw-dock-collapsed] .chart-workspace .chart-draw-dock', $css);
        $this->assertStringContainsString("height: 100%;\n        max-height: none;\n        transform: none !important;", $css);
        $this->assertStringContainsString('width: 50px;', $css);
        $this->assertStringContainsString(".chart-tool-btn {\n    display: inline-flex;\n    align-items: center;\n    justify-content: center;\n    gap: 0.25rem;\n    flex-shrink: 0;\n    height: 2rem;\n    width: 2rem;", $css);
        $this->assertStringContainsString(".chart-tool-btn svg {\n    width: 1.125rem;\n    height: 1.125rem;", $css);
        $this->assertStringContainsString(".chart-draw-dock .chart-tool-btn svg {\n        width: 1.25rem;\n        height: 1.25rem;", $css);
        $this->assertStringContainsString(".chart-workspace .chart-draw-dock .chart-dock-toggle {\n        display: none !important;", $css);

        $js = file_get_contents(resource_path('js/chart/workspace.js'));
        $this->assertStringContainsString('handleDrawDockViewportChange(compact)', $js);
        $this->assertStringContainsString("this.drawDockCompactQuery?.addEventListener?.('change', this.onDrawDockViewportChange);", $js);
        $this->assertStringContainsString("if (!this.drawDockCompact) {\n            this.drawDockOpen = true;\n            this.applyDrawDock();", $js);

        $engine = file_get_contents(resource_path('views/layouts/engine.blade.php'));
        $this->assertStringContainsString("compact && (saved === '0' || saved === null)", $engine);
    }

    public function test_replay_availability_status_and_non_time_switch_are_wired(): void
    {
        $workspace = file_get_contents(resource_path('js/chart/workspace.js'));
        $api = file_get_contents(resource_path('js/chart/api.js'));

        $this->assertStringContainsString('fetchReplayAvailability', $api);
        $this->assertStringContainsString('replayAvailabilityUrl', $workspace);
        $this->assertStringContainsString('replayMissingDataMessage(availability)', $workspace);
        $this->assertStringContainsString('data-chart-replay-use-nearest', $workspace);
        $this->assertStringContainsString('isSecondsReplayMode()', $workspace);
        $this->assertStringContainsString('replayBaseStep()', $workspace);
        $this->assertStringContainsString('timeframe: micro ? null : this.timeframe', $workspace);
        $this->assertStringContainsString('Seconds replay · stored 1s candles se banta hai', $workspace);
        $this->assertStringContainsString('liveConfig.poll_ms', $workspace);
        $this->assertStringContainsString('liveConfig.seconds_poll_ms', $workspace);
        $this->assertStringContainsString('liveConfig.micro_poll_ms', $workspace);
        $this->assertStringContainsString('micro_live_limit', $workspace);
    }

    public function test_time_axis_projects_future_buckets_beyond_the_latest_candle(): void
    {
        $workspace = file_get_contents(resource_path('js/chart/workspace.js'));

        $this->assertStringContainsString('LineSeries', $workspace);
        $this->assertStringContainsString('this.futureTimeSeries = this.chart.addSeries(LineSeries', $workspace);
        $this->assertStringContainsString('scheduleFutureTimelineRefresh()', $workspace);
        $this->assertStringContainsString('futureTimelinePoints(count)', $workspace);
        $this->assertStringContainsString('this.timeframeCloseAt(anchor)', $workspace);
        $this->assertStringContainsString('this.scheduleFutureTimelineRefresh();', $workspace);
        $this->assertStringContainsString('this.futureTimeSeries.setData(points)', $workspace);
    }

    public function test_chart_selection_is_persisted_across_page_refresh(): void
    {
        $workspace = file_get_contents(resource_path('js/chart/workspace.js'));

        $this->assertStringContainsString("SELECTION_STORAGE_KEY = 'mijan:chart:selection'", $workspace);
        $this->assertStringContainsString('this.restoreChartSelection();', $workspace);
        $this->assertStringContainsString('this.persistChartSelection();', $workspace);
        $this->assertStringContainsString('this.timeframePicker.resolveToken(saved.timeframe.trim())', $workspace);
        $this->assertStringContainsString("String(saved.instrument || '') === String(this.instrument || '')", $workspace);
        $this->assertStringContainsString('this.rangeSelectionFallbackTried = true;', $workspace);
    }

    public function test_selected_instrument_is_restored_after_page_refresh(): void
    {
        $workspace = file_get_contents(resource_path('js/chart/workspace.js'));
        $api = file_get_contents(resource_path('js/chart/api.js'));

        $this->assertStringContainsString('this.restoreChartInstrument();', $workspace);
        $this->assertStringContainsString('restoreChartInstrument() {', $workspace);
        $this->assertStringContainsString('instrument_meta: meta,', $workspace);
        $this->assertStringContainsString('this.instrumentRestoredFromStorage = true;', $workspace);
        $this->assertStringContainsString('this.instrumentFallbackTried = true;', $workspace);
        $this->assertStringContainsString('error?.status === 422', $workspace);
        $this->assertStringContainsString('this.instrument = this.config.default_instrument;', $workspace);
        $this->assertStringContainsString('error.status = response.status;', $api);
    }

    public function test_auto_mode_gap_is_maintained_two_way_without_false_scroll_back(): void
    {
        $workspace = file_get_contents(resource_path('js/chart/workspace.js'));

        $this->assertStringContainsString('this.followRightBars = DEFAULT_RIGHT_BARS;', $workspace);
        $this->assertStringContainsString('this.followGuardDepth = 0;', $workspace);
        $this->assertStringContainsString('applyFollowRange(range) {', $workspace);
        $this->assertStringContainsString('withFollowGuard(callback) {', $workspace);
        $this->assertStringContainsString('Math.abs(rightBlank - required) < 0.05', $workspace);
        $this->assertStringContainsString('this.followRightBars = required;', $workspace);
        $this->assertStringContainsString('const required = Math.min(this.requiredRightBars(range), anchored);', $workspace);
        $this->assertStringContainsString('if (this.followGuardDepth === 0) {', $workspace);
    }

    public function test_chart_timezone_uses_exchange_metadata_and_profile_preference(): void
    {
        $trader = User::factory()->create(['role' => 'trader', 'timezone' => 'auto']);

        $fyersId = DB::table('data_sources')->insertGetId([
            'code' => 'fyers',
            'name' => 'Fyers',
            'type' => 'broker',
            'description' => 'Fyers API v3',
            'is_active' => 1,
            'config' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('symbols')->insert([
            'data_source_id' => $fyersId,
            'code' => 'NSE:TEST-EQ',
            'provider_symbol' => 'NSE:TEST-EQ',
            'name' => 'Test Equity',
            'market_type' => 'equity',
            'digits' => 2,
            'point' => 0.01,
            'tick_size' => 0.01,
            'contract_size' => 1,
            'trading_sessions' => null,
            'is_active' => 1,
            'sort_order' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $service = app(ChartDataService::class);
        $config = $service->chartConfig($trader);
        $symbols = collect($config['symbols'])->keyBy('code');

        $this->assertSame('auto', $config['timezone']['profile']);
        $this->assertContains('UTC', $config['timezones']);
        $this->assertContains('Asia/Kolkata', $config['timezones']);
        $this->assertContains('Asia/Bahrain', $config['timezones']);
        $this->assertNotContains('auto', $config['timezones']);
        $this->assertSame('UTC', $symbols['XAUUSD']['exchange_timezone']);
        $this->assertSame('Europe/Athens', $symbols['XAUUSD']['timezone']);
        $this->assertSame('UTC', $symbols['BTCUSDT']['exchange_timezone']);
        $this->assertSame('Asia/Kolkata', $symbols['NSE:TEST-EQ']['exchange_timezone']);
        $this->assertSame('UTC', $symbols['NSE:TEST-EQ']['timezone']);

        $trader->forceFill(['timezone' => 'Asia/Kolkata'])->save();
        $this->assertSame('Asia/Kolkata', $service->chartConfig($trader->fresh())['timezone']['profile']);

        $this->actingAs($trader)
            ->postJson('/chart/data/timezone', ['timezone' => 'Asia/Bahrain'])
            ->assertOk()
            ->assertJson(['ok' => true, 'timezone' => 'Asia/Bahrain']);
        $this->assertDatabaseHas('users', ['id' => $trader->id, 'timezone' => 'Asia/Bahrain']);

        $this->actingAs($trader)
            ->postJson('/chart/data/timezone', ['timezone' => 'auto'])
            ->assertOk()
            ->assertJson(['timezone' => 'auto']);
        $this->assertDatabaseHas('users', ['id' => $trader->id, 'timezone' => 'auto']);

        $this->actingAs($trader)
            ->postJson('/chart/data/timezone', ['timezone' => 'Mars/Olympus'])
            ->assertStatus(422);
        $this->assertDatabaseHas('users', ['id' => $trader->id, 'timezone' => 'auto']);
    }

    public function test_chart_timezone_formatter_converts_intraday_and_keeps_daily_calendar_dates(): void
    {
        $workspace = file_get_contents(resource_path('js/chart/workspace.js'));
        $timezone = file_get_contents(resource_path('js/chart/timezone.js'));
        $api = file_get_contents(resource_path('js/chart/api.js'));
        $blade = file_get_contents(resource_path('views/livewire/common/chart/chart-page.blade.php'));
        $engine = file_get_contents(resource_path('js/chart/drawings/engine.js'));
        $painter = file_get_contents(resource_path('js/chart/drawings/painter.js'));

        $this->assertStringContainsString('export class ChartTimezone', $timezone);
        $this->assertStringContainsString('tickMarkFormatter: (time, tickMarkType, locale) => this.timezone.formatTickMark(time, tickMarkType, locale)', $workspace);
        $this->assertStringContainsString('timeFormatter: (time) => this.timezone.formatCrosshair(time)', $workspace);
        $this->assertStringContainsString('this.timezone.setInstrument(this.instrumentMeta);', $workspace);
        $this->assertStringContainsString('async applyTimezoneChoice(value) {', $workspace);
        $this->assertStringContainsString('updateProfileTimezone(this.timezoneUrl, nextProfile)', $workspace);
        $this->assertStringContainsString('exchange_timezone', $timezone);
        $this->assertStringContainsString('bucketZone()', $timezone);
        $this->assertStringContainsString('this.intraday ? this.displayZone() : this.bucketZone()', $timezone);
        $this->assertStringContainsString('parseDateTimeLocalToMs(value)', $workspace);
        $this->assertStringContainsString('export function updateProfileTimezone', $api);
        $this->assertStringContainsString('data-chart-timezone-picker', $blade);
        $this->assertStringContainsString('data-chart-replay-tz-label', $blade);
        $this->assertStringContainsString('formatDrawingTime: (time) => this.timezone.formatDrawingTime(time, this.timeframeMinutes())', $workspace);
        $this->assertStringContainsString('formatPinDateTime', $engine);
        $this->assertStringContainsString('env.pinDateTime(point.time, showDate, showTime)', $painter);
    }

    public function test_custom_ticks_and_range_size_builders_are_wired(): void
    {
        $picker = file_get_contents(resource_path('js/chart/timeframe-picker.js'));
        $workspace = file_get_contents(resource_path('js/chart/workspace.js'));

        $this->assertStringContainsString('TICKS_STORAGE_KEY', $picker);
        $this->assertStringContainsString('RANGE_STORAGE_KEY', $picker);
        $this->assertStringContainsString('applyCustomTicks()', $picker);
        $this->assertStringContainsString('applyCustomRange()', $picker);
        $this->assertStringContainsString('rangeLimits()', $picker);
        $this->assertStringContainsString('renderSavedTicks()', $picker);
        $this->assertStringContainsString('renderSavedRange()', $picker);
        $this->assertStringContainsString('instrument: this.instrument', $workspace);
    }

    public function test_drawing_labels_stay_anchored_to_their_drawing_instead_of_pane_edges(): void
    {
        $painter = file_get_contents(resource_path('js/chart/drawings/painter.js'));

        $this->assertStringNotContainsString('paneWidth - width - 2', $painter);
        $this->assertStringNotContainsString('paneWidth - w - 2', $painter);
        $this->assertStringNotContainsString('env.paneWidth - width - 2', $painter);
        $this->assertStringNotContainsString('paneHeight - h - 2', $painter);
        $this->assertStringNotContainsString('paneHeight - chipHeight - 2', $painter);
        $this->assertStringContainsString('chipTop = top - chipHeight - 6;', $painter);
        $this->assertStringContainsString('const left = boxLeft + 6;', $painter);
        $this->assertStringContainsString('const left = point.x + 12;', $painter);
        $this->assertStringContainsString('const left = x - width / 2;', $painter);
    }

    public function test_price_range_tool_settings_are_wired(): void
    {
        $workspace = file_get_contents(resource_path('js/chart/workspace.js'));
        $tools = file_get_contents(resource_path('js/chart/drawings/tools.js'));
        $painter = file_get_contents(resource_path('js/chart/drawings/painter.js'));
        $blade = file_get_contents(resource_path('views/livewire/common/chart/chart-page.blade.php'));

        $this->assertStringContainsString('price_range: { color: true, width: true, fill: true, range: true }', $tools);
        $this->assertStringContainsString("if (tool === 'price_range')", $tools);
        $this->assertStringContainsString('syncRangeSection(drawing)', $workspace);
        $this->assertStringContainsString('data-chart-prop-range-auto-color', $workspace);
        $this->assertStringContainsString('data-chart-prop-range-label-position', $workspace);
        $this->assertStringContainsString('data-chart-prop-range-show-duration', $workspace);
        $this->assertStringContainsString("if (this.engine?.selected?.tool === 'price_range')", $workspace);
        $this->assertStringContainsString('settings.autoColor !== false', $painter);
        $this->assertStringContainsString('settings.showDiagonal !== false', $painter);
        $this->assertStringContainsString('measureChipLayout(ctx, content)', $painter);
        $this->assertStringContainsString('data-chart-prop-section="range"', $blade);
        $this->assertStringContainsString('data-chart-prop-range-auto-color', $blade);
        $this->assertStringContainsString('data-chart-prop-range-show-percent', $blade);
    }

    public function test_position_tool_qty_leverage_and_rr_shortcuts_are_wired(): void
    {
        $workspace = file_get_contents(resource_path('js/chart/workspace.js'));
        $position = file_get_contents(resource_path('js/chart/drawings/position.js'));
        $painter = file_get_contents(resource_path('js/chart/drawings/painter.js'));
        $engine = file_get_contents(resource_path('js/chart/drawings/engine.js'));
        $blade = file_get_contents(resource_path('views/livewire/common/chart/chart-page.blade.php'));
        $css = file_get_contents(resource_path('css/chart.css'));

        $this->assertStringContainsString('data-chart-prop-qty', $blade);
        $this->assertStringContainsString('data-chart-prop-price-per-qty', $blade);
        $this->assertStringContainsString('data-chart-prop-leverage', $blade);
        $this->assertStringContainsString('data-chart-prop-position-value', $blade);
        $this->assertStringContainsString('data-chart-prop-margin-value', $blade);
        $this->assertStringContainsString('data-chart-prop-rr-list', $blade);
        $this->assertStringContainsString('data-chart-prop-rr-input', $blade);
        $this->assertStringContainsString('data-chart-prop-rr-add', $blade);
        $this->assertStringContainsString('data-chart-prop-rr-error', $blade);
        $this->assertStringContainsString('data-chart-prop-rr-list', $workspace);
        $this->assertStringContainsString('POSITION_RR_STORAGE_KEY', $workspace);
        $this->assertStringContainsString('DEFAULT_POSITION_RR_SHORTCUTS = [1, 2, 3, 4]', $workspace);
        $this->assertStringContainsString('loadPositionRrShortcuts()', $workspace);
        $this->assertStringContainsString('renderPositionRrShortcuts(', $workspace);
        $this->assertStringContainsString('addRrShortcutFromInput()', $workspace);
        $this->assertStringContainsString('removeRrShortcut(', $workspace);
        $this->assertStringContainsString('commitPositionQty(input)', $workspace);
        $this->assertStringContainsString('commitPositionEntryPrice(input)', $workspace);
        $this->assertStringContainsString('commitPositionLeverage(input)', $workspace);
        $this->assertStringContainsString('applyPositionRR(ratio)', $workspace);
        $this->assertStringContainsString('positionValue', $position);
        $this->assertStringContainsString('margin', $position);
        $this->assertStringContainsString('rewardRoiPct', $position);
        $this->assertStringContainsString('formatLeverage', $position);
        $this->assertStringContainsString('formatLeverage', $painter);
        $this->assertStringContainsString('m.rewardRoiPct', $painter);
        $this->assertStringContainsString('patch.leverage = DEFAULT_POSITION_LEVERAGE', $engine);
        $this->assertStringContainsString('.chart-prop-rr-wrap', $css);
        $this->assertStringContainsString('.chart-prop-rr-remove', $css);
    }

    public function test_long_short_position_tool_defaults_are_qty_001_leverage_500_sl_2_price_tp_4_price(): void
    {
        $position = file_get_contents(resource_path('js/chart/drawings/position.js'));
        $tools = file_get_contents(resource_path('js/chart/drawings/tools.js'));
        $engine = file_get_contents(resource_path('js/chart/drawings/engine.js'));
        $workspace = file_get_contents(resource_path('js/chart/workspace.js'));

        $this->assertStringContainsString('DEFAULT_POSITION_QTY = 0.01', $position);
        $this->assertStringContainsString('DEFAULT_POSITION_LEVERAGE = 500', $position);
        $this->assertStringContainsString('DEFAULT_POSITION_STOP_POINTS = 2', $position);
        $this->assertStringContainsString('DEFAULT_POSITION_TARGET_POINTS = 4', $position);
        $this->assertStringContainsString("if (mode === 'points') {\n        return v;\n    }", $position);
        $this->assertStringContainsString("if (mode === 'points') {\n        return distance;\n    }", $position);
        $this->assertStringContainsString('qty: DEFAULT_POSITION_QTY, leverage: DEFAULT_POSITION_LEVERAGE, slMode: \'points\', tpMode: \'points\'', $tools);
        $this->assertStringContainsString('const risk = DEFAULT_POSITION_STOP_POINTS;', $engine);
        $this->assertStringContainsString('const reward = DEFAULT_POSITION_TARGET_POINTS;', $engine);
        $this->assertStringContainsString('entry.price - dir * risk', $engine);
        $this->assertStringContainsString('entry.price + dir * reward', $engine);
        $this->assertStringContainsString('patch.qty = DEFAULT_POSITION_QTY;', $engine);
        $this->assertStringContainsString('patch.leverage = DEFAULT_POSITION_LEVERAGE;', $engine);
        $this->assertStringContainsString('patch.slMode = \'points\';', $engine);
        $this->assertStringContainsString('patch.tpMode = \'points\';', $engine);
        $this->assertStringContainsString('valueFromDistance(m.risk, m.slMode, m.entryPrice, m.qty)', $workspace);
        $this->assertStringContainsString('distanceFromValue(input.value, mode, m.entryPrice, m.qty)', $workspace);
    }

    public function test_drawing_pointer_handling_ignores_price_and_time_axes(): void
    {
        $engine = file_get_contents(resource_path('js/chart/drawings/engine.js'));

        $this->assertStringContainsString('if (this.paneSize.width > 0 && this.paneSize.height > 0 && !this.isPanePoint(point))', $engine);
        $this->assertStringContainsString('never let drawings intercept their drag gestures', $engine);
        $this->assertStringContainsString('Thin price/time/trend lines stay draggable when they pass over or sit beside a filled shape.', $engine);
        $this->assertStringContainsString("tool === 'horizontal_line' || tool === 'vertical_line' || tool === 'trend_line'", $engine);
    }

    public function test_chart_fullscreen_respects_device_safe_areas(): void
    {
        $css = str_replace("\r\n", "\n", file_get_contents(resource_path('css/chart.css')));

        $this->assertStringContainsString(".chart-workspace:fullscreen {\n    width: 100vw;\n    height: 100vh;\n    height: 100dvh;", $css);
        $this->assertStringContainsString('.chart-workspace.is-expanded {', $css);
        $this->assertStringContainsString('padding-top: max(var(--safe-area-top, env(safe-area-inset-top, 0px)), var(--chart-cutout-top));', $css);
        $this->assertStringContainsString('padding-right: max(var(--safe-area-right, env(safe-area-inset-right, 0px)), var(--chart-cutout-right));', $css);
        $this->assertStringContainsString('padding-bottom: max(var(--safe-area-bottom, env(safe-area-inset-bottom, 0px)), var(--chart-cutout-bottom));', $css);
        $this->assertStringContainsString('padding-left: max(var(--safe-area-left, env(safe-area-inset-left, 0px)), var(--chart-cutout-left));', $css);
        $this->assertStringContainsString('@media (hover: none) and (pointer: coarse) {', $css);
        $this->assertStringContainsString('--chart-cutout-top: 32px;', $css);
        $this->assertStringContainsString('@media (hover: none) and (pointer: coarse) and (orientation: landscape) {', $css);
        $this->assertStringContainsString('--chart-cutout-left: 32px;', $css);
        $this->assertStringContainsString('--chart-cutout-right: 32px;', $css);
    }

    public function test_drawing_tool_switches_back_to_cursor_after_single_use(): void
    {
        $engine = str_replace("\r\n", "\n", file_get_contents(resource_path('js/chart/drawings/engine.js')));

        $this->assertStringContainsString("this.tool = CURSOR_TOOL;\n        this.host.setChartInteraction?.(true);\n\n        this.createDrawing(draft.tool, draft.points, draft.settings);", $engine);
        $this->assertStringContainsString("this.tool = CURSOR_TOOL;\n                this.host.setChartInteraction?.(true);\n                this.createDrawing(tool, points, defaultSettings(tool));", $engine);
        $this->assertStringContainsString("this.createDrawing('text', [editor.anchor], { text, color: defaultSettings('text').color });\n        this.tool = CURSOR_TOOL;", $engine);
    }

    public function test_millisecond_replay_support_is_wired_for_ticks_and_range(): void
    {
        $workspace = file_get_contents(resource_path('js/chart/workspace.js'));
        $api = file_get_contents(resource_path('js/chart/api.js'));
        $blade = file_get_contents(resource_path('views/livewire/common/chart/chart-page.blade.php'));

        $this->assertStringContainsString('asOfMs', $api);
        $this->assertStringContainsString('candleType', $api);
        $this->assertStringContainsString('stepMicroReplay()', $workspace);
        $this->assertStringContainsString('isMicroReplayMode()', $workspace);
        $this->assertStringContainsString('formatReplayUtcMs(', $workspace);
        $this->assertStringContainsString('replayMsInput', $workspace);
        $this->assertStringContainsString('data-chart-replay-ms', $blade);
        $this->assertStringContainsString('data-chart-replay-badge-label', $blade);
        $this->assertStringNotContainsString('candles par replay nahi chalta', $workspace);
    }

    public function test_quote_pill_countdown_supports_time_tick_and_range_candles(): void
    {
        $quoteLayer = file_get_contents(resource_path('js/chart/quote-layer.js'));
        $workspace = file_get_contents(resource_path('js/chart/workspace.js'));

        $this->assertStringContainsString('countdownLabel(countdown)', $quoteLayer);
        $this->assertStringContainsString("mode === 'ticks'", $quoteLayer);
        $this->assertStringContainsString("mode === 'range'", $quoteLayer);
        $this->assertStringContainsString("mode: 'ticks', remaining, total", $workspace);
        $this->assertStringContainsString("mode: 'range', remaining, total, digits", $workspace);
        $this->assertStringNotContainsString('!this.liveEnabled || this.replayState?.active || this.isMicroCandleType()', $workspace);
    }

    public function test_replay_snapshot_enables_lazy_older_history_loading(): void
    {
        $js = file_get_contents(resource_path('js/chart/workspace.js'));

        $snapshotStart = strpos($js, 'async loadReplaySnapshot(');
        $snapshotEnd = strpos($js, 'playReplay()', $snapshotStart);
        $this->assertNotFalse($snapshotStart);
        $this->assertNotFalse($snapshotEnd);

        $snapshot = substr($js, $snapshotStart, $snapshotEnd - $snapshotStart);
        $this->assertStringContainsString('this.viewportReady = true;', $snapshot);
        $this->assertStringContainsString('this.maybePrefetchHistory();', $snapshot);

        $olderStart = strpos($js, 'async loadOlder()');
        $olderEnd = strpos($js, 'async loadNewer()', $olderStart);
        $this->assertNotFalse($olderStart);
        $this->assertNotFalse($olderEnd);

        $older = substr($js, $olderStart, $olderEnd - $olderStart);
        $this->assertStringContainsString('fetchReplay(this.replayUrl', $older);
        $this->assertStringContainsString('asOf: this.replayState.cursor', $older);
        $this->assertStringContainsString('before: oldest', $older);
    }

    public function test_replay_respects_free_mode_and_steps_without_pinning_to_right_edge(): void
    {
        $js = file_get_contents(resource_path('js/chart/workspace.js'));

        $startStart = strpos($js, 'async performReplayStart(');
        $startEnd = strpos($js, 'async controlReplayForAi(', $startStart);
        $this->assertNotFalse($startStart);
        $this->assertNotFalse($startEnd);
        $start = substr($js, $startStart, $startEnd - $startStart);
        $this->assertStringNotContainsString("setViewMode('auto')", $start);

        $stepStart = strpos($js, 'async stepReplay()');
        $stepEnd = strpos($js, 'startReplayUiTimer()', $stepStart);
        $this->assertNotFalse($stepStart);
        $this->assertNotFalse($stepEnd);
        $steps = substr($js, $stepStart, $stepEnd - $stepStart);
        $this->assertStringNotContainsString('this.focusRecent();', $steps);
        $this->assertSame(2, substr_count($steps, 'this.followReplayAppend(previousLength);'));

        $this->assertStringContainsString('if (!this.chart || !this.autoScroll || this.scrolledBack)', $js);
        $this->assertStringContainsString('const next = { from: range.from + added, to: range.to + added };', $js);
        $this->assertStringContainsString('this.fitFreePriceScaleToReplay();', $js);
        $this->assertStringContainsString('priceScale.applyOptions({ autoScale: false });', $js);
    }

    public function test_replay_widget_is_compact_fit_content_and_clears_bottom_overlays(): void
    {
        $css = str_replace("\r\n", "\n", file_get_contents(resource_path('css/chart.css')));
        $this->assertStringContainsString('bottom: calc(90px + env(safe-area-inset-bottom, 0px));', $css);
        $this->assertStringContainsString("height: fit-content;\n    min-height: 0;\n    max-height: none;", $css);
        $this->assertStringContainsString('width: min(280px, calc(100% - 20px));', $css);
        $this->assertStringContainsString('min-width: min(210px, calc(100% - 8px));', $css);
        $this->assertStringContainsString("justify-content: center;\n    gap: 0.45em;", $css);
        $this->assertStringContainsString("width: fit-content;\n    min-width: 0;", $css);

        $js = file_get_contents(resource_path('js/chart/workspace.js'));
        $this->assertStringContainsString('const REPLAY_WIDGET_BASE_WIDTH = 280;', $js);
        $this->assertStringContainsString('const REPLAY_WIDGET_MIN_WIDTH = 210;', $js);
        $this->assertStringContainsString('`${this.formatReplayDuration(remaining)} left`', $js);
        $this->assertStringContainsString('this.replayCountdownEl.textContent = \'End\';', $js);
        $this->assertStringContainsString('Math.round(defaultWidth * 0.75)', $js);
        $this->assertStringContainsString('clamp(width / REPLAY_WIDGET_BASE_WIDTH, 0.5, 1.5)', $js);
    }

    public function test_trader_can_open_the_chart_page_with_embedded_config(): void
    {
        $trader = User::factory()->create(['role' => 'trader']);

        $this->actingAs($trader)
            ->get('/trader/chart')
            ->assertOk()
            ->assertSeeLivewire(ChartPage::class)
            ->assertSee('data-chart-workspace', false)
            ->assertSee('data-chart-loading', false)
            ->assertSee('Loading chart', false)
            ->assertSee('data-reload-btn', false)
            ->assertSee('aria-label="Refresh — hold 3 seconds for hard reset"', false)
            ->assertSee('data-chart-quick-edit', false)
            ->assertSee('data-chart-quick-edit-properties', false)
            ->assertSee('data-chart-quick-edit-lock', false)
            ->assertSee('aria-label="Lock drawing position"', false)
            ->assertSee('data-chart-quick-edit-duplicate', false)
            ->assertSee('data-chart-quick-edit-delete', false)
            ->assertSee('aria-label="Edit drawing settings"', false)
            ->assertSee('aria-label="Duplicate drawing"', false)
            ->assertSee('aria-label="Delete drawing"', false)
            ->assertDontSee('data-chart-measure-hud', false)
            ->assertSee('data-chart-tool="pin_point"', false)
            ->assertSee('data-chart-prop-pin-price', false)
            ->assertSee('data-chart-prop-pin-date', false)
            ->assertSee('data-chart-prop-pin-time', false)
            ->assertSee('data-chart-prop-pin-position="top"', false)
            ->assertSee('data-chart-prop-pin-position="right"', false)
            ->assertSee('data-chart-prop-pin-position="bottom"', false)
            ->assertSee('data-chart-prop-pin-position="left"', false)
            ->assertSee('data-chart-prop-pin-color-custom', false)
            ->assertSee('data-chart-prop-pin-hline', false)
            ->assertSee('data-chart-prop-pin-vline', false)
            ->assertSee('data-chart-prop-pin-hcolor', false)
            ->assertSee('data-chart-prop-pin-vcolor', false)
            ->assertSee('data-chart-prop-extend-left', false)
            ->assertSee('data-chart-prop-extend-right', false)
            ->assertSee('data-chart-prop-show-price-labels', false)
            ->assertSee('data-chart-prop-line-text', false)
            ->assertSee('data-chart-prop-text-align="left"', false)
            ->assertSee('data-chart-prop-text-align="center"', false)
            ->assertSee('data-chart-prop-text-align="right"', false)
            ->assertSee('data-chart-canvas-settings', false)
            ->assertSee('data-chart-canvas-settings-toggle', false)
            ->assertDontSee('data-chart-range-tool-toggle', false)
            ->assertDontSee('aria-label="Range measure mode"', false)
            ->assertDontSee('data-chart-range-hint', false)
            ->assertSee('data-chart-levels-toggle', false)
            ->assertSee('aria-label="Levels indicator"', false)
            ->assertSee('data-chart-levels-panel', false)
            ->assertSee('data-chart-levels-enabled', false)
            ->assertSee('data-chart-levels-summary', false)
            ->assertSee('data-chart-levels-reset', false)
            ->assertSee('data-chart-levels-mark="STH"', false)
            ->assertSee('data-chart-levels-line="LTH"', false)
            ->assertSee('data-chart-levels-count="ITL"', false)
            ->assertSee('data-chart-levels-color="STH"', false)
            ->assertSee('data-chart-levels-label="STH" value="STH"', false)
            ->assertSee('data-chart-levels-label="STL" value="STL"', false)
            ->assertSee('data-chart-levels-label="ITH"', false)
            ->assertSee('data-chart-levels-grey-used', false)
            ->assertSee('data-chart-levels-show-used', false)
            ->assertSee('data-chart-levels-used-color', false)
            ->assertSee('data-chart-levels-used-label', false)
            ->assertSee('data-chart-levels-opacity', false)
            ->assertSee('data-chart-levels-opacity-value', false)
            ->assertSee('data-chart-fvg-toggle', false)
            ->assertSee('aria-label="FVG indicator"', false)
            ->assertDontSee('chart-levels-toggle is-active', false)
            ->assertDontSee('chart-fvg-toggle is-active', false)
            ->assertDontSee('chart-blocks-toggle is-active', false)
            ->assertSee('data-chart-blocks-toggle', false)
            ->assertSee('aria-label="Blocks indicator"', false)
            ->assertSee('data-chart-blocks-panel', false)
            ->assertSee('data-chart-blocks-enabled', false)
            ->assertSee('data-chart-blocks-summary', false)
            ->assertSee('data-chart-blocks-reset', false)
            ->assertSee('data-chart-blocks-type="OB_BULL"', false)
            ->assertSee('data-chart-blocks-type="BREAKER_BEAR"', false)
            ->assertSee('data-chart-blocks-type="REJECT_BULL"', false)
            ->assertSee('data-chart-blocks-count="OB_BEAR"', false)
            ->assertSee('data-chart-blocks-color="OB_BULL"', false)
            ->assertSee('data-chart-blocks-label="BREAKER_BULL"', false)
            ->assertSee('data-chart-blocks-midline', false)
            ->assertSee('data-chart-blocks-unmitigated', false)
            ->assertSee('data-chart-blocks-grey-used', false)
            ->assertSee('data-chart-blocks-show-used', false)
            ->assertSee('data-chart-blocks-used-color', false)
            ->assertSee('data-chart-blocks-used-label', false)
            ->assertSee('data-chart-blocks-fill-opacity', false)
            ->assertSee('data-chart-blocks-fill-opacity-value', false)
            ->assertSee('data-chart-fvg-panel', false)
            ->assertSee('data-chart-fvg-enabled', false)
            ->assertSee('data-chart-fvg-summary', false)
            ->assertSee('data-chart-fvg-reset', false)
            ->assertSee('data-chart-fvg-midline', false)
            ->assertSee('data-chart-fvg-unmitigated', false)
            ->assertSee('data-chart-fvg-type="FVG_BULL"', false)
            ->assertSee('data-chart-fvg-type="IFVG_BEAR"', false)
            ->assertSee('data-chart-fvg-type="VOL_IMB"', false)
            ->assertSee('data-chart-fvg-count="FVG_BEAR"', false)
            ->assertSee('data-chart-fvg-color="FVG_BULL"', false)
            ->assertSee('data-chart-fvg-label="FVG_BULL"', false)
            ->assertSee('data-chart-fvg-grey-used', false)
            ->assertSee('data-chart-fvg-show-used', false)
            ->assertSee('data-chart-fvg-used-color', false)
            ->assertSee('data-chart-fvg-used-label', false)
            ->assertSee('data-chart-fvg-fill-opacity', false)
            ->assertSee('data-chart-fvg-fill-opacity-value', false)
            ->assertSee('aria-label="Open canvas settings"', false)
            ->assertSee('data-chart-canvas-setting="showTimer"', false)
            ->assertSee('data-chart-canvas-setting="showSpread"', false)
            ->assertSee('data-chart-canvas-setting="showAsk"', false)
            ->assertSee('data-chart-canvas-setting="showBid"', false)
            ->assertSee('data-chart-canvas-preset="classic"', false)
            ->assertSee('data-chart-canvas-preset="mint"', false)
            ->assertSee('data-chart-canvas-preset="ocean"', false)
            ->assertSee('data-chart-canvas-preset="violet"', false)
            ->assertSee('data-chart-canvas-color="up"', false)
            ->assertSee('data-chart-canvas-color="down"', false)
            ->assertSee('data-chart-canvas-reset', false)
            ->assertSee('data-chart-favorites-toggle', false)
            ->assertSee('data-chart-favorites-box', false)
            ->assertSee('data-chart-favorites-drag', false)
            ->assertSee('data-chart-favorites-close', false)
            ->assertSee('data-chart-config', false)
            ->assertSee('data-chart-instrument', false)
            ->assertSee('data-chart-instrument-trigger', false)
            ->assertSee('data-chart-instrument-label', false)
            ->assertSee('data-chart-instrument-popup', false)
            ->assertSee('chart-instrument-picker', false)
            ->assertSee('data-chart-instrument-close', false)
            ->assertSee('data-chart-instrument-current', false)
            ->assertSee('data-chart-instrument-meta-row', false)
            ->assertSee('data-chart-instrument-sources-row', false)
            ->assertSee('data-chart-instrument-types-row', false)
            ->assertSee('data-chart-instrument-loading', false)
            ->assertSee('chart-instrument-loading__spinner', false)
            ->assertSee('Loading markets…', false)
            ->assertDontSee('data-chart-instrument-panel', false)
            ->assertDontSee('data-chart-instrument-kind', false)
            ->assertSee('data-chart-timeframe-picker', false)
            ->assertSee('data-chart-timeframe-trigger', false)
            ->assertSee('data-chart-timeframe-popup', false)
            ->assertSee('chart-timeframe-picker', false)
            ->assertSee('data-chart-tf-close', false)
            ->assertSee('data-chart-replay-availability', false)
            ->assertSee('data-chart-replay-use-nearest', false)
            ->assertSee('data-chart-replay-type-note', false)
            ->assertSee('data-chart-replay-ms', false)
            ->assertSee('data-chart-replay-ms-wrap', false)
            ->assertSee('data-chart-replay-badge-label', false)
            ->assertSee('data-chart-timeframe-label class="chart-tf-label-full">1 Minute</span>', false)
            ->assertSee('data-chart-timeframe-short class="chart-tf-label-short">1m</span>', false)
            ->assertSee('data-chart-tf-current class="text-emerald-700 dark:text-emerald-400">1 Minute</span>', false)
            ->assertSee('data-chart-tf-preset="1s"', false)
            ->assertSee('data-chart-tf-preset="2s"', false)
            ->assertSee('data-chart-tf-preset="3s"', false)
            ->assertSee('data-chart-tf-preset="4s"', false)
            ->assertSee('data-chart-tf-preset="5s"', false)
            ->assertSee('data-chart-tf-preset="10s"', false)
            ->assertSee('data-chart-tf-preset="12s"', false)
            ->assertSee('data-chart-tf-preset="15s"', false)
            ->assertSee('data-chart-tf-preset="20s"', false)
            ->assertSee('data-chart-tf-preset="30s"', false)
            ->assertSee('data-chart-tf-preset="45s"', false)
            ->assertSee('data-chart-tf-preset="1m" aria-pressed="true"', false)
            ->assertSee('data-chart-tf-preset="2m"', false)
            ->assertSee('data-chart-tf-preset="3m"', false)
            ->assertSee('data-chart-tf-preset="4m"', false)
            ->assertSee('data-chart-tf-preset="5m"', false)
            ->assertSee('data-chart-tf-preset="10m"', false)
            ->assertSee('data-chart-tf-preset="12m"', false)
            ->assertSee('data-chart-tf-preset="15m"', false)
            ->assertSee('data-chart-tf-preset="20m"', false)
            ->assertSee('data-chart-tf-preset="30m"', false)
            ->assertSee('data-chart-tf-preset="45m"', false)
            ->assertSee('data-chart-candle-type="time"', false)
            ->assertSee('data-chart-candle-type="ticks"', false)
            ->assertSee('data-chart-candle-type="range"', false)
            ->assertSee('data-chart-candle-panel="time"', false)
            ->assertSee('data-chart-candle-panel="ticks"', false)
            ->assertSee('data-chart-candle-panel="range"', false)
            ->assertSee('data-chart-candle-size="ticks"', false)
            ->assertSee('data-chart-candle-value="5"', false)
            ->assertSee('data-chart-candle-value="25"', false)
            ->assertSee('data-chart-candle-value="250"', false)
            ->assertSee('data-chart-candle-value="1000"', false)
            ->assertSee('data-chart-candle-value="2000"', false)
            ->assertSee('data-chart-candle-value="100"', false)
            ->assertSee('data-chart-candle-multiplier="0.5"', false)
            ->assertSee('data-chart-range-base', false)
            ->assertSee('data-chart-ticks-custom-input', false)
            ->assertSee('data-chart-ticks-custom-apply', false)
            ->assertSee('data-chart-ticks-custom-error', false)
            ->assertSee('data-chart-ticks-saved', false)
            ->assertSee('data-chart-range-custom-input', false)
            ->assertSee('data-chart-range-custom-apply', false)
            ->assertSee('data-chart-range-custom-error', false)
            ->assertSee('data-chart-range-saved', false)
            ->assertSee('data-chart-tf-amount', false)
            ->assertSee('data-chart-tf-unit', false)
            ->assertSee('name="chart-tf-unit"', false)
            ->assertSee('chart-tf-unit-btn', false)
            ->assertSee('data-chart-tf-saved', false)
            ->assertSee('data-chart-tf-apply', false)
            ->assertDontSee('<option value="s">Second</option>', false)
            ->assertSee('Months', false)
            ->assertSee('Years', false)
            ->assertDontSee('data-chart-timeframe-select', false)
            ->assertDontSee('data-chart-custom-timeframe', false)
            ->assertSee('data-chart-fullscreen', false)
            ->assertSee('data-chart-toolbar', false)
            ->assertSee('data-chart-toolbar-prev', false)
            ->assertSee('data-chart-toolbar-next', false)
            ->assertSee('data-chart-toolbar-scroll', false)
            ->assertSee('data-chart-toolbar-indicators', false)
            ->assertSee('chart-toolbar-main', false)
            ->assertSee('data-chart-toolbar-item', false)
            ->assertSee('data-chart-canvas-setting="showLegend"', false)
            ->assertSee('data-chart-canvas-timezone', false)
            ->assertSee('data-chart-indicators-toggle', false)
            ->assertSee('data-chart-more-toggle', false)
            ->assertSee('data-chart-toolbar-desktop-actions', false)
            ->assertSee('chart-tf-label-short', false)
            ->assertSee('chart-indicators-sheet', false)
            ->assertSee('chart-more-tools', false)
            ->assertSee('chart-legend-bar', false)
            ->assertSee('data-chart-drawings-toggle', false)
            ->assertSee('data-chart-drawings-count', false)
            ->assertSee('data-chart-drawings-popup', false)
            ->assertSee('data-chart-drawings-popup-count', false)
            ->assertSee('data-chart-drawings-list', false)
            ->assertSee('data-chart-drawings-empty', false)
            ->assertSee("name: 'chart-drawings-list'", false)
            ->assertSee('Select, hide, lock or delete drawings', false)
            ->assertDontSee('data-chart-price-bar', false)
            ->assertDontSee('data-chart-live-price', false)
            ->assertSee('data-chart-volume-toggle', false)
            ->assertSee('data-chart-view-controls', false)
            ->assertSee('data-chart-mode-controls', false)
            ->assertSee('chart-mode-corner', false)
            ->assertSee('data-chart-view-mode-toggle', false)
            ->assertSee('data-chart-mode-label="auto"', false)
            ->assertDontSee('data-chart-mode-label="free"', false)
            ->assertDontSee('chart-mode-switch__thumb', false)
            ->assertSee('data-chart-timezone-picker', false)
            ->assertSee('data-chart-timezone-trigger', false)
            ->assertSee('data-chart-timezone-menu', false)
            ->assertSee('data-chart-replay-tz-label', false)
            ->assertDontSee('data-chart-countdown', false)
            ->assertSee('BTCUSDT', false);
    }

    public function test_chart_prompt_welcome_greets_the_logged_in_user_by_first_name(): void
    {
        $trader = User::factory()->create([
            'role' => 'trader',
            'first_name' => 'Rahul',
            'last_name' => 'Sharma',
            'preferred_currency' => 'USD',
        ]);

        $this->actingAs($trader)
            ->get('/trader/chart')
            ->assertOk()
            ->assertSee('data-ai-user-name="Rahul"', false)
            ->assertSee('ai-welcome__avatar-core">RS</span>', false)
            ->assertSee('Hello, Rahul')
            ->assertSee('Trader Bot · ready to help')
            ->assertSee('<span class="ai-prompt__badge">Trader Bot</span>', false)
            ->assertSee('Ask Trader Bot, Rahul…')
            ->assertSee('data-ai-welcome-title', false)
            ->assertSee('Quick prompts')
            ->assertSee('Simple')
            ->assertSee('Medium')
            ->assertSee('Advanced')
            ->assertSee('Chart 15m Karo')
            ->assertSee('Swing Levels + Trend')
            ->assertSee('Multi-Timeframe SMC')
            ->assertSee('Quick timeframe switch · ek tap me')
            ->assertSee('3 STH + 3 STL mark karke trend batao')
            ->assertSee('1H STH/STL + 15m FVG · clean chart')
            ->assertSee('data-ai-level="simple"', false)
            ->assertSee('data-ai-level="medium"', false)
            ->assertSee('data-ai-level="advanced"', false)
            ->assertSee('data-ai-suggestion-template="{chart} ko 15m timeframe pe set karo"', false)
            ->assertSee('data-ai-suggestion-template="{chart} pe latest 3 STH aur 3 STL mark karo aur short-term trend simple Hinglish me batao"', false)
            ->assertSee('data-ai-suggestion-template="{focus} chart pe 1H candle ka STH/STL aur 15m ki FVG mark karo, overlays OFF rakho"', false)
            ->assertDontSee('Chart Setup Ready Karo')
            ->assertDontSee('Entry, SL aur Target')
            ->assertDontSee('Latest 3 STH mark karo')
            ->assertDontSee('Risk-reward entry aur SL batao')
            ->assertDontSee('Good morning', false)
            ->assertDontSee('copilot', false)
            ->assertDontSee('Trader account');
    }

    public function test_chart_hides_trader_bot_icon_and_prompt_when_admin_disabled_access(): void
    {
        $trader = User::factory()->create([
            'role' => 'trader',
            'first_name' => 'Rahul',
            'ai_access_enabled' => false,
        ]);

        $this->actingAs($trader)
            ->get('/trader/chart')
            ->assertOk()
            ->assertSee('data-chart-workspace', false)
            ->assertSee('data-chart-drawings-toggle', false)
            ->assertDontSee('data-ai-layer', false)
            ->assertDontSee('data-ai-mascot', false)
            ->assertDontSee('data-ai-prompt', false)
            ->assertDontSee('Ask Trader Bot, Rahul…')
            ->assertDontSee('Mijan AI');
    }

    public function test_admin_keeps_trader_bot_icon_on_chart_even_when_flag_is_off(): void
    {
        $admin = User::factory()->admin()->create([
            'ai_access_enabled' => false,
        ]);

        $this->actingAs($admin)
            ->get('/admin/chart')
            ->assertOk()
            ->assertSee('data-ai-layer', false)
            ->assertSee('data-ai-mascot', false)
            ->assertSee('Ask Mijan AI', false);
    }

    public function test_admin_can_open_the_chart_page(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->get('/admin/chart')
            ->assertOk()
            ->assertSeeLivewire(ChartPage::class)
            ->assertSee('data-chart-workspace', false);
    }

    public function test_trader_is_redirected_away_from_the_admin_chart(): void
    {
        $trader = User::factory()->create(['role' => 'trader']);

        $this->actingAs($trader)
            ->get('/admin/chart')
            ->assertRedirect(route('trader.dashboard'));
    }

    public function test_chart_responsive_layout_renders_compact_sheets_and_safe_area_padding(): void
    {
        $trader = User::factory()->create(['role' => 'trader']);

        $this->actingAs($trader)
            ->get('/trader/chart')
            ->assertOk()
            ->assertSee('data-app-header', false)
            ->assertSee('chart-page-pad', false)
            ->assertSee('chart-page-pad flex h-full min-h-[220px] w-full flex-col p-1 sm:p-1.5', false)
            ->assertSee('padding-left: env(safe-area-inset-left, 0px)', false)
            ->assertSee('padding-right: env(safe-area-inset-right, 0px)', false)
            ->assertSeeInOrder([
                'data-chart-instrument-picker',
                'data-chart-timeframe-picker',
                'data-chart-toolbar-spacer',
                'data-chart-toolbar-desktop-actions',
                'data-chart-indicators-toggle',
                'data-chart-replay-toggle',
                'data-chart-fullscreen',
                'data-chart-more-toggle',
            ], false)
            ->assertSee('data-chart-toolbar-desktop-actions', false)
            ->assertSee('data-chart-indicators-toggle', false)
            ->assertSee('data-chart-more-toggle', false)
            ->assertSee('data-chart-indicators-sheet', false)
            ->assertSee('data-chart-indicators-open="levels"', false)
            ->assertSee('data-chart-indicators-open="fvg"', false)
            ->assertSee('data-chart-indicators-open="blocks"', false)
            ->assertSee('data-chart-more-tools', false)
            ->assertSee('data-chart-indicators-volume', false)
            ->assertSee('data-chart-indicator-state="volume"', false)
            ->assertDontSee('data-chart-more-action="volume"', false)
            ->assertDontSee('data-chart-more-state="volume"', false)
            ->assertDontSee('data-chart-more-action="range"', false)
            ->assertSee('data-chart-more-action="drawings"', false)
            ->assertSee('data-chart-more-action="canvas-settings"', false)
            ->assertSee('data-chart-canvas-setting="showLegend"', false)
            ->assertSee('data-chart-canvas-timezone', false)
            ->assertSee('aria-label="Chart timezone"', false)
            ->assertDontSee('data-chart-legend-toggle', false);
    }

    public function test_chart_responsive_controls_are_wired_in_scripts_and_styles(): void
    {
        $workspace = file_get_contents(resource_path('js/chart/workspace.js'));
        $timeframePicker = file_get_contents(resource_path('js/chart/timeframe-picker.js'));
        $timezone = file_get_contents(resource_path('js/chart/timezone.js'));
        $css = file_get_contents(resource_path('css/chart.css'));
        $aiCss = file_get_contents(resource_path('css/ai-prompt.css'));
        $engine = file_get_contents(resource_path('views/layouts/engine.blade.php'));

        $this->assertStringContainsString('isCompactToolbar()', $workspace);
        $this->assertStringContainsString('initMobileToolbar()', $workspace);
        $this->assertStringContainsString('openMobileIndicatorsSheet()', $workspace);
        $this->assertStringContainsString('openMobileMoreSheet()', $workspace);
        $this->assertStringContainsString('handleMoreToolAction(action)', $workspace);
        $this->assertStringContainsString('applyLegendVisibility()', $workspace);
        $this->assertStringContainsString('populateCanvasTimezoneOptions()', $workspace);
        $this->assertStringContainsString('positionTimezoneMenu()', $workspace);
        $this->assertStringContainsString('updateMascotAvoidance()', $workspace);
        $this->assertStringContainsString('this.timezone.chipLabel({ compact: this.isCompactToolbar() })', $workspace);
        $this->assertStringContainsString("window.matchMedia('(max-width: 900px)')", $workspace);
        $this->assertStringContainsString("compact && (saved === '0' || saved === null)", $engine);
        $this->assertStringContainsString("matchMedia('(max-width: 900px)')", $engine);
        $this->assertStringContainsString('selectionShortLabel()', $timeframePicker);
        $this->assertStringContainsString('[data-chart-timeframe-short]', $timeframePicker);
        $this->assertStringContainsString('chipLabel({ compact = false } = {})', $timezone);
        $this->assertStringContainsString('.ai-mascot.is-axis-dodging', $aiCss);

        $requiredCss = [
            '@media (max-width: 640px), (max-width: 1024px) and (max-height: 480px)',
            '@media (max-height: 480px) and (orientation: landscape)',
            '@media (pointer: coarse)',
            '@media (max-width: 460px)',
            '@media (max-width: 359px)',
            '.chart-draw-dock .chart-tool-btn',
            '.chart-sheet-row',
            '.chart-tz-trigger::after',
            '.chart-toolbar-spacer',
            'margin-left: auto',
            'padding: 0.125rem !important;',
        ];

        foreach ($requiredCss as $needle) {
            $this->assertStringContainsString($needle, $css);
        }
    }

    public function test_chart_desktop_uses_unified_indicators_popup_with_volume_and_gear_canvas_settings(): void
    {
        $trader = User::factory()->create(['role' => 'trader']);

        $this->actingAs($trader)
            ->get('/trader/chart')
            ->assertOk()
            ->assertSee('data-chart-indicators-toggle', false)
            ->assertSee('<span class="chart-btn-label">Indicators</span>', false)
            ->assertSee('Volume · Levels · FVG · Blocks · MA · Fib', false)
            ->assertSee('data-chart-indicators-volume', false)
            ->assertSee('data-chart-indicator-state="volume"', false)
            ->assertDontSee('data-chart-more-action="volume"', false)
            ->assertDontSee('data-chart-more-state="volume"', false);

        $blade = file_get_contents(resource_path('views/livewire/common/chart/chart-page.blade.php'));
        $this->assertStringNotContainsString('chart-mobile-only chart-toolbar-icon-btn chart-indicators-toggle', $blade);
        $this->assertStringNotContainsString('data-chart-volume-toggle data-chart-toolbar-item', $blade);
        $this->assertStringContainsString('<x-heroicon-o-cog-6-tooth class="h-4 w-4" />', $blade);
        $this->assertStringContainsString('data-chart-canvas-settings-toggle', $blade);

        $workspace = file_get_contents(resource_path('js/chart/workspace.js'));
        $this->assertStringContainsString('volume: this.volumeToggleBtn', $workspace);
        $this->assertStringContainsString("feature === 'volume' || feature === 'ma' || feature === 'fib'", $workspace);
        $this->assertStringContainsString("? this.indicatorsSheetEl.querySelector('[data-chart-indicators-volume]')", $workspace);
        $this->assertStringNotContainsString("action === 'volume'", $workspace);

        $css = file_get_contents(resource_path('css/chart.css'));
        $this->assertStringContainsString('.chart-indicators-count', $css);
    }

    public function test_chart_goto_datetime_button_popup_and_navigation_are_wired(): void
    {
        $trader = User::factory()->create(['role' => 'trader']);

        $this->actingAs($trader)
            ->get('/trader/chart')
            ->assertOk()
            ->assertSee('data-chart-goto-toggle', false)
            ->assertSee('aria-controls="chart-goto-popup"', false)
            ->assertSee('data-chart-goto-popup', false)
            ->assertSee('data-chart-goto-at', false)
            ->assertSee('data-chart-goto-tz', false)
            ->assertSee('data-chart-goto-hint', false)
            ->assertSee('data-chart-goto-error', false)
            ->assertSee('data-chart-goto-submit', false);

        $workspace = file_get_contents(resource_path('js/chart/workspace.js'));

        foreach ([
            "const GOTO_POPUP = 'chart-goto';",
            'const GOTO_HISTORY_LIMIT = 400;',
            'this.initGotoDateTime();',
            'openGotoPopup()',
            'submitGotoForm()',
            'gotoChartDateTime(targetMs)',
            'loadGotoHistory(targetMs, targetSec, barSec, micro)',
            'focusGotoFuture(targetSec, barSec)',
            'this.formatGotoInputValue(anchorMs, withSeconds)',
            'this.timezone.parseDateTimeLocalToMs(raw, this.gotoInputZone())',
            'this.gotoAbort?.abort();',
            'this.historyJumpGuardUntil = performance.now() + 900;',
            'performance.now() < (this.historyJumpGuardUntil || 0)',
            'this.animateVisibleRange({ from, to: from + span }, 360, onComplete);',
            "window.Alpine?.store?.('popup')?.close?.(GOTO_POPUP);",
            'this.focusGotoTime(targetSec, () => this.fitFreePriceScaleToReplay());',
        ] as $needle) {
            $this->assertStringContainsString($needle, $workspace);
        }

        $this->assertGreaterThanOrEqual(3, substr_count($workspace, 'jumpSeq !== this.historyJumpSeq'));
    }

    public function test_chart_quick_ring_exposes_twelve_defaults_and_full_customization(): void
    {
        $trader = User::factory()->create(['role' => 'trader']);

        $this->actingAs($trader)
            ->get('/trader/chart')
            ->assertOk()
            ->assertSee('data-chart-quick-ring', false)
            ->assertSee('data-chart-quick-ring-backdrop', false)
            ->assertSee('data-chart-quick-ring-close', false)
            ->assertSee('data-chart-quick-ring-settings', false)
            ->assertSee('data-chart-quick-ring-enabled', false)
            ->assertSee('data-chart-quick-ring-customize', false)
            ->assertSee('data-chart-quick-ring-selected-list', false)
            ->assertSee('data-chart-quick-ring-tools', false)
            ->assertSee('data-chart-quick-ring-timeframes', false)
            ->assertSee('data-chart-quick-ring-ticks', false)
            ->assertSee('data-chart-quick-ring-ranges', false)
            ->assertSee('data-chart-quick-ring-tf-amount', false)
            ->assertSee('data-chart-quick-ring-tf-unit', false)
            ->assertSee('data-chart-quick-ring-candle-kind', false)
            ->assertSee('data-chart-quick-ring-ring-scale', false)
            ->assertSee('data-chart-quick-ring-ring-scale-value', false)
            ->assertSee('data-chart-quick-ring-icon-scale', false)
            ->assertSee('data-chart-quick-ring-icon-scale-value', false)
            ->assertSee('data-chart-quick-ring-size-reset', false)
            ->assertSee('Reset defaults', false)
            ->assertSee('data-chart-quick-ring-reset', false);

        $js = file_get_contents(resource_path('js/chart/quick-ring.js'));
        $workspace = file_get_contents(resource_path('js/chart/workspace.js'));
        $css = file_get_contents(resource_path('css/chart-quick-ring.css'));
        $appCss = file_get_contents(resource_path('css/app.css'));

        foreach ([
            "QUICK_RING_STORAGE_KEY = 'mijan:chart:quick-ring'",
            'QUICK_RING_MAX_ITEMS = 16',
            'QUICK_RING_SIZE_MIN = 70',
            'QUICK_RING_SIZE_MAX = 140',
            'QUICK_RING_SIZE_STEP = 5',
            'QUICK_RING_DEFAULT_SCALE = 100',
            'RING_BASE_RADIUS = 113.6',
            'RING_BASE_ITEM = 40',
            'RING_BASE_ITEM_COMPACT = 35.2',
            'RING_BASE_ICON = 14.4',
            'RING_BASE_GLYPH = 8.8',
            'RING_BASE_LABEL = 5.8',
            'RING_BASE_HUB_ICON = 12',
            'RING_BASE_HUB_LABEL = 5.2',
            'normalizeScale(value)',
            'scaleValue(value)',
            'handleSettingsInput(event)',
            'setRingScale(value)',
            'setIconScale(value)',
            'syncSizeSliders()',
            'resetSizes()',
            "setProperty('--ring-icon-size'",
            "setProperty('--ring-glyph-size'",
            "setProperty('--ring-label-size'",
            "setProperty('--ring-hub-icon-size'",
            "setProperty('--ring-hub-label-size'",
            'QUICK_RING_DEFAULT_ITEMS = [',
            "'tool:price_range'",
            "'tool:horizontal_line'",
            "'tool:vertical_line'",
            "'tool:rectangle'",
            "'tool:circle'",
            "'tf:1m'",
            "'tf:5m'",
            "'tf:15m'",
            "'tf:1h'",
            "'tool:long_position'",
            "'tool:short_position'",
            "'tool:fib_retracement'",
            'handleCanvasPointerDown(event)',
            'handleWindowPointerUp(event)',
            'openAt(clientX, clientY)',
            'runItem(id)',
            'toggleItem(id,',
            'moveItem(index, direction)',
            'addCustomTimeframe()',
            'addCustomCandle()',
            'resetDefaults()',
            'await this.host.selectTimeframeForAi(item.token)',
            "await this.host.selectCandleTypeForAi({ candle_type: 'ticks', size: item.size })",
            "await this.host.selectCandleTypeForAi({ candle_type: 'range', range_multiplier: item.multiplier })",
            'this.host.engine?.setTool?.(item.tool)',
            "this.root.querySelectorAll('[data-chart-quick-ring-enabled]')",
            'chart-quick-ring-settings__row',
            'chart-quick-ring-settings__pick',
            'range_multiplier: item.multiplier',
        ] as $needle) {
            $this->assertStringContainsString($needle, $js);
        }

        foreach (['DRAWING_TOOLS', 'fvg_zone', 'candle_marker', 'cursor'] as $needle) {
            $this->assertStringContainsString($needle, $js);
        }

        foreach (['import { QuickRing } from \'./quick-ring\';', 'this.quickRing = new QuickRing(this);', 'this.quickRing?.syncState();', 'this.quickRing?.destroy();'] as $needle) {
            $this->assertStringContainsString($needle, $workspace);
        }

        foreach ([
            '.chart-quick-ring {',
            'position: absolute;',
            'z-index: 45;',
            '.chart-quick-ring__backdrop {',
            '.chart-quick-ring__item {',
            '.chart-quick-ring__hub {',
            '--ring-x',
            '--ring-y',
            'var(--ring-icon-size, 14.4px)',
            'var(--ring-glyph-size, 8.8px)',
            'var(--ring-label-size, 5.8px)',
            'var(--ring-hub-icon-size, 12px)',
            'var(--ring-hub-label-size, 5.2px)',
            '.chart-quick-ring-settings__size-row',
            '.chart-quick-ring-settings__size-value',
            '@media (prefers-reduced-motion: reduce)',
        ] as $needle) {
            $this->assertStringContainsString($needle, $css);
        }

        $this->assertStringContainsString("@import './chart-quick-ring.css';", $appCss);
        $this->assertStringNotContainsString('rgba(16, 185, 129, 0.55)', $css);
        $this->assertStringContainsString(
            ".chart-quick-ring.is-open .chart-quick-ring__hub:hover,\n.chart-quick-ring.is-open .chart-quick-ring__hub:focus-visible,\n.chart-quick-ring.is-open .chart-quick-ring__hub:active {\n    outline: none;\n}",
            $css
        );
    }

    public function test_brush_endpoint_handles_move_whole_freehand_stroke(): void
    {
        $engine = file_get_contents(resource_path('js/chart/drawings/engine.js'));

        $this->assertStringContainsString(
            "// Freehand strokes are edited as one path — dragging either endpoint must not bend the stroke into an extra line.\n            if (drawing.tool === 'brush') {",
            $engine
        );
        $this->assertStringContainsString("mode: 'move',\n                    handleIndex: null,", $engine);
        $this->assertStringContainsString('origins: drawing.points.map((p) => ({ logical: this.mapper.timeToLogical(p.time), price: p.price })),', $engine);
    }

    public function test_long_and_short_position_corner_handles_use_directional_resize_cursors(): void
    {
        $engine = file_get_contents(resource_path('js/chart/drawings/engine.js'));

        foreach ([
            'if (isPositionToolName(drawing.tool)) {',
            'if (handleIndex !== 1 && handleIndex !== 2) {',
            'const cornerPoint = positionPoints?.[handleIndex];',
            "return 'ns-resize';",
            "return 'ew-resize';",
            "return horizontal * vertical > 0 ? 'nwse-resize' : 'nesw-resize';",
        ] as $needle) {
            $this->assertStringContainsString($needle, $engine);
        }
    }

    public function test_chart_drawings_drawer_and_quick_actions_support_visibility_lock_and_bulk_controls(): void
    {
        $trader = User::factory()->create(['role' => 'trader']);

        $this->actingAs($trader)
            ->get('/trader/chart')
            ->assertOk()
            ->assertSee('data-chart-quick-edit-visibility', false)
            ->assertSee('aria-label="Hide drawing"', false)
            ->assertSee('data-chart-drawings-bulk', false)
            ->assertSee('data-chart-drawings-toggle-all', false)
            ->assertSee('data-chart-drawings-toggle-all-label', false)
            ->assertSee('data-chart-drawings-lock-all', false)
            ->assertSee('data-chart-drawings-lock-all-label', false)
            ->assertSee('data-chart-drawings-delete-all', false)
            ->assertSee('Select, hide, lock or delete drawings', false);

        $engine = file_get_contents(resource_path('js/chart/drawings/engine.js'));
        $workspace = file_get_contents(resource_path('js/chart/workspace.js'));
        $css = file_get_contents(resource_path('css/chart.css'));

        foreach ([
            'function isDrawingHidden(drawing)',
            'selectedHidden: selected ? isDrawingHidden(selected) : false',
            "visibleDrawings() {\n        return this.drawings.filter((drawing) => this.isVisible(drawing) && !isDrawingHidden(drawing));",
            'setDrawingLock(drawing, locked)',
            'toggleDrawingLock(id)',
            'toggleAllDrawingsLock()',
            'setDrawingHidden(drawing, hidden)',
            'toggleSelectedVisibility()',
            'toggleDrawingVisibility(id)',
            'toggleAllDrawingsVisibility()',
            'delete settings.hidden;',
            'hidden: isDrawingHidden(drawing),',
        ] as $needle) {
            $this->assertStringContainsString($needle, $engine);
        }

        foreach ([
            'this.quickEditVisibilityBtn',
            'data-chart-quick-edit-visibility',
            'this.quickEditVisibilityBtn.innerHTML = hidden ? ICON_EYE_OFF : ICON_EYE;',
            'toggleSelectedVisibility()',
            'data-chart-drawing-visibility',
            'data-chart-drawing-lock',
            'toggleDrawingVisibility(',
            'toggleDrawingLock(',
            'data-chart-drawings-toggle-all',
            'data-chart-drawings-lock-all',
            'data-chart-drawings-delete-all',
            'toggleAllDrawingsVisibility()',
            'toggleAllDrawingsLock()',
            'syncDrawingsBulk(drawings, hasDrawings)',
            'ICON_EYE_OFF',
            'chart-drawings-row-action',
            'drawing.hidden === true',
        ] as $needle) {
            $this->assertStringContainsString($needle, $workspace);
        }

        foreach ([
            '.chart-drawings-bulk {',
            '.chart-drawings-bulk-btn {',
            '.chart-drawings-bulk-btn svg {',
            'width: 0.85rem;',
            '.chart-drawings-bulk-btn.is-danger {',
            '.chart-drawings-row-action {',
            '.chart-drawings-row-action svg {',
            '.chart-drawings-row-lock.is-locked {',
            '.chart-drawings-row.is-hidden-state .chart-drawings-row-main {',
            '.chart-quick-edit [data-chart-quick-edit-visibility] svg {',
            'width: 0.875rem;',
            '.chart-quick-edit [data-chart-quick-edit-visibility].is-hidden-state {',
        ] as $needle) {
            $this->assertStringContainsString($needle, $css);
        }
    }

    public function test_trend_line_toolbar_uses_clean_diagonal_trendline_icon(): void
    {
        $trader = User::factory()->create(['role' => 'trader']);

        $this->actingAs($trader)
            ->get('/trader/chart')
            ->assertOk()
            ->assertSee('data-chart-tool="trend_line"', false)
            ->assertSee('<path d="M5.25 17.75L18.75 6.25" />', false)
            ->assertSee('<circle cx="5.25" cy="17.75" r="2" fill="currentColor" stroke="none" />', false)
            ->assertSee('<circle cx="18.75" cy="6.25" r="2" fill="currentColor" stroke="none" />', false)
            ->assertDontSee('M4 17l6-6 3 3 7-8', false);
    }

    public function test_chart_removes_temporary_range_measure_mode_but_keeps_price_range_tool(): void
    {
        $trader = User::factory()->create(['role' => 'trader']);

        $this->actingAs($trader)
            ->get('/trader/chart')
            ->assertOk()
            ->assertSee('data-chart-tool="price_range"', false)
            ->assertSee('aria-label="Price range measure"', false)
            ->assertDontSee('data-chart-range-tool-toggle', false)
            ->assertDontSee('data-chart-range-hint', false)
            ->assertDontSee('data-chart-more-action="range"', false)
            ->assertDontSee('Range measure mode', false)
            ->assertDontSee('Range mode · drag on chart to measure', false);

        $workspace = file_get_contents(resource_path('js/chart/workspace.js'));
        $engineJs = file_get_contents(resource_path('js/chart/drawings/engine.js'));
        $css = file_get_contents(resource_path('css/chart.css'));
        $aiCatalog = file_get_contents(app_path('Services/Ai/AiToolCatalog.php'));

        foreach (['data-chart-range-tool-toggle', 'setRangeMode', 'syncRangeMode', 'rangeModeBtn', 'measure_mode'] as $needle) {
            $this->assertStringNotContainsString($needle, $workspace);
        }

        foreach (['setRangeMode', 'rangeMode', 'measureDrag', 'beginRangeSelection', 'cancelMeasure', 'MEASURE_DRAG_THRESHOLD'] as $needle) {
            $this->assertStringNotContainsString($needle, $engineJs);
        }

        $this->assertStringContainsString("'price_range'", $engineJs);
        $this->assertStringNotContainsString('.chart-range-toggle', $css);
        $this->assertStringNotContainsString('.is-range-mode', $css);
        $this->assertStringNotContainsString('measure_mode', $aiCatalog);
        $this->assertStringNotContainsString('Range measure mode', $aiCatalog);
    }

    public function test_chart_uses_grabbing_cursor_while_panning_the_pane(): void
    {
        $workspace = file_get_contents(resource_path('js/chart/workspace.js'));
        $css = file_get_contents(resource_path('css/chart.css'));

        foreach ([
            'handleChartPanPointerDown(event)',
            'isPanePointer(event)',
            'beginChartPanCursor(pointerId)',
            'endChartPanCursor()',
            "this.root.classList.add('is-chart-panning')",
            "this.root.classList.remove('is-chart-panning')",
            "event.pointerType === 'touch'",
            "this.engine.tool !== 'cursor'",
            "this.chart.priceScale('right').width()",
            'this.chart.timeScale().height()',
            "window.addEventListener('pointerup', this.chartPanEndHandler, true)",
            "window.removeEventListener('pointerup', this.chartPanEndHandler, true)",
        ] as $needle) {
            $this->assertStringContainsString($needle, $workspace);
        }

        foreach ([
            '.chart-workspace.is-chart-panning [data-chart-canvas]',
            '.chart-workspace.is-chart-panning [data-chart-canvas] *',
            'cursor: grabbing !important;',
        ] as $needle) {
            $this->assertStringContainsString($needle, $css);
        }
    }

    public function test_chart_arrow_keys_move_selected_drawings_and_pan_free_mode_chart(): void
    {
        $trader = User::factory()->create(['role' => 'trader']);

        $this->actingAs($trader)
            ->get('/trader/chart')
            ->assertOk()
            ->assertSee('data-chart-key-hint', false)
            ->assertSee('data-chart-key-hint-text', false)
            ->assertSee('data-chart-key-hint-close', false);

        $workspace = file_get_contents(resource_path('js/chart/workspace.js'));
        $engineJs = file_get_contents(resource_path('js/chart/drawings/engine.js'));
        $css = file_get_contents(resource_path('css/chart.css'));

        foreach ([
            "KEY_HINT_STORAGE_KEY = 'mijan:chart:key-hint-dismissed'",
            "ARROW_KEYS = new Set(['ArrowLeft', 'ArrowRight', 'ArrowUp', 'ArrowDown'])",
            'DRAWING_KEY_TAP_PX = 4',
            'DRAWING_KEY_HOLD_PX_PER_SEC = 160',
            'DRAWING_KEY_SHIFT_MULTIPLIER = 10',
            'CHART_KEY_TAP_RATIO = 0.08',
            'CHART_KEY_HOLD_RATIO_PER_SEC = 0.5',
            'CHART_KEY_SHIFT_MULTIPLIER = 2',
            'handleArrowKeydown(event)',
            'handleArrowKeyup(event)',
            'applyArrowTap(move, key)',
            'stepArrowMove(now)',
            'isArrowMoveValid(move)',
            'stopArrowMove()',
            'panChartByFractions(timeFraction, priceFraction)',
            'shiftVisibleLogicalRange(delta)',
            'shiftVisiblePriceRange(fraction)',
            'syncKeyHint()',
            'dismissKeyHint()',
            'loadKeyHintDismissed()',
            'isTypingTarget(target)',
            'hasOpenChartOverlay()',
            'input, textarea, select, [contenteditable="true"], [role="textbox"]',
            'this.engine?.spaceHeld',
            'this.engine?.nudgeSelectedByPixels?.(dx, dy)',
            'this.engine?.finishNudge?.()',
            'this.freeScale',
            'move drawing',
            'time pan',
        ] as $needle) {
            $this->assertStringContainsString($needle, $workspace);
        }

        foreach ([
            'nudgeSelectedByPixels(dx, dy)',
            'finishNudge()',
            'this.nudgeSession = {',
            "this.pushAction({ type: 'update', id: drawing.id, before: session.before, after });",
            'this.persistUpdate(drawing);',
            'isDrawingLocked(drawing)',
        ] as $needle) {
            $this->assertStringContainsString($needle, $engineJs);
        }

        foreach ([
            '.chart-key-hint {',
            '.chart-key-hint[hidden]',
            '.chart-key-hint__close',
        ] as $needle) {
            $this->assertStringContainsString($needle, $css);
        }
    }

    public function test_replay_widget_timestamp_and_countdown_are_never_truncated(): void
    {
        $css = file_get_contents(resource_path('css/chart.css'));
        $blade = file_get_contents(resource_path('views/livewire/common/chart/chart-page.blade.php'));

        $this->assertMatchesRegularExpression('/\.chart-replay-widget__top\s*\{[^}]*flex-wrap:\s*wrap;[^}]*row-gap:\s*0\.18em;[^}]*\}/', $css);
        $this->assertMatchesRegularExpression('/\.chart-replay-widget__time\s*\{[^}]*order:\s*1;[^}]*display:\s*flex;[^}]*flex:\s*1 1 100%;[^}]*align-items:\s*center;[^}]*justify-content:\s*center;[^}]*text-align:\s*center;[^}]*white-space:\s*normal;[^}]*overflow-wrap:\s*anywhere;[^}]*\}/', $css);
        $this->assertMatchesRegularExpression('/\.chart-replay-widget__time::before\s*\{[^}]*background-color:\s*#d97706;[^}]*mask:\s*url\("data:image\/svg\+xml,[^"]*"\) center \/ contain no-repeat;[^}]*\}/', $css);
        $this->assertMatchesRegularExpression('/\.dark \.chart-replay-widget__time::before\s*\{[^}]*background-color:\s*#fbbf24;[^}]*\}/', $css);
        $this->assertMatchesRegularExpression('/\.chart-replay-widget__icon-btn\s*\{[^}]*margin-left:\s*auto;[^}]*\}/', $css);
        $this->assertMatchesRegularExpression('/\.chart-replay-widget__controls\s*\{[^}]*flex-wrap:\s*wrap;[^}]*\}/', $css);

        foreach (['time', 'countdown'] as $part) {
            $this->assertSame(1, preg_match('/\.chart-replay-widget__'.$part.'\s*\{([^}]*)\}/', $css, $match));
            $block = $match[1];

            $this->assertStringNotContainsString('text-overflow: ellipsis', $block);
            $this->assertStringNotContainsString('overflow: hidden', $block);
        }

        $this->assertStringContainsString('data-chart-replay-time', $blade);
        $this->assertStringContainsString('data-chart-replay-countdown', $blade);
    }

    public function test_ai_chatbox_resizes_to_half_default_and_moves_freely_across_viewport(): void
    {
        $js = file_get_contents(resource_path('js/chart/magic-prompt.js'));
        $css = file_get_contents(resource_path('css/ai-prompt.css'));
        $blade = file_get_contents(resource_path('views/livewire/common/chart/partials/ai-prompt.blade.php'));

        foreach ([
            'const GEOMETRY_STORAGE_VERSION = 2;',
            'const BASE_PROMPT_HEIGHT = 640;',
            'const PROMPT_PORTRAIT_RATIO = 9 / 16;',
            'const MIN_PROMPT_SIZE_RATIO = 0.5;',
            'const MIN_FONT_SCALE = 0.5;',
            'viewportSize()',
            'defaultPromptSize()',
            'minPromptSize()',
            'applyDefaultPromptPosition()',
            'savedPos.v === GEOMETRY_STORAGE_VERSION',
            'saved.v === GEOMETRY_STORAGE_VERSION',
            'const maxLeft = Math.max(0, viewportWidth - this.panel.offsetWidth);',
            'const maxTop = Math.max(0, viewportHeight - this.panel.offsetHeight);',
            'const maxWidth = Math.max(1, Math.min(viewportWidth, this.panelResize.right));',
            'const maxHeight = Math.max(1, viewportHeight - this.panelResize.top);',
            'Expand Mijan AI panel to full screen',
            'Restore Mijan AI panel size',
            "this.fullPlaceholder = this.input?.getAttribute('placeholder') || '';",
            'updateInputPlaceholder(width);',
            'updateInputPlaceholder(width) {',
            '? this.fullPlaceholder',
            ": (width >= 125 ? 'Ask Trader Bot…' : 'Ask AI…');",
        ] as $needle) {
            $this->assertStringContainsString($needle, $js);
        }

        $this->assertStringNotContainsString('this.isMobile() || this.isMaximized', $js);
        $this->assertStringNotContainsString('if (this.isMobile()) {
            this.clearPanelSize();', $js);

        $this->assertMatchesRegularExpression('/\.ai-layer\s*\{[^}]*position:\s*fixed;[^}]*inset:\s*0;[^}]*z-index:\s*60;/s', $css);
        $this->assertMatchesRegularExpression('/\.ai-prompt\s*\{[^}]*position:\s*fixed;[^}]*container-type:\s*inline-size;[^}]*container-name:\s*ai-prompt;/s', $css);
        $normalizedCss = str_replace("\r\n", "\n", $css);
        $this->assertStringNotContainsString('top: auto !important;', $normalizedCss);
        $this->assertStringNotContainsString('max-height: calc(100% - 16px);', $normalizedCss);
        $this->assertStringNotContainsString("\n    .ai-prompt__resize {\n        display: none;", $normalizedCss);

        foreach ([
            '@container ai-prompt (max-width: 300px)',
            '@container ai-prompt (max-width: 230px)',
            '@container ai-prompt (max-width: 150px)',
            'width: 30px;',
            'padding-left: 34px;',
            '@container ai-prompt (max-width: 180px)',
            '@container ai-prompt (max-width: 120px)',
            'padding-bottom: 30px;',
            'padding-left: 32px;',
            '.ai-prompt .ai-composer__attach {',
        ] as $needle) {
            $this->assertStringContainsString($needle, $css);
        }

        $this->assertStringContainsString(
            ".ai-prompt__actions [data-ai-reset],\n    .ai-prompt__actions [data-ai-maximize] {\n        display: none;\n    }",
            $normalizedCss
        );

        foreach ([
            'data-ai-resize="tl"',
            'data-ai-resize="br"',
            'aria-label="Expand Mijan AI panel to full screen"',
            'title="Expand to full screen"',
        ] as $needle) {
            $this->assertStringContainsString($needle, $blade);
        }
    }

    public function test_chart_resyncs_live_candles_after_tab_or_pwa_resume(): void
    {
        $workspace = file_get_contents(resource_path('js/chart/workspace.js'));

        foreach ([
            'this.lastLiveSyncAt = null;',
            'this.resumeSyncPending = false;',
            'this.onAppOnline = null;',
            'this.onAppPageShow = null;',
            "window.addEventListener('online', this.onAppOnline);",
            "window.addEventListener('pageshow', this.onAppPageShow);",
            "window.removeEventListener('online', this.onAppOnline);",
            "window.removeEventListener('pageshow', this.onAppPageShow);",
            'handleAppResume()',
            'this.resumeSyncPending = true;',
            'this.pollLive({ resume: true });',
            'const resumeRequested = options.resume === true || this.resumeSyncPending === true;',
            'timeLiveNeedsGapResync(payload, resumeRequested)',
            'repairLiveGap(payload, seq)',
            'fetchMissedCandles(lastTime, targetTime = null)',
            'after: cursor,',
            'has_more_newer',
            'if (incomingLastTime < lastTime) {',
            'step * 1.5',
            'this.lastLiveSyncAt = Date.now();',
            "if (await this.repairLiveGap(payload, seq) === 'reload') {",
            'this.mergeLiveCandles({ ...payload, candles: combined });',
            "this.resumeSyncPending && !this.destroyed && document.visibilityState !== 'hidden'",
        ] as $needle) {
            $this->assertStringContainsString($needle, $workspace);
        }
    }
}

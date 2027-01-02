import {
    CandlestickSeries,
    ColorType,
    CrosshairMode,
    HistogramSeries,
    LineSeries,
    LineStyle,
    createChart,
} from 'lightweight-charts';
import { fetchCandles, fetchReplay, fetchReplayAvailability, fetchReplayBounds, updateProfileTimezone } from './api';
import { formatCountdownDuration } from './duration';
import { DrawingEngine } from './drawings/engine';
import { drawingColor } from './drawings/painter';
import { distanceFromValue, formatMoney, formatPositionPct, formatPositionRatio, positionMetrics, stopPriceFor, targetPriceFor, valueFromDistance } from './drawings/position';
import { COLOR_PALETTE, DEFAULT_FONT_SIZE, FIB_LEVEL_LIMIT, FIB_MAX_LEVELS, FIB_MIN_LEVELS, clamp, coordinateRows, fibLevelsFor, isPositionTool, styleCapabilities, toolDef } from './drawings/tools';
import { DEFAULT_BLOCK_SETTINGS, BLOCK_TYPES, computeBlockZones, normalizeBlockSettings, summarizeBlockZones } from './indicators/block-zones';
import { DEFAULT_FVG_SETTINGS, FVG_TYPES, computeFvgZones, normalizeFvgSettings, summarizeFvgZones } from './indicators/fvg-zones';
import { MA_COLOR_PALETTE, MA_LINE_STYLES, MA_LINE_WIDTHS, MA_SOURCES, MA_TYPES, MAX_MOVING_AVERAGES, computeMovingAverage, movingAverageLabel, normalizeMovingAveragesSettings, summarizeMovingAverages } from './indicators/moving-averages';
import {
    AUTO_FIB_ANCHOR_MODES,
    AUTO_FIB_BUILTIN_TEMPLATES,
    AUTO_FIB_COLOR_PALETTE,
    AUTO_FIB_EXTEND_BARS_MAX,
    AUTO_FIB_EXTEND_BARS_MIN,
    AUTO_FIB_EXTEND_MODES,
    AUTO_FIB_LABEL_SIDES,
    AUTO_FIB_LINE_STYLES,
    AUTO_FIB_LINE_WIDTHS,
    AUTO_FIB_LOOKBACK_MAX,
    AUTO_FIB_LOOKBACK_MIN,
    AUTO_FIB_MAX_LEVELS,
    AUTO_FIB_MAX_TEMPLATES,
    AUTO_FIB_MAX_ZONES,
    AUTO_FIB_OHLC_FIELDS,
    AUTO_FIB_RATIO_MAX,
    AUTO_FIB_RATIO_MIN,
    applyAutoFibTemplate,
    computeAutoFibonacci,
    extractAutoFibTemplateSettings,
    findAutoFibTemplate,
    formatFibRatio,
    normalizeAutoFibSettings,
    normalizeCustomFibTemplates,
    summarizeAutoFibonacci,
} from './indicators/auto-fibonacci';
import { DEFAULT_SWING_LEVEL_SETTINGS, SWING_LEVEL_TYPES, computeSwingLevels, normalizeSwingLevelSettings, summarizeSwingLevels } from './indicators/swing-levels';
import { InstrumentPicker } from './instrument-picker';
import { MagicPromptBox } from './magic-prompt';
import { QuoteLayer, QUOTE_PILL_EDGE } from './quote-layer';
import { QuickRing } from './quick-ring';
import { FastEntryDeck } from './fast-entry-deck';
import { TimeframePicker, formatTimeframeLabel } from './timeframe-picker';
import { isDark, palette } from './theme';
import { ChartTimezone, EXCHANGE_TIMEZONE_VALUE, isValidTimeZone, timeZoneDateParts, zoneOffsetLabel, zonedWallTimeToUtcMs } from './timezone';

const INITIAL_LIMIT = 300;
const HISTORY_LIMIT = 300;
const HISTORY_PREFETCH_BARS = 80;
const MAX_LOADED_CANDLES = 4200;
const TRIM_TARGET_CANDLES = 3000;
const TRIM_VIEWPORT_BUFFER = 350;
const COUNTDOWN_TICK_MS = 250;
const DRAW_DOCK_STORAGE_KEY = 'mijan:chart:draw-dock';
const DRAW_PROPS_POPUP = 'chart-drawing-properties';
const POSITION_RR_STORAGE_KEY = 'mijan:chart:position-rr-shortcuts';
const DEFAULT_POSITION_RR_SHORTCUTS = [1, 2, 3, 4];
const MAX_POSITION_RR_SHORTCUTS = 12;
const VOLUME_STORAGE_KEY = 'mijan:chart:volume';
const LEGEND_STORAGE_KEY = 'mijan:chart:legend';
const VIEW_MODE_STORAGE_KEY = 'mijan:chart:view-mode';
const VIEWPORT_STORAGE_KEY = 'mijan:chart:viewport';
const KEY_HINT_STORAGE_KEY = 'mijan:chart:key-hint-dismissed';
const ARROW_KEYS = new Set(['ArrowLeft', 'ArrowRight', 'ArrowUp', 'ArrowDown']);
const DRAWING_KEY_TAP_PX = 4;
const DRAWING_KEY_HOLD_PX_PER_SEC = 160;
const DRAWING_KEY_SHIFT_MULTIPLIER = 10;
const CHART_KEY_TAP_RATIO = 0.08;
const CHART_KEY_HOLD_RATIO_PER_SEC = 0.5;
const CHART_KEY_SHIFT_MULTIPLIER = 2;
const SELECTION_STORAGE_KEY = 'mijan:chart:selection';
const FAVORITES_STORAGE_KEY = 'mijan:chart:favorites';
const CANVAS_SETTINGS_STORAGE_KEY = 'mijan:chart:canvas-settings';
const CANVAS_SETTINGS_POPUP = 'chart-canvas-settings';
const LEVELS_STORAGE_KEY = 'mijan:chart:levels';
const LEVELS_STORAGE_VERSION_KEY = 'mijan:chart:levels:version';
const LEVELS_STORAGE_VERSION = '2';
const LEVELS_POPUP = 'chart-levels';
const FVG_STORAGE_KEY = 'mijan:chart:fvg';
const FVG_POPUP = 'chart-fvg';
const BLOCKS_STORAGE_KEY = 'mijan:chart:blocks';
const BLOCKS_STORAGE_VERSION_KEY = 'mijan:chart:blocks:version';
const BLOCKS_STORAGE_VERSION = '2';
const BLOCKS_POPUP = 'chart-blocks';
const MA_STORAGE_KEY = 'mijan:chart:moving-averages';
const MA_POPUP = 'chart-ma';
const AUTO_FIB_STORAGE_KEY = 'mijan:chart:auto-fib';
const AUTO_FIB_TEMPLATES_STORAGE_KEY = 'mijan:chart:auto-fib:templates';
const AUTO_FIB_POPUP = 'chart-auto-fib';
const DRAWINGS_POPUP = 'chart-drawings-list';
const MOBILE_INDICATORS_POPUP = 'chart-indicators';
const MOBILE_MORE_POPUP = 'chart-more-tools';
const REPLAY_POPUP = 'chart-replay';
const GOTO_POPUP = 'chart-goto';
const GOTO_HISTORY_LIMIT = 400;
const GOTO_MAX_FUTURE_BARS = 200;
const REPLAY_BASE_STEP_SECONDS = 60;
const REPLAY_WIDGET_STORAGE_KEY = 'mijan:chart:replay-widget';
const REPLAY_WIDGET_BASE_WIDTH = 280;
const REPLAY_WIDGET_MIN_WIDTH = 210;
const REPLAY_WIDGET_MAX_WIDTH = 420;
const DRAWING_LIST_TOOL_LABELS = {
    trend_line: 'Trend line',
    horizontal_line: 'Horizontal line',
    vertical_line: 'Vertical line',
    price_range: 'Price range',
    long_position: 'Long position',
    short_position: 'Short position',
    fib_retracement: 'Fib retracement',
    rectangle: 'Rectangle',
    circle: 'Ellipse',
    brush: 'Pencil',
    pin_point: 'Pin point',
    fvg_zone: 'FVG zone',
    candle_marker: 'Candle marker',
    text: 'Text note',
};
const ICON_EYE = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2.5 12S6 5.5 12 5.5 21.5 12 21.5 12 18 18.5 12 18.5 2.5 12 2.5 12Z" /><circle cx="12" cy="12" r="3" /></svg>';
const ICON_EYE_OFF = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 3l18 18" /><path d="M10.6 6.1A10.6 10.6 0 0 1 12 6c6 0 9.5 6 9.5 6a17.5 17.5 0 0 1-2.7 3.4M6.7 7.6C4.2 9.2 2.5 12 2.5 12S6 18 12 18c1 0 1.9-.1 2.8-.4" /><path d="M9.9 9.9a3 3 0 0 0 4.2 4.2" /></svg>';
const ICON_LOCK = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="5" y="10.5" width="14" height="10" rx="2.2" /><path d="M8.5 10.5V7.8a3.5 3.5 0 0 1 7 0v2.7" /></svg>';
const ICON_UNLOCK = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="5" y="10.5" width="14" height="10" rx="2.2" /><path d="M8.5 10.5V7.8a3.5 3.5 0 0 1 6.4-2" /></svg>';
const ICON_TRASH = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 7h16" /><path d="M9 7V4.5h6V7" /><path d="M6.5 7l.9 12.5h9.2L17.5 7" /><path d="M10 11v5M14 11v5" /></svg>';
const DEFAULT_CANVAS_SETTINGS = Object.freeze({
    showTimer: true,
    showSpread: true,
    showAsk: true,
    showBid: true,
    upColor: null,
    downColor: null,
});
const CANDLE_COLOR_PRESETS = [
    { id: 'classic', label: 'Classic', up: '#10b981', down: '#ef4444' },
    { id: 'mint', label: 'Mint', up: '#2dd4bf', down: '#fb7185' },
    { id: 'ocean', label: 'Ocean', up: '#38bdf8', down: '#f97316' },
    { id: 'violet', label: 'Violet', up: '#8b5cf6', down: '#f472b6' },
];
const QUOTE_CARD_GAP = 28;
const DEFAULT_FOCUS_BARS = 140;
const MIN_FOCUS_BARS = 12;
const DEFAULT_BAR_SPACING = 10;
const DEFAULT_RIGHT_BARS = 5;
const QUOTE_BID_COLOR = '#f43f5e';
const QUOTE_ASK_COLOR = '#10b981';
const QUOTE_LINE_WIDTH = 2;

const TIMEZONE_POPULAR = [
    'Asia/Kolkata',
    'Asia/Bahrain',
    'Asia/Dubai',
    'Asia/Riyadh',
    'Asia/Qatar',
    'Asia/Kuwait',
    'Asia/Muscat',
    'Asia/Karachi',
    'Asia/Dhaka',
    'Asia/Kathmandu',
    'Asia/Singapore',
    'Asia/Tokyo',
    'Europe/London',
    'Europe/Athens',
    'Europe/Berlin',
    'America/New_York',
    'America/Chicago',
    'America/Los_Angeles',
    'Australia/Sydney',
    'Pacific/Apia',
];

function escapeHtml(value) {
    return String(value ?? '')
        .replaceAll('&', '&amp;')
        .replaceAll('<', '&lt;')
        .replaceAll('>', '&gt;')
        .replaceAll('"', '&quot;')
        .replaceAll("'", '&#39;');
}

function pad2(value) {
    return String(Math.floor(value)).padStart(2, '0');
}

function timeframeTokenSeconds(token) {
    const match = /^(\d+)([smMhHdDwWyY])$/.exec(String(token || '').trim());

    if (!match) {
        return 0;
    }

    const rawUnit = match[2];
    const unit = rawUnit === 'M' ? 'M' : (rawUnit.toLowerCase() === 'y' ? 'Y' : rawUnit.toLowerCase());
    const unitSeconds = { s: 1, m: 60, h: 3600, d: 86400, w: 604800, M: 2592000, Y: 31536000 };

    return parseInt(match[1], 10) * (unitSeconds[unit] || 0);
}

function isHexColor(value) {
    return typeof value === 'string' && /^#[0-9a-fA-F]{6}$/.test(value);
}

function rgbaFromHex(hex, alpha) {
    if (!isHexColor(hex)) {
        return hex;
    }

    const int = parseInt(hex.slice(1), 16);

    return `rgba(${(int >> 16) & 255}, ${(int >> 8) & 255}, ${int & 255}, ${alpha})`;
}

/**
 * One chart workspace = toolbar + quote strip + OHLC legend + lightweight-charts canvas.
 *
 * Handles instrument / timeframe switching, lazy history loading, live candle polling,
 * candle close countdown, bid/ask price lines, crosshair OHLC legend, theme sync and fullscreen.
 */
export class ChartWorkspace {
    constructor(root) {
        this.root = root;
        this.config = JSON.parse(root.dataset.chartConfig || '{}');
        this.specialFeatures = Array.isArray(this.config.special_features)
            ? this.config.special_features.map(String)
            : null;
        this.timezoneUrl = this.config.timezone_url || '/chart/data/timezone';
        this.timezone = new ChartTimezone({ profile: this.config.timezone?.profile || 'auto' });
        this.timezoneOptions = Array.isArray(this.config.timezones)
            ? this.config.timezones.map(String).filter((zone) => isValidTimeZone(zone))
            : ['UTC'];
        this.timezoneMenuOpen = false;
        this.dataUrl = this.config.dataUrl || '/chart/data/candles';
        this.liveUrl = this.config.liveUrl || '/chart/data/live';
        this.replayUrl = this.config.replayUrl || '/chart/data/replay';
        this.replayBoundsUrl = this.config.replayBoundsUrl || '/chart/data/replay/bounds';
        this.replayAvailabilityUrl = this.config.replayAvailabilityUrl || '/chart/data/replay/availability';
        this.aiChatUrl = this.config.aiChatUrl || '/ai/chat';
        this.digits = 2;

        this.canvasEl = root.querySelector('[data-chart-canvas]');
        this.instrumentPicker = null;
        this.timeframePicker = null;
        this.legendEl = root.querySelector('[data-chart-legend]');
        this.legendBarEl = root.querySelector('[data-chart-legend-bar]');
        this.aiMascotEl = root.querySelector('[data-ai-mascot]');
        this.loadingEl = root.querySelector('[data-chart-loading]');
        this.historyLoadingEl = root.querySelector('[data-chart-history-loading]');
        this.historyLoadingLabelEl = root.querySelector('[data-chart-history-loading-label]');
        this.errorEl = root.querySelector('[data-chart-error]');
        this.fsButton = root.querySelector('[data-chart-fullscreen]');
        this.canvasSettingsBtn = root.querySelector('[data-chart-canvas-settings-toggle]');
        this.levelsToggleBtn = root.querySelector('[data-chart-levels-toggle]');
        this.levelsEnabledEl = root.querySelector('[data-chart-levels-enabled]');
        this.levelsMarkInputs = Array.from(root.querySelectorAll('[data-chart-levels-mark]'));
        this.levelsLineInputs = Array.from(root.querySelectorAll('[data-chart-levels-line]'));
        this.levelsColorInputs = Array.from(root.querySelectorAll('[data-chart-levels-color]'));
        this.levelsLabelInputs = Array.from(root.querySelectorAll('[data-chart-levels-label]'));
        this.levelsCountEls = Array.from(root.querySelectorAll('[data-chart-levels-count]'));
        this.levelsGreyUsedEl = root.querySelector('[data-chart-levels-grey-used]');
        this.levelsShowUsedEl = root.querySelector('[data-chart-levels-show-used]');
        this.levelsUsedColorEl = root.querySelector('[data-chart-levels-used-color]');
        this.levelsUsedLabelEl = root.querySelector('[data-chart-levels-used-label]');
        this.levelsOpacityEl = root.querySelector('[data-chart-levels-opacity]');
        this.levelsOpacityValueEl = root.querySelector('[data-chart-levels-opacity-value]');
        this.levelsSummaryEl = root.querySelector('[data-chart-levels-summary]');
        this.levelsResetBtn = root.querySelector('[data-chart-levels-reset]');
        this.levelsState = normalizeSwingLevelSettings(null);
        this.swingLevels = [];
        this.fvgToggleBtn = root.querySelector('[data-chart-fvg-toggle]');
        this.fvgEnabledEl = root.querySelector('[data-chart-fvg-enabled]');
        this.fvgTypeInputs = Array.from(root.querySelectorAll('[data-chart-fvg-type]'));
        this.fvgColorInputs = Array.from(root.querySelectorAll('[data-chart-fvg-color]'));
        this.fvgLabelInputs = Array.from(root.querySelectorAll('[data-chart-fvg-label]'));
        this.fvgCountEls = Array.from(root.querySelectorAll('[data-chart-fvg-count]'));
        this.fvgMidlineEl = root.querySelector('[data-chart-fvg-midline]');
        this.fvgUnmitigatedEl = root.querySelector('[data-chart-fvg-unmitigated]');
        this.fvgGreyUsedEl = root.querySelector('[data-chart-fvg-grey-used]');
        this.fvgShowUsedEl = root.querySelector('[data-chart-fvg-show-used]');
        this.fvgUsedColorEl = root.querySelector('[data-chart-fvg-used-color]');
        this.fvgUsedLabelEl = root.querySelector('[data-chart-fvg-used-label]');
        this.fvgFillOpacityEl = root.querySelector('[data-chart-fvg-fill-opacity]');
        this.fvgFillOpacityValueEl = root.querySelector('[data-chart-fvg-fill-opacity-value]');
        this.fvgSummaryEl = root.querySelector('[data-chart-fvg-summary]');
        this.fvgResetBtn = root.querySelector('[data-chart-fvg-reset]');
        this.fvgState = normalizeFvgSettings(null);
        this.fvgZones = [];
        this.blocksToggleBtn = root.querySelector('[data-chart-blocks-toggle]');
        this.blocksEnabledEl = root.querySelector('[data-chart-blocks-enabled]');
        this.blocksTypeInputs = Array.from(root.querySelectorAll('[data-chart-blocks-type]'));
        this.blocksColorInputs = Array.from(root.querySelectorAll('[data-chart-blocks-color]'));
        this.blocksLabelInputs = Array.from(root.querySelectorAll('[data-chart-blocks-label]'));
        this.blocksCountEls = Array.from(root.querySelectorAll('[data-chart-blocks-count]'));
        this.blocksMidlineEl = root.querySelector('[data-chart-blocks-midline]');
        this.blocksUnmitigatedEl = root.querySelector('[data-chart-blocks-unmitigated]');
        this.blocksGreyUsedEl = root.querySelector('[data-chart-blocks-grey-used]');
        this.blocksShowUsedEl = root.querySelector('[data-chart-blocks-show-used]');
        this.blocksUsedColorEl = root.querySelector('[data-chart-blocks-used-color]');
        this.blocksUsedLabelEl = root.querySelector('[data-chart-blocks-used-label]');
        this.blocksFillOpacityEl = root.querySelector('[data-chart-blocks-fill-opacity]');
        this.blocksFillOpacityValueEl = root.querySelector('[data-chart-blocks-fill-opacity-value]');
        this.blocksSummaryEl = root.querySelector('[data-chart-blocks-summary]');
        this.blocksResetBtn = root.querySelector('[data-chart-blocks-reset]');
        this.blocksState = normalizeBlockSettings(null);
        this.blockZones = [];
        this.maToggleBtn = root.querySelector('[data-chart-ma-toggle]');
        this.maEnabledEl = root.querySelector('[data-chart-ma-enabled]');
        this.maSummaryEl = root.querySelector('[data-chart-ma-summary]');
        this.maListEl = root.querySelector('[data-chart-ma-list]');
        this.maEmptyEl = root.querySelector('[data-chart-ma-empty]');
        this.maAddBtn = root.querySelector('[data-chart-ma-add]');
        this.maResetBtn = root.querySelector('[data-chart-ma-reset]');
        this.maState = normalizeMovingAveragesSettings(null);
        this.maSeries = new Map();
        this.maValues = new Map();
        this.maRenderKey = '';
        this.fibToggleBtn = root.querySelector('[data-chart-fib-toggle]');
        this.fibEnabledEl = root.querySelector('[data-chart-fib-enabled]');
        this.fibSummaryEl = root.querySelector('[data-chart-fib-summary]');
        this.fibLookbackEl = root.querySelector('[data-chart-fib-lookback]');
        this.fibLookbackChips = Array.from(root.querySelectorAll('[data-chart-fib-lookback-chip]'));
        this.fibSourceTimeframeEl = root.querySelector('[data-chart-fib-source-timeframe]');
        this.fibAnchorModeEl = root.querySelector('[data-chart-fib-anchor-mode]');
        this.fibPairWrapEl = root.querySelector('[data-chart-fib-pair-wrap]');
        this.fibFromFieldEl = root.querySelector('[data-chart-fib-from-field]');
        this.fibToFieldEl = root.querySelector('[data-chart-fib-to-field]');
        this.fibOhlcEl = root.querySelector('[data-chart-fib-ohlc]');
        this.fibShowLabelsEl = root.querySelector('[data-chart-fib-show-labels]');
        this.fibShowRatiosEl = root.querySelector('[data-chart-fib-show-ratios]');
        this.fibShowPricesEl = root.querySelector('[data-chart-fib-show-prices]');
        this.fibExtendModeEl = root.querySelector('[data-chart-fib-extend-mode]');
        this.fibExtendBarsEl = root.querySelector('[data-chart-fib-extend-bars]');
        this.fibExtendBarsWrapEl = root.querySelector('[data-chart-fib-extend-bars-wrap]');
        this.fibLabelSideEl = root.querySelector('[data-chart-fib-label-side]');
        this.fibSwingLineEl = root.querySelector('[data-chart-fib-swing-line]');
        this.fibSwingMarkersEl = root.querySelector('[data-chart-fib-swing-markers]');
        this.fibLevelsListEl = root.querySelector('[data-chart-fib-levels-list]');
        this.fibLevelsEmptyEl = root.querySelector('[data-chart-fib-levels-empty]');
        this.fibAddLevelBtn = root.querySelector('[data-chart-fib-add-level]');
        this.fibZonesListEl = root.querySelector('[data-chart-fib-zones-list]');
        this.fibZonesEmptyEl = root.querySelector('[data-chart-fib-zones-empty]');
        this.fibAddZoneBtn = root.querySelector('[data-chart-fib-add-zone]');
        this.fibTemplatesWrapEl = root.querySelector('[data-chart-fib-templates]');
        this.fibTemplateNameEl = root.querySelector('[data-chart-fib-template-name]');
        this.fibSaveTemplateBtn = root.querySelector('[data-chart-fib-save-template]');
        this.fibTemplateMessageEl = root.querySelector('[data-chart-fib-template-message]');
        this.fibResetBtn = root.querySelector('[data-chart-fib-reset]');
        this.fibState = normalizeAutoFibSettings(null);
        this.fibCustomTemplates = [];
        this.fibModel = null;
        this.fibActiveCache = false;
        this.fibSourceCandles = [];
        this.fibSourceLoadedKey = null;
        this.fibSourceLoadedLookback = 0;
        this.fibSourceExhausted = false;
        this.fibSourceRequestKey = null;
        this.fibSourceRequestLimit = 0;
        this.fibSourceLoading = false;
        this.fibSourceError = null;
        this.fibSourceErrorKey = null;
        this.fibSourceSeq = 0;
        this.fibSourceAbort = null;
        this.fibSourceNextRefreshAt = null;
        this.replayToggleBtn = root.querySelector('[data-chart-replay-toggle]');
        this.replayBarEl = root.querySelector('[data-chart-replay-bar]');
        this.replayDragHandle = root.querySelector('[data-chart-replay-drag]');
        this.replayResizeHandle = root.querySelector('[data-chart-replay-resize]');
        this.replayPlayLabelEl = root.querySelector('[data-chart-replay-play-label]');
        this.replayWidgetDrag = null;
        this.replayWidgetResize = null;
        this.replayWidgetResizeObserver = null;
        this.onReplayWidgetDragMove = null;
        this.onReplayWidgetDragEnd = null;
        this.onReplayWidgetResizeMove = null;
        this.onReplayWidgetResizeEnd = null;
        this.replayAtInput = root.querySelector('[data-chart-replay-at]');
        this.replayMsInput = root.querySelector('[data-chart-replay-ms]');
        this.replayMsWrapEl = root.querySelector('[data-chart-replay-ms-wrap]');
        this.replayBadgeLabelEl = root.querySelector('[data-chart-replay-badge-label]');
        this.replayRangeEl = root.querySelector('[data-chart-replay-range]');
        this.replayErrorEl = root.querySelector('[data-chart-replay-error]');
        this.replayAvailabilityEl = root.querySelector('[data-chart-replay-availability]');
        this.replayUseNearestBtn = root.querySelector('[data-chart-replay-use-nearest]');
        this.replayTypeNoteEl = root.querySelector('[data-chart-replay-type-note]');
        this.replayAvailabilityTimer = null;
        this.replayAvailabilitySeq = 0;
        this.replayAvailability = null;
        this.replayStartBtn = root.querySelector('[data-chart-replay-start]');
        this.replayQuickBtns = Array.from(root.querySelectorAll('[data-chart-replay-quick]'));
        this.gotoToggleBtn = root.querySelector('[data-chart-goto-toggle]');
        this.gotoAtInput = root.querySelector('[data-chart-goto-at]');
        this.gotoSubmitBtn = root.querySelector('[data-chart-goto-submit]');
        this.gotoSubmitLabelEl = root.querySelector('[data-chart-goto-submit-label]');
        this.gotoTzEl = root.querySelector('[data-chart-goto-tz]');
        this.gotoHintEl = root.querySelector('[data-chart-goto-hint]');
        this.gotoErrorEl = root.querySelector('[data-chart-goto-error]');
        this.gotoBusy = false;
        this.gotoAbort = null;
        this.historyJumpSeq = 0;
        this.historyJumpGuardUntil = 0;
        this.replayPlayBtn = root.querySelector('[data-chart-replay-play]');
        this.replayStepBtn = root.querySelector('[data-chart-replay-step]');
        this.replaySpeedSelect = root.querySelector('[data-chart-replay-speed]');
        this.replayTimeEl = root.querySelector('[data-chart-replay-time]');
        this.replayCountdownEl = root.querySelector('[data-chart-replay-countdown]');
        this.replayExitBtn = root.querySelector('[data-chart-replay-exit]');
        this.replayState = {
            active: false,
            playing: false,
            busy: false,
            mode: 'time',
            speed: 1,
            cursor: null,
            cursorMs: null,
            nextTimeMs: null,
            bucketStart: null,
            bucketEnd: null,
            bucketStartMs: null,
            bucketEndMs: null,
            remainingSeconds: 0,
            partial: false,
            atEnd: false,
            bounds: null,
            boundsLoading: null,
            boundsLoadingKey: null,
            timer: null,
            uiTimer: null,
            requestSeq: 0,
            abort: null,
        };
        this.fsExpandIcon = root.querySelector('[data-chart-fs-expand]');
        this.fsCollapseIcon = root.querySelector('[data-chart-fs-collapse]');
        this.volumeToggleBtn = root.querySelector('[data-chart-volume-toggle]');
        this.volumeVisible = true;
        this.legendToggleBtn = root.querySelector('[data-chart-legend-toggle]');
        this.legendVisible = true;
        this.canvasSettings = { ...DEFAULT_CANVAS_SETTINGS };
        this.canvasEls = null;
        this.canvasSettingsPoint = null;
        this.favorites = { enabled: false, tools: [], x: null, y: null };
        this.favoritesEls = null;
        this.favoriteButtons = [];
        this.favoritesDrag = null;
        this.onFavoritesDragMove = null;
        this.onFavoritesDragEnd = null;
        this.quickRing = null;
        this.toolbarEl = root.querySelector('[data-chart-toolbar]');
        this.toolbarScrollEl = root.querySelector('[data-chart-toolbar-scroll]');
        this.toolbarIndicatorsEl = root.querySelector('[data-chart-toolbar-indicators]');
        this.toolbarPrevBtn = root.querySelector('[data-chart-toolbar-prev]');
        this.toolbarNextBtn = root.querySelector('[data-chart-toolbar-next]');
        this.mobileIndicatorsBtn = root.querySelector('[data-chart-indicators-toggle]');
        this.mobileIndicatorsCountEl = root.querySelector('[data-chart-indicators-count]');
        this.moreToggleBtn = root.querySelector('[data-chart-more-toggle]');
        this.indicatorsSheetEl = root.querySelector('[data-chart-indicators-sheet]');
        this.moreToolsEl = root.querySelector('[data-chart-more-tools]');
        this.compactToolbarQuery = window.matchMedia ? window.matchMedia('(max-width: 640px), (max-width: 1024px) and (max-height: 480px)') : null;
        document.documentElement.classList.add('chart-page-active');
        this.onToolbarResize = null;
        this.chartInteractionEnabled = true;
        this.chartPanPointerId = null;
        this.chartPanMoveHandler = null;
        this.chartPanEndHandler = null;
        this.onChartPanPointerDown = null;
        this.onChartPanWindowBlur = null;
        this.arrowMove = null;
        this.onArrowKeyup = null;
        this.onArrowWindowBlur = null;
        this.keyHintEl = root.querySelector('[data-chart-key-hint]');
        this.keyHintTextEl = root.querySelector('[data-chart-key-hint-text]');
        this.keyHintCloseEl = root.querySelector('[data-chart-key-hint-close]');
        this.keyHintTimer = null;
        this.keyHintContextKey = '';
        this.onKeyHintClose = null;
        this.keyHintDismissed = this.loadKeyHintDismissed();
        this.viewControlsEl = root.querySelector('[data-chart-view-controls]');
        this.jumpLatestBtn = root.querySelector('[data-chart-jump-latest]');
        this.modeControlsEl = root.querySelector('[data-chart-mode-controls]');
        this.modeToggleBtn = root.querySelector('[data-chart-view-mode-toggle]');
        this.modeWatchTimer = null;
        this.viewMode = 'auto';
        this.scrolledBack = false;
        this.gapTrackingReady = false;
        // Right-hand blank bars the Auto-follow view is currently anchored with, and the depth of
        // workspace-driven (non-user) range changes that must never flip `scrolledBack`.
        this.followRightBars = DEFAULT_RIGHT_BARS;
        this.followGuardDepth = 0;
        this.viewportReady = false;
        this.viewportSaveTimer = null;
        this.restorePending = false;
        this.restoreAlignTimer = null;
        this.countdown = null;
        this.countdownBucket = null;
        this.serverClockOffsetMs = 0;
        this.rangeSelectionFallbackTried = false;
        this.zeroPolledKey = null;
        this.viewAnimFrame = null;
        this.seriesPriceLineVisible = true;
        this.quoteLayer = null;
        this.quotePrices = null;

        this.drawingsUrl = this.config.drawingsUrl || '/chart/data/drawings';
        this.toolButtons = Array.from(root.querySelectorAll('[data-chart-tool]'));
        this.undoBtn = root.querySelector('[data-chart-draw-undo]');
        this.redoBtn = root.querySelector('[data-chart-draw-redo]');
        this.deleteBtn = root.querySelector('[data-chart-draw-delete]');
        this.propsBtn = root.querySelector('[data-chart-draw-props]');
        this.scopeBtn = root.querySelector('[data-chart-draw-scope]');
        this.scopeLabel = root.querySelector('[data-chart-draw-scope-label]');
        this.drawHintEl = root.querySelector('[data-chart-draw-hint]');
        this.drawToastEl = root.querySelector('[data-chart-draw-toast]');
        this.textEditorEl = root.querySelector('[data-chart-text-editor]');
        this.quickEditBar = root.querySelector('[data-chart-quick-edit]');
        this.quickEditPropsBtn = root.querySelector('[data-chart-quick-edit-properties]');
        this.quickEditVisibilityBtn = root.querySelector('[data-chart-quick-edit-visibility]');
        this.quickEditLockBtn = root.querySelector('[data-chart-quick-edit-lock]');
        this.quickEditDuplicateBtn = root.querySelector('[data-chart-quick-edit-duplicate]');
        this.quickEditDeleteBtn = root.querySelector('[data-chart-quick-edit-delete]');
        this.quickEditRect = null;
        this.quickEditKey = '';
        this.drawDockEl = root.querySelector('[data-chart-draw-dock]');
        this.drawToggleBtn = root.querySelector('[data-chart-draw-toggle]');
        this.drawDockScrollEl = root.querySelector('[data-chart-draw-dock-scroll]');
        this.drawDockCollapseIcon = root.querySelector('[data-chart-dock-collapse-icon]');
        this.drawDockExpandIcon = root.querySelector('[data-chart-dock-expand-icon]');
        this.drawDockHintEl = root.querySelector('[data-chart-dock-scrollhint]');
        this.dockResizeObserver = null;
        this.drawDockCompactQuery = window.matchMedia ? window.matchMedia('(max-width: 900px)') : null;
        this.drawDockCompact = this.drawDockCompactQuery ? this.drawDockCompactQuery.matches : false;
        this.onDrawDockViewportChange = null;
        this.drawDockOpen = true;
        this.drawToastTimer = null;
        this.engine = null;
        this.propsOpen = false;
        this.propEls = null;
        this.rrShortcuts = this.loadPositionRrShortcuts();
        this.onPopupClosed = null;
        this.drawingsToggleBtn = root.querySelector('[data-chart-drawings-toggle]');
        this.drawingsCountEl = root.querySelector('[data-chart-drawings-count]');
        this.drawingsPopupEl = root.querySelector('[data-chart-drawings-popup]');
        this.drawingsListEl = root.querySelector('[data-chart-drawings-list]');
        this.drawingsEmptyEl = root.querySelector('[data-chart-drawings-empty]');
        this.drawingsPopupCountEl = root.querySelector('[data-chart-drawings-popup-count]');
        this.drawingsBulkEl = root.querySelector('[data-chart-drawings-bulk]');
        this.drawingsToggleAllBtn = root.querySelector('[data-chart-drawings-toggle-all]');
        this.drawingsToggleAllLabel = root.querySelector('[data-chart-drawings-toggle-all-label]');
        this.drawingsLockAllBtn = root.querySelector('[data-chart-drawings-lock-all]');
        this.drawingsLockAllLabel = root.querySelector('[data-chart-drawings-lock-all-label]');
        this.drawingsDeleteAllBtn = root.querySelector('[data-chart-drawings-delete-all]');
        this.drawingsListSignature = '';
        this.drawingsFocusTimer = null;
        this.onDrawingsPopupClosed = null;
        this.onDrawingsListClick = null;

        // Desktop: the draw dock is a fixed full-height rail and is always open.
        // Phones / tablets: it stays a minimizable floating dock (saved state, default collapsed).
        if (this.drawDockCompact) {
            try {
                this.drawDockOpen = window.localStorage.getItem(DRAW_DOCK_STORAGE_KEY) === '1';
            } catch (error) {
                this.drawDockOpen = false;
            }
        }

        try {
            const savedVolume = window.localStorage.getItem(VOLUME_STORAGE_KEY);

            if (savedVolume === '0' || savedVolume === '1') {
                this.volumeVisible = savedVolume === '1';
            }
        } catch (error) {
            // Storage unavailable — keep the volume histogram on by default.
        }

        try {
            const savedLegend = window.localStorage.getItem(LEGEND_STORAGE_KEY);

            if (savedLegend === '0' || savedLegend === '1') {
                this.legendVisible = savedLegend === '1';
            }
        } catch (error) {
            // Storage unavailable — keep the OHLC legend visible by default.
        }

        try {
            const savedMode = window.localStorage.getItem(VIEW_MODE_STORAGE_KEY);

            if (savedMode === 'free' || savedMode === 'auto') {
                this.viewMode = savedMode;
            }
        } catch (error) {
            // Storage unavailable — default view mode is Auto.
        }

        this.instrument = this.config.default_instrument || null;
        this.timeframe = this.config.default_timeframe || '1m';
        this.timeframeToken = this.timeframe;
        this.candleType = 'time';
        this.candleSize = null;
        this.instrumentRestoredFromStorage = false;
        this.instrumentFallbackTried = false;

        this.candles = [];
        this.hasMore = false;
        this.hasMoreNewer = false;
        this.loadingOlder = false;
        this.loadingNewer = false;
        this.trimmedNewer = false;
        this.trimmedOlder = false;
        this.requestSeq = 0;
        this.abortController = null;
        this.expanded = false;

        this.liveEnabled = false;
        this.polling = false;
        this.pollTimer = null;
        this.lastLiveSyncAt = null;
        this.resumeSyncPending = false;
        this.onAppOnline = null;
        this.onAppPageShow = null;
        this.countdownTimer = null;
        this.lastZeroPollAt = 0;
        this.hoverCandle = null;
        this.bidLine = null;
        this.askLine = null;
        this.drawingAxisLines = [];
        this.drawingAxisSignature = '';
        this.pendingAxisLabels = [];
        this.axisLabelFrame = null;
        this.destroyed = false;

        this.onKeydown = (event) => {
            if (this.arrowMove) {
                this.arrowMove.shift = !!event.shiftKey;
            }

            if (this.handleArrowKeydown(event)) {
                return;
            }

            if (event.key !== 'Escape') {
                return;
            }

            if (this.timezoneMenuOpen) {
                this.closeTimezoneMenu();
                this.tzTriggerEl?.focus({ preventScroll: true });

                return;
            }

            if (this.instrumentPicker?.isOpen) {
                this.instrumentPicker.close({ focusTrigger: true });

                return;
            }

            if (this.timeframePicker?.isOpen) {
                this.timeframePicker.close({ focusTrigger: true });

                return;
            }

            const popupStore = window.Alpine?.store?.('popup');

            if (popupStore?.isOpen?.(REPLAY_POPUP)) {
                popupStore.close(REPLAY_POPUP);
                this.replayToggleBtn?.focus({ preventScroll: true });

                return;
            }

            if (popupStore?.isOpen?.(DRAWINGS_POPUP)) {
                popupStore.close(DRAWINGS_POPUP);
                this.drawingsToggleBtn?.focus({ preventScroll: true });

                return;
            }

            if (this.engine?.handleEscape?.()) {
                return;
            }

            if (this.expanded) {
                this.setExpanded(false);
            }
        };
        this.onFullscreenChange = () => {
            this.updateFullscreenIcon(document.fullscreenElement === this.root || this.expanded);
        };

        this.loadCanvasSettings();
        this.buildChart();
        this.setVolumeVisible(this.volumeVisible);
        this.initDrawingEngine();
        this.initLevels();
        this.initFvg();
        this.initBlocks();
        this.initMovingAverages();
        this.initAutoFibonacci();
        this.initReplay();
        this.initGotoDateTime();
        this.applySpecialFeatureAccess();
        this.initDrawingProperties();
        this.initCanvasSettings();
        this.initTimezonePicker();
        this.initMobileToolbar();
        this.initInstrumentPicker();
        this.initTimeframePicker();
        this.bindEvents();
        this.bindDrawingToolbar();
        this.initFavorites();
        this.quickRing = new QuickRing(this);
        this.fastEntryDeck = new FastEntryDeck(this);
        this.initViewControls();
        this.magicPrompt = new MagicPromptBox(this);
        this.initToolbar();
        this.syncToolbar();

        if (this.instrument) {
            this.loadInitial();
        } else {
            this.showError('Koi chart instrument available nahi hai. Pehle symbols seed karo ya dataset generate karo.');
        }
    }

    /** Auto mode = auto price scale + follow the latest candle; Free mode = manual scale, drag up/down freely. */
    get autoScroll() {
        return this.viewMode === 'auto';
    }

    get freeScale() {
        return this.viewMode === 'free';
    }

    buildChart() {
        const p = palette(isDark());

        this.chart = createChart(this.canvasEl, {
            autoSize: true,
            layout: {
                background: { type: ColorType.Solid, color: 'transparent' },
                textColor: p.text,
                fontFamily: "'Instrument Sans', ui-sans-serif, system-ui, sans-serif",
                fontSize: 11,
                attributionLogo: false,
            },
            grid: {
                vertLines: { color: p.grid },
                horzLines: { color: p.grid },
            },
            rightPriceScale: {
                borderColor: p.border,
                autoScale: !this.freeScale,
                scaleMargins: { top: 0.08, bottom: this.volumeVisible ? 0.26 : 0.08 },
            },
            timeScale: {
                borderColor: p.border,
                timeVisible: true,
                secondsVisible: false,
                rightOffset: 6,
                minBarSpacing: 1.5,
                // The workspace owns following the latest bar (Auto toggle), so the library must not shift on its own.
                shiftVisibleRangeOnNewBar: false,
                tickMarkFormatter: (time, tickMarkType, locale) => this.timezone.formatTickMark(time, tickMarkType, locale),
            },
            crosshair: {
                mode: CrosshairMode.Normal,
                vertLine: { color: p.crosshair, width: 1, style: LineStyle.Dashed, labelBackgroundColor: p.label },
                horzLine: { color: p.crosshair, width: 1, style: LineStyle.Dashed, labelBackgroundColor: p.label },
            },
            // vertTouchDrag must stay on: the library treats vertical drags on the price axis as page scroll otherwise.
            handleScroll: { mouseWheel: true, pressedMouseMove: true, horzTouchDrag: true, vertTouchDrag: true },
            handleScale: { axisPressedMouseMove: { time: true, price: true }, mouseWheel: true, pinch: true },
            localization: {
                priceFormatter: (price) => price.toFixed(this.digits),
                timeFormatter: (time) => this.timezone.formatCrosshair(time),
            },
        });

        const colors = this.candleColors();

        this.candleSeries = this.chart.addSeries(CandlestickSeries, {
            upColor: colors.up,
            downColor: colors.down,
            wickUpColor: colors.up,
            wickDownColor: colors.down,
            borderVisible: false,
            priceFormat: this.priceFormat(),
        });

        this.quoteLayer = new QuoteLayer(this.candleSeries, {
            prices: () => this.quotePrices,
            countdown: () => this.countdown,
            digits: () => this.digits,
            settings: () => this.canvasSettings,
        });
        this.candleSeries.attachPrimitive(this.quoteLayer);

        this.volumeSeries = this.chart.addSeries(HistogramSeries, {
            priceScaleId: 'volume',
            priceFormat: { type: 'volume' },
            lastValueVisible: false,
            priceLineVisible: false,
            visible: this.volumeVisible,
        });

        this.chart.priceScale('volume').applyOptions({ scaleMargins: { top: 0.82, bottom: 0 } });

        // Invisible whitespace-only series that projects future bucket timestamps so the bottom
        // time axis keeps drawing ticks/labels across the right-hand gap after the latest candle.
        this.futureTimeSeries = this.chart.addSeries(LineSeries, {
            visible: false,
            lastValueVisible: false,
            priceLineVisible: false,
            crosshairMarkerVisible: false,
            priceScaleId: 'right',
        });
        this.futureTimelineKey = '';

        this.updateTimezonePosition();
        this.chart.timeScale().subscribeSizeChange(() => this.updateTimezonePosition());

        if (typeof ResizeObserver !== 'undefined') {
            this.canvasResizeObserver = new ResizeObserver(() => {
                window.requestAnimationFrame(() => {
                    this.updateTimezonePosition();
                    this.updateToolbarScroll();
                });
            });
            this.canvasResizeObserver.observe(this.canvasEl);
        }
    }

    updateTimezonePosition() {
        if (!this.chart) {
            return;
        }

        const right = Math.round(this.chart.priceScale('right').width()) + 6;
        const bottom = Math.round(this.chart.timeScale().height()) + 8;

        if (this.viewControlsEl) {
            this.viewControlsEl.style.right = `${right}px`;
            this.viewControlsEl.style.bottom = `${bottom}px`;
        }

        if (this.restorePending && this.gapTrackingReady) {
            this.alignFollowingGap();
        }

        this.updateMascotAvoidance();
    }

    /**
     * The AI mascot floats over the bottom-right price-axis column. When the live price (or quote
     * lines) maps into that band, fade the mascot out so axis labels are never hidden underneath.
     */
    updateMascotAvoidance() {
        const mascot = this.aiMascotEl;

        if (!mascot || !this.chart || !this.candleSeries || !this.canvasEl) {
            return;
        }

        let avoid = false;

        try {
            const paneHeight = this.canvasEl.clientHeight - Math.round(this.chart.timeScale().height());
            const bandTop = paneHeight - 96;
            const prices = [];
            const last = this.candles[this.candles.length - 1];

            if (last) {
                prices.push(Number(last.close));
            }

            if (this.quotePrices) {
                prices.push(Number(this.quotePrices.bid), Number(this.quotePrices.ask));
            }

            for (const price of prices) {
                if (!Number.isFinite(price) || price <= 0) {
                    continue;
                }

                const y = this.candleSeries.priceToCoordinate(price);

                if (Number.isFinite(y) && y >= bandTop) {
                    avoid = true;

                    break;
                }
            }
        } catch (error) {
            avoid = false;
        }

        mascot.classList.toggle('is-axis-dodging', avoid);
    }

    priceFormat() {
        return { type: 'price', precision: this.digits, minMove: Math.pow(10, -this.digits) };
    }

    // ---------------------------------------------------------------- display timezone

    initTimezonePicker() {
        this.tzPickerEl = this.root.querySelector('[data-chart-timezone-picker]');
        this.tzTriggerEl = this.root.querySelector('[data-chart-timezone-trigger]');
        this.tzLabelEl = this.root.querySelector('[data-chart-timezone-label]');
        this.tzMenuEl = this.root.querySelector('[data-chart-timezone-menu]');
        this.tzSearchEl = this.root.querySelector('[data-chart-timezone-search]');
        this.tzListEl = this.root.querySelector('[data-chart-timezone-list]');
        this.replayTzLabelEl = this.root.querySelector('[data-chart-replay-tz-label]');

        if (!this.tzPickerEl || !this.tzTriggerEl) {
            return;
        }

        this.tzTriggerEl.addEventListener('click', (event) => {
            event.stopPropagation();

            if (this.timezoneMenuOpen) {
                this.closeTimezoneMenu();
            } else {
                this.openTimezoneMenu();
            }
        });

        this.tzSearchEl?.addEventListener('input', () => this.renderTimezoneOptions());
        this.tzMenuEl?.addEventListener('click', (event) => event.stopPropagation());

        this.onTimezoneOutsideClick = (event) => {
            if (this.timezoneMenuOpen && !this.tzPickerEl.contains(event.target)) {
                this.closeTimezoneMenu();
            }
        };
        document.addEventListener('click', this.onTimezoneOutsideClick);

        this.onProfileTimezoneUpdated = (event) => {
            const timezone = event?.detail?.timezone;

            if (!timezone || !this.timezone) {
                return;
            }

            const next = timezone === 'auto' ? 'auto' : (isValidTimeZone(timezone) ? timezone : 'auto');

            this.timezone.setMode('profile');
            this.timezone.setProfileZone(next);
            this.config.timezone = { ...(this.config.timezone || {}), profile: next };
            this.syncChartTimezone();
        };
        window.addEventListener('profile-updated', this.onProfileTimezoneUpdated);
    }

    openTimezoneMenu() {
        if (!this.tzMenuEl) {
            return;
        }

        this.timezoneMenuOpen = true;
        this.tzMenuEl.hidden = false;
        this.tzTriggerEl?.setAttribute('aria-expanded', 'true');
        this.tzTriggerEl?.classList.add('is-open');

        if (this.tzSearchEl) {
            this.tzSearchEl.value = '';
        }

        this.renderTimezoneOptions();
        this.positionTimezoneMenu();
        window.requestAnimationFrame(() => this.tzSearchEl?.focus({ preventScroll: true }));
    }

    /**
     * The dropdown is position: fixed and clamped inside the viewport so it never clips at 300px
     * width or at the bottom of a short landscape chart; it flips above the chip when space runs out.
     */
    positionTimezoneMenu() {
        if (!this.timezoneMenuOpen || !this.tzMenuEl || !this.tzTriggerEl) {
            return;
        }

        const trigger = this.tzTriggerEl.getBoundingClientRect();
        const margin = 8;
        const viewportW = window.innerWidth;
        const viewportH = window.innerHeight;
        const width = Math.min(288, viewportW - margin * 2);
        const left = Math.min(Math.max(margin, trigger.right - width), viewportW - width - margin);
        let maxHeight = Math.min(306, viewportH - margin * 2);
        let top = trigger.bottom + 4;
        const below = viewportH - top - margin;

        if (below < 220 && trigger.top - margin > below) {
            maxHeight = Math.min(306, trigger.top - margin - 4);
            top = Math.max(margin, trigger.top - 4 - maxHeight);
        } else {
            maxHeight = Math.min(306, Math.max(140, below));
        }

        Object.assign(this.tzMenuEl.style, {
            position: 'fixed',
            left: `${Math.round(left)}px`,
            top: `${Math.round(top)}px`,
            right: 'auto',
            width: `${Math.round(width)}px`,
            maxHeight: `${Math.round(maxHeight)}px`,
            zIndex: '80',
        });

        if (this.tzListEl) {
            this.tzListEl.style.maxHeight = `${Math.max(72, Math.round(maxHeight - 52))}px`;
        }
    }

    closeTimezoneMenu() {
        if (!this.timezoneMenuOpen) {
            return;
        }

        this.timezoneMenuOpen = false;

        if (this.tzMenuEl) {
            this.tzMenuEl.hidden = true;
        }

        this.tzTriggerEl?.setAttribute('aria-expanded', 'false');
        this.tzTriggerEl?.classList.remove('is-open');
    }

    timezoneEntries() {
        const now = Date.now();
        const exchangeZone = this.timezone.exchangeZone();
        const entries = [
            {
                value: 'auto',
                label: 'Auto — Device timezone',
                hint: `${this.timezone.deviceZone} · ${zoneOffsetLabel(this.timezone.deviceZone, now)}`,
            },
            {
                value: EXCHANGE_TIMEZONE_VALUE,
                label: `Exchange — ${exchangeZone}`,
                hint: `${this.timezone.instrumentMeta?.source_name || 'Source'} timezone · ${zoneOffsetLabel(exchangeZone, now)}`,
            },
            { value: 'UTC', label: 'UTC', hint: 'UTC+00:00' },
        ];
        const popular = TIMEZONE_POPULAR.filter((zone) => zone !== 'UTC' && this.timezoneOptions.includes(zone));
        const rest = this.timezoneOptions.filter((zone) => zone !== 'UTC' && !popular.includes(zone));

        for (const zone of [...popular, ...rest]) {
            entries.push({ value: zone, label: zone, hint: zoneOffsetLabel(zone, now) });
        }

        return entries;
    }

    renderTimezoneOptions() {
        if (!this.tzListEl) {
            return;
        }

        const query = String(this.tzSearchEl?.value || '').trim().toLowerCase();
        const selected = this.timezone.selectedValue();
        const entries = this.timezoneEntries();
        const matches = query === ''
            ? entries
            : entries.filter((entry) => `${entry.label} ${entry.value} ${entry.hint}`.toLowerCase().includes(query));
        const visible = matches.slice(0, 140);

        this.tzListEl.textContent = '';

        if (visible.length === 0) {
            const empty = document.createElement('p');
            empty.className = 'px-2.5 py-3 text-center text-[11px] font-semibold text-slate-400';
            empty.textContent = 'Koi timezone match nahi hua.';
            this.tzListEl.appendChild(empty);

            return;
        }

        visible.forEach((entry) => {
            const button = document.createElement('button');
            const isSelected = entry.value === selected;

            button.type = 'button';
            button.setAttribute('role', 'option');
            button.setAttribute('aria-selected', isSelected ? 'true' : 'false');
            button.dataset.chartTimezoneOption = entry.value;
            button.className = `flex w-full cursor-pointer items-center justify-between gap-2 rounded-lg px-2.5 py-1.5 text-left text-[11px] font-bold transition ${isSelected
                ? 'bg-emerald-50 text-emerald-700 dark:bg-emerald-500/15 dark:text-emerald-300'
                : 'text-slate-600 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-800'}`;

            const label = document.createElement('span');

            label.className = 'min-w-0 truncate';
            label.textContent = entry.label;

            const hint = document.createElement('span');

            hint.className = 'shrink-0 text-[10px] font-semibold text-slate-400 tabular-nums dark:text-slate-500';
            hint.textContent = entry.hint;

            button.append(label, hint);
            button.addEventListener('click', () => {
                this.applyTimezoneChoice(entry.value);
                this.closeTimezoneMenu();
                this.tzTriggerEl?.focus({ preventScroll: true });
            });
            this.tzListEl.appendChild(button);
        });

        if (matches.length > visible.length) {
            const note = document.createElement('p');

            note.className = 'px-2.5 py-2 text-center text-[10px] font-semibold text-slate-400';
            note.textContent = `+${matches.length - visible.length} more — search karke narrow karo`;
            this.tzListEl.appendChild(note);
        }
    }

    async applyTimezoneChoice(value) {
        if (!this.timezone) {
            return;
        }

        if (value === EXCHANGE_TIMEZONE_VALUE) {
            this.timezone.setMode('exchange');
            this.syncChartTimezone();

            return;
        }

        const previousMode = this.timezone.isExchangeMode() ? 'exchange' : 'profile';
        const previousProfile = this.timezone.profileZone;
        const nextProfile = value === 'auto' ? 'auto' : (isValidTimeZone(value) ? value : 'auto');

        this.timezone.setMode('profile');
        this.timezone.setProfileZone(nextProfile);
        this.syncChartTimezone();

        try {
            await updateProfileTimezone(this.timezoneUrl, nextProfile);
            this.config.timezone = { ...(this.config.timezone || {}), profile: nextProfile };
            this.syncTimezoneUi();
        } catch (error) {
            this.timezone.setProfileZone(previousProfile);
            this.timezone.setMode(previousMode);
            this.syncChartTimezone();
            this.showDrawToast('Timezone save nahi ho paya — dobara try karo.');
        }
    }

    syncChartTimezone() {
        if (!this.timezone) {
            return;
        }

        const intraday = this.candleType !== 'time' || this.timeframeSeconds() < 86400;
        const seconds = this.candleType !== 'time' || this.isSecondsTimeframe();

        this.timezone.setInstrument(this.instrumentMeta);
        this.timezone.setTimeframe({ intraday, seconds });

        const signature = `${this.timezone.selectedValue()}|${this.timezone.displayZone()}|${this.timezone.bucketZone()}|${intraday ? 1 : 0}|${seconds ? 1 : 0}`;

        if (this.chart && signature !== this.timezoneAppliedSignature) {
            this.timezoneAppliedSignature = signature;
            this.chart.applyOptions({
                localization: {
                    priceFormatter: (price) => price.toFixed(this.digits),
                    timeFormatter: (time) => this.timezone.formatCrosshair(time),
                },
                timeScale: {
                    secondsVisible: seconds,
                    tickMarkFormatter: (time, tickMarkType, locale) => this.timezone.formatTickMark(time, tickMarkType, locale),
                },
            });
            this.engine?.layer?.redraw?.();
        }

        this.syncTimezoneUi();
    }

    syncTimezoneUi() {
        if (!this.timezone) {
            return;
        }

        const fullChip = this.timezone.chipLabel();
        const chip = this.timezone.chipLabel({ compact: this.isCompactToolbar() });

        if (this.tzLabelEl) {
            this.tzLabelEl.textContent = chip;
        }

        if (this.tzTriggerEl) {
            this.tzTriggerEl.setAttribute('title', `Chart timezone: ${fullChip} — click to change`);
            this.tzTriggerEl.setAttribute('aria-label', `Chart timezone: ${fullChip}`);
        }

        if (this.replayTzLabelEl) {
            this.replayTzLabelEl.textContent = this.timezone.zoneDescription();
        }

        if (this.gotoTzEl) {
            this.gotoTzEl.textContent = this.gotoInputZoneDescription();
        }

        if (this.timezoneMenuOpen) {
            this.renderTimezoneOptions();
        }

        this.populateCanvasTimezoneOptions();

        if (this.propsOpen && this.propEls?.pointsEl) {
            this.propEls.coordSignature = null;
            this.syncPropsPanel();
        }
    }

    // ---------------------------------------------------------------- compact toolbar sheets (phones / short landscape)

    isCompactToolbar() {
        return this.compactToolbarQuery?.matches === true;
    }

    initMobileToolbar() {
        this.mobileIndicatorsBtn?.addEventListener('click', () => this.openMobileIndicatorsSheet());
        this.moreToggleBtn?.addEventListener('click', () => this.openMobileMoreSheet());

        this.indicatorsSheetEl?.querySelectorAll('[data-chart-indicators-open]').forEach((button) => {
            button.addEventListener('click', () => {
                const feature = button.dataset.chartIndicatorsOpen;
                const targets = { levels: this.levelsToggleBtn, fvg: this.fvgToggleBtn, blocks: this.blocksToggleBtn, ma: this.maToggleBtn, fib: this.fibToggleBtn };

                window.Alpine?.store?.('popup')?.close?.(MOBILE_INDICATORS_POPUP);
                this.mobileIndicatorsBtn?.setAttribute('aria-expanded', 'false');
                window.requestAnimationFrame(() => targets[feature]?.click());
            });
        });

        this.moreToolsEl?.querySelectorAll('[data-chart-more-action]').forEach((button) => {
            button.addEventListener('click', () => this.handleMoreToolAction(button.dataset.chartMoreAction));
        });

        this.onMobileSheetClosed = (event) => {
            if (event.detail === MOBILE_INDICATORS_POPUP) {
                this.mobileIndicatorsBtn?.setAttribute('aria-expanded', 'false');
            }

            if (event.detail === MOBILE_MORE_POPUP) {
                this.moreToggleBtn?.setAttribute('aria-expanded', 'false');
            }
        };
        window.addEventListener('popup-closed', this.onMobileSheetClosed);
    }

    openMobileIndicatorsSheet() {
        const store = window.Alpine?.store?.('popup');

        if (!store) {
            return;
        }

        this.syncMobileIndicatorsSheet();
        this.mobileIndicatorsBtn?.setAttribute('aria-expanded', 'true');
        store.open(MOBILE_INDICATORS_POPUP);
    }

    openMobileMoreSheet() {
        const store = window.Alpine?.store?.('popup');

        if (!store) {
            return;
        }

        this.syncMoreToolsSheet();
        this.moreToggleBtn?.setAttribute('aria-expanded', 'true');
        store.open(MOBILE_MORE_POPUP);
    }

    handleMoreToolAction(action) {
        const store = window.Alpine?.store?.('popup');

        if (!store) {
            return;
        }

        store.close(MOBILE_MORE_POPUP);
        this.moreToggleBtn?.setAttribute('aria-expanded', 'false');

        if (action === 'drawings') {
            window.requestAnimationFrame(() => this.drawingsToggleBtn?.click());
        } else if (action === 'canvas-settings') {
            window.requestAnimationFrame(() => this.openCanvasSettings());
        }
    }

    syncMobileIndicatorsSheet() {
        if (!this.indicatorsSheetEl) {
            return;
        }

        const map = { volume: this.volumeToggleBtn, levels: this.levelsToggleBtn, fvg: this.fvgToggleBtn, blocks: this.blocksToggleBtn, ma: this.maToggleBtn, fib: this.fibToggleBtn };
        let activeCount = 0;
        const isAllowed = (feature) => (feature === 'volume' || feature === 'ma' || feature === 'fib' ? true : this.isFeatureAllowed(feature));

        Object.entries(map).forEach(([feature, source]) => {
            const row = feature === 'volume'
                ? this.indicatorsSheetEl.querySelector('[data-chart-indicators-volume]')
                : this.indicatorsSheetEl.querySelector(`[data-chart-indicators-open="${feature}"]`);
            const state = this.indicatorsSheetEl.querySelector(`[data-chart-indicator-state="${feature}"]`);
            const allowed = isAllowed(feature);
            const on = allowed && (feature === 'volume' ? this.volumeVisible !== false : source?.getAttribute('aria-pressed') === 'true');

            if (on) {
                activeCount += 1;
            }

            if (row) {
                row.hidden = !allowed;
                row.classList.toggle('is-active', on);
                row.setAttribute('aria-pressed', on ? 'true' : 'false');
            }

            if (state) {
                state.textContent = on ? 'On' : 'Off';
            }
        });

        if (this.mobileIndicatorsCountEl) {
            this.mobileIndicatorsCountEl.hidden = activeCount === 0;
            this.mobileIndicatorsCountEl.textContent = String(activeCount);
        }

        if (this.mobileIndicatorsBtn) {
            const anyAllowed = Object.keys(map).some((feature) => isAllowed(feature));
            this.mobileIndicatorsBtn.style.display = anyAllowed ? '' : 'none';
        }
    }

    syncMoreToolsSheet() {
        if (!this.moreToolsEl) {
            return;
        }

        const countEl = this.moreToolsEl.querySelector('[data-chart-more-drawings-count]');

        if (countEl) {
            const raw = String(this.drawingsCountEl?.textContent || '').trim();
            const count = Number.parseInt(raw, 10) || 0;

            countEl.hidden = count === 0;
            countEl.textContent = raw !== '' ? raw : '0';
        }
    }

    initInstrumentPicker() {
        const instruments = [
            ...(this.config.symbols || []).map((symbol) => ({
                key: symbol.key,
                code: symbol.code,
                name: symbol.name || '',
                market_type: symbol.market_type || null,
                source: symbol.source || 'other',
                source_name: symbol.source_name || '',
                type: 'symbol',
                digits: Number(symbol.digits) || 2,
                badge: symbol.source_name || '',
                keywords: 'live symbol',
            })),
            ...(this.config.datasets || []).map((dataset) => ({
                key: dataset.key,
                code: dataset.code,
                name: dataset.name || '',
                market_type: dataset.market_type || 'synthetic',
                source: dataset.source || 'custom',
                source_name: dataset.source_name || '',
                type: 'dataset',
                digits: Number(dataset.digits) || 2,
                badge: 'Custom',
                keywords: 'dataset custom',
            })),
        ];

        this.instrumentPicker = new InstrumentPicker({
            root: this.root,
            instruments,
            allowedTypes: this.config.market_types || null,
            searchUrl: this.config.searchUrl || '/chart/data/search',
            onSelect: (key) => {
                if (this.instrument === key) {
                    return;
                }

                // A manual (Free) price range belongs to the previous instrument — start the new one auto-fitted.
                this.setViewMode('auto');
                this.instrument = key;
                this.instrumentRestoredFromStorage = false;
                this.instrumentFallbackTried = false;

                if (this.candleType === 'range') {
                    this.candleSize = null;
                }

                this.persistChartSelection();
                this.loadInitial();
            },
        });

        if (this.instrument) {
            this.instrumentPicker.setValue(this.instrument);
        }

        this.restoreChartInstrument();
    }

    initTimeframePicker() {
        this.timeframePicker = new TimeframePicker({
            root: this.root,
            initial: this.timeframe,
            limits: this.config.custom_timeframes?.limits || {},
            standards: this.config.timeframes || [],
            enabled: this.config.custom_timeframes?.enabled !== false,
            candleTypes: this.config.candle_types || {},
            digits: this.digits,
            price: this.referencePrice(),
            instrument: this.instrument,
            onSelect: (token) => this.selectTimeframe(token),
            onCandleTypeSelect: (type, size) => this.selectCandleType(type, size),
        });

        this.restoreChartSelection();
    }

    readChartSelection() {
        try {
            const raw = JSON.parse(window.localStorage.getItem(SELECTION_STORAGE_KEY) || 'null');

            return raw && typeof raw === 'object' && !Array.isArray(raw) ? raw : null;
        } catch (error) {
            return null;
        }
    }

    persistChartSelection() {
        try {
            const isMicro = this.isMicroCandleType();
            const size = Number(this.candleSize);
            const meta = this.instrumentMeta && this.instrumentMeta.key === this.instrument ? this.instrumentMeta : null;

            window.localStorage.setItem(SELECTION_STORAGE_KEY, JSON.stringify({
                v: 1,
                instrument: this.instrument,
                instrument_meta: meta,
                timeframe: this.timeframeToken || this.timeframe || '1m',
                candle_type: ['time', 'ticks', 'range'].includes(this.candleType) ? this.candleType : 'time',
                candle_size: isMicro && Number.isFinite(size) && size > 0 ? size : null,
            }));
        } catch (error) {
            // Storage unavailable — selection falls back to the config default on refresh.
        }
    }

    /**
     * Restores the last selected instrument after a page refresh. The saved key is applied
     * optimistically (boot config only embeds a small symbol set; any accessible symbol can
     * be the saved one) with its cached metadata for the trigger label; if the backend rejects
     * it on the first load (access revoked / symbol removed) loadInitial() falls back to the
     * default instrument.
     */
    restoreChartInstrument() {
        const saved = this.readChartSelection();
        const key = typeof saved?.instrument === 'string' ? saved.instrument.trim() : '';

        if (!/^(symbol|dataset):\d+$/.test(key)) {
            return;
        }

        const known = [...(this.config.symbols || []), ...(this.config.datasets || [])].find((entry) => entry.key === key) || null;
        const meta = known || (saved.instrument_meta && saved.instrument_meta.key === key ? saved.instrument_meta : null);

        if (key === this.instrument) {
            if (meta) {
                this.instrumentPicker?.setValue(key, meta);
            }

            return;
        }

        this.instrument = key;
        this.instrumentRestoredFromStorage = true;
        this.instrumentPicker?.setValue(key, meta);
    }

    /**
     * Restores the chart's last selected timeframe / candle mode after a page refresh.
     * Tokens are re-validated through the picker config (so disabled/limited custom sizes
     * fall back safely). Instrument-bound Range sizes are only restored when the saved
     * instrument still matches the current instrument; otherwise the saved time timeframe
     * is kept and the chart opens in normal time mode.
     */
    restoreChartSelection() {
        const saved = this.readChartSelection();

        if (!saved || !this.timeframePicker) {
            return;
        }

        let token = null;

        try {
            if (typeof saved.timeframe === 'string' && saved.timeframe.trim() !== '') {
                token = this.timeframePicker.resolveToken(saved.timeframe.trim());
            }
        } catch (error) {
            token = null;
        }

        if (!token) {
            return;
        }

        this.timeframe = token;
        this.timeframeToken = token;

        const type = String(saved.candle_type || 'time');
        const picker = this.timeframePicker;

        if (type === 'ticks' && picker.candleTypesConfig.ticks.enabled) {
            let size = Math.round(Number(saved.candle_size));

            if (!picker.isValidTicksValue(size)) {
                size = Math.round(Number(picker.candleTypesConfig.ticks.default));
            }

            if (picker.isValidTicksValue(size)) {
                this.candleType = 'ticks';
                this.candleSize = size;
            }

            return;
        }

        if (type === 'range' && picker.candleTypesConfig.range.enabled && String(saved.instrument || '') === String(this.instrument || '')) {
            if (saved.candle_size === null || saved.candle_size === undefined) {
                // Auto range size (after switching instruments in Range mode) — backend picks the base size.
                this.candleType = 'range';
                this.candleSize = null;

                return;
            }

            const size = Number(saved.candle_size);

            if (Number.isFinite(size) && size > 0) {
                this.candleType = 'range';
                this.candleSize = size;
            }
        }
    }

    isMicroCandleType() {
        return this.candleType === 'ticks' || this.candleType === 'range';
    }

    referencePrice() {
        const last = this.candles[this.candles.length - 1];

        if (last && Number(last.close) > 0) {
            return Number(last.close);
        }

        const bid = Number(this.quotePrices?.bid);
        const ask = Number(this.quotePrices?.ask);

        if (bid > 0 && ask > 0) {
            return (bid + ask) / 2;
        }

        return bid > 0 ? bid : 0;
    }

    selectCandleType(type, size = null) {
        const nextType = ['time', 'ticks', 'range'].includes(type) ? type : 'time';

        if (nextType === 'time') {
            if (this.candleType === 'time') {
                this.syncToolbar();

                return Promise.resolve();
            }

            this.candleType = 'time';
            this.candleSize = null;
            this.syncToolbar();
            this.persistChartSelection();

            if (this.replayState.active) {
                return this.exitReplay();
            }

            return this.loadInitial();
        }

        let nextSize = size;

        if (nextType === 'ticks') {
            nextSize = Math.max(1, Math.round(Number(nextSize) || Number(this.config.candle_types?.ticks?.default) || 100));
        } else if (nextType === 'range') {
            nextSize = Number(nextSize) > 0 ? Number(nextSize) : null;
        }

        if (
            this.candleType === nextType
            && this.candleSize !== null
            && nextSize !== null
            && Math.abs(Number(this.candleSize) - Number(nextSize)) < 1e-12
        ) {
            this.syncToolbar();

            return Promise.resolve();
        }

        this.candleType = nextType;
        this.candleSize = nextSize;
        this.syncToolbar();
        this.persistChartSelection();

        if (this.replayState.active) {
            return this.exitReplay();
        }

        return this.loadInitial();
    }

    selectTimeframe(token) {
        const next = String(token || '').trim();
        const previousTimeframe = this.timeframe;
        const wasMicro = this.candleType !== 'time';
        const replayWasMicro = this.isMicroReplayActive();

        if (wasMicro) {
            this.candleType = 'time';
            this.candleSize = null;
        }

        if (!next || (next === this.timeframe && !wasMicro)) {
            return Promise.resolve();
        }

        this.timeframe = next;
        this.timeframeToken = next;
        this.syncToolbar();
        this.persistChartSelection();

        if (this.replayState.active && this.instrument) {
            if (replayWasMicro) {
                return this.exitReplay();
            }

            const wasPlaying = this.replayState.playing;

            this.pauseReplay();

            // Minute+ replay reads base 1m candles by open time; when coming from a mid-minute
            // seconds cursor, advance to the next minute boundary so no unfinished 1m candle leaks.
            if (this.isSecondsTimeframe(previousTimeframe) && !this.isSecondsTimeframe(next)) {
                const cursor = Number(this.replayState.cursor);

                if (Number.isFinite(cursor) && cursor > 0) {
                    this.replayState.cursor = Math.ceil(cursor / REPLAY_BASE_STEP_SECONDS) * REPLAY_BASE_STEP_SECONDS;
                }
            }

            const loadAtSameCursor = () => this.loadReplaySnapshot({
                limit: INITIAL_LIMIT,
                asOf: this.replayState.cursor,
                initial: true,
            }).then(() => {
                if (wasPlaying && this.replayState.active) {
                    this.playReplay();
                }
            });

            if (this.isSecondsTimeframe(next)) {
                return this.loadReplayBounds(true).then((bounds) => {
                    const cursor = Number(this.replayState.cursor);
                    const inRange = bounds
                        && bounds.unit === 's'
                        && bounds.min !== null && bounds.min !== undefined
                        && bounds.max !== null && bounds.max !== undefined
                        && Number.isFinite(cursor)
                        && cursor >= Number(bounds.min)
                        && cursor <= Number(bounds.max) + 1;

                    if (!inRange) {
                        this.showDrawToast('Seconds replay history is time par available nahi hai — live seconds chart load kar rahe hain.');

                        return this.exitReplay();
                    }

                    return loadAtSameCursor();
                });
            }

            return loadAtSameCursor();
        }

        return this.loadInitial();
    }

    selectInstrument(key) {
        const next = String(key || '').trim();
        const known = [...(this.config.symbols || []), ...(this.config.datasets || [])].find((entry) => entry.key === next);

        if (!known && !/^(symbol|dataset):\d+$/.test(next)) {
            return Promise.reject(new Error(`Unknown instrument: ${next}`));
        }

        if (next === this.instrument) {
            return Promise.resolve();
        }

        if (this.replayState.active) {
            this.pauseReplay();
            this.stopReplayTimers();
            this.replayState.active = false;
            this.replayState.playing = false;
            this.replayState.atEnd = false;
            this.replayState.mode = 'time';
            this.replayState.cursor = null;
            this.replayState.cursorMs = null;
            this.replayState.nextTimeMs = null;
            this.replayState.bucketStartMs = null;
            this.replayState.bucketEndMs = null;
            this.syncReplayUi();
        }

        this.setViewMode('auto');
        this.instrument = next;
        this.instrumentRestoredFromStorage = false;
        this.instrumentFallbackTried = false;
        this.replayState.bounds = null;
        this.replayAtInput && (this.replayAtInput.value = '');
        this.instrumentPicker?.setValue(next, known);

        if (this.candleType === 'range') {
            this.candleSize = null;
        }

        this.persistChartSelection();

        return this.loadInitial();
    }

    // ---------------------------------------------------------------- AI action API (chart tool layer)

    /**
     * Snapshot of instrument / timeframe / visible candles / drawings that the Trader Bot can use
     * to plan markings. Returned objects are plain serializable data (safe to send to providers).
     */
    getChartContext({ includeDrawings = true } = {}) {
        const entries = [...(this.config.symbols || []), ...(this.config.datasets || [])];
        const instrumentMeta =
            this.instrumentMeta?.key === this.instrument
                ? this.instrumentMeta
                : entries.find((entry) => entry.key === this.instrument) || null;
        const last = this.candles[this.candles.length - 1] || null;
        let range = null;

        try {
            const raw = this.chart?.timeScale()?.getVisibleLogicalRange?.();
            range = raw ? { from: raw.from, to: raw.to } : null;
        } catch (error) {
            range = null;
        }

        const fromIndex = range ? Math.max(0, Math.ceil(range.from)) : null;
        const toIndex = range ? Math.min(this.candles.length - 1, Math.floor(range.to)) : null;
        const firstVisible = fromIndex !== null && fromIndex <= toIndex ? this.candles[fromIndex] : null;
        const lastVisible = toIndex !== null && toIndex >= fromIndex ? this.candles[toIndex] : null;

        return {
            instrument: this.instrument,
            instrumentMeta: instrumentMeta ? { ...instrumentMeta } : null,
            timeframe: this.timeframeToken || this.timeframe,
            timeframeMinutes: this.timeframeMinutes(),
            candleType: this.candleType,
            candleSize: this.candleSize,
            candleTypeLabel: this.timeframePicker?.selectionLabel ? this.timeframePicker.selectionLabel() : String(this.timeframeToken || this.timeframe || ''),
            digits: Number(this.digits) || 2,
            viewMode: this.viewMode,
            volumeVisible: !!this.volumeVisible,
            legendVisible: !!this.legendVisible,
            fullscreen: this.isFullscreenActive(),
            specialFeatures: this.specialFeatures,
            availableTimeframes: Array.isArray(this.config.timeframes) ? [...this.config.timeframes] : [],
            customTimeframes: {
                enabled: this.config.custom_timeframes?.enabled !== false,
                saved: this.timeframePicker?.saved ? [...this.timeframePicker.saved] : [],
                limits: this.config.custom_timeframes?.limits || {},
            },
            indicators: {
                levels: this.getIndicatorStateForAi('levels'),
                fvg: this.getIndicatorStateForAi('fvg'),
                blocks: this.getIndicatorStateForAi('blocks'),
            },
            replay: this.getReplayStateForAi(),
            candleCount: this.candles.length,
            latestCandle: last
                ? {
                    time: Number(last.time),
                    open: Number(last.open),
                    high: Number(last.high),
                    low: Number(last.low),
                    close: Number(last.close),
                    volume: Number(last.volume) || 0,
                }
                : null,
            firstVisibleCandleTime: firstVisible ? Number(firstVisible.time) : null,
            lastVisibleCandleTime: lastVisible ? Number(lastVisible.time) : null,
            visibleRange: range,
            selectedDrawingId: this.engine?.selectedId ?? null,
            activeTool: this.engine?.tool || 'cursor',
            canUndo: (this.engine?.undoStack?.length || 0) > 0,
            canRedo: (this.engine?.redoStack?.length || 0) > 0,
            drawings: includeDrawings ? this.listDrawingsForAi() : [],
        };
    }

    /**
     * OHLCV slice (oldest → newest) for deterministic local scanners / AI analysis.
     */
    getCandlesForAi(limit = 500) {
        const max = clamp(Math.floor(Number(limit) || 500), 1, 2000);

        return this.candles.slice(-max).map((candle) => ({
            time: Number(candle.time),
            open: Number(candle.open),
            high: Number(candle.high),
            low: Number(candle.low),
            close: Number(candle.close),
            volume: Number(candle.volume) || 0,
        }));
    }

    listDrawingsForAi(options = {}) {
        return this.engine?.listDrawings(options) || [];
    }

    /**
     * Plot one or many AI markings in a single undoable group. Each item follows the drawing
     * shape: { tool, points, settings?, timeframe?, label? }.
     */
    createDrawingsForAi(items, options = {}) {
        if (!this.engine) {
            return Promise.reject(new Error('Drawing engine is not ready.'));
        }

        const list = Array.isArray(items) ? items : [items];
        const source = options.source || 'ai';
        const groupId = options.group_id !== undefined
            ? options.group_id
            : `ai-${Date.now().toString(36)}-${Math.random().toString(36).slice(2, 7)}`;
        const prepared = list.map((item) => ({
            ...item,
            source: item?.source ?? source,
            group_id: item?.group_id !== undefined ? item.group_id : groupId,
        }));

        return this.engine.createDrawingsBatch(prepared, { ...options, source, group_id: groupId });
    }

    updateDrawingForAi(id, patch = {}) {
        if (!this.engine) {
            return Promise.reject(new Error('Drawing engine is not ready.'));
        }

        return this.engine.updateDrawingById(Number(id), patch);
    }

    async deleteDrawingsForAi(ids) {
        if (!this.engine) {
            throw new Error('Drawing engine is not ready.');
        }

        const snapshots = await this.engine.deleteDrawings(ids);

        return { deleted: snapshots.length, drawings: snapshots };
    }

    focusDrawingForAi(id) {
        if (!this.engine) {
            return Promise.reject(new Error('Drawing engine is not ready.'));
        }

        const drawing = this.engine.findDrawing(Number(id));

        if (!drawing) {
            return Promise.reject(new Error(`Drawing ${id} not found.`));
        }

        this.engine.select(drawing.id);

        try {
            const logicals = drawing.points
                .map((point) => this.engine.mapper.timeToLogical(point.time))
                .filter((value) => value !== null && Number.isFinite(value));
            const range = this.chart?.timeScale()?.getVisibleLogicalRange?.();

            if (logicals.length > 0 && range) {
                const span = Math.max(24, range.to - range.from);
                const center = (Math.min(...logicals) + Math.max(...logicals)) / 2;
                this.chart.timeScale().setVisibleLogicalRange({ from: center - span / 2, to: center + span / 2 });
            }
        } catch (error) {
            // Selection still works even if the range scroll fails.
        }

        return Promise.resolve(this.engine.listDrawings().find((item) => item.id === drawing.id) || null);
    }

    getViewStateForAi() {
        return {
            mode: this.viewMode === 'free' ? 'free' : 'auto',
            volume_visible: !!this.volumeVisible,
            legend_visible: !!this.legendVisible,
            scrolled_back: !!this.scrolledBack,
            fullscreen: this.isFullscreenActive(),
        };
    }

    isFullscreenActive() {
        return document.fullscreenElement === this.root || !!this.expanded;
    }

    getIndicatorStateForAi(indicator) {
        const map = {
            levels: { allowed: this.isFeatureAllowed('levels'), state: this.levelsState },
            fvg: { allowed: this.isFeatureAllowed('fvg'), state: this.fvgState },
            blocks: { allowed: this.isFeatureAllowed('blocks'), state: this.blocksState },
        };
        const key = String(indicator || '').toLowerCase();
        const entry = map[key];

        if (!entry) {
            throw new Error(`Unknown indicator "${indicator}". Valid indicators: levels, fvg, blocks.`);
        }

        let settings = {};

        try {
            settings = JSON.parse(JSON.stringify(entry.state || {}));
        } catch (error) {
            settings = {};
        }

        return { allowed: !!entry.allowed, settings };
    }

    configureIndicatorForAi(indicator, patch = {}) {
        const key = String(indicator || '').toLowerCase();

        if (!['levels', 'fvg', 'blocks', 'all'].includes(key)) {
            throw new Error(`Unknown indicator "${indicator}". Valid indicators: levels, fvg, blocks, all.`);
        }

        const source = patch && typeof patch === 'object' && !Array.isArray(patch) ? patch : {};
        const nestedSettings = source.settings && typeof source.settings === 'object' && !Array.isArray(source.settings)
            ? source.settings
            : {};
        const settings = { ...source, ...nestedSettings };
        const bool = (value) => (value === true || value === 'true' ? true : (value === false || value === 'false' ? false : undefined));

        if (key === 'all') {
            const enabled = bool(settings.enabled);
            const reset = bool(settings.reset) === true;

            if (enabled === undefined && !reset) {
                throw new Error('indicator "all" requires enabled true or false (e.g. enabled:false for Clean kro / sab overlays band), or reset:true for defaults.');
            }

            const indicators = {};

            for (const one of ['levels', 'fvg', 'blocks']) {
                if (!this.isFeatureAllowed(one)) {
                    indicators[one] = { allowed: false, enabled: false };

                    continue;
                }

                const patch = reset
                    ? { ...(enabled !== undefined ? { enabled } : {}), reset: true }
                    : { enabled };
                const result = this.configureIndicatorForAi(one, patch);
                indicators[one] = { allowed: result.allowed, enabled: result.settings?.enabled === true };
            }

            return { indicator: 'all', enabled: enabled ?? null, reset, indicators };
        }

        if (!this.isFeatureAllowed(key)) {
            throw new Error(`${key} indicator is not enabled for this account.`);
        }

        const clean = {};
        const globalKeys = key === 'levels'
            ? ['enabled', 'greyUsed', 'showUsed', 'usedColor', 'usedLabel', 'opacity']
            : ['enabled', 'midline', 'unmitigatedOnly', 'greyUsed', 'showUsed', 'usedColor', 'usedLabel', 'fillOpacity'];

        for (const field of globalKeys) {
            if (!Object.prototype.hasOwnProperty.call(settings, field) || settings[field] === undefined) {
                continue;
            }

            if (['enabled', 'greyUsed', 'showUsed', 'midline', 'unmitigatedOnly'].includes(field)) {
                const parsed = bool(settings[field]);

                if (parsed !== undefined) {
                    clean[field] = parsed;
                }
            } else {
                clean[field] = settings[field];
            }
        }

        if (Object.prototype.hasOwnProperty.call(source, 'enabled') && source.enabled !== undefined && clean.enabled === undefined) {
            const parsed = bool(source.enabled);

            if (parsed !== undefined) {
                clean.enabled = parsed;
            }
        }

        if (settings.types !== undefined) {
            if (!settings.types || typeof settings.types !== 'object' || Array.isArray(settings.types)) {
                throw new Error('types must be an object keyed by indicator type.');
            }

            const typeDefs = key === 'levels' ? SWING_LEVEL_TYPES : key === 'fvg' ? FVG_TYPES : BLOCK_TYPES;
            const valid = Object.fromEntries(typeDefs.map((item) => [item.key, item]));
            const cleanTypes = {};

            for (const [typeKey, rawPatch] of Object.entries(settings.types)) {
                if (!valid[typeKey]) {
                    throw new Error(`Unknown ${key} type "${typeKey}". Valid types: ${Object.keys(valid).join(', ')}.`);
                }

                const item = {};
                const raw = rawPatch && typeof rawPatch === 'object' && !Array.isArray(rawPatch) ? rawPatch : {};

                if (rawPatch === true || rawPatch === false) {
                    if (key === 'levels') {
                        item.mark = rawPatch;
                        item.line = rawPatch;
                    } else {
                        item.visible = rawPatch;
                    }
                } else if (raw && typeof raw === 'object') {
                    if (key === 'levels') {
                        if (raw.visible !== undefined) {
                            const parsed = bool(raw.visible);

                            if (parsed !== undefined) {
                                if (raw.mark === undefined) item.mark = parsed;
                                if (raw.line === undefined) item.line = parsed;
                            }
                        }

                        for (const field of ['mark', 'line']) {
                            if (raw[field] !== undefined) {
                                const parsed = bool(raw[field]);

                                if (parsed !== undefined) item[field] = parsed;
                            }
                        }
                    } else if (raw.visible !== undefined) {
                        const parsed = bool(raw.visible);

                        if (parsed !== undefined) item.visible = parsed;
                    }

                    if (raw.color !== undefined) item.color = raw.color;
                    if (raw.label !== undefined) item.label = raw.label;
                }

                cleanTypes[typeKey] = item;
            }

            clean.types = cleanTypes;
        }

        const reset = bool(source.reset ?? settings.reset) === true;

        if (Object.keys(clean).length === 0 && !reset) {
            throw new Error('Koi valid indicator setting nahi di. enabled, types, color, label, opacity etc. bhejo, ya reset:true bhejo.');
        }

        if (reset) {
            if (key === 'levels') {
                this.levelsState = normalizeSwingLevelSettings(DEFAULT_SWING_LEVEL_SETTINGS);
                this.saveLevelsSettings();
                this.syncLevelsPanel();
                this.refreshSwingLevels();
            } else if (key === 'fvg') {
                this.fvgState = normalizeFvgSettings(DEFAULT_FVG_SETTINGS);
                this.saveFvgSettings();
                this.syncFvgPanel();
                this.refreshFvgZones();
            } else {
                this.blocksState = normalizeBlockSettings(DEFAULT_BLOCK_SETTINGS);
                this.saveBlocksSettings();
                this.syncBlocksPanel();
                this.refreshBlockZones();
            }
        }

        if (Object.keys(clean).length > 0) {
            if (key === 'levels') {
                this.updateLevelsState(clean);
            } else if (key === 'fvg') {
                this.updateFvgState(clean);
            } else {
                this.updateBlocksState(clean);
            }
        }

        return { indicator: key, ...this.getIndicatorStateForAi(key) };
    }

    getReplayStateForAi() {
        const state = this.replayState || {};
        const bounds = state.bounds;
        const mode = state.mode || 'time';
        const ms = ['ticks', 'range'].includes(mode);
        const cursorMs = state.cursorMs !== null && state.cursorMs !== undefined && Number.isFinite(Number(state.cursorMs))
            ? Number(state.cursorMs)
            : null;
        const iso = (value) => (value !== null && value !== undefined && Number.isFinite(Number(value))
            ? new Date(Number(value) * 1000).toISOString()
            : null);
        const isoMs = (value) => (value !== null && value !== undefined && Number.isFinite(Number(value))
            ? new Date(Number(value)).toISOString()
            : null);
        const microBounds = bounds?.unit === 'ms' && bounds.min_ms !== null && bounds.min_ms !== undefined && bounds.max_ms !== null && bounds.max_ms !== undefined;

        return {
            allowed: this.isFeatureAllowed('replay'),
            instrument: this.instrument,
            timeframe: this.timeframeToken || this.timeframe,
            active: !!state.active,
            playing: !!state.playing,
            busy: !!state.busy,
            at_end: !!state.atEnd,
            speed: this.normalizeReplaySpeed(state.speed),
            mode,
            unit: ms ? 'ms' : 's',
            candle_type: ms ? mode : 'time',
            candle_size: ms ? this.candleSize : null,
            cursor: state.cursor !== null && state.cursor !== undefined ? Number(state.cursor) : null,
            cursor_ms: cursorMs,
            cursor_utc: ms
                ? isoMs(cursorMs)
                : (state.cursor !== null && state.cursor !== undefined ? iso(state.cursor) : null),
            cursor_label: ms
                ? (cursorMs !== null ? this.formatReplayUtcMs(cursorMs) : null)
                : (state.cursor !== null && state.cursor !== undefined ? this.formatReplayUtc(Number(state.cursor) - this.replayBaseStep()) : null),
            next_time_ms: state.nextTimeMs !== null && state.nextTimeMs !== undefined ? Number(state.nextTimeMs) : null,
            remaining_seconds: Number(state.remainingSeconds) || 0,
            partial: !!state.partial,
            bounds: microBounds
                ? {
                    unit: 'ms',
                    min: Number(bounds.min_ms),
                    max: Number(bounds.max_ms),
                    min_ms: Number(bounds.min_ms),
                    max_ms: Number(bounds.max_ms),
                    min_utc: isoMs(bounds.min_ms),
                    max_utc: isoMs(bounds.max_ms),
                }
                : (bounds && bounds.min !== null && bounds.min !== undefined && bounds.max !== null && bounds.max !== undefined
                    ? { min: Number(bounds.min), max: Number(bounds.max), min_utc: iso(bounds.min), max_utc: iso(bounds.max) }
                    : null),
        };
    }

    parseReplayDateForAi(value, withMs = false) {
        const raw = String(value ?? '').trim();

        if (!raw) {
            return null;
        }

        if (/^\d{10,13}$/.test(raw)) {
            const numeric = Number(raw);

            if (withMs) {
                return Math.floor(numeric > 99999999999 ? numeric : numeric * 1000);
            }

            return Math.floor(numeric > 99999999999 ? numeric / 1000 : numeric);
        }

        let candidate = raw.replace(' ', 'T');

        if (/^\d{4}-\d{2}-\d{2}$/.test(candidate)) {
            candidate += 'T00:00:00';
        }

        if (/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}(:\d{2}(\.\d+)?)?$/.test(candidate)) {
            candidate += 'Z';
        }

        const parsed = Date.parse(candidate);

        if (!Number.isFinite(parsed)) {
            throw new Error(`Invalid date/time "${raw}". Use ISO UTC like 2026-12-24T12:00:00Z or at_epoch unix seconds.`);
        }

        return withMs ? Math.floor(parsed) : Math.floor(parsed / 1000);
    }

    async performReplayStart(picked, { speed = null, autoPlay = false, asMs = null } = {}) {
        if (!this.isFeatureAllowed('replay')) {
            throw new Error('Replay feature is not enabled for this account.');
        }

        if (picked === null || picked === undefined || !Number.isFinite(Number(picked))) {
            throw new Error('Valid date and time required for replay.');
        }

        if (!this.instrument) {
            throw new Error('Pehle instrument select karo.');
        }

        const micro = this.isMicroReplayMode();
        const startAt = Math.floor(Number(picked));
        const startMs = asMs !== null && asMs !== undefined && Number.isFinite(Number(asMs))
            ? Math.floor(Number(asMs))
            : startAt * 1000;
        const bounds = await this.loadReplayBounds();

        if (micro) {
            if (bounds && bounds.unit === 'ms' && bounds.min_ms !== null && bounds.max_ms !== null && bounds.min_ms !== undefined && bounds.max_ms !== undefined
                && (startMs < Number(bounds.min_ms) || startMs > Number(bounds.max_ms))) {
                throw new Error(`Replay time available range (${this.formatReplayUtcMs(bounds.min_ms)} → ${this.formatReplayUtcMs(bounds.max_ms)}) ke andar choose karo.`);
            }
        } else if (bounds && bounds.min !== null && bounds.max !== null && bounds.min !== undefined && bounds.max !== undefined
            && (startAt < Number(bounds.min) || startAt > Number(bounds.max))) {
            throw new Error(`Replay time available range (${this.formatReplayUtc(bounds.min)} → ${this.formatReplayUtc(bounds.max)}) ke andar choose karo.`);
        }

        const availability = await this.loadReplayAvailability(micro ? startMs : startAt).catch(() => null);

        if (availability && !availability.in_bounds) {
            const availMs = availability.unit === 'ms';
            const min = availMs ? availability.min_ms : availability.min;
            const max = availMs ? availability.max_ms : availability.max;
            const minLabel = availMs ? this.formatReplayUtcMs(min) : this.formatReplayUtc(min);
            const maxLabel = availMs ? this.formatReplayUtcMs(max) : this.formatReplayUtc(max);

            throw new Error(`Replay time available range (${minLabel} → ${maxLabel}) ke andar choose karo.`);
        }

        if (availability && !availability.available) {
            throw new Error(this.replayMissingDataMessage(availability));
        }

        this.pauseReplay();
        this.stopReplayTimers();
        this.replayState.active = true;
        this.replayState.playing = false;
        this.replayState.atEnd = false;
        this.replayState.mode = micro ? this.candleType : 'time';
        this.replayState.cursor = micro ? null : startAt + this.replayBaseStep();
        this.replayState.cursorMs = micro ? startMs : null;
        this.replayState.nextTimeMs = null;
        this.replayState.bucketStartMs = null;
        this.replayState.bucketEndMs = null;
        this.replayState.remainingSeconds = 0;
        this.replayState.partial = false;
        this.replayState.speed = this.normalizeReplaySpeed(speed ?? this.replaySpeedSelect?.value ?? this.replayState.speed);

        if (this.replaySpeedSelect) {
            this.replaySpeedSelect.value = String(this.replayState.speed);
        }

        this.syncReplayUi();

        try {
            await this.loadReplaySnapshot({
                limit: INITIAL_LIMIT,
                asOf: micro ? Math.floor(startMs / 1000) : this.replayState.cursor,
                asOfMs: micro ? startMs : null,
                initial: true,
            });
        } catch (error) {
            this.replayState.active = false;
            this.replayState.playing = false;
            this.replayState.mode = 'time';
            this.replayState.cursor = null;
            this.replayState.cursorMs = null;
            this.stopReplayTimers();
            this.syncReplayUi();
            this.loadInitial().catch(() => {});

            throw error;
        }

        if (!this.replayState.active) {
            throw new Error('Replay start cancel ho gaya.');
        }

        if (this.candles.length === 0) {
            this.replayState.active = false;
            this.replayState.playing = false;
            this.replayState.mode = 'time';
            this.replayState.cursor = null;
            this.replayState.cursorMs = null;
            this.stopReplayTimers();
            this.syncReplayUi();
            this.loadInitial().catch(() => {});

            throw new Error('Is time par koi candle available nahi hai. Dusra time choose karo.');
        }

        const store = window.Alpine?.store?.('popup');

        if (store?.isOpen?.(REPLAY_POPUP)) {
            store.close(REPLAY_POPUP);
        }

        this.syncReplayUi();
        this.startReplayUiTimer();

        if (autoPlay) {
            this.playReplay();
        }

        return true;
    }

    async controlReplayForAi(args = {}) {
        const action = String(args.action || 'status').toLowerCase();

        if (action === 'status') {
            return { replay: this.getReplayStateForAi() };
        }

        if (!this.isFeatureAllowed('replay')) {
            throw new Error('Replay feature is not enabled for this account.');
        }

        if (action === 'start') {
            const micro = this.isMicroReplayMode();
            const quickAt = typeof args.at === 'string' ? args.at.trim().toLowerCase().replace(/\s+/g, ' ') : '';
            const quickKind = ['oldest', '1y', '1y ago', 'latest'].includes(quickAt) ? quickAt : '';
            let picked = null;
            let asMs = null;

            if (args.at_epoch !== undefined && args.at_epoch !== null && args.at_epoch !== '') {
                const numeric = Number(args.at_epoch);

                if (!Number.isFinite(numeric) || numeric <= 0) {
                    throw new Error('at_epoch must be positive unix seconds.');
                }

                if (micro) {
                    asMs = Math.floor(numeric > 99999999999 ? numeric : numeric * 1000);
                    picked = Math.floor(asMs / 1000);
                } else {
                    picked = Math.floor(numeric > 99999999999 ? numeric / 1000 : numeric);
                }
            } else if (args.at_ms !== undefined && args.at_ms !== null && args.at_ms !== '') {
                const ms = Math.floor(Number(args.at_ms));

                if (!Number.isFinite(ms) || ms <= 0) {
                    throw new Error('at_ms must be positive unix milliseconds.');
                }

                asMs = micro ? ms : null;
                picked = Math.floor(ms / 1000);
            } else if (quickKind) {
                const bounds = await this.loadReplayBounds();

                if (!bounds) {
                    throw new Error('Replay history available nahi hai.');
                }

                if (micro) {
                    const min = Number(bounds.min_ms);
                    const max = Number(bounds.max_ms);

                    if (!Number.isFinite(min) || !Number.isFinite(max)) {
                        throw new Error('Replay history bounds available nahi hain.');
                    }

                    let target = this.defaultReplayStartValue(bounds);

                    if (quickKind === 'oldest') {
                        target = min;
                    } else if (quickKind === '1y' || quickKind === '1y ago') {
                        target = Math.max(min, max - 365 * 86400 * 1000);
                    }

                    if (!Number.isFinite(Number(target))) {
                        throw new Error('Replay history available nahi hai.');
                    }

                    asMs = Math.floor(Number(target));
                    picked = Math.floor(asMs / 1000);
                } else {
                    const min = Number(bounds.min);
                    const max = Number(bounds.max);

                    if (!Number.isFinite(min) || !Number.isFinite(max)) {
                        throw new Error('Replay history bounds available nahi hain.');
                    }

                    let target = this.defaultReplayStartTime(bounds);

                    if (quickKind === 'oldest') {
                        target = min;
                    } else if (quickKind === '1y' || quickKind === '1y ago') {
                        target = Math.max(min, max - 365 * 86400);
                    }

                    if (!Number.isFinite(Number(target))) {
                        throw new Error('Replay history available nahi hai.');
                    }

                    picked = Math.floor(Number(target));
                }
            } else if (typeof args.at === 'string' && args.at.trim() !== '') {
                if (micro) {
                    asMs = this.parseReplayDateForAi(args.at, true);
                    picked = Math.floor(asMs / 1000);
                } else {
                    picked = this.parseReplayDateForAi(args.at);
                }
            } else {
                const bounds = await this.loadReplayBounds();
                const value = micro ? this.defaultReplayStartValue(bounds) : this.defaultReplayStartTime(bounds);

                if (value === null || value === undefined) {
                    throw new Error('Replay history available nahi hai; at date/time do.');
                }

                if (micro) {
                    asMs = Math.floor(value);
                    picked = Math.floor(asMs / 1000);
                } else {
                    picked = value;
                }
            }

            const speed = args.speed !== undefined && args.speed !== null && args.speed !== '' ? this.normalizeReplaySpeed(args.speed) : null;
            const autoPlay = args.auto_play === true || args.auto_play === 'true';

            await this.performReplayStart(picked, { speed, autoPlay, asMs: micro ? asMs : null });

            return { replay: this.getReplayStateForAi() };
        }

        if (action === 'play') {
            if (!this.replayState.active) {
                throw new Error('Replay active nahi hai; pehle action "start" se replay start karo.');
            }

            if (this.replayState.atEnd) {
                throw new Error('Replay history end pe hai; aage candle available nahi hai.');
            }

            if (args.speed !== undefined && args.speed !== null && args.speed !== '') {
                this.replayState.speed = this.normalizeReplaySpeed(args.speed);

                if (this.replaySpeedSelect) {
                    this.replaySpeedSelect.value = String(this.replayState.speed);
                }
            }

            this.playReplay();

            return { replay: this.getReplayStateForAi() };
        }

        if (action === 'pause') {
            this.pauseReplay();

            return { replay: this.getReplayStateForAi() };
        }

        if (action === 'step') {
            if (!this.replayState.active) {
                throw new Error('Replay active nahi hai; pehle action "start" se replay start karo.');
            }

            if (this.replayState.atEnd) {
                throw new Error('Replay history end pe hai; aage candle available nahi hai.');
            }

            if (this.replayState.busy) {
                throw new Error('Replay abhi busy hai; thoda wait karke retry karo.');
            }

            this.pauseReplay();
            await this.stepReplay();

            return { replay: this.getReplayStateForAi() };
        }

        if (action === 'set_speed') {
            if (args.speed === undefined || args.speed === null || args.speed === '' || !Number.isFinite(Number(args.speed))) {
                throw new Error('speed required hai (0.25 to 2).');
            }

            this.replayState.speed = this.normalizeReplaySpeed(args.speed);

            if (this.replaySpeedSelect) {
                this.replaySpeedSelect.value = String(this.replayState.speed);
            }

            if (this.replayState.playing) {
                this.scheduleReplayTick();
            }

            this.updateReplayCountdown();

            return { replay: this.getReplayStateForAi() };
        }

        if (action === 'exit') {
            if (this.replayState.active) {
                await this.exitReplay();
            } else {
                this.syncReplayUi();
            }

            return { replay: this.getReplayStateForAi() };
        }

        throw new Error(`Unknown replay action "${action}". Use start, play, pause, step, set_speed, exit or status.`);
    }

    async setChartViewForAi(options = {}) {
        const source = options && typeof options === 'object' && !Array.isArray(options) ? options : {};
        const hasMode = source.mode !== undefined && source.mode !== null && source.mode !== '';

        if (hasMode && !['auto', 'free'].includes(String(source.mode))) {
            throw new Error('mode must be "auto" or "free".');
        }

        if (source.jump_to_latest !== undefined && typeof source.jump_to_latest !== 'boolean') {
            throw new Error('jump_to_latest must be boolean.');
        }

        if (source.show_volume !== undefined && typeof source.show_volume !== 'boolean') {
            throw new Error('show_volume must be boolean.');
        }

        if (source.show_ohlc_legend !== undefined && typeof source.show_ohlc_legend !== 'boolean') {
            throw new Error('show_ohlc_legend must be boolean.');
        }

        if (source.fullscreen !== undefined && typeof source.fullscreen !== 'boolean') {
            throw new Error('fullscreen must be boolean.');
        }

        const waitForViewSettle = () => new Promise((resolve) => window.setTimeout(resolve, 260));

        if (hasMode) {
            this.setViewMode(String(source.mode));

            if (String(source.mode) === 'auto' && this.scrolledBack) {
                await this.jumpToLatest();
                await waitForViewSettle();
            }
        }

        if (typeof source.show_volume === 'boolean' && this.volumeVisible !== source.show_volume) {
            this.toggleVolume();
        }

        if (typeof source.show_ohlc_legend === 'boolean' && this.legendVisible !== source.show_ohlc_legend) {
            this.toggleLegend();
        }

        if (typeof source.fullscreen === 'boolean') {
            await this.setFullscreenForAi(source.fullscreen);
        }

        if (source.jump_to_latest === true) {
            await this.jumpToLatest();
            await waitForViewSettle();
        }

        return { view: this.getViewStateForAi() };
    }

    async setFullscreenForAi(enabled) {
        if (enabled) {
            if (this.isFullscreenActive()) {
                return;
            }

            if (typeof this.root.requestFullscreen === 'function') {
                try {
                    await this.root.requestFullscreen();
                } catch (error) {
                    this.setExpanded(true);
                }
            } else {
                this.setExpanded(true);
            }

            return;
        }

        if (document.fullscreenElement === this.root) {
            try {
                await document.exitFullscreen?.();
            } catch (error) {
                // Fallback cleanup below.
            }
        }

        this.setExpanded(false);
    }

    async drawingHistoryForAi(action) {
        if (!this.engine) {
            throw new Error('Drawing engine is not ready.');
        }

        const op = String(action || '').toLowerCase();

        if (op === 'undo') {
            if ((this.engine.undoStack?.length || 0) === 0) {
                throw new Error('Undo ke liye koi drawing action available nahi hai.');
            }

            await this.engine.undo();
        } else if (op === 'redo') {
            if ((this.engine.redoStack?.length || 0) === 0) {
                throw new Error('Redo ke liye koi drawing action available nahi hai.');
            }

            await this.engine.redo();
        } else {
            throw new Error('drawing_history action must be "undo" or "redo".');
        }

        return {
            action: op,
            can_undo: (this.engine.undoStack?.length || 0) > 0,
            can_redo: (this.engine.redoStack?.length || 0) > 0,
            drawings_count: this.listDrawingsForAi().length,
        };
    }

    getChartStateForAi() {
        const entries = [...(this.config.symbols || []), ...(this.config.datasets || [])];
        const last = this.candles[this.candles.length - 1] || null;
        const instrumentMeta = this.instrumentMeta?.key === this.instrument
            ? this.instrumentMeta
            : entries.find((entry) => entry.key === this.instrument) || null;

        return {
            instrument: this.instrument,
            instrument_meta: instrumentMeta ? { ...instrumentMeta } : null,
            timeframe: this.timeframeToken || this.timeframe,
            timeframe_minutes: this.timeframeMinutes(),
            candle_type: this.candleType,
            candle_size: this.candleSize,
            digits: Number(this.digits) || 2,
            view: this.getViewStateForAi(),
            special_features: this.specialFeatures,
            timeframes: Array.isArray(this.config.timeframes) ? [...this.config.timeframes] : [],
            custom_timeframes: {
                enabled: this.config.custom_timeframes?.enabled !== false,
                saved: this.timeframePicker?.saved ? [...this.timeframePicker.saved] : [],
                limits: this.config.custom_timeframes?.limits || {},
            },
            available_instruments: entries.slice(0, 20).map((entry) => ({
                key: entry.key,
                code: entry.code,
                name: entry.name || '',
                type: entry.type || null,
                market_type: entry.market_type || null,
            })),
            available_instruments_note: entries.length > 20
                ? `${entries.length - 20} more accessible instruments — call set_instrument with a code/name to search all.`
                : 'Use set_instrument with a code/name to search all accessible instruments.',
            instrument_filters: this.getInstrumentFiltersForAi(),
            candle_type_details: this.getCandleTypeStateForAi(),
            canvas: this.getCanvasStateForAi(),
            indicators: {
                levels: this.getIndicatorStateForAi('levels'),
                fvg: this.getIndicatorStateForAi('fvg'),
                blocks: this.getIndicatorStateForAi('blocks'),
            },
            replay: this.getReplayStateForAi(),
            drawings_count: this.listDrawingsForAi().length,
            candles_count: this.candles.length,
            latest_candle: last ? {
                time: Number(last.time),
                open: Number(last.open),
                high: Number(last.high),
                low: Number(last.low),
                close: Number(last.close),
            } : null,
        };
    }

    resolveInstrumentKeyFromConfig(query) {
        const raw = String(query || '').trim();
        const lower = raw.toLowerCase();
        const entries = [...(this.config.symbols || []), ...(this.config.datasets || [])];

        if (!raw) {
            return null;
        }

        const direct = entries.find((entry) => entry.key === raw);

        if (direct) {
            return direct.key;
        }

        if (/^(symbol|dataset):\d+$/.test(raw)) {
            return raw;
        }

        const matched = entries.find((entry) => (
            String(entry.code || '').trim().toLowerCase() === lower
            || String(entry.name || '').trim().toLowerCase() === lower
        ));

        return matched ? matched.key : null;
    }

    async resolveInstrumentForAi(query, options = {}) {
        const raw = String(query || '').trim();
        const sourceFilter = String(options.source ?? '').trim().toLowerCase();
        const typeFilter = String(options.market_type ?? options.type ?? '').trim().toLowerCase();
        const hasSourceFilter = sourceFilter !== '' && sourceFilter !== 'all';
        const hasTypeFilter = typeFilter !== '' && typeFilter !== 'all';
        const filtered = hasSourceFilter || hasTypeFilter;

        if (!raw) {
            throw new Error('instrument key ya code required hai.');
        }

        const entries = [...(this.config.symbols || []), ...(this.config.datasets || [])];
        const matchesFilters = (entry) => {
            if (!entry) {
                return false;
            }

            const entrySource = String(entry.source || (entry.type === 'dataset' ? 'custom' : '')).toLowerCase();
            const entryType = String(entry.market_type || (entry.type === 'dataset' ? 'synthetic' : '')).toLowerCase();

            if (hasSourceFilter && entrySource !== sourceFilter) {
                return false;
            }

            if (hasTypeFilter && entryType !== typeFilter) {
                return false;
            }

            return true;
        };

        if (!filtered) {
            const fromConfig = this.resolveInstrumentKeyFromConfig(raw);

            if (fromConfig) {
                return fromConfig;
            }
        } else {
            const lower = raw.toLowerCase();
            const configured = entries.find((entry) => (
                entry.key === raw
                || String(entry.code || '').trim().toLowerCase() === lower
                || String(entry.name || '').trim().toLowerCase() === lower
            ) && matchesFilters(entry));

            if (configured) {
                return configured.key;
            }
        }

        if (/^(symbol|dataset):\d+$/.test(raw)) {
            const known = entries.find((entry) => entry.key === raw);

            if (!filtered || !known || matchesFilters(known)) {
                return raw;
            }

            throw new Error(`Instrument "${raw}" source/type filter se match nahi karta.`);
        }

        const searchUrl = this.config.searchUrl || '/chart/data/search';
        const params = new URLSearchParams({ q: raw, limit: '10' });

        if (hasSourceFilter) {
            params.set('source', sourceFilter);
        }

        if (hasTypeFilter) {
            params.set('type', typeFilter);
        }

        const response = await fetch(`${searchUrl}?${params.toString()}`, {
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin',
        });
        let payload = null;

        try {
            payload = await response.json();
        } catch (error) {
            payload = null;
        }

        if (!response.ok) {
            throw new Error(payload?.message || `Instrument search failed (${response.status}).`);
        }

        const items = Array.isArray(payload?.items) ? payload.items : [];
        const lower = raw.toLowerCase();
        const exact = items.find((item) => (
            String(item.key || '') === raw
            || String(item.code || '').trim().toLowerCase() === lower
            || String(item.name || '').trim().toLowerCase() === lower
        ));
        const chosen = exact || items[0];

        if (!chosen || !chosen.key) {
            const filterNote = [
                hasSourceFilter ? `source=${sourceFilter}` : '',
                hasTypeFilter ? `type=${typeFilter}` : '',
            ].filter(Boolean).join(', ');
            throw new Error(`Instrument "${raw}"${filterNote ? ` (${filterNote})` : ''} nahi mila ya aapke market access me nahi hai.`);
        }

        return String(chosen.key);
    }

    getInstrumentFiltersForAi() {
        const entries = [...(this.config.symbols || []), ...(this.config.datasets || [])];
        const sources = [];
        const seen = new Set();

        for (const entry of entries) {
            const key = String(entry.source || (entry.type === 'dataset' ? 'custom' : '')).trim();

            if (!key || seen.has(key)) {
                continue;
            }

            seen.add(key);
            sources.push({
                key,
                label: String(entry.source_name || (key === 'custom' ? 'Custom / Generated' : key)),
            });
        }

        const types = Array.from(new Set([
            ...(Array.isArray(this.config.market_types) ? this.config.market_types : []),
            ...entries.map((entry) => entry.market_type).filter(Boolean),
        ]));

        return {
            allowed_market_types: types,
            sources,
            note: 'set_instrument supports optional source and type filters to disambiguate the same symbol across providers or market types.',
        };
    }

    resolveTimeframeTokenForAi(token) {
        const raw = String(token ?? '').trim();

        if (!raw) {
            throw new Error('Timeframe token required hai (jaise 15m, 1h, 4h, 1D).');
        }

        if (this.timeframePicker?.resolveToken) {
            return this.timeframePicker.resolveToken(raw);
        }

        if (!/^\d{1,4}\s*[smMhHdDwWyY]$/.test(raw)) {
            throw new Error(`Invalid timeframe "${raw}". Use tokens like 1s, 5s, 15m, 1h, 4h, 1D, 1W.`);
        }

        return raw.replace(/\s+/g, '');
    }

    async fetchCandlesForAiTimeframe(token, { limit = 140 } = {}) {
        if (!this.instrument) {
            throw new Error('Pehle instrument select karo.');
        }

        const next = this.resolveTimeframeTokenForAi(token);
        const safeLimit = clamp(Math.floor(Number(limit) || 140), 1, 1500);
        const payload = await fetchCandles(this.dataUrl, {
            instrument: this.instrument,
            timeframe: next,
            limit: safeLimit,
        });
        const candles = (Array.isArray(payload?.candles) ? payload.candles : [])
            .map((candle) => ({
                time: Number(candle.time),
                open: Number(candle.open),
                high: Number(candle.high),
                low: Number(candle.low),
                close: Number(candle.close),
                volume: Number(candle.volume) || 0,
            }))
            .filter((candle) => Number.isFinite(candle.time) && Number.isFinite(candle.open))
            .sort((a, b) => a.time - b.time);

        if (candles.length === 0) {
            throw new Error(`Timeframe ${next} ke liye candles available nahi hain.`);
        }

        return { timeframe: String(payload?.timeframe || next), candles };
    }

    async selectTimeframeForAi(tokenOrAmount, unit = null, { saveCustom = false } = {}) {
        const picker = this.timeframePicker;
        let next;

        if (picker?.resolveToken) {
            next = picker.resolveToken(tokenOrAmount, unit);
        } else {
            const raw = String(tokenOrAmount ?? '').trim();
            const match = /^(\d{1,4})\s*([smMhHdDwWyY])$/.exec(raw);

            if (!match) {
                throw new Error(`Unsupported timeframe: ${raw || '(empty)'}`);
            }

            next = match[1] + match[2];
        }

        const isStandard = picker?.standards?.has?.(next) || (Array.isArray(this.config.timeframes) && this.config.timeframes.includes(next));

        if (picker && (saveCustom || !isStandard)) {
            picker.ensureSaved(next);
        }

        picker?.setValue?.(next);
        await this.selectTimeframe(next);
        await this.engine?.waitForLoad?.();

        const errorText = this.errorEl && !this.errorEl.classList.contains('hidden') ? this.errorEl.textContent.trim() : '';

        if (errorText) {
            throw new Error(errorText);
        }

        return this.getChartContext();
    }

    async selectCustomTimeframeForAi(action = {}) {
        const hasAmount = action.amount !== undefined && action.amount !== null && action.amount !== '';
        const token = typeof action.token === 'string' ? action.token.trim() : '';
        const removeSaved = action.remove_saved === true || action.remove_saved === 'true';

        if (!hasAmount && !token) {
            throw new Error('amount + unit ya token required hai (jaise amount 7 unit m, ya token "7m").');
        }

        if (removeSaved) {
            const picker = this.timeframePicker;

            if (!picker) {
                throw new Error('Timeframe picker is not ready.');
            }

            let canonical = token;

            try {
                canonical = picker.resolveToken ? picker.resolveToken(token) : token;
            } catch (error) {
                canonical = token;
            }

            const saved = Array.isArray(picker.saved) ? [...picker.saved] : [];

            if (!saved.includes(canonical) && !saved.includes(token)) {
                throw new Error(`Saved custom timeframe "${token}" nahi mili. Saved list: ${saved.length ? saved.join(', ') : '(none)'}.`);
            }

            picker.removeSaved(saved.includes(canonical) ? canonical : token);

            return {
                context: this.getChartContext({ includeDrawings: false }),
                saved_custom_timeframes: this.timeframePicker?.saved ? [...this.timeframePicker.saved] : [],
            };
        }

        const context = hasAmount && action.unit
            ? await this.selectTimeframeForAi(action.amount, action.unit, { saveCustom: true })
            : await this.selectTimeframeForAi(token, null, { saveCustom: true });

        return {
            context,
            saved_custom_timeframes: this.timeframePicker?.saved ? [...this.timeframePicker.saved] : [],
        };
    }

    getCandleTypeStateForAi() {
        const picker = this.timeframePicker;

        if (!picker) {
            return {
                type: this.candleType,
                size: this.candleSize,
                label: String(this.timeframeToken || this.timeframe || ''),
            };
        }

        const cfg = picker.candleTypesConfig || {};
        const ticksCfg = cfg.ticks || {};
        const rangeCfg = cfg.range || {};
        const rangeLimits = picker.rangeLimits ? picker.rangeLimits() : null;
        const rangePresets = Array.isArray(rangeCfg.presets) ? [...rangeCfg.presets] : [];
        const rangeSavedMap = picker.rangeSavedMap && typeof picker.rangeSavedMap === 'object'
            ? JSON.parse(JSON.stringify(picker.rangeSavedMap))
            : {};

        return {
            type: this.candleType || 'time',
            size: this.candleSize ?? null,
            label: picker.selectionLabel ? picker.selectionLabel() : String(this.timeframeToken || this.timeframe || ''),
            digits: Number(this.digits) || 2,
            time: {
                enabled: true,
                timeframe: String(this.timeframeToken || this.timeframe || ''),
            },
            ticks: {
                enabled: ticksCfg.enabled !== false,
                default: Number(ticksCfg.default) || 100,
                presets: Array.isArray(ticksCfg.presets) ? [...ticksCfg.presets] : [],
                min: Number(ticksCfg.min) || 5,
                max: Number(ticksCfg.max) || 5000,
                saved: Array.isArray(picker.ticksSaved) ? [...picker.ticksSaved] : [],
            },
            range: {
                enabled: rangeCfg.enabled !== false,
                presets: rangePresets,
                preset_sizes: rangePresets.map((multiplier) => (picker.rangeSizeForMultiplier ? picker.rangeSizeForMultiplier(multiplier) : Number(multiplier))),
                min_multiplier: Number(rangeCfg.minMultiplier) || 0.25,
                max_multiplier: Number(rangeCfg.maxMultiplier) || 50,
                base: rangeLimits?.base ?? null,
                min: rangeLimits?.min ?? null,
                max: rangeLimits?.max ?? null,
                saved: picker.currentRangeSaved ? [...picker.currentRangeSaved()] : [],
                saved_by_instrument: rangeSavedMap,
            },
        };
    }

    async selectCandleTypeForAi(action = {}) {
        const picker = this.timeframePicker;
        const type = String(action.candle_type || '').trim().toLowerCase();

        if (!picker) {
            throw new Error('Timeframe picker is not ready.');
        }

        if (!['time', 'ticks', 'range'].includes(type)) {
            throw new Error('type must be "time", "ticks" or "range".');
        }

        const removeSaved = action.remove_saved === true || action.remove_saved === 'true';
        const parseBool = (value) => (value === true || value === 'true'
            ? true
            : (value === false || value === 'false' ? false : null));

        if (removeSaved) {
            if (type === 'ticks') {
                const rawValue = action.size ?? action.ticks ?? action.ticks_per_candle;
                const value = Math.round(Number(rawValue));

                if (!Number.isInteger(value) || !picker.isValidTicksValue(value)) {
                    throw new Error(`Valid ticks value required to remove (${picker.candleTypesConfig.ticks.min}-${picker.candleTypesConfig.ticks.max}).`);
                }

                if (!picker.ticksSaved.includes(value)) {
                    throw new Error(`Saved custom ticks ${value} nahi mile.`);
                }

                picker.removeTicksSaved(value);
            } else if (type === 'range') {
                const rawValue = action.size ?? action.range ?? action.range_size;
                const numeric = Number(rawValue);

                if (!Number.isFinite(numeric) || numeric <= 0) {
                    throw new Error('Valid range size required to remove.');
                }

                const rounded = picker.roundRange(numeric);
                const saved = picker.currentRangeSaved ? picker.currentRangeSaved() : [];

                if (!saved.some((value) => Math.abs(Number(value) - rounded) < 1e-12)) {
                    throw new Error(`Saved custom range ${picker.formatRangeSize(rounded)} is instrument ke liye nahi mila.`);
                }

                picker.removeRangeSaved(rounded);
            } else {
                throw new Error('remove_saved sirf "ticks" ya "range" ke liye supported hai.');
            }

            return {
                context: this.getChartContext({ includeDrawings: false }),
                candle_type: this.getCandleTypeStateForAi(),
            };
        }

        if (type === 'time') {
            await this.selectCandleType('time');
            await this.engine?.waitForLoad?.();

            const errorText = this.errorEl && !this.errorEl.classList.contains('hidden') ? this.errorEl.textContent.trim() : '';

            if (errorText) {
                throw new Error(errorText);
            }

            return {
                context: this.getChartContext(),
                candle_type: this.getCandleTypeStateForAi(),
            };
        }

        const cfg = picker.candleTypesConfig || {};
        const saveFlag = parseBool(action.save);

        if (type === 'ticks') {
            if (cfg.ticks?.enabled === false) {
                throw new Error('Ticks chart type is disabled.');
            }

            const rawValue = action.size ?? action.ticks ?? action.ticks_per_candle;
            const custom = rawValue !== undefined && rawValue !== null && rawValue !== '';
            const fallback = picker.isValidTicksValue(picker.lastTicksSize)
                ? Number(picker.lastTicksSize)
                : Math.max(1, Math.round(Number(cfg.ticks?.default) || 100));
            const value = custom ? Math.round(Number(rawValue)) : fallback;

            if (!Number.isInteger(value) || !picker.isValidTicksValue(value)) {
                throw new Error(`Ticks per candle must be an integer between ${cfg.ticks.min} and ${cfg.ticks.max}.`);
            }

            const isPreset = Array.isArray(cfg.ticks.presets) && cfg.ticks.presets.includes(value);
            const shouldSave = saveFlag === true || (saveFlag === null && custom && !isPreset);

            if (shouldSave) {
                picker.ensureTicksSaved(value);
            }

            await this.selectCandleType('ticks', value);
            await this.engine?.waitForLoad?.();
        } else {
            if (cfg.range?.enabled === false) {
                throw new Error('Range chart type is disabled.');
            }

            const multiplierRaw = action.range_multiplier ?? action.multiplier;
            const hasMultiplier = multiplierRaw !== undefined && multiplierRaw !== null && multiplierRaw !== '';
            const sizeRaw = action.size ?? action.range ?? action.range_size;
            const hasSize = sizeRaw !== undefined && sizeRaw !== null && sizeRaw !== '';
            let size;

            if (hasMultiplier) {
                const multiplier = Number(multiplierRaw);
                const minMultiplier = Number(cfg.range?.minMultiplier) || 0.25;
                const maxMultiplier = Number(cfg.range?.maxMultiplier) || 50;

                if (!Number.isFinite(multiplier) || multiplier < minMultiplier || multiplier > maxMultiplier) {
                    throw new Error(`range_multiplier must be between ${minMultiplier} and ${maxMultiplier}.`);
                }

                size = picker.rangeSizeForMultiplier(multiplier);
            } else if (hasSize) {
                const numeric = Number(sizeRaw);
                const limits = picker.rangeLimits();

                if (!Number.isFinite(numeric) || numeric <= 0) {
                    throw new Error('Range size must be a positive price distance.');
                }

                if (numeric < limits.min - 1e-12 || numeric > limits.max + 1e-12) {
                    throw new Error(`Range size must be between ${picker.formatRangeSize(limits.min)} and ${picker.formatRangeSize(limits.max)} for this instrument.`);
                }

                size = picker.roundRange(numeric);
            } else {
                size = picker.isValidRangeValue(picker.lastRangeSize)
                    ? picker.roundRange(picker.lastRangeSize)
                    : picker.rangeSizeForMultiplier(1);
            }

            const presetSizes = (Array.isArray(cfg.range?.presets) ? cfg.range.presets : [])
                .map((multiplier) => picker.rangeSizeForMultiplier(multiplier));
            const isPreset = presetSizes.some((value) => Math.abs(Number(value) - Number(size)) < 1e-12);
            const shouldSave = saveFlag === true || (saveFlag === null && hasSize && !isPreset);

            if (shouldSave) {
                picker.ensureRangeSaved(size);
            }

            await this.selectCandleType('range', size);
            await this.engine?.waitForLoad?.();
        }

        const errorText = this.errorEl && !this.errorEl.classList.contains('hidden') ? this.errorEl.textContent.trim() : '';

        if (errorText) {
            throw new Error(errorText);
        }

        return {
            context: this.getChartContext(),
            candle_type: this.getCandleTypeStateForAi(),
        };
    }

    async selectInstrumentForAi(query, options = {}) {
        const key = await this.resolveInstrumentForAi(query, options);
        await this.selectInstrument(key);
        await this.engine?.waitForLoad?.();

        const errorText = this.errorEl && !this.errorEl.classList.contains('hidden') ? this.errorEl.textContent.trim() : '';

        if (errorText) {
            throw new Error(errorText);
        }

        if (this.instrument !== key) {
            throw new Error(`Instrument switch failed: ${key}`);
        }

        return this.getChartContext();
    }

    /**
     * Single safe entry point for an AI gateway to run chart actions. Providers/LLMs should call
     * this with structured actions instead of touching engine internals directly.
     */
    async runAiAction(action) {
        if (!action || typeof action !== 'object' || typeof action.type !== 'string') {
            throw new Error('AI action must be an object with a type.');
        }

        switch (action.type) {
            case 'get_context':
                return { context: this.getChartContext(action.options || {}) };
            case 'get_chart_state':
                return { state: this.getChartStateForAi() };
            case 'get_candles':
                return { candles: this.getCandlesForAi(action.limit || 500) };
            case 'list_drawings':
                return { drawings: this.listDrawingsForAi(action.options || {}) };
            case 'create_drawings':
                return { created: await this.createDrawingsForAi(action.drawings, action.options || {}) };
            case 'update_drawing':
                return { drawing: await this.updateDrawingForAi(action.id, action.patch || {}) };
            case 'delete_drawings':
                return await this.deleteDrawingsForAi(action.ids || []);
            case 'focus_drawing':
                return { drawing: await this.focusDrawingForAi(action.id) };
            case 'set_timeframe':
                return { context: await this.selectTimeframeForAi(action.timeframe) };
            case 'set_custom_timeframe':
                return await this.selectCustomTimeframeForAi(action);
            case 'set_candle_type':
                return await this.selectCandleTypeForAi(action);
            case 'set_instrument':
                return {
                    context: await this.selectInstrumentForAi(action.instrument, {
                        source: action.source,
                        market_type: action.market_type,
                    }),
                };
            case 'configure_indicator':
                return { indicator: this.configureIndicatorForAi(action.indicator, action.patch || action) };
            case 'configure_canvas':
                return { canvas: this.configureCanvasForAi(action.patch || action) };
            case 'control_replay':
                return await this.controlReplayForAi(action);
            case 'set_chart_view':
                return await this.setChartViewForAi(action.options || action);
            case 'drawing_history':
                return await this.drawingHistoryForAi(action.action);
            default:
                throw new Error(`Unsupported AI action: ${action.type}`);
        }
    }

    bindEvents() {
        this.fsButton?.addEventListener('click', () => this.toggleFullscreen());
        this.canvasSettingsBtn?.addEventListener('click', () => this.openCanvasSettings());
        this.volumeToggleBtn?.addEventListener('click', () => this.toggleVolume());
        this.legendToggleBtn?.addEventListener('click', () => this.toggleLegend());
        this.toolbarPrevBtn?.addEventListener('click', () => this.stepToolbar(-1));
        this.toolbarNextBtn?.addEventListener('click', () => this.stepToolbar(1));
        this.toolbarScrollEl?.addEventListener('scroll', () => this.updateToolbarScroll(), { passive: true });
        this.onChartPanPointerDown = (event) => this.handleChartPanPointerDown(event);
        this.canvasEl?.addEventListener('pointerdown', this.onChartPanPointerDown);
        this.onChartPanWindowBlur = () => this.endChartPanCursor();
        window.addEventListener('blur', this.onChartPanWindowBlur);
        this.onArrowKeyup = (event) => this.handleArrowKeyup(event);
        window.addEventListener('keyup', this.onArrowKeyup);
        this.onArrowWindowBlur = () => this.stopArrowMove();
        window.addEventListener('blur', this.onArrowWindowBlur);
        this.onKeyHintClose = () => this.dismissKeyHint();
        this.keyHintCloseEl?.addEventListener('click', this.onKeyHintClose);
        this.onToolbarResize = () => {
            this.updateToolbarScroll();
            this.clampFavoritesPosition();
            this.syncTimezoneUi();
            this.updateMascotAvoidance();
        };
        window.addEventListener('resize', this.onToolbarResize);
        this.jumpLatestBtn?.addEventListener('click', () => this.jumpToLatest());
        this.modeToggleBtn?.addEventListener('click', () => this.toggleViewMode());
        document.addEventListener('fullscreenchange', this.onFullscreenChange);
        window.addEventListener('keydown', this.onKeydown);

        this.canvasEl?.addEventListener('pointerdown', () => this.cancelViewAnimation(), { passive: true });
        this.canvasEl?.addEventListener('wheel', () => this.cancelViewAnimation(), { passive: true });
        this.chart.timeScale().subscribeVisibleLogicalRangeChange((range) => this.handleVisibleRangeChange(range));

        // Keep the user's last zoom / manual price scale across reloads.
        this.onPersistViewport = () => this.persistViewport();
        this.onVisibilityForViewport = () => {
            if (document.visibilityState === 'hidden') {
                this.persistViewport();

                return;
            }

            this.handleAppResume();
        };
        this.onAppOnline = () => this.handleAppResume();
        this.onAppPageShow = () => this.handleAppResume();
        this.onViewportInteractionEnd = () => {
            this.watchManualPriceScale();
            this.schedulePersistViewport();
        };
        window.addEventListener('beforeunload', this.onPersistViewport);
        window.addEventListener('pagehide', this.onPersistViewport);
        document.addEventListener('visibilitychange', this.onVisibilityForViewport);
        window.addEventListener('online', this.onAppOnline);
        window.addEventListener('pageshow', this.onAppPageShow);
        this.canvasEl?.addEventListener('pointerup', this.onViewportInteractionEnd, { passive: true });
        this.canvasEl?.addEventListener('touchend', this.onViewportInteractionEnd, { passive: true });
        this.canvasEl?.addEventListener('wheel', this.onViewportInteractionEnd, { passive: true });

        // Grabbing / pinching the price scale flips lightweight-charts' own autoScale off —
        // catch that (even mid-drag) and switch to Free mode so the "Auto" button appears.
        clearInterval(this.modeWatchTimer);
        this.modeWatchTimer = window.setInterval(() => this.watchManualPriceScale(), 100);

        // Crosshair OHLC legend
        this.chart.subscribeCrosshairMove((param) => {
            if (!param || !param.time || !param.point || param.point.x < 0 || param.point.y < 0) {
                this.hoverCandle = null;
                this.renderLastLegend();
                return;
            }

            const bar = param.seriesData?.get(this.candleSeries);

            if (!bar) {
                this.hoverCandle = null;
                this.renderLastLegend();
                return;
            }

            const volume = this.volumeVisible ? (param.seriesData?.get(this.volumeSeries)?.value ?? null) : null;
            this.hoverCandle = { time: param.time, ...bar, volume };
            this.renderLegend(this.hoverCandle);
        });

        this.themeObserver = new MutationObserver(() => this.applyTheme());
        this.themeObserver.observe(document.documentElement, { attributes: true, attributeFilter: ['class'] });
    }

    syncToolbar() {
        this.timeframePicker?.setContext({
            timeframe: this.timeframe,
            candleType: this.candleType,
            candleSize: this.candleSize,
            digits: this.digits,
            price: this.referencePrice(),
            instrument: this.instrument,
        });
        this.syncChartTimezone();
        this.syncMobileIndicatorsSheet();
        this.syncMoreToolsSheet();
        this.magicPrompt?.syncContext();

        if (this.replayState?.active) {
            this.syncReplayTypeNote();
        }

        this.syncKeyHint();
        this.quickRing?.syncState();
        window.requestAnimationFrame(() => this.updateToolbarScroll());
    }

    isSecondsTimeframe(token = this.timeframe) {
        return /^\d+s$/i.test(String(token || '').trim());
    }

    setLoading(show) {
        if (!this.loadingEl) {
            return;
        }

        this.loadingEl.classList.toggle('hidden', !show);
        this.loadingEl.classList.toggle('flex', show);
    }

    setHistoryLoading(show, label = null) {
        if (this.historyLoadingLabelEl && label) {
            this.historyLoadingLabelEl.textContent = label;
        }

        if (!this.historyLoadingEl) {
            return;
        }

        this.historyLoadingEl.classList.toggle('hidden', !show);
        this.historyLoadingEl.classList.toggle('flex', show);
    }

    syncHistoryLoading() {
        const show = this.loadingOlder || this.loadingNewer;
        const label = this.loadingNewer ? 'Loading newer candles…' : 'Loading older candles…';

        this.setHistoryLoading(show, label);
    }

    showError(message) {
        if (!this.errorEl) {
            return;
        }

        this.errorEl.textContent = message;
        this.errorEl.classList.remove('hidden');
    }

    hideError() {
        this.errorEl?.classList.add('hidden');
    }

    setDigits(digits) {
        const next = Number.isFinite(Number(digits)) ? Number(digits) : 2;

        if (next === this.digits) {
            return;
        }

        this.digits = next;
        this.candleSeries.applyOptions({ priceFormat: this.priceFormat() });
        this.chart.applyOptions({ localization: { priceFormatter: (price) => price.toFixed(this.digits) } });
        window.requestAnimationFrame(() => this.updateTimezonePosition());
    }

    // ---------------------------------------------------------------- trading-day helpers

    timeframeMinutes() {
        const match = /^(\d+)([smMhHdDwWyY])$/.exec(this.timeframe || '');

        if (!match) {
            return 1;
        }

        const rawUnit = match[2];
        const unit = rawUnit === 'M' ? 'M' : (rawUnit.toLowerCase() === 'y' ? 'Y' : rawUnit.toLowerCase());
        const multiplier = { s: 1 / 60, m: 1, h: 60, d: 1440, w: 10080, M: 43200, Y: 525600 }[unit] || 1;

        return parseInt(match[1], 10) * multiplier;
    }

    timeframeSeconds() {
        const match = /^(\d+)s$/i.exec(this.timeframe || '');

        return match ? parseInt(match[1], 10) : Math.round(this.timeframeMinutes() * 60);
    }

    /**
     * Timestamp of the candle close for a bucket starting at `lastTime`.
     * Calendar months / years roll to the next UTC month / year start (matches the backend buckets);
     * intraday / day / week tokens keep the fixed elapsed-minutes step.
     */
    timeframeCloseAt(lastTime) {
        const match = /^(\d+)([smMhHdDwWyY])$/.exec(this.timeframe || '');

        if (!match) {
            return lastTime + 60;
        }

        const amount = parseInt(match[1], 10);
        const rawUnit = match[2];
        const unit = rawUnit === 'M' ? 'M' : (rawUnit.toLowerCase() === 'y' ? 'Y' : rawUnit.toLowerCase());

        if (unit === 's') {
            return lastTime + amount;
        }

        if (unit === 'm' || unit === 'h') {
            return lastTime + (unit === 'h' ? amount * 60 : amount) * 60;
        }

        const timeZone = this.instrumentMeta?.timezone || 'UTC';

        try {
            const parts = timeZoneDateParts(lastTime * 1000, timeZone);

            if (unit === 'M') {
                const totalMonths = parts.year * 12 + parts.month + amount;
                const year = Math.floor(totalMonths / 12);
                const month = ((totalMonths % 12) + 12) % 12;

                return Math.floor(zonedWallTimeToUtcMs(year, month, 1, 0, 0, 0, timeZone) / 1000);
            }

            if (unit === 'Y') {
                return Math.floor(zonedWallTimeToUtcMs(parts.year + amount, 0, 1, 0, 0, 0, timeZone) / 1000);
            }

            const localDayUtc = Date.UTC(parts.year, parts.month, parts.day);
            const days = unit === 'w' ? amount * 7 : amount;
            const target = new Date(localDayUtc + days * 86400000);

            return Math.floor(zonedWallTimeToUtcMs(
                target.getUTCFullYear(),
                target.getUTCMonth(),
                target.getUTCDate(),
                0,
                0,
                0,
                timeZone,
            ) / 1000);
        } catch (error) {
            return lastTime + this.timeframeMinutes() * 60;
        }
    }

    liveDelay() {
        const liveConfig = this.config?.live || {};
        const baseMs = Math.max(250, Number(liveConfig.poll_ms) || 500);
        const secondsBaseMs = Math.max(250, Number(liveConfig.seconds_poll_ms) || 500);

        if (this.isMicroCandleType()) {
            return Math.max(250, Number(liveConfig.micro_poll_ms) || 500);
        }

        const seconds = this.timeframeSeconds();

        if (seconds < 60) {
            if (seconds <= 1) return secondsBaseMs;
            if (seconds <= 5) return Math.min(1500, Math.round(secondsBaseMs * 1.5));
            if (seconds <= 15) return Math.min(2000, secondsBaseMs * 2);

            return Math.min(3000, secondsBaseMs * 3);
        }

        // Every minute+ timeframe is aggregated from the tick-driven 1m tail server-side, so the
        // forming 1m/5m/15m/1h/4h/1D candle is as fresh as the base tick feed — poll all at baseMs
        // instead of the old slow 1.5s–10s cadence that made live candles look stale vs MT5.
        return baseMs;
    }

    // ---------------------------------------------------------------- loading

    async loadInitial() {
        if (!this.instrument) {
            return;
        }

        const seq = ++this.requestSeq;
        this.abortController?.abort();
        this.abortController = new AbortController();
        this.loadingOlder = false;
        this.loadingNewer = false;
        this.hasMoreNewer = false;
        this.trimmedNewer = false;
        this.trimmedOlder = false;
        this.setHistoryLoading(false);
        this.hoverCandle = null;
        this.gapTrackingReady = false;
        this.viewportReady = false;
        this.restorePending = false;
        clearTimeout(this.restoreAlignTimer);
        this.restoreAlignTimer = null;
        this.cancelViewAnimation();
        this.stopLiveTimers();
        this.setLoading(true);
        this.hideError();
        this.lastLiveSyncAt = null;
        this.resumeSyncPending = false;

        try {
            const payload = await fetchCandles(
                this.dataUrl,
                {
                    instrument: this.instrument,
                    timeframe: this.timeframe,
                    limit: INITIAL_LIMIT,
                    candleType: this.candleType,
                    candleSize: this.candleSize,
                },
                this.abortController.signal
            );

            if (seq !== this.requestSeq) {
                return;
            }

            if (this.isSecondsTimeframe(payload.timeframe || this.timeframe) && !(payload.candles || []).length) {
                throw new Error('Is symbol ke liye seconds candles available nahi hain. Dusra symbol ya timeframe choose karo.');
            }

            this.hasMore = !!payload.has_more;
            this.candles = (payload.candles || []).map((candle) => ({ ...candle }));
            this.liveEnabled = payload.instrument?.type === 'symbol';
            this.instrumentMeta = payload.instrument || this.instrumentMeta || null;
            this.timezone.setInstrument(this.instrumentMeta);
            this.setDigits(payload.instrument?.digits ?? 2);

            if (['time', 'ticks', 'range'].includes(payload.candle_type)) {
                this.candleType = payload.candle_type;

                if (this.candleType === 'time') {
                    this.candleSize = null;
                } else if (payload.candle_size !== null && payload.candle_size !== undefined) {
                    this.candleSize = Number(payload.candle_size);
                }
            }

            if (payload.instrument?.key) {
                this.instrumentPicker?.setValue(this.instrument, payload.instrument);
            }

            this.instrumentRestoredFromStorage = false;
            this.instrumentFallbackTried = false;

            this.updateQuoteLines(payload.quote);
            this.applySeriesData();
            this.refreshSwingLevels();
            this.refreshFvgZones();
            this.refreshBlockZones();
            this.focusRecent();
            this.setScrolledBack(false);
            this.renderLastLegend();
            if (payload.timeframe) {
                this.timeframe = payload.timeframe;
            }

            this.timeframeToken = this.timeframe;
            this.handleAutoFibSourceContextChanged();
            this.rangeSelectionFallbackTried = false;
            this.persistChartSelection();
            this.restorePending = this.restoreViewport();
            this.setScrolledBack(false);

            if (this.restorePending) {
                clearTimeout(this.restoreAlignTimer);
                this.restoreAlignTimer = window.setTimeout(() => {
                    this.restoreAlignTimer = null;
                    this.restorePending = false;
                }, 1500);
            }

            this.syncToolbar();
            this.engine?.onTimeframeChange();
            this.engine?.load(this.instrument);
            this.applyCountdownBucket(payload);
            this.startCountdown();
            this.lastLiveSyncAt = Date.now();
            this.scheduleLivePoll();
            // Let the focused range + price-scale width settle, then make sure the quote-card gap is intact.
            window.requestAnimationFrame(() => {
                if (seq !== this.requestSeq || this.destroyed) {
                    return;
                }

                this.gapTrackingReady = true;

                if (this.restorePending) {
                    this.alignFollowingGap();
                }

                this.ensureFollowingGap();
                this.viewportReady = true;
                this.maybePrefetchHistory();
                this.syncKeyHint();
            });
        } catch (error) {
            if (error.name === 'AbortError' || seq !== this.requestSeq) {
                return;
            }

            // The instrument restored from localStorage may no longer be accessible (access revoked,
            // symbol removed, dataset deleted). The backend validates it, so a 422 here falls back
            // once to the default instrument instead of showing an error page.
            if (
                this.instrumentRestoredFromStorage
                && !this.instrumentFallbackTried
                && error?.status === 422
                && this.config.default_instrument
                && this.instrument !== this.config.default_instrument
            ) {
                this.instrumentFallbackTried = true;
                this.instrumentRestoredFromStorage = false;
                this.instrument = this.config.default_instrument;
                this.instrumentMeta = null;

                if (this.candleType === 'range') {
                    this.candleSize = null;
                }

                this.instrumentPicker?.setValue(this.instrument, null);
                this.persistChartSelection();

                return this.loadInitial();
            }

            // A restored (or instrument-switched) Range size can fall outside the symbol's current
            // allowed band after price moves; retry once with the auto range size instead of a blank chart.
            if (
                this.candleType === 'range'
                && this.candleSize !== null
                && !this.rangeSelectionFallbackTried
                && String(error.message || '').toLowerCase().includes('range size')
            ) {
                this.rangeSelectionFallbackTried = true;
                this.candleSize = null;
                this.syncToolbar();

                return this.loadInitial();
            }

            this.candles = [];
            this.hasMore = false;
            this.hasMoreNewer = false;
            this.trimmedNewer = false;
            this.trimmedOlder = false;
            this.liveEnabled = false;
            this.applySeriesData();
            this.refreshSwingLevels();
            this.refreshFvgZones();
            this.refreshBlockZones();
            this.setScrolledBack(false);
            this.updateQuoteLines(null);
            this.renderLastLegend();
            this.timeframe = this.timeframeToken;
            this.countdownBucket = null;
            this.timezone.setInstrument(this.instrumentMeta);
            this.syncToolbar();
            this.showError(error.message || 'Chart data load nahi ho paya.');
        } finally {
            if (seq === this.requestSeq) {
                this.setLoading(false);
            }
        }
    }

    /**
     * Blank bars reserved to the right of the latest candle so it never ends up underneath the
     * floating countdown/spread card and a clear gap stays visible between them.
     */
    latestRightBars(barSpacing) {
        const cardWidth = this.quoteLayer?.pillWidth?.() ?? 0;

        if (!(cardWidth > 0) || !(barSpacing > 0)) {
            return DEFAULT_RIGHT_BARS;
        }

        // Logical range is fractional: exact bar count that leaves QUOTE_CARD_GAP px between the
        // latest candle (drawn at its slot centre) and the card's left edge. `rightBlank` bars put
        // the candle centre (rightBlank + 0.5) * barSpacing px left of the pane edge, and the card
        // occupies QUOTE_PILL_EDGE + cardWidth px there — solving for rightBlank keeps the gap
        // pixel-exact at every zoom level instead of jumping by whole bars.
        return Math.max(0, (QUOTE_PILL_EDGE + cardWidth + QUOTE_CARD_GAP) / barSpacing - 0.5);
    }

    /**
     * Runs a workspace-driven callback (data refresh, follow-gap anchoring) without letting the
     * resulting time-scale events be mistaken for the user scrolling away from the latest candle.
     */
    withFollowGuard(callback) {
        this.followGuardDepth++;

        try {
            return callback();
        } finally {
            this.followGuardDepth = Math.max(0, this.followGuardDepth - 1);
        }
    }

    /**
     * Applies a logical range that belongs to Auto-follow / view anchoring. The quote card changes
     * width by itself (countdown text grows/shrinks, spread digits), so range adjustments made to
     * keep the gap intact must never set `scrolledBack` — that would stop Auto-follow from keeping
     * the gap and show the Jump-to-latest button although the user never scrolled.
     */
    applyFollowRange(range) {
        if (!this.chart || !range || !Number.isFinite(range.from) || !Number.isFinite(range.to)) {
            return false;
        }

        const timeScale = this.chart.timeScale();
        const current = timeScale.getVisibleLogicalRange();

        if (current && Math.abs(current.from - range.from) < 0.001 && Math.abs(current.to - range.to) < 0.001) {
            return false;
        }

        this.withFollowGuard(() => {
            timeScale.setVisibleLogicalRange(range);
        });

        return true;
    }

    /**
     * Slots for the initial focus so each candle gets roughly DEFAULT_BAR_SPACING px on any screen width;
     * a fixed slot count made candles look squished on phones.
     */
    defaultFocusSlots(width, len) {
        if (!(width > 0)) {
            return Math.min(len, DEFAULT_FOCUS_BARS) + DEFAULT_RIGHT_BARS;
        }

        return clamp(Math.round(width / DEFAULT_BAR_SPACING), MIN_FOCUS_BARS, DEFAULT_FOCUS_BARS);
    }

    /**
     * Visible logical range that lands on the latest candle with the quote-card gap on the right.
     * `slots` = total logical slots visible; omit it to keep the chart's current zoom / bar spacing.
     */
    latestVisibleRange(slots = null) {
        const len = this.candles.length;
        const timeScale = this.chart.timeScale();
        const width = timeScale.width();
        const options = timeScale.options();
        const minSpacing = Math.max(1, Number(options.minBarSpacing) || 1.5);
        const current = timeScale.getVisibleLogicalRange();
        let totalSlots = slots;

        if (!(totalSlots > 0)) {
            totalSlots = current && current.to > current.from ? current.to - current.from + 1 : 0;
        }

        if (!(totalSlots > 0)) {
            totalSlots = this.defaultFocusSlots(width, len);
        }

        totalSlots = Math.max(2, totalSlots);

        if (width > 0) {
            totalSlots = Math.min(totalSlots, Math.max(2, Math.floor(width / minSpacing)));
        }

        // Logical range {from, to} covers (to - from + 1) bar slots across the full pane width,
        // so the real pixel spacing is width / (to - from + 1) — the same convention LWC uses.
        const spacing = width > 0 ? width / Math.max(1, totalSlots) : 0;
        let rightBars = this.latestRightBars(spacing);
        let to = len - 1 + rightBars;
        let from = to - totalSlots + 1;

        if (from < 0) {
            from = 0;

            if (width > 0) {
                const actualSpacing = width / Math.max(1, to - from + 1);
                rightBars = this.latestRightBars(actualSpacing);
                to = len - 1 + rightBars;
            }
        }

        return { from, to };
    }

    /**
     * Right-hand space the quote card needs at the current zoom. Uses the real LWC spacing
     * `width / (to - from + 1)`, so the latest candle keeps the exact same visible gap after
     * new candles / card width changes on every timeframe.
     */
    requiredRightBars(range = null) {
        const timeScale = this.chart?.timeScale?.();
        const current = range || timeScale?.getVisibleLogicalRange();
        const width = timeScale?.width?.() ?? 0;
        const span = current ? current.to - current.from : 0;
        const spacing = width > 0 && span > 0 ? width / (span + 1) : 0;

        return Math.max(0, this.latestRightBars(spacing));
    }

    /**
     * Re-anchors the current zoom span to the latest candle with the full quote-card gap while a
     * restored viewport settles (price-axis width can change after the first frame). Keeps the
     * span (candles-per-screen) and only moves the range horizontally.
     */
    alignFollowingGap() {
        if (!this.chart || this.candles.length === 0) {
            return;
        }

        const timeScale = this.chart.timeScale();
        const range = timeScale.getVisibleLogicalRange();
        const width = timeScale.width();
        const span = range ? range.to - range.from : 0;

        if (!range || !(width > 0) || !(span > 0)) {
            return;
        }

        const required = Math.max(0, this.latestRightBars(width / (span + 1)));
        const to = this.candles.length - 1 + required;
        const from = to - span;

        this.followRightBars = required;
        this.applyFollowRange({ from, to });
        this.setScrolledBack(false);
    }

    /**
     * Auto mode safety net: keeps the gap between the latest candle and the floating quote card
     * constant while the user is following the latest candle. The card width changes by itself
     * (countdown text grows/shrinks at format boundaries, spread digits change), so this nudges
     * the visible range right when the card got wider and left when it got narrower — every
     * timeframe / candle type ends up with the same target gap.
     */
    ensureFollowingGap() {
        if (!this.gapTrackingReady || this.destroyed || !this.chart || !this.autoScroll || this.scrolledBack || this.candles.length === 0) {
            return;
        }

        const timeScale = this.chart.timeScale();
        const range = timeScale.getVisibleLogicalRange();

        if (!range) {
            return;
        }

        const width = timeScale.width();
        const span = range.to - range.from;

        if (!(width > 0) || !(span > 0)) {
            return;
        }

        const required = Math.max(0, this.latestRightBars(width / (span + 1)));

        this.followRightBars = required;

        if (!(required > 0)) {
            return;
        }

        const rightBlank = range.to - (this.candles.length - 1);

        if (Math.abs(rightBlank - required) < 0.05) {
            return;
        }

        const to = this.candles.length - 1 + required;
        this.applyFollowRange({ from: to - span, to });
    }

    /**
     * Replay step follow: Auto mode only. Shifts the current zoom window right by the exact
     * number of newly revealed candles (1 bar per candle, same span/gap). Free mode or a
     * scrolled-back view is left untouched — the new candle simply appears at its next slot.
     */
    followReplayAppend(previousLength) {
        if (!this.chart || !this.autoScroll || this.scrolledBack) {
            return;
        }

        const added = this.candles.length - previousLength;

        if (added <= 0) {
            return;
        }

        const timeScale = this.chart.timeScale();
        const range = timeScale.getVisibleLogicalRange();

        if (!range || !(range.to - range.from > 0)) {
            this.focusRecent();

            return;
        }

        const next = { from: range.from + added, to: range.to + added };
        this.followRightBars = Math.max(0, next.to - (this.candles.length - 1));
        this.applyFollowRange(next);
    }

    /**
     * Free mode keeps the manual price scale, but a replay snapshot can sit at a very different
     * historical price than the live chart. Fit the manual scale once to the loaded snapshot
     * (visible candles), then lock it again so the user's Free-mode dragging still works.
     */
    fitFreePriceScaleToReplay() {
        if (!this.chart || this.viewMode !== 'free') {
            return;
        }

        const priceScale = this.chart.priceScale('right');

        if (!priceScale || priceScale.options().autoScale !== false) {
            return;
        }

        priceScale.applyOptions({ autoScale: true });
        window.requestAnimationFrame(() => {
            window.requestAnimationFrame(() => {
                if (this.destroyed || !this.chart || this.viewMode !== 'free') {
                    return;
                }

                const range = priceScale.getVisibleRange?.();
                priceScale.applyOptions({ autoScale: false });

                if (range && Number.isFinite(range.from) && Number.isFinite(range.to) && range.to > range.from) {
                    priceScale.setVisibleRange({ from: range.from, to: range.to });
                }
            });
        });
    }

    focusRecent() {
        const len = this.candles.length;

        if (len === 0) {
            return;
        }

        const width = this.chart.timeScale().width();
        const range = this.latestVisibleRange(this.defaultFocusSlots(width, len));

        this.followRightBars = Math.max(0, range.to - (len - 1));
        this.applyFollowRange(range);
    }

    async loadOlder() {
        if (this.loadingOlder || !this.hasMore || this.candles.length === 0) {
            return;
        }

        const seq = this.requestSeq;
        const jumpSeq = this.historyJumpSeq;
        const oldest = this.candles[0].time;
        const microReplay = this.isMicroReplayActive();
        const oldestOpenMs = microReplay && this.candles[0].open_msc !== undefined && this.candles[0].open_msc !== null
            ? Number(this.candles[0].open_msc)
            : null;
        this.loadingOlder = true;
        this.syncHistoryLoading();

        try {
            let payload;

            if (this.replayState.active && microReplay) {
                const cursorMs = Number(this.replayState.cursorMs) || 0;

                payload = await fetchReplay(this.replayUrl, {
                    instrument: this.instrument,
                    timeframe: this.timeframe,
                    limit: HISTORY_LIMIT,
                    asOf: Math.floor(cursorMs / 1000),
                    asOfMs: cursorMs,
                    before: null,
                    beforeMs: oldestOpenMs,
                    candleType: this.replayState.mode,
                    candleSize: this.candleSize,
                });
            } else if (this.replayState.active) {
                payload = await fetchReplay(this.replayUrl, {
                    instrument: this.instrument,
                    timeframe: this.timeframe,
                    limit: HISTORY_LIMIT,
                    asOf: this.replayState.cursor,
                    before: oldest,
                });
            } else {
                payload = await fetchCandles(this.dataUrl, {
                    instrument: this.instrument,
                    timeframe: this.timeframe,
                    limit: HISTORY_LIMIT,
                    before: oldest,
                    candleType: this.candleType,
                    candleSize: this.candleSize,
                });
            }

            if (seq !== this.requestSeq || jumpSeq !== this.historyJumpSeq) {
                return;
            }

            const older = (payload.candles || []).filter((candle) => {
                if (microReplay) {
                    if (oldestOpenMs !== null && candle.open_msc !== undefined && candle.open_msc !== null) {
                        return Number(candle.open_msc) < oldestOpenMs;
                    }

                    return candle.time < this.candles[0].time;
                }

                return candle.time < this.candles[0].time;
            });

            if (older.length > 0) {
                const timeScale = this.chart.timeScale();
                const range = timeScale.getVisibleLogicalRange();
                let next = [...older, ...this.candles];
                const nextRange = range ? { from: range.from + older.length, to: range.to + older.length } : null;

                // Bounded memory: while scrolling deep into history, drop bars far to the right
                // of the viewport; loadNewer() refills them quickly from the local archive.
                if (!this.replayState.active && next.length > MAX_LOADED_CANDLES) {
                    const keepEnd = Math.max(TRIM_TARGET_CANDLES, Math.ceil((nextRange?.to ?? 0) + TRIM_VIEWPORT_BUFFER));

                    if (keepEnd < next.length) {
                        next = next.slice(0, keepEnd);
                        this.trimmedNewer = true;
                        this.hasMoreNewer = true;
                    }
                }

                this.candles = next;
                this.hasMore = !!payload.has_more;
                this.trimmedOlder = false;
                this.applySeriesData();

                if (nextRange) {
                    timeScale.setVisibleLogicalRange(nextRange);
                }

                this.engine?.onCandlesChanged();
                this.refreshSwingLevels();
                this.refreshFvgZones();
                this.refreshBlockZones();
            } else {
                this.hasMore = false;
            }
        } catch (error) {
            if (error.name !== 'AbortError') {
                this.showError(error.message || 'Older candles load nahi hui.');
            }
        } finally {
            if (seq === this.requestSeq) {
                this.loadingOlder = false;
                this.syncHistoryLoading();
            }
        }
    }

    async loadNewer() {
        if (this.replayState.active || this.loadingNewer || !this.hasMoreNewer || this.candles.length === 0) {
            return;
        }

        const seq = this.requestSeq;
        const jumpSeq = this.historyJumpSeq;
        const newest = this.candles[this.candles.length - 1].time;
        this.loadingNewer = true;
        this.syncHistoryLoading();

        try {
            const payload = await fetchCandles(this.dataUrl, {
                instrument: this.instrument,
                timeframe: this.timeframe,
                limit: HISTORY_LIMIT,
                after: newest,
                candleType: this.candleType,
                candleSize: this.candleSize,
            });

            if (seq !== this.requestSeq || jumpSeq !== this.historyJumpSeq) {
                return;
            }

            const newer = (payload.candles || []).filter((candle) => candle.time > this.candles[this.candles.length - 1].time);

            if (newer.length > 0) {
                const timeScale = this.chart.timeScale();
                const range = timeScale.getVisibleLogicalRange();
                let next = [...this.candles, ...newer];
                let nextRange = range ? { from: range.from, to: range.to } : null;

                if (next.length > MAX_LOADED_CANDLES && nextRange) {
                    const maxDrop = Math.floor(nextRange.from - TRIM_VIEWPORT_BUFFER);

                    if (maxDrop > 0) {
                        const drop = Math.min(maxDrop, Math.max(0, next.length - TRIM_TARGET_CANDLES));

                        if (drop > 0) {
                            next = next.slice(drop);
                            nextRange = { from: nextRange.from - drop, to: nextRange.to - drop };
                            this.trimmedOlder = true;
                            this.hasMore = true;
                        }
                    }
                }

                this.candles = next;
                this.hasMoreNewer = !!payload.has_more_newer;
                this.trimmedNewer = this.hasMoreNewer;
                this.applySeriesData();

                if (nextRange) {
                    timeScale.setVisibleLogicalRange(nextRange);
                }

                this.engine?.onCandlesChanged();
                this.refreshSwingLevels();
                this.refreshFvgZones();
                this.refreshBlockZones();

                if (!this.trimmedNewer) {
                    this.applyCountdownBucket(payload);
                    this.updateCountdown();
                    this.scheduleLivePoll();
                }
            } else {
                this.hasMoreNewer = false;
            }
        } catch (error) {
            if (error.name !== 'AbortError') {
                this.showError(error.message || 'Newer candles load nahi hui.');
            }
        } finally {
            if (seq === this.requestSeq) {
                this.loadingNewer = false;
                this.syncHistoryLoading();
            }
        }
    }

    // ---------------------------------------------------------------- live polling + countdown

    /**
     * Tab / PWA / system-sleep resume: timers were throttled (or frozen) while the chart was
     * hidden, so fire the live sync immediately instead of waiting for the next scheduled tick.
     * The poll itself detects the hidden gap and backfills the missed candles.
     */
    handleAppResume() {
        if (this.destroyed || !this.liveEnabled || !this.instrument || this.replayState?.active) {
            return;
        }

        if (document.visibilityState === 'hidden' || this.trimmedNewer) {
            return;
        }

        this.resumeSyncPending = true;
        this.updateCountdown();

        if (this.polling) {
            return;
        }

        if (this.pollTimer) {
            clearTimeout(this.pollTimer);
            this.pollTimer = null;
        }

        this.pollLive({ resume: true });
    }

    scheduleLivePoll() {
        if (this.pollTimer) {
            clearTimeout(this.pollTimer);
            this.pollTimer = null;
        }

        if (this.destroyed || !this.liveEnabled || this.replayState?.active) {
            return;
        }

        this.pollTimer = setTimeout(() => this.pollLive(), this.liveDelay());
    }

    async pollLive(options = {}) {
        this.pollTimer = null;

        if (this.destroyed || this.polling || !this.liveEnabled || !this.instrument || this.replayState?.active) {
            return;
        }

        if (document.visibilityState === 'hidden' || this.trimmedNewer) {
            this.scheduleLivePoll();
            return;
        }

        const seq = this.requestSeq;
        const micro = this.isMicroCandleType();
        const liveLimit = micro
            ? Math.max(2, Math.min(50, Number(this.config?.live?.micro_live_limit) || 50))
            : 2;
        const resumeRequested = options.resume === true || this.resumeSyncPending === true;
        this.resumeSyncPending = false;
        let needsResync = false;
        let pollOk = false;
        this.polling = true;

        try {
            const payload = await fetchCandles(this.liveUrl, {
                instrument: this.instrument,
                timeframe: this.timeframe,
                limit: liveLimit,
                candleType: this.candleType,
                candleSize: this.candleSize,
            });

            if (seq === this.requestSeq && !this.destroyed) {
                pollOk = true;

                if (micro) {
                    if (this.microLiveNeedsResync(payload, liveLimit)) {
                        needsResync = true;
                    } else {
                        this.mergeLiveCandles(payload);
                    }
                } else if (this.timeLiveNeedsGapResync(payload, resumeRequested)) {
                    if (await this.repairLiveGap(payload, seq) === 'reload') {
                        needsResync = true;
                    }
                } else {
                    this.mergeLiveCandles(payload);
                }
            }
        } catch (error) {
            // Silent: keep the chart interactive and retry on the next tick.
        } finally {
            if (pollOk && seq === this.requestSeq && !this.destroyed) {
                this.lastLiveSyncAt = Date.now();
            }

            this.polling = false;

            if (needsResync) {
                this.loadInitial().catch(() => {});
            } else if (this.resumeSyncPending && !this.destroyed && document.visibilityState !== 'hidden') {
                // A resume happened while this poll was in flight — sync again right away.
                this.pollTimer = setTimeout(() => this.pollLive(), 0);
            } else {
                this.scheduleLivePoll();
            }
        }
    }

    /**
     * Time candles: the live endpoint only carries the latest two bars. If the incoming bars do
     * not continue the local series seamlessly (hidden tab / throttled timer / network drop left
     * missing bars in between), merging them directly would leave a silent hole in the chart.
     */
    timeLiveNeedsGapResync(payload, resumeRequested = false) {
        const incoming = payload?.candles || [];
        const last = this.candles[this.candles.length - 1];

        if (!last || incoming.length === 0) {
            return false;
        }

        const lastTime = Number(last.time);
        const firstTime = Number(incoming[0].time);
        const incomingLast = incoming[incoming.length - 1];
        const incomingLastTime = Number(incomingLast.time);

        if (incomingLastTime < lastTime) {
            return true;
        }

        const step = Math.max(1, this.timeframeSeconds());

        if (firstTime > lastTime && (firstTime - lastTime) > step * 1.5) {
            return true;
        }

        if (resumeRequested && incomingLastTime > lastTime && this.lastLiveSyncAt) {
            const elapsedMs = Date.now() - this.lastLiveSyncAt;

            if (elapsedMs > Math.max(2000, step * 1000 * 1.5)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Backfill every missed candle after the local tail through the existing "after" pagination
     * endpoint, then merge the combined run so the series stays continuous (Auto follow stays
     * on the latest candle; a scrolled-back / Free-mode viewport is preserved).
     */
    async repairLiveGap(payload, seq) {
        const current = this.candles[this.candles.length - 1];
        const incoming = payload?.candles || [];

        if (!current) {
            this.mergeLiveCandles(payload);

            return 'merged';
        }

        const targetTime = incoming.length > 0 ? Number(incoming[incoming.length - 1].time) : null;
        const result = await this.fetchMissedCandles(Number(current.time), targetTime);

        if (seq !== this.requestSeq || this.destroyed) {
            return 'stale';
        }

        if (!result.complete) {
            return 'reload';
        }

        const merged = new Map();

        result.candles.forEach((candle) => merged.set(Number(candle.time), candle));
        incoming.forEach((candle) => merged.set(Number(candle.time), candle));

        const combined = [...merged.values()].sort((a, b) => Number(a.time) - Number(b.time));

        if (combined.length === 0) {
            this.mergeLiveCandles(payload);

            return 'merged';
        }

        this.mergeLiveCandles({ ...payload, candles: combined });

        return 'merged';
    }

    async fetchMissedCandles(lastTime, targetTime = null) {
        const maxLimit = Math.max(50, Math.min(1500, Number(this.config?.limits?.max) || 1500));
        const pageLimit = Math.min(500, maxLimit);
        const maxPages = 8;
        let cursor = Number(lastTime);
        const collected = [];
        let complete = false;

        for (let page = 0; page < maxPages; page++) {
            const payload = await fetchCandles(this.dataUrl, {
                instrument: this.instrument,
                timeframe: this.timeframe,
                limit: pageLimit,
                after: cursor,
                candleType: this.candleType,
                candleSize: this.candleSize,
            });

            const list = (payload.candles || [])
                .filter((candle) => Number(candle.time) > cursor)
                .sort((a, b) => Number(a.time) - Number(b.time));

            if (list.length === 0) {
                break;
            }

            collected.push(...list);
            cursor = Number(list[list.length - 1].time);

            if (targetTime !== null && cursor >= Number(targetTime)) {
                complete = true;

                break;
            }

            if (!payload.has_more_newer) {
                break;
            }
        }

        return { candles: collected, complete };
    }

    /**
     * Tick/range bars are derived from a rolling tail on the server. If a long pause (hidden tab,
     * scrolled-back pause) produced more bars than one live response carries, or the UTC anchor
     * rolled over, reload the full micro history instead of leaving a silent gap in the series.
     */
    microLiveNeedsResync(payload, liveLimit) {
        const incoming = payload?.candles || [];
        const last = this.candles[this.candles.length - 1];

        if (!last || incoming.length === 0) {
            return false;
        }

        const first = incoming[0];
        const incomingLast = incoming[incoming.length - 1];

        if (Number(incomingLast.time) < Number(last.time)) {
            return true;
        }

        return incoming.length >= liveLimit && Number(first.time) > Number(last.time);
    }

    mergeLiveCandles(payload) {
        if (this.trimmedNewer) {
            this.updateQuoteLines(payload.quote);

            return;
        }

        const incoming = payload.candles || [];

        if (incoming.length === 0) {
            this.applyCountdownBucket(payload);
            this.updateQuoteLines(payload.quote);
            this.updateCountdown();

            return;
        }

        const last = this.candles[this.candles.length - 1];
        const incomingLast = incoming[incoming.length - 1];

        if (last && incomingLast.time === last.time) {
            // Same running candle → fast in-place update
            const merged = { ...last, ...incomingLast };
            this.candles[this.candles.length - 1] = merged;
            this.candleSeries.update(this.toCandlePoint(merged));
            this.volumeSeries.update(this.toVolumePoint(merged));
        } else if (!last || incomingLast.time > last.time) {
            // New candle started → finalise previous + append the new one.
            // Auto follow keeps the view pinned to the latest candle; otherwise the visible range stays put.
            const timeScale = this.chart.timeScale();
            let range = timeScale.getVisibleLogicalRange();
            const width = timeScale.width();
            const previousLength = this.candles.length;
            // Follow intent comes from the workspace's own state: the live quote card can briefly
            // change width at the rollover, which must not make the chart think the user scrolled away.
            const wasFollowing = this.autoScroll && !this.scrolledBack;

            incoming.forEach((candle) => {
                const index = this.candles.findIndex((existing) => existing.time === candle.time);

                if (index !== -1) {
                    this.candles[index] = candle;
                } else {
                    this.candles.push(candle);
                }
            });

            this.candles.sort((a, b) => a.time - b.time);
            const addedNew = this.candles.length > previousLength;

            if (this.candles.length > MAX_LOADED_CANDLES && range) {
                const maxDrop = Math.floor(range.from - TRIM_VIEWPORT_BUFFER);

                if (maxDrop > 0) {
                    const drop = Math.min(maxDrop, this.candles.length - TRIM_TARGET_CANDLES);

                    if (drop > 0) {
                        this.candles = this.candles.slice(drop);
                        range = { from: range.from - drop, to: range.to - drop };
                        this.trimmedOlder = true;
                        this.hasMore = true;
                    }
                }
            }

            this.applySeriesData();

            if (range) {
                if (wasFollowing && addedNew) {
                    const span = range.to - range.from;
                    const spacing = width > 0 && span > 0 ? width / (span + 1) : 0;
                    const rightBlank = Math.max(0, this.latestRightBars(spacing));
                    const to = this.candles.length - 1 + rightBlank;

                    this.followRightBars = rightBlank;
                    this.applyFollowRange({ from: to - span, to });
                } else {
                    this.applyFollowRange(range);
                }
            }

            // The logical range itself may not change (auto follow off) — re-evaluate whether the latest candle is still visible.
            this.setScrolledBack(!this.isAtRightEdge(timeScale.getVisibleLogicalRange()));
        } else {
            // Only older buckets changed → replace data silently
            let touched = false;

            incoming.forEach((candle) => {
                const index = this.candles.findIndex((existing) => existing.time === candle.time);

                if (index !== -1 && index < this.candles.length - 1) {
                    this.candles[index] = candle;
                    touched = true;
                }
            });

            if (touched) {
                this.applySeriesData();
            }
        }

        this.applyCountdownBucket(payload);
        this.updateQuoteLines(payload.quote);
        this.updateCountdown();
        this.ensureFollowingGap();

        if (!this.hoverCandle) {
            this.renderLastLegend();
        }

        this.refreshSwingLevels();
        this.refreshFvgZones();
        this.refreshBlockZones();
        this.refreshMovingAverages();
        this.maybeRefreshAutoFibLiveSource();
        this.refreshAutoFibonacci();
        this.engine?.onCandlesChanged();
    }

    /**
     * Candle-close countdown — painted by QuoteLayer as a pill attached to the live ASK/BID
     * lines, so it moves up/down with price and always answers "candle kab close hogi?".
     * Time candles show time-left, tick bars show remaining ticks and range bars show the
     * remaining price distance to the next bar.
     */
    applyCountdownBucket(payload) {
        if (!payload || typeof payload !== 'object') {
            return;
        }

        const serverMs = Number(payload.server_time_ms);

        if (Number.isFinite(serverMs) && serverMs > 0) {
            this.serverClockOffsetMs = serverMs - Date.now();
        }

        const last = this.candles[this.candles.length - 1];
        const start = Number(payload.bucket_start);
        const end = Number(payload.bucket_end);

        if (last && Number.isFinite(start) && Number.isFinite(end) && start === Number(last.time)) {
            this.countdownBucket = { time: Number(last.time), closeAt: end };
        } else {
            this.countdownBucket = null;
        }
    }

    nowMs() {
        return Date.now() + (Number(this.serverClockOffsetMs) || 0);
    }

    startCountdown() {
        if (this.countdownTimer) {
            clearInterval(this.countdownTimer);
            this.countdownTimer = null;
        }

        this.countdown = null;

        if (!this.liveEnabled || this.replayState?.active) {
            this.quoteLayer?.redraw();

            return;
        }

        this.updateCountdown();
        this.countdownTimer = setInterval(() => this.updateCountdown(), COUNTDOWN_TICK_MS);
    }

    updateCountdown() {
        if (!this.liveEnabled || this.replayState?.active) {
            return;
        }

        if (this.trimmedNewer) {
            this.countdown = null;
            this.quoteLayer?.redraw();

            return;
        }

        const last = this.candles[this.candles.length - 1];

        if (!last) {
            this.countdown = null;
            this.quoteLayer?.redraw();

            return;
        }

        if (this.candleType === 'ticks') {
            const total = Math.max(1, Math.round(Number(this.candleSize) || Number(this.config.candle_types?.ticks?.default) || 100));
            const filled = Math.max(0, Number(last.volume) || 0);
            const remaining = Math.max(0, total - filled);
            this.countdown = { mode: 'ticks', remaining, total };
            this.quoteLayer?.redraw();
            this.ensureFollowingGap();

            return;
        }

        if (this.candleType === 'range') {
            const total = Math.max(0, Number(this.candleSize) || 0);
            const span = Math.max(0, Number(last.high) - Number(last.low));
            const remaining = Math.max(0, total - span);
            this.countdown = { mode: 'range', remaining, total, digits: Number(this.digits) || 2 };
            this.quoteLayer?.redraw();
            this.ensureFollowingGap();

            return;
        }

        const closeAt = this.countdownBucket && Number(this.countdownBucket.time) === Number(last.time)
            ? Number(this.countdownBucket.closeAt)
            : this.timeframeCloseAt(last.time);
        const candleSeconds = Math.max(1, closeAt - last.time);
        const nowMs = this.nowMs();
        const remaining = closeAt - nowMs / 1000;

        if (remaining <= 0) {
            this.countdown = { seconds: 0, total: candleSeconds };
            this.quoteLayer?.redraw();
            this.ensureFollowingGap();

            const zeroKey = `${last.time}:${closeAt}`;

            // Poll once immediately at rollover, then let the normal liveDelay cadence take over
            // so a closed/stale market does not hammer the API every few seconds.
            if (!this.polling && this.zeroPolledKey !== zeroKey) {
                this.zeroPolledKey = zeroKey;
                this.lastZeroPollAt = nowMs;
                this.pollTimer && clearTimeout(this.pollTimer);
                this.pollLive();
            }

            return;
        }

        this.countdown = { seconds: Math.ceil(remaining), total: candleSeconds };
        this.quoteLayer?.redraw();
        this.ensureFollowingGap();
    }

    stopLiveTimers() {
        if (this.pollTimer) {
            clearTimeout(this.pollTimer);
            this.pollTimer = null;
        }

        if (this.countdownTimer) {
            clearInterval(this.countdownTimer);
            this.countdownTimer = null;
        }
        this.countdown = null;
        this.countdownBucket = null;
    }

    // ---------------------------------------------------------------- series data

    toCandlePoint(candle) {
        return { time: candle.time, open: candle.open, high: candle.high, low: candle.low, close: candle.close };
    }

    toVolumePoint(candle) {
        const colors = this.candleColors();

        return {
            time: candle.time,
            value: candle.volume ?? 0,
            color: candle.close >= candle.open ? colors.volumeUp : colors.volumeDown,
        };
    }

    volumeData() {
        return this.candles.map((candle) => this.toVolumePoint(candle));
    }

    applySeriesData() {
        this.withFollowGuard(() => {
            this.candleSeries.setData(this.candles.map((candle) => this.toCandlePoint(candle)));
            this.volumeSeries.setData(this.volumeData());
        });
        this.refreshMovingAverages();
        this.refreshAutoFibonacci();
        this.scheduleFutureTimelineRefresh();
        window.requestAnimationFrame(() => {
            this.updateTimezonePosition();
            this.updateMascotAvoidance();
        });
    }

    /**
     * Lightweight-charts only draws time-axis marks at data points, so the blank area to the right
     * of the latest candle has no timeline. Project future bucket timestamps into an invisible
     * whitespace-only series (never into candleSeries, so live candle updates never hit a future
     * timestamp) for as many slots as the current viewport shows to the right of the last candle.
     */
    scheduleFutureTimelineRefresh() {
        if (this.futureTimelineFrame || this.destroyed) {
            return;
        }

        this.futureTimelineFrame = window.requestAnimationFrame(() => {
            this.futureTimelineFrame = null;
            this.refreshFutureTimeline();
        });
    }

    futureTimelinePoints(count) {
        const len = this.candles.length;
        const last = this.candles[len - 1];
        const lastTime = Number(last?.time);

        if (!Number.isFinite(lastTime)) {
            return [];
        }

        const micro = this.isMicroCandleType();
        let microStep = 1;

        if (micro) {
            for (let i = len - 2; i >= Math.max(0, len - 4); i--) {
                const diff = Number(this.candles[i + 1].time) - Number(this.candles[i].time);

                if (diff > 0) {
                    microStep = Math.max(1, Math.round(diff));

                    break;
                }
            }
        }

        const points = [];
        let anchor = lastTime;

        for (let i = 0; i < count; i++) {
            anchor = micro ? anchor + microStep : this.timeframeCloseAt(anchor);

            if (!Number.isFinite(anchor) || anchor <= lastTime) {
                break;
            }

            points.push({ time: anchor });
        }

        return points;
    }

    refreshFutureTimeline() {
        if (!this.chart || !this.futureTimeSeries || this.candles.length === 0) {
            if (this.futureTimeSeries && this.futureTimelineKey !== '') {
                this.futureTimelineKey = '';
                this.withFollowGuard(() => {
                    this.futureTimeSeries.setData([]);
                });
            }

            return;
        }

        const len = this.candles.length;
        const last = this.candles[len - 1];
        const timeScale = this.chart.timeScale();
        const range = timeScale.getVisibleLogicalRange();
        const edge = range && Number.isFinite(range.to) ? range.to : len - 1 + DEFAULT_RIGHT_BARS;
        const slots = Math.min(300, Math.max(DEFAULT_RIGHT_BARS, Math.ceil(edge - (len - 1)) + 2));
        const key = `${last.time}|${this.instrument}|${this.timeframe}|${this.candleType}|${this.candleSize}|${slots}`;

        if (key === this.futureTimelineKey) {
            return;
        }

        const points = this.futureTimelinePoints(slots);

        if (points.length === 0) {
            return;
        }

        this.futureTimelineKey = key;
        this.withFollowGuard(() => {
            this.futureTimeSeries.setData(points);
        });
    }

    // ---------------------------------------------------------------- quote, price lines, legend

    /**
     * Live ASK / BID dotted lines across the chart (green ask, red bid) with matching axis tags.
     * Lines are updated in place (applyOptions) so they glide with every quote instead of flickering,
     * and the series' own grey last-price line is hidden while they are on to keep the chart clean.
     */
    updateQuoteLines(quote) {
        const bid = Number(quote?.bid);
        const ask = Number(quote?.ask);
        const hasQuote = Number.isFinite(bid) && Number.isFinite(ask) && bid > 0 && ask > 0;

        this.quotePrices = hasQuote ? { bid, ask } : null;
        this.applyQuoteVisibility();
    }

    applyQuoteVisibility() {
        const prices = this.quotePrices;
        const showAsk = this.canvasSettings.showAsk !== false;
        const showBid = this.canvasSettings.showBid !== false;

        if (prices) {
            if (showAsk) {
                this.askLine = this.syncQuoteLine(this.askLine, prices.ask, QUOTE_ASK_COLOR);
            } else if (this.askLine) {
                this.candleSeries.removePriceLine(this.askLine);
                this.askLine = null;
            }

            if (showBid) {
                this.bidLine = this.syncQuoteLine(this.bidLine, prices.bid, QUOTE_BID_COLOR);
            } else if (this.bidLine) {
                this.candleSeries.removePriceLine(this.bidLine);
                this.bidLine = null;
            }

            this.setSeriesPriceLine(false);
        } else {
            if (this.bidLine) {
                this.candleSeries.removePriceLine(this.bidLine);
                this.bidLine = null;
            }

            if (this.askLine) {
                this.candleSeries.removePriceLine(this.askLine);
                this.askLine = null;
            }

            this.setSeriesPriceLine(true);
        }

        this.quoteLayer?.redraw();
        this.updateMascotAvoidance();

        window.requestAnimationFrame(() => {
            if (!this.destroyed && this.viewportReady && this.autoScroll && !this.scrolledBack) {
                this.ensureFollowingGap?.();
            }
        });
    }

    /**
     * Native price line = coloured axis tag only (just the price, no ASK/BID words). The visible
     * red/green dotted lines across the chart are painted by QuoteLayer, which keeps them
     * separated when the spread is narrower than a pixel.
     */
    quoteLineOptions(price, color) {
        return {
            price,
            color,
            lineWidth: QUOTE_LINE_WIDTH,
            lineStyle: LineStyle.Dotted,
            lineVisible: false,
            axisLabelVisible: true,
            axisLabelColor: color,
            axisLabelTextColor: '#ffffff',
            title: '',
        };
    }

    syncQuoteLine(line, price, color) {
        if (!line) {
            return this.candleSeries.createPriceLine(this.quoteLineOptions(price, color));
        }

        const current = typeof line.options === 'function' ? Number(line.options().price) : NaN;

        if (!Number.isFinite(current) || Math.abs(current - price) > 1e-12) {
            if (typeof line.applyOptions === 'function') {
                line.applyOptions({ price });
            } else {
                this.candleSeries.removePriceLine(line);

                return this.candleSeries.createPriceLine(this.quoteLineOptions(price, color));
            }
        }

        return line;
    }

    setSeriesPriceLine(visible) {
        if (this.seriesPriceLineVisible === visible) {
            return;
        }

        this.seriesPriceLineVisible = visible;
        // Hide both the series' grey price line and its last-value axis tag while ASK/BID tags own the axis,
        // so the scale shows exactly two price labels (green ask + red bid).
        this.candleSeries.applyOptions({ priceLineVisible: visible, lastValueVisible: visible });
    }

    /**
     * Drawing price labels (position entry/target/stop, horizontal lines) rendered as native
     * price-axis tags — same look as the ASK/BID markers — so nothing sits on top of the candles.
     * The engine calls this on every paint frame; actual price line updates are deferred to rAF
     * unless the caller explicitly asks for an immediate sync (e.g. clearing a temporary range).
     */
    queueDrawingAxisLabels(labels, immediate = false) {
        this.pendingAxisLabels = labels;

        if (immediate) {
            this.applyDrawingAxisLabels(labels);

            return;
        }

        if (this.axisLabelFrame !== null) {
            return;
        }

        this.axisLabelFrame = window.requestAnimationFrame(() => {
            this.axisLabelFrame = null;
            this.applyDrawingAxisLabels(this.pendingAxisLabels || []);
        });
    }

    applyDrawingAxisLabels(labels) {
        if (this.destroyed || !this.candleSeries) {
            return;
        }

        const signature = labels.map((label) => `${label.price}:${label.color}`).join('|');

        if (signature === this.drawingAxisSignature) {
            return;
        }

        this.drawingAxisSignature = signature;
        this.drawingAxisLines.forEach((line) => this.candleSeries.removePriceLine(line));
        this.drawingAxisLines = labels.map((label) =>
            this.candleSeries.createPriceLine({
                price: label.price,
                color: label.color,
                lineWidth: 1,
                lineStyle: LineStyle.Solid,
                lineVisible: false,
                axisLabelVisible: true,
                title: '',
                axisLabelColor: label.color,
                axisLabelTextColor: '#ffffff',
            })
        );
    }

    renderLastLegend() {
        this.renderLegend(this.candles[this.candles.length - 1] || null);
    }

    renderLegend(candle) {
        if (!this.legendEl) {
            return;
        }

        if (!candle) {
            this.legendEl.innerHTML = '<span>—</span>';

            return;
        }

        const d = this.digits;
        const f = (value) => Number(value).toFixed(d);
        const index = this.candles.findIndex((item) => item.time === candle.time);
        const prev = index > 0 ? this.candles[index - 1] : null;
        const base = prev ? prev.close : candle.open;
        const change = candle.close - base;
        const pct = base !== 0 ? (change / base) * 100 : 0;
        const tone = change >= 0 ? 'text-emerald-600 dark:text-emerald-400' : 'text-rose-600 dark:text-rose-400';
        const sign = change >= 0 ? '+' : '';
        const sep = '<span class="chart-legend-sep text-slate-300 dark:text-slate-600" aria-hidden="true">·</span>';
        const pair = (label, valueHtml) => `<span class="chart-legend-pair">${label} ${valueHtml}</span>`;

        const parts = [
            pair('O', `<b class="text-slate-700 dark:text-slate-200 tabular-nums">${f(candle.open)}</b>`),
            sep,
            pair('H', `<b class="text-slate-700 dark:text-slate-200 tabular-nums">${f(candle.high)}</b>`),
            sep,
            pair('L', `<b class="text-slate-700 dark:text-slate-200 tabular-nums">${f(candle.low)}</b>`),
            sep,
            pair('C', `<b class="${tone} tabular-nums">${f(candle.close)}</b>`),
            sep,
            `<span class="chart-legend-change ${tone} tabular-nums">${sign}${f(change)} (${sign}${pct.toFixed(2)}%)</span>`,
        ];

        this.legendEl.innerHTML = parts.join('');
    }

    applyTheme() {
        const p = palette(isDark());

        this.chart.applyOptions({
            layout: { textColor: p.text },
            grid: { vertLines: { color: p.grid }, horzLines: { color: p.grid } },
            rightPriceScale: { borderColor: p.border },
            timeScale: { borderColor: p.border },
            crosshair: {
                vertLine: { color: p.crosshair },
                horzLine: { color: p.crosshair },
            },
        });
        this.applyCandleColors();
        this.engine?.redraw();
    }

    // ---------------------------------------------------------------- drawings (Step 9)

    /**
     * Horizontal strip of the pane hidden behind the floating tools dock (CSS px from the pane's left edge).
     */
    paneInsetLeft() {
        if (!this.drawDockEl || !this.canvasEl) {
            return 0;
        }

        const dock = this.drawDockEl.getBoundingClientRect();
        const canvas = this.canvasEl.getBoundingClientRect();

        if (dock.width <= 0 || dock.height <= 0) {
            return 0;
        }

        return Math.max(0, Math.round(dock.right - canvas.left + 8));
    }

    initDrawingEngine() {
        this.engine = new DrawingEngine({
            canvasEl: this.canvasEl,
            chart: this.chart,
            series: this.candleSeries,
            editorEl: this.textEditorEl,
            getCandles: () => this.candles,
            getDigits: () => this.digits,
            getPaneInsetLeft: () => this.paneInsetLeft(),
            setAxisLabels: (labels, immediate) => this.queueDrawingAxisLabels(labels, immediate),
            isDark: () => isDark(),
            getTimeframe: () => this.timeframeToken,
            getTimeframeMinutes: () => this.timeframeMinutes(),
            getFallbackStep: () => this.timeframeMinutes() * 60,
            formatDrawingTime: (time) => this.timezone.formatDrawingTime(time, this.timeframeMinutes()),
            formatPinDateTime: (time, showDate, showTime) => this.timezone.formatPinDateTime(time, showDate, showTime),
            apiUrl: this.drawingsUrl,
            notify: (message) => this.showDrawToast(message),
            onChange: (state) => this.syncDrawingToolbar(state),
            setChartInteraction: (enabled) => this.setChartInteraction(enabled),
            openProperties: () => this.openDrawingProperties(),
            openCanvasSettings: (point) => this.openCanvasSettings(point),
            setQuickEditAnchor: (rect) => this.positionQuickEdit(rect),
        });
    }

    // ---------------------------------------------------------------- go to date & time

    initGotoDateTime() {
        this.gotoToggleBtn?.addEventListener('click', () => this.openGotoPopup());
        this.gotoSubmitBtn?.addEventListener('click', () => this.submitGotoForm());
        this.gotoAtInput?.addEventListener('keydown', (event) => {
            if (event.key === 'Enter') {
                event.preventDefault();
                this.submitGotoForm();
            }
        });
        this.gotoAtInput?.addEventListener('input', () => this.setGotoError(''));
        this.onGotoPopupClosed = (event) => {
            if (event.detail === GOTO_POPUP) {
                this.gotoToggleBtn?.setAttribute('aria-expanded', 'false');
            }
        };
        window.addEventListener('popup-closed', this.onGotoPopupClosed);
    }

    gotoInputZone() {
        return this.candleType === 'time' && this.timeframeSeconds() >= 86400
            ? this.timezone.bucketZone()
            : this.timezone.displayZone();
    }

    gotoInputZoneDescription() {
        if (this.candleType === 'time' && this.timeframeSeconds() >= 86400) {
            return `${this.timezone.bucketZone()} · daily bucket timezone`;
        }

        return this.timezone.zoneDescription();
    }

    formatGotoInputValue(epochMs, withSeconds = false) {
        const ms = Number(epochMs);

        if (!Number.isFinite(ms)) {
            return '';
        }

        const parts = timeZoneDateParts(ms, this.gotoInputZone());

        return `${parts.year}-${pad2(parts.month + 1)}-${pad2(parts.day)}T${pad2(parts.hour)}:${pad2(parts.minute)}${withSeconds ? `:${pad2(parts.second)}` : ''}`;
    }

    setGotoError(message = '') {
        if (!this.gotoErrorEl) {
            return;
        }

        this.gotoErrorEl.textContent = message || '';
        this.gotoErrorEl.classList.toggle('hidden', !message);
    }

    setGotoBusy(busy) {
        this.gotoBusy = !!busy;

        if (this.gotoAtInput) {
            this.gotoAtInput.disabled = this.gotoBusy;
        }

        if (this.gotoSubmitBtn) {
            this.gotoSubmitBtn.disabled = this.gotoBusy;
        }

        if (this.gotoSubmitLabelEl) {
            this.gotoSubmitLabelEl.textContent = this.gotoBusy ? 'Jumping…' : 'Go to time';
        }
    }

    syncGotoPopup() {
        if (this.gotoTzEl && this.timezone) {
            this.gotoTzEl.textContent = this.gotoInputZoneDescription();
        }

        if (this.gotoAtInput) {
            this.gotoAtInput.step = this.isSecondsTimeframe() || this.candleType !== 'time' ? '1' : '60';
        }

        if (this.gotoHintEl) {
            this.gotoHintEl.textContent = this.replayState?.active
                ? 'Replay active hai — go-to current replay candles ke andar chalega; door ki date ke liye pehle Exit replay karein.'
                : 'Selected timezone me date & time choose karo — chart automatically wahan slide karega.';
        }
    }

    openGotoPopup() {
        const store = window.Alpine?.store?.('popup');

        if (!store) {
            return;
        }

        this.setGotoError('');
        this.setGotoBusy(false);
        this.syncGotoPopup();

        if (this.gotoAtInput && this.candles?.length) {
            const range = this.chart?.timeScale?.().getVisibleLogicalRange?.();
            let index = this.candles.length - 1;

            if (range && Number.isFinite(range.from) && Number.isFinite(range.to)) {
                index = Math.max(0, Math.min(this.candles.length - 1, Math.round((range.from + range.to) / 2)));
            }

            const anchorSec = Number(this.candles[index]?.time);
            const anchorMs = Number.isFinite(anchorSec) ? anchorSec * 1000 : this.nowMs();
            const withSeconds = this.candleType === 'time' && this.isSecondsTimeframe();
            this.gotoAtInput.value = this.formatGotoInputValue(anchorMs, withSeconds);
            this.gotoAtInput.step = withSeconds || this.candleType !== 'time' ? '1' : '60';
        }

        this.gotoToggleBtn?.setAttribute('aria-expanded', 'true');
        store.open(GOTO_POPUP);
        window.requestAnimationFrame(() => {
            this.gotoAtInput?.focus({ preventScroll: true });
            this.gotoAtInput?.select?.();
        });
    }

    async submitGotoForm() {
        if (this.gotoBusy) {
            return;
        }

        this.setGotoError('');
        const raw = String(this.gotoAtInput?.value || '').trim();

        if (raw === '') {
            this.setGotoError('Date & time select karein.');

            return;
        }

        const ms = this.timezone.parseDateTimeLocalToMs(raw, this.gotoInputZone());

        if (ms === null || !Number.isFinite(ms)) {
            this.setGotoError('Valid date & time daalein.');

            return;
        }

        this.setGotoBusy(true);

        try {
            const result = await this.gotoChartDateTime(ms);

            if (result?.stale) {
                return;
            }

            window.Alpine?.store?.('popup')?.close?.(GOTO_POPUP);
            this.gotoToggleBtn?.setAttribute('aria-expanded', 'false');
        } catch (error) {
            if (error?.name === 'AbortError') {
                return;
            }

            this.setGotoError(error?.message || 'Time par jump nahi ho paya.');
        } finally {
            this.setGotoBusy(false);
        }
    }

    initReplay() {
        if (!this.isFeatureAllowed('replay')) {
            if (this.replayToggleBtn) {
                this.replayToggleBtn.style.display = 'none';
                this.replayToggleBtn.setAttribute('aria-hidden', 'true');
            }

            return;
        }

        this.replayToggleBtn?.addEventListener('click', () => this.openReplayPopup());
        this.replayStartBtn?.addEventListener('click', () => this.startReplayFromInput());
        this.replayAtInput?.addEventListener('input', () => {
            this.hideReplayError();
            this.queueReplayAvailabilityCheck();
        });
        this.replayAtInput?.addEventListener('change', () => {
            this.hideReplayError();
            this.queueReplayAvailabilityCheck(0);
        });
        this.replayMsInput?.addEventListener('input', () => {
            this.hideReplayError();
            this.queueReplayAvailabilityCheck();
        });
        this.replayMsInput?.addEventListener('change', () => {
            this.hideReplayError();
            this.queueReplayAvailabilityCheck(0);
        });
        this.replayUseNearestBtn?.addEventListener('click', () => this.useNearestReplayTime());
        this.replayPlayBtn?.addEventListener('click', () => this.toggleReplayPlayback());
        this.replayStepBtn?.addEventListener('click', () => {
            this.pauseReplay();
            this.stepReplay();
        });
        this.replaySpeedSelect?.addEventListener('change', () => {
            this.replayState.speed = this.normalizeReplaySpeed(this.replaySpeedSelect.value);

            if (this.replayState.playing) {
                this.scheduleReplayTick();
            }

            this.updateReplayCountdown();
        });
        this.replayExitBtn?.addEventListener('click', () => this.exitReplay());
        this.replayQuickBtns.forEach((button) => {
            button.addEventListener('click', () => this.applyReplayQuick(button.dataset.chartReplayQuick));
        });
        this.replayDragHandle?.addEventListener('pointerdown', (event) => this.startReplayWidgetDrag(event));
        this.replayDragHandle?.addEventListener('dblclick', (event) => {
            if (event.target.closest?.('button, select, input, a')) {
                return;
            }

            this.resetReplayWidgetLayout(true);
        });
        this.replayResizeHandle?.addEventListener('pointerdown', (event) => this.startReplayWidgetResize(event));

        if (typeof ResizeObserver !== 'undefined' && this.replayBarEl?.parentElement) {
            this.replayWidgetResizeObserver = new ResizeObserver(() => this.handleReplayWidgetContainerResize());
            this.replayWidgetResizeObserver.observe(this.replayBarEl.parentElement);
        }

        this.restoreReplayWidgetLayout();
        this.onReplayPopupClosed = (event) => {
            if (event.detail === REPLAY_POPUP) {
                this.replayToggleBtn?.setAttribute('aria-expanded', 'false');
            }
        };
        window.addEventListener('popup-closed', this.onReplayPopupClosed);
        this.replayState.speed = this.normalizeReplaySpeed(this.replaySpeedSelect?.value);
        this.syncReplayUi();
    }

    normalizeReplaySpeed(value) {
        const speed = Number(value);

        return Math.min(2, Math.max(0.25, Number.isFinite(speed) && speed > 0 ? speed : 1));
    }

    formatReplayUtc(epochSeconds, withSeconds = this.isSecondsTimeframe()) {
        return this.timezone.formatDateTime(epochSeconds, withSeconds);
    }

    formatReplayUtcMs(epochMs) {
        return this.timezone.formatDateTimeMs(epochMs);
    }

    formatReplayUtcMsCompact(epochMs) {
        return this.timezone.formatDateTimeMsCompact(epochMs);
    }

    formatReplayClockSecMs(epochMs) {
        const date = new Date(Number(epochMs));

        if (Number.isNaN(date.getTime())) {
            return '—';
        }

        const millis = String(date.getUTCMilliseconds()).padStart(3, '0');

        return `${pad2(date.getUTCSeconds())}.${millis}`;
    }

    isMicroReplayMode() {
        return this.candleType === 'ticks' || this.candleType === 'range';
    }

    isMicroReplayActive() {
        return this.replayState.active && ['ticks', 'range'].includes(this.replayState.mode);
    }

    isSecondsReplayMode() {
        return this.candleType === 'time' && this.isSecondsTimeframe();
    }

    replayBaseStep() {
        return this.isSecondsReplayMode() ? 1 : REPLAY_BASE_STEP_SECONDS;
    }

    replayTypeLabel(mode = this.replayState.mode || this.candleType) {
        if (mode === 'ticks') {
            return 'Ticks';
        }

        if (mode === 'range') {
            return 'Range';
        }

        return 'Time';
    }

    formatReplayPayloadTime(payload, value, msValue = null) {
        if (payload?.unit === 'ms') {
            return this.formatReplayUtcMs(msValue ?? value);
        }

        return this.formatReplayUtc(value);
    }

    formatReplayDuration(seconds) {
        return formatCountdownDuration(seconds);
    }

    datetimeLocalFromEpoch(epochSeconds, withSeconds = false) {
        return this.timezone.datetimeLocalValue(Number(epochSeconds) * 1000, withSeconds);
    }

    datetimeLocalFromMs(epochMs) {
        return this.timezone.datetimeLocalValue(Number(epochMs), true);
    }

    epochFromReplayInput(value) {
        const ms = this.timezone.parseDateTimeLocalToMs(value);

        return ms === null ? null : Math.floor(ms / 1000);
    }

    setReplayInputFromMs(epochMs, micro = this.isMicroReplayMode()) {
        const ms = Math.max(0, Math.floor(Number(epochMs) || 0));

        if (this.replayAtInput) {
            this.replayAtInput.value = micro
                ? this.datetimeLocalFromMs(ms)
                : this.datetimeLocalFromEpoch(Math.floor(ms / 1000), this.isSecondsReplayMode());
        }

        if (this.replayMsInput) {
            this.replayMsInput.value = micro ? String(ms % 1000) : '0';
        }
    }

    replayInputMs() {
        const baseSeconds = this.epochFromReplayInput(this.replayAtInput?.value);

        if (baseSeconds === null) {
            return null;
        }

        if (!this.isMicroReplayMode()) {
            return baseSeconds * 1000;
        }

        const ms = Math.min(999, Math.max(0, Math.round(Number(this.replayMsInput?.value) || 0)));

        return baseSeconds * 1000 + ms;
    }

    syncReplayInputPrecision() {
        const micro = this.isMicroReplayMode();
        const precise = micro || this.isSecondsReplayMode();

        if (this.replayMsWrapEl) {
            this.replayMsWrapEl.hidden = !micro;
        }

        if (this.replayAtInput) {
            this.replayAtInput.step = precise ? '1' : '60';

            const value = this.replayAtInput.value;

            if (value) {
                if (precise && value.length === 16) {
                    this.replayAtInput.value = `${value}:00`;
                } else if (!precise && value.length > 16) {
                    this.replayAtInput.value = value.slice(0, 16);
                }
            }
        }

        if (this.replayMsInput && !micro) {
            this.replayMsInput.value = '0';
        }
    }

    async loadReplayAvailability(atValue) {
        if (!this.instrument || !this.replayAvailabilityUrl) {
            return null;
        }

        const micro = this.isMicroReplayMode();
        const value = Math.floor(Number(atValue));
        const payload = await fetchReplayAvailability(
            this.replayAvailabilityUrl,
            this.instrument,
            micro ? Math.floor(value / 1000) : value,
            {
                atMs: micro ? value : null,
                timeframe: micro ? null : this.timeframe,
                candleType: micro ? this.candleType : 'time',
                candleSize: micro ? this.candleSize : null,
            },
        );

        if (payload?.instrument?.key && payload.instrument.key !== this.instrument) {
            return null;
        }

        this.replayAvailability = payload;

        return payload;
    }

    nearestReplayCandidate(payload) {
        if (!payload) {
            return null;
        }

        const ms = payload.unit === 'ms';
        const at = Number(ms ? payload.at_ms : payload.at);
        const values = ms
            ? [payload.nearest_before_ms, payload.nearest_after_ms]
            : [payload.nearest_before, payload.nearest_after];
        const candidates = values
            .filter((value) => value !== null && value !== undefined && Number.isFinite(Number(value)));

        if (candidates.length === 0) {
            return null;
        }

        return candidates.reduce((best, value) => (
            Math.abs(Number(value) - at) < Math.abs(Number(best) - at) ? value : best
        ), candidates[0]);
    }

    replayMissingDataMessage(payload) {
        const ms = payload?.unit === 'ms';
        const before = ms ? payload?.nearest_before_ms : payload?.nearest_before;
        const after = ms ? payload?.nearest_after_ms : payload?.nearest_after;
        const parts = [];

        if (before !== null && before !== undefined) {
            parts.push(`before ${ms ? this.formatReplayUtcMs(before) : this.formatReplayUtc(before)}`);
        }

        if (after !== null && after !== undefined) {
            parts.push(`after ${ms ? this.formatReplayUtcMs(after) : this.formatReplayUtc(after)}`);
        }

        let message = ms
            ? 'Selected time par tick data nahi hai.'
            : 'Selected time par candle data nahi hai.';

        if (parts.length > 0) {
            message += ` Nearest available: ${parts.join(' · ')}.`;
        }

        if (this.nearestReplayCandidate(payload) !== null) {
            message += ' "Use nearest" se valid time select karo.';
        }

        return message;
    }

    isReplayPopupOpen() {
        return !!window.Alpine?.store?.('popup')?.isOpen?.(REPLAY_POPUP);
    }

    syncReplayTypeNote() {
        this.syncReplayInputPrecision();

        if (!this.replayTypeNoteEl) {
            return;
        }

        const micro = this.isMicroReplayMode();
        let note = '';
        let info = false;

        if (micro) {
            const label = this.candleType === 'ticks' ? 'Ticks' : 'Range';
            note = `${label} replay · milliseconds precision — Step next ${label.toLowerCase()} bar reveal karta hai.`;
            info = true;
        } else if (this.isSecondsTimeframe()) {
            note = 'Seconds replay · stored 1s candles se banta hai — Step next second reveal karta hai.';
            info = true;
        }

        if (note) {
            this.replayTypeNoteEl.textContent = note;
            this.replayTypeNoteEl.className = `chart-replay-note${info ? ' is-info' : ''}`;
            this.replayTypeNoteEl.hidden = false;
        } else {
            this.replayTypeNoteEl.textContent = '';
            this.replayTypeNoteEl.hidden = true;
        }
    }

    queueReplayAvailabilityCheck(delay = 150) {
        clearTimeout(this.replayAvailabilityTimer);
        this.replayAvailabilityTimer = window.setTimeout(() => {
            this.replayAvailabilityTimer = null;
            this.checkReplayAvailability();
        }, delay);
    }

    renderReplayAvailabilityState(state, text) {
        if (!this.replayAvailabilityEl) {
            return;
        }

        this.replayAvailabilityEl.hidden = false;
        this.replayAvailabilityEl.className = `chart-replay-availability ${state}`;
        this.replayAvailabilityEl.textContent = text;

        if (this.replayUseNearestBtn) {
            this.replayUseNearestBtn.hidden = true;
            this.replayUseNearestBtn.disabled = true;
        }

        if (this.replayStartBtn) {
            this.replayStartBtn.disabled = true;
        }
    }

    renderReplayAvailability(payload) {
        if (!payload || !this.replayAvailabilityEl) {
            return;
        }

        const ms = payload.unit === 'ms';
        const min = ms ? payload.min_ms : payload.min;
        const max = ms ? payload.max_ms : payload.max;
        const at = ms ? payload.at_ms : payload.at;
        const format = (value) => (ms ? this.formatReplayUtcMs(value) : this.formatReplayUtc(value));

        if (min === null || min === undefined || max === null || max === undefined) {
            this.renderReplayAvailabilityState('is-outside', 'Is instrument ka replay history data available nahi hai.');

            return;
        }

        if (!payload.in_bounds) {
            this.renderReplayAvailabilityState('is-outside', `Selected time available range (${format(min)} → ${format(max)}) ke bahar hai.`);

            return;
        }

        if (payload.available) {
            this.replayAvailabilityEl.hidden = false;
            this.replayAvailabilityEl.className = 'chart-replay-availability is-available';
            this.replayAvailabilityEl.textContent = ms
                ? `✓ Tick data available · ${format(at)}`
                : `✓ Data available · ${format(at)}`;

            if (this.replayUseNearestBtn) {
                this.replayUseNearestBtn.hidden = true;
                this.replayUseNearestBtn.disabled = true;
            }

            if (this.replayStartBtn) {
                this.replayStartBtn.disabled = false;
            }

            return;
        }

        const before = ms ? payload.nearest_before_ms : payload.nearest_before;
        const after = ms ? payload.nearest_after_ms : payload.nearest_after;
        const parts = [];

        if (before !== null && before !== undefined) {
            parts.push(`before ${format(before)}`);
        }

        if (after !== null && after !== undefined) {
            parts.push(`after ${format(after)}`);
        }

        let text = ms
            ? 'Selected time par tick data nahi hai.'
            : 'Selected time par candle data nahi hai.';

        if (parts.length > 0) {
            text += ` Nearest available: ${parts.join(' · ')}.`;
        }

        this.renderReplayAvailabilityState('is-missing', text);
        const nearest = this.nearestReplayCandidate(payload);

        if (this.replayUseNearestBtn) {
            this.replayUseNearestBtn.hidden = nearest === null;
            this.replayUseNearestBtn.disabled = nearest === null;
        }
    }

    async checkReplayAvailability() {
        const pickedMs = this.replayInputMs();

        if (pickedMs === null) {
            this.replayAvailability = null;
            this.renderReplayAvailabilityState('is-missing', 'Valid date aur time select karo.');

            return null;
        }

        if (!this.instrument) {
            this.replayAvailability = null;
            this.renderReplayAvailabilityState('is-outside', 'Pehle instrument select karo.');

            return null;
        }

        const seq = ++this.replayAvailabilitySeq;
        const micro = this.isMicroReplayMode();
        const atValue = micro ? pickedMs : Math.floor(pickedMs / 1000);

        try {
            const payload = await this.loadReplayAvailability(atValue);

            if (seq !== this.replayAvailabilitySeq) {
                return null;
            }

            if (this.isReplayPopupOpen()) {
                this.renderReplayAvailability(payload);
            }

            return payload;
        } catch (error) {
            if (seq === this.replayAvailabilitySeq) {
                this.replayAvailability = null;

                if (this.replayAvailabilityEl) {
                    this.replayAvailabilityEl.hidden = true;
                }

                if (this.replayUseNearestBtn) {
                    this.replayUseNearestBtn.hidden = true;
                }

                if (this.replayStartBtn) {
                    this.replayStartBtn.disabled = false;
                }
            }

            return null;
        }
    }

    useNearestReplayTime() {
        const payload = this.replayAvailability;
        const candidate = this.nearestReplayCandidate(payload);

        if (candidate === null || !this.replayAtInput) {
            return;
        }

        if (payload?.unit === 'ms') {
            this.setReplayInputFromMs(candidate, true);
        } else {
            this.replayAtInput.value = this.datetimeLocalFromEpoch(candidate, this.isSecondsReplayMode());
            if (this.replayMsInput) {
                this.replayMsInput.value = '0';
            }
        }

        this.hideReplayError();
        this.checkReplayAvailability();
    }

    showReplayError(message) {
        if (!this.replayErrorEl) {
            return;
        }

        this.replayErrorEl.textContent = message;
        this.replayErrorEl.classList.remove('hidden');
    }

    hideReplayError() {
        if (this.replayErrorEl) {
            this.replayErrorEl.textContent = '';
            this.replayErrorEl.classList.add('hidden');
        }
    }

    openReplayPopup() {
        if (!this.isFeatureAllowed('replay')) {
            return;
        }

        const store = window.Alpine?.store?.('popup');

        if (!store) {
            return;
        }

        if (store.isOpen?.(REPLAY_POPUP)) {
            store.close(REPLAY_POPUP);

            return;
        }

        this.hideReplayError();
        this.syncReplayTypeNote();
        this.replayToggleBtn?.setAttribute('aria-expanded', 'true');
        store.open(REPLAY_POPUP);

        const seq = this.requestSeq;

        this.loadReplayBounds()
            .then((bounds) => {
                if (!bounds || seq !== this.requestSeq || !this.replayAtInput) {
                    return;
                }

                if (!this.replayAtInput.value) {
                    let base = this.defaultReplayStartValue(bounds);

                    if (this.replayState.active) {
                        base = this.isMicroReplayActive()
                            ? this.replayState.cursorMs
                            : (this.replayState.cursor ? this.replayState.cursor - this.replayBaseStep() : base);
                    }

                    if (base !== null && base !== undefined) {
                        if (bounds.unit === 'ms') {
                            this.setReplayInputFromMs(base, true);
                        } else {
                            this.replayAtInput.value = this.datetimeLocalFromEpoch(base, this.isSecondsReplayMode());
                            if (this.replayMsInput) {
                                this.replayMsInput.value = '0';
                            }
                        }
                    }
                }

                this.queueReplayAvailabilityCheck(0);
            })
            .catch(() => this.showReplayError('History range load nahi hua.'));
    }

    loadReplayBounds(force = false) {
        const micro = this.isMicroReplayMode();
        const requestKey = micro ? 'micro' : (this.isSecondsTimeframe() ? this.timeframe : 'minute');
        const existing = this.replayState.bounds;

        if (!force && existing && existing.instrument?.key === this.instrument && existing.__replayKey === requestKey) {
            return Promise.resolve(existing);
        }

        if (!this.instrument) {
            return Promise.resolve(null);
        }

        if (this.replayState.boundsLoading && this.replayState.boundsLoadingKey === requestKey) {
            return this.replayState.boundsLoading;
        }

        const instrument = this.instrument;
        const requestMode = micro;
        const request = fetchReplayBounds(this.replayBoundsUrl, instrument, {
            timeframe: micro ? null : this.timeframe,
            candleType: micro ? this.candleType : 'time',
            candleSize: micro ? this.candleSize : null,
        })
            .then((payload) => {
                const currentKey = requestMode ? 'micro' : (this.isSecondsTimeframe() ? this.timeframe : 'minute');

                if (instrument !== this.instrument || requestMode !== this.isMicroReplayMode() || currentKey !== requestKey) {
                    return null;
                }

                payload.__replayKey = requestKey;
                this.replayState.bounds = payload;
                this.populateReplayBounds(payload);

                return payload;
            })
            .finally(() => {
                if (this.replayState.boundsLoading === request) {
                    this.replayState.boundsLoading = null;
                    this.replayState.boundsLoadingKey = null;
                }
            });

        this.replayState.boundsLoading = request;
        this.replayState.boundsLoadingKey = requestKey;

        return request;
    }

    populateReplayBounds(bounds) {
        if (bounds.unit === 'ms') {
            if (this.replayRangeEl) {
                if (bounds.min_ms !== null && bounds.max_ms !== null && bounds.min_ms !== undefined && bounds.max_ms !== undefined) {
                    this.replayRangeEl.textContent = `Available tick history: ${this.formatReplayUtcMs(bounds.min_ms)} → ${this.formatReplayUtcMs(bounds.max_ms)}`;
                } else {
                    this.replayRangeEl.textContent = 'Is instrument ka tick history data available nahi hai.';
                }
            }

            if (this.replayAtInput) {
                if (bounds.min_ms !== null && bounds.min_ms !== undefined) {
                    this.replayAtInput.min = this.datetimeLocalFromMs(bounds.min_ms);
                }

                if (bounds.max_ms !== null && bounds.max_ms !== undefined) {
                    this.replayAtInput.max = this.datetimeLocalFromMs(bounds.max_ms);

                    if (!this.replayAtInput.value) {
                        const defaultMs = this.defaultReplayStartValue(bounds);
                        this.setReplayInputFromMs(defaultMs, true);
                    }
                }
            }

            return;
        }

        if (this.replayRangeEl) {
            if (bounds.min !== null && bounds.max !== null && bounds.min !== undefined && bounds.max !== undefined) {
                this.replayRangeEl.textContent = `Available history: ${this.formatReplayUtc(bounds.min)} → ${this.formatReplayUtc(bounds.max)}`;
            } else {
                this.replayRangeEl.textContent = 'Is instrument ka history data available nahi hai.';
            }
        }

        if (this.replayAtInput) {
            const withSeconds = this.isSecondsReplayMode();

            if (bounds.min !== null && bounds.min !== undefined) {
                this.replayAtInput.min = this.datetimeLocalFromEpoch(bounds.min, withSeconds);
            }

            if (bounds.max !== null && bounds.max !== undefined) {
                this.replayAtInput.max = this.datetimeLocalFromEpoch(bounds.max, withSeconds);

                if (!this.replayAtInput.value) {
                    this.replayAtInput.value = this.datetimeLocalFromEpoch(this.defaultReplayStartTime(bounds), withSeconds);
                }
            }
        }
    }

    defaultReplayStartValue(bounds = this.replayState.bounds) {
        if (!bounds) {
            return null;
        }

        if (bounds.unit === 'ms') {
            if (bounds.max_ms === null || bounds.max_ms === undefined) {
                return null;
            }

            const previous = bounds.previous_ms !== null && bounds.previous_ms !== undefined
                ? Number(bounds.previous_ms)
                : Number(bounds.max_ms) - 1000;
            const min = bounds.min_ms !== null && bounds.min_ms !== undefined ? Number(bounds.min_ms) : previous;

            return Math.max(min, previous);
        }

        return this.defaultReplayStartTime(bounds);
    }

    defaultReplayStartTime(bounds = this.replayState.bounds) {
        if (!bounds || bounds.max === null || bounds.max === undefined) {
            return null;
        }

        const previous = bounds.previous !== null && bounds.previous !== undefined
            ? Number(bounds.previous)
            : Number(bounds.max) - this.replayBaseStep();

        if (bounds.min !== null && bounds.min !== undefined) {
            return Math.max(Number(bounds.min), previous);
        }

        return previous;
    }

    applyReplayQuick(kind) {
        const bounds = this.replayState.bounds;

        if (!bounds) {
            return;
        }

        if (bounds.unit === 'ms') {
            if (bounds.min_ms === null || bounds.max_ms === null || bounds.min_ms === undefined || bounds.max_ms === undefined) {
                return;
            }

            let target = this.defaultReplayStartValue(bounds);

            if (kind === 'oldest') {
                target = bounds.min_ms;
            } else if (kind === '1y') {
                target = Math.max(bounds.min_ms, bounds.max_ms - 365 * 86400 * 1000);
            }

            this.setReplayInputFromMs(target, true);
            this.hideReplayError();
            this.queueReplayAvailabilityCheck(0);

            return;
        }

        if (bounds.min === null || bounds.max === null || bounds.min === undefined || bounds.max === undefined) {
            return;
        }

        let target = this.defaultReplayStartTime(bounds);

        if (kind === 'oldest') {
            target = bounds.min;
        } else if (kind === '1y') {
            target = Math.max(bounds.min, bounds.max - 365 * 86400);
        }

        if (this.replayAtInput) {
            this.replayAtInput.value = this.datetimeLocalFromEpoch(target, this.isSecondsReplayMode());
            if (this.replayMsInput) {
                this.replayMsInput.value = '0';
            }
            this.hideReplayError();
            this.queueReplayAvailabilityCheck(0);
        }
    }

    async startReplayFromInput() {
        if (!this.isFeatureAllowed('replay')) {
            return;
        }

        this.hideReplayError();

        const micro = this.isMicroReplayMode();
        const pickedMs = this.replayInputMs();

        if (pickedMs === null) {
            this.showReplayError('Valid date aur time select karo.');
            this.renderReplayAvailabilityState('is-missing', 'Valid date aur time select karo.');

            return;
        }

        try {
            await this.performReplayStart(micro ? Math.floor(pickedMs / 1000) : pickedMs / 1000, {
                asMs: micro ? pickedMs : null,
            });
        } catch (error) {
            if (error.name === 'AbortError') {
                return;
            }

            this.showReplayError(error.message || 'Replay load nahi hua.');
            this.showError(error.message || 'Replay load nahi hua.');
        }
    }

    async loadReplaySnapshot({ limit = INITIAL_LIMIT, asOf = null, asOfMs = null, before = null, initial = false } = {}) {
        if (!this.instrument) {
            return null;
        }

        const micro = this.isMicroReplayMode() || this.isMicroReplayActive();
        const mode = micro
            ? (['ticks', 'range'].includes(this.replayState.mode) ? this.replayState.mode : this.candleType)
            : 'time';
        const targetAsOfMs = micro ? Number(asOfMs ?? this.replayState.cursorMs) : null;
        const targetAsOf = micro
            ? Math.floor(targetAsOfMs / 1000)
            : Number(asOf ?? this.replayState.cursor);

        if (micro ? (!Number.isFinite(targetAsOfMs) || targetAsOfMs <= 0) : (!Number.isFinite(targetAsOf) || targetAsOf <= 0)) {
            throw new Error('Replay time missing hai.');
        }

        const seq = ++this.requestSeq;
        this.abortController?.abort();
        this.abortController = new AbortController();
        this.loadingOlder = false;
        this.loadingNewer = false;
        this.hasMoreNewer = false;
        this.trimmedNewer = false;
        this.trimmedOlder = false;
        this.setHistoryLoading(false);
        this.hoverCandle = null;
        this.gapTrackingReady = false;
        this.viewportReady = false;
        this.restorePending = false;
        clearTimeout(this.restoreAlignTimer);
        this.restoreAlignTimer = null;
        this.cancelViewAnimation();
        this.stopLiveTimers();
        this.setLoading(true);
        this.hideError();

        try {
            const payload = await fetchReplay(
                this.replayUrl,
                {
                    instrument: this.instrument,
                    timeframe: this.timeframe,
                    limit,
                    asOf: targetAsOf,
                    asOfMs: micro ? targetAsOfMs : null,
                    before,
                    candleType: micro ? mode : 'time',
                    candleSize: micro ? this.candleSize : null,
                },
                this.abortController.signal
            );

            if (seq !== this.requestSeq) {
                return null;
            }

            const meta = payload.replay || {};

            if (micro) {
                const metaCursorMs = Number(meta.as_of_ms ?? targetAsOfMs);

                this.replayState.mode = meta.mode || mode;
                this.replayState.cursor = null;
                this.replayState.cursorMs = Number.isFinite(metaCursorMs) ? metaCursorMs : targetAsOfMs;
                this.replayState.nextTimeMs = meta.next_time_ms !== null && meta.next_time_ms !== undefined ? Number(meta.next_time_ms) : null;
                this.replayState.bucketStartMs = meta.bucket_start_ms ?? null;
                this.replayState.bucketEndMs = meta.bucket_end_ms ?? null;
                this.replayState.bucketStart = null;
                this.replayState.bucketEnd = null;
                this.replayState.remainingSeconds = 0;
                this.replayState.partial = false;
            } else {
                this.replayState.mode = 'time';
                this.replayState.cursor = Number(meta.as_of ?? targetAsOf);
                this.replayState.cursorMs = null;
                this.replayState.nextTimeMs = null;
                this.replayState.bucketStart = meta.bucket_start ?? null;
                this.replayState.bucketEnd = meta.bucket_end ?? null;
                this.replayState.bucketStartMs = null;
                this.replayState.bucketEndMs = null;
                this.replayState.remainingSeconds = Number(meta.remaining_seconds ?? 0);
                this.replayState.partial = !!meta.partial;
            }

            this.replayState.atEnd = false;

            this.candles = (payload.candles || []).map((candle) => ({ ...candle }));
            this.hasMore = !!payload.has_more;
            this.liveEnabled = false;
            this.instrumentMeta = payload.instrument || this.instrumentMeta || null;
            this.timezone.setInstrument(this.instrumentMeta);
            this.setDigits(payload.instrument?.digits ?? this.digits);

            if (payload.instrument?.key) {
                this.instrumentPicker?.setValue(this.instrument, payload.instrument);
            }

            if (payload.timeframe) {
                this.timeframe = payload.timeframe;
                this.timeframeToken = payload.timeframe;
            }

            this.handleAutoFibSourceContextChanged();
            this.updateQuoteLines(null);
            this.countdown = null;
            this.quoteLayer?.redraw();
            this.applySeriesData();
            this.refreshSwingLevels();
            this.refreshFvgZones();
            this.refreshBlockZones();
            this.focusRecent();
            this.setScrolledBack(false);
            this.fitFreePriceScaleToReplay();
            this.renderLastLegend();
            this.syncToolbar();
            this.engine?.onTimeframeChange();
            this.engine?.load(this.instrument);
            this.engine?.onCandlesChanged?.();
            this.syncReplayUi();

            if (initial) {
                this.startReplayUiTimer();
            }

            // Enable lazy older-history loading for replay too (same viewport gate as live loadInitial).
            window.requestAnimationFrame(() => {
                if (seq !== this.requestSeq || this.destroyed) {
                    return;
                }

                this.gapTrackingReady = true;
                this.viewportReady = true;
                this.maybePrefetchHistory();
            });

            return payload;
        } catch (error) {
            if (error.name === 'AbortError' || seq !== this.requestSeq) {
                return null;
            }

            throw error;
        } finally {
            if (seq === this.requestSeq) {
                this.setLoading(false);
            }
        }
    }

    playReplay() {
        if (!this.isFeatureAllowed('replay') || !this.replayState.active || this.replayState.atEnd) {
            return;
        }

        this.replayState.playing = true;
        this.syncReplayUi();
        this.stepReplay();
    }

    pauseReplay() {
        if (this.replayState.timer) {
            clearTimeout(this.replayState.timer);
            this.replayState.timer = null;
        }

        this.replayState.playing = false;
        this.syncReplayUi();
        this.updateReplayCountdown();
    }

    toggleReplayPlayback() {
        if (this.replayState.playing) {
            this.pauseReplay();
        } else {
            this.playReplay();
        }
    }

    scheduleReplayTick() {
        if (this.replayState.timer) {
            clearTimeout(this.replayState.timer);
            this.replayState.timer = null;
        }

        if (!this.replayState.active || !this.replayState.playing || this.replayState.atEnd) {
            return;
        }

        const speed = this.normalizeReplaySpeed(this.replayState.speed);
        const delay = Math.max(100, Math.round(1000 / speed));

        this.replayState.clockBaseCursor = this.replayState.cursor;
        this.replayState.clockBaseReal = performance.now();
        this.replayState.timer = window.setTimeout(() => {
            this.replayState.timer = null;

            if (this.replayState.active && this.replayState.playing) {
                this.stepReplay();
            }
        }, delay);
    }

    async stepReplay() {
        if (!this.replayState.active || this.replayState.busy || this.replayState.atEnd || !this.instrument) {
            return;
        }

        if (this.isMicroReplayActive()) {
            return this.stepMicroReplay();
        }

        if (!this.replayState.cursor) {
            return;
        }

        const seq = this.requestSeq;
        const previous = {
            cursor: this.replayState.cursor,
            bucketStart: this.replayState.bucketStart,
            bucketEnd: this.replayState.bucketEnd,
            remainingSeconds: this.replayState.remainingSeconds,
            partial: this.replayState.partial,
        };
        const lastBefore = this.candles.length ? this.candles[this.candles.length - 1] : null;
        const previousLength = this.candles.length;
        const baseStep = this.replayBaseStep();
        let nextCursor = Number(this.replayState.cursor) + baseStep;

        const normalizeIncoming = (candles) => (candles || [])
            .map((candle) => ({ ...candle }))
            .sort((a, b) => a.time - b.time);

        const hasAdvance = (candles) => {
            if (!lastBefore) {
                return candles.length > 0;
            }

            if (candles.some((candle) => candle.time > lastBefore.time)) {
                return true;
            }

            const same = candles.find((candle) => candle.time === lastBefore.time);

            if (!same) {
                return false;
            }

            return ['open', 'high', 'low', 'close', 'volume']
                .some((key) => Number(same[key] ?? 0) !== Number(lastBefore[key] ?? 0));
        };

        this.replayState.busy = true;
        this.syncReplayUi();

        try {
            let payload = await fetchReplay(this.replayUrl, {
                instrument: this.instrument,
                timeframe: this.timeframe,
                limit: 2,
                asOf: nextCursor,
            });

            if (!this.replayState.active || seq !== this.requestSeq) {
                return;
            }

            let meta = payload.replay || {};
            let incoming = normalizeIncoming(payload.candles);

            if (!hasAdvance(incoming) && meta.next_time !== null && meta.next_time !== undefined) {
                const jumpCursor = Number(meta.next_time) + baseStep;

                if (Number.isFinite(jumpCursor) && jumpCursor > nextCursor) {
                    nextCursor = jumpCursor;
                    payload = await fetchReplay(this.replayUrl, {
                        instrument: this.instrument,
                        timeframe: this.timeframe,
                        limit: 2,
                        asOf: nextCursor,
                    });

                    if (!this.replayState.active || seq !== this.requestSeq) {
                        return;
                    }

                    meta = payload.replay || {};
                    incoming = normalizeIncoming(payload.candles);
                }
            }

            if (!hasAdvance(incoming)) {
                this.replayState.cursor = previous.cursor;
                this.replayState.bucketStart = previous.bucketStart;
                this.replayState.bucketEnd = previous.bucketEnd;
                this.replayState.remainingSeconds = previous.remainingSeconds;
                this.replayState.partial = previous.partial;
                this.replayState.atEnd = true;
                this.replayState.playing = false;

                if (this.replayState.timer) {
                    clearTimeout(this.replayState.timer);
                    this.replayState.timer = null;
                }

                this.replayState.clockBaseCursor = null;
                this.replayState.clockBaseReal = null;
                this.syncReplayUi();
                this.updateReplayCountdown();
                this.showDrawToast('Replay history end — aage candle available nahi hai.');

                return;
            }

            this.replayState.atEnd = false;
            this.replayState.cursor = Number(meta.as_of ?? nextCursor);
            this.replayState.bucketStart = meta.bucket_start ?? this.replayState.bucketStart;
            this.replayState.bucketEnd = meta.bucket_end ?? this.replayState.bucketEnd;
            this.replayState.remainingSeconds = Number(meta.remaining_seconds ?? 0);
            this.replayState.partial = !!meta.partial;

            incoming.forEach((candle) => {
                const index = this.candles.findIndex((existing) => existing.time === candle.time);

                if (index !== -1) {
                    this.candles[index] = candle;
                } else {
                    this.candles.push(candle);
                }
            });

            this.candles.sort((a, b) => a.time - b.time);

            incoming.forEach((candle) => {
                if (lastBefore !== null && candle.time < lastBefore.time) {
                    return;
                }

                this.candleSeries.update(this.toCandlePoint(candle));
                this.volumeSeries.update(this.toVolumePoint(candle));
            });

            this.refreshSwingLevels();
            this.refreshFvgZones();
            this.refreshBlockZones();
            this.refreshMovingAverages();
            this.maybeRefreshAutoFibSourceForReplay();
            this.refreshAutoFibonacci();
            this.renderLastLegend();
            this.followReplayAppend(previousLength);

            this.syncReplayUi();
        } catch (error) {
            if (error.name !== 'AbortError') {
                this.pauseReplay();
                this.showError(error.message || 'Replay step nahi hua.');
            }
        } finally {
            this.replayState.busy = false;
            this.syncReplayUi();

            if (this.replayState.active && this.replayState.playing && !this.replayState.atEnd && seq === this.requestSeq) {
                this.scheduleReplayTick();
            }
        }
    }

    async stepMicroReplay() {
        const seq = this.requestSeq;
        const previous = {
            cursorMs: this.replayState.cursorMs,
            nextTimeMs: this.replayState.nextTimeMs,
            bucketStartMs: this.replayState.bucketStartMs,
            bucketEndMs: this.replayState.bucketEndMs,
            mode: this.replayState.mode,
        };
        const lastBefore = this.candles.length ? this.candles[this.candles.length - 1] : null;
        const previousLength = this.candles.length;
        const lastCloseMs = lastBefore && lastBefore.close_msc !== undefined && lastBefore.close_msc !== null
            ? Number(lastBefore.close_msc)
            : (lastBefore ? Number(lastBefore.time) * 1000 : -1);
        let nextCursorMs = Number(this.replayState.nextTimeMs);
        const mode = this.replayState.mode;
        const normalizeIncoming = (candles) => (candles || [])
            .map((candle) => ({ ...candle }))
            .sort((a, b) => a.time - b.time);
        const hasAdvance = (candles) => candles.some((candle) => {
            if (candle.close_msc !== undefined && candle.close_msc !== null) {
                return Number(candle.close_msc) > lastCloseMs;
            }

            return !lastBefore || candle.time > lastBefore.time;
        });

        const restorePrevious = () => {
            this.replayState.cursorMs = previous.cursorMs;
            this.replayState.nextTimeMs = previous.nextTimeMs;
            this.replayState.bucketStartMs = previous.bucketStartMs;
            this.replayState.bucketEndMs = previous.bucketEndMs;
            this.replayState.mode = previous.mode;
        };

        const markAtEnd = () => {
            restorePrevious();
            this.replayState.atEnd = true;
            this.replayState.playing = false;

            if (this.replayState.timer) {
                clearTimeout(this.replayState.timer);
                this.replayState.timer = null;
            }

            this.replayState.clockBaseCursor = null;
            this.replayState.clockBaseReal = null;
            this.syncReplayUi();
            this.updateReplayCountdown();
            this.showDrawToast(`Replay history end — aage ${this.replayTypeLabel(mode).toLowerCase()} bar available nahi hai.`);
        };

        if (!Number.isFinite(nextCursorMs) || nextCursorMs <= 0) {
            markAtEnd();

            return;
        }

        this.replayState.busy = true;
        this.syncReplayUi();

        try {
            let payload = await fetchReplay(this.replayUrl, {
                instrument: this.instrument,
                timeframe: this.timeframe,
                limit: 2,
                asOf: Math.floor(nextCursorMs / 1000),
                asOfMs: nextCursorMs,
                candleType: mode,
                candleSize: this.candleSize,
            });

            if (!this.replayState.active || seq !== this.requestSeq) {
                return;
            }

            let meta = payload.replay || {};
            let incoming = normalizeIncoming(payload.candles);

            if (!hasAdvance(incoming) && meta.next_time_ms !== null && meta.next_time_ms !== undefined) {
                const jumpCursorMs = Number(meta.next_time_ms);

                if (Number.isFinite(jumpCursorMs) && jumpCursorMs > nextCursorMs) {
                    nextCursorMs = jumpCursorMs;
                    payload = await fetchReplay(this.replayUrl, {
                        instrument: this.instrument,
                        timeframe: this.timeframe,
                        limit: 2,
                        asOf: Math.floor(nextCursorMs / 1000),
                        asOfMs: nextCursorMs,
                        candleType: mode,
                        candleSize: this.candleSize,
                    });

                    if (!this.replayState.active || seq !== this.requestSeq) {
                        return;
                    }

                    meta = payload.replay || {};
                    incoming = normalizeIncoming(payload.candles);
                }
            }

            if (!hasAdvance(incoming)) {
                markAtEnd();

                return;
            }

            this.replayState.atEnd = false;
            this.replayState.mode = meta.mode || mode;
            const metaCursorMs = Number(meta.as_of_ms ?? nextCursorMs);
            this.replayState.cursorMs = Number.isFinite(metaCursorMs) ? metaCursorMs : nextCursorMs;
            this.replayState.nextTimeMs = meta.next_time_ms !== null && meta.next_time_ms !== undefined ? Number(meta.next_time_ms) : null;
            this.replayState.bucketStartMs = meta.bucket_start_ms ?? null;
            this.replayState.bucketEndMs = meta.bucket_end_ms ?? null;
            this.replayState.cursor = null;

            incoming.forEach((candle) => {
                const index = this.candles.findIndex((existing) => {
                    if (candle.open_msc !== undefined && candle.open_msc !== null && existing.open_msc !== undefined && existing.open_msc !== null) {
                        return Number(existing.open_msc) === Number(candle.open_msc);
                    }

                    return existing.time === candle.time;
                });

                if (index !== -1) {
                    this.candles[index] = candle;
                } else {
                    this.candles.push(candle);
                }
            });

            this.candles.sort((a, b) => {
                if (a.time !== b.time) {
                    return a.time - b.time;
                }

                return Number(a.open_msc || 0) - Number(b.open_msc || 0);
            });

            incoming.forEach((candle) => {
                const isNew = !lastBefore
                    || (candle.open_msc !== undefined && lastBefore.open_msc !== undefined
                        ? Number(candle.open_msc) > Number(lastBefore.open_msc)
                        : candle.time > lastBefore.time);

                if (!isNew) {
                    return;
                }

                this.candleSeries.update(this.toCandlePoint(candle));
                this.volumeSeries.update(this.toVolumePoint(candle));
            });

            this.refreshSwingLevels();
            this.refreshFvgZones();
            this.refreshBlockZones();
            this.refreshMovingAverages();
            this.maybeRefreshAutoFibSourceForReplay();
            this.refreshAutoFibonacci();
            this.renderLastLegend();
            this.followReplayAppend(previousLength);

            this.engine?.onCandlesChanged?.();
            this.syncReplayUi();
        } catch (error) {
            if (error.name !== 'AbortError') {
                this.pauseReplay();
                this.showError(error.message || 'Replay step nahi hua.');
            }
        } finally {
            this.replayState.busy = false;
            this.syncReplayUi();

            if (this.replayState.active && this.replayState.playing && !this.replayState.atEnd && seq === this.requestSeq) {
                this.scheduleReplayTick();
            }
        }
    }

    startReplayUiTimer() {
        this.stopReplayUiTimer();
        this.replayState.uiTimer = window.setInterval(() => {
            if (this.replayState.active) {
                this.updateReplayCountdown();
            }
        }, COUNTDOWN_TICK_MS);
        this.updateReplayCountdown();
    }

    stopReplayUiTimer() {
        if (this.replayState.uiTimer) {
            clearInterval(this.replayState.uiTimer);
            this.replayState.uiTimer = null;
        }
    }

    stopReplayTimers() {
        if (this.replayState.timer) {
            clearTimeout(this.replayState.timer);
            this.replayState.timer = null;
        }

        this.stopReplayUiTimer();
        this.replayState.playing = false;
    }

    updateReplayCountdown() {
        if (!this.replayState.active) {
            return;
        }

        if (this.replayState.atEnd) {
            if (this.replayCountdownEl) {
                this.replayCountdownEl.textContent = 'End';
                this.replayCountdownEl.title = 'Replay history end — aage candles available nahi hai';
            }

            return;
        }

        if (this.isMicroReplayActive()) {
            if (this.replayCountdownEl) {
                const nextMs = Number(this.replayState.nextTimeMs);
                const label = this.replayTypeLabel(this.replayState.mode).toLowerCase();

                if (Number.isFinite(nextMs) && nextMs > 0) {
                    this.replayCountdownEl.textContent = `next ${this.formatReplayClockSecMs(nextMs)}`;
                    this.replayCountdownEl.title = `Next ${label} bar close · ${this.formatReplayUtcMs(nextMs)}`;
                } else {
                    this.replayCountdownEl.textContent = 'End';
                    this.replayCountdownEl.title = `Replay history end — aage ${label} bars available nahi hai`;
                }
            }

            return;
        }

        let effectiveCursor = Number(this.replayState.cursor) || 0;
        const baseCursor = Number(this.replayState.clockBaseCursor) || 0;

        if (this.replayState.playing && this.replayState.clockBaseReal) {
            const baseStep = this.replayBaseStep();
            const elapsed = ((performance.now() - this.replayState.clockBaseReal) / 1000)
                * this.normalizeReplaySpeed(this.replayState.speed)
                * baseStep;
            effectiveCursor = baseCursor + Math.min(elapsed, baseStep);
        }

        const bucketEnd = Number(this.replayState.bucketEnd) || 0;
        const remaining = Math.max(0, bucketEnd - effectiveCursor);

        if (this.replayCountdownEl) {
            const stateLabel = this.replayState.partial ? 'forming' : 'next candle';
            this.replayCountdownEl.textContent = remaining > 0
                ? `${this.formatReplayDuration(remaining)} left`
                : 'closing…';
            this.replayCountdownEl.title = `${this.timeframe} ${stateLabel} · replay cursor based`;
        }
    }

    syncReplayUi() {
        const active = !!this.replayState.active;
        const atEnd = !!this.replayState.atEnd;

        this.replayToggleBtn?.classList.toggle('is-active', active);
        this.replayToggleBtn?.setAttribute('aria-pressed', active ? 'true' : 'false');

        if (this.replayBadgeLabelEl) {
            this.replayBadgeLabelEl.textContent = this.isMicroReplayActive()
                ? this.replayTypeLabel(this.replayState.mode)
                : 'Replay';
        }

        if (this.replayBarEl) {
            this.replayBarEl.classList.toggle('hidden', !active);
        }

        if (this.replayPlayBtn) {
            this.replayPlayBtn.classList.toggle('is-playing', !!this.replayState.playing);
            this.replayPlayBtn.disabled = !active || atEnd;
            this.replayPlayBtn.setAttribute('aria-label', atEnd ? 'Replay history end' : (this.replayState.playing ? 'Pause replay' : 'Play replay'));

            if (this.replayPlayLabelEl) {
                this.replayPlayLabelEl.textContent = atEnd ? 'End' : (this.replayState.playing ? 'Pause' : 'Play');
            }
        }

        if (this.replayStepBtn) {
            this.replayStepBtn.disabled = !active || this.replayState.busy || atEnd;

            if (this.isMicroReplayActive()) {
                this.replayStepBtn.setAttribute('aria-label', `Step next ${this.replayTypeLabel(this.replayState.mode).toLowerCase()} bar`);
            } else if (this.isSecondsReplayMode()) {
                this.replayStepBtn.setAttribute('aria-label', 'Step one second');
            } else {
                this.replayStepBtn.setAttribute('aria-label', 'Step one minute');
            }
        }

        if (this.replayTimeEl) {
            if (this.isMicroReplayActive()) {
                const cursorMs = Number(this.replayState.cursorMs) || 0;

                this.replayTimeEl.textContent = active && cursorMs > 0
                    ? this.formatReplayUtcMsCompact(cursorMs)
                    : '—';
                this.replayTimeEl.title = active && cursorMs > 0
                    ? `${this.replayTypeLabel(this.replayState.mode)} replay · ${this.formatReplayUtcMs(cursorMs)}`
                    : '';
            } else {
                const cursor = Number(this.replayState.cursor) || 0;

                this.replayTimeEl.textContent = active && cursor > 0
                    ? `${this.timeframe} · ${this.formatReplayUtc(cursor - this.replayBaseStep())}`
                    : '—';
                this.replayTimeEl.title = active ? (this.isSecondsReplayMode() ? 'Second replay cursor' : 'Minute replay cursor') : '';
            }
        }

        if (active) {
            this.updateReplayCountdown();
            window.requestAnimationFrame(() => {
                if (this.replayState.active) {
                    this.handleReplayWidgetContainerResize();
                }
            });
        } else if (this.replayCountdownEl) {
            this.replayCountdownEl.textContent = '—';
        }
    }

    readReplayWidgetGeometry() {
        try {
            const raw = JSON.parse(window.localStorage.getItem(REPLAY_WIDGET_STORAGE_KEY) || 'null');

            if (raw && [raw.left, raw.top, raw.width, raw.height].every((value) => Number.isFinite(Number(value)))) {
                return {
                    left: Number(raw.left),
                    top: Number(raw.top),
                    width: Number(raw.width),
                    height: Number(raw.height),
                };
            }
        } catch (error) {
            // Storage unavailable or malformed — fall back to default position.
        }

        return null;
    }

    writeReplayWidgetGeometry(geometry) {
        if (!geometry) {
            return;
        }

        try {
            window.localStorage.setItem(REPLAY_WIDGET_STORAGE_KEY, JSON.stringify(geometry));
        } catch (error) {
            // Storage unavailable — geometry remains session-only.
        }
    }

    clearReplayWidgetGeometry() {
        try {
            window.localStorage.removeItem(REPLAY_WIDGET_STORAGE_KEY);
        } catch (error) {
            // Storage unavailable.
        }
    }

    getReplayWidgetContainer() {
        return this.replayBarEl?.parentElement || null;
    }

    replayWidgetLimits() {
        const container = this.getReplayWidgetContainer();
        const rect = container?.getBoundingClientRect();
        const width = rect?.width || REPLAY_WIDGET_BASE_WIDTH;
        const height = rect?.height || 300;
        const compact = width <= 640;
        const defaultWidth = Math.max(
            1,
            Math.min(
                REPLAY_WIDGET_BASE_WIDTH,
                Math.floor(width - (compact ? 18 : 20)),
            ),
        );
        const maxWidth = Math.max(1, Math.min(REPLAY_WIDGET_MAX_WIDTH, Math.floor(width - 8)));
        const minWidth = Math.min(REPLAY_WIDGET_MIN_WIDTH, Math.round(defaultWidth * 0.75), maxWidth);

        return {
            containerWidth: width,
            containerHeight: height,
            defaultWidth,
            maxWidth,
            minWidth,
        };
    }

    captureReplayWidgetGeometry() {
        const el = this.replayBarEl;
        const container = this.getReplayWidgetContainer();

        if (!el || !container) {
            return null;
        }

        const elRect = el.getBoundingClientRect();
        const containerRect = container.getBoundingClientRect();

        return {
            left: elRect.left - containerRect.left,
            top: elRect.top - containerRect.top,
            width: elRect.width,
            height: elRect.height,
        };
    }

    applyReplayWidgetGeometry(geometry, { persist = false } = {}) {
        const el = this.replayBarEl;

        if (!el || !geometry) {
            return null;
        }

        const limits = this.replayWidgetLimits();
        const rawWidth = Number(geometry.width) || limits.defaultWidth;
        const width = clamp(rawWidth, limits.minWidth, limits.maxWidth);
        const left = clamp(Number(geometry.left), 6, Math.max(6, limits.containerWidth - width - 6));

        el.style.left = `${left}px`;
        el.style.right = 'auto';
        el.style.bottom = 'auto';
        el.style.top = '6px';
        el.style.width = `${width}px`;
        el.style.height = '';
        el.style.minWidth = '0';
        el.style.minHeight = '0';
        el.style.maxWidth = 'none';
        el.style.maxHeight = 'none';
        el.style.transform = 'none';
        this.updateReplayWidgetScale();

        // Height follows the scaled content (fit-content); fall back to the saved/estimated height while hidden.
        const measuredHeight = el.offsetHeight;
        const height = measuredHeight > 0 ? measuredHeight : (Number(geometry.height) || Math.round(width * 0.2));
        const top = clamp(Number(geometry.top), 6, Math.max(6, limits.containerHeight - height - 6));
        const next = {
            left: Math.round(left * 100) / 100,
            top: Math.round(top * 100) / 100,
            width: Math.round(width * 100) / 100,
            height: Math.round(height * 100) / 100,
        };

        el.style.top = `${next.top}px`;

        if (persist) {
            this.writeReplayWidgetGeometry(next);
        }

        return next;
    }

    restoreReplayWidgetLayout() {
        if (!this.replayBarEl) {
            return;
        }

        const saved = this.readReplayWidgetGeometry();

        if (saved) {
            this.applyReplayWidgetGeometry(saved);
        } else {
            this.resetReplayWidgetLayout(false);
        }
    }

    resetReplayWidgetLayout(persist = true) {
        const el = this.replayBarEl;

        if (!el) {
            return;
        }

        el.style.left = '';
        el.style.top = '';
        el.style.right = '';
        el.style.bottom = '';
        el.style.width = '';
        el.style.height = '';
        el.style.minWidth = '';
        el.style.minHeight = '';
        el.style.maxWidth = '';
        el.style.maxHeight = '';
        el.style.transform = '';
        el.style.removeProperty('--rw-scale');

        if (persist) {
            this.clearReplayWidgetGeometry();
        }

        window.requestAnimationFrame(() => this.updateReplayWidgetScale());
    }

    updateReplayWidgetScale() {
        const el = this.replayBarEl;

        if (!el || el.classList.contains('hidden')) {
            return;
        }

        const width = el.offsetWidth;

        if (!width) {
            return;
        }

        const scale = clamp(width / REPLAY_WIDGET_BASE_WIDTH, 0.5, 1.5);
        el.style.setProperty('--rw-scale', String(Math.round(scale * 1000) / 1000));
    }

    handleReplayWidgetContainerResize() {
        const el = this.replayBarEl;

        if (!el || el.classList.contains('hidden')) {
            return;
        }

        if (el.style.left || el.style.top) {
            const current = this.captureReplayWidgetGeometry();

            if (current) {
                this.applyReplayWidgetGeometry(current);
            }

            return;
        }

        this.updateReplayWidgetScale();
    }

    startReplayWidgetDrag(event) {
        const el = this.replayBarEl;

        if (!el || (event.pointerType === 'mouse' && event.button !== 0)) {
            return;
        }

        if (event.target.closest?.('button, select, input, a, label')) {
            return;
        }

        const geometry = this.captureReplayWidgetGeometry();

        if (!geometry) {
            return;
        }

        event.preventDefault();
        event.stopPropagation();

        const applied = this.applyReplayWidgetGeometry(geometry) || geometry;
        this.replayWidgetDrag = {
            pointerId: event.pointerId,
            startX: event.clientX,
            startY: event.clientY,
            startLeft: applied.left,
            startTop: applied.top,
            width: applied.width,
            height: applied.height,
            last: null,
        };
        el.classList.add('is-dragging');
        this.onReplayWidgetDragMove = (moveEvent) => this.handleReplayWidgetDragMove(moveEvent);
        this.onReplayWidgetDragEnd = (endEvent) => this.handleReplayWidgetDragEnd(endEvent);
        window.addEventListener('pointermove', this.onReplayWidgetDragMove, true);
        window.addEventListener('pointerup', this.onReplayWidgetDragEnd, true);
        window.addEventListener('pointercancel', this.onReplayWidgetDragEnd, true);
    }

    handleReplayWidgetDragMove(event) {
        const drag = this.replayWidgetDrag;
        const el = this.replayBarEl;

        if (!drag || !el || event.pointerId !== drag.pointerId) {
            return;
        }

        event.preventDefault();

        const limits = this.replayWidgetLimits();
        const left = clamp(
            drag.startLeft + (event.clientX - drag.startX),
            6,
            Math.max(6, limits.containerWidth - drag.width - 6),
        );
        const top = clamp(
            drag.startTop + (event.clientY - drag.startY),
            6,
            Math.max(6, limits.containerHeight - drag.height - 6),
        );

        el.style.left = `${left}px`;
        el.style.top = `${top}px`;
        drag.last = { left, top };
    }

    handleReplayWidgetDragEnd(event) {
        const drag = this.replayWidgetDrag;

        if (drag && event.pointerId !== drag.pointerId) {
            return;
        }

        if (this.onReplayWidgetDragMove) {
            window.removeEventListener('pointermove', this.onReplayWidgetDragMove, true);
            this.onReplayWidgetDragMove = null;
        }

        if (this.onReplayWidgetDragEnd) {
            window.removeEventListener('pointerup', this.onReplayWidgetDragEnd, true);
            window.removeEventListener('pointercancel', this.onReplayWidgetDragEnd, true);
            this.onReplayWidgetDragEnd = null;
        }

        this.replayBarEl?.classList.remove('is-dragging');

        if (drag?.last) {
            this.writeReplayWidgetGeometry({
                left: Math.round(drag.last.left * 100) / 100,
                top: Math.round(drag.last.top * 100) / 100,
                width: drag.width,
                height: drag.height,
            });
        }

        this.replayWidgetDrag = null;
    }

    startReplayWidgetResize(event) {
        const el = this.replayBarEl;

        if (!el || (event.pointerType === 'mouse' && event.button !== 0)) {
            return;
        }

        const geometry = this.captureReplayWidgetGeometry();

        if (!geometry) {
            return;
        }

        event.preventDefault();
        event.stopPropagation();

        const applied = this.applyReplayWidgetGeometry(geometry) || geometry;
        const limits = this.replayWidgetLimits();
        const bottomGap = limits.containerHeight - (applied.top + applied.height);
        // Bottom-docked widgets grow upward so aspect-locked resize is not blocked by the container edge.
        this.replayWidgetResize = {
            pointerId: event.pointerId,
            startX: event.clientX,
            startY: event.clientY,
            startLeft: applied.left,
            startTop: applied.top,
            startBottom: applied.top + applied.height,
            startWidth: applied.width,
            startHeight: applied.height,
            anchorBottom: bottomGap <= 24,
            last: null,
        };
        el.classList.add('is-resizing');
        this.onReplayWidgetResizeMove = (moveEvent) => this.handleReplayWidgetResizeMove(moveEvent);
        this.onReplayWidgetResizeEnd = (endEvent) => this.handleReplayWidgetResizeEnd(endEvent);
        window.addEventListener('pointermove', this.onReplayWidgetResizeMove, true);
        window.addEventListener('pointerup', this.onReplayWidgetResizeEnd, true);
        window.addEventListener('pointercancel', this.onReplayWidgetResizeEnd, true);
    }

    handleReplayWidgetResizeMove(event) {
        const resize = this.replayWidgetResize;
        const el = this.replayBarEl;

        if (!resize || !el || event.pointerId !== resize.pointerId) {
            return;
        }

        event.preventDefault();

        const limits = this.replayWidgetLimits();
        const ratio = resize.startWidth / resize.startHeight;
        const deltaX = event.clientX - resize.startX;
        const deltaY = event.clientY - resize.startY;
        const relativeX = Math.abs(deltaX) / resize.startWidth;
        const relativeY = Math.abs(deltaY) / resize.startHeight;
        const targetWidth = relativeY > relativeX
            ? resize.startWidth + deltaY * ratio
            : resize.startWidth + deltaX;
        const maxWidthByHorizontal = Math.max(1, limits.containerWidth - resize.startLeft - 6);
        const maxHeightByVertical = Math.max(
            1,
            resize.anchorBottom ? resize.startBottom - 6 : limits.containerHeight - resize.startTop - 6,
        );
        const maxWidth = Math.max(1, Math.min(limits.maxWidth, maxWidthByHorizontal, maxHeightByVertical * ratio));
        const minWidth = Math.min(limits.minWidth, maxWidth);
        const width = clamp(targetWidth, minWidth, maxWidth);

        el.style.left = `${resize.startLeft}px`;
        el.style.width = `${width}px`;
        el.style.height = '';
        this.updateReplayWidgetScale();

        const measuredHeight = el.offsetHeight;
        const height = measuredHeight > 0 ? measuredHeight : width / ratio;
        const top = clamp(
            resize.anchorBottom ? Math.max(6, resize.startBottom - height) : resize.startTop,
            6,
            Math.max(6, limits.containerHeight - height - 6),
        );

        el.style.top = `${top}px`;
        resize.last = { top, width, height };
    }

    handleReplayWidgetResizeEnd(event) {
        const resize = this.replayWidgetResize;

        if (resize && event.pointerId !== resize.pointerId) {
            return;
        }

        if (this.onReplayWidgetResizeMove) {
            window.removeEventListener('pointermove', this.onReplayWidgetResizeMove, true);
            this.onReplayWidgetResizeMove = null;
        }

        if (this.onReplayWidgetResizeEnd) {
            window.removeEventListener('pointerup', this.onReplayWidgetResizeEnd, true);
            window.removeEventListener('pointercancel', this.onReplayWidgetResizeEnd, true);
            this.onReplayWidgetResizeEnd = null;
        }

        this.replayBarEl?.classList.remove('is-resizing');

        if (resize?.last) {
            this.writeReplayWidgetGeometry({
                left: Math.round(resize.startLeft * 100) / 100,
                top: Math.round(resize.last.top * 100) / 100,
                width: Math.round(resize.last.width * 100) / 100,
                height: Math.round(resize.last.height * 100) / 100,
            });
        }

        this.replayWidgetResize = null;
        this.updateReplayWidgetScale();
    }

    exitReplay() {
        this.pauseReplay();
        this.stopReplayTimers();
        this.replayState.active = false;
        this.replayState.playing = false;
        this.replayState.atEnd = false;
        this.replayState.mode = 'time';
        this.replayState.cursor = null;
        this.replayState.cursorMs = null;
        this.replayState.nextTimeMs = null;
        this.replayState.bucketStart = null;
        this.replayState.bucketEnd = null;
        this.replayState.bucketStartMs = null;
        this.replayState.bucketEndMs = null;
        this.replayState.remainingSeconds = 0;
        this.replayState.partial = false;
        this.replayState.busy = false;

        const store = window.Alpine?.store?.('popup');

        if (store?.isOpen?.(REPLAY_POPUP)) {
            store.close(REPLAY_POPUP);
        }

        this.syncReplayUi();

        return this.loadInitial();
    }

    isFeatureAllowed(feature) {
        return this.specialFeatures === null || this.specialFeatures.includes(feature);
    }

    applySpecialFeatureAccess() {
        const featureButtons = [
            ['levels', this.levelsToggleBtn],
            ['fvg', this.fvgToggleBtn],
            ['blocks', this.blocksToggleBtn],
            ['replay', this.replayToggleBtn],
        ];

        featureButtons.forEach(([feature, button]) => {
            if (!button) {
                return;
            }

            const allowed = this.isFeatureAllowed(feature);
            button.style.display = allowed ? '' : 'none';
            button.setAttribute('aria-hidden', allowed ? 'false' : 'true');
        });

        if (this.maToggleBtn) {
            // Moving averages are a baseline chart indicator (not part of the special-feature gates).
            this.maToggleBtn.style.display = '';
            this.maToggleBtn.setAttribute('aria-hidden', 'false');
        }

        if (this.fibToggleBtn) {
            // Auto Fibonacci is a baseline chart indicator too.
            this.fibToggleBtn.style.display = '';
            this.fibToggleBtn.setAttribute('aria-hidden', 'false');
        }

        if (this.toolbarIndicatorsEl) {
            this.toolbarIndicatorsEl.style.display = ['levels', 'fvg', 'blocks'].some((feature) => this.isFeatureAllowed(feature)) || !!this.maToggleBtn || !!this.fibToggleBtn
                ? ''
                : 'none';
        }

        this.syncMobileIndicatorsSheet();
        this.syncMoreToolsSheet();
        window.requestAnimationFrame(() => this.updateToolbarScroll());
    }

    initLevels() {
        this.levelsState = this.loadLevelsSettings();

        if (!this.isFeatureAllowed('levels')) {
            this.levelsState = normalizeSwingLevelSettings({ ...this.levelsState, enabled: false });
        }

        this.levelsToggleBtn?.addEventListener('click', () => this.openLevelsPopup());

        this.levelsEnabledEl?.addEventListener('change', () => {
            this.updateLevelsState({ enabled: !!this.levelsEnabledEl.checked });
        });

        this.levelsMarkInputs.forEach((input) => {
            input.addEventListener('change', () => {
                const type = input.dataset.chartLevelsMark;

                if (type) {
                    this.updateLevelsState({ types: { [type]: { mark: !!input.checked } } });
                }
            });
        });

        this.levelsLineInputs.forEach((input) => {
            input.addEventListener('change', () => {
                const type = input.dataset.chartLevelsLine;

                if (type) {
                    this.updateLevelsState({ types: { [type]: { line: !!input.checked } } });
                }
            });
        });

        this.levelsColorInputs.forEach((input) => {
            input.addEventListener('input', () => {
                const type = input.dataset.chartLevelsColor;

                if (type) {
                    this.updateLevelsState({ types: { [type]: { color: input.value } } });
                }
            });
        });

        this.levelsLabelInputs.forEach((input) => {
            input.addEventListener('input', () => {
                const type = input.dataset.chartLevelsLabel;

                if (type) {
                    this.updateLevelsState({ types: { [type]: { label: input.value } } });
                }
            });
        });

        this.levelsGreyUsedEl?.addEventListener('change', () => {
            this.updateLevelsState({ greyUsed: !!this.levelsGreyUsedEl.checked });
        });

        this.levelsShowUsedEl?.addEventListener('change', () => {
            this.updateLevelsState({ showUsed: !!this.levelsShowUsedEl.checked });
        });

        this.levelsUsedColorEl?.addEventListener('input', () => {
            this.updateLevelsState({ usedColor: this.levelsUsedColorEl.value });
        });

        this.levelsUsedLabelEl?.addEventListener('input', () => {
            this.updateLevelsState({ usedLabel: this.levelsUsedLabelEl.value });
        });

        this.levelsOpacityEl?.addEventListener('input', () => {
            this.updateLevelsState({ opacity: Number(this.levelsOpacityEl.value) });
        });

        this.levelsResetBtn?.addEventListener('click', () => {
            this.levelsState = normalizeSwingLevelSettings(DEFAULT_SWING_LEVEL_SETTINGS);
            this.saveLevelsSettings();
            this.syncLevelsPanel();
            this.refreshSwingLevels();
        });

        this.onLevelsPopupClosed = (event) => {
            if (event.detail === LEVELS_POPUP) {
                this.levelsToggleBtn?.setAttribute('aria-expanded', 'false');
            }
        };

        window.addEventListener('popup-closed', this.onLevelsPopupClosed);
        this.syncLevelsPanel();
        this.applyLevelsToChart();
    }

    loadLevelsSettings() {
        try {
            const raw = JSON.parse(window.localStorage.getItem(LEVELS_STORAGE_KEY) || 'null');

            if (window.localStorage.getItem(LEVELS_STORAGE_VERSION_KEY) !== LEVELS_STORAGE_VERSION) {
                window.localStorage.setItem(LEVELS_STORAGE_VERSION_KEY, LEVELS_STORAGE_VERSION);

                if (raw && typeof raw === 'object') {
                    const legacyTypes = raw.types && typeof raw.types === 'object' ? raw.types : raw;
                    const hasLegacyBlankLabel = ['STH', 'STL'].some((key) => legacyTypes?.[key]?.label === '');

                    if (hasLegacyBlankLabel) {
                        const migrated = normalizeSwingLevelSettings(raw);

                        for (const key of ['STH', 'STL']) {
                            if (migrated.types[key].label === '') {
                                migrated.types[key].label = key;
                            }
                        }

                        window.localStorage.setItem(LEVELS_STORAGE_KEY, JSON.stringify(migrated));

                        return migrated;
                    }
                }
            }

            return normalizeSwingLevelSettings(raw);
        } catch {
            return normalizeSwingLevelSettings(null);
        }
    }

    saveLevelsSettings() {
        try {
            window.localStorage.setItem(LEVELS_STORAGE_KEY, JSON.stringify(this.levelsState));
        } catch {
            // Storage unavailable — levels settings stay for this session.
        }
    }

    openLevelsPopup() {
        if (!this.isFeatureAllowed('levels')) {
            return;
        }

        const store = window.Alpine?.store?.('popup');

        if (!store) {
            return;
        }

        this.syncLevelsPanel();
        this.levelsToggleBtn?.setAttribute('aria-expanded', 'true');
        store.open(LEVELS_POPUP);
    }

    updateLevelsState(patch) {
        const wasEnabled = this.levelsState.enabled !== false;
        const next = normalizeSwingLevelSettings(this.levelsState);

        for (const key of ['enabled', 'greyUsed', 'showUsed', 'usedColor', 'usedLabel', 'opacity']) {
            if (Object.prototype.hasOwnProperty.call(patch, key)) {
                next[key] = patch[key];
            }
        }

        if (patch.types && typeof patch.types === 'object') {
            for (const meta of SWING_LEVEL_TYPES) {
                const item = patch.types[meta.key];

                if (item && typeof item === 'object') {
                    next.types[meta.key] = { ...next.types[meta.key], ...item };
                }
            }
        }

        this.levelsState = normalizeSwingLevelSettings(next);
        this.saveLevelsSettings();
        this.syncLevelsPanel();

        if (wasEnabled !== (this.levelsState.enabled !== false)) {
            this.refreshSwingLevels();
        } else {
            this.applyLevelsToChart();
        }
    }

    syncLevelsPanel() {
        const types = this.levelsState.types || {};

        if (this.levelsEnabledEl) {
            this.levelsEnabledEl.checked = this.levelsState.enabled !== false;
        }

        for (const input of this.levelsMarkInputs) {
            const type = input.dataset.chartLevelsMark;

            if (type && types[type]) {
                input.checked = types[type].mark !== false;
            }
        }

        for (const input of this.levelsLineInputs) {
            const type = input.dataset.chartLevelsLine;

            if (type && types[type]) {
                input.checked = types[type].line !== false;
            }
        }

        for (const input of this.levelsColorInputs) {
            const type = input.dataset.chartLevelsColor;

            if (type && types[type] && input.value !== types[type].color) {
                input.value = types[type].color;
            }
        }

        for (const input of this.levelsLabelInputs) {
            const type = input.dataset.chartLevelsLabel;

            if (type && types[type] && input.value !== types[type].label) {
                input.value = types[type].label;
            }
        }

        if (this.levelsGreyUsedEl) {
            this.levelsGreyUsedEl.checked = this.levelsState.greyUsed !== false;
        }

        if (this.levelsShowUsedEl) {
            this.levelsShowUsedEl.checked = this.levelsState.showUsed !== false;
        }

        if (this.levelsUsedColorEl && this.levelsUsedColorEl.value !== this.levelsState.usedColor) {
            this.levelsUsedColorEl.value = this.levelsState.usedColor;
        }

        if (this.levelsUsedLabelEl && this.levelsUsedLabelEl.value !== this.levelsState.usedLabel) {
            this.levelsUsedLabelEl.value = this.levelsState.usedLabel;
        }

        if (this.levelsOpacityEl) {
            const value = String(this.levelsState.opacity);

            if (this.levelsOpacityEl.value !== value) {
                this.levelsOpacityEl.value = value;
            }
        }

        if (this.levelsOpacityValueEl) {
            this.levelsOpacityValueEl.textContent = `${this.levelsState.opacity}%`;
        }

        this.syncLevelsSummary();
    }

    syncLevelsSummary() {
        const enabled = this.levelsState.enabled !== false;
        const counts = summarizeSwingLevels(this.swingLevels);

        for (const el of this.levelsCountEls) {
            const type = el.dataset.chartLevelsCount;

            if (type && Object.prototype.hasOwnProperty.call(counts, type)) {
                el.textContent = String(counts[type]);
            }
        }

        if (this.levelsSummaryEl) {
            this.levelsSummaryEl.textContent = enabled
                ? `${this.swingLevels.length} levels · ${this.candles.length} loaded candles`
                : `Levels hidden · ${this.candles.length} loaded candles`;
        }
    }

    applyLevelsToChart() {
        const enabled = this.isFeatureAllowed('levels') && this.levelsState?.enabled !== false;

        this.levelsToggleBtn?.classList.toggle('is-active', enabled);
        this.levelsToggleBtn?.setAttribute('aria-pressed', enabled ? 'true' : 'false');
        this.syncMobileIndicatorsSheet();
        this.engine?.setSwingLevels(enabled ? this.swingLevels : [], this.levelsState);
        this.syncLevelsSummary();
    }

    refreshSwingLevels() {
        this.swingLevels = this.isFeatureAllowed('levels') && this.levelsState?.enabled !== false
            ? computeSwingLevels(this.candles, 5000)
            : [];
        this.applyLevelsToChart();
    }
    initFvg() {
        this.fvgState = this.loadFvgSettings();

        if (!this.isFeatureAllowed('fvg')) {
            this.fvgState = normalizeFvgSettings({ ...this.fvgState, enabled: false });
        }

        this.fvgToggleBtn?.addEventListener('click', () => this.openFvgPopup());

        this.fvgEnabledEl?.addEventListener('change', () => {
            this.updateFvgState({ enabled: !!this.fvgEnabledEl.checked });
        });

        this.fvgTypeInputs.forEach((input) => {
            input.addEventListener('change', () => {
                const type = input.dataset.chartFvgType;

                if (type) {
                    this.updateFvgState({ types: { [type]: { visible: !!input.checked } } });
                }
            });
        });

        this.fvgColorInputs.forEach((input) => {
            input.addEventListener('input', () => {
                const type = input.dataset.chartFvgColor;

                if (type) {
                    this.updateFvgState({ types: { [type]: { color: input.value } } });
                }
            });
        });

        this.fvgLabelInputs.forEach((input) => {
            input.addEventListener('input', () => {
                const type = input.dataset.chartFvgLabel;

                if (type) {
                    this.updateFvgState({ types: { [type]: { label: input.value } } });
                }
            });
        });

        this.fvgMidlineEl?.addEventListener('change', () => {
            this.updateFvgState({ midline: !!this.fvgMidlineEl.checked });
        });

        this.fvgUnmitigatedEl?.addEventListener('change', () => {
            this.updateFvgState({ unmitigatedOnly: !!this.fvgUnmitigatedEl.checked });
        });

        this.fvgGreyUsedEl?.addEventListener('change', () => {
            this.updateFvgState({ greyUsed: !!this.fvgGreyUsedEl.checked });
        });

        this.fvgShowUsedEl?.addEventListener('change', () => {
            this.updateFvgState({ showUsed: !!this.fvgShowUsedEl.checked });
        });

        this.fvgUsedColorEl?.addEventListener('input', () => {
            this.updateFvgState({ usedColor: this.fvgUsedColorEl.value });
        });

        this.fvgUsedLabelEl?.addEventListener('input', () => {
            this.updateFvgState({ usedLabel: this.fvgUsedLabelEl.value });
        });

        this.fvgFillOpacityEl?.addEventListener('input', () => {
            this.updateFvgState({ fillOpacity: Number(this.fvgFillOpacityEl.value) });
        });

        this.fvgResetBtn?.addEventListener('click', () => {
            this.fvgState = normalizeFvgSettings(DEFAULT_FVG_SETTINGS);
            this.saveFvgSettings();
            this.syncFvgPanel();
            this.refreshFvgZones();
        });

        this.onFvgPopupClosed = (event) => {
            if (event.detail === FVG_POPUP) {
                this.fvgToggleBtn?.setAttribute('aria-expanded', 'false');
            }
        };

        window.addEventListener('popup-closed', this.onFvgPopupClosed);
        this.syncFvgPanel();
        this.applyFvgToChart();
    }

    loadFvgSettings() {
        try {
            const raw = JSON.parse(window.localStorage.getItem(FVG_STORAGE_KEY) || 'null');

            return normalizeFvgSettings(raw);
        } catch {
            return normalizeFvgSettings(null);
        }
    }

    saveFvgSettings() {
        try {
            window.localStorage.setItem(FVG_STORAGE_KEY, JSON.stringify(this.fvgState));
        } catch {
            // Storage unavailable — FVG settings stay for this session.
        }
    }

    openFvgPopup() {
        if (!this.isFeatureAllowed('fvg')) {
            return;
        }

        const store = window.Alpine?.store?.('popup');

        if (!store) {
            return;
        }

        this.syncFvgPanel();
        this.fvgToggleBtn?.setAttribute('aria-expanded', 'true');
        store.open(FVG_POPUP);
    }

    updateFvgState(patch) {
        const wasEnabled = this.fvgState.enabled !== false;
        const next = normalizeFvgSettings(this.fvgState);

        for (const key of ['enabled', 'midline', 'unmitigatedOnly', 'greyUsed', 'showUsed', 'usedColor', 'usedLabel', 'fillOpacity']) {
            if (Object.prototype.hasOwnProperty.call(patch, key)) {
                next[key] = patch[key];
            }
        }

        if (patch.types && typeof patch.types === 'object') {
            for (const meta of FVG_TYPES) {
                const item = patch.types[meta.key];

                if (item && typeof item === 'object') {
                    next.types[meta.key] = { ...next.types[meta.key], ...item };
                }
            }
        }

        this.fvgState = normalizeFvgSettings(next);
        this.saveFvgSettings();
        this.syncFvgPanel();

        if (wasEnabled !== (this.fvgState.enabled !== false)) {
            this.refreshFvgZones();
        } else {
            this.applyFvgToChart();
        }
    }

    syncFvgPanel() {
        const types = this.fvgState.types || {};

        if (this.fvgEnabledEl) {
            this.fvgEnabledEl.checked = this.fvgState.enabled !== false;
        }

        for (const input of this.fvgTypeInputs) {
            const type = input.dataset.chartFvgType;

            if (type && types[type]) {
                input.checked = types[type].visible !== false;
            }
        }

        for (const input of this.fvgColorInputs) {
            const type = input.dataset.chartFvgColor;

            if (type && types[type] && input.value !== types[type].color) {
                input.value = types[type].color;
            }
        }

        for (const input of this.fvgLabelInputs) {
            const type = input.dataset.chartFvgLabel;

            if (type && types[type] && input.value !== types[type].label) {
                input.value = types[type].label;
            }
        }

        if (this.fvgMidlineEl) {
            this.fvgMidlineEl.checked = !!this.fvgState.midline;
        }

        if (this.fvgUnmitigatedEl) {
            this.fvgUnmitigatedEl.checked = !!this.fvgState.unmitigatedOnly;
        }

        if (this.fvgGreyUsedEl) {
            this.fvgGreyUsedEl.checked = this.fvgState.greyUsed !== false;
        }

        if (this.fvgShowUsedEl) {
            this.fvgShowUsedEl.checked = this.fvgState.showUsed !== false;
        }

        if (this.fvgUsedColorEl && this.fvgUsedColorEl.value !== this.fvgState.usedColor) {
            this.fvgUsedColorEl.value = this.fvgState.usedColor;
        }

        if (this.fvgUsedLabelEl && this.fvgUsedLabelEl.value !== this.fvgState.usedLabel) {
            this.fvgUsedLabelEl.value = this.fvgState.usedLabel;
        }

        if (this.fvgFillOpacityEl) {
            const value = String(this.fvgState.fillOpacity);

            if (this.fvgFillOpacityEl.value !== value) {
                this.fvgFillOpacityEl.value = value;
            }
        }

        if (this.fvgFillOpacityValueEl) {
            this.fvgFillOpacityValueEl.textContent = `${this.fvgState.fillOpacity}%`;
        }

        this.syncFvgSummary();
    }

    syncFvgSummary() {
        const enabled = this.fvgState.enabled !== false;
        const counts = summarizeFvgZones(this.fvgZones);

        for (const el of this.fvgCountEls) {
            const type = el.dataset.chartFvgCount;

            if (type && Object.prototype.hasOwnProperty.call(counts, type)) {
                el.textContent = String(counts[type]);
            }
        }

        if (this.fvgSummaryEl) {
            this.fvgSummaryEl.textContent = enabled
                ? `${this.fvgZones.length} zones · ${this.candles.length} loaded candles`
                : `FVG hidden · ${this.candles.length} loaded candles`;
        }
    }

    applyFvgToChart() {
        const enabled = this.isFeatureAllowed('fvg') && this.fvgState?.enabled !== false;

        this.fvgToggleBtn?.classList.toggle('is-active', enabled);
        this.fvgToggleBtn?.setAttribute('aria-pressed', enabled ? 'true' : 'false');
        this.syncMobileIndicatorsSheet();
        this.engine?.setFvgZones(enabled ? this.fvgZones : [], this.fvgState);
        this.syncFvgSummary();
    }

    refreshFvgZones() {
        this.fvgZones = this.isFeatureAllowed('fvg') && this.fvgState?.enabled !== false
            ? computeFvgZones(this.candles, 1000)
            : [];
        this.applyFvgToChart();
    }

    initBlocks() {
        this.blocksState = this.loadBlocksSettings();

        if (!this.isFeatureAllowed('blocks')) {
            this.blocksState = normalizeBlockSettings({ ...this.blocksState, enabled: false });
        }

        this.blocksToggleBtn?.addEventListener('click', () => this.openBlocksPopup());

        this.blocksEnabledEl?.addEventListener('change', () => {
            this.updateBlocksState({ enabled: !!this.blocksEnabledEl.checked });
        });

        this.blocksTypeInputs.forEach((input) => {
            input.addEventListener('change', () => {
                const type = input.dataset.chartBlocksType;

                if (type) {
                    this.updateBlocksState({ types: { [type]: { visible: !!input.checked } } });
                }
            });
        });

        this.blocksColorInputs.forEach((input) => {
            input.addEventListener('input', () => {
                const type = input.dataset.chartBlocksColor;

                if (type) {
                    this.updateBlocksState({ types: { [type]: { color: input.value } } });
                }
            });
        });

        this.blocksLabelInputs.forEach((input) => {
            input.addEventListener('input', () => {
                const type = input.dataset.chartBlocksLabel;

                if (type) {
                    this.updateBlocksState({ types: { [type]: { label: input.value } } });
                }
            });
        });

        this.blocksMidlineEl?.addEventListener('change', () => {
            this.updateBlocksState({ midline: !!this.blocksMidlineEl.checked });
        });

        this.blocksUnmitigatedEl?.addEventListener('change', () => {
            this.updateBlocksState({ unmitigatedOnly: !!this.blocksUnmitigatedEl.checked });
        });

        this.blocksGreyUsedEl?.addEventListener('change', () => {
            this.updateBlocksState({ greyUsed: !!this.blocksGreyUsedEl.checked });
        });

        this.blocksShowUsedEl?.addEventListener('change', () => {
            this.updateBlocksState({ showUsed: !!this.blocksShowUsedEl.checked });
        });

        this.blocksUsedColorEl?.addEventListener('input', () => {
            this.updateBlocksState({ usedColor: this.blocksUsedColorEl.value });
        });

        this.blocksUsedLabelEl?.addEventListener('input', () => {
            this.updateBlocksState({ usedLabel: this.blocksUsedLabelEl.value });
        });

        this.blocksFillOpacityEl?.addEventListener('input', () => {
            this.updateBlocksState({ fillOpacity: Number(this.blocksFillOpacityEl.value) });
        });

        this.blocksResetBtn?.addEventListener('click', () => {
            this.blocksState = normalizeBlockSettings(DEFAULT_BLOCK_SETTINGS);
            this.saveBlocksSettings();
            this.syncBlocksPanel();
            this.refreshBlockZones();
        });

        this.onBlocksPopupClosed = (event) => {
            if (event.detail === BLOCKS_POPUP) {
                this.blocksToggleBtn?.setAttribute('aria-expanded', 'false');
            }
        };

        window.addEventListener('popup-closed', this.onBlocksPopupClosed);
        this.syncBlocksPanel();
        this.applyBlocksToChart();
    }

    loadBlocksSettings() {
        try {
            const raw = JSON.parse(window.localStorage.getItem(BLOCKS_STORAGE_KEY) || 'null');

            if (window.localStorage.getItem(BLOCKS_STORAGE_VERSION_KEY) !== BLOCKS_STORAGE_VERSION) {
                window.localStorage.setItem(BLOCKS_STORAGE_VERSION_KEY, BLOCKS_STORAGE_VERSION);

                if (raw && raw.enabled === true) {
                    const next = normalizeBlockSettings({ ...raw, enabled: false });
                    window.localStorage.setItem(BLOCKS_STORAGE_KEY, JSON.stringify(next));

                    return next;
                }
            }

            return normalizeBlockSettings(raw);
        } catch {
            return normalizeBlockSettings(null);
        }
    }

    saveBlocksSettings() {
        try {
            window.localStorage.setItem(BLOCKS_STORAGE_KEY, JSON.stringify(this.blocksState));
        } catch {
            // Storage unavailable — blocks settings stay for this session.
        }
    }

    openBlocksPopup() {
        if (!this.isFeatureAllowed('blocks')) {
            return;
        }

        const store = window.Alpine?.store?.('popup');

        if (!store) {
            return;
        }

        this.syncBlocksPanel();
        this.blocksToggleBtn?.setAttribute('aria-expanded', 'true');
        store.open(BLOCKS_POPUP);
    }

    updateBlocksState(patch) {
        const wasEnabled = this.blocksState.enabled === true;
        const next = normalizeBlockSettings(this.blocksState);

        for (const key of ['enabled', 'midline', 'unmitigatedOnly', 'greyUsed', 'showUsed', 'usedColor', 'usedLabel', 'fillOpacity']) {
            if (Object.prototype.hasOwnProperty.call(patch, key)) {
                next[key] = patch[key];
            }
        }

        if (patch.types && typeof patch.types === 'object') {
            for (const meta of BLOCK_TYPES) {
                const item = patch.types[meta.key];

                if (item && typeof item === 'object') {
                    next.types[meta.key] = { ...next.types[meta.key], ...item };
                }
            }
        }

        this.blocksState = normalizeBlockSettings(next);
        this.saveBlocksSettings();
        this.syncBlocksPanel();

        if (wasEnabled !== (this.blocksState.enabled === true)) {
            this.refreshBlockZones();
        } else {
            this.applyBlocksToChart();
        }
    }

    syncBlocksPanel() {
        const types = this.blocksState.types || {};

        if (this.blocksEnabledEl) {
            this.blocksEnabledEl.checked = this.blocksState.enabled === true;
        }

        for (const input of this.blocksTypeInputs) {
            const type = input.dataset.chartBlocksType;

            if (type && types[type]) {
                input.checked = types[type].visible !== false;
            }
        }

        for (const input of this.blocksColorInputs) {
            const type = input.dataset.chartBlocksColor;

            if (type && types[type] && input.value !== types[type].color) {
                input.value = types[type].color;
            }
        }

        for (const input of this.blocksLabelInputs) {
            const type = input.dataset.chartBlocksLabel;

            if (type && types[type] && input.value !== types[type].label) {
                input.value = types[type].label;
            }
        }

        if (this.blocksMidlineEl) {
            this.blocksMidlineEl.checked = !!this.blocksState.midline;
        }

        if (this.blocksUnmitigatedEl) {
            this.blocksUnmitigatedEl.checked = !!this.blocksState.unmitigatedOnly;
        }

        if (this.blocksGreyUsedEl) {
            this.blocksGreyUsedEl.checked = this.blocksState.greyUsed !== false;
        }

        if (this.blocksShowUsedEl) {
            this.blocksShowUsedEl.checked = this.blocksState.showUsed !== false;
        }

        if (this.blocksUsedColorEl && this.blocksUsedColorEl.value !== this.blocksState.usedColor) {
            this.blocksUsedColorEl.value = this.blocksState.usedColor;
        }

        if (this.blocksUsedLabelEl && this.blocksUsedLabelEl.value !== this.blocksState.usedLabel) {
            this.blocksUsedLabelEl.value = this.blocksState.usedLabel;
        }

        if (this.blocksFillOpacityEl) {
            const value = String(this.blocksState.fillOpacity);

            if (this.blocksFillOpacityEl.value !== value) {
                this.blocksFillOpacityEl.value = value;
            }
        }

        if (this.blocksFillOpacityValueEl) {
            this.blocksFillOpacityValueEl.textContent = `${this.blocksState.fillOpacity}%`;
        }

        this.syncBlocksSummary();
    }

    syncBlocksSummary() {
        const enabled = this.blocksState.enabled === true;
        const counts = summarizeBlockZones(this.blockZones);

        for (const el of this.blocksCountEls) {
            const type = el.dataset.chartBlocksCount;

            if (type && Object.prototype.hasOwnProperty.call(counts, type)) {
                el.textContent = String(counts[type]);
            }
        }

        if (this.blocksSummaryEl) {
            this.blocksSummaryEl.textContent = enabled
                ? `${this.blockZones.length} blocks · ${this.candles.length} loaded candles`
                : `Blocks hidden · ${this.candles.length} loaded candles`;
        }
    }

    applyBlocksToChart() {
        const enabled = this.isFeatureAllowed('blocks') && this.blocksState?.enabled === true;

        this.blocksToggleBtn?.classList.toggle('is-active', enabled);
        this.blocksToggleBtn?.setAttribute('aria-pressed', enabled ? 'true' : 'false');
        this.syncMobileIndicatorsSheet();
        this.engine?.setBlockZones(enabled ? this.blockZones : [], this.blocksState);
        this.syncBlocksSummary();
    }

    refreshBlockZones() {
        this.blockZones = this.isFeatureAllowed('blocks') && this.blocksState?.enabled === true
            ? computeBlockZones(this.candles, 1000)
            : [];
        this.applyBlocksToChart();
    }

    // ---------------------------------------------------------------- moving averages

    loadMovingAverageSettings() {
        try {
            const raw = JSON.parse(window.localStorage.getItem(MA_STORAGE_KEY) || 'null');

            return normalizeMovingAveragesSettings(raw);
        } catch {
            return normalizeMovingAveragesSettings(null);
        }
    }

    saveMovingAverageSettings() {
        try {
            window.localStorage.setItem(MA_STORAGE_KEY, JSON.stringify(this.maState));
        } catch {
            // Storage unavailable — moving averages stay for this session.
        }
    }

    initMovingAverages() {
        this.maState = this.loadMovingAverageSettings();
        this.maToggleBtn?.addEventListener('click', () => this.openMovingAveragesPopup());
        this.maEnabledEl?.addEventListener('change', () => {
            this.commitMovingAveragesState({ ...this.maState, enabled: !!this.maEnabledEl.checked }, { renderList: true });
        });
        this.maAddBtn?.addEventListener('click', () => this.addMovingAverage());
        this.maResetBtn?.addEventListener('click', () => {
            this.commitMovingAveragesState(normalizeMovingAveragesSettings(null), { renderList: true });
        });

        this.maListEl?.addEventListener('click', (event) => {
            const removeBtn = event.target.closest?.('[data-ma-remove]');

            if (!removeBtn) {
                return;
            }

            const card = removeBtn.closest('[data-ma-card]');
            const id = card?.dataset.maCard;

            if (id) {
                this.removeMovingAverage(id);
            }
        });

        this.maListEl?.addEventListener('input', (event) => {
            const field = event.target?.dataset?.maField;
            const id = event.target?.closest?.('[data-ma-card]')?.dataset.maCard;

            if (!field || !id) {
                return;
            }

            if (field === 'color') {
                this.updateMovingAverageItem(id, { color: event.target.value }, { renderList: false });
            } else if (field === 'period') {
                const period = Number(event.target.value);

                if (Number.isFinite(period) && period >= 1 && period <= 1000) {
                    this.updateMovingAverageItem(id, { period: Math.round(period) }, { renderList: false });
                }
            }
        });

        this.maListEl?.addEventListener('change', (event) => {
            const field = event.target?.dataset?.maField;
            const id = event.target?.closest?.('[data-ma-card]')?.dataset.maCard;

            if (!field || !id) {
                return;
            }

            if (field === 'period' && String(event.target.value).trim() === '') {
                this.renderMovingAveragesList();

                return;
            }

            const patch = {
                type: { type: event.target.value },
                period: { period: Number(event.target.value) },
                source: { source: event.target.value },
                width: { width: Number(event.target.value) },
                style: { style: Number(event.target.value) },
                lastValue: { lastValue: !!event.target.checked },
                priceLine: { priceLine: !!event.target.checked },
            }[field];

            if (patch) {
                this.updateMovingAverageItem(id, patch, { renderList: true });
            }
        });

        this.onMaPopupClosed = (event) => {
            if (event.detail === MA_POPUP) {
                this.maToggleBtn?.setAttribute('aria-expanded', 'false');
            }
        };
        window.addEventListener('popup-closed', this.onMaPopupClosed);

        this.syncMovingAveragesPanel();
        this.refreshMovingAverages();
    }

    openMovingAveragesPopup() {
        const store = window.Alpine?.store?.('popup');

        if (!store) {
            return;
        }

        this.syncMovingAveragesPanel();
        this.refreshMovingAverages();
        this.maToggleBtn?.setAttribute('aria-expanded', 'true');
        store.open(MA_POPUP);
    }

    commitMovingAveragesState(next, { renderList = true } = {}) {
        this.maState = normalizeMovingAveragesSettings(next);
        this.saveMovingAverageSettings();

        if (renderList) {
            this.renderMovingAveragesList();
        }

        this.syncMovingAveragesChrome();
        this.refreshMovingAverages();
    }

    updateMovingAverageItem(id, patch, { renderList = true } = {}) {
        const next = normalizeMovingAveragesSettings(this.maState);
        const item = next.items.find((entry) => entry.id === id);

        if (!item) {
            return;
        }

        Object.assign(item, patch);
        this.commitMovingAveragesState(next, { renderList });

        if (!renderList) {
            this.updateMovingAverageCard(id);
        }
    }

    nextMovingAverageColor() {
        const used = new Set(this.maState.items.map((item) => item.color));
        const free = MA_COLOR_PALETTE.find((color) => !used.has(color));

        return free || MA_COLOR_PALETTE[this.maState.items.length % MA_COLOR_PALETTE.length];
    }

    nextMovingAverageId() {
        const used = new Set(this.maState.items.map((item) => item.id));
        let n = 1;

        while (used.has(`ma-${n}`)) {
            n += 1;
        }

        return `ma-${n}`;
    }

    addMovingAverage() {
        if (this.maState.items.length >= MAX_MOVING_AVERAGES) {
            return;
        }

        const items = this.maState.items;
        const hasEma = items.some((item) => item.type === 'ema');
        const type = items.length === 0 ? 'sma' : (hasEma ? 'sma' : 'ema');
        const usedPeriods = new Set(items.filter((item) => item.type === type).map((item) => item.period));
        const preferredPeriods = type === 'ema' ? [50, 200, 100, 9, 21, 55, 20] : [20, 50, 100, 200, 9, 21, 55];
        const period = preferredPeriods.find((candidate) => !usedPeriods.has(candidate)) || 20;
        const nextItem = {
            id: this.nextMovingAverageId(),
            type,
            period,
            source: 'close',
            color: this.nextMovingAverageColor(),
            width: 2,
            style: 0,
            lastValue: true,
            priceLine: false,
        };

        this.commitMovingAveragesState({ enabled: true, items: [...items, nextItem] }, { renderList: true });
    }

    removeMovingAverage(id) {
        const items = this.maState.items.filter((item) => item.id !== id);

        this.commitMovingAveragesState({
            enabled: items.length > 0 ? this.maState.enabled === true : false,
            items,
        }, { renderList: true });
    }

    movingAverageOptionsHtml(options, selected) {
        return options.map((option) => `<option value="${option.value}"${String(option.value) === String(selected) ? ' selected' : ''}>${option.label}</option>`).join('');
    }

    movingAverageAxisTitle(item) {
        const type = String(item.type || 'sma').toUpperCase();
        const period = Math.max(1, Math.min(1000, Math.round(Number(item.period) || 20)));

        return `${type}${period}`;
    }

    movingAverageValueLabel(id) {
        const value = this.maValues.get(id);

        if (!Number.isFinite(value)) {
            return '—';
        }

        const digits = Math.max(0, Math.min(10, Number(this.digits) || 2));

        return value.toFixed(digits);
    }

    movingAverageCardHtml(item, index) {
        const label = movingAverageLabel(item);
        const safeLabel = label.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');

        return `
            <div class="chart-ma-card" data-ma-card="${item.id}">
                <div class="chart-ma-card-head">
                    <span class="chart-ma-swatch" data-ma-swatch style="background-color: ${item.color}"></span>
                    <span class="chart-ma-card-title">MA ${index + 1}</span>
                    <span class="chart-ma-card-badge" data-ma-badge>${safeLabel}</span>
                    <span class="chart-ma-card-value" data-ma-value>${this.movingAverageValueLabel(item.id)}</span>
                    <button type="button" class="chart-ma-remove" data-ma-remove aria-label="Remove ${safeLabel}" title="Remove ${safeLabel}">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg>
                    </button>
                </div>
                <div class="chart-ma-grid">
                    <label class="chart-ma-field">
                        <span>Type</span>
                        <select class="chart-ma-select" data-ma-field="type" aria-label="Moving average ${index + 1} type">${this.movingAverageOptionsHtml(MA_TYPES, item.type)}</select>
                    </label>
                    <label class="chart-ma-field">
                        <span>Period</span>
                        <input type="number" class="chart-ma-input" data-ma-field="period" min="1" max="1000" step="1" value="${item.period}" inputmode="numeric" aria-label="Moving average ${index + 1} period" />
                    </label>
                    <label class="chart-ma-field">
                        <span>Source</span>
                        <select class="chart-ma-select" data-ma-field="source" aria-label="Moving average ${index + 1} source">${this.movingAverageOptionsHtml(MA_SOURCES, item.source)}</select>
                    </label>
                    <label class="chart-ma-field">
                        <span>Line width</span>
                        <select class="chart-ma-select" data-ma-field="width" aria-label="Moving average ${index + 1} line width">${this.movingAverageOptionsHtml(MA_LINE_WIDTHS, item.width)}</select>
                    </label>
                    <label class="chart-ma-field">
                        <span>Line style</span>
                        <select class="chart-ma-select" data-ma-field="style" aria-label="Moving average ${index + 1} line style">${this.movingAverageOptionsHtml(MA_LINE_STYLES, item.style)}</select>
                    </label>
                    <label class="chart-ma-field">
                        <span>Color</span>
                        <span class="chart-ma-color-field">
                            <input type="color" class="chart-ma-color-input" data-ma-field="color" value="${item.color.toLowerCase()}" aria-label="Moving average ${index + 1} color" />
                            <span class="chart-ma-color-hex" data-ma-color-hex>${item.color}</span>
                        </span>
                    </label>
                </div>
                <div class="chart-ma-card-foot">
                    <label class="chart-ma-mini-toggle">
                        <input type="checkbox" data-ma-field="lastValue"${item.lastValue ? ' checked' : ''} />
                        <span>Last value label</span>
                    </label>
                    <label class="chart-ma-mini-toggle">
                        <input type="checkbox" data-ma-field="priceLine"${item.priceLine ? ' checked' : ''} />
                        <span>Price line</span>
                    </label>
                </div>
            </div>`;
    }

    renderMovingAveragesList() {
        if (!this.maListEl) {
            return;
        }

        const items = this.maState.items;

        this.maListEl.innerHTML = items.map((item, index) => this.movingAverageCardHtml(item, index)).join('');
        this.maListEl.hidden = items.length === 0;

        if (this.maEmptyEl) {
            this.maEmptyEl.hidden = items.length > 0;
        }
    }

    updateMovingAverageCard(id) {
        const item = this.maState.items.find((entry) => entry.id === id);

        if (!item || !this.maListEl) {
            return;
        }

        const card = Array.from(this.maListEl.querySelectorAll('[data-ma-card]')).find((el) => el.dataset.maCard === id);

        if (!card) {
            return;
        }

        const swatch = card.querySelector('[data-ma-swatch]');
        const badge = card.querySelector('[data-ma-badge]');
        const hex = card.querySelector('[data-ma-color-hex]');
        const colorInput = card.querySelector('[data-ma-field="color"]');
        const valueEl = card.querySelector('[data-ma-value]');

        if (swatch) {
            swatch.style.backgroundColor = item.color;
        }

        if (badge) {
            badge.textContent = movingAverageLabel(item);
        }

        if (hex) {
            hex.textContent = item.color;
        }

        if (colorInput && colorInput.value.toUpperCase() !== item.color.toUpperCase()) {
            colorInput.value = item.color.toLowerCase();
        }

        if (valueEl) {
            valueEl.textContent = this.movingAverageValueLabel(id);
        }
    }

    syncMovingAverageValues() {
        if (!this.maListEl) {
            return;
        }

        for (const card of this.maListEl.querySelectorAll('[data-ma-card]')) {
            const valueEl = card.querySelector('[data-ma-value]');

            if (valueEl) {
                valueEl.textContent = this.movingAverageValueLabel(card.dataset.maCard);
            }
        }
    }

    syncMovingAveragesChrome() {
        const enabled = this.maState.enabled === true;
        const active = enabled && this.maState.items.length > 0;

        this.maToggleBtn?.classList.toggle('is-active', active);
        this.maToggleBtn?.setAttribute('aria-pressed', active ? 'true' : 'false');

        if (this.maEnabledEl) {
            this.maEnabledEl.checked = enabled;
        }

        if (this.maSummaryEl) {
            this.maSummaryEl.textContent = summarizeMovingAverages(this.maState, this.candles.length).label;
        }

        if (this.maAddBtn) {
            const atLimit = this.maState.items.length >= MAX_MOVING_AVERAGES;

            this.maAddBtn.disabled = atLimit;
            this.maAddBtn.title = atLimit ? `Maximum ${MAX_MOVING_AVERAGES} moving averages` : 'Add another moving average';
        }

        this.syncMobileIndicatorsSheet();
    }

    syncMovingAveragesPanel() {
        this.renderMovingAveragesList();
        this.syncMovingAveragesChrome();
        this.syncMovingAverageValues();
    }

    refreshMovingAverages() {
        const chart = this.chart;
        const items = this.maState?.enabled === true ? this.maState.items : [];
        const desiredIds = new Set(items.map((item) => item.id));

        this.maValues.clear();

        if (chart) {
            for (const [id, entry] of Array.from(this.maSeries.entries())) {
                if (!desiredIds.has(id)) {
                    try {
                        chart.removeSeries(entry.series);
                    } catch {
                        // Series already detached from the chart.
                    }

                    this.maSeries.delete(id);
                }
            }
        } else {
            this.maSeries.clear();
        }

        if (chart) {
            for (const item of items) {
                const points = computeMovingAverage(this.candles, item);

                if (points.length > 0) {
                    this.maValues.set(item.id, points[points.length - 1].value);
                }

                let entry = this.maSeries.get(item.id);

                if (!entry) {
                    try {
                        const series = chart.addSeries(LineSeries, {
                            color: item.color,
                            lineWidth: item.width,
                            lineStyle: item.style,
                            title: this.movingAverageAxisTitle(item),
                            priceScaleId: 'right',
                            priceFormat: this.priceFormat(),
                            lastValueVisible: item.lastValue,
                            priceLineVisible: item.priceLine,
                            priceLineColor: item.color,
                            priceLineWidth: item.width,
                            priceLineStyle: item.style,
                            crosshairMarkerVisible: true,
                            crosshairMarkerRadius: 3.5,
                            crosshairMarkerBorderColor: item.color,
                            crosshairMarkerBackgroundColor: item.color,
                        });

                        entry = { series };
                        this.maSeries.set(item.id, entry);
                    } catch {
                        continue;
                    }
                }

                entry.series.applyOptions({
                    color: item.color,
                    lineWidth: item.width,
                    lineStyle: item.style,
                    title: this.movingAverageAxisTitle(item),
                    priceFormat: this.priceFormat(),
                    lastValueVisible: item.lastValue,
                    priceLineVisible: item.priceLine,
                    priceLineColor: item.color,
                    priceLineWidth: item.width,
                    priceLineStyle: item.style,
                    crosshairMarkerBorderColor: item.color,
                    crosshairMarkerBackgroundColor: item.color,
                });
                entry.series.setData(points);
            }
        }

        this.syncMovingAverageValues();

        if (this.maSummaryEl) {
            this.maSummaryEl.textContent = summarizeMovingAverages(this.maState, this.candles.length).label;
        }
    }

    // ---------------------------------------------------------------- auto fibonacci

    escapeAutoFibHtml(value) {
        return String(value ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    autoFibOptionsHtml(options, selected) {
        return options.map((option) => `<option value="${this.escapeAutoFibHtml(option.value)}"${String(option.value) === String(selected) ? ' selected' : ''}>${this.escapeAutoFibHtml(option.label)}</option>`).join('');
    }

    loadAutoFibSettings() {
        let rawSettings = null;
        let rawTemplates = null;

        try {
            rawSettings = JSON.parse(window.localStorage.getItem(AUTO_FIB_STORAGE_KEY) || 'null');
        } catch {
            rawSettings = null;
        }

        try {
            rawTemplates = JSON.parse(window.localStorage.getItem(AUTO_FIB_TEMPLATES_STORAGE_KEY) || 'null');
        } catch {
            rawTemplates = null;
        }

        this.fibCustomTemplates = normalizeCustomFibTemplates(rawTemplates);

        return normalizeAutoFibSettings(rawSettings);
    }

    saveAutoFibSettings() {
        try {
            window.localStorage.setItem(AUTO_FIB_STORAGE_KEY, JSON.stringify(this.fibState));
            window.localStorage.setItem(AUTO_FIB_TEMPLATES_STORAGE_KEY, JSON.stringify(this.fibCustomTemplates));
        } catch {
            // Storage unavailable — Auto Fibonacci settings stay for this session.
        }
    }

    initAutoFibonacci() {
        this.fibState = this.loadAutoFibSettings();

        this.fibToggleBtn?.addEventListener('click', () => this.openAutoFibPopup());
        this.fibEnabledEl?.addEventListener('change', () => {
            this.updateAutoFibState({ enabled: !!this.fibEnabledEl.checked }, { renderLists: false });
        });

        this.fibLookbackEl?.addEventListener('input', () => {
            const value = Number(this.fibLookbackEl.value);

            if (this.fibLookbackEl.value.trim() !== '' && Number.isFinite(value) && value >= AUTO_FIB_LOOKBACK_MIN && value <= AUTO_FIB_LOOKBACK_MAX) {
                this.updateAutoFibState({ lookback: Math.round(value) }, { renderLists: false });
            }
        });
        this.fibLookbackEl?.addEventListener('change', () => this.syncAutoFibAnchorInputs());

        for (const chip of this.fibLookbackChips) {
            chip.addEventListener('click', () => {
                const value = Number(chip.dataset.chartFibLookbackChip);

                if (Number.isFinite(value)) {
                    this.updateAutoFibState({ lookback: Math.round(value) }, { renderLists: false });
                    this.syncAutoFibAnchorInputs();
                }
            });
        }

        this.fibSourceTimeframeEl?.addEventListener('change', () => {
            this.updateAutoFibState({ sourceTimeframe: this.fibSourceTimeframeEl.value }, { renderLists: false });
            this.syncAutoFibAnchorInputs();
        });
        this.fibAnchorModeEl?.addEventListener('change', () => {
            this.updateAutoFibState({ anchorMode: this.fibAnchorModeEl.value }, { renderLists: false });
            this.syncAutoFibAnchorInputs();
        });
        this.fibFromFieldEl?.addEventListener('change', () => {
            this.updateAutoFibState({ fromField: this.fibFromFieldEl.value }, { renderLists: false });
            this.syncAutoFibAnchorInputs();
        });
        this.fibToFieldEl?.addEventListener('change', () => {
            this.updateAutoFibState({ toField: this.fibToFieldEl.value }, { renderLists: false });
            this.syncAutoFibAnchorInputs();
        });
        this.fibShowLabelsEl?.addEventListener('change', () => {
            this.updateAutoFibState({ showLabels: !!this.fibShowLabelsEl.checked }, { renderLists: false });
            this.syncAutoFibAnchorInputs();
        });
        this.fibShowRatiosEl?.addEventListener('change', () => {
            this.updateAutoFibState({ showRatioLabels: !!this.fibShowRatiosEl.checked }, { renderLists: false });
            this.syncAutoFibAnchorInputs();
        });
        this.fibShowPricesEl?.addEventListener('change', () => {
            this.updateAutoFibState({ showPriceLabels: !!this.fibShowPricesEl.checked }, { renderLists: false });
            this.syncAutoFibAnchorInputs();
        });
        this.fibExtendModeEl?.addEventListener('change', () => {
            this.updateAutoFibState({ extendMode: this.fibExtendModeEl.value }, { renderLists: false });
            this.syncAutoFibAnchorInputs();
        });
        this.fibExtendBarsEl?.addEventListener('input', () => {
            const value = Number(this.fibExtendBarsEl.value);

            if (this.fibExtendBarsEl.value.trim() !== '' && Number.isFinite(value) && value >= AUTO_FIB_EXTEND_BARS_MIN && value <= AUTO_FIB_EXTEND_BARS_MAX) {
                this.updateAutoFibState({ extendBars: Math.round(value) }, { renderLists: false });
            }
        });
        this.fibExtendBarsEl?.addEventListener('change', () => this.syncAutoFibAnchorInputs());
        this.fibLabelSideEl?.addEventListener('change', () => {
            this.updateAutoFibState({ labelSide: this.fibLabelSideEl.value }, { renderLists: false });
            this.syncAutoFibAnchorInputs();
        });
        this.fibSwingLineEl?.addEventListener('change', () => {
            this.updateAutoFibState({ showSwingLine: !!this.fibSwingLineEl.checked }, { renderLists: false });
            this.syncAutoFibAnchorInputs();
        });
        this.fibSwingMarkersEl?.addEventListener('change', () => {
            this.updateAutoFibState({ showSwingMarkers: !!this.fibSwingMarkersEl.checked }, { renderLists: false });
            this.syncAutoFibAnchorInputs();
        });

        this.fibLevelsListEl?.addEventListener('click', (event) => {
            const removeBtn = event.target.closest?.('[data-fib-level-remove]');

            if (!removeBtn) {
                return;
            }

            const id = removeBtn.closest('[data-fib-level-card]')?.dataset.fibLevelCard;

            if (id) {
                this.removeAutoFibLevel(id);
            }
        });
        this.fibLevelsListEl?.addEventListener('input', (event) => {
            const field = event.target?.dataset?.fibLevelField;
            const id = event.target?.closest?.('[data-fib-level-card]')?.dataset.fibLevelCard;

            if (!field || !id) {
                return;
            }

            if (field === 'color') {
                this.updateAutoFibLevel(id, { color: event.target.value }, { renderLists: false });
            } else if (field === 'ratio') {
                const value = Number(event.target.value);

                if (event.target.value.trim() !== '' && Number.isFinite(value) && value >= AUTO_FIB_RATIO_MIN && value <= AUTO_FIB_RATIO_MAX) {
                    this.updateAutoFibLevel(id, { ratio: value }, { renderLists: false });
                }
            } else if (field === 'label') {
                this.updateAutoFibLevel(id, { label: event.target.value }, { renderLists: false });
            }
        });
        this.fibLevelsListEl?.addEventListener('change', (event) => {
            const field = event.target?.dataset?.fibLevelField;
            const id = event.target?.closest?.('[data-fib-level-card]')?.dataset.fibLevelCard;

            if (!field || !id) {
                return;
            }

            if (field === 'enabled' || field === 'showRatio' || field === 'showPrice') {
                this.updateAutoFibLevel(id, { [field]: !!event.target.checked }, { renderLists: false });
            } else if (field === 'style' || field === 'width') {
                this.updateAutoFibLevel(id, { [field]: Number(event.target.value) }, { renderLists: false });
            } else if (field === 'ratio') {
                const value = Number(event.target.value);

                if (event.target.value.trim() !== '' && Number.isFinite(value)) {
                    this.updateAutoFibLevel(id, { ratio: value }, { renderLists: true });
                } else {
                    this.renderAutoFibLevelsList();
                }
            } else if (field === 'label') {
                this.updateAutoFibLevel(id, { label: event.target.value }, { renderLists: true });
            }
        });

        this.fibZonesListEl?.addEventListener('click', (event) => {
            const removeBtn = event.target.closest?.('[data-fib-zone-remove]');

            if (!removeBtn) {
                return;
            }

            const id = removeBtn.closest('[data-fib-zone-card]')?.dataset.fibZoneCard;

            if (id) {
                this.removeAutoFibZone(id);
            }
        });
        this.fibZonesListEl?.addEventListener('input', (event) => {
            const field = event.target?.dataset?.fibZoneField;
            const id = event.target?.closest?.('[data-fib-zone-card]')?.dataset.fibZoneCard;

            if (!field || !id) {
                return;
            }

            if (field === 'color') {
                this.updateAutoFibZone(id, { color: event.target.value }, { renderLists: false });
            } else if (field === 'opacity') {
                const value = Number(event.target.value);

                if (event.target.value.trim() !== '' && Number.isFinite(value) && value >= 4 && value <= 60) {
                    this.updateAutoFibZone(id, { opacity: Math.round(value) }, { renderLists: false });
                }
            } else if (field === 'label') {
                this.updateAutoFibZone(id, { label: event.target.value }, { renderLists: false });
            } else if (field === 'from' || field === 'to') {
                const value = Number(event.target.value);

                if (event.target.value.trim() !== '' && Number.isFinite(value) && value >= AUTO_FIB_RATIO_MIN && value <= AUTO_FIB_RATIO_MAX) {
                    this.updateAutoFibZone(id, { [field]: value }, { renderLists: false });
                }
            }
        });
        this.fibZonesListEl?.addEventListener('change', (event) => {
            const field = event.target?.dataset?.fibZoneField;
            const id = event.target?.closest?.('[data-fib-zone-card]')?.dataset.fibZoneCard;

            if (!field || !id) {
                return;
            }

            if (field === 'enabled' || field === 'showLabel') {
                this.updateAutoFibZone(id, { [field]: !!event.target.checked }, { renderLists: false });
            } else if (field === 'from' || field === 'to') {
                const value = Number(event.target.value);

                if (event.target.value.trim() !== '' && Number.isFinite(value)) {
                    this.updateAutoFibZone(id, { [field]: value }, { renderLists: true });
                } else {
                    this.renderAutoFibZonesList();
                }
            } else if (field === 'label') {
                this.updateAutoFibZone(id, { label: event.target.value }, { renderLists: true });
            } else if (field === 'opacity') {
                const value = Number(event.target.value);

                if (event.target.value.trim() !== '' && Number.isFinite(value)) {
                    this.updateAutoFibZone(id, { opacity: value }, { renderLists: true });
                } else {
                    this.renderAutoFibZonesList();
                }
            }
        });

        this.fibAddLevelBtn?.addEventListener('click', () => this.addAutoFibLevel());
        this.fibAddZoneBtn?.addEventListener('click', () => this.addAutoFibZone());
        this.fibResetBtn?.addEventListener('click', () => this.resetAutoFibDefaults());

        this.fibTemplatesWrapEl?.addEventListener('click', (event) => {
            const deleteBtn = event.target.closest?.('[data-chart-fib-template-delete]');

            if (deleteBtn) {
                event.preventDefault();
                event.stopPropagation();
                this.deleteAutoFibTemplate(deleteBtn.dataset.chartFibTemplateDelete);

                return;
            }

            const chip = event.target.closest?.('[data-chart-fib-template]');

            if (chip) {
                this.applyAutoFibTemplateById(chip.dataset.chartFibTemplate);
            }
        });
        this.fibSaveTemplateBtn?.addEventListener('click', () => this.saveAutoFibTemplate());
        this.fibTemplateNameEl?.addEventListener('keydown', (event) => {
            if (event.key === 'Enter') {
                event.preventDefault();
                this.saveAutoFibTemplate();
            }
        });

        this.onAutoFibPopupClosed = (event) => {
            if (event.detail === AUTO_FIB_POPUP) {
                this.fibToggleBtn?.setAttribute('aria-expanded', 'false');
            }
        };
        window.addEventListener('popup-closed', this.onAutoFibPopupClosed);

        this.syncAutoFibPanel();
        this.refreshAutoFibonacci();
    }

    openAutoFibPopup() {
        const store = window.Alpine?.store?.('popup');

        if (!store) {
            return;
        }

        this.syncAutoFibPanel();
        this.refreshAutoFibonacci();
        this.setAutoFibMessage('');
        this.fibToggleBtn?.setAttribute('aria-expanded', 'true');
        store.open(AUTO_FIB_POPUP);
    }

    autoFibActive() {
        const hasDrawable = this.fibState.levels.some((level) => level.enabled !== false)
            || this.fibState.zones.some((zone) => zone.enabled !== false);

        return this.fibState.enabled === true && hasDrawable && this.fibModel?.valid === true;
    }

    commitAutoFibState(next, { renderLists = true } = {}) {
        this.fibState = normalizeAutoFibSettings(next);
        this.saveAutoFibSettings();

        if (renderLists) {
            this.renderAutoFibLevelsList();
            this.renderAutoFibZonesList();
            this.syncAutoFibAnchorInputs();
        }

        this.renderAutoFibTemplates();
        this.syncAutoFibChrome();
        this.refreshAutoFibonacci();
        this.loadAutoFibSourceCandles();
    }

    updateAutoFibState(patch, { renderLists = true, keepTemplate = false } = {}) {
        const next = normalizeAutoFibSettings(this.fibState);

        Object.assign(next, patch);

        if (!keepTemplate) {
            next.activeTemplateId = null;
        }

        this.commitAutoFibState(next, { renderLists });
    }

    updateAutoFibLevel(id, patch, { renderLists = true, keepTemplate = false } = {}) {
        const next = normalizeAutoFibSettings(this.fibState);
        const level = next.levels.find((entry) => entry.id === id);

        if (!level) {
            return;
        }

        if (Object.prototype.hasOwnProperty.call(patch, 'ratio')) {
            const numericRatio = Number(patch.ratio);
            const clamped = Math.min(AUTO_FIB_RATIO_MAX, Math.max(AUTO_FIB_RATIO_MIN, Number.isFinite(numericRatio) ? numericRatio : level.ratio));
            const oldAutoLabel = level.label === formatFibRatio(level.ratio);

            level.ratio = clamped;

            if (oldAutoLabel) {
                level.label = formatFibRatio(clamped);
            }
        }

        for (const [key, value] of Object.entries(patch)) {
            if (key !== 'ratio') {
                level[key] = value;
            }
        }

        if (!keepTemplate) {
            next.activeTemplateId = null;
        }

        this.commitAutoFibState(next, { renderLists });
    }

    updateAutoFibZone(id, patch, { renderLists = true, keepTemplate = false } = {}) {
        const next = normalizeAutoFibSettings(this.fibState);
        const zone = next.zones.find((entry) => entry.id === id);

        if (!zone) {
            return;
        }

        Object.assign(zone, patch);

        if (!keepTemplate) {
            next.activeTemplateId = null;
        }

        this.commitAutoFibState(next, { renderLists });
    }

    nextAutoFibLevelId() {
        const used = new Set(this.fibState.levels.map((level) => level.id));
        let n = 1;

        while (used.has(`fib-level-${n}`)) {
            n += 1;
        }

        return `fib-level-${n}`;
    }

    nextAutoFibZoneId() {
        const used = new Set(this.fibState.zones.map((zone) => zone.id));
        let n = 1;

        while (used.has(`fib-zone-${n}`)) {
            n += 1;
        }

        return `fib-zone-${n}`;
    }

    nextAutoFibTemplateId() {
        const used = new Set(this.fibCustomTemplates.map((template) => template.id));
        let id = `custom-${Date.now().toString(36)}`;
        let salt = 1;

        while (used.has(id)) {
            id = `custom-${Date.now().toString(36)}-${salt}`;
            salt += 1;
        }

        return id;
    }

    addAutoFibLevel() {
        if (this.fibState.levels.length >= AUTO_FIB_MAX_LEVELS) {
            return;
        }

        const usedRatios = new Set(this.fibState.levels.map((level) => level.ratio.toFixed(4)));
        const candidates = [0.65, 0.705, 0.79, 1.272, 1.618, 2.618, -0.236, -0.382, 0.886, 1.13, 1.414, 3.618];
        const ratio = candidates.find((candidate) => !usedRatios.has(candidate.toFixed(4))) ?? 0.5;
        const levels = this.fibState.levels;
        const color = AUTO_FIB_COLOR_PALETTE[levels.length % AUTO_FIB_COLOR_PALETTE.length];
        const level = {
            id: this.nextAutoFibLevelId(),
            ratio,
            label: formatFibRatio(ratio),
            enabled: true,
            color,
            width: 1,
            style: 0,
            showRatio: true,
            showPrice: true,
        };

        this.commitAutoFibState({
            ...normalizeAutoFibSettings(this.fibState),
            enabled: true,
            activeTemplateId: null,
            levels: [...levels, level],
        }, { renderLists: true });
    }

    removeAutoFibLevel(id) {
        const levels = this.fibState.levels.filter((level) => level.id !== id);

        this.commitAutoFibState({
            ...normalizeAutoFibSettings(this.fibState),
            activeTemplateId: null,
            levels,
        }, { renderLists: true });
    }

    addAutoFibZone() {
        if (this.fibState.zones.length >= AUTO_FIB_MAX_ZONES) {
            return;
        }

        const presets = [
            { from: 0.618, to: 0.786, label: 'Golden Zone', color: '#F59E0B', opacity: 18 },
            { from: 0.382, to: 0.618, label: 'Scalp Zone', color: '#10B981', opacity: 14 },
            { from: 0.618, to: 0.79, label: 'OTE Zone', color: '#8B5CF6', opacity: 17 },
            { from: 0.5, to: 0.786, label: 'Deep Zone', color: '#3B82F6', opacity: 15 },
        ];
        const preset = presets[this.fibState.zones.length % presets.length];
        const zone = {
            id: this.nextAutoFibZoneId(),
            ...preset,
            enabled: true,
            showLabel: true,
        };

        this.commitAutoFibState({
            ...normalizeAutoFibSettings(this.fibState),
            enabled: true,
            activeTemplateId: null,
            zones: [...this.fibState.zones, zone],
        }, { renderLists: true });
    }

    removeAutoFibZone(id) {
        const zones = this.fibState.zones.filter((zone) => zone.id !== id);

        this.commitAutoFibState({
            ...normalizeAutoFibSettings(this.fibState),
            activeTemplateId: null,
            zones,
        }, { renderLists: true });
    }

    applyAutoFibTemplateById(id) {
        const template = findAutoFibTemplate(id, this.fibCustomTemplates);

        if (!template) {
            return;
        }

        this.fibState = applyAutoFibTemplate(this.fibState, id, this.fibCustomTemplates);
        this.saveAutoFibSettings();
        this.syncAutoFibPanel();
        this.refreshAutoFibonacci();
        this.setAutoFibMessage(`Template "${template.name}" applied`, 'ok');
    }

    saveAutoFibTemplate() {
        const name = (this.fibTemplateNameEl?.value || '').trim().replace(/\s+/g, ' ').slice(0, 32);

        if (name === '') {
            this.setAutoFibMessage('Template ka naam likhein pehle', 'warn');
            this.fibTemplateNameEl?.focus();

            return;
        }

        const settings = extractAutoFibTemplateSettings(this.fibState);
        const existing = this.fibCustomTemplates.find((template) => template.name.toLowerCase() === name.toLowerCase());
        let id;
        let list;

        if (existing) {
            id = existing.id;
            list = this.fibCustomTemplates.map((template) => (template.id === id ? { ...template, name, settings } : template));
        } else {
            if (this.fibCustomTemplates.length >= AUTO_FIB_MAX_TEMPLATES) {
                this.setAutoFibMessage(`Max ${AUTO_FIB_MAX_TEMPLATES} saved templates — pehle koi delete karein`, 'warn');

                return;
            }

            id = this.nextAutoFibTemplateId();
            list = [...this.fibCustomTemplates, { id, name, settings }];
        }

        this.fibCustomTemplates = normalizeCustomFibTemplates(list);
        this.fibState = normalizeAutoFibSettings({ ...this.fibState, activeTemplateId: id });
        this.saveAutoFibSettings();
        this.syncAutoFibPanel();
        this.refreshAutoFibonacci();

        if (this.fibTemplateNameEl) {
            this.fibTemplateNameEl.value = '';
        }

        this.setAutoFibMessage(existing ? `Template "${name}" updated` : `Template "${name}" saved — chip par one click me apply`, 'ok');
    }

    deleteAutoFibTemplate(id) {
        const template = this.fibCustomTemplates.find((entry) => entry.id === id);

        if (!template) {
            return;
        }

        this.fibCustomTemplates = this.fibCustomTemplates.filter((entry) => entry.id !== id);

        if (this.fibState.activeTemplateId === id) {
            this.fibState = normalizeAutoFibSettings({ ...this.fibState, activeTemplateId: null });
        }

        this.saveAutoFibSettings();
        this.syncAutoFibPanel();
        this.refreshAutoFibonacci();
        this.setAutoFibMessage(`Template "${template.name}" deleted`, 'ok');
    }

    resetAutoFibDefaults() {
        this.fibState = normalizeAutoFibSettings(null);
        this.saveAutoFibSettings();
        this.syncAutoFibPanel();
        this.refreshAutoFibonacci();
        this.setAutoFibMessage('Defaults restored: Classic Fib · latest closed 1 candle', 'ok');
    }

    setAutoFibMessage(text = '', tone = 'ok') {
        if (!this.fibTemplateMessageEl) {
            return;
        }

        this.fibTemplateMessageEl.textContent = text;
        this.fibTemplateMessageEl.dataset.tone = tone;
        this.fibTemplateMessageEl.hidden = text === '';
    }

    autoFibTemplateChipHtml(template, isCustom) {
        const active = this.fibState.activeTemplateId === template.id;
        const id = this.escapeAutoFibHtml(template.id);
        const name = this.escapeAutoFibHtml(template.name);
        const title = this.escapeAutoFibHtml(template.description || (isCustom ? 'Saved template' : 'Built-in template'));

        return `<span class="chart-fib-chip-wrap${isCustom ? ' is-custom' : ''}">
            <button type="button" class="chart-fib-chip${active ? ' is-active' : ''}" data-chart-fib-template="${id}" aria-pressed="${active ? 'true' : 'false'}" title="${title}">${isCustom ? '<span class="chart-fib-chip-star">★</span>' : ''}${name}</button>
            ${isCustom ? `<button type="button" class="chart-fib-chip-delete" data-chart-fib-template-delete="${id}" aria-label="Delete template ${name}" title="Delete saved template">×</button>` : ''}
        </span>`;
    }

    renderAutoFibTemplates() {
        if (!this.fibTemplatesWrapEl) {
            return;
        }

        this.fibTemplatesWrapEl.innerHTML = [
            ...AUTO_FIB_BUILTIN_TEMPLATES.map((template) => this.autoFibTemplateChipHtml(template, false)),
            ...this.fibCustomTemplates.map((template) => this.autoFibTemplateChipHtml(template, true)),
        ].join('');
    }

    autoFibLevelRowHtml(level, index) {
        const label = this.escapeAutoFibHtml(level.label);
        const ratioText = formatFibRatio(level.ratio);
        const color = this.escapeAutoFibHtml(level.color.toLowerCase());

        return `<div class="chart-fib-row" data-fib-level-card="${this.escapeAutoFibHtml(level.id)}">
            <div class="chart-fib-row-main">
                <input type="checkbox" class="chart-fib-switch" data-fib-level-field="enabled" aria-label="Show Fibonacci level ${ratioText}"${level.enabled !== false ? ' checked' : ''} />
                <input type="color" class="chart-fib-color" data-fib-level-field="color" value="${color}" aria-label="Fibonacci level ${ratioText} color" />
                <input type="number" class="chart-fib-number chart-fib-ratio" data-fib-level-field="ratio" min="${AUTO_FIB_RATIO_MIN}" max="${AUTO_FIB_RATIO_MAX}" step="0.001" value="${ratioText}" inputmode="decimal" aria-label="Fibonacci level ${index + 1} ratio" />
                <input type="text" class="chart-fib-text" data-fib-level-field="label" value="${label}" maxlength="24" placeholder="Label" aria-label="Fibonacci level ${index + 1} label" />
                <button type="button" class="chart-fib-remove" data-fib-level-remove aria-label="Remove Fibonacci level ${ratioText}" title="Remove level">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg>
                </button>
            </div>
            <div class="chart-fib-row-sub">
                <label class="chart-fib-inline-field">
                    <span>Style</span>
                    <select class="chart-fib-select" data-fib-level-field="style" aria-label="Fibonacci level ${ratioText} line style">${this.autoFibOptionsHtml(AUTO_FIB_LINE_STYLES, level.style)}</select>
                </label>
                <label class="chart-fib-inline-field">
                    <span>Width</span>
                    <select class="chart-fib-select" data-fib-level-field="width" aria-label="Fibonacci level ${ratioText} line width">${this.autoFibOptionsHtml(AUTO_FIB_LINE_WIDTHS, level.width)}</select>
                </label>
                <label class="chart-fib-check">
                    <input type="checkbox" data-fib-level-field="showRatio"${level.showRatio !== false ? ' checked' : ''} />
                    <span>Ratio</span>
                </label>
                <label class="chart-fib-check">
                    <input type="checkbox" data-fib-level-field="showPrice"${level.showPrice !== false ? ' checked' : ''} />
                    <span>Price</span>
                </label>
            </div>
        </div>`;
    }

    renderAutoFibLevelsList() {
        if (!this.fibLevelsListEl) {
            return;
        }

        const levels = this.fibState.levels;

        this.fibLevelsListEl.innerHTML = levels.map((level, index) => this.autoFibLevelRowHtml(level, index)).join('');
        this.fibLevelsListEl.hidden = levels.length === 0;

        if (this.fibLevelsEmptyEl) {
            this.fibLevelsEmptyEl.hidden = levels.length > 0;
        }

        if (this.fibAddLevelBtn) {
            const atLimit = levels.length >= AUTO_FIB_MAX_LEVELS;

            this.fibAddLevelBtn.disabled = atLimit;
            this.fibAddLevelBtn.title = atLimit ? `Maximum ${AUTO_FIB_MAX_LEVELS} levels` : 'Add custom Fibonacci level';
        }
    }

    autoFibZoneRowHtml(zone, index) {
        const label = this.escapeAutoFibHtml(zone.label);
        const color = this.escapeAutoFibHtml(zone.color.toLowerCase());
        const title = zone.label ? this.escapeAutoFibHtml(zone.label) : `Zone ${index + 1}`;

        return `<div class="chart-fib-row chart-fib-zone-row" data-fib-zone-card="${this.escapeAutoFibHtml(zone.id)}">
            <div class="chart-fib-row-main">
                <input type="checkbox" class="chart-fib-switch" data-fib-zone-field="enabled" aria-label="Show ${title}"${zone.enabled !== false ? ' checked' : ''} />
                <input type="color" class="chart-fib-color" data-fib-zone-field="color" value="${color}" aria-label="${title} color" />
                <input type="number" class="chart-fib-number chart-fib-zone-ratio" data-fib-zone-field="from" min="${AUTO_FIB_RATIO_MIN}" max="${AUTO_FIB_RATIO_MAX}" step="0.001" value="${formatFibRatio(zone.from)}" inputmode="decimal" aria-label="${title} from ratio" />
                <span class="chart-fib-dash">–</span>
                <input type="number" class="chart-fib-number chart-fib-zone-ratio" data-fib-zone-field="to" min="${AUTO_FIB_RATIO_MIN}" max="${AUTO_FIB_RATIO_MAX}" step="0.001" value="${formatFibRatio(zone.to)}" inputmode="decimal" aria-label="${title} to ratio" />
                <button type="button" class="chart-fib-remove" data-fib-zone-remove aria-label="Remove ${title}" title="Remove zone">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg>
                </button>
            </div>
            <div class="chart-fib-row-sub chart-fib-row-sub--zone">
                <input type="text" class="chart-fib-text chart-fib-zone-label" data-fib-zone-field="label" value="${label}" maxlength="24" placeholder="Zone label" aria-label="Zone ${index + 1} label" />
                <label class="chart-fib-inline-field chart-fib-opacity-field">
                    <span>Fill</span>
                    <input type="number" class="chart-fib-number chart-fib-opacity" data-fib-zone-field="opacity" min="4" max="60" step="1" value="${Math.round(zone.opacity)}" inputmode="numeric" aria-label="Zone ${index + 1} fill percent" />
                    <span class="chart-fib-percent">%</span>
                </label>
                <label class="chart-fib-check">
                    <input type="checkbox" data-fib-zone-field="showLabel"${zone.showLabel !== false ? ' checked' : ''} />
                    <span>Label</span>
                </label>
            </div>
        </div>`;
    }

    renderAutoFibZonesList() {
        if (!this.fibZonesListEl) {
            return;
        }

        const zones = this.fibState.zones;

        this.fibZonesListEl.innerHTML = zones.map((zone, index) => this.autoFibZoneRowHtml(zone, index)).join('');
        this.fibZonesListEl.hidden = zones.length === 0;

        if (this.fibZonesEmptyEl) {
            this.fibZonesEmptyEl.hidden = zones.length > 0;
        }

        if (this.fibAddZoneBtn) {
            const atLimit = zones.length >= AUTO_FIB_MAX_ZONES;

            this.fibAddZoneBtn.disabled = atLimit;
            this.fibAddZoneBtn.title = atLimit ? `Maximum ${AUTO_FIB_MAX_ZONES} zones` : 'Add custom zone';
        }
    }

    autoFibAllowedSourceTimeframes() {
        if (this.candleType !== 'time') {
            return [];
        }

        const chartSeconds = timeframeTokenSeconds(this.timeframe);
        const tokens = new Set();
        const add = (token) => {
            if (typeof token !== 'string') {
                return;
            }

            const seconds = timeframeTokenSeconds(token);

            if (seconds > 0 && seconds >= chartSeconds) {
                tokens.add(token);
            }
        };

        if (Array.isArray(this.config.timeframes)) {
            this.config.timeframes.forEach(add);
        }

        if (Array.isArray(this.timeframePicker?.saved)) {
            this.timeframePicker.saved.forEach(add);
        }

        if (chartSeconds > 0) {
            tokens.add(this.timeframe);
        }

        return Array.from(tokens).sort((a, b) => timeframeTokenSeconds(a) - timeframeTokenSeconds(b));
    }

    autoFibSourceOption() {
        const raw = this.fibState.sourceTimeframe || 'chart';

        if (raw === 'chart' || raw === this.timeframe) {
            return 'chart';
        }

        return this.autoFibAllowedSourceTimeframes().includes(raw) ? raw : 'chart';
    }

    autoFibSourceToken() {
        const option = this.autoFibSourceOption();

        return option === 'chart' ? this.timeframe : option;
    }

    autoFibUsesChartTimeframe() {
        const token = this.autoFibSourceToken();

        return this.candleType !== 'time' || !timeframeTokenSeconds(token) || token === this.timeframe;
    }

    autoFibSourceKey(token) {
        return `${this.instrument}|${token}`;
    }

    autoFibSourceShortLabel() {
        return this.autoFibSourceOption() === 'chart' ? `Chart ${this.timeframe}` : this.autoFibSourceToken();
    }

    syncAutoFibSourceTimeframeOptions() {
        if (!this.fibSourceTimeframeEl) {
            return;
        }

        const selected = this.autoFibSourceOption();
        const chartLabel = `Chart (${formatTimeframeLabel(this.timeframe) || this.timeframe})`;
        const allowed = this.autoFibAllowedSourceTimeframes().filter((token) => token !== this.timeframe);
        const options = [
            `<option value="chart">${this.escapeAutoFibHtml(chartLabel)}</option>`,
            ...allowed.map((token) => `<option value="${this.escapeAutoFibHtml(token)}">${this.escapeAutoFibHtml(formatTimeframeLabel(token))} (${this.escapeAutoFibHtml(token)})</option>`),
        ];

        this.fibSourceTimeframeEl.innerHTML = options.join('');
        this.fibSourceTimeframeEl.value = selected;
    }

    syncAutoFibAnchorInputs() {
        const state = this.fibState;

        if (this.fibEnabledEl) {
            this.fibEnabledEl.checked = state.enabled === true;
        }

        if (this.fibLookbackEl && document.activeElement !== this.fibLookbackEl) {
            this.fibLookbackEl.value = String(state.lookback);
        }

        for (const chip of this.fibLookbackChips) {
            const active = Number(chip.dataset.chartFibLookbackChip) === state.lookback;

            chip.classList.toggle('is-active', active);
            chip.setAttribute('aria-pressed', active ? 'true' : 'false');
        }

        this.syncAutoFibSourceTimeframeOptions();

        if (this.fibAnchorModeEl) {
            this.fibAnchorModeEl.value = state.anchorMode;
        }

        if (this.fibPairWrapEl) {
            this.fibPairWrapEl.hidden = state.anchorMode !== 'manual';
        }

        if (this.fibFromFieldEl) {
            this.fibFromFieldEl.value = state.fromField;
        }

        if (this.fibToFieldEl) {
            this.fibToFieldEl.value = state.toField;
        }

        if (this.fibExtendModeEl) {
            this.fibExtendModeEl.value = state.extendMode;
        }

        if (this.fibExtendBarsEl && document.activeElement !== this.fibExtendBarsEl) {
            this.fibExtendBarsEl.value = String(state.extendBars);
        }

        if (this.fibExtendBarsWrapEl) {
            this.fibExtendBarsWrapEl.hidden = state.extendMode !== 'custom';
        }

        if (this.fibLabelSideEl) {
            this.fibLabelSideEl.value = state.labelSide;
        }

        if (this.fibSwingLineEl) {
            this.fibSwingLineEl.checked = state.showSwingLine !== false;
        }

        if (this.fibSwingMarkersEl) {
            this.fibSwingMarkersEl.checked = state.showSwingMarkers !== false;
        }

        if (this.fibShowLabelsEl) {
            this.fibShowLabelsEl.checked = state.showLabels !== false;
        }

        if (this.fibShowRatiosEl) {
            this.fibShowRatiosEl.checked = state.showRatioLabels !== false;
            this.fibShowRatiosEl.disabled = state.showLabels === false;
        }

        if (this.fibShowPricesEl) {
            this.fibShowPricesEl.checked = state.showPriceLabels !== false;
            this.fibShowPricesEl.disabled = state.showLabels === false;
        }
    }

    autoFibSourceRefreshing() {
        const key = this.autoFibSourceKey(this.autoFibSourceToken());

        return this.fibSourceRequestKey === key && this.fibSourceLoading;
    }

    nextAutoFibSourceRefreshAt(token) {
        const seconds = timeframeTokenSeconds(token);

        if (!(seconds > 0)) {
            return null;
        }

        const bucketMs = seconds * 1000;
        const now = this.nowMs();

        return (Math.floor(now / bucketMs) + 1) * bucketMs + 2000;
    }

    handleAutoFibSourceContextChanged() {
        this.fibSourceAbort?.abort();
        this.fibSourceAbort = null;
        this.fibSourceSeq += 1;
        this.fibSourceLoading = false;
        this.fibSourceRequestKey = null;
        this.fibSourceRequestLimit = 0;
        this.fibSourceError = null;
        this.fibSourceErrorKey = null;
        this.fibSourceLoadedKey = null;
        this.fibSourceLoadedLookback = 0;
        this.fibSourceExhausted = false;
        this.fibSourceCandles = [];
        this.fibSourceNextRefreshAt = null;
        this.syncAutoFibSourceTimeframeOptions();
        this.refreshAutoFibonacci();
        this.loadAutoFibSourceCandles({ force: true });
    }

    async loadAutoFibSourceCandles({ force = false } = {}) {
        const option = this.autoFibSourceOption();
        const token = this.autoFibSourceToken();
        const usesChart = option === 'chart' || this.autoFibUsesChartTimeframe();

        if (usesChart) {
            this.fibSourceAbort?.abort();
            this.fibSourceAbort = null;
            this.fibSourceSeq += 1;
            this.fibSourceLoading = false;
            this.fibSourceRequestKey = null;
            this.fibSourceRequestLimit = 0;
            this.fibSourceError = null;
            this.fibSourceErrorKey = null;
            this.fibSourceLoadedKey = null;
            this.fibSourceLoadedLookback = 0;
            this.fibSourceExhausted = false;
            this.fibSourceCandles = [];
            this.fibSourceNextRefreshAt = null;

            if (this.fibSourceMeta?.usesChart !== true || this.fibSourceMeta?.token !== token) {
                this.refreshAutoFibonacci();
            }

            return;
        }

        const key = this.autoFibSourceKey(token);
        const lookback = this.fibState.lookback;
        const needed = Math.min(1500, Math.max(60, lookback + 15));
        const loadedEnough = this.fibSourceLoadedKey === key
            && (this.fibSourceCandles.length >= Math.min(needed, lookback + 2)
                || (this.fibSourceExhausted && this.fibSourceLoadedLookback >= lookback + 2));

        if (!force && loadedEnough) {
            return;
        }

        if (!force && this.fibSourceRequestKey === key && this.fibSourceLoading && this.fibSourceRequestLimit >= needed) {
            return;
        }

        this.fibSourceAbort?.abort();
        const abort = new AbortController();
        this.fibSourceAbort = abort;
        const seq = ++this.fibSourceSeq;
        this.fibSourceRequestKey = key;
        this.fibSourceRequestLimit = needed;
        this.fibSourceLoading = true;
        this.fibSourceError = null;
        this.fibSourceErrorKey = null;

        if (this.fibSourceLoadedKey !== key) {
            this.fibSourceCandles = [];
            this.fibSourceLoadedKey = null;
            this.fibSourceLoadedLookback = 0;
            this.fibSourceExhausted = false;
        }

        this.refreshAutoFibonacci();

        try {
            let payload;

            if (this.replayState.active) {
                const asOf = this.replayState.mode === 'time' && Number.isFinite(Number(this.replayState.cursor))
                    ? Number(this.replayState.cursor)
                    : null;

                if (asOf === null) {
                    throw new Error('Replay cursor available nahi hai');
                }

                payload = await fetchReplay(this.replayUrl, {
                    instrument: this.instrument,
                    timeframe: token,
                    limit: needed,
                    asOf,
                    before: null,
                    candleType: 'time',
                    candleSize: null,
                }, abort.signal);
            } else {
                payload = await fetchCandles(this.dataUrl, {
                    instrument: this.instrument,
                    timeframe: token,
                    limit: needed,
                    candleType: 'time',
                    candleSize: null,
                }, abort.signal);
            }

            if (seq !== this.fibSourceSeq || this.destroyed) {
                return;
            }

            this.fibSourceCandles = (payload.candles || []).map((candle) => ({ ...candle }));
            this.fibSourceLoadedKey = key;
            this.fibSourceLoadedLookback = needed;
            this.fibSourceExhausted = this.fibSourceCandles.length < needed;
            this.fibSourceRequestKey = null;
            this.fibSourceRequestLimit = 0;
            this.fibSourceLoading = false;
            this.fibSourceError = null;
            this.fibSourceErrorKey = null;
            this.fibSourceNextRefreshAt = this.nextAutoFibSourceRefreshAt(token);
            this.refreshAutoFibonacci();
        } catch (error) {
            if (error.name === 'AbortError' || seq !== this.fibSourceSeq || this.destroyed) {
                return;
            }

            this.fibSourceRequestKey = null;
            this.fibSourceRequestLimit = 0;
            this.fibSourceLoading = false;
            this.fibSourceError = error.message || 'request failed';
            this.fibSourceErrorKey = key;
            this.refreshAutoFibonacci();
        }
    }

    maybeRefreshAutoFibLiveSource() {
        if (this.replayState.active || this.autoFibSourceOption() === 'chart' || this.autoFibUsesChartTimeframe()) {
            return;
        }

        const token = this.autoFibSourceToken();
        const seconds = timeframeTokenSeconds(token);

        if (!(seconds > 0)) {
            return;
        }

        if (this.fibSourceNextRefreshAt === null) {
            this.fibSourceNextRefreshAt = this.nextAutoFibSourceRefreshAt(token);

            return;
        }

        if (this.nowMs() >= this.fibSourceNextRefreshAt) {
            this.fibSourceNextRefreshAt = this.nextAutoFibSourceRefreshAt(token);

            if (!this.autoFibSourceRefreshing()) {
                this.loadAutoFibSourceCandles({ force: true });
            }
        }
    }

    maybeRefreshAutoFibSourceForReplay() {
        if (!this.replayState.active || this.autoFibSourceOption() === 'chart' || this.autoFibUsesChartTimeframe()) {
            return;
        }

        const token = this.autoFibSourceToken();
        const seconds = timeframeTokenSeconds(token);
        const cursor = this.replayState.mode === 'time' && Number.isFinite(Number(this.replayState.cursor))
            ? Number(this.replayState.cursor)
            : null;

        if (!(seconds > 0) || cursor === null) {
            return;
        }

        const key = this.autoFibSourceKey(token);

        if (this.fibSourceLoadedKey !== key) {
            if (!this.autoFibSourceRefreshing()) {
                this.loadAutoFibSourceCandles({ force: true });
            }

            return;
        }

        const last = this.fibSourceCandles[this.fibSourceCandles.length - 1];

        if ((!last || cursor >= Number(last.time) + seconds) && !this.autoFibSourceRefreshing()) {
            this.loadAutoFibSourceCandles({ force: true });
        }
    }

    syncAutoFibSummary() {
        const state = this.fibState;
        const lookback = state.lookback;
        const sourceShort = this.autoFibSourceShortLabel();
        const precision = Math.max(0, Math.min(10, Number(this.digits) || 3));

        if (this.fibSummaryEl) {
            if (state.enabled !== true) {
                this.fibSummaryEl.textContent = `Auto Fibonacci hidden · ${sourceShort} · latest closed ${lookback} candle${lookback === 1 ? '' : 's'}`;
            } else if (this.fibSourceMeta?.loading) {
                this.fibSummaryEl.textContent = `Source ${formatTimeframeLabel(this.fibSourceMeta.token)} candles load ho rahe hain…`;
            } else if (this.fibSourceMeta?.error) {
                this.fibSummaryEl.textContent = `Source ${formatTimeframeLabel(this.fibSourceMeta.token)} load fail — ${this.fibSourceMeta.error}`;
            } else {
                const summary = summarizeAutoFibonacci(this.fibModel, this.digits);

                this.fibSummaryEl.textContent = summary.valid
                    ? `${summary.label} · ${sourceShort}`
                    : summary.label;
            }
        }

        if (this.fibOhlcEl) {
            const model = this.fibModel;
            const hasOhlc = model && model.actualLookback > 0 && [model.open, model.high, model.low, model.close].every((value) => Number.isFinite(value));

            if (state.enabled !== true) {
                this.fibOhlcEl.textContent = 'Combined OHLC — switch on karte hi yahan dikhega';
            } else if (this.fibSourceMeta?.loading && !this.fibSourceMeta?.loaded) {
                this.fibOhlcEl.textContent = `Source ${formatTimeframeLabel(this.fibSourceMeta.token)} candles load ho rahe hain…`;
            } else if (this.fibSourceMeta?.error && !this.fibSourceMeta?.loaded) {
                this.fibOhlcEl.textContent = `Source ${formatTimeframeLabel(this.fibSourceMeta.token)} load fail — ${this.fibSourceMeta.error}`;
            } else if (hasOhlc) {
                this.fibOhlcEl.textContent = `Combined OHLC (${model.actualLookback} × ${sourceShort}): O ${model.open.toFixed(precision)} · H ${model.high.toFixed(precision)} · L ${model.low.toFixed(precision)} · C ${model.close.toFixed(precision)}`;
            } else {
                this.fibOhlcEl.textContent = 'Combined OHLC — closed candles ka wait';
            }
        }
    }

    syncAutoFibChrome() {
        const active = this.autoFibActive();

        this.fibActiveCache = active;
        this.fibToggleBtn?.classList.toggle('is-active', active);
        this.fibToggleBtn?.setAttribute('aria-pressed', active ? 'true' : 'false');
        this.syncAutoFibSummary();
        this.syncMobileIndicatorsSheet();
    }

    syncAutoFibPanel() {
        this.syncAutoFibAnchorInputs();
        this.renderAutoFibLevelsList();
        this.renderAutoFibZonesList();
        this.renderAutoFibTemplates();
        this.syncAutoFibChrome();
    }

    refreshAutoFibonacci() {
        const sourceOption = this.autoFibSourceOption();
        const sourceToken = this.autoFibSourceToken();
        const usesChart = sourceOption === 'chart' || this.autoFibUsesChartTimeframe();
        const key = this.autoFibSourceKey(sourceToken);
        const loaded = usesChart || this.fibSourceLoadedKey === key;
        const loading = !usesChart && !loaded && this.fibSourceRequestKey === key && this.fibSourceLoading;
        const error = !usesChart && !loaded && this.fibSourceErrorKey === key ? this.fibSourceError : null;
        const sourceCandles = usesChart ? this.candles : (loaded ? this.fibSourceCandles : []);

        this.fibSourceMeta = {
            option: sourceOption,
            token: sourceToken,
            key,
            usesChart,
            loaded,
            loading,
            error,
        };
        this.fibModel = computeAutoFibonacci(loaded ? sourceCandles : [], this.fibState);

        const active = this.autoFibActive();

        this.fibToggleBtn?.classList.toggle('is-active', active);
        this.fibToggleBtn?.setAttribute('aria-pressed', active ? 'true' : 'false');
        this.syncAutoFibSummary();
        this.engine?.setAutoFibonacci(this.fibModel, this.fibState);

        if (active !== this.fibActiveCache) {
            this.fibActiveCache = active;
            this.syncMobileIndicatorsSheet();
        }
    }

    bindDrawingToolbar() {
        if (!this.engine) {
            return;
        }

        this.toolButtons.forEach((button) => {
            button.addEventListener('click', () => this.engine.setTool(button.dataset.chartTool));
        });
        this.undoBtn?.addEventListener('click', () => this.engine.undo());
        this.redoBtn?.addEventListener('click', () => this.engine.redo());
        this.deleteBtn?.addEventListener('click', () => this.engine.deleteAll());
        this.propsBtn?.addEventListener('click', () => this.openDrawingProperties());
        this.quickEditPropsBtn?.addEventListener('click', () => this.openDrawingProperties());
        this.quickEditVisibilityBtn?.addEventListener('click', () => this.engine?.toggleSelectedVisibility());
        this.quickEditLockBtn?.addEventListener('click', () => this.engine?.toggleSelectedLock());
        this.quickEditDuplicateBtn?.addEventListener('click', () => this.engine?.duplicateSelected());
        this.quickEditDeleteBtn?.addEventListener('click', () => this.engine?.deleteSelected());
        this.scopeBtn?.addEventListener('click', () => this.engine.toggleScope());
        this.drawToggleBtn?.addEventListener('click', () => this.toggleDrawDock());
        this.onDrawDockViewportChange = (event) => this.handleDrawDockViewportChange(event.matches);
        this.drawDockCompactQuery?.addEventListener?.('change', this.onDrawDockViewportChange);
        this.drawDockScrollEl?.addEventListener('scroll', () => this.updateDrawDockScrollHint(), { passive: true });
        this.drawingsToggleBtn?.addEventListener('click', () => this.toggleDrawingsPopup());

        this.onDrawingsListClick = (event) => {
            const visibilityBtn = event.target.closest?.('[data-chart-drawing-visibility]');

            if (visibilityBtn) {
                event.preventDefault();
                event.stopPropagation();
                this.engine?.toggleDrawingVisibility(Number(visibilityBtn.dataset.chartDrawingVisibility));
                this.syncDrawingsList();

                return;
            }

            const lockBtn = event.target.closest?.('[data-chart-drawing-lock]');

            if (lockBtn) {
                event.preventDefault();
                event.stopPropagation();
                this.engine?.toggleDrawingLock(Number(lockBtn.dataset.chartDrawingLock));
                this.syncDrawingsList();

                return;
            }

            const deleteBtn = event.target.closest?.('[data-chart-drawing-delete]');

            if (deleteBtn) {
                event.preventDefault();
                event.stopPropagation();
                this.deleteDrawingFromList(Number(deleteBtn.dataset.chartDrawingDelete));

                return;
            }

            const selectBtn = event.target.closest?.('[data-chart-drawing-select]');

            if (selectBtn) {
                this.selectDrawingFromList(Number(selectBtn.dataset.chartDrawingSelect));
            }
        };
        this.drawingsListEl?.addEventListener('click', this.onDrawingsListClick);

        this.drawingsToggleAllBtn?.addEventListener('click', () => {
            this.engine?.toggleAllDrawingsVisibility();
            this.syncDrawingsList();
        });

        this.drawingsLockAllBtn?.addEventListener('click', () => {
            this.engine?.toggleAllDrawingsLock();
            this.syncDrawingsList();
        });

        this.drawingsDeleteAllBtn?.addEventListener('click', () => {
            this.engine?.deleteAll();
            this.syncDrawingsList();
        });

        this.onDrawingsPopupClosed = (event) => {
            if (event.detail === DRAWINGS_POPUP) {
                this.syncDrawingsTrigger();
            }
        };
        window.addEventListener('popup-closed', this.onDrawingsPopupClosed);

        if (typeof ResizeObserver !== 'undefined' && this.drawDockScrollEl) {
            this.dockResizeObserver = new ResizeObserver(() => this.updateDrawDockScrollHint());
            this.dockResizeObserver.observe(this.drawDockScrollEl);
        }

        this.applyDrawDock();
        this.syncDrawingToolbar(this.engine.getToolbarState());
    }

    updateDrawDockScrollHint() {
        const el = this.drawDockScrollEl;
        const hint = this.drawDockHintEl;

        if (!el || !hint) {
            return;
        }

        const max = el.scrollHeight - el.clientHeight;
        const scrollable = this.drawDockOpen && max > 1;

        hint.hidden = !scrollable;

        if (scrollable) {
            hint.classList.toggle('is-flipped', el.scrollTop >= max - 1);
        }
    }

    handleDrawDockViewportChange(compact) {
        this.drawDockCompact = !!compact;

        if (this.drawDockCompact) {
            try {
                this.drawDockOpen = window.localStorage.getItem(DRAW_DOCK_STORAGE_KEY) === '1';
            } catch (error) {
                this.drawDockOpen = false;
            }
        } else {
            this.drawDockOpen = true;
        }

        this.applyDrawDock();
        window.requestAnimationFrame(() => {
            this.updateDrawDockScrollHint();
            this.clampFavoritesPosition();
        });
    }

    toggleDrawDock() {
        if (!this.drawDockCompact) {
            this.drawDockOpen = true;
            this.applyDrawDock();

            return;
        }

        this.drawDockOpen = !this.drawDockOpen;
        this.applyDrawDock();

        if (!this.drawDockOpen && !this.favorites.enabled) {
            this.engine?.setTool?.('cursor');
        }

        window.requestAnimationFrame(() => this.clampFavoritesPosition());

        try {
            window.localStorage.setItem(DRAW_DOCK_STORAGE_KEY, this.drawDockOpen ? '1' : '0');
        } catch (error) {
            // Storage unavailable — toggle still works for this session.
        }
    }

    applyDrawDock() {
        const open = this.drawDockOpen;

        document.documentElement.toggleAttribute('data-draw-dock-collapsed', !open);
        this.root.classList.toggle('is-draw-dock-open', open);
        this.drawDockEl?.classList.toggle('is-collapsed', !open);
        this.drawDockScrollEl?.classList.toggle('hidden', !open);
        this.drawDockCollapseIcon?.classList.toggle('hidden', !open);
        this.drawDockCollapseIcon?.classList.toggle('flex', open);
        this.drawDockExpandIcon?.classList.toggle('hidden', open);
        this.drawDockExpandIcon?.classList.toggle('flex', !open);

        if (this.drawToggleBtn) {
            const label = open ? 'Hide drawing tools' : 'Show drawing tools';

            this.drawToggleBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
            this.drawToggleBtn.setAttribute('aria-label', label);
            this.drawToggleBtn.title = label;
        }

        this.updateDrawDockScrollHint();
    }

    syncDrawingToolbar(state) {
        this.toolButtons.forEach((button) => {
            const active = button.dataset.chartTool === state.tool;

            button.classList.toggle('is-active', active);
            button.setAttribute('aria-pressed', active ? 'true' : 'false');
        });

        this.favoriteButtons.forEach((button) => {
            const active = button.dataset.chartFavTool === state.tool;

            button.classList.toggle('is-active', active);
            button.setAttribute('aria-pressed', active ? 'true' : 'false');
        });

        if (this.undoBtn) {
            this.undoBtn.disabled = !state.canUndo;
        }

        if (this.redoBtn) {
            this.redoBtn.disabled = !state.canRedo;
        }

        if (this.deleteBtn) {
            const count = state.count || 0;

            this.deleteBtn.disabled = !state.canClear;
            this.deleteBtn.title = count > 0 ? `Remove all drawings (${count}) — Ctrl+Z to undo` : 'No drawings to remove';
            this.deleteBtn.setAttribute('aria-label', count > 0 ? `Remove all drawings (${count})` : 'Remove all drawings');
        }

        if (this.propsBtn) {
            const locked = state.hasSelection === true && state.selectedLocked === true;
            this.propsBtn.disabled = !state.hasSelection || locked;
            this.propsBtn.title = locked ? 'Unlock drawing to edit its properties' : state.hasSelection ? 'Drawing properties' : 'Select a drawing to edit its properties';
        }

        if (this.quickEditLockBtn) {
            const locked = state.hasSelection === true && state.selectedLocked === true;
            this.quickEditLockBtn.disabled = !state.hasSelection;
            this.quickEditLockBtn.classList.toggle('is-locked', locked);
            this.quickEditLockBtn.setAttribute('aria-pressed', locked ? 'true' : 'false');
            const lockLabel = locked ? 'Unlock drawing position' : 'Lock drawing position';
            this.quickEditLockBtn.title = state.hasSelection ? lockLabel : 'Select a drawing to lock its position';
            this.quickEditLockBtn.setAttribute('aria-label', lockLabel);
        }

        if (this.quickEditPropsBtn) {
            const locked = state.hasSelection === true && state.selectedLocked === true;
            this.quickEditPropsBtn.disabled = !state.hasSelection || locked;
            this.quickEditPropsBtn.title = locked ? 'Unlock drawing to edit settings' : 'Edit drawing settings';
        }

        if (this.quickEditVisibilityBtn) {
            const hidden = state.hasSelection === true && state.selectedHidden === true;
            const visibilityLabel = hidden ? 'Show drawing' : 'Hide drawing';
            this.quickEditVisibilityBtn.disabled = !state.hasSelection;
            this.quickEditVisibilityBtn.classList.toggle('is-hidden-state', hidden);
            this.quickEditVisibilityBtn.setAttribute('aria-pressed', hidden ? 'true' : 'false');
            this.quickEditVisibilityBtn.innerHTML = hidden ? ICON_EYE_OFF : ICON_EYE;
            this.quickEditVisibilityBtn.title = state.hasSelection ? visibilityLabel : 'Select a drawing to hide or show it';
            this.quickEditVisibilityBtn.setAttribute('aria-label', state.hasSelection ? visibilityLabel : 'Hide or show drawing');
        }

        if (this.quickEditDuplicateBtn) {
            this.quickEditDuplicateBtn.disabled = !state.hasSelection;
            this.quickEditDuplicateBtn.title = state.hasSelection ? 'Duplicate drawing (copy is unlocked)' : 'Select a drawing to duplicate';
        }

        if (this.quickEditDeleteBtn) {
            const locked = state.hasSelection === true && state.selectedLocked === true;
            this.quickEditDeleteBtn.disabled = !state.hasSelection || locked;
            this.quickEditDeleteBtn.title = locked ? 'Unlock drawing to delete' : 'Delete drawing';
        }

        if (this.propsOpen) {
            if (state.hasSelection) {
                this.syncPropsPanel();
            } else {
                this.closeDrawingProperties();
            }
        }

        if (this.scopeBtn) {
            this.scopeBtn.disabled = !state.hasSelection;
            this.scopeBtn.classList.toggle('is-active', state.selectedScope === 'timeframe');
            this.scopeBtn.title = !state.hasSelection
                ? 'Select a drawing to change its timeframe scope'
                : state.selectedScope === 'timeframe'
                  ? `Visible only on ${state.selectedTimeframe} — click to show on all timeframes`
                  : 'Visible on all timeframes — click to limit it to the current timeframe';

            if (this.scopeLabel) {
                this.scopeLabel.textContent = state.selectedScope === 'timeframe' ? (state.selectedTimeframe || 'TF') : 'ALL';
            }
        }

        if (this.drawHintEl) {
            if (state.hint) {
                this.drawHintEl.textContent = state.hint;
                this.drawHintEl.classList.remove('hidden');
                this.drawHintEl.classList.add('inline-flex');
            } else {
                this.drawHintEl.classList.add('hidden');
                this.drawHintEl.classList.remove('inline-flex');
            }
        }

        this.syncDrawingsList(state);
        this.syncKeyHint();
        this.quickRing?.syncState();
    }

    // ---------------------------------------------------------------- drawings list drawer

    toggleDrawingsPopup() {
        const store = window.Alpine?.store?.('popup');

        if (!store) {
            return;
        }

        if (store.isOpen?.(DRAWINGS_POPUP)) {
            this.closeDrawingsPopup({ focusTrigger: true });
        } else {
            this.openDrawingsPopup();
        }
    }

    openDrawingsPopup() {
        const store = window.Alpine?.store?.('popup');

        if (!store) {
            return;
        }

        if (this.propsOpen) {
            this.closeDrawingProperties();
        } else if (store.isOpen?.(DRAW_PROPS_POPUP)) {
            store.close(DRAW_PROPS_POPUP);
        }

        if (store.isOpen?.(CANVAS_SETTINGS_POPUP)) {
            store.close(CANVAS_SETTINGS_POPUP);
        }

        this.drawingsListSignature = '';
        this.syncDrawingsList();
        store.open(DRAWINGS_POPUP);
        this.syncDrawingsTrigger();
        clearTimeout(this.drawingsFocusTimer);
        this.drawingsFocusTimer = window.setTimeout(() => {
            this.drawingsFocusTimer = null;

            if (!window.Alpine?.store?.('popup')?.isOpen?.(DRAWINGS_POPUP)) {
                return;
            }

            const selectedRow = this.drawingsListEl?.querySelector('.chart-drawings-row.is-selected');
            const firstRow = this.drawingsListEl?.querySelector('.chart-drawings-row-main');
            const focusTarget = selectedRow?.querySelector('.chart-drawings-row-main') || firstRow;

            if (focusTarget) {
                focusTarget.focus({ preventScroll: true });
            }

            selectedRow?.scrollIntoView({ block: 'nearest' });
        }, 90);
    }

    closeDrawingsPopup({ focusTrigger = false } = {}) {
        const store = window.Alpine?.store?.('popup');

        if (store?.isOpen?.(DRAWINGS_POPUP)) {
            store.close(DRAWINGS_POPUP);
        } else {
            this.syncDrawingsTrigger();
        }

        if (focusTrigger) {
            this.drawingsToggleBtn?.focus({ preventScroll: true });
        }
    }

    syncDrawingsTrigger(state = null) {
        const count = state?.count ?? this.engine?.drawings?.length ?? 0;
        const isOpen = !!window.Alpine?.store?.('popup')?.isOpen?.(DRAWINGS_POPUP);

        if (this.drawingsCountEl) {
            this.drawingsCountEl.hidden = count === 0;
            this.drawingsCountEl.textContent = count > 9 ? '9+' : String(count);
            this.syncMoreToolsSheet();
        }

        if (this.drawingsToggleBtn) {
            this.drawingsToggleBtn.classList.toggle('is-active', isOpen);
            this.drawingsToggleBtn.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
            this.drawingsToggleBtn.setAttribute('aria-label', count > 0 ? `Open drawings list (${count} drawing${count === 1 ? '' : 's'})` : 'Open drawings list');
            this.drawingsToggleBtn.title = count > 0 ? `Drawings list (${count})` : 'Drawings list';
        }
    }

    syncDrawingsList(state = null) {
        if (!this.engine) {
            return;
        }

        const drawings = this.engine.listDrawings({ latestFirst: true });
        const selectedId = this.engine.selectedId ?? null;

        this.syncDrawingsTrigger(state || { count: drawings.length });

        if (this.drawingsPopupCountEl) {
            this.drawingsPopupCountEl.textContent = String(drawings.length);
        }

        const hasDrawings = drawings.length > 0;

        if (this.drawingsEmptyEl) {
            this.drawingsEmptyEl.hidden = hasDrawings;
        }

        if (this.drawingsListEl) {
            this.drawingsListEl.hidden = !hasDrawings;
        }

        this.syncDrawingsBulk(drawings, hasDrawings);

        const signature = JSON.stringify(drawings.map((drawing) => [
            drawing.id,
            drawing.tool,
            drawing.label ?? null,
            drawing.settings ?? null,
            drawing.source ?? null,
            drawing.timeframe ?? null,
            drawing.visible !== false,
            drawing.hidden === true,
            drawing.points ?? [],
        ]));

        if (signature !== this.drawingsListSignature) {
            this.drawingsListSignature = signature;
            this.renderDrawingsList(drawings);
        }

        this.applyDrawingsListSelection(selectedId);
    }

    syncDrawingsBulk(drawings, hasDrawings) {
        if (!this.drawingsBulkEl) {
            return;
        }

        this.drawingsBulkEl.hidden = !hasDrawings;

        if (!hasDrawings) {
            return;
        }

        const allHidden = drawings.every((drawing) => drawing.hidden === true);
        const allLocked = drawings.every((drawing) => drawing.settings?.locked === true);

        if (this.drawingsToggleAllBtn) {
            const label = allHidden ? 'Show all' : 'Hide all';
            const icon = this.drawingsToggleAllBtn.querySelector('svg');

            if (icon) {
                icon.outerHTML = allHidden ? ICON_EYE : ICON_EYE_OFF;
            }

            if (this.drawingsToggleAllLabel) {
                this.drawingsToggleAllLabel.textContent = label;
            }

            this.drawingsToggleAllBtn.title = `${label} drawings`;
            this.drawingsToggleAllBtn.setAttribute('aria-label', `${label} drawings`);
            this.drawingsToggleAllBtn.setAttribute('aria-pressed', allHidden ? 'true' : 'false');
            this.drawingsToggleAllBtn.classList.toggle('is-active', allHidden);
        }

        if (this.drawingsLockAllBtn) {
            const label = allLocked ? 'Unlock all' : 'Lock all';
            const icon = this.drawingsLockAllBtn.querySelector('svg');

            if (icon) {
                icon.outerHTML = allLocked ? ICON_UNLOCK : ICON_LOCK;
            }

            if (this.drawingsLockAllLabel) {
                this.drawingsLockAllLabel.textContent = label;
            }

            this.drawingsLockAllBtn.title = `${label} drawings`;
            this.drawingsLockAllBtn.setAttribute('aria-label', `${label} drawings`);
            this.drawingsLockAllBtn.setAttribute('aria-pressed', allLocked ? 'true' : 'false');
            this.drawingsLockAllBtn.classList.toggle('is-active', allLocked);
        }

        if (this.drawingsDeleteAllBtn) {
            this.drawingsDeleteAllBtn.disabled = false;
            this.drawingsDeleteAllBtn.title = `Delete all ${drawings.length} drawings — Ctrl+Z to undo`;
            this.drawingsDeleteAllBtn.setAttribute('aria-label', `Delete all ${drawings.length} drawings`);
        }
    }

    renderDrawingsList(drawings) {
        if (!this.drawingsListEl) {
            return;
        }

        const fragment = document.createDocumentFragment();

        drawings.forEach((drawing) => fragment.append(this.buildDrawingListRow(drawing)));
        this.drawingsListEl.replaceChildren(fragment);
    }

    buildDrawingListRow(drawing) {
        const color = drawingColor(drawing);
        const safeColor = isHexColor(color) ? color : '#64748b';
        const row = document.createElement('div');
        row.className = 'chart-drawings-row';
        row.classList.toggle('is-hidden-state', drawing.hidden === true);
        row.dataset.chartDrawingId = String(drawing.id);
        row.setAttribute('role', 'listitem');

        const main = document.createElement('button');
        main.type = 'button';
        main.className = 'chart-drawings-row-main';
        main.dataset.chartDrawingSelect = String(drawing.id);
        main.setAttribute('aria-pressed', 'false');
        main.title = 'Select drawing on chart';

        const swatch = document.createElement('span');
        swatch.className = 'chart-drawings-swatch';
        swatch.style.setProperty('--drawing-color', safeColor);
        swatch.style.backgroundColor = rgbaFromHex(safeColor, 0.14);
        swatch.innerHTML = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 17L19 5" /><circle cx="5" cy="17" r="2" /><circle cx="19" cy="5" r="2" /></svg>';

        const text = document.createElement('span');
        text.className = 'chart-drawings-row-text';

        const titleRow = document.createElement('span');
        titleRow.className = 'chart-drawings-title-row';

        const title = document.createElement('span');
        title.className = 'chart-drawings-title';
        title.textContent = this.drawingListTitle(drawing);
        titleRow.append(title);

        if (drawing.source === 'ai') {
            const aiBadge = document.createElement('span');
            aiBadge.className = 'chart-drawings-ai';
            aiBadge.textContent = 'AI';
            aiBadge.title = 'Marked by Trader Bot';
            titleRow.append(aiBadge);
        }

        if (drawing.settings?.locked === true) {
            const lockBadge = document.createElement('span');
            lockBadge.className = 'chart-drawings-lock';
            lockBadge.title = 'Locked in place';
            lockBadge.setAttribute('aria-label', 'Locked in place');
            lockBadge.innerHTML = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="5" y="10.5" width="14" height="10" rx="2.2" /><path d="M8.5 10.5V7.8a3.5 3.5 0 0 1 7 0v2.7" /></svg>';
            titleRow.append(lockBadge);
        }

        if (drawing.timeframe) {
            const tfBadge = document.createElement('span');
            tfBadge.className = 'chart-drawings-tf';
            tfBadge.textContent = drawing.timeframe;
            titleRow.append(tfBadge);
        }

        const subtitle = document.createElement('span');
        subtitle.className = 'chart-drawings-sub';
        subtitle.textContent = this.drawingListMeta(drawing);

        text.append(titleRow, subtitle);

        const selectedMark = document.createElement('span');
        selectedMark.className = 'chart-drawings-selected-mark';
        selectedMark.setAttribute('aria-hidden', 'true');
        selectedMark.innerHTML = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12.5l4.5 4.5L19 7" /></svg>';

        main.append(swatch, text, selectedMark);

        const visibility = document.createElement('button');
        visibility.type = 'button';
        visibility.className = 'chart-drawings-row-action';
        visibility.classList.toggle('is-off', drawing.hidden === true);
        visibility.dataset.chartDrawingVisibility = String(drawing.id);
        visibility.setAttribute('aria-label', drawing.hidden === true ? `Show ${this.drawingListTitle(drawing)}` : `Hide ${this.drawingListTitle(drawing)}`);
        visibility.setAttribute('aria-pressed', drawing.hidden === true ? 'true' : 'false');
        visibility.title = drawing.hidden === true ? 'Show drawing' : 'Hide drawing';
        visibility.innerHTML = drawing.hidden === true ? ICON_EYE_OFF : ICON_EYE;

        const lockBtn = document.createElement('button');
        lockBtn.type = 'button';
        lockBtn.className = 'chart-drawings-row-action chart-drawings-row-lock';
        lockBtn.classList.toggle('is-locked', drawing.settings?.locked === true);
        lockBtn.dataset.chartDrawingLock = String(drawing.id);
        lockBtn.setAttribute('aria-label', drawing.settings?.locked === true ? `Unlock ${this.drawingListTitle(drawing)}` : `Lock ${this.drawingListTitle(drawing)}`);
        lockBtn.setAttribute('aria-pressed', drawing.settings?.locked === true ? 'true' : 'false');
        lockBtn.title = drawing.settings?.locked === true ? 'Unlock drawing' : 'Lock drawing';
        lockBtn.innerHTML = drawing.settings?.locked === true ? ICON_LOCK : ICON_UNLOCK;

        const remove = document.createElement('button');
        remove.type = 'button';
        remove.className = 'chart-drawings-row-delete';
        remove.dataset.chartDrawingDelete = String(drawing.id);
        remove.setAttribute('aria-label', `Delete ${this.drawingListTitle(drawing)}`);
        remove.title = drawing.settings?.locked === true ? 'Unlock drawing to delete' : 'Delete drawing';
        remove.disabled = drawing.settings?.locked === true;
        remove.innerHTML = ICON_TRASH;

        row.append(main, visibility, lockBtn, remove);

        return row;
    }

    applyDrawingsListSelection(selectedId) {
        if (!this.drawingsListEl) {
            return;
        }

        this.drawingsListEl.querySelectorAll('[data-chart-drawing-id]').forEach((row) => {
            const selected = selectedId !== null && selectedId !== undefined && Number(row.dataset.chartDrawingId) === Number(selectedId);
            row.classList.toggle('is-selected', selected);
            const main = row.querySelector('[data-chart-drawing-select]');

            if (main) {
                main.setAttribute('aria-pressed', selected ? 'true' : 'false');
                main.title = selected ? 'Selected on chart' : 'Select drawing on chart';
            }
        });
    }

    drawingListTitle(drawing) {
        const settings = drawing?.settings && typeof drawing.settings === 'object' ? drawing.settings : {};
        const label = typeof drawing?.label === 'string' ? drawing.label.trim() : '';
        const text = typeof settings.text === 'string' ? settings.text.trim() : '';
        const settingLabel = typeof settings.label === 'string' ? settings.label.trim() : '';

        return label || text || settingLabel || DRAWING_LIST_TOOL_LABELS[drawing?.tool] || 'Drawing';
    }

    drawingListMeta(drawing) {
        const tool = drawing?.tool || '';
        const toolLabel = DRAWING_LIST_TOOL_LABELS[tool] || 'Drawing';
        const settings = drawing?.settings && typeof drawing.settings === 'object' ? drawing.settings : {};
        const points = Array.isArray(drawing?.points) ? drawing.points : [];
        const fmt = (value) => {
            const number = Number(value);

            if (!Number.isFinite(number)) {
                return '—';
            }

            return number.toFixed(Math.max(0, Math.min(8, Number(this.digits) || 2)));
        };
        let detail = '';

        if (tool === 'fvg_zone') {
            const prices = points.map((point) => Number(point.price)).filter(Number.isFinite);

            if (prices.length >= 2) {
                detail = `${fmt(Math.max(...prices))} – ${fmt(Math.min(...prices))}`;
            }
        } else if (tool === 'candle_marker') {
            const pattern = typeof settings.pattern === 'string' ? settings.pattern.replaceAll('_', ' ') : '';
            const price = points[0] ? fmt(points[0].price) : '';

            if (pattern) {
                detail = pattern;
            } else if (settings.direction) {
                detail = String(settings.direction);
            }

            if (price) {
                detail = detail ? `${detail} · ${price}` : price;
            }
        } else if ((tool === 'long_position' || tool === 'short_position') && points.length >= 3) {
            detail = `Entry ${fmt(points[0].price)} · Target ${fmt(points[1].price)} · Stop ${fmt(points[2].price)}`;
        } else if (points.length === 1 && Number.isFinite(Number(points[0]?.price))) {
            detail = fmt(points[0].price);
        } else if (points.length >= 2) {
            const prices = points.map((point) => Number(point.price)).filter(Number.isFinite);

            if (prices.length >= 2) {
                detail = `${fmt(Math.min(...prices))} – ${fmt(Math.max(...prices))}`;
            }
        }

        let meta = toolLabel;

        if (detail) {
            meta += ` · ${detail}`;
        }

        if (drawing?.hidden === true || drawing?.visible === false) {
            meta += ' · Hidden';
        }

        return meta;
    }

    async selectDrawingFromList(id) {
        if (!this.engine || !Number.isFinite(id)) {
            return;
        }

        const drawing = this.engine.findDrawing(id);

        if (!drawing) {
            this.syncDrawingsList();

            return;
        }

        if (this.engine.tool !== 'cursor') {
            this.engine.setTool?.('cursor');
        }

        await this.focusDrawingForAi(id);
        this.syncDrawingsList();

        if (window.innerWidth < 640) {
            this.closeDrawingsPopup();
        }
    }

    async deleteDrawingFromList(id) {
        if (!this.engine || !Number.isFinite(id)) {
            return;
        }

        const drawing = this.engine.findDrawing(id);

        if (!drawing) {
            this.syncDrawingsList();

            return;
        }

        if (drawing.settings?.locked === true) {
            this.showDrawToast('Drawing locked hai — delete se pehle unlock karo.');
            this.syncDrawingsList();

            return;
        }

        const deleteBtn = this.drawingsListEl?.querySelector(`[data-chart-drawing-delete="${id}"]`);

        if (deleteBtn) {
            deleteBtn.disabled = true;
            deleteBtn.classList.add('is-busy');
        }

        try {
            await this.engine.deleteDrawings([id]);
        } finally {
            this.syncDrawingsList();
        }
    }

    setChartInteraction(enabled) {
        if (!this.chart) {
            return;
        }

        this.chartInteractionEnabled = !!enabled;

        if (enabled) {
            this.applyInteractionOptions();
        } else {
            this.endChartPanCursor();
            this.chart.applyOptions({
                handleScroll: { mouseWheel: true, pressedMouseMove: false, horzTouchDrag: false, vertTouchDrag: false },
                handleScale: { axisPressedMouseMove: false, mouseWheel: true, pinch: true },
            });
        }
    }

    // ---------------------------------------------------------------- pane pan cursor (grabbing while chart is held)

    handleChartPanPointerDown(event) {
        if (!this.chart || this.destroyed || !this.engine) {
            return;
        }

        if (event.button !== 0 || event.pointerType === 'touch') {
            return;
        }

        if (!this.chartInteractionEnabled || this.engine.tool !== 'cursor') {
            return;
        }

        if (!this.isPanePointer(event)) {
            return;
        }

        this.beginChartPanCursor(event.pointerId);
    }

    isPanePointer(event) {
        if (!this.canvasEl || !this.chart) {
            return false;
        }

        const rect = this.canvasEl.getBoundingClientRect();

        if (rect.width <= 0 || rect.height <= 0) {
            return false;
        }

        const x = event.clientX - rect.left;
        const y = event.clientY - rect.top;

        if (x < 0 || y < 0) {
            return false;
        }

        const priceAxisWidth = Math.max(0, Number(this.chart.priceScale('right').width()) || 0);
        const timeAxisHeight = Math.max(0, Number(this.chart.timeScale().height()) || 0);

        return x < rect.width - priceAxisWidth && y < rect.height - timeAxisHeight;
    }

    beginChartPanCursor(pointerId) {
        if (this.chartPanPointerId === pointerId) {
            return;
        }

        this.endChartPanCursor();
        this.chartPanPointerId = pointerId;
        this.root.classList.add('is-chart-panning');
        this.canvasEl?.classList.add('is-chart-panning');

        this.chartPanMoveHandler = (event) => {
            if (event.pointerId !== this.chartPanPointerId) {
                return;
            }

            if ((event.buttons & 1) === 0 || this.engine?.tool !== 'cursor' || this.engine?.drag || this.engine?.draft) {
                this.endChartPanCursor();
            }
        };
        this.chartPanEndHandler = (event) => {
            if (event.pointerId !== undefined && event.pointerId !== this.chartPanPointerId) {
                return;
            }

            this.endChartPanCursor();
        };

        window.addEventListener('pointermove', this.chartPanMoveHandler, true);
        window.addEventListener('pointerup', this.chartPanEndHandler, true);
        window.addEventListener('pointercancel', this.chartPanEndHandler, true);
    }

    endChartPanCursor() {
        if (this.chartPanPointerId === null) {
            return;
        }

        this.chartPanPointerId = null;
        this.root.classList.remove('is-chart-panning');
        this.canvasEl?.classList.remove('is-chart-panning');

        if (this.chartPanMoveHandler) {
            window.removeEventListener('pointermove', this.chartPanMoveHandler, true);
            this.chartPanMoveHandler = null;
        }

        if (this.chartPanEndHandler) {
            window.removeEventListener('pointerup', this.chartPanEndHandler, true);
            window.removeEventListener('pointercancel', this.chartPanEndHandler, true);
            this.chartPanEndHandler = null;
        }
    }

    // ---------------------------------------------------------------- keyboard arrow movement (drawing nudge + Free-mode chart pan)

    isTypingTarget(target) {
        if (!(target instanceof Element)) {
            return false;
        }

        if (target.isContentEditable) {
            return true;
        }

        return !!target.closest('input, textarea, select, [contenteditable="true"], [role="textbox"]');
    }

    hasOpenChartOverlay() {
        const store = window.Alpine?.store?.('popup');
        const anyPopup = !!store?.registry && Object.values(store.registry).some((value) => value === true);

        return anyPopup || !!this.timezoneMenuOpen || !!this.instrumentPicker?.isOpen || !!this.timeframePicker?.isOpen || this.magicPrompt?.isOpen === true;
    }

    handleArrowKeydown(event) {
        if (!ARROW_KEYS.has(event.key)) {
            return false;
        }

        if (event.ctrlKey || event.metaKey || event.altKey || event.isComposing) {
            return false;
        }

        if (this.isTypingTarget(event.target)) {
            return false;
        }

        if (this.destroyed || !this.chart || !this.viewportReady || !this.candles?.length) {
            return false;
        }

        if (this.hasOpenChartOverlay()) {
            return false;
        }

        if (this.engine && (this.engine.tool !== 'cursor' || this.engine.drag || this.engine.draft || this.engine.pointerDown || this.engine.editor)) {
            return false;
        }

        if (!this.arrowMove) {
            const selected = this.engine?.selected || null;
            const panChart = !selected || (!!this.engine?.spaceHeld && this.freeScale);
            let target = null;

            if (panChart) {
                if (this.freeScale) {
                    target = 'chart';
                }
            } else if (selected) {
                target = 'drawing';
            }

            if (!target) {
                return false;
            }

            if (target === 'drawing' && selected?.settings?.locked === true) {
                event.preventDefault();

                if (!event.repeat) {
                    this.showDrawToast('Drawing locked hai — arrows se move karne ke liye pehle unlock karo.');
                }

                return true;
            }

            this.arrowMove = {
                target,
                drawingId: target === 'drawing' ? selected.id : null,
                keys: new Set(),
                rafId: null,
                lastTs: 0,
                shift: !!event.shiftKey,
            };
        }

        const move = this.arrowMove;
        move.shift = !!event.shiftKey;
        event.preventDefault();

        const isNewDirection = !move.keys.has(event.key);
        move.keys.add(event.key);

        if (isNewDirection) {
            this.applyArrowTap(move, event.key);
        }

        if (move.rafId === null) {
            this.scheduleArrowFrame();
        }

        return true;
    }

    handleArrowKeyup(event) {
        if (event.key === 'Shift' && this.arrowMove) {
            this.arrowMove.shift = false;

            return;
        }

        if (!ARROW_KEYS.has(event.key)) {
            return;
        }

        const move = this.arrowMove;

        if (!move) {
            return;
        }

        move.keys.delete(event.key);

        if (move.keys.size === 0) {
            this.stopArrowMove();
        }
    }

    applyArrowTap(move, key) {
        if (move.target === 'drawing') {
            const step = DRAWING_KEY_TAP_PX * (move.shift ? DRAWING_KEY_SHIFT_MULTIPLIER : 1);
            const dx = key === 'ArrowLeft' ? -step : key === 'ArrowRight' ? step : 0;
            const dy = key === 'ArrowUp' ? -step : key === 'ArrowDown' ? step : 0;

            this.engine?.nudgeSelectedByPixels?.(dx, dy);

            return;
        }

        const mult = move.shift ? CHART_KEY_SHIFT_MULTIPLIER : 1;
        const timeFraction = key === 'ArrowLeft' ? -1 : key === 'ArrowRight' ? 1 : 0;
        const priceFraction = key === 'ArrowUp' ? 1 : key === 'ArrowDown' ? -1 : 0;

        this.panChartByFractions(timeFraction * CHART_KEY_TAP_RATIO * mult, priceFraction * CHART_KEY_TAP_RATIO * mult);
    }

    scheduleArrowFrame() {
        const move = this.arrowMove;

        if (!move || move.rafId !== null) {
            return;
        }

        move.lastTs = performance.now();
        move.rafId = window.requestAnimationFrame((now) => this.stepArrowMove(now));
    }

    stepArrowMove(now) {
        const move = this.arrowMove;

        if (!move) {
            return;
        }

        move.rafId = null;

        if (!this.isArrowMoveValid(move)) {
            this.stopArrowMove();

            return;
        }

        const dt = Math.min(0.05, Math.max(0, (now - move.lastTs) / 1000));
        move.lastTs = now;

        if (dt > 0 && move.keys.size > 0) {
            const xDir = (move.keys.has('ArrowRight') ? 1 : 0) - (move.keys.has('ArrowLeft') ? 1 : 0);
            const yDir = (move.keys.has('ArrowDown') ? 1 : 0) - (move.keys.has('ArrowUp') ? 1 : 0);
            const norm = xDir && yDir ? Math.SQRT1_2 : 1;

            if (move.target === 'drawing') {
                const speed = DRAWING_KEY_HOLD_PX_PER_SEC * (move.shift ? DRAWING_KEY_SHIFT_MULTIPLIER : 1);
                this.engine?.nudgeSelectedByPixels?.(xDir * norm * speed * dt, yDir * norm * speed * dt);
            } else if (xDir || yDir) {
                const mult = move.shift ? CHART_KEY_SHIFT_MULTIPLIER : 1;
                const fraction = CHART_KEY_HOLD_RATIO_PER_SEC * mult * dt * norm;
                this.panChartByFractions(xDir * fraction, -yDir * fraction);
            }
        }

        if (this.arrowMove === move && move.keys.size > 0) {
            move.rafId = window.requestAnimationFrame((ts) => this.stepArrowMove(ts));
        }
    }

    isArrowMoveValid(move) {
        if (this.destroyed || !this.chart || !this.viewportReady || !this.candles?.length || this.hasOpenChartOverlay()) {
            return false;
        }

        if (this.isTypingTarget(document.activeElement)) {
            return false;
        }

        if (this.engine && (this.engine.tool !== 'cursor' || this.engine.drag || this.engine.draft || this.engine.pointerDown || this.engine.editor)) {
            return false;
        }

        if (move.target === 'chart') {
            return this.freeScale;
        }

        const drawing = this.engine?.selected;

        return !!drawing && drawing.id === move.drawingId && drawing.settings?.locked !== true;
    }

    stopArrowMove() {
        const move = this.arrowMove;

        if (!move) {
            return;
        }

        if (move.rafId !== null) {
            window.cancelAnimationFrame(move.rafId);
            move.rafId = null;
        }

        this.arrowMove = null;

        if (move.target === 'drawing') {
            this.engine?.finishNudge?.();
        }
    }

    panChartByFractions(timeFraction, priceFraction) {
        if (!this.chart || !this.freeScale) {
            return false;
        }

        let changed = false;

        if (timeFraction) {
            const range = this.chart.timeScale().getVisibleLogicalRange();

            if (range && range.to > range.from) {
                changed = this.shiftVisibleLogicalRange((range.to - range.from) * timeFraction) || changed;
            }
        }

        if (priceFraction) {
            changed = this.shiftVisiblePriceRange(priceFraction) || changed;
        }

        return changed;
    }

    shiftVisibleLogicalRange(delta) {
        const timeScale = this.chart.timeScale();
        const range = timeScale.getVisibleLogicalRange();
        const len = this.candles.length;

        if (!range || len === 0 || !Number.isFinite(delta) || delta === 0 || !(range.to > range.from)) {
            return false;
        }

        const span = range.to - range.from;
        let from = range.from + delta;
        let to = range.to + delta;
        const rightBlank = Number.isFinite(Number(this.followRightBars)) ? Math.max(0, Number(this.followRightBars)) : DEFAULT_RIGHT_BARS;
        const maxTo = Math.max(range.to, len - 1 + rightBlank);

        if (to > maxTo) {
            const shift = maxTo - to;
            from += shift;
            to += shift;
        }

        const minFrom = Math.min(range.from, -(span - 1));

        if (from < minFrom) {
            const shift = minFrom - from;
            from += shift;
            to += shift;
        }

        if (Math.abs(from - range.from) < 1e-9 && Math.abs(to - range.to) < 1e-9) {
            return false;
        }

        this.cancelViewAnimation();
        timeScale.setVisibleLogicalRange({ from, to });

        return true;
    }

    loadedPriceBounds() {
        let min = Infinity;
        let max = -Infinity;

        for (const candle of this.candles || []) {
            const low = Number(candle.low);
            const high = Number(candle.high);

            if (Number.isFinite(low) && low < min) {
                min = low;
            }

            if (Number.isFinite(high) && high > max) {
                max = high;
            }
        }

        return Number.isFinite(min) && Number.isFinite(max) && max > min ? { min, max } : null;
    }

    shiftVisiblePriceRange(fraction) {
        const priceScale = this.chart.priceScale('right');

        if (!priceScale || priceScale.options().autoScale !== false || !Number.isFinite(fraction) || fraction === 0) {
            return false;
        }

        let range = priceScale.getVisibleRange?.();

        if (!range || !Number.isFinite(range.from) || !Number.isFinite(range.to) || range.to <= range.from) {
            const fallback = this.loadedPriceBounds();

            if (!fallback) {
                return false;
            }

            range = { from: fallback.min, to: fallback.max };
        }

        const span = range.to - range.from;

        if (!(span > 0)) {
            return false;
        }

        let from = range.from + fraction * span;
        let to = range.to + fraction * span;
        const bounds = this.loadedPriceBounds();

        if (bounds) {
            const overlap = span * 0.1;
            const maxFrom = bounds.max - overlap;
            const minTo = bounds.min + overlap;

            if (from > maxFrom) {
                const shift = maxFrom - from;
                from += shift;
                to += shift;
            }

            if (to < minTo) {
                const shift = minTo - to;
                from += shift;
                to += shift;
            }
        }

        if (!(to > from) || (Math.abs(from - range.from) < 1e-9 && Math.abs(to - range.to) < 1e-9)) {
            return false;
        }

        this.cancelViewAnimation();
        priceScale.setVisibleRange({ from, to });
        this.updateMascotAvoidance();
        this.schedulePersistViewport();

        return true;
    }

    // ---------------------------------------------------------------- keyboard hint chip

    loadKeyHintDismissed() {
        try {
            return window.localStorage.getItem(KEY_HINT_STORAGE_KEY) === '1';
        } catch (error) {
            return false;
        }
    }

    dismissKeyHint() {
        this.keyHintDismissed = true;

        try {
            window.localStorage.setItem(KEY_HINT_STORAGE_KEY, '1');
        } catch (error) {
            // Storage unavailable — dismissal still applies for this session.
        }

        this.keyHintContextKey = '';
        this.hideKeyHint();
    }

    hideKeyHint() {
        if (this.keyHintTimer) {
            clearTimeout(this.keyHintTimer);
            this.keyHintTimer = null;
        }

        if (this.keyHintEl) {
            this.keyHintEl.hidden = true;
        }
    }

    syncKeyHint() {
        if (!this.keyHintEl || !this.keyHintTextEl) {
            return;
        }

        if (this.keyHintDismissed || this.destroyed || !this.viewportReady || !this.chart || !this.candles?.length) {
            this.keyHintContextKey = '';
            this.hideKeyHint();

            return;
        }

        const selected = this.engine?.selected || null;
        const toolBusy = !!this.engine && (this.engine.tool !== 'cursor' || !!this.engine.drag || !!this.engine.draft);
        let key = '';
        let text = '';

        if (!toolBusy) {
            if (selected) {
                const locked = selected.settings?.locked === true;
                key = `selected:${selected.id}:${locked ? 'locked' : 'unlocked'}`;
                text = locked
                    ? 'Drawing locked · unlock to move with arrows · Esc deselect'
                    : '← ↑ ↓ → move drawing · Shift ×10 fast · Space + arrows move chart · Esc deselect';
            } else if (this.freeScale) {
                key = 'free-chart-pan';
                text = '← → time pan · ↑ ↓ price pan · hold for smooth move · Shift ×2 fast';
            }
        }

        if (!text) {
            this.keyHintContextKey = '';
            this.hideKeyHint();

            return;
        }

        if (key === this.keyHintContextKey) {
            return;
        }

        this.keyHintContextKey = key;
        this.keyHintTextEl.textContent = text;
        this.keyHintEl.hidden = false;

        if (this.keyHintTimer) {
            clearTimeout(this.keyHintTimer);
        }

        this.keyHintTimer = window.setTimeout(() => {
            this.keyHintTimer = null;
            this.hideKeyHint();
        }, 7000);
    }

    // ---------------------------------------------------------------- view controls (jump to latest · Auto / Free mode switch)

    initViewControls() {
        this.syncViewControls();
        window.requestAnimationFrame(() => this.updateTimezonePosition());
    }

    syncViewControls() {
        const free = this.freeScale;

        // Auto is the default → no mode button at all; it appears only in Free (manual price scale).
        if (this.modeControlsEl) {
            this.modeControlsEl.hidden = !free;
        }

        if (this.modeToggleBtn) {
            this.modeToggleBtn.setAttribute('aria-checked', free ? 'false' : 'true');
            this.modeToggleBtn.setAttribute('aria-label', free ? 'Chart mode: Free — click for Auto' : 'Chart mode: Auto — price scale auto-fit + latest candle follow');
            this.modeToggleBtn.title = free
                ? 'Free mode — price scale manual, chart ko upar/niche drag karo · click for Auto'
                : 'Auto mode — price scale auto-fit + latest candle pe aligned';
        }

        if (this.viewControlsEl) {
            this.viewControlsEl.hidden = !this.scrolledBack;
        }

        if (this.jumpLatestBtn) {
            this.jumpLatestBtn.hidden = !this.scrolledBack;
        }

        this.syncKeyHint();
    }

    /**
     * Auto mode owns the price scale (autoScale). The moment the user drags the price axis/line,
     * pinches or price-scales manually, lightweight-charts turns autoScale off — mirror that as a
     * real Free mode switch (button appears showing "Auto", auto-follow pauses).
     */
    watchManualPriceScale() {
        if (this.destroyed || !this.chart || this.viewMode !== 'auto') {
            return;
        }

        if (this.chart.priceScale('right').options().autoScale === false) {
            this.setViewMode('free');
        }
    }

    toggleViewMode() {
        this.setViewMode(this.freeScale ? 'auto' : 'free');
    }

    setViewMode(mode) {
        const next = mode === 'free' ? 'free' : 'auto';

        if (next === this.viewMode) {
            return;
        }

        this.viewMode = next;

        try {
            window.localStorage.setItem(VIEW_MODE_STORAGE_KEY, next);
        } catch (error) {
            // Storage unavailable — preference simply lasts for this session.
        }

        if (this.chart) {
            this.chart.priceScale('right').applyOptions({ autoScale: next === 'auto' });
            this.applyInteractionOptions();
        }

        this.syncViewControls();

        if (next === 'auto' && this.scrolledBack) {
            this.jumpToLatest();
        }

        this.schedulePersistViewport();
    }

    // ---------------------------------------------------------------- viewport persistence (reload keeps the set shape)

    viewportKey() {
        const candleKey = this.candleType === 'time'
            ? ''
            : `|${this.candleType}:${this.candleSize ?? ''}`;

        return `${this.instrument || ''}|${this.timeframeToken || this.timeframe || ''}${candleKey}`;
    }

    readViewportStore() {
        try {
            const raw = JSON.parse(window.localStorage.getItem(VIEWPORT_STORAGE_KEY) || '{}');

            return raw && typeof raw === 'object' && !Array.isArray(raw) ? raw : {};
        } catch (error) {
            return {};
        }
    }

    persistViewport() {
        if (this.destroyed || !this.viewportReady || !this.chart || !this.candles?.length || !this.instrument) {
            return;
        }

        try {
            const timeScale = this.chart.timeScale();
            const priceScale = this.chart.priceScale('right');
            const barSpacing = Number(timeScale.options().barSpacing);

            if (!(barSpacing > 0)) {
                return;
            }

            const autoScale = !!priceScale.options().autoScale;
            const logicalRange = timeScale.getVisibleLogicalRange();
            const span = logicalRange && logicalRange.to > logicalRange.from ? logicalRange.to - logicalRange.from : null;
            const range = autoScale ? null : priceScale.getVisibleRange?.();
            const priceRange =
                range && Number.isFinite(range.from) && Number.isFinite(range.to) && range.to > range.from
                    ? { from: range.from, to: range.to }
                    : null;
            const store = this.readViewportStore();

            store[this.viewportKey()] = { span, barSpacing, autoScale, priceRange };
            window.localStorage.setItem(VIEWPORT_STORAGE_KEY, JSON.stringify(store));
        } catch (error) {
            // Storage unavailable — reload simply falls back to the default focus.
        }
    }

    schedulePersistViewport() {
        if (this.viewportSaveTimer) {
            clearTimeout(this.viewportSaveTimer);
        }

        this.viewportSaveTimer = setTimeout(() => {
            this.viewportSaveTimer = null;
            this.persistViewport();
        }, 350);
    }

    /**
     * Restores the user's set view for the same instrument + timeframe: same time-scale zoom
     * (bar spacing) anchored to the latest candle with the quote-card gap intact, plus a manual
     * price-scale range when the user had pinched / dragged the price axis.
     */
    restoreViewport() {
        if (!this.chart || !this.candles?.length || !this.instrument) {
            return false;
        }

        const saved = this.readViewportStore()[this.viewportKey()];

        if (!saved || typeof saved !== 'object') {
            return false;
        }

        const timeScale = this.chart.timeScale();
        const width = timeScale.width();
        const savedSpacing = Number(saved.barSpacing);
        // Logical slot span is width-independent, so the same candles-per-screen survive while
        // the price scale settles (its width changes between load and final layout).
        const savedSpan = Number(saved.span);
        let span = Number.isFinite(savedSpan) && savedSpan > 2 ? savedSpan : 0;

        if (!(span > 2) && width > 0 && savedSpacing > 0) {
            span = Math.max(2, width / savedSpacing - 1);
        }

        if (!(span > 2)) {
            return false;
        }

        const effectiveSpacing = width > 0 ? width / (span + 1) : 0;
        const rightBlank = Math.max(0, this.latestRightBars(effectiveSpacing));
        const to = this.candles.length - 1 + rightBlank;

        this.followRightBars = rightBlank;
        this.applyFollowRange({ from: to - span, to });

        const priceScale = this.chart.priceScale('right');
        const priceRange = saved.priceRange;
        const hasPriceRange =
            priceRange &&
            Number.isFinite(Number(priceRange.from)) &&
            Number.isFinite(Number(priceRange.to)) &&
            Number(priceRange.to) > Number(priceRange.from);

        let dataMin = Infinity;
        let dataMax = -Infinity;

        for (const candle of this.candles) {
            const low = Number(candle.low);
            const high = Number(candle.high);

            if (Number.isFinite(low) && low < dataMin) {
                dataMin = low;
            }

            if (Number.isFinite(high) && high > dataMax) {
                dataMax = high;
            }
        }

        // A manual range saved for another symbol / stale price must never hide the current candles.
        const manualRangeFitsData =
            hasPriceRange &&
            Number.isFinite(dataMin) &&
            Number.isFinite(dataMax) &&
            Number(priceRange.from) <= dataMax &&
            Number(priceRange.to) >= dataMin;

        if (saved.autoScale === false && manualRangeFitsData) {
            priceScale.applyOptions({ autoScale: false });
            priceScale.setVisibleRange({ from: Number(priceRange.from), to: Number(priceRange.to) });

            // A manual price scale means Free mode now (button shows "Auto" to return).
            if (this.viewMode !== 'free') {
                this.setViewMode('free');
            }
        } else if (saved.autoScale === true || saved.autoScale === false) {
            priceScale.applyOptions({ autoScale: true });

            if (saved.autoScale === false && this.viewMode !== 'auto') {
                this.setViewMode('auto');
            }
        }

        return true;
    }

    applyInteractionOptions() {
        if (!this.chart) {
            return;
        }

        this.chart.applyOptions({
            handleScroll: { mouseWheel: true, pressedMouseMove: true, horzTouchDrag: true, vertTouchDrag: true },
            handleScale: { axisPressedMouseMove: { time: true, price: true }, mouseWheel: true, pinch: true },
        });
    }

    isAtRightEdge(range) {
        const len = this.candles.length;

        if (this.trimmedNewer) {
            return false;
        }

        if (!range || len === 0) {
            return true;
        }

        // The latest candle counts as settled only when it sits left of the quote card with its gap;
        // otherwise the Jump-to-latest button is offered to restore the proper view. While following,
        // a quote card that just got wider/sharper is NOT the user scrolling away: compare against
        // the smaller of the live requirement and the anchored blank (ensureFollowingGap re-anchors).
        const anchored = Number.isFinite(this.followRightBars) ? this.followRightBars : DEFAULT_RIGHT_BARS;
        const required = Math.min(this.requiredRightBars(range), anchored);

        return range.to + 0.001 >= len - 1 + required;
    }

    maybePrefetchHistory() {
        if (!this.viewportReady || !this.chart || this.candles.length === 0 || performance.now() < (this.historyJumpGuardUntil || 0)) {
            return;
        }

        const range = this.chart.timeScale().getVisibleLogicalRange();

        if (!range) {
            return;
        }

        if (range.from < HISTORY_PREFETCH_BARS) {
            this.loadOlder();
        }

        if (this.trimmedNewer && this.hasMoreNewer && range.to > this.candles.length - HISTORY_PREFETCH_BARS) {
            this.loadNewer();
        }
    }

    handleVisibleRangeChange(range) {
        if (range && this.viewportReady && performance.now() >= (this.historyJumpGuardUntil || 0)) {
            if (range.from < HISTORY_PREFETCH_BARS) {
                this.loadOlder();
            }

            if (this.trimmedNewer && this.hasMoreNewer && range.to > this.candles.length - HISTORY_PREFETCH_BARS) {
                this.loadNewer();
            }
        }

        if (this.followGuardDepth === 0) {
            this.setScrolledBack(!this.isAtRightEdge(range));
        }

        this.scheduleFutureTimelineRefresh();
        this.schedulePersistViewport();
    }

    setScrolledBack(value) {
        if (this.scrolledBack === value) {
            return;
        }

        this.scrolledBack = value;

        if (this.jumpLatestBtn) {
            this.jumpLatestBtn.hidden = !value;
        }

        if (this.viewControlsEl) {
            this.viewControlsEl.hidden = !value;
        }
    }

    cancelViewAnimation() {
        if (this.viewAnimFrame !== null) {
            window.cancelAnimationFrame(this.viewAnimFrame);
            this.viewAnimFrame = null;
        }
    }

    async jumpToLatest() {
        const len = this.candles.length;

        if (len === 0 || !this.chart) {
            return;
        }

        if (this.trimmedNewer) {
            await this.loadInitial();

            return;
        }

        this.animateVisibleRange(this.latestVisibleRange());
    }

    animateVisibleRange(target, duration = 220, onComplete = null) {
        const timeScale = this.chart.timeScale();
        const start = timeScale.getVisibleLogicalRange();
        const finish = () => {
            if (typeof onComplete === 'function') {
                onComplete();
            }
        };

        this.cancelViewAnimation();

        if (!start || !(duration > 0)) {
            timeScale.setVisibleLogicalRange(target);
            finish();

            return;
        }

        if (Math.abs(start.to - target.to) < 0.5 && Math.abs(start.from - target.from) < 0.5) {
            finish();

            return;
        }

        const t0 = performance.now();
        const step = (now) => {
            const k = Math.min(1, (now - t0) / duration);
            const eased = 1 - Math.pow(1 - k, 3);

            timeScale.setVisibleLogicalRange({
                from: start.from + (target.from - start.from) * eased,
                to: start.to + (target.to - start.to) * eased,
            });

            if (k < 1) {
                this.viewAnimFrame = window.requestAnimationFrame(step);
            } else {
                this.viewAnimFrame = null;
                finish();
            }
        };

        this.viewAnimFrame = window.requestAnimationFrame(step);
    }

    // ---------------------------------------------------------------- go to date & time navigation

    microAverageStepSeconds() {
        const len = this.candles?.length || 0;

        for (let i = len - 1; i > Math.max(0, len - 6); i--) {
            const diff = Number(this.candles[i].time) - Number(this.candles[i - 1].time);

            if (Number.isFinite(diff) && diff > 0) {
                return diff;
            }
        }

        return 1;
    }

    currentBarStepSeconds() {
        return this.isMicroCandleType() ? this.microAverageStepSeconds() : Math.max(1, this.timeframeSeconds());
    }

    candleIndexForTimestamp(targetSec, candles = this.candles) {
        if (!Array.isArray(candles) || candles.length === 0) {
            return -1;
        }

        if (Number(candles[0].time) > targetSec) {
            return 0;
        }

        let lo = 0;
        let hi = candles.length - 1;
        let answer = 0;

        while (lo <= hi) {
            const mid = (lo + hi) >> 1;
            const time = Number(candles[mid]?.time);

            if (Number.isFinite(time) && time <= targetSec) {
                answer = mid;
                lo = mid + 1;
            } else {
                hi = mid - 1;
            }
        }

        return answer;
    }

    focusGotoIndex(index, { allowFuture = false, onComplete = null } = {}) {
        if (!this.chart || !this.candles?.length) {
            return;
        }

        const len = this.candles.length;
        const maxIndex = allowFuture ? Math.max(len - 1, index) : len - 1;
        const idx = Math.max(0, Math.min(maxIndex, Math.round(index)));
        const timeScale = this.chart.timeScale();
        const current = timeScale.getVisibleLogicalRange();
        let span = current && current.to > current.from ? current.to - current.from : this.defaultFocusSlots(timeScale.width(), len);

        if (!(span > 0) || !Number.isFinite(span)) {
            span = this.defaultFocusSlots(timeScale.width(), len);
        }

        const from = Math.max(0, idx - span / 2);

        this.animateVisibleRange({ from, to: from + span }, 360, onComplete);
    }

    focusGotoTime(targetSec, onComplete = null) {
        const index = this.candleIndexForTimestamp(targetSec);
        this.focusGotoIndex(index, { onComplete });
    }

    focusGotoFuture(targetSec, barSec) {
        const len = this.candles.length;
        const lastSec = Number(this.candles[len - 1].time);
        const step = Math.max(1, this.currentBarStepSeconds());
        const barsAhead = Math.max(1, Math.ceil((targetSec - lastSec) / step));

        if (barsAhead > GOTO_MAX_FUTURE_BARS) {
            throw new Error(`Future time chart range se bahar hai (max ${GOTO_MAX_FUTURE_BARS} bars aage).`);
        }

        this.focusGotoIndex(len - 1 + barsAhead, {
            allowFuture: true,
            onComplete: () => this.fitFreePriceScaleToReplay(),
        });

        return { ok: true, future: true, barsAhead };
    }

    async gotoChartDateTime(targetMs) {
        const ms = Number(targetMs);

        if (!Number.isFinite(ms)) {
            throw new Error('Valid date & time daalein.');
        }

        if (!this.chart || !Array.isArray(this.candles) || this.candles.length === 0) {
            throw new Error('Chart data load nahi hua — thoda wait karke try karein.');
        }

        const targetSec = ms / 1000;
        const len = this.candles.length;
        const firstSec = Number(this.candles[0].time);
        const lastSec = Number(this.candles[len - 1].time);
        const micro = this.isMicroCandleType();
        const barSec = Math.max(1, this.timeframeSeconds());
        const alignTolerance = micro ? Math.max(1, this.microAverageStepSeconds()) : Math.max(1, barSec);
        const nowSec = this.nowMs() / 1000;

        if (this.replayState.active) {
            if (targetSec < firstSec - 0.001 || targetSec > lastSec + alignTolerance) {
                throw new Error('Replay active hai — door ki date ke liye pehle Exit replay karein.');
            }

            this.focusGotoTime(targetSec);

            return { ok: true };
        }

        if (targetSec < firstSec) {
            return await this.loadGotoHistory(ms, targetSec, barSec, micro);
        }

        if (targetSec > lastSec + alignTolerance) {
            if (targetSec > nowSec + alignTolerance) {
                return this.focusGotoFuture(targetSec, barSec);
            }

            if (this.trimmedNewer || this.hasMoreNewer) {
                return await this.loadGotoHistory(ms, targetSec, barSec, micro);
            }

            // Market closed / no newer candle yet: nearest available live candle is the last one.
            this.focusGotoTime(lastSec);

            return { ok: true, nearest: true };
        }

        this.focusGotoTime(targetSec);

        return { ok: true };
    }

    async loadGotoHistory(targetMs, targetSec, barSec, micro) {
        const requestSeq = this.requestSeq;
        const jumpSeq = ++this.historyJumpSeq;
        this.gotoAbort?.abort();
        this.historyJumpGuardUntil = performance.now() + 900;
        const abort = new AbortController();
        this.gotoAbort = abort;
        const limit = GOTO_HISTORY_LIMIT;
        let beforeSec;

        if (micro) {
            const avgStep = Math.max(1, this.microAverageStepSeconds());
            beforeSec = Math.floor(targetSec + 1 + (limit / 2) * avgStep);
        } else {
            beforeSec = Math.floor(targetSec + 1 + Math.floor(limit / 2) * barSec);
        }

        let payload;

        try {
            payload = await fetchCandles(this.dataUrl, {
                instrument: this.instrument,
                timeframe: this.timeframe,
                limit,
                before: beforeSec,
                candleType: this.candleType,
                candleSize: this.candleSize,
            }, abort.signal);
        } catch (error) {
            if (error?.name === 'AbortError') {
                throw error;
            }

            throw new Error(error?.message || 'History load nahi ho payi.');
        }

        if (requestSeq !== this.requestSeq || jumpSeq !== this.historyJumpSeq || this.destroyed) {
            return { stale: true };
        }

        const unique = new Map();

        (payload?.candles || []).forEach((candle) => {
            const time = Number(candle?.time);

            if (Number.isFinite(time)) {
                unique.set(time, { ...candle });
            }
        });

        const next = Array.from(unique.values()).sort((a, b) => Number(a.time) - Number(b.time));

        if (next.length === 0) {
            throw new Error('Is date & time par candle data available nahi hai.');
        }

        const originalLatest = Number(this.candles[this.candles.length - 1].time);
        const fetchedLatest = Number(next[next.length - 1].time);
        const nowSec = this.nowMs() / 1000;
        const liveTolerance = Math.max(barSec * 2, 120);
        const newerExists = this.trimmedNewer
            ? fetchedLatest < nowSec - liveTolerance
            : fetchedLatest < originalLatest;

        this.historyJumpGuardUntil = performance.now() + 900;
        this.candles = next;
        this.hasMore = !!payload?.has_more;
        this.hasMoreNewer = newerExists;
        this.trimmedNewer = newerExists;
        this.trimmedOlder = false;
        this.loadingOlder = false;
        this.loadingNewer = false;
        this.syncHistoryLoading();
        this.applySeriesData();
        this.refreshSwingLevels();
        this.refreshFvgZones();
        this.refreshBlockZones();
        this.engine?.onCandlesChanged();
        this.renderLastLegend();
        this.focusGotoTime(targetSec, () => this.fitFreePriceScaleToReplay());

        return { ok: true };
    }

    showDrawToast(message) {
        if (!this.drawToastEl) {
            return;
        }

        this.drawToastEl.textContent = message;
        this.drawToastEl.classList.remove('hidden');
        clearTimeout(this.drawToastTimer);
        this.drawToastTimer = setTimeout(() => this.drawToastEl?.classList.add('hidden'), 3500);
    }

    // ---------------------------------------------------------------- favorites floating tools box

    favoriteToolNames() {
        return this.toolButtons.map((button) => button.dataset.chartTool).filter(Boolean);
    }

    loadFavorites() {
        const available = this.favoriteToolNames();
        const state = { enabled: false, tools: [], x: null, y: null };

        try {
            const raw = JSON.parse(window.localStorage.getItem(FAVORITES_STORAGE_KEY) || 'null');

            if (raw && typeof raw === 'object') {
                state.enabled = raw.enabled === true;

                if (Array.isArray(raw.tools)) {
                    const seen = new Set();

                    for (const tool of raw.tools) {
                        if (available.includes(tool) && !seen.has(tool)) {
                            seen.add(tool);
                            state.tools.push(tool);
                        }
                    }
                }

                if (Number.isFinite(Number(raw.x))) {
                    state.x = Number(raw.x);
                }

                if (Number.isFinite(Number(raw.y))) {
                    state.y = Number(raw.y);
                }
            }
        } catch (error) {
            // Storage unavailable - start with favorites off.
        }

        this.favorites = state;
    }

    saveFavorites() {
        try {
            window.localStorage.setItem(FAVORITES_STORAGE_KEY, JSON.stringify(this.favorites));
        } catch (error) {
            // Storage unavailable - favorites still work for this session.
        }
    }

    starIconMarkup() {
        return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3.6l2.5 5.1 5.6.8-4 3.9.9 5.6L12 16.4 7 19l.9-5.6-4-3.9 5.6-.8L12 3.6z" /></svg>';
    }

    createStarButton(tool, label) {
        const star = document.createElement('button');

        star.type = 'button';
        star.className = 'chart-tool-fav';
        star.dataset.chartFavoriteToggle = tool;
        star.setAttribute('aria-pressed', 'false');
        star.setAttribute('aria-label', `Add ${label} to favorites`);
        star.title = `Add ${label} to favorites`;
        star.innerHTML = this.starIconMarkup();
        star.addEventListener('click', (event) => {
            event.preventDefault();
            event.stopPropagation();
            this.toggleFavorite(tool);
        });

        return star;
    }

    initFavorites() {
        this.loadFavorites();

        const els = {
            toggleBtn: this.root.querySelector('[data-chart-favorites-toggle]'),
            boxEl: this.root.querySelector('[data-chart-favorites-box]'),
            dragEl: this.root.querySelector('[data-chart-favorites-drag]'),
            listEl: this.root.querySelector('[data-chart-favorites-list]'),
            emptyEl: this.root.querySelector('[data-chart-favorites-empty]'),
            countEl: this.root.querySelector('[data-chart-favorites-count]'),
            closeBtn: this.root.querySelector('[data-chart-favorites-close]'),
        };

        this.favoritesEls = els;

        this.toolButtons.forEach((button) => {
            if (!button.dataset.chartTool) {
                return;
            }

            const slot = document.createElement('div');
            slot.className = 'chart-tool-slot';
            button.parentNode.insertBefore(slot, button);
            slot.appendChild(button);

            const def = toolDef(button.dataset.chartTool);
            const label = def?.label || button.getAttribute('aria-label') || button.dataset.chartTool;
            slot.appendChild(this.createStarButton(button.dataset.chartTool, label));
        });

        els.toggleBtn?.addEventListener('click', () => this.setFavoritesEnabled(!this.favorites.enabled));
        els.closeBtn?.addEventListener('click', () => this.setFavoritesEnabled(false));

        this.onFavoritesDragMove = (event) => this.handleFavoritesDragMove(event);
        this.onFavoritesDragEnd = (event) => this.handleFavoritesDragEnd(event);

        els.dragEl?.addEventListener('pointerdown', (event) => {
            if (event.pointerType === 'mouse' && event.button !== 0) {
                return;
            }

            if (event.target.closest('[data-chart-favorites-close]') || !els.boxEl) {
                return;
            }

            event.preventDefault();

            this.favoritesDrag = {
                pointerId: event.pointerId,
                startX: event.clientX,
                startY: event.clientY,
                originX: parseFloat(els.boxEl.style.left) || 0,
                originY: parseFloat(els.boxEl.style.top) || 0,
            };

            els.boxEl.classList.add('is-dragging');
            window.addEventListener('pointermove', this.onFavoritesDragMove, true);
            window.addEventListener('pointerup', this.onFavoritesDragEnd, true);
            window.addEventListener('pointercancel', this.onFavoritesDragEnd, true);
        });

        this.applyFavoritesMode();
    }

    applyFavoritesMode() {
        const enabled = this.favorites.enabled === true;

        this.drawDockEl?.classList.toggle('is-favorites-mode', enabled);

        if (enabled) {
            this.favoritesEls?.boxEl?.classList.remove('hidden');
            this.renderFavoritesBox();
            this.ensureFavoritesPosition();
            window.requestAnimationFrame(() => this.clampFavoritesPosition());
        } else {
            this.favoritesEls?.boxEl?.classList.add('hidden');
        }

        this.syncFavoritesUI();
    }

    setFavoritesEnabled(enabled) {
        this.favorites.enabled = !!enabled;
        this.saveFavorites();
        this.applyFavoritesMode();
    }

    toggleFavorite(tool) {
        if (!this.favoriteToolNames().includes(tool)) {
            return;
        }

        if (this.favorites.tools.includes(tool)) {
            this.favorites.tools = this.favorites.tools.filter((item) => item !== tool);
        } else {
            this.favorites.tools = [...this.favorites.tools, tool];
        }

        this.saveFavorites();
        this.renderFavoritesBox();
    }

    renderFavoritesBox() {
        const els = this.favoritesEls;

        if (!els?.listEl) {
            return;
        }

        const available = this.favoriteToolNames();
        this.favorites.tools = this.favorites.tools.filter((tool) => available.includes(tool));
        els.listEl.textContent = '';
        this.favoriteButtons = [];

        for (const tool of this.favorites.tools) {
            const source = this.toolButtons.find((button) => button.dataset.chartTool === tool);

            if (!source) {
                continue;
            }

            const def = toolDef(tool);
            const label = def?.label || source.getAttribute('aria-label') || tool;
            const slot = document.createElement('div');
            const btn = document.createElement('button');

            slot.className = 'chart-tool-slot';

            btn.type = 'button';
            btn.className = 'chart-tool-btn chart-fav-btn';
            btn.dataset.chartFavTool = tool;
            btn.title = `${label} - click to use`;
            btn.setAttribute('aria-label', label);
            btn.setAttribute('aria-pressed', 'false');

            const sourceSvg = source.querySelector('svg');

            if (sourceSvg) {
                btn.appendChild(sourceSvg.cloneNode(true));
            } else {
                btn.textContent = label.slice(0, 1);
            }

            btn.addEventListener('click', () => this.engine?.setTool(tool));

            const star = this.createStarButton(tool, label);
            star.classList.add('is-active');
            slot.append(btn, star);
            els.listEl.appendChild(slot);
            this.favoriteButtons.push(btn);
        }

        if (els.emptyEl) {
            els.emptyEl.hidden = this.favorites.tools.length > 0;
        }

        if (els.countEl) {
            els.countEl.textContent = String(this.favorites.tools.length);
        }

        this.syncFavoritesUI();

        if (this.favorites.enabled) {
            window.requestAnimationFrame(() => this.clampFavoritesPosition());
        }
    }

    syncFavoritesUI() {
        const els = this.favoritesEls;

        if (!els) {
            return;
        }

        const enabled = this.favorites.enabled === true;
        const tool = this.engine?.tool || 'cursor';

        this.drawDockEl?.classList.toggle('is-favorites-mode', enabled);

        if (els.toggleBtn) {
            els.toggleBtn.classList.toggle('is-active', enabled);
            els.toggleBtn.setAttribute('aria-pressed', enabled ? 'true' : 'false');
            els.toggleBtn.setAttribute('aria-label', enabled ? 'Hide favorites box' : 'Show favorites box');
            els.toggleBtn.title = enabled ? 'Favorites ON - click to hide favorites box' : 'Favorites - pin your most-used tools';
        }

        this.root.querySelectorAll('[data-chart-favorite-toggle]').forEach((star) => {
            const key = star.dataset.chartFavoriteToggle;
            const active = this.favorites.tools.includes(key);
            const def = toolDef(key);
            const label = def?.label || key;

            star.classList.toggle('is-active', active);
            star.setAttribute('aria-pressed', active ? 'true' : 'false');
            star.setAttribute('aria-label', active ? `Remove ${label} from favorites` : `Add ${label} to favorites`);
            star.title = active ? `Remove ${label} from favorites` : `Add ${label} to favorites`;
        });

        this.favoriteButtons.forEach((btn) => {
            const active = btn.dataset.chartFavTool === tool;

            btn.classList.toggle('is-active', active);
            btn.setAttribute('aria-pressed', active ? 'true' : 'false');
        });

        if (els.countEl) {
            els.countEl.textContent = String(this.favorites.tools.length);
        }

        if (els.emptyEl) {
            els.emptyEl.hidden = this.favorites.tools.length > 0;
        }
    }

    ensureFavoritesPosition() {
        const box = this.favoritesEls?.boxEl;
        const parent = box?.offsetParent;

        if (!box || !parent) {
            return;
        }

        if (this.favorites.x === null || this.favorites.y === null) {
            const parentRect = parent.getBoundingClientRect();
            const dockRect = this.drawDockEl?.getBoundingClientRect();
            const dockOpen = this.drawDockOpen && dockRect && dockRect.width > 0;
            const defaultX = dockOpen ? Math.round(dockRect.right - parentRect.left + 10) : 12;

            this.placeFavoritesBox(defaultX, 12);
        } else {
            this.placeFavoritesBox(this.favorites.x, this.favorites.y);
        }
    }

    clampFavoritesPosition() {
        const box = this.favoritesEls?.boxEl;

        if (!box || box.classList.contains('hidden') || !box.offsetParent) {
            return;
        }

        const left = parseFloat(box.style.left);
        const top = parseFloat(box.style.top);

        this.placeFavoritesBox(
            Number.isFinite(left) ? left : (this.favorites.x ?? 12),
            Number.isFinite(top) ? top : (this.favorites.y ?? 12),
        );
    }

    placeFavoritesBox(x, y) {
        const box = this.favoritesEls?.boxEl;

        if (!box) {
            return;
        }

        const parent = box.offsetParent;
        const parentWidth = parent?.clientWidth || parent?.offsetWidth || 0;
        const parentHeight = parent?.clientHeight || parent?.offsetHeight || 0;
        const maxX = Math.max(4, parentWidth - box.offsetWidth - 4);
        const maxY = Math.max(4, parentHeight - box.offsetHeight - 4);
        const left = clamp(Math.round(Number(x) || 0), 4, maxX);
        const top = clamp(Math.round(Number(y) || 0), 4, maxY);

        box.style.left = `${left}px`;
        box.style.top = `${top}px`;
        this.favorites.x = left;
        this.favorites.y = top;
    }

    handleFavoritesDragMove(event) {
        const drag = this.favoritesDrag;

        if (!drag || event.pointerId !== drag.pointerId) {
            return;
        }

        event.preventDefault();
        this.placeFavoritesBox(
            drag.originX + (event.clientX - drag.startX),
            drag.originY + (event.clientY - drag.startY),
        );
    }

    handleFavoritesDragEnd(event) {
        const drag = this.favoritesDrag;

        if (!drag || event.pointerId !== drag.pointerId) {
            return;
        }

        this.favoritesDrag = null;
        this.favoritesEls?.boxEl?.classList.remove('is-dragging');
        window.removeEventListener('pointermove', this.onFavoritesDragMove, true);
        window.removeEventListener('pointerup', this.onFavoritesDragEnd, true);
        window.removeEventListener('pointercancel', this.onFavoritesDragEnd, true);
        this.saveFavorites();
    }

    // ---------------------------------------------------------------- canvas settings (right-click)

    getCanvasStateForAi() {
        const colors = this.candleColors();
        const active = CANDLE_COLOR_PRESETS.find((preset) => (
            preset.up.toLowerCase() === colors.up.toLowerCase()
            && preset.down.toLowerCase() === colors.down.toLowerCase()
        ));

        return {
            show_timer: this.canvasSettings.showTimer !== false,
            show_spread: this.canvasSettings.showSpread !== false,
            show_ask: this.canvasSettings.showAsk !== false,
            show_bid: this.canvasSettings.showBid !== false,
            up_color: colors.up,
            down_color: colors.down,
            custom_up_color: this.canvasSettings.upColor || null,
            custom_down_color: this.canvasSettings.downColor || null,
            active_preset: active?.id ?? null,
            presets: CANDLE_COLOR_PRESETS.map((preset) => ({ ...preset })),
            defaults: {
                show_timer: true,
                show_spread: true,
                show_ask: true,
                show_bid: true,
                up_color: palette(isDark()).up,
                down_color: palette(isDark()).down,
            },
        };
    }

    configureCanvasForAi(options = {}) {
        const source = options && typeof options === 'object' && !Array.isArray(options) ? options : {};
        const parseBool = (value) => (value === true || value === 'true'
            ? true
            : (value === false || value === 'false' ? false : undefined));
        const reset = parseBool(source.reset) === true;
        const patch = {};

        if (source.preset !== undefined && source.preset !== null && source.preset !== '') {
            const presetId = String(source.preset).trim().toLowerCase();
            const preset = CANDLE_COLOR_PRESETS.find((item) => item.id === presetId);

            if (!preset) {
                throw new Error(`Unknown canvas color preset "${source.preset}". Valid presets: ${CANDLE_COLOR_PRESETS.map((item) => item.id).join(', ')}.`);
            }

            patch.upColor = preset.up;
            patch.downColor = preset.down;
        }

        const toggles = {
            show_timer: 'showTimer',
            show_spread: 'showSpread',
            show_ask: 'showAsk',
            show_bid: 'showBid',
        };

        for (const [field, key] of Object.entries(toggles)) {
            if (source[field] === undefined) {
                continue;
            }

            const parsed = parseBool(source[field]);

            if (parsed === undefined) {
                throw new Error(`${field} must be boolean.`);
            }

            patch[key] = parsed;
        }

        const colors = { up_color: 'upColor', down_color: 'downColor' };

        for (const [field, key] of Object.entries(colors)) {
            if (source[field] === undefined || source[field] === null || source[field] === '') {
                continue;
            }

            const value = String(source[field]).trim().toLowerCase();

            if (!isHexColor(value)) {
                throw new Error(`${field} must be a hex color like #10b981.`);
            }

            patch[key] = value;
        }

        if (reset) {
            this.applyCanvasSettings({ ...DEFAULT_CANVAS_SETTINGS, ...patch });
        } else if (Object.keys(patch).length > 0) {
            this.applyCanvasSettings(patch);
        }

        return this.getCanvasStateForAi();
    }

    loadCanvasSettings() {
        const settings = { ...DEFAULT_CANVAS_SETTINGS };

        try {
            const raw = JSON.parse(window.localStorage.getItem(CANVAS_SETTINGS_STORAGE_KEY) || 'null');

            if (raw && typeof raw === 'object') {
                for (const key of ['showTimer', 'showSpread', 'showAsk', 'showBid']) {
                    if (typeof raw[key] === 'boolean') {
                        settings[key] = raw[key];
                    }
                }

                if (isHexColor(raw.upColor)) {
                    settings.upColor = raw.upColor.toLowerCase();
                }

                if (isHexColor(raw.downColor)) {
                    settings.downColor = raw.downColor.toLowerCase();
                }
            }
        } catch (error) {
            // Storage unavailable — use safe defaults.
        }

        this.canvasSettings = settings;
    }

    saveCanvasSettings() {
        try {
            window.localStorage.setItem(CANVAS_SETTINGS_STORAGE_KEY, JSON.stringify(this.canvasSettings));
        } catch (error) {
            // Storage unavailable — settings still apply for this session.
        }
    }

    candleColors() {
        const p = palette(isDark());
        const up = this.canvasSettings.upColor || p.up;
        const down = this.canvasSettings.downColor || p.down;
        const alpha = isDark() ? 0.32 : 0.35;

        return {
            up,
            down,
            volumeUp: rgbaFromHex(up, alpha),
            volumeDown: rgbaFromHex(down, alpha),
        };
    }

    applyCandleColors() {
        if (!this.candleSeries) {
            return;
        }

        const colors = this.candleColors();

        this.candleSeries.applyOptions({
            upColor: colors.up,
            downColor: colors.down,
            wickUpColor: colors.up,
            wickDownColor: colors.down,
        });
        this.volumeSeries?.setData(this.volumeData());
    }

    initCanvasSettings() {
        const popupEl = this.root.querySelector('[data-chart-canvas-settings]');
        const els = {
            popupEl,
            toggles: {},
            presets: popupEl ? Array.from(popupEl.querySelectorAll('[data-chart-canvas-preset]')) : [],
            colorUpEl: popupEl?.querySelector('[data-chart-canvas-color="up"]'),
            colorDownEl: popupEl?.querySelector('[data-chart-canvas-color="down"]'),
            colorUpValueEl: popupEl?.querySelector('[data-chart-canvas-color-value="up"]'),
            colorDownValueEl: popupEl?.querySelector('[data-chart-canvas-color-value="down"]'),
            showLegendEl: popupEl?.querySelector('[data-chart-canvas-setting="showLegend"]'),
            timezoneEl: popupEl?.querySelector('[data-chart-canvas-timezone]'),
            resetEl: popupEl?.querySelector('[data-chart-canvas-reset]'),
        };

        for (const key of ['showTimer', 'showSpread', 'showAsk', 'showBid']) {
            els.toggles[key] = popupEl?.querySelector(`[data-chart-canvas-setting="${key}"]`) || null;
        }

        this.canvasEls = els;

        for (const [key, el] of Object.entries(els.toggles)) {
            el?.addEventListener('change', () => this.applyCanvasSettings({ [key]: el.checked }));
        }

        els.showLegendEl?.addEventListener('change', () => this.setLegendVisible(!!els.showLegendEl.checked));
        els.timezoneEl?.addEventListener('change', () => this.applyTimezoneChoice(els.timezoneEl.value));

        els.presets.forEach((btn) => {
            btn.addEventListener('click', () => {
                const preset = CANDLE_COLOR_PRESETS.find((item) => item.id === btn.dataset.chartCanvasPreset);

                if (preset) {
                    this.applyCanvasSettings({ upColor: preset.up, downColor: preset.down });
                }
            });
        });

        const bindColor = (el, key) => {
            if (!el) {
                return;
            }

            el.addEventListener('input', (event) => this.applyCanvasSettings({ [key]: event.target.value }, { persist: false }));
            el.addEventListener('change', (event) => this.applyCanvasSettings({ [key]: event.target.value }));
        };

        bindColor(els.colorUpEl, 'upColor');
        bindColor(els.colorDownEl, 'downColor');
        els.resetEl?.addEventListener('click', () => this.applyCanvasSettings({ ...DEFAULT_CANVAS_SETTINGS }));
        this.syncCanvasSettingsPanel();
    }

    openCanvasSettings(point = null) {
        const store = window.Alpine?.store?.('popup');

        if (!store) {
            return;
        }

        this.canvasSettingsPoint = point;
        this.populateCanvasTimezoneOptions();
        this.syncCanvasSettingsPanel();
        store.open(CANVAS_SETTINGS_POPUP);
    }

    populateCanvasTimezoneOptions() {
        const select = this.canvasEls?.timezoneEl;

        if (!select) {
            return;
        }

        const entries = this.timezoneEntries();
        const signature = entries.map((entry) => `${entry.value}|${entry.label}|${entry.hint}`).join('\n');

        if (select.dataset.optionsSignature !== signature) {
            select.textContent = '';

            entries.forEach((entry) => {
                const option = document.createElement('option');

                option.value = entry.value;
                option.textContent = `${entry.label} · ${entry.hint}`;
                select.appendChild(option);
            });
            select.dataset.optionsSignature = signature;
        }

        const selected = this.timezone.selectedValue();

        if (select.value !== selected) {
            select.value = selected;
        }
    }

    applyCanvasSettings(patch, { persist = true } = {}) {
        const next = { ...this.canvasSettings };

        for (const key of ['showTimer', 'showSpread', 'showAsk', 'showBid']) {
            if (Object.prototype.hasOwnProperty.call(patch, key)) {
                next[key] = patch[key] !== false;
            }
        }

        for (const key of ['upColor', 'downColor']) {
            if (Object.prototype.hasOwnProperty.call(patch, key)) {
                next[key] = isHexColor(patch[key]) ? patch[key].toLowerCase() : null;
            }
        }

        this.canvasSettings = next;

        if (persist) {
            this.saveCanvasSettings();
        }

        const colorChanged = Object.prototype.hasOwnProperty.call(patch, 'upColor') || Object.prototype.hasOwnProperty.call(patch, 'downColor');
        const quoteChanged = ['showTimer', 'showSpread', 'showAsk', 'showBid'].some((key) => Object.prototype.hasOwnProperty.call(patch, key));

        if (colorChanged) {
            this.applyCandleColors();
        }

        if (quoteChanged) {
            this.applyQuoteVisibility();
        }

        this.syncCanvasSettingsPanel();
    }

    syncCanvasSettingsPanel() {
        const els = this.canvasEls;

        if (!els) {
            return;
        }

        for (const [key, el] of Object.entries(els.toggles)) {
            if (el) {
                el.checked = this.canvasSettings[key] !== false;
            }
        }

        if (els.showLegendEl) {
            els.showLegendEl.checked = !!this.legendVisible;
        }

        this.populateCanvasTimezoneOptions();

        const colors = this.candleColors();

        if (els.colorUpEl && els.colorUpEl.value.toLowerCase() !== colors.up.toLowerCase()) {
            els.colorUpEl.value = colors.up;
        }

        if (els.colorDownEl && els.colorDownEl.value.toLowerCase() !== colors.down.toLowerCase()) {
            els.colorDownEl.value = colors.down;
        }

        if (els.colorUpValueEl) {
            els.colorUpValueEl.textContent = colors.up.toUpperCase();
        }

        if (els.colorDownValueEl) {
            els.colorDownValueEl.textContent = colors.down.toUpperCase();
        }

        els.presets.forEach((btn) => {
            const preset = CANDLE_COLOR_PRESETS.find((item) => item.id === btn.dataset.chartCanvasPreset);
            const active = !!preset
                && preset.up.toLowerCase() === colors.up.toLowerCase()
                && preset.down.toLowerCase() === colors.down.toLowerCase();

            btn.setAttribute('aria-pressed', active ? 'true' : 'false');
        });
    }

    // ---------------------------------------------------------------- drawing properties (Step 10)

    initDrawingProperties() {
        const popupEl = this.root.querySelector('[data-chart-props-popup]');
        const paletteEl = popupEl?.querySelector('[data-chart-prop-palette]');

        this.propEls = {
            popupEl,
            toolEl: popupEl?.querySelector('[data-chart-prop-tool]'),
            emptyEl: popupEl?.querySelector('[data-chart-prop-empty]'),
            sections: popupEl ? Array.from(popupEl.querySelectorAll('[data-chart-prop-section]')) : [],
            paletteEl,
            swatches: [],
            colorValueEl: popupEl?.querySelector('[data-chart-prop-color-value]'),
            colorCustomEl: popupEl?.querySelector('[data-chart-prop-color-custom]'),
            widthBtns: popupEl ? Array.from(popupEl.querySelectorAll('[data-chart-prop-width]')) : [],
            fillEl: popupEl?.querySelector('[data-chart-prop-fill]'),
            lineTextEl: popupEl?.querySelector('[data-chart-prop-line-text]'),
            lineTextAlignBtns: popupEl ? Array.from(popupEl.querySelectorAll('[data-chart-prop-text-align]')) : [],
            rectExtendLeftEl: popupEl?.querySelector('[data-chart-prop-extend-left]'),
            rectExtendRightEl: popupEl?.querySelector('[data-chart-prop-extend-right]'),
            rectShowPriceLabelsEl: popupEl?.querySelector('[data-chart-prop-show-price-labels]'),
            rangeAutoColorEl: popupEl?.querySelector('[data-chart-prop-range-auto-color]'),
            rangeShowDiagonalEl: popupEl?.querySelector('[data-chart-prop-range-show-diagonal]'),
            rangeShowLabelEl: popupEl?.querySelector('[data-chart-prop-range-show-label]'),
            rangeLabelPositionBtns: popupEl ? Array.from(popupEl.querySelectorAll('[data-chart-prop-range-label-position]')) : [],
            rangeLabelEl: popupEl?.querySelector('[data-chart-prop-range-label]'),
            rangeShowPercentEl: popupEl?.querySelector('[data-chart-prop-range-show-percent]'),
            rangeShowPointsEl: popupEl?.querySelector('[data-chart-prop-range-show-points]'),
            rangeShowPriceDiffEl: popupEl?.querySelector('[data-chart-prop-range-show-price-diff]'),
            rangeShowBarsEl: popupEl?.querySelector('[data-chart-prop-range-show-bars]'),
            rangeShowDurationEl: popupEl?.querySelector('[data-chart-prop-range-show-duration]'),
            textEl: popupEl?.querySelector('[data-chart-prop-text]'),
            fontSizeEl: popupEl?.querySelector('[data-chart-prop-fontsize]'),
            fontSizeValueEl: popupEl?.querySelector('[data-chart-prop-fontsize-value]'),
            pointsEl: popupEl?.querySelector('[data-chart-prop-points]'),
            pointInputs: [],
            coordSignature: null,
            qtyEl: popupEl?.querySelector('[data-chart-prop-qty]'),
            pricePerQtyEl: popupEl?.querySelector('[data-chart-prop-price-per-qty]'),
            leverageEl: popupEl?.querySelector('[data-chart-prop-leverage]'),
            positionValueEl: popupEl?.querySelector('[data-chart-prop-position-value]'),
            marginValueEl: popupEl?.querySelector('[data-chart-prop-margin-value]'),
            rrListEl: popupEl?.querySelector('[data-chart-prop-rr-list]'),
            rrInputEl: popupEl?.querySelector('[data-chart-prop-rr-input]'),
            rrAddBtn: popupEl?.querySelector('[data-chart-prop-rr-add]'),
            rrErrorEl: popupEl?.querySelector('[data-chart-prop-rr-error]'),
            rrValueEl: popupEl?.querySelector('[data-chart-prop-rr-value]'),
            slModeBtns: popupEl ? Array.from(popupEl.querySelectorAll('[data-chart-prop-sl-mode]')) : [],
            tpModeBtns: popupEl ? Array.from(popupEl.querySelectorAll('[data-chart-prop-tp-mode]')) : [],
            slValueEl: popupEl?.querySelector('[data-chart-prop-sl-value]'),
            tpValueEl: popupEl?.querySelector('[data-chart-prop-tp-value]'),
            slHintEl: popupEl?.querySelector('[data-chart-prop-sl-hint]'),
            tpHintEl: popupEl?.querySelector('[data-chart-prop-tp-hint]'),
            showLabelsEl: popupEl?.querySelector('[data-chart-prop-show-labels]'),
            showAxisLabelsEl: popupEl?.querySelector('[data-chart-prop-show-axis-labels]'),
            pinPriceEl: popupEl?.querySelector('[data-chart-prop-pin-price]'),
            pinDateEl: popupEl?.querySelector('[data-chart-prop-pin-date]'),
            pinTimeEl: popupEl?.querySelector('[data-chart-prop-pin-time]'),
            pinPaletteEl: popupEl?.querySelector('[data-chart-prop-pin-palette]'),
            pinSwatches: [],
            pinColorValueEl: popupEl?.querySelector('[data-chart-prop-pin-color-value]'),
            pinColorCustomEl: popupEl?.querySelector('[data-chart-prop-pin-color-custom]'),
            pinPositionBtns: popupEl ? Array.from(popupEl.querySelectorAll('[data-chart-prop-pin-position]')) : [],
            pinHLineEl: popupEl?.querySelector('[data-chart-prop-pin-hline]'),
            pinVLineEl: popupEl?.querySelector('[data-chart-prop-pin-vline]'),
            pinHColorEl: popupEl?.querySelector('[data-chart-prop-pin-hcolor]'),
            pinVColorEl: popupEl?.querySelector('[data-chart-prop-pin-vcolor]'),
            pinHColorValueEl: popupEl?.querySelector('[data-chart-prop-pin-hcolor-value]'),
            pinVColorValueEl: popupEl?.querySelector('[data-chart-prop-pin-vcolor-value]'),
            fibCountEl: popupEl?.querySelector('[data-chart-prop-fib-count]'),
            fibLevelsEl: popupEl?.querySelector('[data-chart-prop-fib-levels]'),
            fibInputEl: popupEl?.querySelector('[data-chart-prop-fib-input]'),
            fibAddBtn: popupEl?.querySelector('[data-chart-prop-fib-add]'),
            fibErrorEl: popupEl?.querySelector('[data-chart-prop-fib-error]'),
            resetBtn: popupEl?.querySelector('[data-chart-prop-reset]'),
        };

        const els = this.propEls;

        const buildSwatches = (container, dataKey, labelPrefix) => {
            if (!container) {
                return [];
            }

            container.textContent = '';

            return COLOR_PALETTE.map((color) => {
                const btn = document.createElement('button');

                btn.type = 'button';
                btn.className = 'chart-prop-swatch';
                btn.dataset[dataKey] = color;
                btn.style.setProperty('--swatch', color);
                btn.title = color.toUpperCase();
                btn.setAttribute('aria-label', `${labelPrefix} ${color}`);
                btn.setAttribute('aria-pressed', 'false');
                container.appendChild(btn);

                return btn;
            });
        };

        els.swatches = buildSwatches(paletteEl, 'chartPropColor', 'Color');
        els.pinSwatches = buildSwatches(els.pinPaletteEl, 'chartPropPinColor', 'Info box color');

        paletteEl?.addEventListener('click', (event) => {
            const btn = event.target.closest('[data-chart-prop-color]');

            if (btn) {
                const color = btn.dataset.chartPropColor;
                const patch = { color };

                if (this.engine?.selected?.tool === 'price_range') {
                    patch.autoColor = false;
                }

                this.engine?.applySelectedSettings(patch);
            }
        });

        els.pinPaletteEl?.addEventListener('click', (event) => {
            const btn = event.target.closest('[data-chart-prop-pin-color]');

            if (btn) {
                this.engine?.applySelectedSettings({ labelBg: btn.dataset.chartPropPinColor });
            }
        });

        els.pinColorCustomEl?.addEventListener('input', (event) => {
            this.updatePinColorReadout(event.target.value);
            this.engine?.previewSelectedSettings({ labelBg: event.target.value });
        });
        els.pinColorCustomEl?.addEventListener('change', (event) => {
            this.engine?.applySelectedSettings({ labelBg: event.target.value });
        });

        els.pinPositionBtns.forEach((btn) => {
            btn.addEventListener('click', () => {
                this.engine?.applySelectedSettings({ labelPosition: btn.dataset.chartPropPinPosition });
            });
        });

        els.pinHLineEl?.addEventListener('change', (event) => {
            this.engine?.applySelectedSettings({ showHLine: event.target.checked });
        });
        els.pinVLineEl?.addEventListener('change', (event) => {
            this.engine?.applySelectedSettings({ showVLine: event.target.checked });
        });
        els.pinHColorEl?.addEventListener('input', (event) => {
            this.updatePinLineColorReadout('h', event.target.value);
            this.engine?.previewSelectedSettings({ hLineColor: event.target.value });
        });
        els.pinHColorEl?.addEventListener('change', (event) => {
            this.engine?.applySelectedSettings({ hLineColor: event.target.value });
        });
        els.pinVColorEl?.addEventListener('input', (event) => {
            this.updatePinLineColorReadout('v', event.target.value);
            this.engine?.previewSelectedSettings({ vLineColor: event.target.value });
        });
        els.pinVColorEl?.addEventListener('change', (event) => {
            this.engine?.applySelectedSettings({ vLineColor: event.target.value });
        });

        els.colorCustomEl?.addEventListener('input', (event) => {
            this.updateColorReadout(event.target.value);

            const patch = { color: event.target.value };

            if (this.engine?.selected?.tool === 'price_range') {
                patch.autoColor = false;
            }

            this.engine?.previewSelectedSettings(patch);
        });
        els.colorCustomEl?.addEventListener('change', (event) => {
            const patch = { color: event.target.value };

            if (this.engine?.selected?.tool === 'price_range') {
                patch.autoColor = false;
            }

            this.engine?.applySelectedSettings(patch);
        });

        els.widthBtns.forEach((btn) => {
            btn.addEventListener('click', () => {
                this.engine?.applySelectedSettings({ width: Number(btn.dataset.chartPropWidth) });
            });
        });

        els.fillEl?.addEventListener('change', (event) => {
            this.engine?.applySelectedSettings({ fill: event.target.checked });
        });

        els.lineTextEl?.addEventListener('change', (event) => {
            this.engine?.applySelectedSettings({ text: String(event.target.value || '').trim() });
        });
        els.lineTextAlignBtns.forEach((btn) => {
            btn.addEventListener('click', () => {
                this.engine?.applySelectedSettings({ textAlign: btn.dataset.chartPropTextAlign });
            });
        });

        els.rectExtendLeftEl?.addEventListener('change', (event) => {
            this.engine?.applySelectedSettings({ extendLeft: event.target.checked });
        });
        els.rectExtendRightEl?.addEventListener('change', (event) => {
            this.engine?.applySelectedSettings({ extendRight: event.target.checked });
        });
        els.rectShowPriceLabelsEl?.addEventListener('change', (event) => {
            this.engine?.applySelectedSettings({ showPriceLabels: event.target.checked });
        });

        els.rangeAutoColorEl?.addEventListener('change', (event) => {
            this.engine?.applySelectedSettings({ autoColor: event.target.checked });
        });
        els.rangeShowDiagonalEl?.addEventListener('change', (event) => {
            this.engine?.applySelectedSettings({ showDiagonal: event.target.checked });
        });
        els.rangeShowLabelEl?.addEventListener('change', (event) => {
            this.engine?.applySelectedSettings({ showLabel: event.target.checked });
        });
        els.rangeLabelPositionBtns.forEach((btn) => {
            btn.addEventListener('click', () => {
                this.engine?.applySelectedSettings({ labelPosition: btn.dataset.chartPropRangeLabelPosition });
            });
        });
        els.rangeLabelEl?.addEventListener('change', (event) => {
            this.engine?.applySelectedSettings({ label: String(event.target.value || '').trim().slice(0, 80) });
        });
        els.rangeShowPercentEl?.addEventListener('change', (event) => {
            this.engine?.applySelectedSettings({ showPercent: event.target.checked });
        });
        els.rangeShowPointsEl?.addEventListener('change', (event) => {
            this.engine?.applySelectedSettings({ showPoints: event.target.checked });
        });
        els.rangeShowPriceDiffEl?.addEventListener('change', (event) => {
            this.engine?.applySelectedSettings({ showPriceDiff: event.target.checked });
        });
        els.rangeShowBarsEl?.addEventListener('change', (event) => {
            this.engine?.applySelectedSettings({ showBars: event.target.checked });
        });
        els.rangeShowDurationEl?.addEventListener('change', (event) => {
            this.engine?.applySelectedSettings({ showDuration: event.target.checked });
        });

        els.pinPriceEl?.addEventListener('change', (event) => {
            this.engine?.applySelectedSettings({ showPrice: event.target.checked });
        });
        els.pinDateEl?.addEventListener('change', (event) => {
            this.engine?.applySelectedSettings({ showDate: event.target.checked });
        });
        els.pinTimeEl?.addEventListener('change', (event) => {
            this.engine?.applySelectedSettings({ showTime: event.target.checked });
        });

        els.fibLevelsEl?.addEventListener('click', (event) => {
            const chip = event.target.closest('[data-chart-prop-fib-remove]');

            if (chip) {
                this.removeFibLevel(Number(chip.dataset.chartPropFibRemove));
            }
        });
        els.fibAddBtn?.addEventListener('click', () => this.addFibLevelFromInput());
        els.fibInputEl?.addEventListener('keydown', (event) => {
            if (event.key === 'Enter') {
                event.preventDefault();
                this.addFibLevelFromInput();
            }
        });
        els.fibInputEl?.addEventListener('input', () => this.setFibError(''));

        els.showLabelsEl?.addEventListener('change', (event) => {
            this.engine?.applySelectedSettings({ showLabels: event.target.checked });
        });
        els.showAxisLabelsEl?.addEventListener('change', (event) => {
            this.engine?.applySelectedSettings({ showAxisLabels: event.target.checked });
        });

        els.textEl?.addEventListener('change', (event) => {
            const value = event.target.value.trim();

            if (!value) {
                this.syncPropsPanel();

                return;
            }

            this.engine?.applySelectedSettings({ text: value });
        });

        els.fontSizeEl?.addEventListener('input', (event) => {
            const size = Number(event.target.value);

            this.updateFontSizeReadout(size);
            this.engine?.previewSelectedSettings({ fontSize: size });
        });
        els.fontSizeEl?.addEventListener('change', (event) => {
            this.engine?.applySelectedSettings({ fontSize: Number(event.target.value) });
        });

        els.resetBtn?.addEventListener('click', () => {
            this.setFibError('');
            this.setRrError('');
            this.engine?.resetSelectedSettings();
        });

        els.qtyEl?.addEventListener('change', (event) => this.commitPositionQty(event.target));
        els.pricePerQtyEl?.addEventListener('change', (event) => this.commitPositionEntryPrice(event.target));
        els.leverageEl?.addEventListener('change', (event) => this.commitPositionLeverage(event.target));

        els.rrListEl?.addEventListener('click', (event) => {
            const removeBtn = event.target.closest('[data-chart-prop-rr-remove]');

            if (removeBtn) {
                event.preventDefault();
                event.stopPropagation();
                this.removeRrShortcut(Number(removeBtn.dataset.chartPropRrRemove));

                return;
            }

            const btn = event.target.closest('[data-chart-prop-rr]');

            if (btn) {
                this.applyPositionRR(Number(btn.dataset.chartPropRr));
            }
        });
        els.rrAddBtn?.addEventListener('click', () => this.addRrShortcutFromInput());
        els.rrInputEl?.addEventListener('keydown', (event) => {
            if (event.key === 'Enter') {
                event.preventDefault();
                this.addRrShortcutFromInput();
            }
        });
        els.rrInputEl?.addEventListener('input', () => this.setRrError(''));

        els.slModeBtns.forEach((btn) => {
            btn.addEventListener('click', () => this.setPositionMode('slMode', btn.dataset.chartPropSlMode));
        });

        els.tpModeBtns.forEach((btn) => {
            btn.addEventListener('click', () => this.setPositionMode('tpMode', btn.dataset.chartPropTpMode));
        });

        els.slValueEl?.addEventListener('change', (event) => this.commitPositionLevel('stop', event.target));
        els.tpValueEl?.addEventListener('change', (event) => this.commitPositionLevel('target', event.target));

        this.onPopupClosed = (event) => {
            if (event.detail !== DRAW_PROPS_POPUP || !this.propsOpen) {
                return;
            }

            this.propsOpen = false;
            this.engine?.commitSelectedSettings();
            this.applyQuickEdit();
        };
        window.addEventListener('popup-closed', this.onPopupClosed);
    }


    /**
     * Floating drawing-actions pill for the selected drawing. Its anchor only signals that
     * something is selected — the pill itself always sits at the bottom centre of the chart,
     * so it shows up in the same spot for every tool instead of chasing the drawing around.
     */
    positionQuickEdit(rect) {
        this.quickEditRect = rect;
        this.applyQuickEdit();
    }

    applyQuickEdit() {
        const bar = this.quickEditBar;

        if (!bar) {
            return;
        }

        const hidden = !this.quickEditRect || this.propsOpen;
        const wrap = bar.parentElement;
        const key = hidden ? '' : `${wrap.clientWidth}x${wrap.clientHeight}`;

        if (key === this.quickEditKey) {
            return;
        }

        this.quickEditKey = key;

        if (hidden) {
            bar.classList.add('hidden');
            bar.classList.remove('flex');

            return;
        }

        bar.classList.remove('hidden');
        bar.classList.add('flex');
        this.placeQuickEdit();
    }

    placeQuickEdit() {
        const bar = this.quickEditBar;

        if (!bar) {
            return;
        }

        const wrapRect = bar.parentElement.getBoundingClientRect();
        const width = bar.offsetWidth || 92;
        const height = bar.offsetHeight || 32;
        const axisHeight = this.chart?.timeScale?.().height?.() || 28;
        let left = (wrapRect.width - width) / 2;
        let top = wrapRect.height - height - axisHeight - 8;

        // Narrow screens: the bottom-centre actions pill would sit on top of the view controls — lift it above them.
        const controlsRect = this.viewControlsEl?.getBoundingClientRect();

        if (controlsRect && controlsRect.width > 0) {
            const cLeft = controlsRect.left - wrapRect.left;
            const cRight = controlsRect.right - wrapRect.left;
            const cTop = controlsRect.top - wrapRect.top;

            if (left < cRight + 6 && left + width > cLeft - 6 && top + height > cTop - 6) {
                top = cTop - height - 6;
            }
        }

        bar.style.left = `${Math.round(Math.max(4, Math.min(left, Math.max(4, wrapRect.width - width - 4))))}px`;
        bar.style.top = `${Math.round(Math.max(4, top))}px`;
    }

    openDrawingProperties() {
        const drawing = this.engine?.selected;

        if (!drawing || !this.propEls?.popupEl) {
            return;
        }

        if (drawing.settings?.locked === true) {
            this.showDrawToast('Drawing locked hai — pehle unlock karo.');

            return;
        }

        const store = window.Alpine?.store?.('popup');

        if (!store) {
            return;
        }

        this.fibDrawingId = null;
        this.setRrError('');
        this.propsOpen = true;
        this.syncPropsPanel();
        store.open(DRAW_PROPS_POPUP);
        this.applyQuickEdit();
    }

    closeDrawingProperties() {
        const store = window.Alpine?.store?.('popup');

        if (store?.isOpen?.(DRAW_PROPS_POPUP)) {
            store.close(DRAW_PROPS_POPUP);
        } else {
            this.propsOpen = false;
        }
    }

    syncPropsPanel() {
        const els = this.propEls;
        const drawing = this.engine?.selected;

        if (!els?.popupEl || !drawing) {
            return;
        }

        const caps = styleCapabilities(drawing.tool);
        const def = toolDef(drawing.tool);
        const hasStyle = Object.values(caps).some(Boolean);
        const coordRows = coordinateRows(drawing.tool);

        if (els.toolEl) {
            els.toolEl.textContent = def?.label || drawing.tool;
        }

        els.sections.forEach((section) => {
            const key = section.dataset.chartPropSection;

            section.hidden = key === 'coordinates' ? coordRows.length === 0 : !caps[key];
        });

        if (coordRows.length > 0) {
            this.syncCoordRows(drawing, coordRows);
        }

        if (caps.position) {
            this.syncPositionSection(drawing);
        }

        if (caps.fib) {
            this.syncFibSection(drawing);
        }

        if (caps.range) {
            this.syncRangeSection(drawing);
        }

        if (els.emptyEl) {
            els.emptyEl.hidden = hasStyle;
        }

        if (els.resetBtn) {
            els.resetBtn.hidden = !hasStyle;
        }

        const color = drawingColor(drawing).toLowerCase();

        els.swatches.forEach((btn) => {
            btn.setAttribute('aria-pressed', btn.dataset.chartPropColor === color ? 'true' : 'false');
        });
        if (els.colorCustomEl && els.colorCustomEl.value.toLowerCase() !== color) {
            els.colorCustomEl.value = color;
        }
        this.updateColorReadout(color);

        const width = clamp(Number(drawing.settings?.width) || def?.width || 2, 1, 4);

        els.widthBtns.forEach((btn) => {
            btn.setAttribute('aria-pressed', Number(btn.dataset.chartPropWidth) === width ? 'true' : 'false');
        });

        if (els.fillEl) {
            els.fillEl.checked = drawing.settings?.fill !== false;
        }

        if (els.lineTextEl && document.activeElement !== els.lineTextEl) {
            els.lineTextEl.value = drawing.settings?.text || '';
        }

        const textAlign = ['left', 'center', 'right'].includes(drawing.settings?.textAlign) ? drawing.settings.textAlign : 'right';

        els.lineTextAlignBtns.forEach((btn) => {
            btn.setAttribute('aria-pressed', btn.dataset.chartPropTextAlign === textAlign ? 'true' : 'false');
        });

        if (els.rectExtendLeftEl) {
            els.rectExtendLeftEl.checked = drawing.settings?.extendLeft === true;
        }

        if (els.rectExtendRightEl) {
            els.rectExtendRightEl.checked = drawing.settings?.extendRight === true;
        }

        if (els.rectShowPriceLabelsEl) {
            els.rectShowPriceLabelsEl.checked = drawing.settings?.showPriceLabels !== false;
        }

        if (els.showLabelsEl) {
            els.showLabelsEl.checked = drawing.settings?.showLabels !== false;
        }

        if (els.showAxisLabelsEl) {
            els.showAxisLabelsEl.checked = drawing.settings?.showAxisLabels !== false;
        }

        if (els.pinPriceEl) {
            els.pinPriceEl.checked = drawing.settings?.showPrice !== false;
        }

        if (els.pinDateEl) {
            els.pinDateEl.checked = drawing.settings?.showDate !== false;
        }

        if (els.pinTimeEl) {
            els.pinTimeEl.checked = drawing.settings?.showTime !== false;
        }

        const pinBg = /^#[0-9a-fA-F]{6}$/.test(drawing.settings?.labelBg || '') ? drawing.settings.labelBg.toLowerCase() : '#0f172a';

        els.pinSwatches.forEach((btn) => {
            btn.setAttribute('aria-pressed', btn.dataset.chartPropPinColor.toLowerCase() === pinBg ? 'true' : 'false');
        });

        if (els.pinColorCustomEl && els.pinColorCustomEl.value.toLowerCase() !== pinBg) {
            els.pinColorCustomEl.value = pinBg;
        }

        this.updatePinColorReadout(pinBg);

        const pinPosition = ['top', 'right', 'bottom', 'left'].includes(drawing.settings?.labelPosition) ? drawing.settings.labelPosition : 'top';

        els.pinPositionBtns.forEach((btn) => {
            btn.setAttribute('aria-pressed', btn.dataset.chartPropPinPosition === pinPosition ? 'true' : 'false');
        });

        if (els.pinHLineEl) {
            els.pinHLineEl.checked = drawing.settings?.showHLine === true;
        }

        if (els.pinVLineEl) {
            els.pinVLineEl.checked = drawing.settings?.showVLine === true;
        }

        const hLineColor = /^#[0-9a-fA-F]{6}$/.test(drawing.settings?.hLineColor || '') ? drawing.settings.hLineColor.toLowerCase() : '#64748b';
        const vLineColor = /^#[0-9a-fA-F]{6}$/.test(drawing.settings?.vLineColor || '') ? drawing.settings.vLineColor.toLowerCase() : '#64748b';

        if (els.pinHColorEl && els.pinHColorEl.value.toLowerCase() !== hLineColor) {
            els.pinHColorEl.value = hLineColor;
        }

        if (els.pinVColorEl && els.pinVColorEl.value.toLowerCase() !== vLineColor) {
            els.pinVColorEl.value = vLineColor;
        }

        this.updatePinLineColorReadout('h', hLineColor);
        this.updatePinLineColorReadout('v', vLineColor);

        if (els.textEl && document.activeElement !== els.textEl) {
            els.textEl.value = drawing.settings?.text || '';
        }

        const fontSize = clamp(Number(drawing.settings?.fontSize) || DEFAULT_FONT_SIZE, 10, 32);

        if (els.fontSizeEl && document.activeElement !== els.fontSizeEl) {
            els.fontSizeEl.value = String(fontSize);
        }
        this.updateFontSizeReadout(fontSize);
    }

    syncRangeSection(drawing) {
        const els = this.propEls;

        if (!els) {
            return;
        }

        const settings = drawing.settings || {};

        if (els.rangeAutoColorEl) {
            els.rangeAutoColorEl.checked = settings.autoColor !== false;
        }

        if (els.rangeShowDiagonalEl) {
            els.rangeShowDiagonalEl.checked = settings.showDiagonal !== false;
        }

        if (els.rangeShowLabelEl) {
            els.rangeShowLabelEl.checked = settings.showLabel !== false;
        }

        const labelPosition = ['top', 'inside', 'bottom'].includes(settings.labelPosition) ? settings.labelPosition : 'top';

        els.rangeLabelPositionBtns.forEach((btn) => {
            btn.setAttribute('aria-pressed', btn.dataset.chartPropRangeLabelPosition === labelPosition ? 'true' : 'false');
        });

        if (els.rangeLabelEl && document.activeElement !== els.rangeLabelEl) {
            els.rangeLabelEl.value = settings.label || '';
        }

        if (els.rangeShowPercentEl) {
            els.rangeShowPercentEl.checked = settings.showPercent !== false;
        }

        if (els.rangeShowPointsEl) {
            els.rangeShowPointsEl.checked = settings.showPoints !== false;
        }

        if (els.rangeShowPriceDiffEl) {
            els.rangeShowPriceDiffEl.checked = settings.showPriceDiff !== false;
        }

        if (els.rangeShowBarsEl) {
            els.rangeShowBarsEl.checked = settings.showBars !== false;
        }

        if (els.rangeShowDurationEl) {
            els.rangeShowDurationEl.checked = settings.showDuration !== false;
        }
    }

    formatFibLevel(level) {
        const rounded = Math.round(Number(level) * 1e6) / 1e6;

        return Number.isFinite(rounded) ? String(rounded) : '';
    }

    setFibError(message) {
        const errorEl = this.propEls?.fibErrorEl;

        if (errorEl) {
            errorEl.textContent = message || '';
        }
    }

    syncFibSection(drawing) {
        const els = this.propEls;

        if (!els?.fibLevelsEl) {
            return;
        }

        this.setFibError('');

        if (this.fibDrawingId !== drawing.id) {
            this.fibDrawingId = drawing.id;

            if (els.fibInputEl) {
                els.fibInputEl.value = '';
            }
        }

        const levels = fibLevelsFor(drawing.settings);
        els.fibLevelsEl.textContent = '';

        levels.forEach((level) => {
            const label = this.formatFibLevel(level);
            const chip = document.createElement('button');

            chip.type = 'button';
            chip.className = 'chart-prop-fib-chip';
            chip.dataset.chartPropFibRemove = String(level);
            chip.title = `Remove level ${label}`;
            chip.setAttribute('aria-label', `Remove Fibonacci level ${label}`);

            const text = document.createElement('span');
            text.textContent = label;

            const remove = document.createElement('span');
            remove.className = 'chart-prop-fib-x';
            remove.setAttribute('aria-hidden', 'true');
            remove.textContent = '×';

            chip.append(text, remove);
            els.fibLevelsEl.appendChild(chip);
        });

        if (els.fibCountEl) {
            els.fibCountEl.textContent = `${levels.length} ${levels.length === 1 ? 'level' : 'levels'}`;
        }
    }

    addFibLevelFromInput() {
        const drawing = this.engine?.selected;

        if (!drawing || drawing.tool !== 'fib_retracement') {
            return;
        }

        const input = this.propEls?.fibInputEl;
        const raw = String(input?.value ?? '').trim().replace(',', '.');

        if (raw === '') {
            this.setFibError('Enter a level first.');

            return;
        }

        const value = Number(raw);

        if (!Number.isFinite(value)) {
            this.setFibError('Enter a valid number.');

            return;
        }

        if (value < -FIB_LEVEL_LIMIT || value > FIB_LEVEL_LIMIT) {
            this.setFibError(`Level must be between -${FIB_LEVEL_LIMIT} and ${FIB_LEVEL_LIMIT}.`);

            return;
        }

        const level = Math.round(value * 1e6) / 1e6;
        const current = fibLevelsFor(drawing.settings);

        if (current.some((existing) => Math.abs(existing - level) < 1e-6)) {
            this.setFibError(`${this.formatFibLevel(level)} is already in the list.`);

            return;
        }

        if (current.length >= FIB_MAX_LEVELS) {
            this.setFibError(`You can add up to ${FIB_MAX_LEVELS} levels.`);

            return;
        }

        this.setFibError('');
        this.engine.applySelectedSettings({ fibLevels: [...current, level].sort((a, b) => a - b) });

        if (input) {
            input.value = '';
            input.focus();
        }
    }

    removeFibLevel(level) {
        const drawing = this.engine?.selected;

        if (!drawing || drawing.tool !== 'fib_retracement') {
            return;
        }

        const current = fibLevelsFor(drawing.settings);

        if (current.length <= FIB_MIN_LEVELS) {
            this.setFibError('At least one Fibonacci level is required.');

            return;
        }

        const next = current.filter((existing) => Math.abs(existing - level) >= 1e-6);

        if (next.length === current.length) {
            return;
        }

        this.setFibError('');
        this.engine.applySelectedSettings({ fibLevels: next });
    }

    loadPositionRrShortcuts() {
        try {
            const raw = JSON.parse(window.localStorage.getItem(POSITION_RR_STORAGE_KEY) || 'null');

            if (Array.isArray(raw)) {
                const clean = [];

                for (const item of raw) {
                    const value = Number(item);

                    if (!Number.isFinite(value) || value <= 0 || value > 1000) {
                        continue;
                    }

                    const rounded = Math.round(value * 100) / 100;

                    if (rounded > 0 && !clean.some((existing) => Math.abs(existing - rounded) < 1e-9)) {
                        clean.push(rounded);
                    }
                }

                if (clean.length > 0) {
                    return clean.sort((a, b) => a - b).slice(0, MAX_POSITION_RR_SHORTCUTS);
                }
            }
        } catch (error) {
            // Storage unavailable or malformed — use default shortcuts.
        }

        return [...DEFAULT_POSITION_RR_SHORTCUTS];
    }

    persistPositionRrShortcuts() {
        try {
            window.localStorage.setItem(POSITION_RR_STORAGE_KEY, JSON.stringify(this.rrShortcuts));
        } catch (error) {
            // Storage unavailable — shortcuts remain session-only.
        }
    }

    setRrError(message) {
        if (this.propEls?.rrErrorEl) {
            this.propEls.rrErrorEl.textContent = message || '';
        }
    }

    renderPositionRrShortcuts(m = null) {
        const list = this.propEls?.rrListEl;

        if (!list) {
            return;
        }

        list.textContent = '';

        this.rrShortcuts.forEach((ratio) => {
            const label = formatPositionRatio(ratio);
            const active = !!m && m.risk > 0 && Math.abs(m.ratio - ratio) < 0.005;
            const wrap = document.createElement('span');
            const btn = document.createElement('button');
            const remove = document.createElement('button');

            wrap.className = 'chart-prop-rr-wrap';

            btn.type = 'button';
            btn.className = 'chart-prop-rr';
            btn.dataset.chartPropRr = String(ratio);
            btn.textContent = `1:${label}`;
            btn.title = `Set target at 1:${label} risk`;
            btn.setAttribute('aria-label', `Set target at 1:${label} risk`);
            btn.setAttribute('aria-pressed', active ? 'true' : 'false');

            remove.type = 'button';
            remove.className = 'chart-prop-rr-remove';
            remove.dataset.chartPropRrRemove = String(ratio);
            remove.textContent = '×';
            remove.title = `Remove 1:${label} shortcut`;
            remove.setAttribute('aria-label', `Remove risk reward shortcut 1:${label}`);

            wrap.append(btn, remove);
            list.appendChild(wrap);
        });
    }

    addRrShortcutFromInput() {
        const input = this.propEls?.rrInputEl;
        const raw = String(input?.value ?? '').trim().replace(',', '.');

        if (raw === '') {
            this.setRrError('Enter an R:R ratio first.');

            return;
        }

        const value = Number(raw);

        if (!Number.isFinite(value) || value <= 0 || value > 1000) {
            this.setRrError('R:R shortcut 0 se bada aur 1000 ya kam hona chahiye.');

            return;
        }

        const ratio = Math.round(value * 100) / 100;

        if (ratio <= 0) {
            this.setRrError('Enter a valid R:R ratio.');

            return;
        }

        if (this.rrShortcuts.some((existing) => Math.abs(existing - ratio) < 1e-9)) {
            this.setRrError(`1:${formatPositionRatio(ratio)} already shortcut list me hai.`);

            return;
        }

        if (this.rrShortcuts.length >= MAX_POSITION_RR_SHORTCUTS) {
            this.setRrError(`Max ${MAX_POSITION_RR_SHORTCUTS} shortcuts allowed hain.`);

            return;
        }

        this.rrShortcuts = [...this.rrShortcuts, ratio].sort((a, b) => a - b);
        this.persistPositionRrShortcuts();
        this.setRrError('');

        if (input) {
            input.value = '';
            input.focus();
        }

        const drawing = this.engine?.selected;
        const m = drawing && isPositionTool(drawing.tool) ? positionMetrics(drawing.tool, drawing.points, drawing.settings) : null;
        this.renderPositionRrShortcuts(m);
    }

    removeRrShortcut(ratio) {
        const next = this.rrShortcuts.filter((existing) => Math.abs(existing - Number(ratio)) >= 1e-9);

        if (next.length === 0) {
            this.setRrError('At least one R:R shortcut rakho — default 1:1, 1:2, 1:3, 1:4.');

            return;
        }

        this.rrShortcuts = next;
        this.persistPositionRrShortcuts();
        this.setRrError('');

        const drawing = this.engine?.selected;
        const m = drawing && isPositionTool(drawing.tool) ? positionMetrics(drawing.tool, drawing.points, drawing.settings) : null;
        this.renderPositionRrShortcuts(m);
    }

    formatPositionInputNumber(value) {
        const n = Number(value);

        if (!Number.isFinite(n) || n <= 0) {
            return '';
        }

        return n.toFixed(8).replace(/\.?0+$/, '');
    }

    formatPositionPrice(value) {
        const n = Number(value);

        return Number.isFinite(n) && n > 0 ? n.toFixed(Math.max(0, Number(this.digits) || 0)) : '';
    }

    syncPositionSection(drawing) {
        const els = this.propEls;
        const m = positionMetrics(drawing.tool, drawing.points, drawing.settings);

        if (!els || !m) {
            return;
        }

        if (els.qtyEl && document.activeElement !== els.qtyEl) {
            els.qtyEl.value = this.formatPositionInputNumber(m.qty);
        }

        if (els.pricePerQtyEl && document.activeElement !== els.pricePerQtyEl) {
            els.pricePerQtyEl.value = this.formatPositionPrice(m.entryPrice);
        }

        if (els.leverageEl && document.activeElement !== els.leverageEl) {
            els.leverageEl.value = String(Number(m.leverage.toFixed(2)));
        }

        if (els.positionValueEl) {
            els.positionValueEl.textContent = formatMoney(m.positionValue);
        }

        if (els.marginValueEl) {
            els.marginValueEl.textContent = formatMoney(m.margin);
        }

        this.renderPositionRrShortcuts(m);

        if (els.rrValueEl) {
            els.rrValueEl.textContent = m.risk > 0 ? `1 : ${m.ratio.toFixed(2)}` : '—';
        }

        els.slModeBtns.forEach((btn) => {
            btn.setAttribute('aria-pressed', btn.dataset.chartPropSlMode === m.slMode ? 'true' : 'false');
        });
        els.tpModeBtns.forEach((btn) => {
            btn.setAttribute('aria-pressed', btn.dataset.chartPropTpMode === m.tpMode ? 'true' : 'false');
        });

        if (els.slValueEl && document.activeElement !== els.slValueEl) {
            els.slValueEl.value = this.formatPositionValue(valueFromDistance(m.risk, m.slMode, m.entryPrice, m.qty), m.slMode);
        }

        if (els.tpValueEl && document.activeElement !== els.tpValueEl) {
            els.tpValueEl.value = this.formatPositionValue(valueFromDistance(m.reward, m.tpMode, m.entryPrice, m.qty), m.tpMode);
        }

        if (els.slHintEl) {
            els.slHintEl.textContent = `SL @ ${m.stopPrice.toFixed(this.digits)} · ${m.riskPct.toFixed(2)}% · P&L ${formatMoney(-m.riskAmount)} · ROI -${formatPositionPct(m.riskRoiPct)}%`;
        }

        if (els.tpHintEl) {
            els.tpHintEl.textContent = `TP @ ${m.targetPrice.toFixed(this.digits)} · ${m.rewardPct.toFixed(2)}% · P&L ${formatMoney(m.rewardAmount)} · ROI +${formatPositionPct(m.rewardRoiPct)}%`;
        }
    }

    commitPositionQty(input) {
        const drawing = this.engine?.selected;

        if (!drawing || !isPositionTool(drawing.tool)) {
            return;
        }

        const m = positionMetrics(drawing.tool, drawing.points, drawing.settings);

        if (!m) {
            return;
        }

        const raw = String(input.value ?? '').trim();
        const value = Number(raw);

        if (raw === '' || !Number.isFinite(value) || value <= 0 || value > 1e12) {
            input.value = this.formatPositionInputNumber(m.qty);

            return;
        }

        const qty = Math.round(value * 1e8) / 1e8;

        if (!(qty > 0)) {
            input.value = this.formatPositionInputNumber(m.qty);

            return;
        }

        this.engine.applySelectedSettings({ qty });
        input.value = this.formatPositionInputNumber(qty);
    }

    commitPositionEntryPrice(input) {
        const drawing = this.engine?.selected;

        if (!drawing || !isPositionTool(drawing.tool)) {
            return;
        }

        const m = positionMetrics(drawing.tool, drawing.points, drawing.settings);

        if (!m) {
            return;
        }

        const raw = String(input.value ?? '').trim();
        const value = Number(raw);

        if (raw === '' || !Number.isFinite(value) || value <= 0 || value > 1e9) {
            input.value = this.formatPositionPrice(m.entryPrice);

            return;
        }

        if (!(Number(drawing.settings?.qty) > 0) && m.qty > 0) {
            this.engine.applySelectedSettings({ qty: Math.round(m.qty * 1e8) / 1e8 });
        }

        if (!this.engine.applySelectedPoint(0, { price: value })) {
            input.value = this.formatPositionPrice(m.entryPrice);

            return;
        }

        input.value = this.formatPositionPrice(value);
        this.syncPropsPanel();
    }

    commitPositionLeverage(input) {
        const drawing = this.engine?.selected;

        if (!drawing || !isPositionTool(drawing.tool)) {
            return;
        }

        const m = positionMetrics(drawing.tool, drawing.points, drawing.settings);

        if (!m) {
            return;
        }

        const raw = String(input.value ?? '').trim();
        const value = Number(raw);

        if (raw === '' || !Number.isFinite(value) || value < 1 || value > 1000) {
            input.value = String(Number(m.leverage.toFixed(2)));

            return;
        }

        const leverage = Math.round(value * 100) / 100;
        this.engine.applySelectedSettings({ leverage });
        input.value = String(Number(leverage.toFixed(2)));
    }

    formatPositionValue(value, mode) {
        const n = Number(value);

        if (!Number.isFinite(n)) {
            return '';
        }

        return mode === 'points' ? n.toFixed(this.digits) : n.toFixed(2);
    }

    setPositionMode(key, mode) {
        const drawing = this.engine?.selected;

        if (!drawing || !isPositionTool(drawing.tool)) {
            return;
        }

        this.engine.applySelectedSettings({ [key]: mode });
    }

    commitPositionLevel(which, input) {
        const drawing = this.engine?.selected;

        if (!drawing || !isPositionTool(drawing.tool)) {
            return;
        }

        const m = positionMetrics(drawing.tool, drawing.points, drawing.settings);

        if (!m) {
            return;
        }

        const mode = which === 'stop' ? m.slMode : m.tpMode;
        const distance = distanceFromValue(input.value, mode, m.entryPrice, m.qty);
        const display = (metrics) =>
            this.formatPositionValue(
                valueFromDistance(which === 'stop' ? metrics.risk : metrics.reward, mode, metrics.entryPrice, metrics.qty),
                mode
            );

        if (distance === null) {
            input.value = display(m);

            return;
        }

        const price = which === 'stop' ? stopPriceFor(drawing.tool, m.entryPrice, distance) : targetPriceFor(drawing.tool, m.entryPrice, distance);
        const index = which === 'stop' ? 2 : 1;
        const applied = price > 0 && this.engine.applySelectedPoint(index, { price });
        const next = positionMetrics(drawing.tool, drawing.points, drawing.settings) || m;

        input.value = applied ? display(next) : display(m);

        if (!applied) {
            this.syncPropsPanel();
        }
    }

    applyPositionRR(ratio) {
        const drawing = this.engine?.selected;
        const ratioValue = Number(ratio);

        if (!drawing || !isPositionTool(drawing.tool) || !Number.isFinite(ratioValue) || ratioValue <= 0 || ratioValue > 1000) {
            return;
        }

        const m = positionMetrics(drawing.tool, drawing.points, drawing.settings);

        if (!m) {
            return;
        }

        let risk = m.risk;

        if (!(risk > 0)) {
            risk = m.entryPrice * 0.01;

            if (!this.engine.applySelectedPoint(2, { price: stopPriceFor(drawing.tool, m.entryPrice, risk) })) {
                this.syncPropsPanel();

                return;
            }
        }

        const price = targetPriceFor(drawing.tool, m.entryPrice, risk * ratioValue);

        if (!(price > 0) || !this.engine.applySelectedPoint(1, { price })) {
            this.syncPropsPanel();

            return;
        }

        this.syncPropsPanel();
    }

    syncCoordRows(drawing, rows) {
        const els = this.propEls;

        if (!els?.pointsEl) {
            return;
        }

        const signature = rows.map((row) => `${row.label}:${row.price ? 1 : 0}${row.time ? 1 : 0}`).join('|');

        if (els.coordSignature !== signature) {
            this.buildCoordRows(rows);
            els.coordSignature = signature;
        }

        els.pointInputs.forEach(({ priceInput, timeInput }, index) => {
            const point = drawing.points[index];

            if (!point) {
                return;
            }

            if (priceInput && document.activeElement !== priceInput) {
                priceInput.value = this.formatCoordPrice(point.price);
            }

            if (timeInput && document.activeElement !== timeInput) {
                timeInput.value = this.formatCoordTime(point.time);
            }
        });
    }

    buildCoordRows(rows) {
        const els = this.propEls;

        if (!els?.pointsEl) {
            return;
        }

        els.pointsEl.textContent = '';
        els.pointInputs = [];

        rows.forEach((row, index) => {
            const block = document.createElement('div');

            block.className = 'chart-prop-point';

            if (row.label) {
                const title = document.createElement('span');

                title.className = 'chart-prop-point-label';
                title.textContent = row.label;
                block.appendChild(title);
            }

            const grid = document.createElement('div');

            grid.className = 'chart-prop-point-grid';

            let priceInput = null;
            let timeInput = null;

            if (row.price) {
                const field = document.createElement('label');
                const cap = document.createElement('span');

                field.className = 'chart-prop-field';
                cap.className = 'chart-prop-field-label';
                cap.textContent = 'Price';

                priceInput = document.createElement('input');
                priceInput.type = 'number';
                priceInput.step = 'any';
                priceInput.inputMode = 'decimal';
                priceInput.autocomplete = 'off';
                priceInput.className = 'chart-prop-input chart-prop-input--compact';
                priceInput.setAttribute('aria-label', `${row.label || 'Point'} price`);
                priceInput.addEventListener('change', () => this.commitCoordPrice(index, priceInput));

                field.append(cap, priceInput);
                grid.appendChild(field);
            }

            if (row.time) {
                const field = document.createElement('label');
                const cap = document.createElement('span');

                field.className = 'chart-prop-field';
                cap.className = 'chart-prop-field-label';
                cap.textContent = `Time (${this.timezone.displayZone()})`;

                timeInput = document.createElement('input');
                timeInput.type = 'datetime-local';
                timeInput.step = '60';
                timeInput.className = 'chart-prop-input chart-prop-input--compact';
                timeInput.setAttribute('aria-label', `${row.label || 'Point'} time (${this.timezone.displayZone()})`);
                timeInput.addEventListener('change', () => this.commitCoordTime(index, timeInput));

                field.append(cap, timeInput);
                grid.appendChild(field);
            }

            block.appendChild(grid);
            els.pointsEl.appendChild(block);
            els.pointInputs.push({ priceInput, timeInput });
        });
    }

    formatCoordPrice(price) {
        const value = Number(price);

        return Number.isFinite(value) ? String(Math.round(value * 1e8) / 1e8) : '';
    }

    formatCoordTime(time) {
        return this.timezone.formatCoordTime(time);
    }

    commitCoordPrice(index, input) {
        const drawing = this.engine?.selected;
        const point = drawing?.points?.[index];

        if (!drawing || !point) {
            return;
        }

        const value = Number(input.value);

        if (input.value === '' || !Number.isFinite(value) || !this.engine.applySelectedPoint(index, { price: value })) {
            input.value = this.formatCoordPrice(point.price);
        }
    }

    commitCoordTime(index, input) {
        const drawing = this.engine?.selected;
        const point = drawing?.points?.[index];

        if (!drawing || !point) {
            return;
        }

        const seconds = this.timezone.parseCoordTime(input.value);

        if (seconds === null || !this.engine.applySelectedPoint(index, { time: seconds })) {
            input.value = this.formatCoordTime(point.time);
        }
    }

    updateColorReadout(color) {
        if (this.propEls?.colorValueEl) {
            this.propEls.colorValueEl.textContent = String(color || '').toUpperCase();
        }
    }

    updatePinColorReadout(color) {
        if (this.propEls?.pinColorValueEl) {
            this.propEls.pinColorValueEl.textContent = String(color || '').toUpperCase();
        }
    }

    updatePinLineColorReadout(which, color) {
        const el = which === 'h' ? this.propEls?.pinHColorValueEl : this.propEls?.pinVColorValueEl;

        if (el) {
            el.textContent = String(color || '').toUpperCase();
        }
    }

    updateFontSizeReadout(size) {
        if (this.propEls?.fontSizeValueEl) {
            this.propEls.fontSizeValueEl.textContent = `${size}px`;
        }
    }

    // ---------------------------------------------------------------- toolbar strip (arrows on overflow) + OHLC legend toggle

    initToolbar() {
        this.applyLegendVisibility();
        window.requestAnimationFrame(() => this.updateToolbarScroll());
    }

    toolbarItems() {
        if (!this.toolbarScrollEl) {
            return [];
        }

        return Array.from(this.toolbarScrollEl.querySelectorAll('[data-chart-toolbar-item]'))
            .filter((item) => item.offsetParent !== null && item.offsetWidth > 0)
            .sort((a, b) => a.offsetLeft - b.offsetLeft);
    }

    /**
     * Shows the prev/next arrows only while the toolbar strip overflows (narrow / responsive widths)
     * and disables them at either end. Fit is measured against the full toolbar width (as if the
     * arrows were hidden), so the arrows don't stick around after the window is widened.
     */
    updateToolbarScroll() {
        const el = this.toolbarScrollEl;
        const bar = this.toolbarEl || el?.parentElement;
        const indicators = this.toolbarIndicatorsEl;

        if (!el || !bar || !this.toolbarPrevBtn || !this.toolbarNextBtn) {
            return;
        }

        if (this.isCompactToolbar()) {
            bar.classList.remove('is-wrapped');
            el.scrollLeft = 0;
            [this.toolbarPrevBtn, this.toolbarNextBtn].forEach((btn) => {
                btn.classList.add('hidden');
                btn.classList.remove('inline-flex');
            });

            return;
        }

        const indicatorsVisible = !!indicators && indicators.offsetParent !== null && indicators.offsetWidth > 0;
        const wrapped = indicatorsVisible
            && (indicators.getBoundingClientRect().top - el.getBoundingClientRect().top > 4);
        bar.classList.toggle('is-wrapped', wrapped);

        const cs = getComputedStyle(bar);
        const gap = parseFloat(cs.columnGap) || parseFloat(cs.gap) || 0;
        const inner = Math.max(0, bar.clientWidth - (parseFloat(cs.paddingLeft) || 0) - (parseFloat(cs.paddingRight) || 0));
        const indicatorsWidth = wrapped || !indicatorsVisible ? 0 : indicators.offsetWidth + gap;
        const available = Math.max(0, inner - indicatorsWidth);
        const items = this.toolbarItems();
        const contentWidth = items.reduce((max, item) => Math.max(max, item.offsetLeft + item.offsetWidth), 0);
        const overflowing = contentWidth > available + 1;

        [this.toolbarPrevBtn, this.toolbarNextBtn].forEach((btn) => {
            btn.classList.toggle('hidden', !overflowing);
            btn.classList.toggle('inline-flex', overflowing);
        });

        if (!overflowing) {
            if (el.scrollLeft !== 0) {
                el.scrollLeft = 0;
            }

            return;
        }

        const max = Math.max(0, el.scrollWidth - el.clientWidth);

        this.toolbarPrevBtn.disabled = el.scrollLeft <= 1;
        this.toolbarNextBtn.disabled = el.scrollLeft >= max - 1;
    }

    /**
     * Moves the strip one control at a time (next = first control not fully visible on the right,
     * prev = first control cut off on the left).
     */
    stepToolbar(direction) {
        const el = this.toolbarScrollEl;

        if (!el) {
            return;
        }

        const items = this.toolbarItems();
        const max = Math.max(0, el.scrollWidth - el.clientWidth);

        if (items.length === 0 || max <= 1) {
            return;
        }

        const left = el.scrollLeft;
        let target;

        if (direction > 0) {
            const edge = left + el.clientWidth - 2;
            const next = items.find((item) => item.offsetLeft + item.offsetWidth > edge);

            target = next ? next.offsetLeft + next.offsetWidth - el.clientWidth + 12 : max;
        } else {
            const edge = left + 2;
            const prev = [...items].reverse().find((item) => item.offsetLeft < edge);

            target = prev ? prev.offsetLeft - 10 : 0;
        }

        el.scrollTo({ left: Math.round(Math.min(max, Math.max(0, target))), behavior: 'smooth' });
    }

    toggleLegend() {
        this.setLegendVisible(!this.legendVisible);
    }

    setLegendVisible(visible) {
        this.legendVisible = visible;

        try {
            window.localStorage.setItem(LEGEND_STORAGE_KEY, visible ? '1' : '0');
        } catch (error) {
            // Storage unavailable — preference simply lasts for this session.
        }

        this.applyLegendVisibility();
    }

    applyLegendVisibility() {
        if (this.legendBarEl) {
            this.legendBarEl.classList.toggle('hidden', !this.legendVisible);
            this.legendBarEl.classList.toggle('flex', this.legendVisible);
        }

        if (this.legendEl) {
            this.legendEl.classList.toggle('hidden', !this.legendVisible);
            this.legendEl.classList.toggle('flex', this.legendVisible);
        }

        if (this.legendToggleBtn) {
            const label = this.legendVisible ? 'Hide OHLC legend' : 'Show OHLC legend';

            this.legendToggleBtn.classList.toggle('is-active', this.legendVisible);
            this.legendToggleBtn.setAttribute('aria-pressed', this.legendVisible ? 'true' : 'false');
            this.legendToggleBtn.setAttribute('aria-label', label);
            this.legendToggleBtn.title = label;
        }

        if (this.canvasEls?.showLegendEl) {
            this.canvasEls.showLegendEl.checked = !!this.legendVisible;
        }
    }

    // ---------------------------------------------------------------- volume toggle

    toggleVolume() {
        this.setVolumeVisible(!this.volumeVisible);

        try {
            window.localStorage.setItem(VOLUME_STORAGE_KEY, this.volumeVisible ? '1' : '0');
        } catch (error) {
            // Storage unavailable — toggle still works for this session.
        }
    }

    setVolumeVisible(visible) {
        this.volumeVisible = visible;
        this.volumeSeries.applyOptions({ visible });
        this.chart.priceScale('right').applyOptions({ scaleMargins: { top: 0.08, bottom: visible ? 0.26 : 0.08 } });

        if (this.volumeToggleBtn) {
            const label = visible ? 'Hide volume' : 'Show volume';

            this.volumeToggleBtn.classList.toggle('is-active', visible);
            this.volumeToggleBtn.setAttribute('aria-pressed', visible ? 'true' : 'false');
            this.volumeToggleBtn.setAttribute('aria-label', label);
            this.volumeToggleBtn.title = label;
        }

        this.syncMobileIndicatorsSheet();

        if (this.hoverCandle) {
            this.renderLegend(this.hoverCandle);
        } else {
            this.renderLastLegend();
        }
    }

    // ---------------------------------------------------------------- fullscreen

    toggleFullscreen() {
        if (document.fullscreenElement === this.root) {
            document.exitFullscreen?.();
            return;
        }

        if (this.expanded) {
            this.setExpanded(false);
            return;
        }

        if (typeof this.root.requestFullscreen === 'function') {
            this.root.requestFullscreen().catch(() => this.setExpanded(true));
        } else {
            this.setExpanded(true);
        }
    }

    setExpanded(on) {
        this.expanded = on;
        this.root.classList.toggle('is-expanded', on);
        document.documentElement.classList.toggle('chart-fullscreen-lock', on);
        this.updateFullscreenIcon(on);
    }

    updateFullscreenIcon(active) {
        this.fsExpandIcon?.classList.toggle('hidden', active);
        this.fsExpandIcon?.classList.toggle('flex', !active);
        this.fsCollapseIcon?.classList.toggle('hidden', !active);
        this.fsCollapseIcon?.classList.toggle('flex', active);
    }

    destroy() {
        this.destroyed = true;
        this.quickRing?.destroy();
        this.quickRing = null;
        this.fastEntryDeck?.destroy();
        this.fastEntryDeck = null;

        if (this.futureTimelineFrame) {
            window.cancelAnimationFrame(this.futureTimelineFrame);
            this.futureTimelineFrame = null;
        }

        if (this.axisLabelFrame !== null) {
            window.cancelAnimationFrame(this.axisLabelFrame);
            this.axisLabelFrame = null;
        }

        this.cancelViewAnimation();
        this.endChartPanCursor();
        this.stopArrowMove();
        this.hideKeyHint();
        this.keyHintContextKey = '';

        if (this.onChartPanPointerDown) {
            this.canvasEl?.removeEventListener('pointerdown', this.onChartPanPointerDown);
            this.onChartPanPointerDown = null;
        }

        if (this.onChartPanWindowBlur) {
            window.removeEventListener('blur', this.onChartPanWindowBlur);
            this.onChartPanWindowBlur = null;
        }

        if (this.onArrowKeyup) {
            window.removeEventListener('keyup', this.onArrowKeyup);
            this.onArrowKeyup = null;
        }

        if (this.onArrowWindowBlur) {
            window.removeEventListener('blur', this.onArrowWindowBlur);
            this.onArrowWindowBlur = null;
        }

        if (this.onKeyHintClose && this.keyHintCloseEl) {
            this.keyHintCloseEl.removeEventListener('click', this.onKeyHintClose);
            this.onKeyHintClose = null;
        }

        this.drawingAxisLines = [];
        this.stopLiveTimers();
        this.abortController?.abort();
        clearTimeout(this.drawToastTimer);
        clearTimeout(this.viewportSaveTimer);
        this.viewportSaveTimer = null;
        clearTimeout(this.restoreAlignTimer);
        this.restoreAlignTimer = null;
        clearInterval(this.modeWatchTimer);
        this.modeWatchTimer = null;

        if (this.onPersistViewport) {
            window.removeEventListener('beforeunload', this.onPersistViewport);
            window.removeEventListener('pagehide', this.onPersistViewport);
            this.onPersistViewport = null;
        }

        if (this.onVisibilityForViewport) {
            document.removeEventListener('visibilitychange', this.onVisibilityForViewport);
            this.onVisibilityForViewport = null;
        }

        if (this.onAppOnline) {
            window.removeEventListener('online', this.onAppOnline);
            this.onAppOnline = null;
        }

        if (this.onAppPageShow) {
            window.removeEventListener('pageshow', this.onAppPageShow);
            this.onAppPageShow = null;
        }

        if (this.onViewportInteractionEnd) {
            this.canvasEl?.removeEventListener('pointerup', this.onViewportInteractionEnd);
            this.canvasEl?.removeEventListener('touchend', this.onViewportInteractionEnd);
            this.canvasEl?.removeEventListener('wheel', this.onViewportInteractionEnd);
            this.onViewportInteractionEnd = null;
        }

        this.dockResizeObserver?.disconnect();
        this.dockResizeObserver = null;
        if (this.onDrawDockViewportChange) {
            this.drawDockCompactQuery?.removeEventListener?.('change', this.onDrawDockViewportChange);
            this.onDrawDockViewportChange = null;
        }
        this.canvasResizeObserver?.disconnect();
        this.canvasResizeObserver = null;
        if (this.onTimezoneOutsideClick) {
            document.removeEventListener('click', this.onTimezoneOutsideClick);
            this.onTimezoneOutsideClick = null;
        }
        if (this.onProfileTimezoneUpdated) {
            window.removeEventListener('profile-updated', this.onProfileTimezoneUpdated);
            this.onProfileTimezoneUpdated = null;
        }
        if (this.onPopupClosed) {
            window.removeEventListener('popup-closed', this.onPopupClosed);
            this.onPopupClosed = null;
        }

        if (this.onLevelsPopupClosed) {
            window.removeEventListener('popup-closed', this.onLevelsPopupClosed);
            this.onLevelsPopupClosed = null;
        }

        if (this.onFvgPopupClosed) {
            window.removeEventListener('popup-closed', this.onFvgPopupClosed);
            this.onFvgPopupClosed = null;
        }

        if (this.onBlocksPopupClosed) {
            window.removeEventListener('popup-closed', this.onBlocksPopupClosed);
            this.onBlocksPopupClosed = null;
        }

        if (this.onDrawingsPopupClosed) {
            window.removeEventListener('popup-closed', this.onDrawingsPopupClosed);
            this.onDrawingsPopupClosed = null;
        }

        if (this.onReplayPopupClosed) {
            window.removeEventListener('popup-closed', this.onReplayPopupClosed);
            this.onReplayPopupClosed = null;
        }

        this.stopReplayTimers();
        this.replayState.abort?.abort?.();
        this.replayState.abort = null;
        this.replayWidgetResizeObserver?.disconnect();
        this.replayWidgetResizeObserver = null;

        if (this.onReplayWidgetDragMove) {
            window.removeEventListener('pointermove', this.onReplayWidgetDragMove, true);
            this.onReplayWidgetDragMove = null;
        }

        if (this.onReplayWidgetDragEnd) {
            window.removeEventListener('pointerup', this.onReplayWidgetDragEnd, true);
            window.removeEventListener('pointercancel', this.onReplayWidgetDragEnd, true);
            this.onReplayWidgetDragEnd = null;
        }

        if (this.onReplayWidgetResizeMove) {
            window.removeEventListener('pointermove', this.onReplayWidgetResizeMove, true);
            this.onReplayWidgetResizeMove = null;
        }

        if (this.onReplayWidgetResizeEnd) {
            window.removeEventListener('pointerup', this.onReplayWidgetResizeEnd, true);
            window.removeEventListener('pointercancel', this.onReplayWidgetResizeEnd, true);
            this.onReplayWidgetResizeEnd = null;
        }

        this.replayWidgetDrag = null;
        this.replayWidgetResize = null;

        if (window.Alpine?.store?.('popup')?.isOpen?.(REPLAY_POPUP)) {
            window.Alpine.store('popup').close(REPLAY_POPUP);
        }

        clearTimeout(this.drawingsFocusTimer);
        this.drawingsFocusTimer = null;

        if (this.onDrawingsListClick && this.drawingsListEl) {
            this.drawingsListEl.removeEventListener('click', this.onDrawingsListClick);
            this.onDrawingsListClick = null;
        }

        if (window.Alpine?.store?.('popup')?.isOpen?.(DRAWINGS_POPUP)) {
            window.Alpine.store('popup').close(DRAWINGS_POPUP);
        }

        if (this.onToolbarResize) {
            window.removeEventListener('resize', this.onToolbarResize);
            this.onToolbarResize = null;
        }

        if (this.onMobileSheetClosed) {
            window.removeEventListener('popup-closed', this.onMobileSheetClosed);
            this.onMobileSheetClosed = null;
        }

        document.documentElement.classList.remove('chart-page-active');

        if (this.propsOpen) {
            this.propsOpen = false;
            window.Alpine?.store?.('popup')?.close?.(DRAW_PROPS_POPUP);
        }

        this.magicPrompt?.destroy();
        this.magicPrompt = null;
        this.instrumentPicker?.destroy();
        this.instrumentPicker = null;
        this.timeframePicker?.destroy();
        this.timeframePicker = null;
        this.engine?.destroy();
        this.engine = null;
        this.themeObserver?.disconnect();
        window.removeEventListener('keydown', this.onKeydown);
        document.removeEventListener('fullscreenchange', this.onFullscreenChange);

        if (this.onFavoritesDragMove) {
            window.removeEventListener('pointermove', this.onFavoritesDragMove, true);
            this.onFavoritesDragMove = null;
        }

        if (this.onFavoritesDragEnd) {
            window.removeEventListener('pointerup', this.onFavoritesDragEnd, true);
            window.removeEventListener('pointercancel', this.onFavoritesDragEnd, true);
            this.onFavoritesDragEnd = null;
        }

        this.favoritesDrag = null;

        if (this.expanded) {
            document.documentElement.classList.remove('chart-fullscreen-lock');
        }

        if (document.fullscreenElement === this.root) {
            document.exitFullscreen?.().catch(() => {});
        }

        this.chart?.remove();
        this.quoteLayer = null;
        this.futureTimeSeries = null;
    }
}
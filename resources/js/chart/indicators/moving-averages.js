/**
 * Moving averages indicator — multiple SMA / EMA overlays with full chart styling.
 * Pure calculation + settings normalization; chart series wiring lives in workspace.js.
 */

export const MAX_MOVING_AVERAGES = 8;
export const MA_PERIOD_MIN = 1;
export const MA_PERIOD_MAX = 1000;

export const MA_TYPES = [
    { value: 'sma', label: 'SMA', name: 'Simple Moving Average' },
    { value: 'ema', label: 'EMA', name: 'Exponential Moving Average' },
];

export const MA_SOURCES = [
    { value: 'close', label: 'Close' },
    { value: 'open', label: 'Open' },
    { value: 'high', label: 'High' },
    { value: 'low', label: 'Low' },
    { value: 'hl2', label: 'HL2 — (H+L)/2' },
    { value: 'hlc3', label: 'HLC3 — (H+L+C)/3' },
    { value: 'ohlc4', label: 'OHLC4 — (O+H+L+C)/4' },
];

export const MA_LINE_STYLES = [
    { value: 0, label: 'Solid' },
    { value: 1, label: 'Dotted' },
    { value: 2, label: 'Dashed' },
    { value: 3, label: 'Large dashed' },
    { value: 4, label: 'Sparse dotted' },
];

export const MA_LINE_WIDTHS = [
    { value: 1, label: '1 · Thin' },
    { value: 2, label: '2 · Regular' },
    { value: 3, label: '3 · Bold' },
    { value: 4, label: '4 · Heavy' },
];

export const MA_COLOR_PALETTE = ['#2962FF', '#F59E0B', '#EC4899', '#10B981', '#8B5CF6', '#06B6D4', '#EF4444', '#84CC16'];

const DEFAULT_ITEMS = [
    { id: 'ma-1', type: 'sma', period: 20, source: 'close', color: '#2962FF', width: 2, style: 0, lastValue: true, priceLine: false },
    { id: 'ma-2', type: 'ema', period: 50, source: 'close', color: '#F59E0B', width: 2, style: 0, lastValue: true, priceLine: false },
];

export const DEFAULT_MOVING_AVERAGES_SETTINGS = Object.freeze({
    enabled: false,
    items: DEFAULT_ITEMS,
});

const TYPE_VALUES = new Set(MA_TYPES.map((item) => item.value));
const SOURCE_VALUES = new Set(MA_SOURCES.map((item) => item.value));
const STYLE_VALUES = new Set(MA_LINE_STYLES.map((item) => item.value));
const WIDTH_VALUES = new Set(MA_LINE_WIDTHS.map((item) => item.value));

function normalizeItem(raw, index, usedIds) {
    const item = raw && typeof raw === 'object' ? raw : {};
    const rawId = typeof item.id === 'string' ? item.id.trim().replace(/[^a-zA-Z0-9_-]/g, '').slice(0, 40) : '';
    let id = rawId || `ma-${index + 1}`;

    while (usedIds.has(id)) {
        id = `${id}-${index + 1}`;
    }

    usedIds.add(id);

    const periodNumber = Math.round(Number(item.period));
    const period = Number.isFinite(periodNumber)
        ? Math.min(MA_PERIOD_MAX, Math.max(MA_PERIOD_MIN, periodNumber))
        : 20;
    const type = TYPE_VALUES.has(item.type) ? item.type : 'sma';
    const source = SOURCE_VALUES.has(item.source) ? item.source : 'close';
    const color = typeof item.color === 'string' && /^#[0-9a-f]{6}$/i.test(item.color.trim())
        ? item.color.trim().toUpperCase()
        : MA_COLOR_PALETTE[index % MA_COLOR_PALETTE.length];
    const widthNumber = Number(item.width);
    const width = WIDTH_VALUES.has(widthNumber) ? widthNumber : 2;
    const styleNumber = Number(item.style);
    const style = STYLE_VALUES.has(styleNumber) ? styleNumber : 0;

    return {
        id,
        type,
        period,
        source,
        color,
        width,
        style,
        lastValue: item.lastValue !== false,
        priceLine: item.priceLine === true,
    };
}

export function normalizeMovingAveragesSettings(raw) {
    if (!raw || typeof raw !== 'object' || !Array.isArray(raw.items)) {
        return {
            enabled: false,
            items: DEFAULT_ITEMS.map((item, index) => normalizeItem(item, index, new Set())),
        };
    }

    const usedIds = new Set();
    const items = raw.items
        .filter((item) => item && typeof item === 'object')
        .slice(0, MAX_MOVING_AVERAGES)
        .map((item, index) => normalizeItem(item, index, usedIds));

    return {
        enabled: raw.enabled === true,
        items,
    };
}

export function movingAverageLabel(item) {
    if (!item) {
        return '';
    }

    const type = String(item.type || 'sma').toUpperCase();
    const period = Math.max(MA_PERIOD_MIN, Math.min(MA_PERIOD_MAX, Math.round(Number(item.period) || 20)));
    const source = String(item.source || 'close');
    const sourceSuffix = source === 'close' ? '' : ` · ${source.toUpperCase()}`;

    return `${type} ${period}${sourceSuffix}`;
}

export function movingAverageSourceValue(candle, source = 'close') {
    if (!candle || typeof candle !== 'object') {
        return NaN;
    }

    const open = Number(candle.open);
    const high = Number(candle.high);
    const low = Number(candle.low);
    const close = Number(candle.close);

    switch (source) {
        case 'open':
            return open;
        case 'high':
            return high;
        case 'low':
            return low;
        case 'hl2':
            return (high + low) / 2;
        case 'hlc3':
            return (high + low + close) / 3;
        case 'ohlc4':
            return (open + high + low + close) / 4;
        case 'close':
        default:
            return close;
    }
}

/**
 * Compute moving-average points aligned to candle timestamps.
 * SMA: arithmetic mean of the last `period` values.
 * EMA: seeded with the SMA of the first `period` values, then standard recursive smoothing.
 */
export function computeMovingAverage(candles, config = {}) {
    if (!Array.isArray(candles) || candles.length === 0) {
        return [];
    }

    const periodNumber = Math.round(Number(config.period));
    const period = Number.isFinite(periodNumber)
        ? Math.min(MA_PERIOD_MAX, Math.max(MA_PERIOD_MIN, periodNumber))
        : 20;
    const type = config.type === 'ema' ? 'ema' : 'sma';
    const source = SOURCE_VALUES.has(config.source) ? config.source : 'close';

    if (candles.length < period) {
        return [];
    }

    const values = candles.map((candle) => movingAverageSourceValue(candle, source));

    if (values.some((value) => !Number.isFinite(value))) {
        return [];
    }

    const points = [];

    if (type === 'sma') {
        let sum = 0;

        for (let i = 0; i < values.length; i++) {
            sum += values[i];

            if (i >= period) {
                sum -= values[i - period];
            }

            if (i >= period - 1) {
                points.push({ time: candles[i].time, value: sum / period });
            }
        }

        return points;
    }

    const multiplier = 2 / (period + 1);
    let ema = null;

    for (let i = 0; i < values.length; i++) {
        if (i < period - 1) {
            continue;
        }

        if (i === period - 1) {
            let seed = 0;

            for (let j = 0; j < period; j++) {
                seed += values[j];
            }

            ema = seed / period;
        } else {
            ema = (values[i] - ema) * multiplier + ema;
        }

        points.push({ time: candles[i].time, value: ema });
    }

    return points;
}

export function summarizeMovingAverages(state, candleCount = 0) {
    const items = Array.isArray(state?.items) ? state.items : [];
    const enabled = state?.enabled === true;
    const count = enabled ? items.length : 0;

    return {
        count,
        total: items.length,
        enabled,
        label: enabled
            ? `${count} moving average${count === 1 ? '' : 's'} active · ${candleCount} loaded candles`
            : `Moving averages hidden · ${candleCount} loaded candles`,
    };
}

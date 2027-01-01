/**
 * Auto Fibonacci indicator — draws Fibonacci retracement levels + zones from the
 * high/low of the latest N closed candles. Includes built-in and user-saved templates.
 * Pure model + settings normalization + canvas painter; workspace/engine wiring lives outside.
 */

export const AUTO_FIB_LOOKBACK_MIN = 1;
export const AUTO_FIB_LOOKBACK_MAX = 500;
export const AUTO_FIB_MAX_LEVELS = 24;
export const AUTO_FIB_MAX_ZONES = 8;
export const AUTO_FIB_MAX_TEMPLATES = 12;
export const AUTO_FIB_RATIO_MIN = -1;
export const AUTO_FIB_RATIO_MAX = 5;
export const AUTO_FIB_EXTEND_BARS_MIN = 1;
export const AUTO_FIB_EXTEND_BARS_MAX = 200;

export const AUTO_FIB_OHLC_FIELDS = [
    { value: 'open', label: 'Open', short: 'O' },
    { value: 'high', label: 'High', short: 'H' },
    { value: 'low', label: 'Low', short: 'L' },
    { value: 'close', label: 'Close', short: 'C' },
];

export const AUTO_FIB_ANCHOR_MODES = [
    { value: 'auto', label: 'Auto (direction H/L)' },
    { value: 'manual', label: 'Manual OHLC pair' },
];

export const AUTO_FIB_EXTEND_MODES = [
    { value: 'chart', label: 'Full chart width' },
    { value: 'range', label: 'Anchor range only' },
    { value: 'custom', label: 'Extend right (bars)' },
];

export const AUTO_FIB_LABEL_SIDES = [
    { value: 'right', label: 'Right edge' },
    { value: 'left', label: 'Left edge' },
];

export const AUTO_FIB_LINE_WIDTHS = [
    { value: 1, label: '1 · Thin' },
    { value: 2, label: '2 · Regular' },
    { value: 3, label: '3 · Bold' },
];

export const AUTO_FIB_LINE_STYLES = [
    { value: 0, label: 'Solid' },
    { value: 1, label: 'Dotted' },
    { value: 2, label: 'Dashed' },
    { value: 3, label: 'Large dashed' },
    { value: 4, label: 'Sparse dotted' },
];

export const AUTO_FIB_COLOR_PALETTE = ['#3B82F6', '#06B6D4', '#10B981', '#F59E0B', '#F97316', '#EF4444', '#8B5CF6', '#EC4899', '#64748B', '#84CC16'];

const FIELD_VALUES = new Set(AUTO_FIB_OHLC_FIELDS.map((item) => item.value));
const ANCHOR_MODE_VALUES = new Set(AUTO_FIB_ANCHOR_MODES.map((item) => item.value));
const TIMEFRAME_TOKEN_RE = /^\d{1,4}[smMhHdDwWyY]$/;
const EXTEND_VALUES = new Set(AUTO_FIB_EXTEND_MODES.map((item) => item.value));
const LABEL_SIDE_VALUES = new Set(AUTO_FIB_LABEL_SIDES.map((item) => item.value));
const WIDTH_VALUES = new Set(AUTO_FIB_LINE_WIDTHS.map((item) => item.value));
const STYLE_VALUES = new Set(AUTO_FIB_LINE_STYLES.map((item) => item.value));

export function formatFibRatio(ratio) {
    const number = Number(ratio);

    if (!Number.isFinite(number)) {
        return '0';
    }

    return String(Number(number.toFixed(4)));
}

function clampNumber(value, min, max, fallback) {
    const number = Number(value);

    if (!Number.isFinite(number)) {
        return fallback;
    }

    return Math.min(max, Math.max(min, number));
}

function roundRatio(value, fallback = 0.5) {
    const clamped = clampNumber(value, AUTO_FIB_RATIO_MIN, AUTO_FIB_RATIO_MAX, fallback);

    return Math.round(clamped * 10000) / 10000;
}

function cleanColor(value, fallback) {
    return typeof value === 'string' && /^#[0-9a-f]{6}$/i.test(value.trim())
        ? value.trim().toUpperCase()
        : fallback;
}

function cleanId(value, prefix, index, used) {
    const raw = typeof value === 'string' ? value.trim().replace(/[^a-zA-Z0-9_-]/g, '').slice(0, 40) : '';
    let id = raw || `${prefix}-${index + 1}`;

    while (used.has(id)) {
        id = `${id}-${index + 1}`;
    }

    used.add(id);

    return id;
}

function cleanLabel(value, fallback, maxLength = 24) {
    if (typeof value !== 'string') {
        return fallback;
    }

    return value.trim().replace(/\s+/g, ' ').slice(0, maxLength) || fallback;
}

function defaultLevel(ratio, label, color, extra = {}) {
    return {
        id: `fib-level-${String(ratio).replace('.', '-')}`,
        ratio,
        label,
        enabled: true,
        color,
        width: 1,
        style: 0,
        showRatio: true,
        showPrice: true,
        ...extra,
    };
}

const CLASSIC_LEVELS = [
    defaultLevel(0, '0', '#64748B'),
    defaultLevel(0.236, '0.236', '#3B82F6'),
    defaultLevel(0.382, '0.382', '#06B6D4'),
    defaultLevel(0.5, '0.5', '#10B981'),
    defaultLevel(0.618, '0.618', '#F59E0B', { width: 2 }),
    defaultLevel(0.786, '0.786', '#F97316'),
    defaultLevel(1, '1', '#64748B'),
];

const GOLDEN_ZONE = {
    id: 'fib-zone-golden',
    from: 0.618,
    to: 0.786,
    label: 'Golden Zone',
    enabled: true,
    color: '#F59E0B',
    opacity: 18,
    showLabel: true,
};

const OTE_ZONE = {
    id: 'fib-zone-ote',
    from: 0.618,
    to: 0.79,
    label: 'OTE Zone',
    enabled: true,
    color: '#8B5CF6',
    opacity: 17,
    showLabel: true,
};

const SCALP_ZONE = {
    id: 'fib-zone-scalp',
    from: 0.382,
    to: 0.618,
    label: 'Scalp Zone',
    enabled: true,
    color: '#10B981',
    opacity: 14,
    showLabel: true,
};

function templateSettings(overrides = {}) {
    return {
        sourceTimeframe: 'chart',
        lookback: 1,
        anchorMode: 'auto',
        fromField: 'low',
        toField: 'high',
        extendMode: 'chart',
        extendBars: 20,
        labelSide: 'right',
        showSwingLine: true,
        showSwingMarkers: true,
        showLabels: true,
        showRatioLabels: true,
        showPriceLabels: true,
        levels: CLASSIC_LEVELS.map((level) => ({ ...level })),
        zones: [],
        ...overrides,
    };
}

export const DEFAULT_AUTO_FIB_SETTINGS = Object.freeze({
    enabled: false,
    sourceTimeframe: 'chart',
    lookback: 1,
    anchorMode: 'auto',
    fromField: 'low',
    toField: 'high',
    extendMode: 'chart',
    extendBars: 20,
    labelSide: 'right',
    showSwingLine: true,
    showSwingMarkers: true,
    showLabels: true,
    showRatioLabels: true,
    showPriceLabels: true,
    activeTemplateId: 'classic',
    levels: CLASSIC_LEVELS,
    zones: [],
});

export const AUTO_FIB_BUILTIN_TEMPLATES = [
    {
        id: 'classic',
        name: 'Classic Fib',
        description: '0 · 0.236 · 0.382 · 0.5 · 0.618 · 0.786 · 1',
        settings: templateSettings(),
    },
    {
        id: 'golden',
        name: 'Golden Zone',
        description: '0.618 – 0.786 golden pocket with classic levels',
        settings: templateSettings({
            levels: CLASSIC_LEVELS.map((level) => ({ ...level, width: level.ratio === 0.618 || level.ratio === 0.786 ? 2 : level.width })),
            zones: [{ ...GOLDEN_ZONE }],
        }),
    },
    {
        id: 'ote',
        name: 'OTE Zone',
        description: '0.618 – 0.79 optimal trade entry zone',
        settings: templateSettings({
            levels: [
                defaultLevel(0, '0', '#64748B'),
                defaultLevel(0.236, '0.236', '#3B82F6'),
                defaultLevel(0.382, '0.382', '#06B6D4'),
                defaultLevel(0.5, '0.5', '#10B981'),
                defaultLevel(0.618, '0.618', '#8B5CF6', { width: 2 }),
                defaultLevel(0.705, '0.705', '#A855F7'),
                defaultLevel(0.786, '0.786', '#D946EF'),
                defaultLevel(0.79, '0.79', '#EC4899', { width: 2 }),
                defaultLevel(1, '1', '#64748B'),
            ],
            zones: [{ ...OTE_ZONE }],
        }),
    },
    {
        id: 'scalp',
        name: 'Scalp Zone',
        description: '0.382 – 0.618 fast scalp pocket',
        settings: templateSettings({
            zones: [{ ...SCALP_ZONE }],
        }),
    },
    {
        id: 'extensions',
        name: 'Fib Extensions',
        description: '0 · 0.382 · 0.618 · 1 · 1.272 · 1.618 · 2.618',
        settings: templateSettings({
            levels: [
                defaultLevel(0, '0', '#64748B'),
                defaultLevel(0.382, '0.382', '#06B6D4'),
                defaultLevel(0.618, '0.618', '#F59E0B', { width: 2 }),
                defaultLevel(1, '1', '#64748B'),
                defaultLevel(1.272, '1.272', '#3B82F6'),
                defaultLevel(1.618, '1.618', '#8B5CF6', { width: 2 }),
                defaultLevel(2.618, '2.618', '#EC4899'),
            ],
        }),
    },
    {
        id: 'full',
        name: 'Full + Golden',
        description: 'Classic + extensions with golden zone',
        settings: templateSettings({
            levels: [
                defaultLevel(0, '0', '#64748B'),
                defaultLevel(0.236, '0.236', '#3B82F6'),
                defaultLevel(0.382, '0.382', '#06B6D4'),
                defaultLevel(0.5, '0.5', '#10B981'),
                defaultLevel(0.618, '0.618', '#F59E0B', { width: 2 }),
                defaultLevel(0.786, '0.786', '#F97316', { width: 2 }),
                defaultLevel(1, '1', '#64748B'),
                defaultLevel(1.272, '1.272', '#3B82F6'),
                defaultLevel(1.618, '1.618', '#8B5CF6'),
            ],
            zones: [{ ...GOLDEN_ZONE }],
        }),
    },
];

function normalizeLevel(raw, index, usedIds) {
    const item = raw && typeof raw === 'object' ? raw : {};
    const ratio = roundRatio(item.ratio, 0.5);
    const paletteColor = AUTO_FIB_COLOR_PALETTE[index % AUTO_FIB_COLOR_PALETTE.length];
    const color = cleanColor(item.color, paletteColor);
    const widthNumber = Number(item.width);
    const styleNumber = Number(item.style);

    return {
        id: cleanId(item.id, 'fib-level', index, usedIds),
        ratio,
        label: cleanLabel(item.label, formatFibRatio(ratio)),
        enabled: item.enabled !== false,
        color,
        width: WIDTH_VALUES.has(widthNumber) ? widthNumber : 1,
        style: STYLE_VALUES.has(styleNumber) ? styleNumber : 0,
        showRatio: item.showRatio !== false,
        showPrice: item.showPrice !== false,
    };
}

function normalizeZone(raw, index, usedIds) {
    const item = raw && typeof raw === 'object' ? raw : {};
    const paletteColor = AUTO_FIB_COLOR_PALETTE[(index + 3) % AUTO_FIB_COLOR_PALETTE.length];

    return {
        id: cleanId(item.id, 'fib-zone', index, usedIds),
        from: roundRatio(item.from, 0.618),
        to: roundRatio(item.to, 0.786),
        label: cleanLabel(item.label, 'Zone', 24),
        enabled: item.enabled !== false,
        color: cleanColor(item.color, paletteColor),
        opacity: Math.round(clampNumber(item.opacity, 4, 60, 18)),
        showLabel: item.showLabel !== false,
    };
}

export function normalizeAutoFibSettings(raw) {
    if (!raw || typeof raw !== 'object') {
        return {
            enabled: false,
            sourceTimeframe: 'chart',
            lookback: 1,
            anchorMode: 'auto',
            fromField: 'low',
            toField: 'high',
            extendMode: 'chart',
            extendBars: 20,
            labelSide: 'right',
            showSwingLine: true,
            showSwingMarkers: true,
            showLabels: true,
            showRatioLabels: true,
            showPriceLabels: true,
            activeTemplateId: 'classic',
            levels: CLASSIC_LEVELS.map((level) => ({ ...level })),
            zones: [],
        };
    }

    const levelIds = new Set();
    const zoneIds = new Set();
    const sourceLevels = Array.isArray(raw.levels) ? raw.levels : DEFAULT_AUTO_FIB_SETTINGS.levels;
    const sourceZones = Array.isArray(raw.zones) ? raw.zones : [];
    const rawSource = typeof raw.sourceTimeframe === 'string' ? raw.sourceTimeframe.trim() : 'chart';
    const sourceTimeframe = rawSource === 'chart' || TIMEFRAME_TOKEN_RE.test(rawSource) ? rawSource : 'chart';

    return {
        enabled: raw.enabled === true,
        sourceTimeframe,
        lookback: Math.round(clampNumber(raw.lookback, AUTO_FIB_LOOKBACK_MIN, AUTO_FIB_LOOKBACK_MAX, 1)),
        anchorMode: ANCHOR_MODE_VALUES.has(raw.anchorMode) ? raw.anchorMode : 'auto',
        fromField: FIELD_VALUES.has(raw.fromField) ? raw.fromField : 'low',
        toField: FIELD_VALUES.has(raw.toField) ? raw.toField : 'high',
        extendMode: EXTEND_VALUES.has(raw.extendMode) ? raw.extendMode : 'chart',
        extendBars: Math.round(clampNumber(raw.extendBars, AUTO_FIB_EXTEND_BARS_MIN, AUTO_FIB_EXTEND_BARS_MAX, 20)),
        labelSide: LABEL_SIDE_VALUES.has(raw.labelSide) ? raw.labelSide : 'right',
        showSwingLine: raw.showSwingLine !== false,
        showSwingMarkers: raw.showSwingMarkers !== false,
        showLabels: raw.showLabels !== false,
        showRatioLabels: raw.showRatioLabels !== false,
        showPriceLabels: raw.showPriceLabels !== false,
        activeTemplateId: typeof raw.activeTemplateId === 'string' && raw.activeTemplateId.trim() !== '' ? raw.activeTemplateId.trim().slice(0, 40) : null,
        levels: sourceLevels.filter((level) => level && typeof level === 'object').slice(0, AUTO_FIB_MAX_LEVELS).map((level, index) => normalizeLevel(level, index, levelIds)),
        zones: sourceZones.filter((zone) => zone && typeof zone === 'object').slice(0, AUTO_FIB_MAX_ZONES).map((zone, index) => normalizeZone(zone, index, zoneIds)),
    };
}

export function extractAutoFibTemplateSettings(raw) {
    const settings = normalizeAutoFibSettings(raw);

    return {
        sourceTimeframe: settings.sourceTimeframe,
        lookback: settings.lookback,
        anchorMode: settings.anchorMode,
        fromField: settings.fromField,
        toField: settings.toField,
        extendMode: settings.extendMode,
        extendBars: settings.extendBars,
        labelSide: settings.labelSide,
        showSwingLine: settings.showSwingLine,
        showSwingMarkers: settings.showSwingMarkers,
        showLabels: settings.showLabels,
        showRatioLabels: settings.showRatioLabels,
        showPriceLabels: settings.showPriceLabels,
        levels: settings.levels.map((level) => ({ ...level })),
        zones: settings.zones.map((zone) => ({ ...zone })),
    };
}

export function normalizeCustomFibTemplates(raw) {
    if (!Array.isArray(raw)) {
        return [];
    }

    const usedIds = new Set(AUTO_FIB_BUILTIN_TEMPLATES.map((template) => template.id));
    const templates = [];

    for (let index = 0; index < raw.length && templates.length < AUTO_FIB_MAX_TEMPLATES; index++) {
        const item = raw[index];

        if (!item || typeof item !== 'object') {
            continue;
        }

        const name = cleanLabel(item.name, '', 32);

        if (name === '') {
            continue;
        }

        const rawId = typeof item.id === 'string' ? item.id.trim().replace(/[^a-zA-Z0-9_-]/g, '').slice(0, 40) : '';
        let id = rawId.startsWith('custom-') ? rawId : `custom-${rawId || index + 1}`;

        while (usedIds.has(id)) {
            id = `${id}-${index + 1}`;
        }

        usedIds.add(id);
        templates.push({
            id,
            name,
            settings: extractAutoFibTemplateSettings(item.settings),
        });
    }

    return templates;
}

export function findAutoFibTemplate(templateId, customTemplates = []) {
    return AUTO_FIB_BUILTIN_TEMPLATES.find((template) => template.id === templateId)
        || normalizeCustomFibTemplates(customTemplates).find((template) => template.id === templateId)
        || null;
}

export function applyAutoFibTemplate(current, templateId, customTemplates = []) {
    const template = findAutoFibTemplate(templateId, customTemplates);

    if (!template) {
        return normalizeAutoFibSettings(current);
    }

    return normalizeAutoFibSettings({
        ...current,
        ...extractAutoFibTemplateSettings(template.settings),
        enabled: true,
        activeTemplateId: template.id,
    });
}

export function fibPriceForRatio(fromPrice, toPrice, ratio) {
    return toPrice + (fromPrice - toPrice) * ratio;
}

function fieldMeta(field) {
    return AUTO_FIB_OHLC_FIELDS.find((item) => item.value === field) || AUTO_FIB_OHLC_FIELDS[2];
}

function invalidModel(settings, reason = null) {
    const fromMeta = fieldMeta(settings.fromField);
    const toMeta = fieldMeta(settings.toField);

    return {
        valid: false,
        reason,
        lookback: settings.lookback,
        actualLookback: 0,
        anchorMode: settings.anchorMode,
        open: null,
        high: null,
        low: null,
        close: null,
        range: 0,
        fromField: settings.fromField,
        toField: settings.toField,
        fromLabel: fromMeta.label,
        toLabel: toMeta.label,
        fromShort: fromMeta.short,
        toShort: toMeta.short,
        fromPrice: null,
        toPrice: null,
        direction: null,
        points: null,
        levels: [],
        zones: [],
    };
}

export function computeAutoFibonacci(candles, rawSettings) {
    const settings = normalizeAutoFibSettings(rawSettings);

    if (!Array.isArray(candles) || candles.length === 0) {
        return invalidModel(settings, 'no-data');
    }

    // Indicator anchors only to closed candles; the currently forming candle is ignored.
    const closed = candles.filter((candle) => candle && candle.is_final !== false);
    const source = closed.length > 0 ? closed : candles;
    const actualLookback = Math.min(settings.lookback, source.length);
    const selected = source.slice(-actualLookback);

    if (selected.length === 0) {
        return invalidModel(settings, 'no-data');
    }

    let high = -Infinity;
    let low = Infinity;
    let highIndex = 0;
    let lowIndex = 0;
    let validCount = 0;

    selected.forEach((candle, index) => {
        const candleHigh = Number(candle.high);
        const candleLow = Number(candle.low);

        if (!Number.isFinite(candleHigh) || !Number.isFinite(candleLow)) {
            return;
        }

        validCount += 1;

        if (candleHigh > high) {
            high = candleHigh;
            highIndex = index;
        }

        if (candleLow < low) {
            low = candleLow;
            lowIndex = index;
        }
    });

    const first = selected[0];
    const last = selected[selected.length - 1];
    const openPrice = Number(first.open);
    const closePrice = Number(last.close);

    if (!validCount || !Number.isFinite(openPrice) || !Number.isFinite(closePrice) || !Number.isFinite(high) || !Number.isFinite(low) || !(high > low)) {
        return invalidModel(settings, 'no-range');
    }

    const combined = { open: openPrice, high, low, close: closePrice };
    const points = {
        open: { price: openPrice, time: Number(first.time) },
        high: { price: high, time: Number(selected[highIndex].time) },
        low: { price: low, time: Number(selected[lowIndex].time) },
        close: { price: closePrice, time: Number(last.time) },
    };
    const autoBullish = closePrice >= openPrice;
    let fromField;
    let toField;

    if (settings.anchorMode === 'manual') {
        fromField = settings.fromField;
        toField = settings.toField;

        if (fromField === toField) {
            const invalid = invalidModel(settings, 'same-field');

            return {
                ...invalid,
                actualLookback,
                open: openPrice,
                high,
                low,
                close: closePrice,
                range: high - low,
                points,
            };
        }
    } else {
        fromField = autoBullish ? 'low' : 'high';
        toField = autoBullish ? 'high' : 'low';
    }

    const fromMeta = fieldMeta(fromField);
    const toMeta = fieldMeta(toField);
    const fromPrice = combined[fromField];
    const toPrice = combined[toField];

    if (!Number.isFinite(fromPrice) || !Number.isFinite(toPrice) || Math.abs(fromPrice - toPrice) < 1e-12) {
        return {
            ...invalidModel(settings, 'no-range'),
            actualLookback,
            open: openPrice,
            high,
            low,
            close: closePrice,
            range: high - low,
            fromField,
            toField,
            fromLabel: fromMeta.label,
            toLabel: toMeta.label,
            fromShort: fromMeta.short,
            toShort: toMeta.short,
            fromPrice,
            toPrice,
            points,
        };
    }

    let step = 0;

    if (candles.length >= 2) {
        const prev = Number(candles[candles.length - 2]?.time);
        const lastTime = Number(candles[candles.length - 1]?.time);

        if (Number.isFinite(prev) && Number.isFinite(lastTime) && lastTime > prev) {
            step = lastTime - prev;
        }
    }

    if (!(step > 0)) {
        step = 60;
    }

    const levels = settings.levels
        .filter((level) => level.enabled !== false)
        .map((level) => ({
            ...level,
            ratioText: formatFibRatio(level.ratio),
            price: fibPriceForRatio(fromPrice, toPrice, level.ratio),
        }))
        .sort((a, b) => b.ratio - a.ratio);

    const zones = settings.zones
        .filter((zone) => zone.enabled !== false)
        .map((zone) => {
            const priceA = fibPriceForRatio(fromPrice, toPrice, zone.from);
            const priceB = fibPriceForRatio(fromPrice, toPrice, zone.to);

            return {
                ...zone,
                top: Math.max(priceA, priceB),
                bottom: Math.min(priceA, priceB),
            };
        });

    const direction = toPrice > fromPrice ? 'bullish' : 'bearish';

    return {
        valid: true,
        reason: null,
        lookback: settings.lookback,
        actualLookback,
        sourceTimeframe: settings.sourceTimeframe,
        anchorMode: settings.anchorMode,
        open: openPrice,
        high,
        low,
        close: closePrice,
        range: high - low,
        priceRange: Math.abs(fromPrice - toPrice),
        fromField,
        toField,
        fromLabel: fromMeta.label,
        toLabel: toMeta.label,
        fromShort: fromMeta.short,
        toShort: toMeta.short,
        fromPrice,
        toPrice,
        startTime: Number(first.time),
        endTime: Number(last.time),
        step,
        highTime: Number(selected[highIndex].time),
        lowTime: Number(selected[lowIndex].time),
        firstOpen: openPrice,
        lastClose: closePrice,
        direction,
        bullish: direction === 'bullish',
        points,
        levels,
        zones,
        excludedForming: closed.length > 0 && closed.length < candles.length,
    };
}

export function summarizeAutoFibonacci(model, digits = 3) {
    if (!model || !model.valid) {
        if (model?.reason === 'same-field') {
            return {
                valid: false,
                label: 'From aur To same OHLC field — alag fields choose karein',
                direction: null,
                lookback: model?.actualLookback ?? 0,
            };
        }

        if (model?.reason === 'no-range') {
            return {
                valid: false,
                label: 'Combined OHLC range zero — alag From / To choose karein',
                direction: null,
                lookback: model?.actualLookback ?? 0,
            };
        }

        return {
            valid: false,
            label: 'Auto Fibonacci hidden · closed candle data ka wait',
            direction: null,
            lookback: model?.actualLookback ?? 0,
        };
    }

    const precision = Math.max(0, Math.min(10, Number(digits) || 3));
    const count = model.actualLookback;
    const pairLabel = `${model.fromLabel} → ${model.toLabel}`;
    const prefix = model.anchorMode === 'auto' ? 'Auto · ' : '';

    return {
        valid: true,
        label: `Closed ${count} candle${count === 1 ? '' : 's'} · ${prefix}${pairLabel} · H ${model.high.toFixed(precision)} / L ${model.low.toFixed(precision)}`,
        direction: model.direction,
        lookback: count,
    };
}

function hexToRgba(hex, alpha = 1) {
    const match = /^#?([0-9a-f]{6})$/i.exec(String(hex || ''));

    if (!match) {
        return `rgba(100, 116, 139, ${alpha})`;
    }

    const value = parseInt(match[1], 16);
    const r = (value >> 16) & 255;
    const g = (value >> 8) & 255;
    const b = value & 255;

    return `rgba(${r}, ${g}, ${b}, ${alpha})`;
}

function lineDash(style) {
    switch (Number(style)) {
        case 1:
            return [1, 4];
        case 2:
            return [6, 4];
        case 3:
            return [10, 6];
        case 4:
            return [1, 8];
        default:
            return [];
    }
}

function roundRectPath(ctx, x, y, width, height, radius) {
    const r = Math.min(radius, width / 2, height / 2);

    ctx.beginPath();
    ctx.moveTo(x + r, y);
    ctx.lineTo(x + width - r, y);
    ctx.quadraticCurveTo(x + width, y, x + width, y + r);
    ctx.lineTo(x + width, y + height - r);
    ctx.quadraticCurveTo(x + width, y + height, x + width - r, y + height);
    ctx.lineTo(x + r, y + height);
    ctx.quadraticCurveTo(x, y + height, x, y + height - r);
    ctx.lineTo(x, y + r);
    ctx.quadraticCurveTo(x, y, x + r, y);
    ctx.closePath();
}

function drawTag(ctx, text, anchorX, centerY, color, env, { side = 'right', filled = false, minLeft = 4, maxRight = env.paneWidth - 4 } = {}) {
    ctx.save();
    ctx.font = '800 10px Inter, ui-sans-serif, system-ui, sans-serif';
    const textWidth = ctx.measureText(text).width;
    const dotWidth = filled ? 0 : 9;
    const padX = 6;
    const width = Math.ceil(textWidth) + padX * 2 + dotWidth;
    const height = 17;
    const anchor = side === 'left'
        ? Math.max(anchorX, minLeft)
        : Math.min(anchorX, maxRight);
    let left = side === 'left' ? anchor : anchor - width;

    left = Math.max(minLeft, Math.min(left, maxRight - width));

    const top = centerY - height / 2;

    roundRectPath(ctx, left, top, width, height, 5);
    ctx.fillStyle = filled
        ? hexToRgba(color, env.dark ? 0.92 : 0.94)
        : (env.dark ? 'rgba(15, 23, 42, 0.9)' : 'rgba(255, 255, 255, 0.95)');
    ctx.fill();
    ctx.lineWidth = 1;
    ctx.strokeStyle = filled ? 'rgba(255, 255, 255, 0.28)' : hexToRgba(color, env.dark ? 0.72 : 0.62);
    ctx.stroke();

    let textX = left + padX;

    if (!filled) {
        ctx.beginPath();
        ctx.arc(left + padX + 2.5, centerY, 2.5, 0, Math.PI * 2);
        ctx.fillStyle = color;
        ctx.fill();
        textX += dotWidth;
    }

    ctx.fillStyle = filled ? '#FFFFFF' : (env.dark ? '#F1F5F9' : '#0F172A');
    ctx.textAlign = 'left';
    ctx.textBaseline = 'middle';
    ctx.fillText(text, textX, centerY + 0.5);
    ctx.restore();

    return { left, top, width, height };
}

function levelLabelText(level, showRatioLabels = true, showPriceLabels = true) {
    const parts = [];
    const ratioText = level.ratioText || formatFibRatio(level.ratio);
    const customLabel = typeof level.label === 'string' ? level.label.trim() : '';
    const label = customLabel !== '' ? customLabel : ratioText;

    if (showRatioLabels && level.showRatio !== false) {
        if (customLabel !== '' && customLabel !== ratioText) {
            parts.push(customLabel, ratioText);
        } else {
            parts.push(label);
        }
    }

    if (showPriceLabels && level.showPrice !== false) {
        parts.push(Number(level.price).toFixed(Math.max(0, Math.min(10, Number(level.digits) || 3))));
    }

    return parts.join(' · ');
}

export function paintAutoFibonacci(ctx, model, env, settings) {
    if (!model || !model.valid || !settings || settings.enabled === false || !env?.mapper) {
        return;
    }

    const mapper = env.mapper;
    const width = env.paneWidth;
    const height = env.paneHeight;

    if (!(width > 0) || !(height > 0)) {
        return;
    }

    const digits = Math.max(0, Math.min(10, Number(env.digits) || 3));
    const xStart = mapper.timeToX(model.startTime);
    const xEnd = mapper.timeToX(model.endTime);

    if (!Number.isFinite(xStart) || !Number.isFinite(xEnd)) {
        return;
    }

    const nextX = mapper.timeToX(model.endTime + model.step);
    const stepPx = Number.isFinite(nextX) ? Math.max(4, Math.abs(nextX - xEnd)) : 8;
    const halfBar = Math.min(12, Math.max(2, stepPx / 2));
    let x1 = xStart - halfBar;
    let x2 = width;

    if (settings.extendMode === 'chart') {
        // Auto Fib levels are read across the whole visible chart, not only the tiny space to the right of the anchor candle.
        x1 = 0;
        x2 = width;
    } else if (settings.extendMode === 'range') {
        x2 = xEnd + halfBar;
    } else if (settings.extendMode === 'custom') {
        const bars = Math.round(clampNumber(settings.extendBars, AUTO_FIB_EXTEND_BARS_MIN, AUTO_FIB_EXTEND_BARS_MAX, 20));
        x2 = mapper.timeToX(model.endTime + model.step * bars);
        x2 = Number.isFinite(x2) ? x2 + halfBar : width;
    }

    const drawX1 = Math.max(0, Math.min(width, x1));
    const drawX2 = Math.max(0, Math.min(width, x2));

    if (!Number.isFinite(drawX1) || !Number.isFinite(drawX2) || drawX2 <= drawX1 + 2) {
        return;
    }

    const minLeft = Math.max(4, (Number(env.insetLeft) || 0) + 4);
    const maxRight = width - 4;
    const labelSide = settings.labelSide === 'left' ? 'left' : 'right';
    const labelAnchor = labelSide === 'left' ? drawX1 + 6 : drawX2 - 6;

    ctx.save();
    ctx.beginPath();
    ctx.rect(0, 0, width, height);
    ctx.clip();

    // 1) Zone fills (e.g. Golden Zone / OTE / custom zones).
    for (const zone of model.zones || []) {
        const topY = mapper.priceToY(zone.top);
        const bottomY = mapper.priceToY(zone.bottom);

        if (!Number.isFinite(topY) || !Number.isFinite(bottomY)) {
            continue;
        }

        const top = Math.min(topY, bottomY);
        const bottom = Math.max(topY, bottomY);

        if (bottom < 0 || top > height) {
            continue;
        }

        const y0 = Math.max(0, top);
        const y1 = Math.min(height, bottom);
        const alpha = Math.min(0.78, Math.max(0.04, Number(zone.opacity) / 100 * (env.dark ? 1.15 : 1)));

        ctx.fillStyle = hexToRgba(zone.color, alpha);
        ctx.fillRect(drawX1, y0, drawX2 - drawX1, Math.max(1, y1 - y0));

        ctx.save();
        ctx.strokeStyle = hexToRgba(zone.color, env.dark ? 0.55 : 0.42);
        ctx.lineWidth = 1;
        ctx.setLineDash([3, 3]);
        ctx.beginPath();

        if (top >= 0) {
            ctx.moveTo(drawX1, Math.round(top) + 0.5);
            ctx.lineTo(drawX2, Math.round(top) + 0.5);
        }

        if (bottom <= height) {
            ctx.moveTo(drawX1, Math.round(bottom) - 0.5);
            ctx.lineTo(drawX2, Math.round(bottom) - 0.5);
        }

        ctx.stroke();
        ctx.restore();

        if (zone.showLabel !== false && zone.label && y1 - y0 >= 9) {
            // Zone badge sits on the opposite side of the level tags so both stay readable on narrow pockets.
            const zoneSide = labelSide === 'right' ? 'left' : 'right';
            const zoneAnchor = zoneSide === 'left' ? drawX1 + 8 : drawX2 - 8;

            drawTag(ctx, zone.label, zoneAnchor, (y0 + y1) / 2, zone.color, env, { side: zoneSide, filled: true, minLeft, maxRight });
        }
    }

    // 2) Anchor swing connector + A / B markers (the chosen OHLC pair).
    const anchorA = model.points?.[model.fromField] || { price: model.fromPrice, time: model.startTime };
    const anchorB = model.points?.[model.toField] || { price: model.toPrice, time: model.endTime };
    const aX = mapper.timeToX(anchorA.time);
    const aY = mapper.priceToY(anchorA.price);
    const bX = mapper.timeToX(anchorB.time);
    const bY = mapper.priceToY(anchorB.price);

    if (settings.showSwingLine !== false && [aX, aY, bX, bY].every(Number.isFinite)) {
        ctx.save();
        ctx.strokeStyle = env.dark ? 'rgba(148, 163, 184, 0.7)' : 'rgba(71, 85, 105, 0.5)';
        ctx.lineWidth = 1;
        ctx.setLineDash([2, 4]);
        ctx.beginPath();
        ctx.moveTo(aX, aY);
        ctx.lineTo(bX, bY);
        ctx.stroke();
        ctx.restore();
    }

    if (settings.showSwingMarkers !== false) {
        for (const marker of [
            { x: aX, y: aY, color: '#3B82F6', text: model.fromShort || 'A' },
            { x: bX, y: bY, color: '#F59E0B', text: model.toShort || 'B' },
        ]) {
            if (![marker.x, marker.y].every(Number.isFinite) || marker.y < -12 || marker.y > height + 12) {
                continue;
            }

            ctx.save();
            ctx.beginPath();
            ctx.arc(marker.x, marker.y, 4, 0, Math.PI * 2);
            ctx.fillStyle = marker.color;
            ctx.fill();
            ctx.lineWidth = 1.5;
            ctx.strokeStyle = env.dark ? '#0F172A' : '#FFFFFF';
            ctx.stroke();
            ctx.font = '900 9px Inter, ui-sans-serif, system-ui, sans-serif';
            ctx.textBaseline = 'middle';
            ctx.textAlign = 'left';
            ctx.fillStyle = marker.color;
            ctx.strokeStyle = env.dark ? 'rgba(15, 23, 42, 0.9)' : 'rgba(255, 255, 255, 0.95)';
            ctx.lineWidth = 2.5;
            ctx.strokeText(marker.text, marker.x + 6, marker.y - 6);
            ctx.fillText(marker.text, marker.x + 6, marker.y - 6);
            ctx.restore();
        }
    }

    // 3) Horizontal Fibonacci levels.
    const visibleLevels = [];

    for (const level of model.levels || []) {
        const y = mapper.priceToY(level.price);

        if (!Number.isFinite(y)) {
            continue;
        }

        if (y >= -2 && y <= height + 2) {
            ctx.save();
            ctx.strokeStyle = level.color;
            ctx.lineWidth = level.width;
            ctx.lineCap = 'round';
            ctx.setLineDash(lineDash(level.style));
            ctx.beginPath();
            ctx.moveTo(drawX1, Math.round(y) + 0.5);
            ctx.lineTo(drawX2, Math.round(y) + 0.5);
            ctx.stroke();
            ctx.restore();

            visibleLevels.push({ ...level, y, digits });
        }
    }

    // 4) Level tags (stacked so nearby levels stay readable; lines remain on exact price).
    visibleLevels.sort((a, b) => a.y - b.y);

    let lastBottom = -Infinity;

    const showLabels = settings.showLabels !== false;
    const showRatioLabels = showLabels && settings.showRatioLabels !== false;
    const showPriceLabels = showLabels && settings.showPriceLabels !== false;

    for (const level of visibleLevels) {
        const text = levelLabelText({ ...level, digits }, showRatioLabels, showPriceLabels);

        if (text === '') {
            continue;
        }

        const tagHeight = 17;
        const gap = 3;
        let top = level.y - tagHeight / 2;

        if (top < lastBottom + gap) {
            top = lastBottom + gap;
        }

        if (top > height - tagHeight - 3) {
            top = height - tagHeight - 3;
        }

        if (top < 3) {
            top = 3;
        }

        const centerY = top + tagHeight / 2;

        drawTag(ctx, text, labelAnchor, centerY, level.color, env, { side: labelSide, filled: false, minLeft, maxRight });
        lastBottom = top + tagHeight;
    }

    ctx.restore();
}

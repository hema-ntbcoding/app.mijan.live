/**
 * Drawing tool registry — one place that defines every supported tool, its anchor
 * point budget and default look. Mirrors App\Enums\DrawingTool on the server.
 */
import { DEFAULT_POSITION_AMOUNT, DEFAULT_POSITION_LEVERAGE, DEFAULT_POSITION_QTY, isPositionToolName } from './position';

export const CURSOR_TOOL = 'cursor';

export const DRAWING_TOOLS = {
    trend_line: { label: 'Trend line', points: 2, color: '#3b82f6', width: 2 },
    horizontal_line: { label: 'Horizontal line', points: 1, color: '#64748b', width: 1 },
    vertical_line: { label: 'Vertical line', points: 1, color: '#64748b', width: 1 },
    price_range: { label: 'Price range', points: 2, color: '#64748b', width: 1 },
    long_position: { label: 'Long position', points: 3, color: '#10b981', width: 1 },
    short_position: { label: 'Short position', points: 3, color: '#f43f5e', width: 1 },
    fib_retracement: { label: 'Fib retracement', points: 2, color: '#f59e0b', width: 1 },
    rectangle: { label: 'Rectangle', points: 2, color: '#3b82f6', width: 2 },
    circle: { label: 'Ellipse', points: 2, color: '#a855f7', width: 2 },
    brush: { label: 'Pencil', points: 0, minPoints: 2, color: '#0f172a', width: 1 },
    pin_point: { label: 'Pin point', points: 1, color: '#0891b2', width: 1 },
    fvg_zone: { label: 'FVG zone', points: 2, color: '#10b981', width: 1 },
    candle_marker: { label: 'Candle marker', points: 1, color: '#f59e0b', width: 1 },
    text: { label: 'Text note', points: 1, color: '#2563eb' },
};

export const FIB_LEVELS = [0, 0.236, 0.382, 0.5, 0.618, 0.786, 1];
export const FIB_MIN_LEVELS = 1;
export const FIB_MAX_LEVELS = 24;
export const FIB_LEVEL_LIMIT = 100;

/**
 * Returns a sorted, deduplicated copy of custom Fibonacci levels, or the defaults
 * when the stored value is missing / invalid (legacy drawings, empty arrays).
 */
export function normalizeFibLevels(value, fallback = FIB_LEVELS) {
    if (!Array.isArray(value)) {
        return [...fallback];
    }

    const clean = [];

    for (const raw of value) {
        const level = Number(raw);

        if (!Number.isFinite(level) || level < -FIB_LEVEL_LIMIT || level > FIB_LEVEL_LIMIT) {
            continue;
        }

        const rounded = Math.round(level * 1e6) / 1e6;

        if (!clean.some((existing) => Math.abs(existing - rounded) < 1e-6)) {
            clean.push(rounded);
        }
    }

    clean.sort((a, b) => a - b);

    return clean.length ? clean : [...fallback];
}

export function fibLevelsFor(settings) {
    return normalizeFibLevels(settings?.fibLevels);
}

export const DEFAULT_FONT_SIZE = 12;

export const COLOR_PALETTE = [
    '#3b82f6', '#0891b2', '#8b5cf6', '#ec4899', '#f43f5e',
    '#f59e0b', '#10b981', '#64748b', '#0f172a', '#ffffff',
];

/**
 * Which style properties actually change how a tool is painted. Mirrors painter.js.
 */
export const TOOL_STYLE = {
    trend_line: { color: true, width: true },
    horizontal_line: { color: true, width: true, lineText: true },
    vertical_line: { color: true, width: true, lineText: true },
    price_range: { color: true, width: true, fill: true, range: true },
    long_position: { position: true, labels: true },
    short_position: { position: true, labels: true },
    fib_retracement: { color: true, fill: true, fib: true },
    rectangle: { color: true, width: true, fill: true, rectangle: true },
    circle: { color: true, width: true, fill: true },
    brush: { color: true, width: true },
    pin_point: { color: true, pin: true, lineText: true },
    fvg_zone: { color: true, width: true, fill: true, aiMarker: true },
    candle_marker: { color: true, width: true, aiMarker: true },
    text: { color: true, text: true, fontSize: true },
};

export function styleCapabilities(tool) {
    return TOOL_STYLE[tool] || {};
}

/**
 * Editable anchor coordinates per tool — shown in the properties panel as numeric
 * price / time fields. Tools whose anchors carry no meaning for one axis hide it
 * (horizontal line → price only, vertical line → time only), freehand brush has none.
 */
export const TOOL_COORDS = {
    trend_line: [{ label: 'Point 1', price: true, time: true }, { label: 'Point 2', price: true, time: true }],
    horizontal_line: [{ label: '', price: true, time: false }],
    vertical_line: [{ label: '', price: false, time: true }],
    price_range: [{ label: 'Point 1', price: true, time: true }, { label: 'Point 2', price: true, time: true }],
    long_position: [{ label: 'Entry', price: true, time: true }, { label: 'Target', price: true, time: true }, { label: 'Stop', price: true, time: true }],
    short_position: [{ label: 'Entry', price: true, time: true }, { label: 'Target', price: true, time: true }, { label: 'Stop', price: true, time: true }],
    fib_retracement: [{ label: 'Point 1', price: true, time: true }, { label: 'Point 2', price: true, time: true }],
    rectangle: [{ label: 'Point 1', price: true, time: true }, { label: 'Point 2', price: true, time: true }],
    circle: [{ label: 'Point 1', price: true, time: true }, { label: 'Point 2', price: true, time: true }],
    pin_point: [{ label: 'Pin', price: true, time: true }],
    fvg_zone: [{ label: 'Start', price: true, time: true }, { label: 'End', price: true, time: true }],
    candle_marker: [{ label: 'Candle', price: true, time: true }],
    text: [{ label: 'Position', price: true, time: true }],
};

export function coordinateRows(tool) {
    return TOOL_COORDS[tool] || [];
}

export function isDrawingTool(tool) {
    return typeof tool === 'string' && Object.prototype.hasOwnProperty.call(DRAWING_TOOLS, tool);
}

/**
 * Built-in tool guidance for the AI action layer.
 * Policy: AI markings must prefer these built-in tools first; a custom drawing is
 * only allowed when no built-in tool can represent the requested marking.
 */
const AI_TOOL_USE_CASES = {
    trend_line: 'Trendlines, diagonal levels, channels, wedges and harmonic legs (one per segment)',
    horizontal_line: 'Support/resistance or any horizontal price level; optional custom text with left/center/right alignment',
    vertical_line: 'Time/event markers, session opens or vertical levels; optional custom text with left/center/right alignment',
    price_range: 'Measure a move or range (price difference, %, bars, duration)',
    long_position: 'Long trade idea with entry, target and stop levels (risk/reward box)',
    short_position: 'Short trade idea with entry, target and stop levels (risk/reward box)',
    fib_retracement: 'Fibonacci retracement levels between two anchors; ratios are editable',
    rectangle: 'Supply/demand, order-block, range or zone boxes; supports fill, extendLeft/extendRight and showPriceLabels',
    circle: 'Elliptical highlights or rounded zones',
    brush: 'Freehand pencil annotation only when no geometric built-in tool fits',
    pin_point: 'Exact price/time annotation with price, date/time toggles, optional custom text and auto HR/VR lines',
    fvg_zone: 'Fair value gap / imbalance zone (bullish or bearish); prefer over a generic rectangle for FVG markings',
    candle_marker: 'Highlight a specific candle pattern such as hammer, engulfing or doji',
    text: 'Standalone text note at a price/time coordinate',
};

export const AI_DRAWING_POLICY = Object.freeze({
    strategy: 'built-in-first',
    fallbackTool: 'custom_drawing',
    fallbackWhen: 'No built-in tool can represent the requested marking, or the user explicitly asks for a custom drawing.',
});

export function aiDrawingToolCatalog() {
    return Object.entries(DRAWING_TOOLS).map(([tool, def]) => ({
        tool,
        label: def.label,
        points: def.points,
        tier: 'built-in',
        style: Object.keys(TOOL_STYLE[tool] || {}),
        bestFor: AI_TOOL_USE_CASES[tool] || def.label,
    }));
}

export function toolDef(tool) {
    return DRAWING_TOOLS[tool] || null;
}

export function isPositionTool(tool) {
    return tool === 'long_position' || tool === 'short_position';
}

export function isFreehandTool(tool) {
    return tool === 'brush';
}

/**
 * Number of anchor points a tool needs before it can be committed (brush is freehand).
 */
export function maxPoints(tool) {
    return toolDef(tool)?.points ?? 2;
}

export function defaultSettings(tool) {
    const def = toolDef(tool);
    const base = {
        color: def?.color || '#3b82f6',
        width: def?.width ?? 2,
    };

    if (isPositionToolName(tool)) {
        return { ...base, amount: DEFAULT_POSITION_AMOUNT, qty: DEFAULT_POSITION_QTY, leverage: DEFAULT_POSITION_LEVERAGE, slMode: 'points', tpMode: 'points', showLabels: true, showAxisLabels: true };
    }

    if (tool === 'fib_retracement') {
        return { ...base, fibLevels: [...FIB_LEVELS] };
    }

    if (tool === 'rectangle') {
        return { ...base, extendLeft: false, extendRight: false, showPriceLabels: true };
    }

    if (tool === 'price_range') {
        return {
            ...base,
            fill: true,
            autoColor: true,
            showDiagonal: true,
            showLabel: true,
            showPercent: true,
            showPoints: true,
            showPriceDiff: true,
            showBars: true,
            showDuration: true,
            labelPosition: 'top',
            label: '',
        };
    }

    if (tool === 'horizontal_line' || tool === 'vertical_line') {
        return { ...base, text: '', textAlign: 'right' };
    }

    if (tool === 'pin_point') {
        return {
            ...base,
            text: '',
            textAlign: 'right',
            showPrice: true,
            showDate: true,
            showTime: true,
            labelBg: '#0f172a',
            labelPosition: 'top',
            showHLine: false,
            showVLine: false,
            hLineColor: '#64748b',
            vLineColor: '#64748b',
        };
    }

    if (tool === 'fvg_zone') {
        return { ...base, direction: 'bullish', fill: true, label: '' };
    }

    if (tool === 'candle_marker') {
        return { ...base, direction: 'neutral', pattern: '', label: '' };
    }

    return base;
}

/**
 * Default protective stop for a position preview: half of the target distance (R:R 1:2).
 */
export function derivedStop(tool, entry, target) {
    const risk = Math.abs(target.price - entry.price) / 2;
    const price = tool === 'long_position' ? entry.price - risk : entry.price + risk;

    return { time: target.time, price: Math.max(entry.price * 0.01, price) };
}

export function normalizeDrawing(raw) {
    const points = (Array.isArray(raw.points) ? raw.points : []).map((point) => ({
        time: Number(point.time),
        price: Number(point.price),
    }));

    if (isPositionToolName(raw.tool) && points.length >= 3) {
        // Heal boxes saved before the columns were locked together: target & stop share the right edge.
        const right = Math.max(points[1].time, points[2].time);

        points[1].time = right;
        points[2].time = right;
    }

    return {
        id: raw.id,
        tool: raw.tool,
        points,
        settings: raw.settings && typeof raw.settings === 'object' ? { ...raw.settings } : {},
        timeframe: raw.timeframe || null,
        source: raw.source === 'ai' ? 'ai' : 'user',
        group_id: raw.group_id ?? null,
        label: raw.label ?? null,
        created_at: raw.created_at ?? null,
    };
}

export function cloneDrawing(drawing) {
    return {
        ...drawing,
        points: drawing.points.map((point) => ({ time: point.time, price: point.price })),
        settings: { ...(drawing.settings || {}) },
    };
}

export function clamp(value, min, max) {
    return Math.min(max, Math.max(min, value));
}

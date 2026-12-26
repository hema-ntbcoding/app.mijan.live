/**
 * Long / short position helpers — risk & reward maths shared by the painter and the
 * properties panel. All distances derive from the three anchors (entry, target, stop):
 *   - "points"  → absolute price distance (quote currency)
 *   - "percent" → distance as a % of the entry price
 *   - "amount"  → P&L in account currency for the configured entry amount
 */

export const POSITION_MODES = ['points', 'percent', 'amount'];
export const DEFAULT_POSITION_AMOUNT = 1000;
export const DEFAULT_POSITION_QTY = 0.01;
export const DEFAULT_POSITION_LEVERAGE = 500;
export const DEFAULT_POSITION_STOP_POINTS = 2;
export const DEFAULT_POSITION_TARGET_POINTS = 4;
export const MAX_POSITION_LEVERAGE = 1000;

/** Instrument points (ticks) → price distance: 2500 points on a 3-digit symbol = 2.500 price. */
export function pointsToPriceDistance(points, digits = 0) {
    const value = Number(points);

    if (!Number.isFinite(value) || value <= 0) {
        return 0;
    }

    return value / Math.pow(10, Math.max(0, Number(digits) || 0));
}

/** Price distance → instrument points (ticks): 2.500 price on a 3-digit symbol = 2500 points. */
export function priceDistanceToPoints(distance, digits = 0) {
    const value = Number(distance);

    if (!Number.isFinite(value)) {
        return 0;
    }

    return value * Math.pow(10, Math.max(0, Number(digits) || 0));
}

export function isPositionToolName(tool) {
    return tool === 'long_position' || tool === 'short_position';
}

export function directionFor(tool) {
    return tool === 'short_position' ? -1 : 1;
}

export function normalizePositionSettings(settings = {}, entryPrice = null) {
    const amount = Number(settings?.amount);
    const safeAmount = Number.isFinite(amount) && amount > 0 ? amount : DEFAULT_POSITION_AMOUNT;
    const rawQty = Number(settings?.qty);
    const rawLeverage = Number(settings?.leverage);
    const leverage = Number.isFinite(rawLeverage) && rawLeverage >= 1 && rawLeverage <= MAX_POSITION_LEVERAGE
        ? rawLeverage
        : DEFAULT_POSITION_LEVERAGE;
    let qty;

    if (Number.isFinite(rawQty) && rawQty > 0) {
        qty = rawQty;
    } else if (Number.isFinite(entryPrice) && entryPrice > 0) {
        qty = safeAmount / entryPrice;
    } else {
        qty = 0;
    }

    return {
        amount: safeAmount,
        qty,
        leverage,
        slMode: POSITION_MODES.includes(settings?.slMode) ? settings.slMode : 'percent',
        tpMode: POSITION_MODES.includes(settings?.tpMode) ? settings.tpMode : 'percent',
    };
}

/**
 * @param {string} tool
 * @param {Array<{time:number, price:number}>} points  [entry, target, stop]
 */
export function positionMetrics(tool, points, settings = {}) {
    const entry = points?.[0];
    const target = points?.[1];
    const stop = points?.[2];

    if (!entry || !target || !stop) {
        return null;
    }

    const entryPrice = Number(entry.price);

    if (!Number.isFinite(entryPrice) || entryPrice <= 0) {
        return null;
    }

    const { amount, qty, leverage, slMode, tpMode } = normalizePositionSettings(settings, entryPrice);
    const risk = Math.abs(entryPrice - Number(stop.price));
    const reward = Math.abs(Number(target.price) - entryPrice);
    const riskPct = (risk / entryPrice) * 100;
    const rewardPct = (reward / entryPrice) * 100;
    const ratio = risk > 0 ? reward / risk : 0;
    const positionValue = qty * entryPrice;
    const margin = leverage > 0 ? positionValue / leverage : positionValue;
    const riskAmount = risk * qty;
    const rewardAmount = reward * qty;

    return {
        direction: directionFor(tool),
        entryPrice,
        stopPrice: Number(stop.price),
        targetPrice: Number(target.price),
        risk,
        reward,
        riskPct,
        rewardPct,
        ratio,
        amount,
        qty,
        leverage,
        positionValue,
        margin,
        slMode,
        tpMode,
        riskAmount,
        rewardAmount,
        riskRoiPct: margin > 0 ? (riskAmount / margin) * 100 : 0,
        rewardRoiPct: margin > 0 ? (rewardAmount / margin) * 100 : 0,
        marginRiskPct: positionValue > 0 ? (riskAmount / positionValue) * 100 : 0,
    };
}

/**
 * Convert a value typed in the given unit into a price distance (null when invalid).
 */
export function distanceFromValue(value, mode, entryPrice, qty, digits = 0) {
    const v = Number(value);

    if (!Number.isFinite(v) || v <= 0 || !(entryPrice > 0)) {
        return null;
    }

    if (mode === 'points') {
        return pointsToPriceDistance(v, digits);
    }

    if (mode === 'percent') {
        return (entryPrice * v) / 100;
    }

    if (mode === 'amount') {
        return qty > 0 ? v / qty : null;
    }

    return null;
}

/**
 * Convert a price distance into the given unit for display / editing.
 */
export function valueFromDistance(distance, mode, entryPrice, qty, digits = 0) {
    if (!Number.isFinite(distance) || !(entryPrice > 0)) {
        return 0;
    }

    if (mode === 'points') {
        return priceDistanceToPoints(distance, digits);
    }

    if (mode === 'percent') {
        return (distance / entryPrice) * 100;
    }

    if (mode === 'amount') {
        return qty > 0 ? distance * qty : 0;
    }

    return 0;
}

export function stopPriceFor(tool, entryPrice, distance) {
    return entryPrice - directionFor(tool) * distance;
}

export function targetPriceFor(tool, entryPrice, distance) {
    return entryPrice + directionFor(tool) * distance;
}

export function formatMoney(value) {
    const n = Number(value);

    if (!Number.isFinite(n)) {
        return '0.00';
    }

    const abs = Math.abs(n);

    if (abs >= 1e9) {
        return `${(n / 1e9).toFixed(2)}B`;
    }

    if (abs >= 1e6) {
        return `${(n / 1e6).toFixed(2)}M`;
    }

    if (abs >= 1e3) {
        return n.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    return n.toFixed(2);
}

/** 2.358 → "2.358", 2 → "2" (up to 3 decimals, trailing zeros trimmed). */
export function formatPositionPct(pct) {
    const value = Number(pct);

    return Number.isFinite(value) ? String(Number(value.toFixed(3))) : '0';
}

/** Price distance expressed in ticks (instrument tick = 10^-digits), grouped: 891.42 @ 2 digits → "89,142". */
export function formatPositionTicks(distance, digits) {
    const value = Number(distance) * Math.pow(10, Math.max(0, Number(digits) || 0));

    return Number.isFinite(value) ? Math.round(value).toLocaleString('en-US') : '0';
}

/** Position quantity: 39 → "39", 0.0215305 → "0.021531". */
export function formatPositionQty(qty) {
    const value = Number(qty);

    if (!Number.isFinite(value) || value <= 0) {
        return '0';
    }

    return value.toLocaleString('en-US', { maximumFractionDigits: value >= 1 ? 4 : 6 });
}

/** Leverage trimmed: 1 → "1x", 12.5 → "12.5x". */
export function formatLeverage(leverage) {
    const value = Number(leverage);

    return Number.isFinite(value) && value > 0 ? `${Number(value.toFixed(2))}x` : '1x';
}

/** Risk/Reward ratio trimmed: 1.5 → "1.5", 2 → "2", 0.5823 → "0.58". */
export function formatPositionRatio(ratio) {
    const value = Number(ratio);

    return Number.isFinite(value) && value > 0 ? String(Number(value.toFixed(2))) : '0';
}

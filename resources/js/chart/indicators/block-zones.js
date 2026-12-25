/**
 * Institutional block detection — port of the MQL5 SMC Visual Engine
 * (SMC_Engine/Core/OrderBlocks.mqh + Renderers/OrderBlockRenderer.mqh):
 * validated bullish/bearish order blocks (demand / supply), breaker blocks
 * (order-block inversion on a body close beyond the zone) and rejection
 * blocks (wick absorption), with MQL ray-traced mitigation starting two
 * bars after the origin candle and the 50% mean threshold midline.
 */

import { computeFvgZones } from './fvg-zones.js';

export const BLOCK_TYPES = [
    {
        key: 'OB_BULL',
        code: 'OB-D',
        tag: 'OB [Demand]',
        name: 'Bullish Order Block',
        hint: 'Demand zone · last bearish candle before a bullish FVG',
        group: 'Order Block',
        accent: '#089981',
        soft: '#dcf7e6',
        marker: 'box',
        fontSize: 9,
    },
    {
        key: 'OB_BEAR',
        code: 'OB-S',
        tag: 'OB [Supply]',
        name: 'Bearish Order Block',
        hint: 'Supply zone · last bullish candle before a bearish FVG',
        group: 'Order Block',
        accent: '#dc3232',
        soft: '#ffe1e1',
        marker: 'box',
        fontSize: 9,
    },
    {
        key: 'BREAKER_BULL',
        code: 'BB-S',
        tag: 'BB [Support]',
        name: 'Bullish Breaker',
        hint: 'Bearish OB flipped to support on a body close above',
        group: 'Breaker Block',
        accent: '#00bfff',
        soft: '#e1f0ff',
        marker: 'box',
        fontSize: 9,
    },
    {
        key: 'BREAKER_BEAR',
        code: 'BB-R',
        tag: 'BB [Resist]',
        name: 'Bearish Breaker',
        hint: 'Bullish OB flipped to resistance on a body close below',
        group: 'Breaker Block',
        accent: '#ff4500',
        soft: '#ffeedc',
        marker: 'box',
        fontSize: 9,
    },
    {
        key: 'REJECT_BULL',
        code: 'RB-D',
        tag: 'RB [Wick Demand]',
        name: 'Bullish Rejection',
        hint: 'Lower-wick absorption · demand block',
        group: 'Rejection Block',
        accent: '#9370db',
        soft: '#f5ebff',
        marker: 'box',
        fontSize: 8,
    },
    {
        key: 'REJECT_BEAR',
        code: 'RB-S',
        tag: 'RB [Wick Supply]',
        name: 'Bearish Rejection',
        hint: 'Upper-wick absorption · supply block',
        group: 'Rejection Block',
        accent: '#9932cc',
        soft: '#faebfa',
        marker: 'box',
        fontSize: 8,
    },
];

export const BLOCK_BY_TYPE = Object.fromEntries(BLOCK_TYPES.map((item) => [item.key, item]));

export const BLOCK_TYPE_KEYS = BLOCK_TYPES.map((item) => item.key);

const HEX_COLOR = /^#[0-9a-f]{6}$/i;
const MAX_LABEL_LENGTH = 24;

function cleanColor(value, fallback) {
    return typeof value === 'string' && HEX_COLOR.test(value) ? value.toLowerCase() : fallback;
}

function cleanLabel(value, fallback) {
    return typeof value === 'string' ? value.slice(0, MAX_LABEL_LENGTH) : fallback;
}

export const DEFAULT_BLOCK_SETTINGS = {
    enabled: false,
    midline: false,
    unmitigatedOnly: false,
    greyUsed: true,
    showUsed: true,
    usedColor: '#64748b',
    usedLabel: 'Used',
    fillOpacity: 14,
    types: {
        OB_BULL: { visible: true, color: '#089981', label: 'OB [Demand]' },
        OB_BEAR: { visible: true, color: '#dc3232', label: 'OB [Supply]' },
        BREAKER_BULL: { visible: true, color: '#00bfff', label: 'BB [Support]' },
        BREAKER_BEAR: { visible: true, color: '#ff4500', label: 'BB [Resist]' },
        // Rejection blocks fire on most dominant-wick candles — opt-in to keep the default view clean.
        REJECT_BULL: { visible: false, color: '#9370db', label: 'RB [Wick Demand]' },
        REJECT_BEAR: { visible: false, color: '#9932cc', label: 'RB [Wick Supply]' },
    },
};

export function normalizeBlockSettings(raw) {
    const source = raw && typeof raw === 'object' ? raw : {};
    const sourceTypes = source.types && typeof source.types === 'object' ? source.types : source;
    const opacity = source.fillOpacity === null || source.fillOpacity === undefined || source.fillOpacity === ''
        ? Number.NaN
        : Number(source.fillOpacity);
    const normalized = {
        enabled: source.enabled === true,
        midline: source.midline === true,
        unmitigatedOnly: source.unmitigatedOnly === true,
        greyUsed: source.greyUsed !== false,
        showUsed: source.showUsed !== false,
        usedColor: cleanColor(source.usedColor, DEFAULT_BLOCK_SETTINGS.usedColor),
        usedLabel: cleanLabel(source.usedLabel, DEFAULT_BLOCK_SETTINGS.usedLabel),
        fillOpacity: Number.isFinite(opacity)
            ? Math.min(60, Math.max(4, Math.round(opacity)))
            : DEFAULT_BLOCK_SETTINGS.fillOpacity,
        types: {},
    };

    for (const key of BLOCK_TYPE_KEYS) {
        const defaults = DEFAULT_BLOCK_SETTINGS.types[key];
        const rawItem = sourceTypes?.[key];
        const item = rawItem && typeof rawItem === 'object' ? rawItem : {};
        const legacyVisible = typeof rawItem === 'boolean' ? rawItem : undefined;

        normalized.types[key] = {
            visible: typeof item.visible === 'boolean'
                ? item.visible
                : (legacyVisible !== undefined ? legacyVisible : defaults.visible),
            color: cleanColor(item.color, defaults.color),
            label: cleanLabel(item.label, defaults.label),
        };
    }

    return normalized;
}

function finite(value) {
    return Number.isFinite(Number(value));
}

const DEMAND_TYPES = new Set(['OB_BULL', 'BREAKER_BULL', 'REJECT_BULL']);
const SUPPLY_TYPES = new Set(['OB_BEAR', 'BREAKER_BEAR', 'REJECT_BEAR']);

/**
 * @param {Array<{time:number, open:number, high:number, low:number, close:number}>} candles chronological (oldest → newest)
 * @param {number} maxBars mirrors MQL5 hard-coded 1000-bar block lookback
 * @returns {Array<object>} blocks oldest → newest (in MQL scan order)
 */
export function computeBlockZones(candles, maxBars = 1000) {
    if (!Array.isArray(candles) || candles.length < 14) {
        return [];
    }

    const valid = candles
        .filter((candle) => candle
            && finite(candle.time)
            && finite(candle.open)
            && finite(candle.high)
            && finite(candle.low)
            && finite(candle.close))
        .map((candle) => ({
            time: Math.round(Number(candle.time)),
            open: Number(candle.open),
            high: Number(candle.high),
            low: Number(candle.low),
            close: Number(candle.close),
        }));

    const total = valid.length;

    if (total < 14) {
        return [];
    }

    valid.sort((a, b) => a.time - b.time);

    const limit = Math.min(total - 4, Math.max(1, Math.floor(Number(maxBars) || 1000)));

    if (limit < 10) {
        return [];
    }

    const latestTime = valid[total - 1].time;
    const fvgZones = computeFvgZones(valid, maxBars);
    const confirmedFvg = new Set();

    for (const zone of fvgZones) {
        if (zone.type !== 'FVG_BULL' && zone.type !== 'FVG_BEAR') {
            continue;
        }

        const timeStart = Number(zone.timeStart ?? zone.time_start ?? zone.time);

        if (Number.isFinite(timeStart)) {
            confirmedFvg.add(`${zone.type}@${timeStart}`);
        }
    }

    const blocks = [];

    const addBlock = (centerIndex, top, bottom, initialType) => {
        let type = initialType;
        let mitigationTime = latestTime;
        let mitigated = false;
        const demand = DEMAND_TYPES.has(initialType);
        const supply = SUPPLY_TYPES.has(initialType);

        // MQL ray-trace starts two series bars after the origin candle.
        for (let j = centerIndex + 2; j < total; j++) {
            if (demand) {
                if (valid[j].low <= top) {
                    mitigationTime = valid[j].time;
                    mitigated = true;

                    if (initialType === 'OB_BULL' && valid[j].close < bottom) {
                        type = 'BREAKER_BEAR';
                    }

                    break;
                }
            } else if (supply && valid[j].high >= bottom) {
                mitigationTime = valid[j].time;
                mitigated = true;

                if (initialType === 'OB_BEAR' && valid[j].close > top) {
                    type = 'BREAKER_BULL';
                }

                break;
            }
        }

        const mid = (top + bottom) / 2;

        blocks.push({
            type,
            originType: initialType,
            time: valid[centerIndex].time,
            timeStart: valid[centerIndex].time,
            time_start: valid[centerIndex].time,
            top,
            bottom,
            mid,
            midPrice: mid,
            mid_price: mid,
            mitigationTime,
            mitigation_time: mitigationTime,
            mitigated,
            isMitigated: mitigated,
            is_mitigated: mitigated,
            barIndex: centerIndex,
            bar_index: centerIndex,
        });
    };

    // Mirrors the MQL5 series loop i = limit..3 (oldest → newest; three newest bars stay reserved).
    for (let i = limit; i >= 3; i--) {
        const center = total - 1 - i;
        const bar = valid[center];
        const next1 = valid[center + 1];
        const next2 = valid[center + 2];

        // 1) Bullish Order Block (Demand): bearish candle before a confirmed bullish FVG.
        if (bar.close < bar.open) {
            if (next1.close > bar.high || next2.close > bar.high) {
                if (confirmedFvg.has(`FVG_BULL@${next1.time}`)) {
                    addBlock(center, Math.max(bar.open, bar.close), bar.low, 'OB_BULL');
                }
            }
        }

        // 2) Bearish Order Block (Supply): bullish candle before a confirmed bearish FVG.
        if (bar.close > bar.open) {
            if (next1.close < bar.low || next2.close < bar.low) {
                if (confirmedFvg.has(`FVG_BEAR@${next1.time}`)) {
                    addBlock(center, bar.high, Math.min(bar.open, bar.close), 'OB_BEAR');
                }
            }
        }

        // 3) Rejection Blocks (wick absorption): body/range ratio ≥ 2.5 with a dominant wick.
        const bodyRange = Math.abs(bar.close - bar.open);
        const totalRange = bar.high - bar.low;

        if (bodyRange > 0 && (totalRange / bodyRange) >= 2.5) {
            const upperWick = bar.high - Math.max(bar.open, bar.close);
            const lowerWick = Math.min(bar.open, bar.close) - bar.low;

            if (upperWick > (totalRange * 0.5)) {
                addBlock(center, bar.high, Math.max(bar.open, bar.close), 'REJECT_BEAR');
            } else if (lowerWick > (totalRange * 0.5)) {
                addBlock(center, Math.min(bar.open, bar.close), bar.low, 'REJECT_BULL');
            }
        }
    }

    return blocks;
}

export function summarizeBlockZones(blocks = []) {
    const counts = Object.fromEntries(BLOCK_TYPE_KEYS.map((key) => [key, 0]));

    for (const block of blocks) {
        if (Object.prototype.hasOwnProperty.call(counts, block.type)) {
            counts[block.type] += 1;
        }
    }

    return counts;
}

function hexToRgba(hex, alpha) {
    const clean = String(hex || '').replace('#', '');
    const value = clean.length === 3
        ? clean.split('').map((char) => char + char).join('')
        : clean.padEnd(6, '0').slice(0, 6);
    const r = Number.parseInt(value.slice(0, 2), 16) || 0;
    const g = Number.parseInt(value.slice(2, 4), 16) || 0;
    const b = Number.parseInt(value.slice(4, 6), 16) || 0;

    return `rgba(${r}, ${g}, ${b}, ${alpha})`;
}

function clamp(value, min, max) {
    return Math.min(max, Math.max(min, value));
}

function resolveTypeConfig(settings, meta) {
    const raw = settings?.types?.[meta.key];

    return {
        visible: raw && typeof raw === 'object' ? raw.visible !== false : true,
        color: cleanColor(raw && typeof raw === 'object' ? raw.color : null, meta.accent),
        label: raw && typeof raw === 'object' && typeof raw.label === 'string'
            ? raw.label.slice(0, MAX_LABEL_LENGTH)
            : meta.tag,
    };
}

function isBreakerType(type) {
    return type === 'BREAKER_BULL' || type === 'BREAKER_BEAR';
}

/**
 * Canvas painter for the engine overlay layer (media coordinate space).
 * Transparent glass boxes + accent borders + optional 50% mean threshold dotted
 * midlines + compact labels anchored inside the box at the right-center.
 * Mitigated OB / RB blocks render as grey "Used" zones; breaker blocks are active
 * flipped zones and keep their type color.
 */
export function paintBlockZones(ctx, blocks, env, settings) {
    if (!settings || settings.enabled === false || !Array.isArray(blocks) || blocks.length === 0 || !env?.mapper) {
        return;
    }

    const mapper = env.mapper;
    const width = env.paneWidth;
    const height = env.paneHeight;

    if (!(width > 0) || !(height > 0)) {
        return;
    }

    const rawOpacity = Number(settings.fillOpacity);
    const fillAlpha = (Number.isFinite(rawOpacity) ? Math.min(60, Math.max(4, rawOpacity)) : DEFAULT_BLOCK_SETTINGS.fillOpacity) / 100;
    const usedColor = cleanColor(settings.usedColor, DEFAULT_BLOCK_SETTINGS.usedColor);
    const usedSuffix = typeof settings.usedLabel === 'string'
        ? settings.usedLabel.slice(0, MAX_LABEL_LENGTH)
        : DEFAULT_BLOCK_SETTINGS.usedLabel;
    const visible = [];

    for (const block of blocks) {
        const meta = BLOCK_BY_TYPE[block.type];

        if (!meta) {
            continue;
        }

        const config = resolveTypeConfig(settings, meta);

        if (!config.visible) {
            continue;
        }

        const breaker = isBreakerType(meta.key);
        const isUsed = block.mitigated === true && !breaker;

        if (isUsed && settings.showUsed === false) {
            continue;
        }

        if (settings.unmitigatedOnly && block.mitigated) {
            continue;
        }

        const startTime = Number(block.timeStart ?? block.time_start ?? block.time);
        const mitigationTime = Number(block.mitigationTime ?? block.mitigation_time);
        const top = Number(block.top);
        const bottom = Number(block.bottom);
        const mid = Number.isFinite(Number(block.midPrice ?? block.mid_price))
            ? Number(block.midPrice ?? block.mid_price)
            : (top + bottom) / 2;

        if (![startTime, mitigationTime, top, bottom, mid].every(Number.isFinite)) {
            continue;
        }

        const x1 = mapper.timeToX(startTime);
        const x2 = mapper.timeToX(mitigationTime);
        const topY = mapper.priceToY(Math.max(top, bottom));
        const bottomY = mapper.priceToY(Math.min(top, bottom));

        if (![x1, x2, topY, bottomY].every(Number.isFinite)) {
            continue;
        }

        if (x2 <= x1 || x2 < 0 || x1 > width || bottomY < 0 || topY > height) {
            continue;
        }

        const drawX1 = clamp(x1, 0, width);
        const drawX2 = clamp(x2, 0, width);

        if (drawX2 <= drawX1) {
            continue;
        }

        let accent = config.color;
        let label = config.label;

        if (isUsed) {
            if (settings.greyUsed !== false) {
                accent = usedColor;
            }

            if (usedSuffix !== '') {
                label = label !== '' ? `${label} · ${usedSuffix}` : usedSuffix;
            }
        }

        visible.push({
            block,
            meta,
            accent,
            label,
            isUsed,
            breaker,
            x1,
            x2,
            drawX1,
            drawX2,
            topY,
            bottomY,
            midY: mapper.priceToY(mid),
            heightPx: bottomY - topY,
        });
    }

    if (visible.length === 0) {
        return;
    }

    ctx.save();
    ctx.beginPath();
    ctx.rect(0, 0, width, height);
    ctx.clip();

    // 1) Transparent glass box + accent border per block (oldest → newest).
    for (const item of visible) {
        const { accent, drawX1, drawX2, topY, bottomY, midY } = item;
        const boxHeight = Math.max(1, bottomY - topY);
        const bgAlpha = env.dark ? Math.min(0.8, fillAlpha * 1.15) : fillAlpha;

        ctx.fillStyle = hexToRgba(accent, bgAlpha);
        ctx.fillRect(drawX1, topY, drawX2 - drawX1, boxHeight);

        ctx.save();
        ctx.lineWidth = 1;
        ctx.strokeStyle = hexToRgba(accent, env.dark ? 0.9 : 0.82);
        ctx.beginPath();
        ctx.moveTo(drawX1, topY + 0.5);
        ctx.lineTo(drawX2, topY + 0.5);
        ctx.moveTo(drawX1, bottomY - 0.5);
        ctx.lineTo(drawX2, bottomY - 0.5);

        if (item.x1 >= 0) {
            ctx.moveTo(drawX1 + 0.5, topY);
            ctx.lineTo(drawX1 + 0.5, bottomY);
        }

        if (item.x2 <= width) {
            ctx.moveTo(drawX2 - 0.5, topY);
            ctx.lineTo(drawX2 - 0.5, bottomY);
        }

        ctx.stroke();
        ctx.restore();

        // 2) 50% Mean Threshold dotted midline.
        if (settings.midline && Number.isFinite(midY) && midY >= 0 && midY <= height) {
            ctx.save();
            ctx.setLineDash([3, 3]);
            ctx.lineWidth = 1;
            ctx.strokeStyle = hexToRgba(accent, env.dark ? 0.95 : 0.85);
            ctx.beginPath();
            ctx.moveTo(drawX1, midY + 0.5);
            ctx.lineTo(drawX2, midY + 0.5);
            ctx.stroke();
            ctx.restore();
        }
    }

    // 3) Tags — anchored inside the visible box at right-center with collision skipping.
    const tagCandidates = visible
        .filter((item) => item.heightPx >= 3 && item.label.trim() !== '')
        .map((item) => {
            const isOpen = !item.block.mitigated;
            const priority = (isOpen ? 4 : 0)
                + (item.breaker ? 2 : 0)
                + (item.isUsed ? 1 : 0)
                + Math.min(1.5, item.heightPx / 20);

            return { item, priority, barIndex: Number(item.block.barIndex ?? item.block.bar_index ?? 0) };
        })
        .sort((a, b) => (b.priority - a.priority) || (b.barIndex - a.barIndex));

    const placedTags = [];

    for (const candidate of tagCandidates) {
        const { item } = candidate;
        const { meta, accent, label, drawX2, topY, bottomY } = item;
        const fontSize = meta.fontSize;
        const chipHeight = fontSize + 5;

        ctx.save();
        ctx.font = `800 ${fontSize}px "Instrument Sans", ui-sans-serif, system-ui, -apple-system, "Segoe UI", sans-serif`;
        const textWidth = Math.ceil(ctx.measureText(label).width) + 8;
        ctx.restore();

        let chipX = drawX2 - textWidth - 4;
        chipX = clamp(chipX, 2, Math.max(2, width - textWidth - 2));

        const boxCenterY = (topY + bottomY) / 2;
        let chipY = boxCenterY - chipHeight / 2;
        chipY = clamp(chipY, 2, Math.max(2, height - chipHeight - 2));

        const overlaps = placedTags.some((rect) => (
            chipX < rect.x + rect.w + 2
            && chipX + textWidth + 2 > rect.x
            && chipY < rect.y + rect.h + 1
            && chipY + chipHeight + 1 > rect.y
        ));

        if (overlaps) {
            continue;
        }

        placedTags.push({ x: chipX, y: chipY, w: textWidth, h: chipHeight });

        ctx.save();
        ctx.fillStyle = env.dark ? 'rgba(15, 23, 42, 0.86)' : 'rgba(255, 255, 255, 0.92)';
        ctx.beginPath();
        ctx.roundRect(chipX, chipY, textWidth, chipHeight, 3);
        ctx.fill();
        ctx.lineWidth = 1;
        ctx.strokeStyle = hexToRgba(accent, env.dark ? 0.82 : 0.6);
        ctx.stroke();

        ctx.font = `800 ${fontSize}px "Instrument Sans", ui-sans-serif, system-ui, -apple-system, "Segoe UI", sans-serif`;
        ctx.textAlign = 'left';
        ctx.textBaseline = 'middle';
        ctx.fillStyle = accent;
        ctx.fillText(label, chipX + 4, chipY + chipHeight / 2 + 0.5);
        ctx.restore();
    }

    ctx.restore();
}

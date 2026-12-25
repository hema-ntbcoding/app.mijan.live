/**
 * Fair Value Gap / imbalance detection — port of the MQL5 SMC Visual Engine
 * (SMC_Engine/Core/Imbalance.mqh): standard 3-candle FVG (BISI / SIBI),
 * inversion FVG (IFVG support/resistance flip) and Volume Imbalance (body gap
 * with overlapping wicks), plus the MQL ray-traced mitigation and 50% C.E.
 * midline / unmitigated-only display controls.
 */

export const FVG_TYPES = [
    {
        key: 'FVG_BULL',
        code: 'BISI',
        tag: 'FVG [Buy]',
        name: 'Bullish FVG',
        hint: 'Buy-side demand gap',
        group: 'Standard FVG',
        accent: '#089981',
        soft: '#dcf7e6',
        marker: 'box',
        fontSize: 9,
    },
    {
        key: 'FVG_BEAR',
        code: 'SIBI',
        tag: 'FVG [Sell]',
        name: 'Bearish FVG',
        hint: 'Sell-side supply gap',
        group: 'Standard FVG',
        accent: '#dc3232',
        soft: '#ffe1e1',
        marker: 'box',
        fontSize: 9,
    },
    {
        key: 'IFVG_BULL',
        code: 'IFVG-B',
        tag: 'IFVG [Support]',
        name: 'IFVG Support',
        hint: 'Inverted bearish FVG · support flip',
        group: 'Inversion FVG',
        accent: '#00bfff',
        soft: '#e1f0ff',
        marker: 'box',
        fontSize: 9,
    },
    {
        key: 'IFVG_BEAR',
        code: 'IFVG-S',
        tag: 'IFVG [Resist]',
        name: 'IFVG Resistance',
        hint: 'Inverted bullish FVG · resistance flip',
        group: 'Inversion FVG',
        accent: '#ff4500',
        soft: '#ffeedc',
        marker: 'box',
        fontSize: 9,
    },
    {
        key: 'VOL_IMB',
        code: 'VI',
        tag: 'VI',
        name: 'Volume Imbalance',
        hint: 'Body gap · overlapping wicks',
        group: 'Volume Imbalance',
        accent: '#708090',
        soft: '#f0f2f5',
        marker: 'box',
        fontSize: 8,
    },
];

export const FVG_BY_TYPE = Object.fromEntries(FVG_TYPES.map((item) => [item.key, item]));

export const FVG_TYPE_KEYS = FVG_TYPES.map((item) => item.key);

export const DEFAULT_FVG_SETTINGS = {
    enabled: true,
    FVG_BULL: true,
    FVG_BEAR: true,
    IFVG_BULL: true,
    IFVG_BEAR: true,
    // Volume Imbalance triggers on almost every adjacent body gap — opt-in to keep the default view clean.
    VOL_IMB: false,
    midline: false,
    unmitigatedOnly: false,
};

export function normalizeFvgSettings(raw) {
    const source = raw && typeof raw === 'object' ? raw : {};
    const normalized = {
        enabled: source.enabled !== false,
        midline: source.midline === true,
        unmitigatedOnly: source.unmitigatedOnly === true,
    };

    for (const key of FVG_TYPE_KEYS) {
        normalized[key] = typeof source[key] === 'boolean' ? source[key] : DEFAULT_FVG_SETTINGS[key];
    }

    return normalized;
}

function finite(value) {
    return Number.isFinite(Number(value));
}

/**
 * @param {Array<{time:number, open:number, high:number, low:number, close:number}>} candles chronological (oldest → newest)
 * @param {number} maxBars mirrors MQL5 hard-coded 1000-bar imbalance lookback
 * @returns {Array<object>} zones oldest → newest
 */
export function computeFvgZones(candles, maxBars = 1000) {
    if (!Array.isArray(candles) || candles.length < 5) {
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

    if (total < 5) {
        return [];
    }

    valid.sort((a, b) => a.time - b.time);

    const limit = Math.min(total - 3, Math.max(1, Math.floor(Number(maxBars) || 1000)));

    if (limit < 5) {
        return [];
    }

    const latestTime = valid[total - 1].time;
    const zones = [];

    const addZone = (centerTime, top, bottom, initialType, centerIndex) => {
        let type = initialType;
        let mitigationTime = latestTime;
        let mitigated = false;

        if (initialType === 'FVG_BULL' || initialType === 'FVG_BEAR') {
            // MQL ray-trace starts two series bars after the center candle (bar right after the 3-candle pattern).
            for (let k = centerIndex + 2; k < total; k++) {
                if (initialType === 'FVG_BULL') {
                    if (valid[k].low <= top) {
                        mitigationTime = valid[k].time;
                        mitigated = true;

                        if (valid[k].close < bottom) {
                            type = 'IFVG_BEAR';
                        }

                        break;
                    }
                } else if (valid[k].high >= bottom) {
                    mitigationTime = valid[k].time;
                    mitigated = true;

                    if (valid[k].close > top) {
                        type = 'IFVG_BULL';
                    }

                    break;
                }
            }
        }

        zones.push({
            type,
            time: centerTime,
            timeStart: centerTime,
            time_start: centerTime,
            top,
            bottom,
            mid: (top + bottom) / 2,
            midPrice: (top + bottom) / 2,
            mid_price: (top + bottom) / 2,
            mitigationTime,
            mitigation_time: mitigationTime,
            mitigated,
            is_mitigated: mitigated,
            barIndex: centerIndex,
            bar_index: centerIndex,
        });
    };

    // Mirrors the MQL5 series loop i = limit..2 (oldest → newest; two newest bars are reserved).
    for (let i = limit; i >= 2; i--) {
        const center = total - 1 - i;
        const left = center - 1;
        const right = center + 1;
        const centerBar = valid[center];
        const leftBar = valid[left];
        const rightBar = valid[right];

        // BISI — Bullish FVG: Candle 1 High < Candle 3 Low.
        if (rightBar.low > leftBar.high) {
            addZone(centerBar.time, rightBar.low, leftBar.high, 'FVG_BULL', center);
        }

        // SIBI — Bearish FVG: Candle 1 Low > Candle 3 High.
        if (rightBar.high < leftBar.low) {
            addZone(centerBar.time, leftBar.low, rightBar.high, 'FVG_BEAR', center);
        }

        // Volume Imbalance: body gap with overlapping wicks (center vs older candle).
        if (centerBar.open > leftBar.close && centerBar.low <= leftBar.high) {
            addZone(centerBar.time, centerBar.open, leftBar.close, 'VOL_IMB', center);
        } else if (centerBar.open < leftBar.close && centerBar.high >= leftBar.low) {
            addZone(centerBar.time, leftBar.close, centerBar.open, 'VOL_IMB', center);
        }
    }

    return zones;
}

export function summarizeFvgZones(zones = []) {
    const counts = Object.fromEntries(FVG_TYPE_KEYS.map((key) => [key, 0]));

    for (const zone of zones) {
        if (Object.prototype.hasOwnProperty.call(counts, zone.type)) {
            counts[zone.type] += 1;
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

/**
 * Canvas painter for the engine overlay layer (media coordinate space).
 * Soft watermark boxes + accent borders + optional 50% C.E. dotted midlines
 * + compact right-edge tags, mirroring SMC_Engine/Renderers/ImbalanceRenderer.mqh.
 */
export function paintFvgZones(ctx, zones, env, settings) {
    if (!settings || settings.enabled === false || !Array.isArray(zones) || zones.length === 0 || !env?.mapper) {
        return;
    }

    const mapper = env.mapper;
    const width = env.paneWidth;
    const height = env.paneHeight;

    if (!(width > 0) || !(height > 0)) {
        return;
    }

    const visible = [];

    for (const zone of zones) {
        const meta = FVG_BY_TYPE[zone.type];

        if (!meta || settings[meta.key] === false) {
            continue;
        }

        if (settings.unmitigatedOnly && zone.mitigated) {
            continue;
        }

        const startTime = Number(zone.timeStart ?? zone.time_start ?? zone.time);
        const mitigationTime = Number(zone.mitigationTime ?? zone.mitigation_time);
        const top = Number(zone.top);
        const bottom = Number(zone.bottom);
        const mid = Number.isFinite(Number(zone.midPrice ?? zone.mid_price)) ? Number(zone.midPrice ?? zone.mid_price) : (top + bottom) / 2;

        if (![startTime, mitigationTime, top, bottom, mid].every(Number.isFinite)) {
            continue;
        }

        const x1 = mapper.timeToX(startTime);
        const x2 = mapper.timeToX(mitigationTime);
        const rawTopY = mapper.priceToY(Math.max(top, bottom));
        const rawBottomY = mapper.priceToY(Math.min(top, bottom));

        if (![x1, x2, rawTopY, rawBottomY].every(Number.isFinite)) {
            continue;
        }

        const topY = rawTopY;
        const bottomY = rawBottomY;

        if (x2 <= x1 || x2 < 0 || x1 > width || bottomY < 0 || topY > height) {
            continue;
        }

        const drawX1 = clamp(x1, 0, width);
        const drawX2 = clamp(x2, 0, width);

        if (drawX2 <= drawX1) {
            continue;
        }

        const midY = mapper.priceToY(mid);

        visible.push({
            zone,
            meta,
            x1,
            x2,
            drawX1,
            drawX2,
            topY,
            bottomY,
            midY,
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

    // 1) Soft watermark box + accent border per zone (oldest → newest).
    for (const item of visible) {
        const { meta, x1, x2, drawX1, drawX2, topY, bottomY } = item;
        const boxHeight = Math.max(1, bottomY - topY);
        const fillAlpha = env.dark ? 0.14 : 0.5;

        ctx.fillStyle = hexToRgba(meta.soft, fillAlpha);
        ctx.fillRect(drawX1, topY, drawX2 - drawX1, boxHeight);

        ctx.save();
        ctx.lineWidth = 1;
        ctx.strokeStyle = hexToRgba(meta.accent, env.dark ? 0.82 : 0.72);
        ctx.beginPath();
        ctx.moveTo(drawX1, topY + 0.5);
        ctx.lineTo(drawX2, topY + 0.5);
        ctx.moveTo(drawX1, bottomY - 0.5);
        ctx.lineTo(drawX2, bottomY - 0.5);

        if (x1 >= 0) {
            ctx.moveTo(drawX1 + 0.5, topY);
            ctx.lineTo(drawX1 + 0.5, bottomY);
        }

        if (x2 <= width) {
            ctx.moveTo(drawX2 - 0.5, topY);
            ctx.lineTo(drawX2 - 0.5, bottomY);
        }

        ctx.stroke();
        ctx.restore();

        // 2) 50% Consequent Encroachment (C.E.) dotted midline.
        if (settings.midline && Number.isFinite(item.midY) && item.midY >= 0 && item.midY <= height) {
            ctx.save();
            ctx.setLineDash([3, 3]);
            ctx.lineWidth = 1;
            ctx.strokeStyle = hexToRgba(meta.accent, env.dark ? 0.9 : 0.8);
            ctx.beginPath();
            ctx.moveTo(drawX1, item.midY + 0.5);
            ctx.lineTo(drawX2, item.midY + 0.5);
            ctx.stroke();
            ctx.restore();
        }
    }

    // 3) Compact tags — right of mitigation candle when there is room, else inside the visible zone.
    //    Tags are placed by priority (open zones → IFVG → taller/newer zones) with overlap skipping so
    //    dense 1m charts stay readable; the watermark box itself is still painted for every visible zone.
    const tagCandidates = visible
        .filter((item) => item.heightPx >= 4)
        .map((item) => {
            const isOpen = !item.zone.mitigated;
            const isInversion = String(item.meta.key).startsWith('IFVG');
            const priority = (isOpen ? 4 : 0) + (isInversion ? 2 : 0) + Math.min(1.5, item.heightPx / 20);

            return { item, priority, barIndex: Number(item.zone.barIndex ?? item.zone.bar_index ?? 0) };
        })
        .sort((a, b) => (b.priority - a.priority) || (b.barIndex - a.barIndex));

    const placedTags = [];

    for (const candidate of tagCandidates) {
        const { item } = candidate;
        const { meta, x2, drawX1, drawX2, topY, bottomY, midY } = item;
        const fontSize = meta.fontSize;
        const chipHeight = fontSize + 5;

        ctx.save();
        ctx.font = `800 ${fontSize}px "Instrument Sans", ui-sans-serif, system-ui, -apple-system, "Segoe UI", sans-serif`;
        const textWidth = Math.ceil(ctx.measureText(meta.tag).width) + 8;
        ctx.restore();

        let chipX = x2 + 3;

        if (chipX + textWidth > width - 2) {
            chipX = drawX2 - textWidth - 2;
        }

        if (chipX < drawX1 + 2) {
            chipX = drawX1 + 2;
        }

        chipX = clamp(chipX, 2, Math.max(2, width - textWidth - 2));

        let chipY = (Number.isFinite(midY) ? midY : (topY + bottomY) / 2) - chipHeight / 2;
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
        ctx.fillStyle = env.dark ? 'rgba(15, 23, 42, 0.82)' : 'rgba(255, 255, 255, 0.88)';
        ctx.beginPath();
        ctx.roundRect(chipX, chipY, textWidth, chipHeight, 3);
        ctx.fill();
        ctx.lineWidth = 1;
        ctx.strokeStyle = hexToRgba(meta.accent, env.dark ? 0.72 : 0.55);
        ctx.stroke();

        ctx.font = `800 ${fontSize}px "Instrument Sans", ui-sans-serif, system-ui, -apple-system, "Segoe UI", sans-serif`;
        ctx.textAlign = 'left';
        ctx.textBaseline = 'middle';
        ctx.fillStyle = meta.accent;
        ctx.fillText(meta.tag, chipX + 4, chipY + chipHeight / 2 + 0.5);
        ctx.restore();
    }

    ctx.restore();
}

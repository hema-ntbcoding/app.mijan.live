/**
 * SMC swing level detection — port of the MQL5 SMC Visual Engine
 * (SMC_Engine/Core/Swings.mqh): raw fractals → strict high/low alternation →
 * STH/STL → ITH/ITL promotion → LTH/LTL macro promotion,
 * plus mitigation timestamp (first candle that sweeps the level, else latest candle).
 */

export const SWING_LEVEL_TYPES = [
    { key: 'STH', label: 'STH', name: 'Short-Term High', side: 'high', group: 'Short-Term', color: '#f08080', marker: 'dot', fontSize: 9 },
    { key: 'STL', label: 'STL', name: 'Short-Term Low', side: 'low', group: 'Short-Term', color: '#3cb371', marker: 'dot', fontSize: 9 },
    { key: 'ITH', label: 'ITH', name: 'Intermediate-Term High', side: 'high', group: 'Intermediate-Term', color: '#1e90ff', marker: 'text', fontSize: 9 },
    { key: 'ITL', label: 'ITL', name: 'Intermediate-Term Low', side: 'low', group: 'Intermediate-Term', color: '#ff7f50', marker: 'text', fontSize: 9 },
    { key: 'LTH', label: 'LTH', name: 'Long-Term High', side: 'high', group: 'Long-Term', color: '#dc143c', marker: 'text', fontSize: 10 },
    { key: 'LTL', label: 'LTL', name: 'Long-Term Low', side: 'low', group: 'Long-Term', color: '#228b22', marker: 'text', fontSize: 10 },
];

export const SWING_LEVEL_BY_TYPE = Object.fromEntries(SWING_LEVEL_TYPES.map((item) => [item.key, item]));

const SWING_LEVEL_KEYS = SWING_LEVEL_TYPES.map((item) => item.key);

const HIGH_TYPES = new Set(['STH', 'ITH', 'LTH']);

export const DEFAULT_SWING_LEVEL_SETTINGS = {
    enabled: true,
    STH: { mark: true, line: true },
    STL: { mark: true, line: true },
    ITH: { mark: true, line: true },
    ITL: { mark: true, line: true },
    LTH: { mark: true, line: true },
    LTL: { mark: true, line: true },
};

export function normalizeSwingLevelSettings(raw) {
    const source = raw && typeof raw === 'object' ? raw : {};
    const normalized = { enabled: source.enabled !== false };

    for (const key of SWING_LEVEL_KEYS) {
        const item = source[key] && typeof source[key] === 'object' ? source[key] : {};

        normalized[key] = {
            mark: item.mark !== false,
            line: item.line !== false,
        };
    }

    return normalized;
}

export function cloneSwingLevelSettings(settings = DEFAULT_SWING_LEVEL_SETTINGS) {
    return normalizeSwingLevelSettings(settings);
}

function isHighSwing(type) {
    return HIGH_TYPES.has(type);
}

function finite(value) {
    return Number.isFinite(Number(value));
}

/**
 * @param {Array<{time:number, open:number, high:number, low:number, close:number}>} candles chronological (oldest → newest)
 * @param {number} maxBars mirrors MQL5 InpMaxHistoryBars
 * @returns {Array<{type:string, time:number, price:number, mitigationTime:number, disabled?:boolean, broken:boolean, barIndex:number}>}
 */
export function computeSwingLevels(candles, maxBars = 5000) {
    if (!Array.isArray(candles) || candles.length < 5) {
        return [];
    }

    const valid = candles
        .filter((candle) => candle && finite(candle.time) && finite(candle.high) && finite(candle.low))
        .map((candle) => ({
            time: Math.round(Number(candle.time)),
            high: Number(candle.high),
            low: Number(candle.low),
        }));

    if (valid.length < 5) {
        return [];
    }

    valid.sort((a, b) => a.time - b.time);

    const bars = valid.length > maxBars ? valid.slice(valid.length - maxBars) : valid;
    const total = bars.length;

    if (total < 5) {
        return [];
    }

    const raw = [];

    // MQL5 series loop i = limit..2 (oldest → newest, excluding the two newest bars and the oldest bar).
    for (let j = 1; j < total - 2; j++) {
        const current = bars[j];
        const previous = bars[j - 1];
        const next = bars[j + 1];
        const high = current.high;
        const low = current.low;
        const isHigh = (high > previous.high && high >= next.high) || (high >= previous.high && high > next.high);
        const isLow = (low < previous.low && low <= next.low) || (low <= previous.low && low < next.low);

        if (isHigh) {
            raw.push({ type: 'STH', time: current.time, price: high, barIndex: j });
        }

        if (isLow) {
            raw.push({ type: 'STL', time: current.time, price: low, barIndex: j });
        }
    }

    if (raw.length < 2) {
        return [];
    }

    // Strict alternation filter (high → low → high → low).
    const swings = [];

    for (const candidate of raw) {
        if (swings.length === 0) {
            swings.push({ ...candidate });
            continue;
        }

        const last = swings[swings.length - 1];
        const lastHigh = isHighSwing(last.type);
        const currentHigh = candidate.type === 'STH';

        if (currentHigh && lastHigh) {
            if (candidate.price >= last.price) {
                swings[swings.length - 1] = { ...candidate };
            }
        } else if (!currentHigh && !lastHigh) {
            if (candidate.price <= last.price) {
                swings[swings.length - 1] = { ...candidate };
            }
        } else {
            swings.push({ ...candidate });
        }
    }

    if (swings.length < 3) {
        return [];
    }

    // Mitigation: first newer candle that trades through the level; else the latest candle time.
    const latestTime = bars[total - 1].time;

    for (const swing of swings) {
        let mitigationTime = latestTime;
        let broken = false;
        const highSwing = isHighSwing(swing.type);

        for (let k = swing.barIndex + 1; k < total; k++) {
            const touched = highSwing ? bars[k].high >= swing.price : bars[k].low <= swing.price;

            if (touched) {
                mitigationTime = bars[k].time;
                broken = true;
                break;
            }
        }

        swing.mitigationTime = mitigationTime;
        swing.broken = broken;
    }

    // Promote STH/STL → ITH/ITL (alternating step = 2).
    const count = swings.length;

    for (let i = 2; i < count - 2; i++) {
        const swing = swings[i];

        if (swing.type === 'STH') {
            if (swing.price > swings[i - 2].price && swing.price > swings[i + 2].price) {
                swing.type = 'ITH';
            }
        } else if (swing.type === 'STL') {
            if (swing.price < swings[i - 2].price && swing.price < swings[i + 2].price) {
                swing.type = 'ITL';
            }
        }
    }

    // Promote ITH/ITL → LTH/LTL when they are the extreme among neighboring same-tier swings.
    for (let i = 2; i < count - 2; i++) {
        const swing = swings[i];

        if (swing.type === 'ITH') {
            let previousIndex = -1;
            let nextIndex = -1;

            for (let p = i - 2; p >= 0; p -= 2) {
                if (swings[p].type === 'ITH' || swings[p].type === 'LTH') {
                    previousIndex = p;
                    break;
                }
            }

            for (let n = i + 2; n < count; n += 2) {
                if (swings[n].type === 'ITH' || swings[n].type === 'LTH') {
                    nextIndex = n;
                    break;
                }
            }

            if (previousIndex !== -1 && nextIndex !== -1) {
                if (swing.price >= swings[previousIndex].price && swing.price >= swings[nextIndex].price) {
                    swing.type = 'LTH';
                }
            }
        } else if (swing.type === 'ITL') {
            let previousIndex = -1;
            let nextIndex = -1;

            for (let p = i - 2; p >= 0; p -= 2) {
                if (swings[p].type === 'ITL' || swings[p].type === 'LTL') {
                    previousIndex = p;
                    break;
                }
            }

            for (let n = i + 2; n < count; n += 2) {
                if (swings[n].type === 'ITL' || swings[n].type === 'LTL') {
                    nextIndex = n;
                    break;
                }
            }

            if (previousIndex !== -1 && nextIndex !== -1) {
                if (swing.price <= swings[previousIndex].price && swing.price <= swings[nextIndex].price) {
                    swing.type = 'LTL';
                }
            }
        }
    }

    return swings.map((swing) => ({
        type: swing.type,
        time: swing.time,
        price: swing.price,
        mitigationTime: swing.mitigationTime,
        mitigation_time: swing.mitigationTime,
        broken: swing.broken,
        barIndex: swing.barIndex,
    }));
}

export function summarizeSwingLevels(levels = []) {
    const counts = Object.fromEntries(SWING_LEVEL_KEYS.map((key) => [key, 0]));

    for (const level of levels) {
        if (Object.prototype.hasOwnProperty.call(counts, level.type)) {
            counts[level.type] += 1;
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

/**
 * Canvas painter for the engine overlay layer (media coordinate space).
 */
export function paintSwingLevels(ctx, levels, env, settings) {
    if (!settings || settings.enabled === false || !Array.isArray(levels) || levels.length === 0 || !env?.mapper) {
        return;
    }

    const mapper = env.mapper;
    const width = env.paneWidth;
    const height = env.paneHeight;

    if (!(width > 0) || !(height > 0)) {
        return;
    }

    const visible = [];

    for (const level of levels) {
        const meta = SWING_LEVEL_BY_TYPE[level.type];

        if (!meta) {
            continue;
        }

        const config = settings[level.type];

        if (!config || (config.mark === false && config.line === false)) {
            continue;
        }

        const x = mapper.timeToX(level.time);
        const y = mapper.priceToY(level.price);

        if (!Number.isFinite(x) || !Number.isFinite(y)) {
            continue;
        }

        visible.push({ level, meta, config, x, y });
    }

    if (visible.length === 0) {
        return;
    }

    ctx.save();
    ctx.beginPath();
    ctx.rect(0, 0, width, height);
    ctx.clip();

    // Lines first — dotted level segments from swing candle to mitigation candle.
    for (const { level, meta, config, x, y } of visible) {
        if (!config.line || y < -2 || y > height + 2) {
            continue;
        }

        const mitigationTime = Number.isFinite(Number(level.mitigationTime))
            ? Number(level.mitigationTime)
            : Number(level.mitigation_time);
        const endX = Number.isFinite(mitigationTime) ? mapper.timeToX(mitigationTime) : null;

        if (!Number.isFinite(endX) || endX <= x) {
            continue;
        }

        const x1 = Math.max(0, x);
        const x2 = Math.min(width, endX);

        if (x2 <= x1) {
            continue;
        }

        ctx.save();
        ctx.setLineDash([2, 3]);
        ctx.lineWidth = 1;
        ctx.strokeStyle = hexToRgba(meta.color, env.dark ? 0.82 : 0.78);
        ctx.beginPath();
        ctx.moveTo(x1, y);
        ctx.lineTo(x2, y);
        ctx.stroke();
        ctx.restore();
    }

    // Tags / dots second so they stay readable above the lines.
    for (const { meta, config, x, y } of visible) {
        if (!config.mark || x < -24 || x > width + 24 || y < -24 || y > height + 24) {
            continue;
        }

        if (meta.marker === 'dot') {
            ctx.save();
            ctx.beginPath();
            ctx.arc(x, y, 2.8, 0, Math.PI * 2);
            ctx.fillStyle = meta.color;
            ctx.fill();
            ctx.lineWidth = 1.2;
            ctx.strokeStyle = env.dark ? 'rgba(15, 23, 42, 0.85)' : 'rgba(255, 255, 255, 0.92)';
            ctx.stroke();
            ctx.restore();
            continue;
        }

        const above = meta.side === 'high';
        const fontSize = meta.fontSize;
        const labelY = above ? y - 5 : y + 5;

        ctx.save();
        ctx.font = `800 ${fontSize}px "Instrument Sans", ui-sans-serif, system-ui, -apple-system, "Segoe UI", sans-serif`;
        ctx.textAlign = 'center';
        ctx.textBaseline = above ? 'bottom' : 'top';
        ctx.lineJoin = 'round';
        ctx.lineWidth = 2.6;
        ctx.strokeStyle = env.dark ? 'rgba(15, 23, 42, 0.9)' : 'rgba(255, 255, 255, 0.94)';
        ctx.strokeText(meta.label, x, labelY);
        ctx.fillStyle = meta.color;
        ctx.fillText(meta.label, x, labelY);
        ctx.restore();
    }

    ctx.restore();
}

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

const HIGH_TIER_CHAIN = ['STH', 'ITH', 'LTH'];
const LOW_TIER_CHAIN = ['STL', 'ITL', 'LTL'];

const HEX_COLOR = /^#[0-9a-f]{6}$/i;
const MAX_LABEL_LENGTH = 24;

function cleanColor(value, fallback) {
    return typeof value === 'string' && HEX_COLOR.test(value) ? value.toLowerCase() : fallback;
}

function cleanLabel(value, fallback) {
    return typeof value === 'string' ? value.slice(0, MAX_LABEL_LENGTH) : fallback;
}

export const DEFAULT_SWING_LEVEL_SETTINGS = {
    enabled: false,
    greyUsed: true,
    showUsed: true,
    usedColor: '#64748b',
    usedLabel: 'Used',
    opacity: 100,
    types: {
        // STH/STL use MQL dots with a short tag beside the dot; label text remains editable/clearable.
        STH: { mark: true, line: true, color: '#f08080', label: 'STH' },
        STL: { mark: true, line: true, color: '#3cb371', label: 'STL' },
        ITH: { mark: true, line: true, color: '#1e90ff', label: 'ITH' },
        ITL: { mark: true, line: true, color: '#ff7f50', label: 'ITL' },
        LTH: { mark: true, line: true, color: '#dc143c', label: 'LTH' },
        LTL: { mark: true, line: true, color: '#228b22', label: 'LTL' },
    },
};

export function normalizeSwingLevelSettings(raw) {
    const source = raw && typeof raw === 'object' ? raw : {};
    const sourceTypes = source.types && typeof source.types === 'object' ? source.types : source;
    const opacityRaw = source.opacity === null || source.opacity === undefined || source.opacity === ''
        ? Number.NaN
        : Number(source.opacity);
    const normalized = {
        enabled: source.enabled === true,
        greyUsed: source.greyUsed !== false,
        showUsed: source.showUsed !== false,
        usedColor: cleanColor(source.usedColor, DEFAULT_SWING_LEVEL_SETTINGS.usedColor),
        usedLabel: cleanLabel(source.usedLabel, DEFAULT_SWING_LEVEL_SETTINGS.usedLabel),
        opacity: Number.isFinite(opacityRaw)
            ? Math.min(100, Math.max(20, Math.round(opacityRaw)))
            : DEFAULT_SWING_LEVEL_SETTINGS.opacity,
        types: {},
    };

    for (const meta of SWING_LEVEL_TYPES) {
        const defaults = DEFAULT_SWING_LEVEL_SETTINGS.types[meta.key];
        const rawItem = sourceTypes?.[meta.key];
        const item = rawItem && typeof rawItem === 'object' ? rawItem : {};

        normalized.types[meta.key] = {
            mark: item.mark !== false,
            line: item.line !== false,
            color: cleanColor(item.color, defaults.color),
            label: cleanLabel(item.label, defaults.label),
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
function resolveLevelConfig(settings, meta) {
    const raw = settings?.types?.[meta.key];
    const defaults = DEFAULT_SWING_LEVEL_SETTINGS.types[meta.key];

    return {
        mark: raw && typeof raw === 'object' ? raw.mark !== false : true,
        line: raw && typeof raw === 'object' ? raw.line !== false : true,
        color: cleanColor(raw && typeof raw === 'object' ? raw.color : null, defaults.color),
        label: raw && typeof raw === 'object' && typeof raw.label === 'string'
            ? raw.label.slice(0, MAX_LABEL_LENGTH)
            : defaults.label,
    };
}

function clamp(value, min, max) {
    return Math.min(max, Math.max(min, value));
}

/**
 * Promotion chain for a swing type, ordered from its current tier back to base.
 * LTH → ['LTH', 'ITH', 'STH']; ITL → ['ITL', 'STL'], etc.
 */
export function swingTierChain(type) {
    const highIndex = HIGH_TIER_CHAIN.indexOf(type);
    if (highIndex !== -1) {
        return HIGH_TIER_CHAIN.slice(0, highIndex + 1).reverse();
    }

    const lowIndex = LOW_TIER_CHAIN.indexOf(type);
    if (lowIndex !== -1) {
        return LOW_TIER_CHAIN.slice(0, lowIndex + 1).reverse();
    }

    return [];
}

/**
 * Resolve which tier should draw a promoted swing for a given layer ('mark' | 'line').
 * If the promoted tier is filtered off, the point falls back to its highest enabled lower tier
 * (LTH → ITH → STH, LTL → ITL → STL) instead of disappearing entirely.
 */
export function resolveSwingDisplayTier(type, settings, property = 'mark') {
    for (const key of swingTierChain(type)) {
        const meta = SWING_LEVEL_BY_TYPE[key];
        if (!meta) {
            continue;
        }

        const config = resolveLevelConfig(settings, meta);
        if (config[property]) {
            return { meta, config };
        }
    }

    return null;
}

/**
 * Canvas painter for the engine overlay layer (media coordinate space).
 * Per-type colors and label text, grey "Used" styling for swept/broken levels,
 * dotted mitigation lines and collision-aware tags. Promoted levels (LTH/LTL, ITH/ITL)
 * fall back to lower enabled tiers per layer so every filter combination stays usable.
 * STH/STL default to MQL dots with optional custom tag text beside the dot.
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

    const usedColor = cleanColor(settings.usedColor, DEFAULT_SWING_LEVEL_SETTINGS.usedColor);
    const usedSuffix = typeof settings.usedLabel === 'string'
        ? settings.usedLabel.slice(0, MAX_LABEL_LENGTH)
        : DEFAULT_SWING_LEVEL_SETTINGS.usedLabel;
    const opacityRaw = Number(settings.opacity);
    const opacity = (Number.isFinite(opacityRaw) ? Math.min(100, Math.max(20, opacityRaw)) : 100) / 100;
    const visible = [];

    for (const level of levels) {
        if (!SWING_LEVEL_BY_TYPE[level.type]) {
            continue;
        }

        const markTier = resolveSwingDisplayTier(level.type, settings, 'mark');
        const lineTier = resolveSwingDisplayTier(level.type, settings, 'line');

        if (!markTier && !lineTier) {
            continue;
        }

        const isUsed = level.broken === true;

        if (isUsed && settings.showUsed === false) {
            continue;
        }

        const x = mapper.timeToX(level.time);
        const y = mapper.priceToY(level.price);

        if (!Number.isFinite(x) || !Number.isFinite(y)) {
            continue;
        }

        const markMeta = markTier?.meta || null;
        const markConfig = markTier?.config || null;
        const lineConfig = lineTier?.config || null;
        let markAccent = markConfig?.color || null;
        let lineAccent = lineConfig?.color || null;
        let label = markConfig?.label || '';

        if (isUsed) {
            if (settings.greyUsed !== false) {
                if (markConfig) markAccent = usedColor;
                if (lineConfig) lineAccent = usedColor;
            }

            if (usedSuffix !== '' && markMeta) {
                if (label.trim() !== '') {
                    label = `${label} · ${usedSuffix}`;
                } else if (markMeta.marker === 'text') {
                    label = usedSuffix;
                }
            }
        }

        visible.push({
            level,
            markMeta,
            markConfig,
            markAccent,
            lineConfig,
            lineAccent,
            label,
            isUsed,
            x,
            y,
        });
    }

    if (visible.length === 0) {
        return;
    }

    ctx.save();
    ctx.beginPath();
    ctx.rect(0, 0, width, height);
    ctx.clip();

    // 1) Dotted level lines from swing candle to mitigation candle.
    for (const { level, lineConfig, lineAccent, x, y } of visible) {
        if (!lineConfig?.line || y < -2 || y > height + 2) {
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
        ctx.globalAlpha = opacity;
        ctx.strokeStyle = hexToRgba(lineAccent, env.dark ? 0.82 : 0.78);
        ctx.beginPath();
        ctx.moveTo(x1, y);
        ctx.lineTo(x2, y);
        ctx.stroke();
        ctx.restore();
    }

    // 2) STH/STL dots.
    for (const { markMeta, markConfig, markAccent, x, y } of visible) {
        if (!markMeta || markMeta.marker !== 'dot' || !markConfig?.mark || x < -24 || x > width + 24 || y < -24 || y > height + 24) {
            continue;
        }

        ctx.save();
        ctx.beginPath();
        ctx.arc(x, y, 2.8, 0, Math.PI * 2);
        ctx.fillStyle = markAccent;
        ctx.globalAlpha = opacity;
        ctx.fill();
        ctx.globalAlpha = 1;
        ctx.lineWidth = 1.2;
        ctx.strokeStyle = env.dark ? 'rgba(15, 23, 42, 0.85)' : 'rgba(255, 255, 255, 0.92)';
        ctx.stroke();
        ctx.restore();
    }

    // 3) Text tags — ITH/ITL/LTH/LTL type tags and optional custom STH/STL text beside the dot.
    const tagCandidates = visible
        .filter((item) => item.markMeta && item.markConfig?.mark && item.label.trim() !== '' && item.x >= -24 && item.x <= width + 24 && item.y >= -24 && item.y <= height + 24)
        .map((item) => {
            const priority = (item.isUsed ? 0 : 4)
                + (item.markMeta.marker === 'text' ? 2 : 0)
                + (item.markMeta.fontSize >= 10 ? 1 : 0);

            return { item, priority, barIndex: Number(item.level.barIndex ?? item.level.bar_index ?? 0) };
        })
        .sort((a, b) => (b.priority - a.priority) || (b.barIndex - a.barIndex));

    const placedTags = [];

    for (const candidate of tagCandidates) {
        const { item } = candidate;
        const { markMeta: meta, markAccent: accent, label, x, y } = item;
        const above = meta.side === 'high';
        const fontSize = meta.fontSize;
        const isDotLabel = meta.marker === 'dot';
        const font = `800 ${fontSize}px "Instrument Sans", ui-sans-serif, system-ui, -apple-system, "Segoe UI", sans-serif`;

        ctx.save();
        ctx.font = font;
        const textWidth = Math.ceil(ctx.measureText(label).width);
        ctx.restore();

        let textX = x;
        let textY = above ? y - 5 : y + 5;
        let align = 'center';
        let baseline = above ? 'bottom' : 'top';

        if (isDotLabel) {
            align = 'left';
            baseline = 'middle';
            textX = x + 6;
            textY = clamp(y, fontSize / 2 + 2, Math.max(fontSize / 2 + 2, height - fontSize / 2 - 2));
        }

        const rect = isDotLabel
            ? { x1: textX - 2, x2: textX + textWidth + 2, y1: textY - fontSize / 2 - 1, y2: textY + fontSize / 2 + 1 }
            : {
                x1: textX - textWidth / 2 - 2,
                x2: textX + textWidth / 2 + 2,
                y1: above ? textY - fontSize - 1 : textY - 1,
                y2: above ? textY + 1 : textY + fontSize + 1,
            };

        const overlaps = placedTags.some((other) => (
            rect.x1 < other.x2 + 2
            && rect.x2 + 2 > other.x1
            && rect.y1 < other.y2 + 1
            && rect.y2 + 1 > other.y1
        ));

        if (overlaps) {
            continue;
        }

        placedTags.push(rect);

        ctx.save();
        ctx.font = font;
        ctx.textAlign = align;
        ctx.textBaseline = baseline;
        ctx.lineJoin = 'round';
        ctx.lineWidth = 2.6;
        ctx.strokeStyle = env.dark ? 'rgba(15, 23, 42, 0.9)' : 'rgba(255, 255, 255, 0.94)';
        ctx.strokeText(label, textX, textY);
        ctx.fillStyle = accent;
        ctx.globalAlpha = opacity;
        ctx.fillText(label, textX, textY);
        ctx.restore();
    }

    ctx.restore();
}
import { clamp, fibLevelsFor, toolDef } from './tools';
import { projectPoints } from './mapper';
import { formatLeverage, formatMoney, formatPositionPct, formatPositionQty, formatPositionRatio, formatPositionTicks, positionMetrics } from './position';

const FONT_STACK = "'Instrument Sans', ui-sans-serif, system-ui, sans-serif";

export const TEXT_PADDING_X = 7;
export const TEXT_PADDING_Y = 5;

const PROFIT = { line: '#10b981' };
const LOSS = { line: '#f43f5e' };

const TWO_POINT_TOOLS = ['trend_line', 'price_range', 'fib_retracement', 'rectangle', 'circle', 'fvg_zone'];

/**
 * Minimum anchors needed before a tool can draw anything (draft previews may be partial).
 */
function minimumPoints(tool) {
    if (tool === 'long_position' || tool === 'short_position') {
        return 3;
    }

    return TWO_POINT_TOOLS.includes(tool) ? 2 : 1;
}

export function hexToRgba(hex, alpha) {
    const match = /^#?([0-9a-f]{6})$/i.exec(String(hex || ''));

    if (!match) {
        return `rgba(59, 130, 246, ${alpha})`;
    }

    const int = parseInt(match[1], 16);

    return `rgba(${(int >> 16) & 255}, ${(int >> 8) & 255}, ${int & 255}, ${alpha})`;
}

export function drawingColor(drawing) {
    const color = drawing.settings?.color || '';

    if (/^#[0-9a-fA-F]{6}$/.test(color)) {
        return color;
    }

    return toolDef(drawing.tool)?.color || '#3b82f6';
}

export function formatDuration(seconds) {
    const total = Math.max(0, Math.round(Number(seconds) || 0));

    if (total >= 86400) {
        const days = Math.floor(total / 86400);
        const hours = Math.floor((total % 86400) / 3600);

        return hours > 0 ? `${days}d ${hours}h` : `${days}d`;
    }

    if (total >= 3600) {
        const hours = Math.floor(total / 3600);
        const minutes = Math.floor((total % 3600) / 60);

        return minutes > 0 ? `${hours}h ${minutes}m` : `${hours}h`;
    }

    if (total >= 60) {
        const minutes = Math.floor(total / 60);
        const secs = total % 60;

        return secs > 0 ? `${minutes}m ${secs}s` : `${minutes}m`;
    }

    return `${total}s`;
}

function roundRectPath(ctx, x, y, w, h, radius) {
    const left = Math.min(x, x + w);
    const top = Math.min(y, y + h);
    const width = Math.abs(w);
    const height = Math.abs(h);
    const r = Math.max(0, Math.min(radius, width / 2, height / 2));

    ctx.beginPath();
    ctx.moveTo(left + r, top);
    ctx.arcTo(left + width, top, left + width, top + height, r);
    ctx.arcTo(left + width, top + height, left, top + height, r);
    ctx.arcTo(left, top + height, left, top, r);
    ctx.arcTo(left, top, left + width, top, r);
    ctx.closePath();
}

function drawChip(ctx, text, x, y, options = {}) {
    const {
        bg = 'rgba(15, 23, 42, 0.9)',
        fg = '#ffffff',
        align = 'left',
        size = 10,
        bold = true,
        padX = 5,
        padY = 3,
        radius = 4,
    } = options;

    ctx.font = `${bold ? 700 : 600} ${size}px ${FONT_STACK}`;

    const width = ctx.measureText(text).width + padX * 2;
    const height = size + padY * 2;
    let left = x;

    if (align === 'center') {
        left = x - width / 2;
    } else if (align === 'right') {
        left = x - width;
    }

    roundRectPath(ctx, left, y, width, height, radius);
    ctx.fillStyle = bg;
    ctx.fill();
    ctx.fillStyle = fg;
    ctx.textAlign = 'left';
    ctx.textBaseline = 'middle';
    ctx.fillText(text, left + padX, y + height / 2 + 0.5);

    return { x: left, y, w: width, h: height };
}

/**
 * Text note chip rectangle (used by both painter and hit testing).
 */
export function textChipRect(ctx, drawing, point) {
    const size = clamp(Number(drawing.settings?.fontSize) || 12, 10, 32);
    const text = drawing.settings?.text || 'Text';

    ctx.font = `700 ${size}px ${FONT_STACK}`;

    const width = ctx.measureText(text).width + TEXT_PADDING_X * 2;
    const height = size + TEXT_PADDING_Y * 2;

    return { x: point.x, y: point.y - height / 2, w: width, h: height };
}

// ------------------------------------------------------------------ tool painters

function paintTrendLine(ctx, points, color, lineWidth, state) {
    if (points.length < 2) {
        return;
    }

    ctx.strokeStyle = color;
    ctx.lineWidth = lineWidth;

    if (state.draft) {
        ctx.setLineDash([5, 4]);
    }

    ctx.beginPath();
    ctx.moveTo(points[0].x, points[0].y);
    ctx.lineTo(points[1].x, points[1].y);
    ctx.stroke();
}

function customTextAlign(settings) {
    return ['left', 'center', 'right'].includes(settings?.textAlign) ? settings.textAlign : 'right';
}

function paintLineTextChip(ctx, text, color, env, x, top, align) {
    const value = typeof text === 'string' ? text.trim() : '';

    if (!value) {
        return;
    }

    drawChip(ctx, value, x, top, {
        bg: hexToRgba(color, 0.94),
        fg: isLightHex(color) ? '#0f172a' : '#ffffff',
        align,
        size: 10,
        bold: true,
        padX: 6,
        padY: 3,
        paneWidth: env.paneWidth,
    });
}

function paintHorizontalLine(ctx, drawing, points, color, lineWidth, env) {
    const y = points[0].y;

    ctx.strokeStyle = color;
    ctx.lineWidth = lineWidth;
    ctx.beginPath();
    ctx.moveTo(0, y);
    ctx.lineTo(env.paneWidth, y);
    ctx.stroke();

    const text = drawing.settings?.text;
    const align = customTextAlign(drawing.settings);

    if (!text || !String(text).trim()) {
        return;
    }

    const safeLeft = Math.max(2, (Number(env.insetLeft) || 0) + 6);
    const safeRight = Math.max(safeLeft, env.paneWidth - 6);
    const x = align === 'left' ? safeLeft : align === 'center' ? Math.max(safeLeft, env.paneWidth / 2) : safeRight;
    const top = y - 21;

    paintLineTextChip(ctx, text, color, env, x, top, align);
}

function paintVerticalLine(ctx, drawing, points, color, lineWidth, env) {
    const x = points[0].x;

    ctx.strokeStyle = color;
    ctx.lineWidth = lineWidth;
    ctx.beginPath();
    ctx.moveTo(x, 0);
    ctx.lineTo(x, env.paneHeight);
    ctx.stroke();

    ctx.font = `700 10px ${FONT_STACK}`;

    const label = env.timeLabel(points[0].time);
    const width = ctx.measureText(label).width + 10;
    const left = x - width / 2;
    const top = env.paneHeight - 20;

    roundRectPath(ctx, left, top, width, 15, 3);
    ctx.fillStyle = color;
    ctx.fill();
    ctx.fillStyle = '#ffffff';
    ctx.textAlign = 'left';
    ctx.textBaseline = 'middle';
    ctx.fillText(label, left + 5, top + 8);

    const text = drawing.settings?.text;

    if (!text || !String(text).trim()) {
        return;
    }

    const align = customTextAlign(drawing.settings);
    const chipX = align === 'left' ? x - 6 : align === 'center' ? x : x + 6;
    const chipAlign = align === 'left' ? 'right' : align === 'center' ? 'center' : 'left';
    const chipTop = 6;

    paintLineTextChip(ctx, text, color, env, chipX, chipTop, chipAlign);
}

function formatGroupedNumber(value) {
    return String(Math.max(0, Math.round(Number(value) || 0))).replace(/\B(?=(\d{3})+(?!\d))/g, ',');
}

function measureChipLayout(ctx, content = {}) {
    const padX = 7;
    const padY = 5;
    const lineGap = 2;
    const lines = [];
    const push = (type, text, font) => {
        const value = typeof text === 'string' ? text.trim() : '';

        if (!value) {
            return;
        }

        ctx.font = font;
        lines.push({ type, text: value, font, height: 10, width: ctx.measureText(value).width });
    };

    push('title', content.title, `700 10px ${FONT_STACK}`);
    push('primary', content.primary, `700 10px ${FONT_STACK}`);
    push('secondary', content.secondary, `600 9px ${FONT_STACK}`);

    const width = lines.length > 0 ? Math.max(...lines.map((line) => line.width)) + padX * 2 : 0;
    const height = lines.length > 0
        ? padY * 2 + lines.reduce((sum, line) => sum + line.height, 0) + lineGap * (lines.length - 1)
        : 0;

    return { lines, width, height, padX, padY, lineGap };
}

function drawMeasureChip(ctx, content, x, y, options = {}) {
    const {
        bg = 'rgba(15, 23, 42, 0.92)',
        border = null,
        primaryColor = '#ffffff',
        titleColor = primaryColor,
        secondaryColor = '#cbd5e1',
        align = 'center',
    } = options;
    const metrics = measureChipLayout(ctx, content);

    if (metrics.lines.length === 0) {
        return null;
    }

    const { width, height, padX, padY, lineGap } = metrics;
    const left = align === 'center' ? x - width / 2 : align === 'right' ? x - width : x;

    ctx.save();
    roundRectPath(ctx, left, y, width, height, 5);
    ctx.fillStyle = bg;
    ctx.fill();

    if (border) {
        ctx.strokeStyle = border;
        ctx.lineWidth = 1;
        ctx.stroke();
    }

    ctx.textAlign = 'left';
    ctx.textBaseline = 'middle';
    let cursorY = y + padY;

    for (const line of metrics.lines) {
        ctx.font = line.font;
        ctx.fillStyle = line.type === 'secondary' ? secondaryColor : line.type === 'title' ? titleColor : primaryColor;
        ctx.fillText(line.text, left + padX, cursorY + line.height / 2 + 0.5);
        cursorY += line.height + lineGap;
    }

    ctx.restore();

    return { x: left, y, w: width, h: height };
}

function paintPriceRange(ctx, drawing, points, env, state = {}) {
    const [a, b] = points;
    const settings = drawing.settings || {};
    const up = b.price >= a.price;
    const autoColor = settings.autoColor !== false;
    const customColor = /^#[0-9a-fA-F]{6}$/.test(settings.color || '') ? settings.color : null;
    const fallbackTone = up ? '#10b981' : '#f43f5e';
    const tone = autoColor ? fallbackTone : (customColor || fallbackTone);
    const textColor = autoColor
        ? (up ? (env.dark ? '#34d399' : '#047857') : (env.dark ? '#fb7185' : '#be123c'))
        : (env.dark ? tone : (isLightHex(tone) ? '#0f172a' : tone));
    const lineWidth = clamp(Number(settings.width) || 1, 1, 4);
    const fill = settings.fill !== false;
    const showDiagonal = settings.showDiagonal !== false;
    const showLabel = settings.showLabel !== false;
    const left = Math.min(a.x, b.x);
    const top = Math.min(a.y, b.y);
    const bottom = Math.max(a.y, b.y);
    const width = Math.abs(b.x - a.x);
    const height = Math.abs(b.y - a.y);

    if (state.draft) {
        ctx.save();
        ctx.lineWidth = Math.min(lineWidth, 2);
        ctx.setLineDash([5, 4]);
        ctx.strokeStyle = hexToRgba(tone, env.dark ? 0.5 : 0.48);
        ctx.beginPath();
        ctx.moveTo(0, a.y);
        ctx.lineTo(env.paneWidth, a.y);
        ctx.moveTo(a.x, 0);
        ctx.lineTo(a.x, env.paneHeight);
        ctx.stroke();

        ctx.setLineDash([3, 4]);
        ctx.strokeStyle = env.dark ? 'rgba(148, 163, 184, 0.4)' : 'rgba(100, 116, 139, 0.34)';
        ctx.beginPath();
        ctx.moveTo(0, b.y);
        ctx.lineTo(env.paneWidth, b.y);
        ctx.moveTo(b.x, 0);
        ctx.lineTo(b.x, env.paneHeight);
        ctx.stroke();
        ctx.restore();
    }

    roundRectPath(ctx, left, top, Math.max(width, 1), Math.max(height, 1), 3);

    if (fill) {
        ctx.fillStyle = hexToRgba(tone, 0.12);
        ctx.fill();
    }

    ctx.strokeStyle = hexToRgba(tone, 0.9);
    ctx.lineWidth = lineWidth;
    ctx.stroke();

    if (showDiagonal) {
        ctx.save();
        ctx.setLineDash([4, 4]);
        ctx.strokeStyle = hexToRgba(tone, 0.55);
        ctx.lineWidth = Math.min(lineWidth, 2);
        ctx.beginPath();
        ctx.moveTo(a.x, a.y);
        ctx.lineTo(b.x, b.y);
        ctx.stroke();
        ctx.restore();
    }

    ctx.save();
    ctx.beginPath();
    ctx.arc(a.x, a.y, 3.5, 0, Math.PI * 2);
    ctx.fillStyle = '#ffffff';
    ctx.fill();
    ctx.strokeStyle = tone;
    ctx.lineWidth = Math.max(1.6, lineWidth);
    ctx.stroke();

    ctx.beginPath();
    ctx.arc(b.x, b.y, 3.5, 0, Math.PI * 2);
    ctx.fillStyle = tone;
    ctx.fill();
    ctx.restore();

    if (state.hideChip || !showLabel) {
        return;
    }

    const diff = b.price - a.price;
    const pct = a.price !== 0 ? (diff / a.price) * 100 : 0;
    const sign = diff >= 0 ? '+' : '-';
    const pointSize = Math.pow(10, -Math.max(0, Number(env.digits) || 0));
    const pointsCount = pointSize > 0 ? Math.round(Math.abs(diff) / pointSize) : 0;
    const logicalA = env.mapper.timeToLogical(a.time);
    const logicalB = env.mapper.timeToLogical(b.time);
    const bars = logicalA === null || logicalB === null ? 0 : Math.max(0, Math.round(Math.abs(logicalB - logicalA)));
    const primaryParts = [];
    const secondaryParts = [];

    if (settings.showPercent !== false) {
        primaryParts.push(`${sign}${Math.abs(pct).toFixed(2)}%`);
    }

    if (settings.showPoints !== false) {
        primaryParts.push(`${sign}${formatGroupedNumber(pointsCount)} pts`);
    }

    if (settings.showPriceDiff !== false) {
        secondaryParts.push(`${sign}${Math.abs(diff).toFixed(env.digits)}`);
    }

    if (settings.showBars !== false) {
        secondaryParts.push(`${bars} ${bars === 1 ? 'bar' : 'bars'}`);
    }

    if (settings.showDuration !== false) {
        secondaryParts.push(formatDuration(Math.abs(b.time - a.time)));
    }

    const content = {
        title: compactLabel(String(settings.label || '').trim(), 80),
        primary: primaryParts.join('  ·  '),
        secondary: secondaryParts.join('  ·  '),
    };
    const metrics = measureChipLayout(ctx, content);

    if (metrics.lines.length === 0) {
        return;
    }

    const chipHeight = metrics.height;
    const labelPosition = ['top', 'inside', 'bottom'].includes(settings.labelPosition) ? settings.labelPosition : 'top';
    let chipTop;

    if (labelPosition === 'inside') {
        chipTop = top + 6;
    } else if (labelPosition === 'bottom') {
        chipTop = bottom - chipHeight - 6;
    } else {
        chipTop = top - chipHeight - 6;
    }

    drawMeasureChip(ctx, content, left + width / 2, chipTop, {
        bg: env.dark ? 'rgba(15, 23, 42, 0.94)' : 'rgba(255, 255, 255, 0.96)',
        border: hexToRgba(tone, 0.35),
        primaryColor: textColor,
        titleColor: textColor,
        secondaryColor: env.dark ? '#cbd5e1' : '#475569',
    });
}

function drawZone(ctx, left, right, yA, yB, tone) {
    const top = Math.min(yA, yB);
    const width = right - left;
    const height = Math.abs(yB - yA);

    if (width < 0.5 || height < 0.5) {
        return;
    }

    roundRectPath(ctx, left, top, width, height, 2);
    ctx.fillStyle = hexToRgba(tone.line, 0.16);
    ctx.fill();
    ctx.strokeStyle = hexToRgba(tone.line, 0.75);
    ctx.lineWidth = 1;
    ctx.stroke();
}

/**
 * TradingView-style live fill: the part of the position between the entry line and the current
 * market price is shaded stronger — towards the target while in profit, towards the stop while
 * in loss, clamped at the zone edges once price overshoots them.
 */
function paintPositionProgress(ctx, env, m, entry, target, stop, left, right) {
    const lastPrice = Number(env.lastPrice);

    if (!Number.isFinite(lastPrice) || lastPrice <= 0 || right - left <= 2) {
        return;
    }

    const lastY = env.mapper.priceToY(lastPrice);

    if (lastY === null || lastY === undefined) {
        return;
    }

    const towardTarget = (lastPrice - m.entryPrice) * m.direction >= 0;
    const edgeY = towardTarget ? target.y : stop.y;
    const endY = clamp(lastY, Math.min(entry.y, edgeY), Math.max(entry.y, edgeY));
    const top = Math.min(entry.y, endY);
    const height = Math.abs(endY - entry.y);

    if (height < 0.5) {
        return;
    }

    roundRectPath(ctx, left + 1, top, right - left - 2, height, 2);
    ctx.fillStyle = hexToRgba(towardTarget ? PROFIT.line : LOSS.line, env.dark ? 0.34 : 0.3);
    ctx.fill();
}

const POSITION_GREEN = '#0a9981';
const POSITION_RED = '#f23545';
/** Compact labels must still fit on tiny boxes, so their measuring width never drops below this. */
const POSITION_MIN_TEXT_WIDTH = 66;

/**
 * Pill typography follows the drawing's on-screen width, so labels stay proportional while zooming.
 */
function positionPillMetrics(rectWidth) {
    const size = clamp(Math.round(rectWidth / 26), 8, 13);

    return {
        size,
        padX: Math.round(size * 0.7),
        padY: Math.max(2, Math.round(size * 0.36)),
        lineGap: Math.max(2, Math.round(size * 0.27)),
        radius: clamp(Math.round(size * 0.45), 3, 6),
        edgeGap: Math.max(3, Math.round(size * 0.35)),
    };
}

function wrapPositionSegments(ctx, segments, maxWidth, pill) {
    ctx.font = `700 ${pill.size}px ${FONT_STACK}`;
    const lines = [];
    let current = '';

    for (const segment of segments) {
        const candidate = current ? `${current}, ${segment}` : segment;

        if (current && ctx.measureText(candidate).width > maxWidth) {
            lines.push(current);
            current = segment;
        } else {
            current = candidate;
        }
    }

    if (current) {
        lines.push(current);
    }

    return lines.length > 0 ? lines : [''];
}

/**
 * Richest text tier that fits the available width (segments joined by commas, wrapped when needed).
 */
function positionPillLines(ctx, tier, maxWidth, pill) {
    const lines = wrapPositionSegments(ctx, tier, maxWidth, pill);

    return lines.every((line) => ctx.measureText(line).width <= maxWidth) ? lines : null;
}

/**
 * Richest fixed-line tier that fits the available width — lines are never merged.
 */
function positionPillLineTier(ctx, tiers, maxWidth, pill) {
    ctx.font = `700 ${pill.size}px ${FONT_STACK}`;

    for (const tier of tiers) {
        if (tier.every((line) => ctx.measureText(line).width <= maxWidth)) {
            return tier;
        }
    }

    return null;
}

function positionPillSize(ctx, lines, pill) {
    ctx.font = `700 ${pill.size}px ${FONT_STACK}`;

    return {
        width: Math.max(...lines.map((line) => ctx.measureText(line).width)) + pill.padX * 2,
        height: pill.padY * 2 + pill.size + Math.max(0, lines.length - 1) * (pill.size + pill.lineGap),
    };
}

function drawPositionPill(ctx, lines, centerX, top, bg, pill) {
    const { size, padY, lineGap, radius } = pill;
    const { width, height } = positionPillSize(ctx, lines, pill);
    const left = centerX - width / 2;

    roundRectPath(ctx, left, top, width, height, radius);
    ctx.fillStyle = bg;
    ctx.fill();
    ctx.fillStyle = '#ffffff';
    ctx.textAlign = 'center';
    ctx.textBaseline = 'middle';

    lines.forEach((line, index) => {
        ctx.fillText(line, left + width / 2, top + padY + size / 2 + index * (size + lineGap) + 0.5);
    });

    return { left, top, width, height };
}

function paintPosition(ctx, drawing, points, env) {
    const tool = drawing.tool;
    const [entry, target, stop] = points;
    const m = positionMetrics(tool, points, drawing.settings || {});

    if (!m) {
        return;
    }

    const xs = [entry.x, target.x, stop.x];
    const ys = [entry.y, target.y, stop.y];
    const left = Math.min(...xs);
    const right = Math.max(...xs);
    const top = Math.min(...ys);
    const bottom = Math.max(...ys);
    const centerX = (left + right) / 2;

    // One box: profit and loss zones share the same left/right edges even while an anchor is mid-drag.
    drawZone(ctx, left, right, entry.y, target.y, PROFIT);
    drawZone(ctx, left, right, entry.y, stop.y, LOSS);
    paintPositionProgress(ctx, env, m, entry, target, stop, left, right);

    ctx.strokeStyle = tool === 'long_position' ? PROFIT.line : LOSS.line;
    ctx.lineWidth = 1.5;
    ctx.setLineDash([]);
    ctx.beginPath();
    ctx.moveTo(left, entry.y);
    ctx.lineTo(right, entry.y);
    ctx.stroke();

    const digits = Math.max(0, Number(env.digits) || 0);
    const pill = positionPillMetrics(right - left);
    // Never squeeze labels below the compact tier: small boxes still show them (they may overhang the box).
    const maxTextWidth = Math.max(
        POSITION_MIN_TEXT_WIDTH,
        right - left - pill.padX * 2 - 2
    );
    const onPaneY = (value) => value >= 0 && value <= env.paneHeight;
    const onPaneX = right >= 0 && left <= env.paneWidth;
    const showLabels = drawing.settings?.showLabels !== false;

    if (!showLabels) {
        return;
    }

    const rewardCore = `${m.reward.toFixed(digits)} (${formatPositionPct(m.rewardPct)}%)`;
    const riskCore = `${m.risk.toFixed(digits)} (${formatPositionPct(m.riskPct)}%)`;
    const targetOptions = [
        [`Target: ${rewardCore} ${formatPositionTicks(m.reward, digits)}`, `P&L: +${formatMoney(m.rewardAmount)} · ROI: +${formatPositionPct(m.rewardRoiPct)}%`, `Value: ${formatMoney(m.positionValue)} · Margin: ${formatMoney(m.margin)}`],
        [`Target: ${rewardCore}`, `P&L: +${formatMoney(m.rewardAmount)}`],
        [rewardCore],
    ].map((tier) => positionPillLines(ctx, tier, maxTextWidth, pill));
    const stopOptions = [
        [`Stop: ${riskCore} ${formatPositionTicks(m.risk, digits)}`, `P&L: ${formatMoney(-m.riskAmount)} · ROI: -${formatPositionPct(m.riskRoiPct)}%`, `Qty: ${formatPositionQty(m.qty)} · Leverage: ${formatLeverage(m.leverage)}`],
        [`Stop: ${riskCore}`, `P&L: ${formatMoney(-m.riskAmount)}`],
        [riskCore],
    ].map((tier) => positionPillLines(ctx, tier, maxTextWidth, pill));
    // Both pills use the same detail level so the pair always looks consistent.
    const level = targetOptions.findIndex((lines, index) => lines !== null && stopOptions[index] !== null);
    const targetLines = level >= 0 ? targetOptions[level] : null;
    const stopLines = level >= 0 ? stopOptions[level] : null;

    let aboveCursor = top - pill.edgeGap;
    let belowCursor = bottom + pill.edgeGap;
    const placeOutside = (above, height) => {
        if (above) {
            const y = aboveCursor - height;
            aboveCursor = y - 2;

            return y;
        }

        const y = belowCursor;
        belowCursor = y + height + 2;

        return y;
    };

    if (targetLines && onPaneX && onPaneY(target.y)) {
        drawPositionPill(
            ctx,
            targetLines,
            centerX,
            placeOutside(target.y <= entry.y, positionPillSize(ctx, targetLines, pill).height),
            POSITION_GREEN,
            pill
        );
    }

    if (stopLines && onPaneX && onPaneY(stop.y)) {
        drawPositionPill(
            ctx,
            stopLines,
            centerX,
            placeOutside(stop.y <= entry.y, positionPillSize(ctx, stopLines, pill).height),
            POSITION_RED,
            pill
        );
    }

    const lastPrice = Number(env.lastPrice);
    const openPnl = Number.isFinite(lastPrice) && lastPrice > 0 ? (lastPrice - m.entryPrice) * m.direction * m.qty : 0;
    const openPnlText = formatMoney(openPnl);
    const ratioText = formatPositionRatio(m.ratio);
    const infoLines = positionPillLineTier(
        ctx,
        [
            [`Open P&L: ${openPnlText}, Qty: ${formatPositionQty(m.qty)}`, `R:R ${ratioText} · ${formatLeverage(m.leverage)} · Margin: ${formatMoney(m.margin)}`],
            [`Open P&L: ${openPnlText}, Qty: ${formatPositionQty(m.qty)}`, `Risk/Reward Ratio: ${ratioText}`],
            [`Open P&L: ${openPnlText}`, `R:R ${ratioText}`],
        ],
        maxTextWidth,
        pill
    );

    if (!infoLines || !onPaneX || !onPaneY(entry.y)) {
        return;
    }

    // The info pill stays centred on the entry line (vertically centred on the line as well).
    const infoHeight = positionPillSize(ctx, infoLines, pill).height;
    const infoTop = entry.y - infoHeight / 2;

    drawPositionPill(ctx, infoLines, centerX, infoTop, m.direction > 0 ? POSITION_GREEN : POSITION_RED, pill);
}

function formatRatio(ratio) {
    if (ratio === 0) {
        return '0';
    }

    if (ratio === 1) {
        return '1';
    }

    return String(ratio);
}

function paintFib(ctx, points, color, env, fill, levels) {
    const [a, b] = points;
    const left = Math.min(a.x, b.x);
    const right = Math.max(a.x, b.x);
    const top = Math.min(a.y, b.y);
    const bottom = Math.max(a.y, b.y);

    if (fill && right - left > 1 && bottom - top > 1) {
        ctx.fillStyle = hexToRgba(color, 0.06);
        ctx.fillRect(left, top, right - left, bottom - top);
    }

    // trend connector between the two anchors
    ctx.save();
    ctx.setLineDash([4, 4]);
    ctx.strokeStyle = hexToRgba(color, 0.5);
    ctx.lineWidth = 1;
    ctx.beginPath();
    ctx.moveTo(a.x, a.y);
    ctx.lineTo(b.x, b.y);
    ctx.stroke();
    ctx.restore();

    ctx.font = `600 10px ${FONT_STACK}`;
    ctx.textBaseline = 'middle';

    for (const ratio of levels) {
        const price = a.price + (b.price - a.price) * ratio;
        const y = env.mapper.priceToY(price);

        if (y === null) {
            continue;
        }

        const strong = ratio === 0 || ratio === 1;

        ctx.strokeStyle = hexToRgba(color, strong ? 0.9 : 0.65);
        ctx.lineWidth = strong ? 1.25 : 1;
        ctx.beginPath();
        ctx.moveTo(left, y);
        ctx.lineTo(right, y);
        ctx.stroke();

        const label = `${formatRatio(ratio)}  ${env.priceLabel(price)}`;

        ctx.fillStyle = color;
        ctx.textAlign = 'left';
        ctx.fillText(label, right + 6, y - 6);
    }
}

function paintRectangle(ctx, drawing, points, color, lineWidth, fill, env, state) {
    const [a, b] = points;
    const settings = drawing.settings || {};
    const left = settings.extendLeft === true ? 0 : Math.min(a.x, b.x);
    const right = settings.extendRight === true ? env.paneWidth : Math.max(a.x, b.x);
    const top = Math.min(a.y, b.y);
    const width = Math.max(0, right - left);
    const height = Math.abs(b.y - a.y);

    if (state.draft) {
        ctx.setLineDash([5, 4]);
    }

    roundRectPath(ctx, left, top, width, height, 2);

    if (fill) {
        ctx.fillStyle = hexToRgba(color, 0.12);
        ctx.fill();
    }

    ctx.strokeStyle = color;
    ctx.lineWidth = lineWidth;
    ctx.stroke();
}

function paintEllipse(ctx, points, color, lineWidth, fill) {
    const [a, b] = points;
    const cx = (a.x + b.x) / 2;
    const cy = (a.y + b.y) / 2;
    const rx = Math.abs(b.x - a.x) / 2;
    const ry = Math.abs(b.y - a.y) / 2;

    if (rx < 0.5 || ry < 0.5) {
        return;
    }

    ctx.beginPath();
    ctx.ellipse(cx, cy, rx, ry, 0, 0, Math.PI * 2);

    if (fill) {
        ctx.fillStyle = hexToRgba(color, 0.12);
        ctx.fill();
    }

    ctx.strokeStyle = color;
    ctx.lineWidth = lineWidth;
    ctx.stroke();
}

function paintBrush(ctx, points, color, lineWidth) {
    ctx.strokeStyle = color;
    ctx.lineWidth = lineWidth;

    if (points.length === 1) {
        ctx.fillStyle = color;
        ctx.beginPath();
        ctx.arc(points[0].x, points[0].y, lineWidth / 2 + 0.5, 0, Math.PI * 2);
        ctx.fill();

        return;
    }

    ctx.beginPath();
    ctx.moveTo(points[0].x, points[0].y);

    for (let i = 1; i < points.length - 1; i++) {
        const midX = (points[i].x + points[i + 1].x) / 2;
        const midY = (points[i].y + points[i + 1].y) / 2;

        ctx.quadraticCurveTo(points[i].x, points[i].y, midX, midY);
    }

    const last = points[points.length - 1];
    ctx.lineTo(last.x, last.y);
    ctx.stroke();
}

function paintText(ctx, drawing, point, color) {
    const rect = textChipRect(ctx, drawing, point);
    const size = clamp(Number(drawing.settings?.fontSize) || 12, 10, 32);

    ctx.font = `700 ${size}px ${FONT_STACK}`;
    roundRectPath(ctx, rect.x, rect.y, rect.w, rect.h, 5);
    ctx.fillStyle = color;
    ctx.fill();
    ctx.fillStyle = '#ffffff';
    ctx.textAlign = 'left';
    ctx.textBaseline = 'middle';
    ctx.fillText(drawing.settings?.text || 'Text', rect.x + TEXT_PADDING_X, rect.y + rect.h / 2 + 0.5);
}

const PIN_MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];

export function formatPinDate(time) {
    const date = new Date(Number(time) * 1000);
    const p2 = (value) => String(value).padStart(2, '0');

    return `${p2(date.getUTCDate())} ${PIN_MONTHS[date.getUTCMonth()]} ${date.getUTCFullYear()}`;
}

export function formatPinTime(time) {
    const date = new Date(Number(time) * 1000);
    const p2 = (value) => String(value).padStart(2, '0');

    return `${p2(date.getUTCHours())}:${p2(date.getUTCMinutes())}`;
}

export function formatPinDateTime(time, showDate = true, showTime = true) {
    return [showDate ? formatPinDate(time) : '', showTime ? formatPinTime(time) : ''].filter(Boolean).join(' · ');
}

function isLightHex(hex) {
    const match = /^#?([0-9a-f]{6})$/i.exec(String(hex || ''));

    if (!match) {
        return false;
    }

    const value = parseInt(match[1], 16);
    const r = (value >> 16) & 255;
    const g = (value >> 8) & 255;
    const b = value & 255;

    return (0.299 * r + 0.587 * g + 0.114 * b) / 255 > 0.62;
}

/**
 * Adaptive compact label for a pin point: price (optional) + date/time (optional),
 * placed on the requested side of the pin (top by default).
 * Returns null when all three details are hidden (only the pin marker remains).
 */
export function pinPointLayout(ctx, point, env, settings = {}) {
    const showPrice = settings?.showPrice !== false;
    const showDate = settings?.showDate !== false;
    const showTime = settings?.showTime !== false;
    const labelBg = /^#[0-9a-fA-F]{6}$/.test(settings?.labelBg || '') ? settings.labelBg : '#0f172a';
    const light = isLightHex(labelBg);
    const priceText = showPrice ? env.priceLabel(point.price) : '';
    const dateTimeText = typeof env?.pinDateTime === 'function'
        ? env.pinDateTime(point.time, showDate, showTime)
        : formatPinDateTime(point.time, showDate, showTime);
    const customText = typeof settings?.text === 'string' ? settings.text.trim() : '';
    const textAlign = ['left', 'center', 'right'].includes(settings?.textAlign) ? settings.textAlign : 'right';
    const lines = [];

    if (customText) {
        lines.push({
            text: compactLabel(customText, 44),
            font: `700 10px ${FONT_STACK}`,
            color: light ? '#0f172a' : '#ffffff',
            height: 11,
            align: textAlign,
        });
    }

    if (priceText) {
        lines.push({ text: priceText, font: `700 10px ${FONT_STACK}`, color: light ? '#0f172a' : '#ffffff', height: 11 });
    }

    if (dateTimeText) {
        lines.push({ text: dateTimeText, font: `600 9px ${FONT_STACK}`, color: light ? 'rgba(15, 23, 42, 0.68)' : '#cbd5e1', height: 10 });
    }

    if (lines.length === 0) {
        return null;
    }

    const padX = 6;
    const padY = 4;
    const gap = 1;

    ctx.save();
    let maxWidth = 0;

    for (const line of lines) {
        ctx.font = line.font;
        maxWidth = Math.max(maxWidth, ctx.measureText(line.text).width);
    }

    ctx.restore();

    const w = Math.ceil(maxWidth + padX * 2);
    const h = padY * 2 + lines.reduce((sum, line) => sum + line.height, 0) + gap * (lines.length - 1);
    const position = ['top', 'right', 'bottom', 'left'].includes(settings?.labelPosition) ? settings.labelPosition : 'top';
    let left;
    let top;

    if (position === 'top') {
        left = point.x - w / 2;
        top = point.y - 25 - h;
    } else if (position === 'bottom') {
        left = point.x - w / 2;
        top = point.y + 9;
    } else if (position === 'left') {
        left = point.x - 10 - w;
        top = point.y - 9 - h / 2;
    } else {
        left = point.x + 10;
        top = point.y - 9 - h / 2;
    }

    return { x: Math.round(left), y: Math.round(top), w, h, padX, padY, gap, lines, bg: labelBg, light, position };
}

function paintPinPoint(ctx, drawing, point, color, env) {
    const x = point.x;
    const y = point.y;
    const cy = y - 13;
    const r = 6;
    const settings = drawing.settings || {};
    const lineColor = (value) => (/^#[0-9a-fA-F]{6}$/.test(value || '') ? value : '#64748b');

    if (settings.showHLine === true) {
        ctx.save();
        ctx.strokeStyle = lineColor(settings.hLineColor);
        ctx.lineWidth = 1;
        ctx.beginPath();
        ctx.moveTo(0, y);
        ctx.lineTo(env.paneWidth, y);
        ctx.stroke();
        ctx.restore();
    }

    if (settings.showVLine === true) {
        ctx.save();
        ctx.strokeStyle = lineColor(settings.vLineColor);
        ctx.lineWidth = 1;
        ctx.beginPath();
        ctx.moveTo(x, 0);
        ctx.lineTo(x, env.paneHeight);
        ctx.stroke();
        ctx.restore();
    }

    // Map-pin marker whose tip sits exactly on the clicked price/time coordinate.
    ctx.beginPath();
    ctx.moveTo(x, y);
    ctx.bezierCurveTo(x - 2.2, y - 5.5, x - r, y - 8.8, x - r, cy);
    ctx.arc(x, cy, r, Math.PI, Math.PI * 2, false);
    ctx.bezierCurveTo(x + r, y - 8.8, x + 2.2, y - 5.5, x, y);
    ctx.closePath();
    ctx.fillStyle = color;
    ctx.fill();
    ctx.strokeStyle = '#ffffff';
    ctx.lineWidth = 1.2;
    ctx.stroke();

    ctx.beginPath();
    ctx.arc(x, cy, 2, 0, Math.PI * 2);
    ctx.fillStyle = '#ffffff';
    ctx.fill();

    ctx.beginPath();
    ctx.arc(x, y, 2.3, 0, Math.PI * 2);
    ctx.fillStyle = color;
    ctx.fill();
    ctx.strokeStyle = '#ffffff';
    ctx.lineWidth = 1;
    ctx.stroke();

    const box = pinPointLayout(ctx, point, env, settings);

    if (!box) {
        return;
    }

    roundRectPath(ctx, box.x, box.y, box.w, box.h, 6);
    ctx.fillStyle = box.bg;
    ctx.fill();
    ctx.strokeStyle = hexToRgba(color, 0.85);
    ctx.lineWidth = 1;
    ctx.stroke();

    ctx.textBaseline = 'middle';
    let cursorY = box.y + box.padY;

    for (const line of box.lines) {
        const align = line.align || 'left';
        let lineX = box.x + box.padX;

        if (align === 'center') {
            lineX = box.x + box.w / 2;
        } else if (align === 'right') {
            lineX = box.x + box.w - box.padX;
        }

        ctx.font = line.font;
        ctx.fillStyle = line.color;
        ctx.textAlign = align;
        ctx.fillText(line.text, lineX, cursorY + line.height / 2 + 0.5);
        cursorY += line.height + box.gap;
    }

    ctx.textAlign = 'left';
}

// ------------------------------------------------------------------ public API

// ------------------------------------------------------------------ AI-friendly markings

function compactLabel(value, maxLength = 28) {
    const text = typeof value === 'string' ? value.trim() : '';

    return text.length > maxLength ? `${text.slice(0, maxLength - 1)}…` : text;
}

export function aiMarkerColor(drawing) {
    const settings = drawing.settings || {};

    if (/^#[0-9a-fA-F]{6}$/.test(settings.color || '')) {
        return settings.color;
    }

    if (settings.direction === 'bearish') {
        return '#f43f5e';
    }

    if (settings.direction === 'bullish') {
        return '#10b981';
    }

    return drawing.tool === 'candle_marker' ? '#f59e0b' : '#10b981';
}

export function fvgLabelText(drawing) {
    const settings = drawing.settings || {};
    const arrow = settings.direction === 'bearish' ? '▼' : '▲';
    const direction = settings.direction === 'bearish' ? 'Bearish FVG' : 'Bullish FVG';
    const label = compactLabel(settings.label);

    return `${arrow} ${label || direction}`;
}

export function fvgLabelLayout(ctx, drawing, points, env) {
    const boxLeft = Math.min(points[0].x, points[1].x);
    const boxRight = Math.max(points[0].x, points[1].x);
    const boxTop = Math.min(points[0].y, points[1].y);
    const boxBottom = Math.max(points[0].y, points[1].y);
    const text = fvgLabelText(drawing);

    ctx.font = `700 10px ${FONT_STACK}`;

    const width = ctx.measureText(text).width + 12;
    const height = 17;
    const left = boxLeft + 6;
    const preferredTop = boxTop + 6;
    const top = preferredTop + height > boxBottom ? boxTop - height - 4 : preferredTop;

    return { x: left, y: top, w: width, h: height, text, boxLeft, boxRight, boxTop, boxBottom };
}

function paintFvgZone(ctx, drawing, points, env, lineWidth, fill, state) {
    const color = aiMarkerColor(drawing);
    const left = Math.min(points[0].x, points[1].x);
    const right = drawing.settings?.extendRight !== false ? env.paneWidth : Math.max(points[0].x, points[1].x);
    const top = Math.min(points[0].y, points[1].y);
    const bottom = Math.max(points[0].y, points[1].y);
    const width = Math.max(0, right - left);
    const height = Math.max(0, bottom - top);

    ctx.save();

    if (state.draft) {
        ctx.setLineDash([5, 4]);
    }

    if (width >= 0.5 && height >= 0.5) {
        if (fill) {
            const rawOpacity = Number(drawing.settings?.fillOpacity);
            const fillAlpha = (Number.isFinite(rawOpacity) ? Math.min(60, Math.max(4, rawOpacity)) : 14) / 100;
            ctx.fillStyle = hexToRgba(color, fillAlpha);
            ctx.fillRect(left, top, width, height);
        }

        ctx.strokeStyle = hexToRgba(color, 0.78);
        ctx.lineWidth = lineWidth;
        ctx.strokeRect(left, top, width, height);
        ctx.setLineDash([]);
        ctx.strokeStyle = hexToRgba(color, 0.98);
        ctx.lineWidth = Math.max(1, lineWidth);
        ctx.beginPath();
        ctx.moveTo(left, top + 0.5);
        ctx.lineTo(right, top + 0.5);
        ctx.moveTo(left, bottom - 0.5);
        ctx.lineTo(right, bottom - 0.5);
        ctx.stroke();

        if (drawing.settings?.midline === true) {
            const midY = (top + bottom) / 2;
            ctx.save();
            ctx.setLineDash([4, 4]);
            ctx.strokeStyle = hexToRgba(color, 0.7);
            ctx.lineWidth = 1;
            ctx.beginPath();
            ctx.moveTo(left, midY);
            ctx.lineTo(right, midY);
            ctx.stroke();
            ctx.restore();
        }
    }

    const label = fvgLabelLayout(ctx, drawing, points, env);

    roundRectPath(ctx, label.x, label.y, label.w, label.h, 4);
    ctx.fillStyle = hexToRgba(color, 0.94);
    ctx.fill();
    ctx.font = `700 10px ${FONT_STACK}`;
    ctx.fillStyle = '#ffffff';
    ctx.textAlign = 'left';
    ctx.textBaseline = 'middle';
    ctx.fillText(label.text, label.x + 6, label.y + label.h / 2 + 0.5);

    ctx.restore();
}

export function candleMarkerText(drawing) {
    const settings = drawing.settings || {};
    const arrow = settings.direction === 'bullish' ? '▲' : settings.direction === 'bearish' ? '▼' : '◆';
    const label = compactLabel(settings.label);
    const pattern = compactLabel(settings.pattern, 18);
    const text = label || pattern || 'Pattern';

    return `${arrow} ${text}`;
}

export function candleMarkerLayout(ctx, drawing, point, env) {
    const text = candleMarkerText(drawing);

    ctx.font = `700 10px ${FONT_STACK}`;

    const width = ctx.measureText(text).width + 12;
    const height = 17;
    const left = point.x + 12;
    const top = point.y - 30;

    return { x: left, y: top, w: width, h: height, text };
}

function paintCandleMarker(ctx, drawing, point, env) {
    const color = aiMarkerColor(drawing);
    const settings = drawing.settings || {};
    const label = candleMarkerLayout(ctx, drawing, point, env);
    const anchorX = point.x;
    const anchorY = point.y;

    ctx.save();
    ctx.strokeStyle = hexToRgba(color, 0.85);
    ctx.lineWidth = 1;
    ctx.beginPath();
    ctx.moveTo(anchorX, anchorY);
    ctx.lineTo(label.x + Math.min(8, label.w / 2), label.y + label.h);
    ctx.stroke();

    ctx.beginPath();

    if (settings.direction === 'bullish') {
        ctx.moveTo(anchorX, anchorY - 9);
        ctx.lineTo(anchorX + 6, anchorY + 4);
        ctx.lineTo(anchorX - 6, anchorY + 4);
    } else if (settings.direction === 'bearish') {
        ctx.moveTo(anchorX, anchorY + 9);
        ctx.lineTo(anchorX + 6, anchorY - 4);
        ctx.lineTo(anchorX - 6, anchorY - 4);
    } else {
        ctx.moveTo(anchorX, anchorY - 5);
        ctx.lineTo(anchorX + 5, anchorY);
        ctx.lineTo(anchorX, anchorY + 5);
        ctx.lineTo(anchorX - 5, anchorY);
    }

    ctx.closePath();
    ctx.fillStyle = color;
    ctx.fill();
    ctx.strokeStyle = '#ffffff';
    ctx.lineWidth = 1.5;
    ctx.stroke();

    roundRectPath(ctx, label.x, label.y, label.w, label.h, 4);
    ctx.fillStyle = hexToRgba(color, 0.96);
    ctx.fill();
    ctx.font = `700 10px ${FONT_STACK}`;
    ctx.fillStyle = '#ffffff';
    ctx.textAlign = 'left';
    ctx.textBaseline = 'middle';
    ctx.fillText(label.text, label.x + 6, label.y + label.h / 2 + 0.5);
    ctx.restore();
}

/**
 * Paint one drawing on the pane canvas.
 *
 * @param {CanvasRenderingContext2D} ctx
 * @param {{ tool: string, points: Array, settings?: object }} drawing
 * @param {{ mapper: object, digits: number, dark: boolean, paneWidth: number, paneHeight: number, insetLeft?: number, lastPrice?: number|null, priceLabel: Function, timeLabel: Function }} env
 * @param {{ draft?: boolean, selected?: boolean }} state
 */
export function paintDrawing(ctx, drawing, env, state = {}) {
    const points = projectPoints(drawing.points, env.mapper);

    if (!points || points.length < minimumPoints(drawing.tool)) {
        return;
    }

    const color = drawingColor(drawing);
    const lineWidth = clamp(Number(drawing.settings?.width) || 2, 1, 4);
    const fill = drawing.settings?.fill !== false;

    ctx.save();
    ctx.lineJoin = 'round';
    ctx.lineCap = 'round';
    ctx.globalAlpha = state.draft ? 0.92 : 1;

    switch (drawing.tool) {
        case 'trend_line':
            paintTrendLine(ctx, points, color, lineWidth, state);
            break;
        case 'horizontal_line':
            paintHorizontalLine(ctx, drawing, points, color, lineWidth, env);
            break;
        case 'vertical_line':
            paintVerticalLine(ctx, drawing, points, color, lineWidth, env);
            break;
        case 'price_range':
            paintPriceRange(ctx, drawing, points, env, state);
            break;
        case 'long_position':
        case 'short_position':
            paintPosition(ctx, drawing, points, env);
            break;
        case 'fib_retracement':
            paintFib(ctx, points, color, env, fill, fibLevelsFor(drawing.settings));
            break;
        case 'rectangle':
            paintRectangle(ctx, drawing, points, color, lineWidth, fill, env, state);
            break;
        case 'circle':
            paintEllipse(ctx, points, color, lineWidth, fill);
            break;
        case 'brush':
            paintBrush(ctx, points, color, lineWidth);
            break;
        case 'pin_point':
            paintPinPoint(ctx, drawing, points[0], color, env);
            break;
        case 'fvg_zone':
            paintFvgZone(ctx, drawing, points, env, lineWidth, fill, state);
            break;
        case 'candle_marker':
            paintCandleMarker(ctx, drawing, points[0], env);
            break;
        case 'text':
            paintText(ctx, drawing, points[0], color);
            break;
        default:
            break;
    }

    ctx.restore();
}

/**
 * Anchor handles shown for the selected drawing / while drafting.
 */
export function paintHandles(ctx, drawing, env) {
    let points = projectPoints(drawing.points, env.mapper);

    if (!points) {
        return;
    }

    if (drawing.tool === 'brush' && points.length > 2) {
        points = [points[0], points[points.length - 1]];
    }

    const color = drawingColor(drawing);

    ctx.save();

    for (const point of points) {
        if (point.x < -20 || point.x > env.paneWidth + 20 || point.y < -20 || point.y > env.paneHeight + 20) {
            continue;
        }

        ctx.beginPath();
        ctx.arc(point.x, point.y, 4.5, 0, Math.PI * 2);
        ctx.fillStyle = '#ffffff';
        ctx.fill();
        ctx.lineWidth = 2;
        ctx.strokeStyle = color;
        ctx.stroke();
    }

    ctx.restore();
}

/**
 * Anchor points that display a draggable handle (same order as drawing.points).
 */
export function handleIndexes(drawing) {
    if (drawing.tool === 'brush' && drawing.points.length > 2) {
        return [0, drawing.points.length - 1];
    }

    return drawing.points.map((_, index) => index);
}

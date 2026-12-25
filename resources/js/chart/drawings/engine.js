import { createDrawing, createDrawingsBatch, deleteDrawing, deleteDrawingsBatch, fetchDrawings, updateDrawing } from '../api';
import { distance, distanceToSegment, pointInEllipse, pointInRect, pointInRectBox, pointToPolyline } from './geometry';
import { DrawingLayer } from './layer';
import { TimePriceMapper, projectPoints } from './mapper';
import { candleMarkerLayout, drawingColor, fvgLabelLayout, handleIndexes, paintDrawing, paintHandles, pinPointLayout, textChipRect } from './painter';
import { DEFAULT_POSITION_AMOUNT, isPositionToolName, positionMetrics } from './position';
import {
    CURSOR_TOOL,
    DEFAULT_FONT_SIZE,
    FIB_LEVELS,
    clamp,
    cloneDrawing,
    defaultSettings,
    derivedStop,
    isDrawingTool,
    isFreehandTool,
    isPositionTool,
    maxPoints,
    normalizeDrawing,
    toolDef,
} from './tools';

const BRUSH_LIMIT = 400;
const MAX_ACTIONS = 60;
const MEASURE_HOLD_MS = 420;
const MEASURE_TAP_MAX_MS = 280;
const MEASURE_DOUBLE_TAP_MS = 360;
const MEASURE_DOUBLE_TAP_RADIUS = 28;
const MEASURE_MOUSE_THRESHOLD = 3;
const MEASURE_DRAG_THRESHOLD = 6;
/** Space + <key> tool shortcuts — places the drawing right under the cursor. */
const TOOL_SHORTCUTS = {
    b: 'long_position',
    s: 'short_position',
    h: 'horizontal_line',
    v: 'vertical_line',
    r: 'rectangle',
    t: 'text',
    l: 'trend_line',
    f: 'fib_retracement',
    e: 'circle',
    p: 'price_range',
};
const AXIS_TAG_ENTRY = '#475569';
const AXIS_TAG_TARGET = '#0a9981';
const AXIS_TAG_STOP = '#f23545';
const AXIS_TAG_MIN_GAP = 15;

function sameSettings(a, b) {
    const left = a || {};
    const right = b || {};
    const keys = new Set([...Object.keys(left), ...Object.keys(right)]);

    for (const key of keys) {
        if (left[key] !== right[key]) {
            return false;
        }
    }

    return true;
}

/**
 * Chart drawing engine — owns the drawing state, pointer interactions (create / select /
 * move / resize / delete / undo / redo), timeframe scoping and persistence via /chart/data/drawings.
 *
 * Rendering happens inside lightweight-charts through DrawingLayer (a series primitive whose
 * repaint is driven by the chart itself), so drawings always stay glued to their data anchors.
 */
export class DrawingEngine {
    constructor(host) {
        this.host = host;
        this.drawings = [];
        this.instrument = null;
        this.loadedInstrument = null;
        this.loadSeq = 0;
        this.tool = CURSOR_TOOL;
        this.selectedId = null;
        this.draft = null;
        this.drag = null;
        this.pointerDown = null;
        this.pendingMeasure = null;
        this.mouseMeasure = null;
        this.lastMeasureTap = null;
        this.measureDrag = null;
        this.measureHoldTimer = null;
        this.paneSize = { width: 0, height: 0 };
        this.hoverPoint = null;
        this.spaceHeld = false;
        this.undoStack = [];
        this.redoStack = [];
        this.tempId = 0;
        this.destroyed = false;
        this.editor = null;
        this.editorEl = host.editorEl || null;
        this.pendingCreates = new Map();
        this.updateQueues = new WeakMap();
        this.updateVersions = new WeakMap();
        this.settingsPreview = null;
        this.lastPointerType = null;
        this.measureCtx = document.createElement('canvas').getContext('2d');

        this.mapper = new TimePriceMapper({
            chart: host.chart,
            series: host.series,
            getCandles: host.getCandles,
            getFallbackStep: host.getFallbackStep,
        });

        this.layer = new DrawingLayer(this);
        host.series.attachPrimitive(this.layer);

        this.bind();
    }

    // ------------------------------------------------------------------ lifecycle

    load(instrument) {
        if (!instrument || this.loadedInstrument === instrument) {
            return this.loadingPromise || Promise.resolve();
        }

        this.loadedInstrument = instrument;
        this.instrument = instrument;
        const seq = ++this.loadSeq;

        this.resetForInstrument();
        this.emit();
        this.redraw();

        const run = (async () => {
            try {
                const payload = await fetchDrawings(this.host.apiUrl, instrument);

                if (seq !== this.loadSeq || this.destroyed) {
                    return;
                }

                this.drawings = (payload.drawings || []).map(normalizeDrawing);
                this.redraw();
                this.emit();
            } catch (error) {
                if (seq === this.loadSeq && !this.destroyed) {
                    this.host.notify?.(`Drawings load nahi hue: ${error.message || 'request failed'}`);
                }
            }
        })();

        this.loadingPromise = run;
        run.finally(() => {
            if (this.loadingPromise === run) {
                this.loadingPromise = null;
            }
        });

        return run;
    }

    waitForLoad() {
        return this.loadingPromise || Promise.resolve();
    }

    resetForInstrument() {
        this.cancelDraft();
        this.closeTextEditor(true);
        this.cancelDrag();
        this.cancelMeasure();
        this.tool = CURSOR_TOOL;
        this.selectedId = null;
        this.drawings = [];
        this.undoStack = [];
        this.redoStack = [];
        this.pendingCreates.clear();
        this.settingsPreview = null;
        this.host.setChartInteraction?.(true);
    }

    onTimeframeChange() {
        this.cancelDraft();
        this.cancelMeasure();
        this.closeTextEditor(true);

        if (this.tool !== CURSOR_TOOL) {
            this.setTool(CURSOR_TOOL);
        }

        const selected = this.selected;

        if (this.selectedId && (!selected || !this.isVisible(selected))) {
            this.selectedId = null;
        }

        this.redraw();
        this.emit();
    }

    onCandlesChanged() {
        this.redraw();
    }

    destroy() {
        this.destroyed = true;
        this.settingsPreview = null;
        this.cancelMeasure();
        this.cancelDrag();
        this.loadSeq++;
        this.unbind();
    }

    bind() {
        const el = this.host.canvasEl;

        this.onPointerDown = (event) => this.handlePointerDown(event);
        this.onPointerMove = (event) => this.handlePointerMove(event);
        this.onPointerUp = (event) => this.handlePointerUp(event);
        this.onPointerCancel = () => this.cancelCurrentGesture();
        this.onPointerLeave = () => this.handlePointerLeave();
        this.onDblClick = (event) => this.handleDblClick(event);
        this.onContextMenu = (event) => this.handleContextMenu(event);
        this.onKeyDown = (event) => this.handleKeyDown(event);
        this.onKeyUp = (event) => {
            if (event.code === 'Space' || event.key === ' ') {
                this.spaceHeld = false;
            }
        };
        this.onWindowBlur = () => {
            this.spaceHeld = false;
        };
        this.onWindowMove = (event) => {
            this.handleDragMove(event);
            this.handleMeasureMove(event);
        };
        this.onWindowUp = (event) => {
            this.handleDragEnd(event);
            this.handleMeasureEnd(event);
        };
        this.onWindowCancel = () => {
            this.cancelDrag();
            this.cancelMeasure();
        };
        this.onDocumentPointerDown = (event) => this.handleDocumentPointerDown(event);

        el.addEventListener('pointerdown', this.onPointerDown, true);
        document.addEventListener('pointerdown', this.onDocumentPointerDown, true);
        el.addEventListener('pointermove', this.onPointerMove, true);
        el.addEventListener('pointerup', this.onPointerUp, true);
        el.addEventListener('pointercancel', this.onPointerCancel, true);
        el.addEventListener('pointerleave', this.onPointerLeave);
        el.addEventListener('dblclick', this.onDblClick, true);
        el.addEventListener('contextmenu', this.onContextMenu, true);
        window.addEventListener('keydown', this.onKeyDown);
        window.addEventListener('keyup', this.onKeyUp);
        window.addEventListener('blur', this.onWindowBlur);

        if (this.editorEl) {
            this.onEditorKeyDown = (event) => {
                event.stopPropagation();

                if (event.key === 'Enter') {
                    event.preventDefault();
                    this.commitEditor();
                } else if (event.key === 'Escape') {
                    event.preventDefault();
                    this.cancelEditor();
                }
            };
            this.onEditorBlur = () => {
                if (this.editor) {
                    this.commitEditor();
                }
            };
            this.editorEl.addEventListener('keydown', this.onEditorKeyDown);
            this.editorEl.addEventListener('blur', this.onEditorBlur);
        }
    }

    unbind() {
        const el = this.host.canvasEl;

        el.removeEventListener('pointerdown', this.onPointerDown, true);
        document.removeEventListener('pointerdown', this.onDocumentPointerDown, true);
        el.removeEventListener('pointermove', this.onPointerMove, true);
        el.removeEventListener('pointerup', this.onPointerUp, true);
        el.removeEventListener('pointercancel', this.onPointerCancel, true);
        el.removeEventListener('pointerleave', this.onPointerLeave);
        el.removeEventListener('dblclick', this.onDblClick, true);
        el.removeEventListener('contextmenu', this.onContextMenu, true);
        window.removeEventListener('keydown', this.onKeyDown);
        window.removeEventListener('keyup', this.onKeyUp);
        window.removeEventListener('blur', this.onWindowBlur);
        window.removeEventListener('pointermove', this.onWindowMove, true);
        window.removeEventListener('pointerup', this.onWindowUp, true);
        window.removeEventListener('pointercancel', this.onWindowCancel, true);

        if (this.editorEl) {
            this.editorEl.removeEventListener('keydown', this.onEditorKeyDown);
            this.editorEl.removeEventListener('blur', this.onEditorBlur);
        }
    }

    // ------------------------------------------------------------------ toolbar state

    getToolbarState() {
        const selected = this.selected;

        return {
            tool: this.tool,
            hint: this.hintText(),
            hasSelection: !!selected,
            canUndo: this.undoStack.length > 0,
            canRedo: this.redoStack.length > 0,
            selectedScope: selected ? (selected.timeframe ? 'timeframe' : 'all') : null,
            selectedTimeframe: selected?.timeframe || null,
            selectedTool: selected?.tool || null,
            count: this.drawings.length,
            canClear: this.drawings.length > 0,
        };
    }

    hintText() {
        if (this.tool === CURSOR_TOOL) {
            return '';
        }

        const def = toolDef(this.tool);
        const placed = this.draft ? this.draft.points.length : 0;

        if (this.tool === 'text') {
            return 'Text note — click the chart to type · Esc to cancel';
        }

        if (isFreehandTool(this.tool)) {
            return `${def.label} — drag to draw · Esc to cancel`;
        }

        if (isPositionTool(this.tool)) {
            return `${def.label} — click to place entry (SL/TP 1:2) · drag handles to adjust · Esc to cancel`;
        }

        if (def.points === 1) {
            return `${def.label} — click to place · Esc to cancel`;
        }

        return `${def.label} — click ${placed === 0 ? 'start' : 'end'} point · Esc to cancel`;
    }

    emit() {
        this.host.onChange?.(this.getToolbarState());
    }

    redraw() {
        this.layer.redraw();
    }

    // ------------------------------------------------------------------ state helpers

    get selected() {
        return this.findDrawing(this.selectedId);
    }

    findDrawing(id) {
        if (id === null || id === undefined) {
            return null;
        }

        return this.drawings.find((drawing) => drawing.id === id) || null;
    }

    isVisible(drawing) {
        return !drawing.timeframe || drawing.timeframe === this.host.getTimeframe?.();
    }

    visibleDrawings() {
        return this.drawings.filter((drawing) => this.isVisible(drawing));
    }

    nextTempId() {
        this.tempId -= 1;

        return this.tempId;
    }

    priceDecimals() {
        const digits = Number(this.host.getDigits?.() ?? 2);

        return clamp(digits + 2, 6, 10);
    }

    pinLabelEnv() {
        const digits = Number(this.host.getDigits?.() ?? 2);

        return {
            paneWidth: this.paneSize.width,
            paneHeight: this.paneSize.height,
            insetLeft: Math.max(0, Number(this.host.getPaneInsetLeft?.() ?? 0)),
            priceLabel: (price) => Number(price).toFixed(digits),
        };
    }

    toData(x, y) {
        const price = this.mapper.yToPrice(y);
        const time = this.mapper.xToTime(x);

        if (price === null || time === null || !Number.isFinite(price) || !Number.isFinite(time)) {
            return null;
        }

        return {
            time: Math.round(time),
            price: Math.max(1e-9, Number(price.toFixed(this.priceDecimals()))),
        };
    }

    /**
     * Builds a ready-to-trade position around the clicked entry: TP at 2x risk in the
     * profit direction, SL at 1x risk on the opposite side, both sharing the right edge.
     */
    buildPositionAt(tool, x, y, anchor = null) {
        const entry = anchor || this.toData(x, y);

        if (!entry) {
            return null;
        }

        const pane = this.paneSize || { width: 0, height: 0 };
        const width = pane.width || 0;
        const height = pane.height || 0;
        const dir = tool === 'long_position' ? 1 : -1;
        const desiredReward = clamp(Math.round(height * 0.18), 68, 140);
        const desiredRisk = desiredReward / 2;
        const margin = 12;
        const spaceUp = Math.max(0, y - margin);
        const spaceDown = Math.max(0, height - margin - y);
        const room = dir === 1 ? Math.min(spaceUp / 2, spaceDown) : Math.min(spaceDown / 2, spaceUp);
        const riskPx = Math.max(14, Math.min(desiredRisk, Math.max(0, room)));
        const edgeX = x + (x + 104 <= Math.max(width, 120) - 6 ? 104 : -104);
        const edge = this.toData(edgeX, y);
        const stopRaw = this.mapper.yToPrice(y + dir * riskPx);

        if (!edge || stopRaw === null || !Number.isFinite(stopRaw) || stopRaw <= 0) {
            return null;
        }

        let risk = Math.abs(entry.price - stopRaw);
        const maxRisk = dir === 1 ? entry.price * 0.98 : entry.price * 0.45;

        risk = Math.min(risk, maxRisk);

        if (!(risk > 0)) {
            return null;
        }

        const decimals = this.priceDecimals();
        const stopPrice = Math.max(1e-9, Number((entry.price - dir * risk).toFixed(decimals)));
        const targetPrice = Math.max(1e-9, Number((entry.price + dir * risk * 2).toFixed(decimals)));

        return [
            entry,
            { time: edge.time, price: targetPrice },
            { time: edge.time, price: stopPrice },
        ];
    }

    localPoint(event) {
        const rect = this.host.canvasEl.getBoundingClientRect();

        return { x: event.clientX - rect.left, y: event.clientY - rect.top };
    }

    formatTimeLabel(time) {
        const minutes = Number(this.host.getTimeframeMinutes?.() ?? 1);
        const date = new Date(time * 1000);
        const p2 = (value) => String(value).padStart(2, '0');
        const day = `${date.getUTCFullYear()}-${p2(date.getUTCMonth() + 1)}-${p2(date.getUTCDate())}`;

        return minutes >= 1440 ? day : `${day} ${p2(date.getUTCHours())}:${p2(date.getUTCMinutes())}`;
    }

    // ------------------------------------------------------------------ rendering

    paintTarget(target) {
        if (this.destroyed) {
            return;
        }

        target.useMediaCoordinateSpace(({ context, mediaSize }) => {
            this.paint(context, mediaSize.width, mediaSize.height);
        });
    }

    paint(ctx, width, height) {
        this.paneSize = { width, height };

        const digits = Number(this.host.getDigits?.() ?? 2);
        const candles = this.host.getCandles?.() || [];
        const lastCandle = candles[candles.length - 1];
        const env = {
            mapper: this.mapper,
            digits,
            dark: !!this.host.isDark?.(),
            paneWidth: width,
            paneHeight: height,
            insetLeft: Math.max(0, Number(this.host.getPaneInsetLeft?.() ?? 0)),
            lastPrice: lastCandle ? Number(lastCandle.close) : null,
            priceLabel: (price) => Number(price).toFixed(digits),
            timeLabel: (time) => this.formatTimeLabel(time),
        };

        for (const drawing of this.visibleDrawings()) {
            paintDrawing(ctx, drawing, env, { selected: drawing.id === this.selectedId });
        }

        this.lastPaintEnv = env;
        this.publishAxisLabels(env);

        const selected = this.selected;

        if (selected && this.isVisible(selected)) {
            paintHandles(ctx, selected, env);
        }

        this.publishQuickEditAnchor(this.tool === CURSOR_TOOL && selected && this.isVisible(selected) ? selected : null);

        if (this.draft) {
            const preview = this.previewDraft();

            if (preview) {
                paintDrawing(ctx, preview, env, { draft: true });

                if (this.draft.points.length > 0) {
                    paintHandles(ctx, { tool: preview.tool, points: this.draft.points, settings: preview.settings }, env);
                }
            }
        }

        if (this.measureDrag) {
            paintDrawing(ctx, {
                tool: 'price_range',
                points: [this.measureDrag.origin, this.measureDrag.current],
                settings: defaultSettings('price_range'),
            }, env, { draft: !this.measureDrag.pinned, hideChip: !this.measureDrag.hasEndpoint });
        }
    }

    /**
     * Price labels that belong on the right price axis (rendered natively by lightweight-charts,
     * like ASK/BID): position entry / target / stop levels and horizontal line prices.
     * Overlapping or off-pane labels are dropped so every tag keeps its own row.
     */
    publishAxisLabels(env, immediate = false) {
        const labels = [];
        const placedY = [];
        const push = (price, color) => {
            const value = Number(price);
            const y = Number.isFinite(value) ? this.mapper.priceToY(value) : null;

            if (y === null || y === undefined || y < 0 || y > env.paneHeight) {
                return;
            }

            if (placedY.some((other) => Math.abs(other - y) < AXIS_TAG_MIN_GAP)) {
                return;
            }

            placedY.push(y);
            labels.push({ price: Math.round(value * 1e8) / 1e8, color });
        };

        if (this.measureDrag) {
            const measureColor = this.measureDrag.current.price >= this.measureDrag.origin.price ? '#10b981' : '#f43f5e';

            push(this.measureDrag.origin.price, measureColor);

            if (this.measureDrag.hasEndpoint) {
                push(this.measureDrag.current.price, measureColor);
            }
        }

        for (const drawing of this.visibleDrawings()) {
            if (isPositionToolName(drawing.tool)) {
                if (drawing.settings?.showAxisLabels === false) {
                    continue;
                }

                const m = positionMetrics(drawing.tool, drawing.points, drawing.settings);

                if (!m) {
                    continue;
                }

                push(m.entryPrice, AXIS_TAG_ENTRY);
                push(m.targetPrice, AXIS_TAG_TARGET);
                push(m.stopPrice, AXIS_TAG_STOP);
            } else if (drawing.tool === 'horizontal_line' && drawing.points?.[0]) {
                push(drawing.points[0].price, drawing.settings?.color || toolDef('horizontal_line')?.color || '#64748b');
            } else if (drawing.tool === 'rectangle' && drawing.settings?.showPriceLabels !== false && drawing.points?.length >= 2) {
                const color = drawingColor(drawing);
                const prices = [drawing.points[0].price, drawing.points[1].price].sort((a, b) => b - a);

                push(prices[0], color);
                push(prices[1], color);
            }
        }

        this.host.setAxisLabels?.(labels, immediate);
    }

    refreshAxisLabels() {
        if (this.lastPaintEnv) {
            this.publishAxisLabels(this.lastPaintEnv, true);
        }
    }

    /**
     * Tells the workspace whether a drawing is selected (non-null anchor) — the floating
     * "Edit" pill sits at the bottom centre of the chart and opens the properties panel.
     */
    publishQuickEditAnchor(drawing) {
        if (!drawing) {
            this.host.setQuickEditAnchor?.(null);

            return;
        }

        const points = projectPoints(drawing.points, this.mapper);

        if (!points || points.length === 0) {
            this.host.setQuickEditAnchor?.(null);

            return;
        }

        if (drawing.tool === 'text') {
            const box = textChipRect(this.measureCtx, drawing, points[0]);

            this.host.setQuickEditAnchor?.({ left: box.x, right: box.x + box.w, top: box.y, bottom: box.y + box.h });

            return;
        }

        if (drawing.tool === 'pin_point') {
            const box = pinPointLayout(this.measureCtx, points[0], this.pinLabelEnv(), drawing.settings);

            this.host.setQuickEditAnchor?.(box
                ? {
                    left: Math.min(points[0].x, box.x),
                    right: Math.max(points[0].x, box.x + box.w),
                    top: Math.min(points[0].y - 20, box.y),
                    bottom: Math.max(points[0].y, box.y + box.h),
                }
                : { left: points[0].x - 8, right: points[0].x + 8, top: points[0].y - 20, bottom: points[0].y + 4 });

            return;
        }

        if (drawing.tool === 'candle_marker') {
            const box = candleMarkerLayout(this.measureCtx, drawing, points[0], this.pinLabelEnv());

            this.host.setQuickEditAnchor?.({
                left: Math.min(points[0].x - 10, box.x),
                right: Math.max(points[0].x + 10, box.x + box.w),
                top: Math.min(points[0].y - 12, box.y),
                bottom: Math.max(points[0].y + 10, box.y + box.h),
            });

            return;
        }

        if (drawing.tool === 'fvg_zone' && points.length >= 2) {
            const box = fvgLabelLayout(this.measureCtx, drawing, points, this.pinLabelEnv());
            const xs = [points[0].x, points[1].x, box.x, box.x + box.w];
            const ys = [points[0].y, points[1].y, box.y, box.y + box.h];

            this.host.setQuickEditAnchor?.({ left: Math.min(...xs), right: Math.max(...xs), top: Math.min(...ys), bottom: Math.max(...ys) });

            return;
        }

        const xs = points.map((point) => point.x);
        const ys = points.map((point) => point.y);

        this.host.setQuickEditAnchor?.({ left: Math.min(...xs), right: Math.max(...xs), top: Math.min(...ys), bottom: Math.max(...ys) });
    }

    previewDraft() {
        const draft = this.draft;

        if (!draft) {
            return null;
        }

        const tool = draft.tool;
        const hover = draft.hover;
        let points = draft.points.slice();

        if (isFreehandTool(tool)) {
            if (hover) {
                points = [...points, hover];
            }

            return { tool, points, settings: draft.settings };
        }

        if (isPositionTool(tool)) {
            if (points.length === 1 && hover) {
                return { tool, points: [points[0], hover, derivedStop(tool, points[0], hover)], settings: draft.settings };
            }

            if (points.length === 2) {
                return { tool, points: [points[0], points[1], hover || derivedStop(tool, points[0], points[1])], settings: draft.settings };
            }

            return { tool, points, settings: draft.settings };
        }

        const need = maxPoints(tool);

        if (points.length < need && hover) {
            points = [...points, hover];
        }

        return { tool, points: points.slice(0, Math.max(need, 1)), settings: draft.settings };
    }

    // ------------------------------------------------------------------ hit testing

    tolerance(event) {
        return event?.pointerType === 'touch' ? 14 : 7;
    }

    handleTolerance(event) {
        return event?.pointerType === 'touch' ? 20 : 11;
    }

    hitTestAt(x, y, tol, handleTol) {
        const selected = this.selected;

        if (selected && this.isVisible(selected)) {
            const points = projectPoints(selected.points, this.mapper);

            if (points) {
                for (const index of handleIndexes(selected)) {
                    const point = points[index];

                    if (point && distance(x, y, point.x, point.y) <= handleTol) {
                        return { id: selected.id, part: 'handle', handleIndex: index };
                    }
                }
            }
        }

        const visible = this.visibleDrawings();

        for (let i = visible.length - 1; i >= 0; i--) {
            if (this.isBodyHit(visible[i], x, y, tol)) {
                return { id: visible[i].id, part: 'body' };
            }
        }

        return null;
    }

    isBodyHit(drawing, x, y, tol) {
        const points = projectPoints(drawing.points, this.mapper);

        if (!points || points.length === 0) {
            return false;
        }

        switch (drawing.tool) {
            case 'trend_line':
                return points.length > 1 && distanceToSegment(x, y, points[0].x, points[0].y, points[1].x, points[1].y) <= tol;
            case 'horizontal_line':
                return Math.abs(y - points[0].y) <= tol;
            case 'vertical_line':
                return Math.abs(x - points[0].x) <= tol;
            case 'price_range':
                return pointInRect(x, y, points[0].x, points[0].y, points[1].x, points[1].y, tol);
            case 'rectangle': {
                const left = drawing.settings?.extendLeft === true ? 0 : Math.min(points[0].x, points[1].x);
                const right = drawing.settings?.extendRight === true ? this.paneSize.width : Math.max(points[0].x, points[1].x);

                return pointInRect(x, y, left, points[0].y, right, points[1].y, tol);
            }
            case 'circle':
                return pointInEllipse(x, y, points[0].x, points[0].y, points[1].x, points[1].y, tol);
            case 'fib_retracement':
                return pointInRect(x, y, points[0].x, points[0].y, points[1].x, points[1].y, tol + 4);
            case 'long_position':
            case 'short_position': {
                const [entry, target, stop] = points;

                return (
                    (target && pointInRect(x, y, entry.x, entry.y, target.x, target.y, tol)) ||
                    (stop && pointInRect(x, y, entry.x, entry.y, stop.x, stop.y, tol))
                );
            }
            case 'brush':
                return pointToPolyline(x, y, points, tol);
            case 'pin_point': {
                const box = pinPointLayout(this.measureCtx, points[0], this.pinLabelEnv(), drawing.settings);

                return distance(x, y, points[0].x, points[0].y) <= tol + 10 || (box !== null && pointInRectBox(x, y, box, 2));
            }
            case 'fvg_zone': {
                if (points.length < 2) {
                    return false;
                }

                const label = fvgLabelLayout(this.measureCtx, drawing, points, this.pinLabelEnv());

                return pointInRect(x, y, points[0].x, points[0].y, points[1].x, points[1].y, tol) || pointInRectBox(x, y, label, 2);
            }
            case 'candle_marker': {
                const box = candleMarkerLayout(this.measureCtx, drawing, points[0], this.pinLabelEnv());

                return distance(x, y, points[0].x, points[0].y) <= tol + 10 || pointInRectBox(x, y, box, 2);
            }
            case 'text':
                return pointInRectBox(x, y, textChipRect(this.measureCtx, drawing, points[0]), 2);
            default:
                return false;
        }
    }

    /**
     * Contextual cursor for a drawing body: axis lines resize on one axis, other shapes can be grabbed.
     */
    bodyCursor(drawing, dragging = false) {
        if (drawing?.tool === 'horizontal_line') {
            return 'ns-resize';
        }

        if (drawing?.tool === 'vertical_line') {
            return 'ew-resize';
        }

        return dragging ? 'grabbing' : 'grab';
    }

    /**
     * Contextual cursor for a selected anchor handle: lines use axis resize cursors,
     * two-point shapes use diagonal resize cursors following the handle/other-anchor slope,
     * and free-moving handles (positions, brush ends, text) use move.
     */
    handleCursor(drawing, handleIndex) {
        if (!drawing) {
            return 'pointer';
        }

        if (drawing.tool === 'horizontal_line') {
            return 'ns-resize';
        }

        if (drawing.tool === 'vertical_line') {
            return 'ew-resize';
        }

        if (isPositionToolName(drawing.tool) || drawing.tool === 'brush' || drawing.tool === 'pin_point' || drawing.tool === 'candle_marker' || drawing.tool === 'text') {
            return 'move';
        }

        const points = projectPoints(drawing.points, this.mapper);
        const point = points?.[handleIndex];

        if (!points || !point || points.length < 2) {
            return 'pointer';
        }

        const other = points[handleIndex === 0 ? points.length - 1 : 0];
        const dx = other.x - point.x;
        const dy = other.y - point.y;

        if (Math.abs(dx) < 6) {
            return 'ns-resize';
        }

        if (Math.abs(dy) < 6) {
            return 'ew-resize';
        }

        return dx * dy > 0 ? 'nwse-resize' : 'nesw-resize';
    }

    hoverItem(cursorStyle, externalId) {
        return {
            cursorStyle,
            externalId: `chart-drawing:${externalId}`,
            zOrder: 'top',
        };
    }

    /**
     * lightweight-charts calls this on hover to pick the cursor style for the pane.
     */
    hitTestPrimitive(x, y) {
        if (this.destroyed) {
            return null;
        }

        this.hoverPoint = { x, y };

        if (this.tool !== CURSOR_TOOL) {
            return this.hoverItem(this.tool === 'text' ? 'text' : 'crosshair', `tool:${this.tool}`);
        }

        if (this.drag) {
            const drawing = this.findDrawing(this.drag.id);
            const cursor = this.drag.mode === 'handle'
                ? this.handleCursor(drawing, this.drag.handleIndex)
                : this.bodyCursor(drawing, true);

            return this.hoverItem(cursor, `drag:${this.drag.id}`);
        }

        const hit = this.hitTestAt(x, y, 7, 11);

        if (!hit) {
            return null;
        }

        const drawing = this.findDrawing(hit.id);

        if (!drawing) {
            return null;
        }

        if (hit.part === 'handle') {
            return this.hoverItem(this.handleCursor(drawing, hit.handleIndex), `handle:${drawing.id}:${hit.handleIndex}`);
        }

        return this.hoverItem(this.bodyCursor(drawing), `body:${drawing.id}`);
    }

    // ------------------------------------------------------------------ tool mode pointer flow

    setTool(tool) {
        const next = tool === CURSOR_TOOL || isDrawingTool(tool) ? tool : CURSOR_TOOL;

        this.cancelDraft(false);
        this.closeTextEditor(true);

        if (this.drag) {
            this.cancelDrag();
        }

        this.cancelMeasure();

        this.tool = next;
        this.host.setChartInteraction?.(next === CURSOR_TOOL);

        if (next !== CURSOR_TOOL && this.selectedId) {
            this.selectedId = null;
        }

        this.redraw();
        this.emit();
    }

    cancelDraft(structural = true) {
        this.draft = null;
        this.pointerDown = null;

        if (structural) {
            this.redraw();
            this.emit();
        }
    }

    cancelCurrentGesture() {
        if (this.drag) {
            this.cancelDrag();
        } else if (this.draft) {
            this.cancelDraft();
        }
    }

    handlePointerDown(event) {
        if (this.destroyed) {
            return;
        }

        this.lastPointerType = event.pointerType || 'mouse';

        const point = this.localPoint(event);

        if (this.tool !== CURSOR_TOOL) {
            if (event.pointerType === 'mouse' && event.button === 2) {
                event.preventDefault();
                event.stopPropagation();
                this.cancelDraft();
                this.setTool(CURSOR_TOOL);

                return;
            }

            if (event.pointerType === 'mouse' && event.button !== 0) {
                return;
            }

            event.preventDefault();
            event.stopPropagation();
            this.handleToolPointerDown(event, point);

            return;
        }

        if (event.pointerType === 'mouse' && event.button !== 0) {
            return;
        }

        if (this.measureDrag && !this.measureDrag.pinned) {
            if (this.isPanePoint(point)) {
                const snapped = this.snapMeasurePoint(point.x, point.y, event.pointerType || 'mouse');

                if (snapped) {
                    event.preventDefault();
                    event.stopPropagation();
                    this.beginMeasureEndpointDrag(event, snapped);

                    return;
                }
            }
        }

        if (this.measureDrag?.pinned && this.isMeasureEndpointHit(point, event)) {
            event.preventDefault();
            event.stopPropagation();
            this.beginMeasureEndpointDrag(event, this.measureDrag.current);

            return;
        }

        if (this.measureDrag?.pinned) {
            if (this.isMeasureBoxHit(point, event)) {
                event.preventDefault();
                event.stopPropagation();

                return;
            }

            this.cancelMeasure();
        }

        const hit = this.hitTestAt(point.x, point.y, this.tolerance(event), this.handleTolerance(event));

        if (!hit) {
            if (this.selectedId) {
                this.select(null);
            }

            if (event.pointerType === 'mouse') {
                event.preventDefault();
                event.stopPropagation();
                this.beginMouseMeasure(event, point);

                return;
            }

            if (event.pointerType === 'touch' && this.consumeDoubleTap(point)) {
                event.preventDefault();
                event.stopPropagation();
                this.beginTapMeasure(event, point);

                return;
            }

            this.beginPendingMeasure(event, point);

            return;
        }

        event.preventDefault();
        event.stopPropagation();

        if (this.selectedId !== hit.id) {
            this.selectedId = hit.id;
            this.emit();
        }

        const drawing = this.findDrawing(hit.id);

        if (!drawing) {
            return;
        }

        this.host.setChartInteraction?.(false);

        if (hit.part === 'handle') {
            this.drag = {
                id: hit.id,
                mode: 'handle',
                handleIndex: hit.handleIndex,
                pointerId: event.pointerId,
                before: cloneDrawing(drawing),
                moved: false,
            };
        } else {
            const startLogical = this.mapper.xToLogical(point.x);
            const startPrice = this.mapper.yToPrice(point.y);

            if (startLogical === null || startPrice === null) {
                this.host.setChartInteraction?.(true);

                return;
            }

            this.drag = {
                id: hit.id,
                mode: 'move',
                pointerId: event.pointerId,
                before: cloneDrawing(drawing),
                moved: false,
                startLogical,
                startPrice,
                origins: drawing.points.map((p) => ({ logical: this.mapper.timeToLogical(p.time), price: p.price })),
            };
        }

        window.addEventListener('pointermove', this.onWindowMove, true);
        window.addEventListener('pointerup', this.onWindowUp, true);
        window.addEventListener('pointercancel', this.onWindowCancel, true);

        this.redraw();
    }

    handleToolPointerDown(event, point) {
        if (this.editor) {
            return;
        }

        const dataPoint = this.toData(point.x, point.y);

        if (!dataPoint) {
            return;
        }

        if (this.tool === 'text') {
            this.openTextEditor({ x: point.x, y: point.y, anchor: dataPoint });
            this.emit();

            return;
        }

        if (isFreehandTool(this.tool)) {
            if (this.draft) {
                return;
            }

            this.pointerDown = { pointerId: event.pointerId, x: point.x, y: point.y, moved: false, drawing: true };
            this.draft = { tool: 'brush', points: [dataPoint], hover: null, settings: defaultSettings('brush') };
            this.redraw();
            this.emit();

            return;
        }

        if (isPositionTool(this.tool)) {
            const tool = this.tool;
            const points = this.buildPositionAt(tool, point.x, point.y, dataPoint);

            if (points) {
                this.tool = CURSOR_TOOL;
                this.host.setChartInteraction?.(true);
                this.createDrawing(tool, points, defaultSettings(tool));
            }

            return;
        }

        this.pointerDown = { pointerId: event.pointerId, x: point.x, y: point.y, moved: false };

        if (!this.draft) {
            this.draft = { tool: this.tool, points: [dataPoint], hover: null, settings: defaultSettings(this.tool) };

            if (maxPoints(this.tool) === 1) {
                this.completeDraft();

                return;
            }
        } else {
            this.draft.points.push(dataPoint);
            this.draft.hover = null;

            if (this.draft.points.length >= maxPoints(this.draft.tool)) {
                this.completeDraft();

                return;
            }
        }

        this.redraw();
        this.emit();
    }

    handlePointerMove(event) {
        if (this.destroyed) {
            return;
        }

        const point = this.localPoint(event);

        this.hoverPoint = { x: point.x, y: point.y };

        if (this.tool === CURSOR_TOOL) {
            return;
        }

        if (this.pointerDown && this.pointerDown.pointerId === event.pointerId) {
            if (Math.hypot(point.x - this.pointerDown.x, point.y - this.pointerDown.y) > 6) {
                this.pointerDown.moved = true;
            }
        }

        const dataPoint = this.toData(point.x, point.y);

        if (isFreehandTool(this.tool)) {
            if (!this.draft || !this.pointerDown?.drawing) {
                return;
            }

            if (!dataPoint) {
                return;
            }

            const last = this.draft.points[this.draft.points.length - 1];
            const lastX = this.mapper.timeToX(last.time);
            const lastY = this.mapper.priceToY(last.price);

            if (lastX === null || lastY === null || Math.hypot(point.x - lastX, point.y - lastY) >= 2) {
                this.draft.points.push(dataPoint);
                this.redraw();

                if (this.draft.points.length >= BRUSH_LIMIT) {
                    this.completeDraft();
                }
            }

            return;
        }

        if (!this.draft) {
            return;
        }

        if (!dataPoint) {
            if (this.draft.hover) {
                this.draft.hover = null;
                this.redraw();
            }

            return;
        }

        if (this.draft.hover && this.draft.hover.time === dataPoint.time && this.draft.hover.price === dataPoint.price) {
            return;
        }

        this.draft.hover = dataPoint;
        this.redraw();
    }

    handlePointerUp(event) {
        if (this.destroyed || this.tool === CURSOR_TOOL) {
            return;
        }

        const down = this.pointerDown && this.pointerDown.pointerId === event.pointerId ? this.pointerDown : null;

        this.pointerDown = null;

        if (!down) {
            return;
        }

        if (isFreehandTool(this.tool)) {
            if (this.draft) {
                if (this.draft.points.length >= 2) {
                    this.completeDraft();
                } else {
                    this.cancelDraft();
                }
            }

            return;
        }

        if (this.tool === 'text' || !this.draft) {
            return;
        }

        const point = this.localPoint(event);
        const dataPoint = this.toData(point.x, point.y);

        if (down.moved && dataPoint && this.draft.points.length === 1 && maxPoints(this.draft.tool) >= 2) {
            this.draft.points.push(dataPoint);
            this.draft.hover = null;

            if (this.draft.points.length >= maxPoints(this.draft.tool)) {
                this.completeDraft();
            } else {
                this.redraw();
                this.emit();
            }

            return;
        }

        this.redraw();
    }

    handlePointerLeave() {
        this.hoverPoint = null;

        if (this.tool !== CURSOR_TOOL && this.draft && this.draft.hover) {
            this.draft.hover = null;
            this.redraw();
        }
    }

    completeDraft() {
        const draft = this.draft;

        if (!draft) {
            return;
        }

        this.draft = null;
        this.pointerDown = null;

        this.tool = CURSOR_TOOL;
        this.host.setChartInteraction?.(true);

        this.createDrawing(draft.tool, draft.points, draft.settings);
    }

    // ------------------------------------------------------------------ drag in cursor mode

    isPanePoint(point) {
        const pane = this.paneSize || { width: 0, height: 0 };

        return point.x >= 0 && point.x <= pane.width && point.y >= 0 && point.y <= pane.height;
    }

    beginPendingMeasure(event, point) {
        if (this.pendingMeasure || this.mouseMeasure || this.drag || !this.isPanePoint(point)) {
            return;
        }

        if (this.measureDrag && !this.measureDrag.pinned) {
            return;
        }

        const dataPoint = this.toData(point.x, point.y);

        if (!dataPoint) {
            return;
        }

        this.pendingMeasure = {
            pointerId: event.pointerId,
            pointerType: event.pointerType || 'touch',
            startX: point.x,
            startY: point.y,
            startedAt: performance.now(),
            origin: dataPoint,
        };

        window.addEventListener('pointermove', this.onWindowMove, true);
        window.addEventListener('pointerup', this.onWindowUp, true);
        window.addEventListener('pointercancel', this.onWindowCancel, true);

        this.clearMeasureHoldTimer();
        this.measureHoldTimer = window.setTimeout(() => {
            this.measureHoldTimer = null;

            const pending = this.pendingMeasure;

            if (!pending || this.destroyed) {
                return;
            }

            if (this.measureDrag && !this.measureDrag.pinned) {
                return;
            }

            this.pendingMeasure = null;
            this.lastMeasureTap = null;

            const snapped = this.snapMeasurePoint(pending.startX, pending.startY, pending.pointerType) || pending.origin;

            this.measureDrag = {
                pointerId: pending.pointerId,
                pointerType: pending.pointerType,
                startX: pending.startX,
                startY: pending.startY,
                origin: { ...snapped },
                current: { ...snapped },
                dragging: true,
                hasEndpoint: false,
                pinned: false,
            };

            this.host.setChartInteraction?.(false);
            this.refreshAxisLabels();
            this.redraw();
        }, MEASURE_HOLD_MS);
    }

    beginMouseMeasure(event, point) {
        if (this.drag || !this.isPanePoint(point)) {
            return;
        }

        if (this.pendingMeasure) {
            this.clearPendingMeasure();
        }

        this.lastMeasureTap = null;

        const origin = this.snapMeasurePoint(point.x, point.y, 'mouse') || this.toData(point.x, point.y);

        if (!origin) {
            return;
        }

        this.mouseMeasure = {
            pointerId: event.pointerId,
            pointerType: 'mouse',
            startX: point.x,
            startY: point.y,
            origin: { ...origin },
        };

        this.host.setChartInteraction?.(false);
        window.addEventListener('pointermove', this.onWindowMove, true);
        window.addEventListener('pointerup', this.onWindowUp, true);
        window.addEventListener('pointercancel', this.onWindowCancel, true);
    }

    beginTapMeasure(event, point) {
        if (this.drag || !this.isPanePoint(point)) {
            return;
        }

        const origin = this.snapMeasurePoint(point.x, point.y, 'touch') || this.toData(point.x, point.y);

        if (!origin) {
            return;
        }

        this.clearMeasureHoldTimer();
        this.pendingMeasure = null;
        this.mouseMeasure = null;
        this.lastMeasureTap = null;
        this.measureDrag = {
            pointerId: event.pointerId,
            pointerType: 'touch',
            startX: point.x,
            startY: point.y,
            origin: { ...origin },
            current: { ...origin },
            dragging: true,
            hasEndpoint: false,
            pinned: false,
        };

        this.host.setChartInteraction?.(false);
        window.addEventListener('pointermove', this.onWindowMove, true);
        window.addEventListener('pointerup', this.onWindowUp, true);
        window.addEventListener('pointercancel', this.onWindowCancel, true);
        this.refreshAxisLabels();
        this.redraw();
    }

    consumeDoubleTap(point) {
        const tap = this.lastMeasureTap;

        if (!tap) {
            return false;
        }

        const match = performance.now() - tap.time <= MEASURE_DOUBLE_TAP_MS && Math.hypot(point.x - tap.x, point.y - tap.y) <= MEASURE_DOUBLE_TAP_RADIUS;

        this.lastMeasureTap = null;

        return match;
    }

    measurePointForDrag(origin, x, y, pointerType) {
        const snapped = this.snapMeasurePoint(x, y, pointerType);

        if (snapped && origin && this.sameMeasurePoint(snapped, origin)) {
            const raw = this.toData(x, y);

            if (raw) {
                return { ...raw, snap: null };
            }
        }

        return snapped;
    }

    snapMeasurePoint(x, y, pointerType = 'mouse') {
        const dataPoint = this.toData(x, y);

        if (!dataPoint) {
            return null;
        }

        const candles = this.host.getCandles?.() || [];
        const logical = this.mapper.xToLogical(x);

        if (candles.length === 0 || logical === null) {
            return { ...dataPoint, snap: null };
        }

        const index = Math.max(0, Math.min(candles.length - 1, Math.round(logical)));
        const candle = candles[index];

        if (!candle) {
            return { ...dataPoint, snap: null };
        }

        const candleX = this.mapper.logicalToX(index);
        const radiusX = pointerType === 'touch' ? 34 : 20;

        if (candleX === null || Math.abs(x - candleX) > radiusX) {
            return { ...dataPoint, snap: null };
        }

        const radiusY = pointerType === 'touch' ? 26 : 15;
        const levels = [
            ['Open', Number(candle.open)],
            ['High', Number(candle.high)],
            ['Low', Number(candle.low)],
            ['Close', Number(candle.close)],
        ];
        let best = null;

        for (const [label, price] of levels) {
            if (!Number.isFinite(price)) {
                continue;
            }

            const levelY = this.mapper.priceToY(price);

            if (levelY === null) {
                continue;
            }

            const distance = Math.abs(y - levelY);

            if (distance <= radiusY && (!best || distance < best.distance)) {
                best = { label, price, distance };
            }
        }

        if (!best) {
            return { ...dataPoint, snap: null };
        }

        return {
            time: Math.round(Number(candle.time)),
            price: best.price,
            snap: best.label,
        };
    }

    sameMeasurePoint(a, b) {
        return !!a && !!b && Number(a.time) === Number(b.time) && Math.abs(Number(a.price) - Number(b.price)) < 1e-9;
    }

    handleDocumentPointerDown(event) {
        if (!this.measureDrag?.pinned) {
            return;
        }

        if (this.host.canvasEl?.contains?.(event.target)) {
            return;
        }

        this.cancelMeasure();
    }

    beginMeasureEndpointDrag(event, dataPoint) {
        const drag = this.measureDrag;

        if (!drag) {
            return;
        }

        const point = this.localPoint(event);

        drag.pointerId = event.pointerId;
        drag.pointerType = event.pointerType || 'mouse';
        drag.startX = point.x;
        drag.startY = point.y;
        drag.dragging = true;
        drag.pinned = false;

        if (dataPoint && !this.sameMeasurePoint(drag.origin, dataPoint)) {
            drag.current = { ...dataPoint };
            drag.hasEndpoint = true;
        }

        this.host.setChartInteraction?.(false);
        window.addEventListener('pointermove', this.onWindowMove, true);
        window.addEventListener('pointerup', this.onWindowUp, true);
        window.addEventListener('pointercancel', this.onWindowCancel, true);
        this.refreshAxisLabels();
        this.redraw();
    }

    isMeasureEndpointHit(point, event) {
        if (!this.measureDrag?.hasEndpoint) {
            return false;
        }

        const x = this.mapper.timeToX(this.measureDrag.current.time);
        const y = this.mapper.priceToY(this.measureDrag.current.price);

        if (x === null || y === null) {
            return false;
        }

        const tolerance = event?.pointerType === 'touch' ? 28 : 14;

        return Math.hypot(point.x - x, point.y - y) <= tolerance;
    }

    isMeasureBoxHit(point, event) {
        if (!this.measureDrag?.hasEndpoint) {
            return false;
        }

        const originX = this.mapper.timeToX(this.measureDrag.origin.time);
        const originY = this.mapper.priceToY(this.measureDrag.origin.price);
        const currentX = this.mapper.timeToX(this.measureDrag.current.time);
        const currentY = this.mapper.priceToY(this.measureDrag.current.price);

        if (![originX, originY, currentX, currentY].every(Number.isFinite)) {
            return false;
        }

        const pad = event?.pointerType === 'touch' ? 14 : 8;

        return (
            point.x >= Math.min(originX, currentX) - pad &&
            point.x <= Math.max(originX, currentX) + pad &&
            point.y >= Math.min(originY, currentY) - pad &&
            point.y <= Math.max(originY, currentY) + pad
        );
    }

    handleMeasureMove(event) {
        const mousePending = this.mouseMeasure;

        if (mousePending) {
            if (event.pointerId !== mousePending.pointerId) {
                return;
            }

            const point = this.localPoint(event);

            if (Math.hypot(point.x - mousePending.startX, point.y - mousePending.startY) < MEASURE_MOUSE_THRESHOLD) {
                return;
            }

            event.preventDefault?.();
            this.mouseMeasure = null;

            const current = this.measurePointForDrag(mousePending.origin, point.x, point.y, 'mouse') || mousePending.origin;

            this.measureDrag = {
                pointerId: mousePending.pointerId,
                pointerType: 'mouse',
                startX: mousePending.startX,
                startY: mousePending.startY,
                origin: { ...mousePending.origin },
                current: { ...current },
                dragging: true,
                hasEndpoint: !this.sameMeasurePoint(mousePending.origin, current),
                pinned: false,
            };

            this.host.setChartInteraction?.(false);
            this.refreshAxisLabels();
            this.redraw();

            return;
        }

        const pending = this.pendingMeasure;

        if (pending) {
            if (event.pointerId !== pending.pointerId) {
                return;
            }

            const point = this.localPoint(event);

            // Moving before the hold completes is a normal pan/drag — never show a measure box.
            if (Math.hypot(point.x - pending.startX, point.y - pending.startY) >= 8) {
                this.clearPendingMeasure();
            }

            return;
        }

        const drag = this.measureDrag;

        if (!drag || !drag.dragging || event.pointerId !== drag.pointerId) {
            return;
        }

        const point = this.localPoint(event);

        if (!drag.hasEndpoint && Math.hypot(point.x - drag.startX, point.y - drag.startY) < MEASURE_DRAG_THRESHOLD) {
            return;
        }

        const snapped = this.measurePointForDrag(drag.origin, point.x, point.y, event.pointerType || drag.pointerType);

        if (!snapped) {
            return;
        }

        event.preventDefault?.();
        drag.current = { ...snapped };

        if (!this.sameMeasurePoint(drag.origin, drag.current)) {
            drag.hasEndpoint = true;
        }

        this.refreshAxisLabels();
        this.redraw();
    }

    handleMeasureEnd(event) {
        const mousePending = this.mouseMeasure;

        if (mousePending) {
            if (event?.pointerId !== undefined && event.pointerId !== mousePending.pointerId) {
                return;
            }

            this.mouseMeasure = null;
            this.host.setChartInteraction?.(true);

            if (!this.drag && !this.measureDrag?.dragging) {
                this.detachWindowDrag();
            }

            return;
        }

        const pending = this.pendingMeasure;

        if (pending) {
            if (event?.pointerId === undefined || event.pointerId === pending.pointerId) {
                let tap = null;

                if (pending.pointerType === 'touch' && event?.clientX !== undefined && event?.clientY !== undefined) {
                    const point = this.localPoint(event);
                    const duration = performance.now() - pending.startedAt;

                    if (duration <= MEASURE_TAP_MAX_MS && Math.hypot(point.x - pending.startX, point.y - pending.startY) < 8) {
                        tap = { x: pending.startX, y: pending.startY, time: performance.now() };
                    }
                }

                this.clearPendingMeasure();

                if (tap) {
                    this.lastMeasureTap = tap;
                }
            }

            return;
        }

        const drag = this.measureDrag;

        if (!drag || !drag.dragging) {
            return;
        }

        if (event?.pointerId !== undefined && event.pointerId !== drag.pointerId) {
            return;
        }

        drag.dragging = false;
        drag.pointerId = null;

        if (drag.hasEndpoint) {
            drag.pinned = true;
            this.host.setChartInteraction?.(true);
            this.detachWindowDrag();
        } else if (drag.pointerType === 'mouse') {
            this.measureDrag = null;
            this.host.setChartInteraction?.(true);
            this.detachWindowDrag();
            this.refreshAxisLabels();
            this.redraw();

            return;
        }

        this.refreshAxisLabels();
        this.redraw();
    }

    clearMeasureHoldTimer() {
        if (this.measureHoldTimer !== null) {
            window.clearTimeout(this.measureHoldTimer);
            this.measureHoldTimer = null;
        }
    }

    clearPendingMeasure() {
        if (!this.pendingMeasure) {
            return;
        }

        this.clearMeasureHoldTimer();
        this.pendingMeasure = null;

        if (!this.drag && !this.mouseMeasure && !this.measureDrag?.dragging) {
            this.detachWindowDrag();
        }
    }

    cancelMeasure() {
        const hadMeasure = !!this.measureDrag;
        const hadMouse = !!this.mouseMeasure;

        this.lastMeasureTap = null;

        if (!this.pendingMeasure && !hadMeasure && !hadMouse && this.measureHoldTimer === null) {
            return;
        }

        this.clearMeasureHoldTimer();
        this.pendingMeasure = null;
        this.mouseMeasure = null;
        this.measureDrag = null;
        this.detachWindowDrag();

        if (hadMeasure) {
            this.host.setChartInteraction?.(true);
            this.refreshAxisLabels();
            this.redraw();
        } else if (hadMouse) {
            this.host.setChartInteraction?.(true);
        }
    }

    handleDragMove(event) {
        const drag = this.drag;

        if (!drag || event.pointerId !== drag.pointerId) {
            return;
        }

        const drawing = this.findDrawing(drag.id);

        if (!drawing) {
            return;
        }

        const point = this.localPoint(event);

        if (drag.mode === 'handle') {
            const dataPoint = this.toData(point.x, point.y);

            if (!dataPoint) {
                return;
            }

            const previous = drawing.points[drag.handleIndex];

            if (drawing.tool === 'horizontal_line') {
                dataPoint.time = previous.time;
            } else if (drawing.tool === 'vertical_line') {
                dataPoint.price = previous.price;
            } else if (isPositionToolName(drawing.tool)) {
                this.constrainPositionDrag(drawing, drag.handleIndex, dataPoint);
            }

            drawing.points[drag.handleIndex] = dataPoint;
        } else {
            const logical = this.mapper.xToLogical(point.x);
            const price = this.mapper.yToPrice(point.y);

            if (logical === null || price === null) {
                return;
            }

            const deltaLogical = logical - drag.startLogical;
            const deltaPrice = price - drag.startPrice;
            const decimals = this.priceDecimals();

            drawing.points = drag.origins.map((origin) => {
                const time = this.mapper.logicalToTime(origin.logical + deltaLogical);

                return {
                    time: Math.round(time),
                    price: Math.max(1e-9, Number((origin.price + deltaPrice).toFixed(decimals))),
                };
            });
        }

        drag.moved = true;
        this.redraw();
    }

    /**
     * A position box has one shared right edge (target + stop). Dragging either handle horizontally
     * moves that whole edge so the box always stays a single, aligned shape.
     */
    constrainPositionDrag(drawing, handleIndex, dataPoint) {
        const [entry, target, stop] = drawing.points;

        if (!entry || !target || !stop || (handleIndex !== 1 && handleIndex !== 2)) {
            return;
        }

        const sibling = handleIndex === 1 ? stop : target;

        dataPoint.time = Math.round(dataPoint.time);
        sibling.time = dataPoint.time;
    }

    handleDragEnd(event) {
        const drag = this.drag;

        if (!drag || event.pointerId !== drag.pointerId) {
            return;
        }

        this.drag = null;
        this.detachWindowDrag();
        this.host.setChartInteraction?.(this.tool === CURSOR_TOOL);

        const drawing = this.findDrawing(drag.id);

        if (!drawing) {
            this.redraw();

            return;
        }

        if (drag.moved) {
            const after = cloneDrawing(drawing);

            this.pushAction({ type: 'update', id: drawing.id, before: drag.before, after });
            this.persistUpdate(drawing);
        }

        this.redraw();
        this.emit();
    }

    cancelDrag() {
        const drag = this.drag;

        if (!drag) {
            return;
        }

        this.drag = null;
        this.detachWindowDrag();
        this.host.setChartInteraction?.(this.tool === CURSOR_TOOL);

        const drawing = this.findDrawing(drag.id);

        if (drawing) {
            drawing.points = drag.before.points.map((point) => ({ ...point }));
            drawing.settings = { ...drag.before.settings };
        }

        this.redraw();
    }

    detachWindowDrag() {
        window.removeEventListener('pointermove', this.onWindowMove, true);
        window.removeEventListener('pointerup', this.onWindowUp, true);
        window.removeEventListener('pointercancel', this.onWindowCancel, true);
    }

    // ------------------------------------------------------------------ text note editor

    handleDblClick(event) {
        if (this.destroyed || this.tool !== CURSOR_TOOL) {
            return;
        }

        const point = this.localPoint(event);
        const hit = this.hitTestAt(point.x, point.y, this.tolerance(event), this.handleTolerance(event));

        if (!hit) {
            return;
        }

        const drawing = this.findDrawing(hit.id);

        if (!drawing) {
            return;
        }

        event.preventDefault();
        event.stopPropagation();

        this.selectedId = drawing.id;

        if (drawing.tool !== 'text') {
            this.redraw();
            this.emit();
            this.host.openProperties?.(drawing.id);

            return;
        }

        const anchor = drawing.points[0];
        const x = this.mapper.timeToX(anchor.time);
        const y = this.mapper.priceToY(anchor.price);

        if (x !== null && y !== null) {
            this.openTextEditor({ x, y, drawing, initial: drawing.settings?.text || '' });
        }

        this.emit();
    }

    openTextEditor({ x, y, anchor = null, drawing = null, initial = '' }) {
        if (!this.editorEl) {
            return;
        }

        this.editor = { anchor, drawing };
        this.editorEl.value = initial;
        this.editorEl.classList.remove('hidden');

        const rect = this.host.canvasEl.getBoundingClientRect();
        const left = clamp(x, 4, Math.max(4, rect.width - 196));
        const top = clamp(y - 15, 4, Math.max(4, rect.height - 36));

        this.editorEl.style.left = `${left}px`;
        this.editorEl.style.top = `${top}px`;

        requestAnimationFrame(() => {
            this.editorEl?.focus();
            this.editorEl?.select?.();
        });
    }

    commitEditor() {
        const editor = this.editor;
        const el = this.editorEl;

        if (!editor || !el) {
            return;
        }

        this.editor = null;
        const text = el.value.trim();
        el.classList.add('hidden');

        if (!text) {
            if (editor.anchor) {
                this.setTool(CURSOR_TOOL);
            } else {
                this.redraw();
            }

            return;
        }

        if (editor.drawing) {
            const drawing = this.findDrawing(editor.drawing.id) || editor.drawing;

            if (text === (drawing.settings?.text || '')) {
                this.redraw();

                return;
            }

            const before = cloneDrawing(drawing);
            drawing.settings = { ...(drawing.settings || {}), text };
            const after = cloneDrawing(drawing);

            this.pushAction({ type: 'update', id: drawing.id, before, after });
            this.persistUpdate(drawing);
            this.redraw();
            this.emit();

            return;
        }

        this.createDrawing('text', [editor.anchor], { text, color: defaultSettings('text').color });
        this.tool = CURSOR_TOOL;
        this.host.setChartInteraction?.(true);
        this.redraw();
        this.emit();
    }

    cancelEditor() {
        this.editor = null;
        this.editorEl?.classList.add('hidden');

        if (this.tool !== CURSOR_TOOL) {
            this.setTool(CURSOR_TOOL);
        } else {
            this.redraw();
        }
    }

    closeTextEditor(silent = false) {
        if (!this.editor) {
            return;
        }

        if (!silent) {
            this.commitEditor();

            return;
        }

        this.editor = null;
        this.editorEl?.classList.add('hidden');
    }

    handleContextMenu(event) {
        event.preventDefault();
        event.stopPropagation();

        // Touch long-press fires contextmenu while grabbing a drawing — never open canvas settings mid-gesture.
        if (this.lastPointerType === 'touch' || this.drag || this.draft || this.pointerDown) {
            return;
        }

        this.host.openCanvasSettings?.({ x: event.clientX, y: event.clientY });
    }

    handleKeyDown(event) {
        if (this.destroyed) {
            return;
        }

        const target = event.target;

        if (target && (target.tagName === 'INPUT' || target.tagName === 'TEXTAREA' || target.tagName === 'SELECT' || target.isContentEditable)) {
            return;
        }

        const mod = event.ctrlKey || event.metaKey;
        const key = String(event.key).toLowerCase();

        if (key === ' ' || event.code === 'Space') {
            event.preventDefault();
            this.spaceHeld = true;

            return;
        }

        if (this.spaceHeld && !mod && TOOL_SHORTCUTS[key]) {
            event.preventDefault();

            if (!event.repeat) {
                this.placeToolAtCursor(TOOL_SHORTCUTS[key]);
            }

            return;
        }

        if (mod && key === 'z' && !event.shiftKey) {
            event.preventDefault();
            this.undo();

            return;
        }

        if (mod && (key === 'y' || (key === 'z' && event.shiftKey))) {
            event.preventDefault();
            this.redo();

            return;
        }

        if (key === 'delete' || key === 'backspace') {
            if (this.selectedId) {
                event.preventDefault();
                this.deleteSelected();
            }
        }
    }

    /**
     * Space + <key> shortcuts drop a ready-to-edit drawing right where the mouse cursor is
     * (pane centre when the cursor is not over the chart), instead of click-click placement.
     */
    placeToolAtCursor(tool) {
        if (this.destroyed || !isDrawingTool(tool)) {
            return;
        }

        const pane = this.paneSize || { width: 0, height: 0 };
        const hover = this.hoverPoint;
        const inside = !!hover && hover.x >= 0 && hover.x <= pane.width && hover.y >= 0 && hover.y <= pane.height;
        const x = inside ? hover.x : pane.width / 2;
        const y = inside ? hover.y : pane.height / 2;
        const anchor = this.toData(x, y);

        if (!anchor) {
            this.setTool(tool);

            return;
        }

        this.cancelDraft(false);
        this.closeTextEditor(true);

        if (this.drag) {
            this.cancelDrag();
        }

        if (tool === 'text') {
            this.setTool('text');
            this.openTextEditor({ x, y, anchor });
            this.emit();

            return;
        }

        let points = [anchor];

        if (isPositionTool(tool)) {
            points = this.buildPositionAt(tool, x, y, anchor);

            if (!points) {
                this.setTool(tool);

                return;
            }
        } else if (maxPoints(tool) >= 2) {
            const end = this.toData(x + (x + 110 <= pane.width - 6 ? 110 : -110), y - 64);

            if (!end) {
                this.setTool(tool);

                return;
            }

            points = [anchor, end];
        }

        this.tool = CURSOR_TOOL;
        this.host.setChartInteraction?.(true);
        this.createDrawing(tool, points, defaultSettings(tool));
    }

    /**
     * Esc key handling — returns true when the engine consumed it.
     */
    handleEscape() {
        if (this.editor) {
            this.cancelEditor();

            return true;
        }

        if (this.pendingMeasure || this.measureDrag || this.mouseMeasure) {
            this.cancelMeasure();

            return true;
        }

        if (this.drag) {
            this.cancelDrag();

            return true;
        }

        if (this.draft || this.tool !== CURSOR_TOOL) {
            this.cancelDraft();
            this.setTool(CURSOR_TOOL);

            return true;
        }

        if (this.selectedId) {
            this.select(null);

            return true;
        }

        return false;
    }

    // ------------------------------------------------------------------ selection + mutations

    select(id) {
        if (this.selectedId === id) {
            return;
        }

        if (this.settingsPreview && this.settingsPreview.id !== id) {
            this.commitSelectedSettings();
        }

        this.settingsPreview = null;
        this.selectedId = id;
        this.redraw();
        this.emit();
    }

    deleteSelected() {
        const drawing = this.selected;

        if (!drawing) {
            return;
        }

        this.removeDrawing(drawing, true);
    }

    duplicateSelected() {
        const drawing = this.selected;

        if (!drawing) {
            return null;
        }

        this.closeTextEditor(true);
        this.cancelDraft(false);
        this.cancelDrag();
        this.settingsPreview = null;

        return this.createDrawing(drawing.tool, this.duplicatePoints(drawing.points), { ...drawing.settings }, {
            timeframe: drawing.timeframe,
            source: 'user',
            group_id: null,
            label: drawing.label,
        });
    }

    duplicatePoints(points) {
        const anchor = points[0];

        if (!anchor) {
            return [];
        }

        const x = this.mapper.timeToX(anchor.time);
        const y = this.mapper.priceToY(anchor.price);
        const originLogical = this.mapper.timeToLogical(anchor.time);
        let deltaLogical = 0;
        let deltaPrice = 0;

        if (x !== null && y !== null && originLogical !== null) {
            const shiftedLogical = this.mapper.xToLogical(x + 18);
            const shiftedPrice = this.mapper.yToPrice(y + 18);

            if (shiftedLogical !== null && shiftedPrice !== null) {
                deltaLogical = shiftedLogical - originLogical;
                deltaPrice = shiftedPrice - anchor.price;
            }
        }

        const decimals = this.priceDecimals();

        return points.map((point) => {
            const logical = this.mapper.timeToLogical(point.time);
            const shiftedTime = logical !== null && deltaLogical ? this.mapper.logicalToTime(logical + deltaLogical) : point.time;

            return {
                time: Math.round(shiftedTime ?? point.time),
                price: Number(Math.max(1e-9, point.price + deltaPrice).toFixed(decimals)),
            };
        });
    }

    /**
     * Removes every drawing on the instrument as one undoable action (Ctrl+Z brings them all back).
     */
    deleteAll() {
        if (this.drawings.length === 0) {
            return 0;
        }

        this.closeTextEditor(true);
        this.cancelDraft(false);
        this.cancelDrag();
        this.settingsPreview = null;

        const snapshots = this.drawings.map(cloneDrawing);

        this.drawings = [];
        this.selectedId = null;

        this.pushAction({ type: 'deleteAll', drawings: snapshots });
        this.redraw();

        // Pending (unsaved) drawings still have a temp id — persistCreate deletes them once saved.
        snapshots.forEach((snapshot) => {
            if (snapshot.id > 0) {
                this.persistDelete(snapshot.id);
            }
        });

        this.host.notify?.(`${snapshots.length} drawing${snapshots.length === 1 ? '' : 's'} removed · Ctrl+Z to undo`);

        return snapshots.length;
    }

    toggleScope() {
        const drawing = this.selected;

        if (!drawing) {
            return;
        }

        const timeframe = this.host.getTimeframe?.() || null;
        const before = cloneDrawing(drawing);

        drawing.timeframe = drawing.timeframe ? null : timeframe;

        const after = cloneDrawing(drawing);
        this.pushAction({ type: 'update', id: drawing.id, before, after });
        this.persistUpdate(drawing);
        this.redraw();
        this.emit();
    }

    // ------------------------------------------------------------------ style properties

    /**
     * Live preview while dragging a control (e.g. the font-size slider): repaint only,
     * keep the pre-edit snapshot so the final commit records a single undo step.
     */
    previewSelectedSettings(patch) {
        const drawing = this.selected;

        if (!drawing || !patch) {
            return;
        }

        if (!this.settingsPreview || this.settingsPreview.id !== drawing.id) {
            this.settingsPreview = { id: drawing.id, before: cloneDrawing(drawing) };
        }

        drawing.settings = { ...(drawing.settings || {}), ...patch };
        this.redraw();
    }

    /**
     * Apply a property change to the selected drawing (optimistic + persisted). Pass
     * preview=true for live input events, then commit the final value on change.
     */
    applySelectedSettings(patch, { preview = false } = {}) {
        const drawing = this.selected;

        if (!drawing || !patch) {
            return;
        }

        const previewState = this.settingsPreview?.id === drawing.id ? this.settingsPreview : null;
        const before = previewState ? previewState.before : cloneDrawing(drawing);

        drawing.settings = { ...(drawing.settings || {}), ...patch };

        if (preview) {
            if (!previewState) {
                this.settingsPreview = { id: drawing.id, before };
            }

            this.redraw();

            return;
        }

        this.settingsPreview = null;

        if (!sameSettings(before.settings, drawing.settings)) {
            this.recordSettingsChange(drawing, before);
        }

        this.redraw();
        this.emit();
        this.persistUpdate(drawing);
    }

    /**
     * Update one anchor point of the selected drawing (properties panel price / time fields).
     * Returns false when the patch is invalid so the panel can revert the input.
     */
    applySelectedPoint(index, patch) {
        const drawing = this.selected;
        const point = drawing?.points?.[index];

        if (!drawing || !point || !patch) {
            return false;
        }

        const next = { ...point };

        if (patch.price !== undefined) {
            const price = Number(patch.price);

            if (!Number.isFinite(price) || price <= 0 || price > 1e9) {
                return false;
            }

            next.price = price;
        }

        if (patch.time !== undefined) {
            const time = Math.round(Number(patch.time));

            if (!Number.isFinite(time) || time < 0 || time > 4102444800) {
                return false;
            }

            next.time = time;
        }

        if (next.price === point.price && next.time === point.time) {
            return true;
        }

        const before = cloneDrawing(drawing);
        drawing.points[index] = next;

        if (isPositionToolName(drawing.tool) && (index === 1 || index === 2)) {
            const sibling = index === 1 ? 2 : 1;

            if (drawing.points[sibling]) {
                drawing.points[sibling] = { ...drawing.points[sibling], time: next.time };
            }
        }

        this.recordSettingsChange(drawing, before);
        this.redraw();
        this.emit();
        this.persistUpdate(drawing);

        return true;
    }

    commitSelectedSettings() {
        const drawing = this.selected;
        const preview = this.settingsPreview;

        this.settingsPreview = null;

        if (!drawing || !preview || preview.id !== drawing.id || sameSettings(preview.before.settings, drawing.settings)) {
            return;
        }

        this.recordSettingsChange(drawing, preview.before);
        this.redraw();
        this.emit();
        this.persistUpdate(drawing);
    }

    resetSelectedSettings() {
        const drawing = this.selected;

        if (!drawing) {
            return;
        }

        const def = toolDef(drawing.tool);
        const patch = {
            color: def?.color || defaultSettings(drawing.tool).color,
            width: def?.width ?? 2,
            fill: true,
        };

        if (drawing.tool === 'text') {
            patch.fontSize = DEFAULT_FONT_SIZE;
            patch.text = drawing.settings?.text || 'Text';
        }

        if (isPositionToolName(drawing.tool)) {
            patch.amount = DEFAULT_POSITION_AMOUNT;
            patch.slMode = 'percent';
            patch.tpMode = 'percent';
            patch.showLabels = true;
            patch.showAxisLabels = true;
        }

        if (drawing.tool === 'fib_retracement') {
            patch.fibLevels = [...FIB_LEVELS];
        }

        if (drawing.tool === 'rectangle') {
            patch.extendLeft = false;
            patch.extendRight = false;
            patch.showPriceLabels = true;
        }

        if (drawing.tool === 'horizontal_line' || drawing.tool === 'vertical_line') {
            patch.text = '';
            patch.textAlign = 'right';
        }

        if (drawing.tool === 'pin_point') {
            patch.text = '';
            patch.textAlign = 'right';
            patch.showPrice = true;
            patch.showDate = true;
            patch.showTime = true;
            patch.labelBg = '#0f172a';
            patch.labelPosition = 'top';
            patch.showHLine = false;
            patch.showVLine = false;
            patch.hLineColor = '#64748b';
            patch.vLineColor = '#64748b';
        }

        this.applySelectedSettings(patch);
    }

    /**
     * Consecutive property tweaks on the same drawing collapse into one undo action,
     * so a single Ctrl+Z reverts the whole properties session.
     */
    recordSettingsChange(drawing, before) {
        const top = this.undoStack[this.undoStack.length - 1];

        if (top && top.type === 'update' && top.coalesce === 'settings' && top.id === drawing.id) {
            top.after = cloneDrawing(drawing);
            this.redoStack = [];
            this.emit();

            return;
        }

        this.pushAction({ type: 'update', id: drawing.id, before, after: cloneDrawing(drawing), coalesce: 'settings' });
    }

    createDrawing(tool, points, settings, options = {}) {
        const drawing = {
            id: this.nextTempId(),
            tool,
            points: points.map((point) => ({ time: Math.round(point.time), price: Number(point.price) })),
            settings: { ...defaultSettings(tool), ...(settings || {}) },
            timeframe: options.timeframe || null,
            source: options.source === 'ai' ? 'ai' : 'user',
            group_id: options.group_id ?? null,
            label: options.label ?? null,
            created_at: null,
        };

        this.drawings.push(drawing);
        this.selectedId = drawing.id;

        const action = { type: 'create', drawing: cloneDrawing(drawing) };
        this.pushAction(action);

        this.emit();
        this.redraw();
        this.persistCreate(drawing, action);

        return drawing;
    }

    normalizeBatchPoints(tool, rawPoints) {
        if (!Array.isArray(rawPoints) || rawPoints.length === 0) {
            throw new Error(`Drawing ${tool} needs anchor points.`);
        }

        const points = rawPoints.map((point) => {
            const time = Math.round(Number(point?.time));
            const price = Number(point?.price);

            if (!Number.isFinite(time) || !Number.isFinite(price)) {
                throw new Error('Every drawing point needs a numeric time and price.');
            }

            return { time, price };
        });

        const def = toolDef(tool);

        if (def && def.points > 0 && points.length !== def.points) {
            throw new Error(`${def.label} needs exactly ${def.points} anchor point${def.points === 1 ? '' : 's'}.`);
        }

        if (isFreehandTool(tool) && points.length < 2) {
            throw new Error('Pencil needs at least 2 points.');
        }

        return points;
    }

    /**
     * Programmatic batch creation used by AI tool calls and scanners. The whole batch is
     * one local undoable action, persisted through the atomic batch endpoint.
     */
    async createDrawingsBatch(items, options = {}) {
        if (!Array.isArray(items) || items.length === 0) {
            throw new Error('At least one drawing is required.');
        }

        const batch = items.map((item) => {
            if (!item || typeof item !== 'object') {
                throw new Error('Each drawing must be an object.');
            }

            if (!isDrawingTool(item.tool)) {
                throw new Error(`Unknown drawing tool: ${item.tool}`);
            }

            const source = item.source ?? options.source ?? 'user';

            return {
                id: this.nextTempId(),
                tool: item.tool,
                points: this.normalizeBatchPoints(item.tool, item.points),
                settings: {
                    ...defaultSettings(item.tool),
                    ...(item.settings && typeof item.settings === 'object' ? item.settings : {}),
                },
                timeframe: item.timeframe !== undefined ? (item.timeframe || null) : (options.timeframe || null),
                source: source === 'ai' ? 'ai' : 'user',
                group_id: item.group_id ?? options.group_id ?? null,
                label: item.label ?? options.label ?? null,
                created_at: null,
            };
        });

        this.drawings.push(...batch);
        this.selectedId = null;

        const action = { type: 'createBatch', drawings: batch.map(cloneDrawing) };
        this.pushAction(action);
        this.emit();
        this.redraw();

        await this.persistCreateBatch(batch, action);

        return batch.map(cloneDrawing);
    }

    /**
     * Programmatic update used by AI tool calls (points / settings / metadata / timeframe).
     */
    async updateDrawingById(id, patch = {}) {
        let drawing = this.findDrawing(id);

        if (!drawing) {
            throw new Error(`Drawing ${id} not found.`);
        }

        if (drawing.id < 0) {
            const pending = this.pendingCreates.get(drawing.id);

            if (pending) {
                await pending.catch(() => {});
            }

            if (!this.drawings.includes(drawing)) {
                throw new Error(`Drawing ${id} not found.`);
            }
        }

        const before = cloneDrawing(drawing);
        let changed = false;

        if (Object.prototype.hasOwnProperty.call(patch, 'points')) {
            drawing.points = this.normalizeBatchPoints(drawing.tool, patch.points);
            changed = true;
        }

        if (patch.settings && typeof patch.settings === 'object') {
            drawing.settings = { ...(drawing.settings || {}), ...patch.settings };
            changed = true;
        }

        if (Object.prototype.hasOwnProperty.call(patch, 'timeframe')) {
            drawing.timeframe = patch.timeframe || null;
            changed = true;
        }

        if (Object.prototype.hasOwnProperty.call(patch, 'label')) {
            drawing.label = typeof patch.label === 'string' ? patch.label.trim().slice(0, 120) || null : null;
            changed = true;
        }

        if (Object.prototype.hasOwnProperty.call(patch, 'group_id')) {
            drawing.group_id = typeof patch.group_id === 'string' ? patch.group_id.trim().slice(0, 64) || null : null;
            changed = true;
        }

        if (patch.source === 'ai' || patch.source === 'user') {
            drawing.source = patch.source;
            changed = true;
        }

        if (!changed) {
            return cloneDrawing(drawing);
        }

        const after = cloneDrawing(drawing);
        this.pushAction({ type: 'update', id: drawing.id, before, after });
        this.redraw();
        await this.persistUpdate(drawing);

        return cloneDrawing(drawing);
    }

    /**
     * Programmatic batch delete used by AI tool calls. Undo restores the whole batch.
     */
    async deleteDrawings(ids, { record = true } = {}) {
        const wanted = new Set((Array.isArray(ids) ? ids : [ids]).map((value) => Number(value)));
        const targets = this.drawings.filter((drawing) => wanted.has(Number(drawing.id)));

        if (targets.length === 0) {
            return [];
        }

        this.closeTextEditor(true);
        this.settingsPreview = null;

        const snapshots = targets.map(cloneDrawing);

        this.drawings = this.drawings.filter((drawing) => !wanted.has(Number(drawing.id)));

        if (this.selectedId !== null && wanted.has(Number(this.selectedId))) {
            this.selectedId = null;
        }

        if (record) {
            this.pushAction({ type: 'deleteBatch', drawings: snapshots });
        }

        this.redraw();
        this.emit();

        const savedIds = snapshots.map((snapshot) => snapshot.id).filter((id) => id > 0);

        if (savedIds.length > 0) {
            await this.persistDeleteMany(savedIds);
        }

        return snapshots;
    }

    /**
     * Serializable drawing list (latest first by default) for AI context and the drawings manager.
     */
    listDrawings({ latestFirst = true } = {}) {
        const ordered = latestFirst ? [...this.drawings].reverse() : [...this.drawings];

        return ordered.map((drawing, index) => ({
            ...cloneDrawing(drawing),
            index: index + 1,
            selected: drawing.id === this.selectedId,
            visible: this.isVisible(drawing),
        }));
    }

    removeDrawing(drawing, record) {
        const index = this.drawings.indexOf(drawing);

        if (index === -1) {
            return;
        }

        const snapshot = cloneDrawing(drawing);

        this.drawings.splice(index, 1);

        if (this.selectedId === drawing.id) {
            this.selectedId = null;
        }

        if (record) {
            this.pushAction({ type: 'delete', drawing: snapshot });
        }

        this.emit();
        this.redraw();
        this.persistDelete(snapshot.id);
    }

    pushAction(action) {
        this.undoStack.push(action);

        if (this.undoStack.length > MAX_ACTIONS) {
            this.undoStack.shift();
        }

        this.redoStack = [];
        this.emit();
    }

    dropAction(action) {
        this.undoStack = this.undoStack.filter((item) => item !== action);
        this.redoStack = this.redoStack.filter((item) => item !== action);
        this.emit();
    }

    remapId(oldId, newId) {
        if (oldId === newId) {
            return;
        }

        const remap = (action) => {
            if (action.type === 'update' && action.id === oldId) {
                action.id = newId;
            }

            if (action.drawing && action.drawing.id === oldId) {
                action.drawing.id = newId;
            }

            if (Array.isArray(action.drawings)) {
                action.drawings.forEach((snapshot) => {
                    if (snapshot && snapshot.id === oldId) {
                        snapshot.id = newId;
                    }
                });
            }
        };

        this.undoStack.forEach(remap);
        this.redoStack.forEach(remap);

        if (this.selectedId === oldId) {
            this.selectedId = newId;
        }
    }

    async persistCreate(drawing, action = null) {
        const tempId = drawing.id;
        const body = {
            instrument_key: this.instrument,
            tool: drawing.tool,
            points: drawing.points,
            settings: drawing.settings,
            timeframe: drawing.timeframe,
            source: drawing.source || 'user',
            group_id: drawing.group_id ?? null,
            label: drawing.label ?? null,
        };

        const pending = (async () => {
            const payload = await createDrawing(this.host.apiUrl, body);
            const saved = payload.drawing;

            // The drawing may have been deleted locally while the request was in flight.
            if (!this.drawings.includes(drawing)) {
                this.persistDelete(saved.id);

                return;
            }

            drawing.id = saved.id;
            drawing.points = saved.points.map((point) => ({ time: Number(point.time), price: Number(point.price) }));
            drawing.settings = { ...(saved.settings || {}) };
            drawing.timeframe = saved.timeframe || null;
            drawing.source = saved.source === 'ai' ? 'ai' : 'user';
            drawing.group_id = saved.group_id ?? null;
            drawing.label = saved.label ?? null;
            drawing.created_at = saved.created_at ?? drawing.created_at ?? null;

            if (action) {
                action.drawing = cloneDrawing(drawing);
            }

            this.remapId(tempId, saved.id);
            this.emit();
            this.redraw();
        })();

        this.pendingCreates.set(tempId, pending);

        try {
            await pending;
        } catch (error) {
            const index = this.drawings.indexOf(drawing);

            if (index !== -1) {
                this.drawings.splice(index, 1);
            }

            if (this.selectedId === drawing.id) {
                this.selectedId = null;
            }

            if (action) {
                this.dropAction(action);
            }

            this.emit();
            this.redraw();
            this.host.notify?.(`Drawing save nahi hua: ${error.message || 'request failed'}`);
        } finally {
            this.pendingCreates.delete(tempId);
        }
    }

    async persistCreateBatch(batch, action = null) {
        const tempIds = batch.map((drawing) => drawing.id);
        const body = {
            instrument_key: this.instrument,
            drawings: batch.map((drawing) => ({
                tool: drawing.tool,
                points: drawing.points,
                settings: drawing.settings,
                timeframe: drawing.timeframe,
                source: drawing.source || 'user',
                group_id: drawing.group_id ?? null,
                label: drawing.label ?? null,
            })),
        };

        const pending = (async () => {
            let payload;

            try {
                payload = await createDrawingsBatch(this.host.apiUrl, body);
            } catch (error) {
                batch.forEach((drawing) => {
                    const index = this.drawings.indexOf(drawing);

                    if (index !== -1) {
                        this.drawings.splice(index, 1);
                    }
                });

                if (this.selectedId !== null && tempIds.includes(this.selectedId)) {
                    this.selectedId = null;
                }

                if (action) {
                    this.dropAction(action);
                }

                this.emit();
                this.redraw();
                this.host.notify?.(`Drawings save nahi hue: ${error.message || 'request failed'}`);
                throw error;
            }

            const savedList = payload.drawings || [];
            const staleIds = [];

            batch.forEach((drawing, index) => {
                const saved = savedList[index];
                const tempId = tempIds[index];

                if (!saved) {
                    return;
                }

                if (!this.drawings.includes(drawing)) {
                    staleIds.push(saved.id);

                    return;
                }

                drawing.id = saved.id;
                drawing.points = saved.points.map((point) => ({ time: Number(point.time), price: Number(point.price) }));
                drawing.settings = { ...(saved.settings || {}) };
                drawing.timeframe = saved.timeframe || null;
                drawing.source = saved.source === 'ai' ? 'ai' : 'user';
                drawing.group_id = saved.group_id ?? null;
                drawing.label = saved.label ?? null;
                drawing.created_at = saved.created_at ?? drawing.created_at ?? null;

                if (action && Array.isArray(action.drawings)) {
                    action.drawings[index] = cloneDrawing(drawing);
                }

                this.remapId(tempId, saved.id);
            });

            if (staleIds.length > 0) {
                await this.persistDeleteMany(staleIds);
            }

            this.emit();
            this.redraw();
        })();

        batch.forEach((drawing, index) => this.pendingCreates.set(tempIds[index], pending));

        try {
            await pending;
        } finally {
            tempIds.forEach((id) => this.pendingCreates.delete(id));
        }
    }

    async persistDeleteMany(ids) {
        const clean = [...new Set(ids.filter((id) => Number.isInteger(id) && id > 0))];

        if (clean.length === 0) {
            return;
        }

        try {
            if (clean.length === 1) {
                await deleteDrawing(`${this.host.apiUrl}/${clean[0]}`);
            } else {
                await deleteDrawingsBatch(this.host.apiUrl, clean);
            }
        } catch (error) {
            if (error.status !== 404) {
                this.host.notify?.(`Drawing delete nahi hua: ${error.message || 'request failed'}`);
            }
        }
    }

    persistUpdate(drawing) {
        if (drawing.id < 0) {
            const pending = this.pendingCreates.get(drawing.id);

            if (pending) {
                pending.then(() => this.persistUpdate(drawing)).catch(() => {});
            }

            return Promise.resolve();
        }

        const version = (this.updateVersions.get(drawing) || 0) + 1;
        this.updateVersions.set(drawing, version);

        const run = async () => {
            if (!this.drawings.includes(drawing)) {
                return;
            }

            try {
                const payload = await updateDrawing(`${this.host.apiUrl}/${drawing.id}`, {
                    points: drawing.points,
                    settings: drawing.settings,
                    timeframe: drawing.timeframe,
                    source: drawing.source || 'user',
                    group_id: drawing.group_id ?? null,
                    label: drawing.label ?? null,
                });

                const saved = payload.drawing;

                if (!saved || !this.drawings.includes(drawing) || this.updateVersions.get(drawing) !== version) {
                    return;
                }

                drawing.points = saved.points.map((point) => ({ time: Number(point.time), price: Number(point.price) }));
                drawing.settings = { ...(saved.settings || {}) };
                drawing.timeframe = saved.timeframe || null;
                drawing.source = saved.source === 'ai' ? 'ai' : drawing.source || 'user';
                drawing.group_id = saved.group_id ?? null;
                drawing.label = saved.label ?? null;
                drawing.created_at = saved.created_at ?? drawing.created_at ?? null;
                this.redraw();
            } catch (error) {
                if (this.updateVersions.get(drawing) === version) {
                    this.host.notify?.(`Drawing save nahi hua: ${error.message || 'request failed'}`);
                }
            }
        };

        const previous = this.updateQueues.get(drawing) || Promise.resolve();
        const task = previous.catch(() => {}).then(run);
        this.updateQueues.set(drawing, task);

        return task;
    }

    async persistDelete(id) {
        if (id < 0) {
            return;
        }

        try {
            await deleteDrawing(`${this.host.apiUrl}/${id}`);
        } catch (error) {
            // Already gone (404) is fine; anything else is surfaced.
            if (error.status !== 404) {
                this.host.notify?.(`Drawing delete nahi hua: ${error.message || 'request failed'}`);
            }
        }
    }

    // ------------------------------------------------------------------ undo / redo

    async undo() {
        const action = this.undoStack.pop();

        if (!action) {
            return;
        }

        this.settingsPreview = null;
        this.redoStack.push(action);
        this.emit();
        await this.applyAction(action, 'undo');
    }

    async redo() {
        const action = this.redoStack.pop();

        if (!action) {
            return;
        }

        this.settingsPreview = null;
        this.undoStack.push(action);
        this.emit();
        await this.applyAction(action, 'redo');
    }

    async applyAction(action, direction) {
        if (action.type === 'create') {
            if (direction === 'undo') {
                this.removeLocalById(action.drawing.id);

                if (action.drawing.id > 0) {
                    await this.persistDelete(action.drawing.id);
                }
            } else {
                await this.recreate(action, action.drawing);
            }
        } else if (action.type === 'delete') {
            if (direction === 'undo') {
                await this.recreate(action, action.drawing);
            } else {
                const drawing = this.findDrawing(action.drawing.id);

                if (drawing) {
                    this.removeLocalById(drawing.id);
                    await this.persistDelete(drawing.id);
                }
            }
        } else if (action.type === 'createBatch') {
            if (direction === 'undo') {
                const snapshots = action.drawings || [];
                const ids = new Set(snapshots.map((snapshot) => snapshot.id));
                const savedIds = snapshots.map((snapshot) => snapshot.id).filter((id) => id > 0);

                this.drawings = this.drawings.filter((drawing) => !ids.has(drawing.id));

                if (this.selectedId !== null && ids.has(this.selectedId)) {
                    this.selectedId = null;
                }

                this.redraw();
                this.emit();

                if (savedIds.length > 0) {
                    await this.persistDeleteMany(savedIds);
                }
            } else {
                await this.recreateBatch(action);
            }
        } else if (action.type === 'deleteBatch') {
            if (direction === 'undo') {
                await this.recreateBatch(action);
            } else {
                const snapshots = action.drawings || [];
                const ids = new Set(snapshots.map((snapshot) => snapshot.id));
                this.drawings = this.drawings.filter((drawing) => !ids.has(drawing.id));

                if (this.selectedId !== null && ids.has(this.selectedId)) {
                    this.selectedId = null;
                }

                this.redraw();
                this.emit();

                const savedIds = snapshots.map((snapshot) => snapshot.id).filter((id) => id > 0);

                if (savedIds.length > 0) {
                    await this.persistDeleteMany(savedIds);
                }
            }
        } else if (action.type === 'deleteAll') {
            if (direction === 'undo') {
                for (const snapshot of action.drawings) {
                    await this.recreate(null, snapshot);
                }

                this.selectedId = null;
                this.redraw();
                this.emit();
            } else {
                const current = this.drawings.map(cloneDrawing);

                this.closeTextEditor(true);
                this.settingsPreview = null;
                this.drawings = [];
                this.selectedId = null;
                this.redraw();
                this.emit();
                await Promise.all(current.filter((snapshot) => snapshot.id > 0).map((snapshot) => this.persistDelete(snapshot.id)));
            }
        } else if (action.type === 'update') {
            const snapshot = direction === 'undo' ? action.before : action.after;
            const drawing = this.findDrawing(action.id);

            if (!drawing) {
                return;
            }

            drawing.points = snapshot.points.map((point) => ({ ...point }));
            drawing.settings = { ...snapshot.settings };
            drawing.timeframe = snapshot.timeframe;
            drawing.source = snapshot.source === 'ai' ? 'ai' : snapshot.source || 'user';
            drawing.group_id = snapshot.group_id ?? null;
            drawing.label = snapshot.label ?? null;
            drawing.created_at = snapshot.created_at ?? drawing.created_at ?? null;

            if (this.selectedId === drawing.id && !this.isVisible(drawing)) {
                this.selectedId = null;
            }

            this.redraw();
            this.emit();
            this.persistUpdate(drawing);
        }
    }

    removeLocalById(id) {
        const drawing = this.findDrawing(id);

        if (!drawing) {
            return;
        }

        const index = this.drawings.indexOf(drawing);

        if (index !== -1) {
            this.drawings.splice(index, 1);
        }

        if (this.selectedId === id) {
            this.selectedId = null;
        }

        this.redraw();
        this.emit();
    }

    async recreate(action, snapshot) {
        const drawing = {
            id: this.nextTempId(),
            tool: snapshot.tool,
            points: snapshot.points.map((point) => ({ ...point })),
            settings: { ...snapshot.settings },
            timeframe: snapshot.timeframe || null,
            source: snapshot.source === 'ai' ? 'ai' : 'user',
            group_id: snapshot.group_id ?? null,
            label: snapshot.label ?? null,
            created_at: snapshot.created_at ?? null,
        };

        this.drawings.push(drawing);
        this.selectedId = drawing.id;
        this.emit();
        this.redraw();
        await this.persistCreate(drawing, action);
    }

    async recreateBatch(action) {
        const snapshots = Array.isArray(action.drawings) ? action.drawings : [];

        if (snapshots.length === 0) {
            return;
        }

        const batch = snapshots.map((snapshot) => ({
            id: this.nextTempId(),
            tool: snapshot.tool,
            points: snapshot.points.map((point) => ({ ...point })),
            settings: { ...snapshot.settings },
            timeframe: snapshot.timeframe || null,
            source: snapshot.source === 'ai' ? 'ai' : 'user',
            group_id: snapshot.group_id ?? null,
            label: snapshot.label ?? null,
            created_at: snapshot.created_at ?? null,
        }));

        this.drawings.push(...batch);
        this.selectedId = null;
        this.emit();
        this.redraw();
        await this.persistCreateBatch(batch, action);
    }
}

/**
 * lightweight-charts v5 series primitive that paints the live quote scene inside the price pane:
 *  - thin green ASK + red BID dotted lines right across the chart
 *  - one compact two-line card between the two lines: progress ring on the left, candle countdown
 *    on top and live spread below, e.g. "◔ 13:47 / 0.200" stacked. Timeframe bars show time-left,
 *    tick bars show remaining ticks and range bars show remaining price distance; the ring fills
 *    as the candle progresses and the whole card turns amber in the final stretch.
 *
 * Native price lines only carry the two coloured axis price tags (no ASK/BID words). Lines keep
 * their true price position and only fan out to a 5px gap when the spread is narrower than a dot.
 */
import { isDark } from './theme';

const MIN_GAP_PX = 5;
const BID_COLOR = '#f43f5e';
const ASK_COLOR = '#10b981';
const DOT_WIDTH = 1.35;
const DOT_DASH = [0.1, 4.2];
const QUOTE_PILL_HEIGHT = 28;
const PILL_LINE_HEIGHT = 11;
const PILL_PAD_X = 6;
const PILL_PAD_Y = 3;
export const QUOTE_PILL_EDGE = 8;
const PILL_FONT = '700 9.5px "Instrument Sans", ui-sans-serif, system-ui, sans-serif';
const URGENT_SECONDS = 10;
const RING_RADIUS = 5;
const RING_GAP = 5;

export class QuoteLayer {
    constructor(series, sources = {}) {
        this.series = series;
        this.getPrices = sources.prices || (() => null);
        this.getCountdown = sources.countdown || (() => null);
        this.getDigits = sources.digits || (() => 2);
        this.getSettings = sources.settings || (() => ({}));
        this.requestUpdate = null;
        this._measureCtx = null;

        this._renderer = {
            draw: (target) => this.draw(target),
        };
        this._view = {
            zOrder: () => 'top',
            renderer: () => this._renderer,
        };
        this._paneViews = [this._view];
    }

    attached(param) {
        this.requestUpdate = param.requestUpdate;
    }

    detached() {
        this.requestUpdate = null;
    }

    updateAllViews() {
        // Prices are read live on every draw frame.
    }

    paneViews() {
        return this._paneViews;
    }

    redraw() {
        this.requestUpdate?.();
    }

    draw(target) {
        const prices = this.getPrices?.();

        if (!prices) {
            return;
        }

        const askY = this.series.priceToCoordinate(prices.ask);
        const bidY = this.series.priceToCoordinate(prices.bid);
        const askFinite = Number.isFinite(askY);
        const bidFinite = Number.isFinite(bidY);

        if (!askFinite && !bidFinite) {
            return;
        }

        const settings = this.getSettings?.() || {};
        const showAsk = settings.showAsk !== false;
        const showBid = settings.showBid !== false;
        const showTimer = settings.showTimer !== false;
        const showSpread = settings.showSpread !== false;

        target.useMediaCoordinateSpace(({ context: ctx, mediaSize }) => {
            const width = mediaSize.width;
            const height = mediaSize.height;
            const askInside = askFinite && askY >= 0 && askY <= height;
            const bidInside = bidFinite && bidY >= 0 && bidY <= height;

            if (!askInside && !bidInside) {
                return;
            }

            let askLineY = askInside ? askY : null;
            let bidLineY = bidInside ? bidY : null;

            if (askLineY !== null && bidLineY !== null && Math.abs(askLineY - bidLineY) < MIN_GAP_PX) {
                const mid = (askLineY + bidLineY) / 2;
                const askAbove = askLineY <= bidLineY ? -1 : 1;

                askLineY = mid + askAbove * (MIN_GAP_PX / 2);
                bidLineY = mid - askAbove * (MIN_GAP_PX / 2);
            }

            if (showAsk && askLineY !== null) {
                this.dottedLine(ctx, width, askLineY, ASK_COLOR);
            }

            if (showBid && bidLineY !== null) {
                this.dottedLine(ctx, width, bidLineY, BID_COLOR);
            }

            if (!showTimer && !showSpread) {
                return;
            }

            const visibleYs = [];

            if (showAsk && askLineY !== null) {
                visibleYs.push(askLineY);
            }

            if (showBid && bidLineY !== null) {
                visibleYs.push(bidLineY);
            }

            let centerY;

            if (visibleYs.length > 0) {
                centerY = visibleYs.reduce((sum, value) => sum + value, 0) / visibleYs.length;
            } else if (askLineY !== null && bidLineY !== null) {
                centerY = (askLineY + bidLineY) / 2;
            } else {
                centerY = askLineY ?? bidLineY;
            }

            this.drawQuotePill(ctx, width, height, centerY, prices, isDark(), { showTimer, showSpread });
        });
    }

    dottedLine(ctx, width, y, color) {
        const drawY = Math.round(y) + 0.5;

        ctx.save();
        ctx.strokeStyle = color;
        ctx.lineWidth = DOT_WIDTH;
        ctx.lineCap = 'round';
        ctx.setLineDash(DOT_DASH);
        ctx.beginPath();
        ctx.moveTo(0, drawY);
        ctx.lineTo(width, drawY);
        ctx.stroke();
        ctx.restore();
    }

    spreadText(prices) {
        const digits = Math.max(0, Math.min(8, Number(this.getDigits?.() ?? 2)));
        const spread = Math.max(0, Number(prices.ask) - Number(prices.bid));

        return spread.toFixed(digits);
    }

    countdownText(seconds) {
        const total = Math.max(0, Math.ceil(seconds));
        const hours = Math.floor(total / 3600);
        const minutes = Math.floor((total % 3600) / 60);
        const secs = total % 60;
        const pad = (value) => String(value).padStart(2, '0');

        return hours > 0 ? `${hours}:${pad(minutes)}:${pad(secs)}` : `${pad(minutes)}:${pad(secs)}`;
    }

    countdownMode(countdown) {
        return countdown?.mode === 'ticks' || countdown?.mode === 'range' ? countdown.mode : 'time';
    }

    countdownActive(countdown) {
        if (!countdown) {
            return false;
        }

        const mode = this.countdownMode(countdown);

        if (mode === 'time') {
            return Number.isFinite(Number(countdown.seconds));
        }

        return Number.isFinite(Number(countdown.remaining)) && Number.isFinite(Number(countdown.total));
    }

    countdownLabel(countdown) {
        if (!this.countdownActive(countdown)) {
            return '';
        }

        const mode = this.countdownMode(countdown);

        if (mode === 'ticks') {
            const remaining = Math.max(0, Math.ceil(Number(countdown.remaining) || 0));

            return `${remaining} ${remaining === 1 ? 'tick' : 'ticks'}`;
        }

        if (mode === 'range') {
            const digits = Math.max(0, Math.min(8, Number(countdown.digits ?? this.getDigits?.() ?? 2)));
            const remaining = Math.max(0, Number(countdown.remaining) || 0);

            return `${remaining.toFixed(digits)} left`;
        }

        return this.countdownText(Math.max(0, Number(countdown.seconds) || 0));
    }

    countdownProgress(countdown) {
        if (!this.countdownActive(countdown)) {
            return 0;
        }

        const total = Math.max(0, Number(countdown.total) || 0);

        if (total <= 0) {
            return 0;
        }

        const mode = this.countdownMode(countdown);
        const remaining = mode === 'time'
            ? Math.max(0, Number(countdown.seconds) || 0)
            : Math.max(0, Number(countdown.remaining) || 0);

        return Math.min(1, Math.max(0, 1 - remaining / total));
    }

    countdownUrgent(countdown) {
        if (!this.countdownActive(countdown)) {
            return false;
        }

        const mode = this.countdownMode(countdown);
        const total = Math.max(0, Number(countdown.total) || 0);

        if (mode === 'time') {
            return Number(countdown.seconds) <= URGENT_SECONDS;
        }

        if (mode === 'ticks') {
            return Number(countdown.remaining) <= Math.max(1, Math.round(total * 0.1));
        }

        return Number(countdown.remaining) <= total * 0.1 + 1e-9;
    }

    /**
     * Width (CSS px) the two-line quote card occupies right now — mirrors drawQuotePill()'s math so
     * the workspace can reserve enough right-hand whitespace for it when focusing/jumping to the
     * latest candle. Returns 0 when there is no quote pill (e.g. custom datasets).
     */
    pillWidth() {
        const prices = this.getPrices?.();

        if (!prices) {
            return 0;
        }

        const settings = this.getSettings?.() || {};
        const showTimer = settings.showTimer !== false;
        const showSpread = settings.showSpread !== false;

        if (!showTimer && !showSpread) {
            return 0;
        }

        if (!this._measureCtx) {
            this._measureCtx = document.createElement('canvas').getContext('2d');
        }

        const ctx = this._measureCtx;

        if (!ctx) {
            return 0;
        }

        ctx.font = PILL_FONT;

        const countdown = this.getCountdown?.();
        const hasCountdown = showTimer && this.countdownActive(countdown);
        const hasSpread = showSpread;

        if (!hasCountdown && !hasSpread) {
            return 0;
        }

        const timerText = hasCountdown ? this.countdownLabel(countdown) : '';
        const spreadText = hasSpread ? this.spreadText(prices) : '';
        const timerWidth = hasCountdown ? ctx.measureText(timerText).width : 0;
        const spreadWidth = hasSpread ? ctx.measureText(spreadText).width : 0;
        const columnWidth = Math.max(timerWidth, spreadWidth);
        const iconSize = hasCountdown ? RING_RADIUS * 2 : 0;
        const iconGap = hasCountdown ? RING_GAP : 0;

        return Math.ceil(PILL_PAD_X * 2 + iconSize + iconGap + columnWidth);
    }

    pillTheme(dark, urgent) {
        if (urgent) {
            return dark
                ? { bg: 'rgba(67, 20, 7, 0.94)', border: '#c2410c', text: '#fdba74', timer: '#fdba74', ring: '#fb923c', ringTrack: 'rgba(251, 146, 60, 0.28)' }
                : { bg: '#fff7ed', border: '#fdba74', text: '#9a3412', timer: '#c2410c', ring: '#ea580c', ringTrack: '#fed7aa' };
        }

        return dark
            ? { bg: 'rgba(15, 23, 42, 0.94)', border: '#334155', text: '#cbd5e1', timer: '#6ee7b7', ring: '#34d399', ringTrack: 'rgba(52, 211, 153, 0.25)' }
            : { bg: 'rgba(255, 255, 255, 0.95)', border: '#e2e8f0', text: '#475569', timer: '#047857', ring: '#059669', ringTrack: '#d1fae5' };
    }

    /**
     * One compact, right-aligned two-line card riding between the ASK/BID lines:
     *
     *   ◔  13:47      <- progress ring on the left, vertically centred
     *      0.200      <- time-left on top, live spread below
     *
     * Stacking the two short values halves the horizontal footprint (~52px instead of ~90px).
     * Ring fills as the candle progresses; the whole card turns amber in the last 10 seconds.
     */
    drawQuotePill(ctx, paneWidth, paneHeight, centerY, prices, dark, settings = {}) {
        const showTimer = settings.showTimer !== false;
        const showSpread = settings.showSpread !== false;

        if (!showTimer && !showSpread) {
            return;
        }

        const countdown = this.getCountdown?.();
        const hasCountdown = showTimer && this.countdownActive(countdown);
        const hasSpread = showSpread;

        if (!hasCountdown && !hasSpread) {
            return;
        }

        const urgent = hasCountdown && this.countdownUrgent(countdown);
        const theme = this.pillTheme(dark, urgent);
        const timerText = hasCountdown ? this.countdownLabel(countdown) : '';
        const spreadText = hasSpread ? this.spreadText(prices) : '';
        const twoLines = hasCountdown && hasSpread;
        const height = twoLines ? QUOTE_PILL_HEIGHT : QUOTE_PILL_HEIGHT - PILL_LINE_HEIGHT;

        ctx.save();
        ctx.font = PILL_FONT;

        const iconSize = hasCountdown ? RING_RADIUS * 2 : 0;
        const iconGap = hasCountdown ? RING_GAP : 0;
        const timerWidth = hasCountdown ? ctx.measureText(timerText).width : 0;
        const spreadWidth = hasSpread ? ctx.measureText(spreadText).width : 0;
        const columnWidth = Math.max(timerWidth, spreadWidth);
        const width = Math.ceil(PILL_PAD_X * 2 + iconSize + iconGap + columnWidth);
        const x = Math.max(4, Math.round(paneWidth - width - QUOTE_PILL_EDGE));
        const y = Math.max(3, Math.min(Math.round(centerY - height / 2), Math.round(paneHeight - height - 3)));
        const midY = y + height / 2;
        const textX = x + PILL_PAD_X + iconSize + iconGap;

        this.roundRect(ctx, x, y, width, height, 6);
        ctx.fillStyle = theme.bg;
        ctx.fill();
        ctx.lineWidth = 1;
        ctx.strokeStyle = theme.border;
        ctx.stroke();

        ctx.textBaseline = 'middle';
        ctx.textAlign = 'left';

        if (hasCountdown) {
            this.progressRing(ctx, x + PILL_PAD_X + RING_RADIUS, midY, this.countdownProgress(countdown), theme);
        }

        if (twoLines) {
            ctx.fillStyle = theme.timer;
            ctx.fillText(timerText, textX, y + PILL_PAD_Y + PILL_LINE_HEIGHT / 2 + 0.5);

            ctx.fillStyle = theme.text;
            ctx.fillText(spreadText, textX, y + PILL_PAD_Y + PILL_LINE_HEIGHT * 1.5 + 0.5);
        } else if (hasCountdown) {
            ctx.fillStyle = theme.timer;
            ctx.fillText(timerText, textX, midY + 0.5);
        } else {
            ctx.fillStyle = theme.text;
            ctx.fillText(spreadText, textX, midY + 0.5);
        }

        ctx.restore();
    }

    progressRing(ctx, cx, cy, progress, theme) {
        const radius = RING_RADIUS - 0.7;

        ctx.save();
        ctx.lineCap = 'round';
        ctx.lineWidth = 1.4;
        ctx.strokeStyle = theme.ringTrack;
        ctx.beginPath();
        ctx.arc(cx, cy, radius, 0, Math.PI * 2);
        ctx.stroke();

        if (progress > 0.002) {
            ctx.strokeStyle = theme.ring;
            ctx.beginPath();
            ctx.arc(cx, cy, radius, -Math.PI / 2, -Math.PI / 2 + Math.PI * 2 * progress);
            ctx.stroke();
        }

        ctx.restore();
    }

    roundRect(ctx, x, y, width, height, radius) {
        ctx.beginPath();

        if (typeof ctx.roundRect === 'function') {
            ctx.roundRect(x, y, width, height, radius);

            return;
        }

        ctx.moveTo(x + radius, y);
        ctx.arcTo(x + width, y, x + width, y + height, radius);
        ctx.arcTo(x + width, y + height, x, y + height, radius);
        ctx.arcTo(x, y + height, x, y, radius);
        ctx.arcTo(x, y, x + width, y, radius);
        ctx.closePath();
    }
}

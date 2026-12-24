/**
 * lightweight-charts v5 series primitive that paints the live quote scene inside the price pane:
 *  - thin green ASK + red BID dotted lines right across the chart
 *  - the live spread pill ("Spread 0.200 · 200 pts") sitting between the two lines
 *  - the candle-close countdown pill ("Closes in 03:21") attached above the pair, so it moves
 *    up/down together with the live price
 *
 * Native price lines only carry the coloured axis price tags (no ASK/BID words). Lines keep
 * their true price position and only fan out to a 5px gap when the spread is narrower than a dot.
 */
import { isDark } from './theme';

const MIN_GAP_PX = 5;
const BID_COLOR = '#f43f5e';
const ASK_COLOR = '#10b981';
const DOT_WIDTH = 1.35;
const DOT_DASH = [0.1, 4.2];
const SPREAD_PILL_HEIGHT = 15;
const COUNTDOWN_PILL_HEIGHT = 17;
const PILL_PAD_X = 6;
const PILL_GAP = 3;
const PILL_EDGE = 8;
const PILL_FONT = '700 9.5px "Instrument Sans", ui-sans-serif, system-ui, sans-serif';
const URGENT_SECONDS = 10;

export class QuoteLayer {
    constructor(series, sources = {}) {
        this.series = series;
        this.getPrices = sources.prices || (() => null);
        this.getCountdown = sources.countdown || (() => null);
        this.getDigits = sources.digits || (() => 2);
        this.requestUpdate = null;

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

        if (!Number.isFinite(askY) || !Number.isFinite(bidY)) {
            return;
        }

        target.useMediaCoordinateSpace(({ context: ctx, mediaSize }) => {
            const width = mediaSize.width;
            const height = mediaSize.height;

            if (askY < 0 || bidY < 0 || askY > height || bidY > height) {
                return;
            }

            let askLineY = askY;
            let bidLineY = bidY;

            if (Math.abs(askLineY - bidLineY) < MIN_GAP_PX) {
                const mid = (askLineY + bidLineY) / 2;
                const askAbove = askLineY <= bidLineY ? -1 : 1;

                askLineY = mid + askAbove * (MIN_GAP_PX / 2);
                bidLineY = mid - askAbove * (MIN_GAP_PX / 2);
            }

            const dark = isDark();

            this.dottedLine(ctx, width, askLineY, ASK_COLOR);
            this.dottedLine(ctx, width, bidLineY, BID_COLOR);

            // Spread pill sits right between the two lines (moves with them as price moves).
            const spreadRect = this.drawPill(ctx, width, height, this.spreadText(prices), (askLineY + bidLineY) / 2, this.neutralTheme(dark), SPREAD_PILL_HEIGHT, false);

            // Countdown pill rides directly above the pair (below when there is no room on top).
            const countdown = this.getCountdown?.();

            if (countdown && Number.isFinite(Number(countdown.seconds))) {
                const seconds = Math.max(0, Number(countdown.seconds));
                const urgent = seconds <= URGENT_SECONDS;
                const cdHeight = COUNTDOWN_PILL_HEIGHT;
                let centerY = spreadRect.top - PILL_GAP - cdHeight / 2;

                if (centerY - cdHeight / 2 < 3) {
                    centerY = spreadRect.bottom + PILL_GAP + cdHeight / 2;
                }

                this.drawPill(ctx, width, height, this.countdownText(seconds), centerY, this.countdownTheme(dark, urgent), cdHeight, true);
            }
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

        return `Spread ${spread.toFixed(digits)} · ${Math.round(spread * Math.pow(10, digits))} pts`;
    }

    countdownText(seconds) {
        if (seconds <= 0) {
            return 'Closing…';
        }

        const total = Math.ceil(seconds);
        const hours = Math.floor(total / 3600);
        const minutes = Math.floor((total % 3600) / 60);
        const secs = total % 60;
        const pad = (value) => String(value).padStart(2, '0');
        const text = hours > 0 ? `${hours}:${pad(minutes)}:${pad(secs)}` : `${pad(minutes)}:${pad(secs)}`;

        return `Closes in ${text}`;
    }

    neutralTheme(dark) {
        return dark
            ? { bg: 'rgba(15, 23, 42, 0.94)', border: '#334155', text: '#cbd5e1', icon: '#cbd5e1' }
            : { bg: 'rgba(255, 255, 255, 0.95)', border: '#e2e8f0', text: '#475569', icon: '#475569' };
    }

    countdownTheme(dark, urgent) {
        if (urgent) {
            return dark
                ? { bg: 'rgba(67, 20, 7, 0.94)', border: '#c2410c', text: '#fdba74', icon: '#fb923c' }
                : { bg: '#fff7ed', border: '#fdba74', text: '#c2410c', icon: '#ea580c' };
        }

        return dark
            ? { bg: 'rgba(15, 23, 42, 0.94)', border: '#334155', text: '#e2e8f0', icon: '#34d399' }
            : { bg: 'rgba(255, 255, 255, 0.95)', border: '#e2e8f0', text: '#334155', icon: '#059669' };
    }

    /**
     * Right-aligned pill inside the pane. Returns its final vertical bounds so callers can stack pills.
     */
    drawPill(ctx, paneWidth, paneHeight, text, centerY, theme, height, clock) {
        ctx.save();
        ctx.font = PILL_FONT;

        const textWidth = ctx.measureText(text).width;
        const iconWidth = clock ? 10 : 0;
        const width = Math.ceil(textWidth + PILL_PAD_X * 2 + iconWidth);
        const x = Math.max(4, Math.round(paneWidth - width - PILL_EDGE));
        let y = Math.round(centerY - height / 2);

        y = Math.max(3, Math.min(y, Math.round(paneHeight - height - 3)));

        this.roundRect(ctx, x, y, width, height, 5);
        ctx.fillStyle = theme.bg;
        ctx.fill();
        ctx.lineWidth = 1;
        ctx.strokeStyle = theme.border;
        ctx.stroke();

        let textX = x + PILL_PAD_X;

        if (clock) {
            const cx = textX + 3.6;
            const cy = y + height / 2;

            ctx.strokeStyle = theme.icon;
            ctx.lineWidth = 1.1;
            ctx.lineCap = 'round';
            ctx.beginPath();
            ctx.arc(cx, cy, 3.5, 0, Math.PI * 2);
            ctx.stroke();
            ctx.beginPath();
            ctx.moveTo(cx, cy - 2);
            ctx.lineTo(cx, cy);
            ctx.lineTo(cx + 1.5, cy + 0.9);
            ctx.stroke();

            textX += iconWidth;
        }

        ctx.fillStyle = theme.text;
        ctx.textBaseline = 'middle';
        ctx.textAlign = 'left';
        ctx.fillText(text, textX, y + height / 2 + 0.5);
        ctx.restore();

        return { top: y, bottom: y + height };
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

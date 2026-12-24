/**
 * lightweight-charts v5 series primitive that paints the live BID / ASK dotted lines across the pane.
 * Native price lines only carry the coloured axis tags (lineVisible: false) — this layer owns the
 * pixels so both lines stay readable as red / green even when the spread is a fraction of a pixel
 * wide: each line keeps its true price position and they only fan out slightly around the midpoint
 * when they would otherwise overlap.
 */
const MIN_GAP_PX = 5;
const BID_COLOR = '#f43f5e';
const ASK_COLOR = '#10b981';

export class QuoteLayer {
    constructor(series, getPrices) {
        this.series = series;
        this.getPrices = getPrices;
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

        target.useMediaCoordinateSpace(({ context, mediaSize }) => {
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

            this.dottedLine(context, mediaSize.width, askLineY, ASK_COLOR);
            this.dottedLine(context, mediaSize.width, bidLineY, BID_COLOR);
        });
    }

    dottedLine(ctx, width, y, color) {
        const drawY = Math.round(y) + 0.5;

        ctx.save();
        ctx.strokeStyle = color;
        ctx.lineWidth = 2;
        ctx.lineCap = 'round';
        ctx.setLineDash([0.5, 4.5]);
        ctx.beginPath();
        ctx.moveTo(0, drawY);
        ctx.lineTo(width, drawY);
        ctx.stroke();
        ctx.restore();
    }
}

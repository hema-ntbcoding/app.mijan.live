/**
 * TimePriceMapper — bridges lightweight-charts pixels and persisted drawing data coords.
 *
 * Drawings are stored as { time: unix seconds, price } anchors (never bar indexes / pixels).
 * Pixel x is derived from a fractional logical index: exact bar times hit their integer index,
 * timestamps in between (e.g. a 15m anchor viewed on a 1h chart) interpolate linearly between
 * the neighbouring bars, and future times extrapolate with the latest bar step.
 */
export class TimePriceMapper {
    /**
     * @param {{ chart: object, series: object, getCandles: () => Array, getFallbackStep: () => number }} host
     */
    constructor(host) {
        this.chart = host.chart;
        this.series = host.series;
        this.getCandles = host.getCandles;
        this.getFallbackStep = host.getFallbackStep || (() => 60);
        this.transformKey = null;
        this.transformCache = null;
    }

    get candles() {
        return this.getCandles() || [];
    }

    fallbackStep() {
        const step = Number(this.getFallbackStep());

        return Number.isFinite(step) && step > 0 ? step : 60;
    }

    /**
     * Exact affine logical-index -> pixel transform calibrated with the chart's own
     * `logicalToCoordinate()` (it only accepts integer logicals, while our fractional
     * indexes need continuous coordinates). Cached per visible range until pan/zoom.
     */
    transform() {
        const timeScale = this.chart.timeScale();
        const range = timeScale.getVisibleLogicalRange();
        const width = timeScale.width();

        if (!range || !Number.isFinite(range.from) || !Number.isFinite(range.to) || range.to <= range.from || !width) {
            return null;
        }

        const key = `${range.from}|${range.to}|${width}`;

        if (this.transformKey === key) {
            return this.transformCache;
        }

        const l0 = Math.floor(range.from);
        const l1 = l0 + 64;
        const xa = timeScale.logicalToCoordinate(l0);
        const xb = timeScale.logicalToCoordinate(l1);

        if (xa === null || xa === undefined || xb === null || xb === undefined || !Number.isFinite(xa) || !Number.isFinite(xb) || xb === xa) {
            return null;
        }

        this.transformKey = key;
        this.transformCache = { l0, xa, scale: (xb - xa) / (l1 - l0) };

        return this.transformCache;
    }

    logicalToX(logical) {
        if (logical === null || logical === undefined || !Number.isFinite(logical)) {
            return null;
        }

        const t = this.transform();

        return t ? t.xa + (logical - t.l0) * t.scale : null;
    }

    xToLogical(x) {
        if (x === null || x === undefined || !Number.isFinite(x)) {
            return null;
        }

        const t = this.transform();

        return t ? t.l0 + (x - t.xa) / t.scale : null;
    }

    timeToLogical(time) {
        const candles = this.candles;
        const count = candles.length;

        if (count === 0) {
            return null;
        }

        if (count === 1) {
            return (time - candles[0].time) / this.fallbackStep();
        }

        if (time <= candles[0].time) {
            const span = candles[1].time - candles[0].time;

            return span > 0 ? (time - candles[0].time) / span : 0;
        }

        const lastIndex = count - 1;
        const last = candles[lastIndex];

        if (time >= last.time) {
            const step = this.averageStep();

            return lastIndex + (time - last.time) / step;
        }

        let low = 0;
        let high = lastIndex;

        while (high - low > 1) {
            const mid = (low + high) >> 1;

            if (candles[mid].time <= time) {
                low = mid;
            } else {
                high = mid;
            }
        }

        if (candles[low].time === time) {
            return low;
        }

        const span = candles[high].time - candles[low].time;

        return span > 0 ? low + (time - candles[low].time) / span : low;
    }

    logicalToTime(logical) {
        const candles = this.candles;
        const count = candles.length;

        if (count === 0) {
            return null;
        }

        if (count === 1) {
            return candles[0].time + logical * this.fallbackStep();
        }

        const lastIndex = count - 1;

        if (logical <= 0) {
            const span = candles[1].time - candles[0].time;

            return candles[0].time + logical * (span > 0 ? span : this.fallbackStep());
        }

        if (logical >= lastIndex) {
            return candles[lastIndex].time + (logical - lastIndex) * this.averageStep();
        }

        const index = Math.floor(logical);
        const fraction = logical - index;

        return candles[index].time + fraction * (candles[index + 1].time - candles[index].time);
    }

    /**
     * Step between the last two bars (reflects the active timeframe), falling back to the TF size.
     */
    averageStep() {
        const candles = this.candles;
        const count = candles.length;

        if (count >= 2) {
            const step = candles[count - 1].time - candles[count - 2].time;

            if (step > 0) {
                return step;
            }
        }

        return this.fallbackStep();
    }

    timeToX(time) {
        const logical = this.timeToLogical(time);

        return logical === null ? null : this.logicalToX(logical);
    }

    xToTime(x) {
        const logical = this.xToLogical(x);

        return logical === null ? null : this.logicalToTime(logical);
    }

    priceToY(price) {
        const y = this.series.priceToCoordinate(price);

        return y === null || y === undefined || !Number.isFinite(y) ? null : y;
    }

    yToPrice(y) {
        const price = this.series.coordinateToPrice(y);

        return price === null || price === undefined || !Number.isFinite(price) ? null : Number(price);
    }
}

/**
 * Project data anchors to pane pixels; returns null when any anchor cannot be mapped.
 */
export function projectPoints(points, mapper) {
    const projected = [];

    for (const point of points) {
        const x = mapper.timeToX(point.time);
        const y = mapper.priceToY(point.price);

        if (x === null || y === null) {
            return null;
        }

        projected.push({ x, y, time: point.time, price: point.price });
    }

    return projected;
}

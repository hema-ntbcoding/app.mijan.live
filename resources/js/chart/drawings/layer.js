/**
 * lightweight-charts v5 series primitive that paints the whole drawing scene inside the
 * price pane. The chart library owns the canvas + repaint loop (pan / zoom / resize),
 * this layer only asks the engine what to paint at the current pixel frame.
 */
export class DrawingLayer {
    constructor(engine) {
        this.engine = engine;
        this.requestUpdate = null;

        this._renderer = {
            draw: (target) => this.engine.paintTarget(target),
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
        // The renderer reads live engine state on every frame.
    }

    paneViews() {
        return this._paneViews;
    }

    hitTest(x, y) {
        return this.engine.hitTestPrimitive(x, y);
    }

    redraw() {
        this.requestUpdate?.();
    }
}

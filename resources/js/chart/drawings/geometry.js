/**
 * Pure 2D helpers for drawing hit testing (pane pixel space).
 */
export function distance(ax, ay, bx, by) {
    return Math.hypot(ax - bx, ay - by);
}

export function distanceToSegment(px, py, x1, y1, x2, y2) {
    const dx = x2 - x1;
    const dy = y2 - y1;
    const lengthSq = dx * dx + dy * dy;

    if (lengthSq === 0) {
        return distance(px, py, x1, y1);
    }

    const t = Math.min(1, Math.max(0, ((px - x1) * dx + (py - y1) * dy) / lengthSq));

    return distance(px, py, x1 + t * dx, y1 + t * dy);
}

export function pointInRect(px, py, x1, y1, x2, y2, pad = 0) {
    return (
        px >= Math.min(x1, x2) - pad &&
        px <= Math.max(x1, x2) + pad &&
        py >= Math.min(y1, y2) - pad &&
        py <= Math.max(y1, y2) + pad
    );
}

export function pointInEllipse(px, py, x1, y1, x2, y2, pad = 0) {
    const cx = (x1 + x2) / 2;
    const cy = (y1 + y2) / 2;
    const rx = Math.abs(x2 - x1) / 2 + pad;
    const ry = Math.abs(y2 - y1) / 2 + pad;

    if (rx <= 0 || ry <= 0) {
        return distance(px, py, cx, cy) <= pad;
    }

    const nx = (px - cx) / rx;
    const ny = (py - cy) / ry;

    return nx * nx + ny * ny <= 1;
}

export function pointInRectBox(px, py, box, pad = 0) {
    return px >= box.x - pad && px <= box.x + box.w + pad && py >= box.y - pad && py <= box.y + box.h + pad;
}

export function pointToPolyline(px, py, points, tolerance) {
    if (points.length === 0) {
        return false;
    }

    if (points.length === 1) {
        return distance(px, py, points[0].x, points[0].y) <= tolerance;
    }

    for (let i = 0; i < points.length - 1; i++) {
        if (distanceToSegment(px, py, points[i].x, points[i].y, points[i + 1].x, points[i + 1].y) <= tolerance) {
            return true;
        }
    }

    return false;
}

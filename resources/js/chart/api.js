/**
 * Chart data API client (session-authenticated XHR against /chart/data/*).
 */
export async function fetchCandles(dataUrl, { instrument, timeframe, limit = 300, before = null, after = null }, signal) {
    const params = new URLSearchParams({
        instrument,
        timeframe,
        limit: String(limit),
    });

    if (before !== null && before !== undefined) {
        params.set('before', String(before));
    }

    if (after !== null && after !== undefined) {
        params.set('after', String(after));
    }

    const response = await fetch(`${dataUrl}?${params.toString()}`, {
        headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        credentials: 'same-origin',
        signal,
    });

    let payload = null;

    try {
        payload = await response.json();
    } catch (error) {
        payload = null;
    }

    if (!response.ok) {
        let message = `Request failed (${response.status})`;

        if (payload && payload.errors) {
            message = Object.values(payload.errors).flat().join(' ');
        } else if (payload && payload.message) {
            message = payload.message;
        }

        throw new Error(message);
    }

    return payload;
}

function csrfHeaders(method) {
    const headers = { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' };

    if (method === 'GET') {
        return headers;
    }

    headers['Content-Type'] = 'application/json';

    const meta = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');

    if (meta) {
        headers['X-CSRF-TOKEN'] = meta;

        return headers;
    }

    // Panel layouts don't render a csrf meta — Laravel's encrypted XSRF-TOKEN cookie works as a header.
    const cookie = document.cookie.split('; ').find((row) => row.startsWith('XSRF-TOKEN='));

    if (cookie) {
        headers['X-XSRF-TOKEN'] = decodeURIComponent(cookie.slice('XSRF-TOKEN='.length));
    }

    return headers;
}

async function requestJson(url, { method = 'GET', body = null, signal } = {}) {
    const response = await fetch(url, {
        method,
        headers: csrfHeaders(method),
        credentials: 'same-origin',
        body: body === null ? undefined : JSON.stringify(body),
        signal,
    });

    let payload = null;

    try {
        payload = await response.json();
    } catch (error) {
        payload = null;
    }

    if (!response.ok) {
        let message = `Request failed (${response.status})`;

        if (payload && payload.errors) {
            message = Object.values(payload.errors).flat().join(' ');
        } else if (payload && payload.message) {
            message = payload.message;
        }

        const failure = new Error(message);
        failure.status = response.status;

        throw failure;
    }

    return payload;
}

/**
 * Personal chart drawings (data-coordinate anchored, per user + instrument).
 */
export function fetchDrawings(drawingsUrl, instrument) {
    const params = new URLSearchParams({ instrument });

    return requestJson(`${drawingsUrl}?${params.toString()}`);
}

export function createDrawing(drawingsUrl, payload) {
    return requestJson(drawingsUrl, { method: 'POST', body: payload });
}

export function updateDrawing(url, payload) {
    return requestJson(url, { method: 'PUT', body: payload });
}

export function deleteDrawing(url) {
    return requestJson(url, { method: 'DELETE' });
}

export function createDrawingsBatch(drawingsUrl, payload) {
    return requestJson(`${drawingsUrl}/batch`, { method: 'POST', body: payload });
}

export function deleteDrawingsBatch(drawingsUrl, ids) {
    return requestJson(`${drawingsUrl}/batch`, { method: 'DELETE', body: { ids } });
}

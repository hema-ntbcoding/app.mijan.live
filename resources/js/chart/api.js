/**
 * Chart data API client (session-authenticated XHR against /chart/data/*).
 */
export async function fetchCandles(dataUrl, { instrument, timeframe, limit = 300, before = null, after = null, candleType = 'time', candleSize = null }, signal) {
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

    if (candleType && candleType !== 'time') {
        params.set('candle_type', candleType);

        if (candleSize !== null && candleSize !== undefined && candleSize !== '') {
            params.set('candle_size', String(candleSize));
        }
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

        const error = new Error(message);
        error.status = response.status;

        throw error;
    }

    return payload;
}

export async function fetchReplay(url, { instrument, timeframe, limit = 300, asOf, asOfMs = null, before = null, beforeMs = null, candleType = 'time', candleSize = null }, signal) {
    const params = new URLSearchParams({
        instrument,
        timeframe,
        limit: String(limit),
        as_of: String(asOf),
    });

    if (before !== null && before !== undefined) {
        params.set('before', String(before));
    }

    if (asOfMs !== null && asOfMs !== undefined) {
        params.set('as_of_ms', String(asOfMs));
    }

    if (beforeMs !== null && beforeMs !== undefined) {
        params.set('before_ms', String(beforeMs));
    }

    if (candleType && candleType !== 'time') {
        params.set('candle_type', candleType);

        if (candleSize !== null && candleSize !== undefined && candleSize !== '') {
            params.set('candle_size', String(candleSize));
        }
    }

    const response = await fetch(`${url}?${params.toString()}`, {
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

export function fetchReplayBounds(url, instrument, { timeframe = null, candleType = 'time', candleSize = null } = {}) {
    const params = new URLSearchParams({ instrument });

    if (timeframe) {
        params.set('timeframe', String(timeframe));
    }

    if (candleType && candleType !== 'time') {
        params.set('candle_type', candleType);

        if (candleSize !== null && candleSize !== undefined && candleSize !== '') {
            params.set('candle_size', String(candleSize));
        }
    }

    return requestJson(`${url}?${params.toString()}`);
}

export function fetchReplayAvailability(url, instrument, at, { atMs = null, timeframe = null, candleType = 'time', candleSize = null } = {}) {
    const params = new URLSearchParams({ instrument, at: String(at) });

    if (atMs !== null && atMs !== undefined) {
        params.set('at_ms', String(atMs));
    }

    if (timeframe) {
        params.set('timeframe', String(timeframe));
    }

    if (candleType && candleType !== 'time') {
        params.set('candle_type', candleType);

        if (candleSize !== null && candleSize !== undefined && candleSize !== '') {
            params.set('candle_size', String(candleSize));
        }
    }

    return requestJson(`${url}?${params.toString()}`);
}

export function csrfHeaders(method) {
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
 * POST a JSON payload and consume a Server-Sent Events response (Mijan AI chat).
 * Calls onEvent(eventName, data) for every parsed SSE block.
 */
export async function streamChat(url, payload, { signal, onEvent } = {}) {
    const response = await fetch(url, {
        method: 'POST',
        headers: { ...csrfHeaders('POST'), Accept: 'text/event-stream, application/json' },
        credentials: 'same-origin',
        body: JSON.stringify(payload),
        signal,
    });

    if (!response.ok) {
        let message = `Request failed (${response.status})`;
        let errorPayload = null;

        try {
            errorPayload = await response.json();
        } catch (error) {
            errorPayload = null;
        }

        if (errorPayload && errorPayload.errors) {
            message = Object.values(errorPayload.errors).flat().join(' ');
        } else if (errorPayload && errorPayload.message) {
            message = errorPayload.message;
        }

        if (response.status === 401) {
            message = 'Session expire ho gaya. Page refresh karke dobara login karo.';
        } else if (response.status === 419) {
            message = 'Page session expire ho gaya. Page refresh karke dobara try karo.';
        }

        const failure = new Error(message);
        failure.status = response.status;

        throw failure;
    }

    if (!response.body) {
        throw new Error('Streaming is not supported by this browser.');
    }

    const reader = response.body.getReader();
    const decoder = new TextDecoder('utf-8');
    let buffer = '';

    const parseBlock = (block) => {
        let event = 'message';
        const dataLines = [];

        for (const rawLine of String(block).split(/\r?\n/)) {
            if (rawLine.startsWith('event:')) {
                event = rawLine.slice(6).trim();
            } else if (rawLine.startsWith('data:')) {
                dataLines.push(rawLine.slice(5).trim());
            }
        }

        if (dataLines.length === 0) {
            return;
        }

        const raw = dataLines.join('\n');
        let data = raw;

        try {
            data = JSON.parse(raw);
        } catch (error) {
            data = raw;
        }

        onEvent?.(event, data);
    };

    try {
        while (true) {
            const { value, done } = await reader.read();

            if (done) {
                break;
            }

            buffer += decoder.decode(value, { stream: true }).replace(/\r\n/g, '\n');

            let index;

            while ((index = buffer.indexOf('\n\n')) !== -1) {
                parseBlock(buffer.slice(0, index));
                buffer = buffer.slice(index + 2);
            }
        }

        buffer += decoder.decode();

        if (buffer.trim() !== '') {
            parseBlock(buffer);
        }
    } catch (error) {
        try {
            await reader.cancel();
        } catch (cancelError) {
            // Reader already closed.
        }

        throw error;
    }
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

export function updateProfileTimezone(url, timezone) {
    return requestJson(url, { method: 'POST', body: { timezone } });
}

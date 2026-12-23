/**
 * Chart data API client (session-authenticated XHR against /chart/data/*).
 */
export async function fetchCandles(dataUrl, { instrument, timeframe, limit = 300, before = null }, signal) {
    const params = new URLSearchParams({
        instrument,
        timeframe,
        limit: String(limit),
    });

    if (before !== null && before !== undefined) {
        params.set('before', String(before));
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

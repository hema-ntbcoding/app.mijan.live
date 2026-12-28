/**
 * Chart display timezone engine.
 *
 * Candle timestamps stay UTC end-to-end — this module only changes how instants are rendered:
 *  - Intraday bars (seconds / ticks / range / minutes / hours): converted to the selected display
 *    timezone (Auto = device zone, Exchange = source market zone, or any explicit IANA zone).
 *  - Daily+ bars (1D..1Y): the stored timestamp is a calendar-day marker (00:00 UTC), so the date
 *    is rendered in the instrument's bucket timezone and never shifted by the viewer's offset.
 */

export const CHART_TIMEZONE_STORAGE_KEY = 'mijan:chart:timezone';
export const EXCHANGE_TIMEZONE_VALUE = '__exchange__';

const MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
const formatterCache = new Map();
const validityCache = new Map();

function pad2(value) {
    return String(Math.floor(Math.abs(Number(value) || 0))).padStart(2, '0');
}

export function isValidTimeZone(timeZone) {
    const zone = String(timeZone || '').trim();

    if (!zone) {
        return false;
    }

    if (validityCache.has(zone)) {
        return validityCache.get(zone);
    }

    let valid = false;

    try {
        new Intl.DateTimeFormat('en-US', { timeZone: zone }).format(0);
        valid = true;
    } catch (error) {
        valid = false;
    }

    validityCache.set(zone, valid);

    return valid;
}

export function deviceTimeZone() {
    try {
        const zone = Intl.DateTimeFormat().resolvedOptions().timeZone;

        return zone && isValidTimeZone(zone) ? zone : 'UTC';
    } catch (error) {
        return 'UTC';
    }
}

export function timeZoneDateParts(timestampMs, timeZone) {
    const date = new Date(timestampMs);
    const zone = String(timeZone || 'UTC');

    if (zone === 'UTC') {
        return {
            year: date.getUTCFullYear(),
            month: date.getUTCMonth(),
            day: date.getUTCDate(),
            hour: date.getUTCHours(),
            minute: date.getUTCMinutes(),
            second: date.getUTCSeconds(),
        };
    }

    let formatter = formatterCache.get(zone);

    if (!formatter) {
        formatter = new Intl.DateTimeFormat('en-US', {
            timeZone: zone,
            year: 'numeric',
            month: '2-digit',
            day: '2-digit',
            hour: '2-digit',
            minute: '2-digit',
            second: '2-digit',
            hourCycle: 'h23',
        });
        formatterCache.set(zone, formatter);
    }

    const values = {};

    for (const part of formatter.formatToParts(date)) {
        if (part.type !== 'literal') {
            values[part.type] = part.value;
        }
    }

    return {
        year: Number(values.year),
        month: Number(values.month) - 1,
        day: Number(values.day),
        hour: Number(values.hour) % 24,
        minute: Number(values.minute),
        second: Number(values.second),
    };
}

export function zonedWallTimeToUtcMs(year, monthIndex, day, hour, minute, second, timeZone) {
    const zone = String(timeZone || 'UTC');
    const wallAsUtc = Date.UTC(year, monthIndex, day, hour, minute, second);

    if (zone === 'UTC') {
        return wallAsUtc;
    }

    let guess = wallAsUtc;

    for (let i = 0; i < 4; i += 1) {
        const parts = timeZoneDateParts(guess, zone);
        const localAsUtc = Date.UTC(parts.year, parts.month, parts.day, parts.hour, parts.minute, parts.second);
        const offset = localAsUtc - guess;
        const next = wallAsUtc - offset;

        if (Math.abs(next - guess) < 1000) {
            return next;
        }

        guess = next;
    }

    return guess;
}

export function zoneOffsetMinutes(timestampMs, timeZone) {
    const ms = Number(timestampMs);
    const safeMs = Number.isFinite(ms) ? ms : Date.now();
    const parts = timeZoneDateParts(safeMs, timeZone);
    const localAsUtc = Date.UTC(parts.year, parts.month, parts.day, parts.hour, parts.minute, parts.second);

    return Math.round((localAsUtc - Math.floor(safeMs / 1000) * 1000) / 60000);
}

export function formatUtcOffset(offsetMinutes) {
    const total = Math.round(Number(offsetMinutes) || 0);
    const sign = total < 0 ? '-' : '+';
    const abs = Math.abs(total);

    return `UTC${sign}${pad2(Math.floor(abs / 60))}:${pad2(abs % 60)}`;
}

export function zoneOffsetLabel(timeZone, timestampMs = Date.now()) {
    return formatUtcOffset(zoneOffsetMinutes(timestampMs, timeZone));
}

export function normalizeProfileZone(value) {
    const zone = String(value || '').trim();

    if (zone === '' || zone === 'auto') {
        return 'auto';
    }

    return isValidTimeZone(zone) ? zone : 'auto';
}

function normalizeTimeArg(time) {
    if (typeof time === 'number' && Number.isFinite(time)) {
        return time;
    }

    if (time && typeof time === 'object') {
        const year = Number(time.year);
        const month = Number(time.month);
        const day = Number(time.day);

        if (Number.isFinite(year) && Number.isFinite(month) && Number.isFinite(day)) {
            return Math.floor(Date.UTC(year, month - 1, day) / 1000);
        }
    }

    return null;
}

export class ChartTimezone {
    constructor({ profile = 'auto' } = {}) {
        this.profileZone = normalizeProfileZone(profile);
        this.deviceZone = deviceTimeZone();
        this.mode = 'profile';
        this.instrumentMeta = null;
        this.intraday = true;
        this.seconds = false;
        this.loadStoredMode();
    }

    loadStoredMode() {
        try {
            const raw = JSON.parse(window.localStorage.getItem(CHART_TIMEZONE_STORAGE_KEY) || 'null');

            if (raw && raw.mode === 'exchange') {
                this.mode = 'exchange';
            }
        } catch (error) {
            // Storage unavailable — default to the profile timezone.
        }
    }

    setInstrument(meta) {
        this.instrumentMeta = meta || null;
    }

    setTimeframe({ intraday = true, seconds = false } = {}) {
        this.intraday = intraday !== false;
        this.seconds = !!seconds;
    }

    setProfileZone(zone) {
        this.profileZone = normalizeProfileZone(zone);
    }

    setMode(mode) {
        const next = mode === 'exchange' ? 'exchange' : 'profile';

        this.mode = next;

        try {
            if (next === 'exchange') {
                window.localStorage.setItem(CHART_TIMEZONE_STORAGE_KEY, JSON.stringify({ mode: 'exchange' }));
            } else {
                window.localStorage.removeItem(CHART_TIMEZONE_STORAGE_KEY);
            }
        } catch (error) {
            // Storage unavailable — the mode still applies for this page session.
        }
    }

    isExchangeMode() {
        return this.mode === 'exchange';
    }

    profileResolvedZone() {
        if (this.profileZone === 'auto') {
            return this.deviceZone;
        }

        return isValidTimeZone(this.profileZone) ? this.profileZone : 'UTC';
    }

    exchangeZone() {
        const zone = this.instrumentMeta?.exchange_timezone || this.instrumentMeta?.timezone || 'UTC';

        return isValidTimeZone(zone) ? zone : 'UTC';
    }

    displayZone() {
        return this.mode === 'exchange' ? this.exchangeZone() : this.profileResolvedZone();
    }

    bucketZone() {
        const zone = this.instrumentMeta?.timezone || 'UTC';

        return isValidTimeZone(zone) ? zone : 'UTC';
    }

    dateZone() {
        return this.intraday ? this.displayZone() : this.bucketZone();
    }

    offsetLabel(timestampMs = Date.now()) {
        return zoneOffsetLabel(this.displayZone(), timestampMs);
    }

    chipLabel({ compact = false } = {}) {
        const zone = this.displayZone();
        const offset = this.offsetLabel();

        if (compact) {
            return offset;
        }

        const prefix = this.mode === 'exchange'
            ? 'Exchange · '
            : (this.profileZone === 'auto' ? 'Auto · ' : '');

        return `${prefix}${zone} · ${offset}`;
    }

    zoneDescription() {
        const zone = this.displayZone();
        const offset = this.offsetLabel();

        return this.mode === 'exchange' ? `Exchange · ${zone} · ${offset}` : `${zone} · ${offset}`;
    }

    selectedValue() {
        if (this.mode === 'exchange') {
            return EXCHANGE_TIMEZONE_VALUE;
        }

        return this.profileZone === 'auto' ? 'auto' : this.profileZone;
    }

    formatTickMark(time, tickMarkType, locale = 'en-US') {
        const epoch = normalizeTimeArg(time);

        if (epoch === null) {
            return null;
        }

        const parts = timeZoneDateParts(epoch * 1000, this.intraday ? this.displayZone() : this.bucketZone());

        if (!this.intraday) {
            if (tickMarkType === 0) {
                return String(parts.year);
            }

            if (tickMarkType === 1) {
                return MONTHS[parts.month];
            }

            if (tickMarkType === 2) {
                return pad2(parts.day);
            }

            return `${pad2(parts.day)} ${MONTHS[parts.month]}`;
        }

        switch (tickMarkType) {
            case 0:
                return String(parts.year);
            case 1:
                return MONTHS[parts.month];
            case 2:
                return pad2(parts.day);
            case 4:
                return `${pad2(parts.hour)}:${pad2(parts.minute)}:${pad2(parts.second)}`;
            case 3:
                return `${pad2(parts.hour)}:${pad2(parts.minute)}`;
            default:
                return null;
        }
    }

    formatCrosshair(time) {
        const epoch = normalizeTimeArg(time);

        if (epoch === null) {
            return '';
        }

        const parts = timeZoneDateParts(epoch * 1000, this.intraday ? this.displayZone() : this.bucketZone());
        const date = `${pad2(parts.day)} ${MONTHS[parts.month]} '${String(parts.year).slice(-2)}`;

        if (!this.intraday) {
            return date;
        }

        return `${date} ${pad2(parts.hour)}:${pad2(parts.minute)}${this.seconds ? `:${pad2(parts.second)}` : ''}`;
    }

    formatInstant(ms, { withSeconds = false, withMillis = false, suffix = true, withYear = true, zone = this.displayZone() } = {}) {
        const value = Number(ms);

        if (!Number.isFinite(value)) {
            return '—';
        }

        const parts = timeZoneDateParts(value, zone);
        const millis = String(Math.abs(Math.floor(value)) % 1000).padStart(3, '0');
        const date = withYear
            ? `${pad2(parts.day)} ${MONTHS[parts.month]} ${parts.year}`
            : `${pad2(parts.day)} ${MONTHS[parts.month]}`;
        const clock = `${pad2(parts.hour)}:${pad2(parts.minute)}${withSeconds ? `:${pad2(parts.second)}` : ''}${withMillis ? `.${millis}` : ''}`;

        return suffix ? `${date} ${clock} ${zoneOffsetLabel(zone, value)}` : `${date} ${clock}`;
    }

    formatDateTime(epochSeconds, withSeconds = false) {
        const epoch = normalizeTimeArg(Number(epochSeconds));

        return epoch === null ? '—' : this.formatInstant(epoch * 1000, { withSeconds });
    }

    formatDateTimeMs(epochMs) {
        return this.formatInstant(epochMs, { withSeconds: true, withMillis: true });
    }

    formatDateTimeMsCompact(epochMs) {
        return this.formatInstant(epochMs, { withSeconds: true, withMillis: true, suffix: false, withYear: false });
    }

    datetimeLocalValue(epochMs, withSeconds = false) {
        const ms = Number(epochMs);

        if (!Number.isFinite(ms)) {
            return '';
        }

        const parts = timeZoneDateParts(ms, this.displayZone());

        return `${parts.year}-${pad2(parts.month + 1)}-${pad2(parts.day)}T${pad2(parts.hour)}:${pad2(parts.minute)}${withSeconds ? `:${pad2(parts.second)}` : ''}`;
    }

    parseDateTimeLocalToMs(value, zone = this.displayZone()) {
        const match = /^(\d{4})-(\d{2})-(\d{2})[T ](\d{2}):(\d{2})(?::(\d{2}))?/.exec(String(value || '').trim());

        if (!match) {
            return null;
        }

        const ms = zonedWallTimeToUtcMs(
            Number(match[1]),
            Number(match[2]) - 1,
            Number(match[3]),
            Number(match[4]),
            Number(match[5]),
            match[6] ? Number(match[6]) : 0,
            zone,
        );

        return Number.isFinite(ms) ? ms : null;
    }

    formatDrawingTime(epochSeconds, timeframeMinutes = 1) {
        const epoch = normalizeTimeArg(Number(epochSeconds));

        if (epoch === null) {
            return '';
        }

        const ms = epoch * 1000;

        if (Number(timeframeMinutes) >= 1440) {
            const parts = timeZoneDateParts(ms, this.bucketZone());

            return `${parts.year}-${pad2(parts.month + 1)}-${pad2(parts.day)}`;
        }

        const parts = timeZoneDateParts(ms, this.displayZone());

        return `${parts.year}-${pad2(parts.month + 1)}-${pad2(parts.day)} ${pad2(parts.hour)}:${pad2(parts.minute)}`;
    }

    formatPinDateTime(epochSeconds, showDate = true, showTime = true) {
        const epoch = normalizeTimeArg(Number(epochSeconds));

        if (epoch === null) {
            return '';
        }

        const parts = timeZoneDateParts(epoch * 1000, this.dateZone());
        const date = `${pad2(parts.day)} ${MONTHS[parts.month]} ${parts.year}`;
        const time = `${pad2(parts.hour)}:${pad2(parts.minute)}`;

        return [showDate ? date : '', showTime ? time : ''].filter(Boolean).join(' · ');
    }

    formatCoordTime(epochSeconds) {
        const epoch = normalizeTimeArg(Number(epochSeconds));

        return epoch === null ? '' : this.datetimeLocalValue(epoch * 1000, false);
    }

    parseCoordTime(value) {
        const ms = this.parseDateTimeLocalToMs(value);

        return ms === null ? null : Math.floor(ms / 1000);
    }
}

const YEAR_SECONDS = 365 * 86400;
const MONTH_SECONDS = 30 * 86400;
const WEEK_SECONDS = 7 * 86400;
const DAY_SECONDS = 86400;

/**
 * Human readable candle countdown covering seconds through years. Uses the largest
 * meaningful units so long timeframes never render as an unreadable hour total.
 */
export function formatCountdownDuration(value, { zero = '00:00' } = {}) {
    const total = Math.max(0, Math.ceil(Number(value) || 0));

    if (total <= 0) {
        return zero;
    }

    const pad = (part) => String(part).padStart(2, '0');
    const years = Math.floor(total / YEAR_SECONDS);
    let rest = total % YEAR_SECONDS;
    const months = Math.min(11, Math.floor(rest / MONTH_SECONDS));
    rest -= months * MONTH_SECONDS;
    const weeks = Math.floor(rest / WEEK_SECONDS);
    rest %= WEEK_SECONDS;
    const days = Math.floor(rest / DAY_SECONDS);
    rest %= DAY_SECONDS;
    const hours = Math.floor(rest / 3600);
    rest %= 3600;
    const minutes = Math.floor(rest / 60);
    const seconds = rest % 60;
    const clock = `${pad(hours)}:${pad(minutes)}:${pad(seconds)}`;

    if (years > 0) {
        const parts = [`${years}y`];

        if (months > 0) parts.push(`${months}mo`);
        if (weeks > 0) parts.push(`${weeks}w`);
        if (days > 0) parts.push(`${days}d`);

        return `${parts.join(' ')} ${clock}`;
    }

    if (months > 0) {
        const parts = [`${months}mo`];

        if (weeks > 0) parts.push(`${weeks}w`);
        if (days > 0) parts.push(`${days}d`);

        return `${parts.join(' ')} ${clock}`;
    }

    if (weeks > 0) {
        return days > 0 ? `${weeks}w ${days}d ${clock}` : `${weeks}w ${clock}`;
    }

    if (days > 0) {
        return `${days}d ${clock}`;
    }

    if (hours > 0) {
        return clock;
    }

    return `${pad(minutes)}:${pad(seconds)}`;
}

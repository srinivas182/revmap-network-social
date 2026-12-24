const number = new Intl.NumberFormat('en-AU');

export const formatNumber = (value: number) => number.format(value);

/** 1,284 stays whole; 12,900 becomes 12.9K, so axis labels stay short. */
export function shortNumber(value: number): string {
    if (value >= 1_000_000) return `${+(value / 1_000_000).toFixed(1)}M`;
    if (value >= 10_000) return `${+(value / 1000).toFixed(1)}K`;
    return number.format(value);
}

export function formatBytes(bytes: number): string {
    const units = ['B', 'KB', 'MB', 'GB', 'TB'];
    const step = Math.min(units.length - 1, Math.floor(Math.log(Math.max(bytes, 1)) / Math.log(1024)));
    return `${+(bytes / 1024 ** step).toFixed(1)} ${units[step]}`;
}

// A fixed zone keeps the server's page and the browser's page the same.
const zone = 'Australia/Melbourne';
const dateTime = new Intl.DateTimeFormat('en-AU', { timeZone: zone, day: 'numeric', month: 'short', hour: 'numeric', minute: '2-digit' });
const day = new Intl.DateTimeFormat('en-AU', { timeZone: 'UTC', day: 'numeric', month: 'short' });
const hour = new Intl.DateTimeFormat('en-AU', { timeZone: zone, hour: 'numeric' });

export const formatDateTime = (iso: string) => dateTime.format(new Date(iso));
export const formatDay = (date: string) => day.format(new Date(`${date}T00:00:00Z`));
export const formatHour = (iso: string) => hour.format(new Date(iso)).replace(' ', '');

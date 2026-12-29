const number = new Intl.NumberFormat('en-AU');

export const formatNumber = (value: number) => number.format(value);

/** From cents. Whole dollars stay short. */
export const formatMoney = (cents: number) => `${cents < 0 ? '-' : ''}$${new Intl.NumberFormat('en-AU', cents % 100 === 0 ? { maximumFractionDigits: 0 } : { minimumFractionDigits: 2 }).format(Math.abs(cents) / 100)}`;
/** "2026-12" becomes "Dec". */
export const formatMonth = (month: string) => new Intl.DateTimeFormat('en-AU', { timeZone: 'UTC', month: 'short' }).format(new Date(`${month}-01T00:00:00Z`));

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

const whole = new Intl.DateTimeFormat('en-AU', { timeZone: zone, weekday: 'long', day: 'numeric', month: 'long' });
const clock = new Intl.DateTimeFormat('en-AU', { timeZone: zone, hour: 'numeric', minute: '2-digit' });
/** Our own day of a moment, short enough for a table. */
export const formatShortDay = (iso: string) => new Intl.DateTimeFormat('en-AU', { timeZone: zone, day: 'numeric', month: 'short' }).format(new Date(iso));
export const formatWholeDay = (iso: string) => whole.format(new Date(iso));
export const formatClock = (iso: string) => clock.format(new Date(iso));

export const formatDateTime = (iso: string) => dateTime.format(new Date(iso));
/** Takes a day, or a moment: of a moment it is our own day. A page never breaks over it. */
const asDay = (date: string) => new Date(`${date.length > 10 ? new Intl.DateTimeFormat('en-CA', { timeZone: zone }).format(new Date(date)) : date}T00:00:00Z`);
export const formatDay = (date: string) => day.format(asDay(date));
export const formatHour = (iso: string) => hour.format(new Date(iso)).replace(' ', '');

/** "2027-02-06" as 6 February 2027. */
export const formatDate = (date: string) => new Intl.DateTimeFormat('en-AU', { timeZone: 'UTC', day: 'numeric', month: 'long', year: 'numeric' }).format(asDay(date));

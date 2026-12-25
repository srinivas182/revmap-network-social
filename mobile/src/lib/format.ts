const number = new Intl.NumberFormat('en-AU');
export const formatNumber = (value: number) => number.format(value);
export const dollars = (sum: number) => (sum >= 1_000_000 ? `$${+(sum / 1_000_000).toFixed(2)}m` : sum >= 10_000 ? `$${Math.round(sum / 1000)}k` : `$${formatNumber(sum)}`);
/** From cents, always with the cents, because people count them. */
export const cents = (sum: number) => `${sum < 0 ? '-' : ''}$${new Intl.NumberFormat('en-AU', { minimumFractionDigits: 2, maximumFractionDigits: 2 }).format(Math.abs(sum) / 100)}`;
export const landSize = (m2: number) => (m2 >= 10_000 ? `${formatNumber(+(m2 / 10_000).toFixed(1))} ha` : `${formatNumber(m2)} m²`);

const inZone = (options: Intl.DateTimeFormatOptions) => (iso: string, zone?: string) => new Intl.DateTimeFormat('en-AU', { ...options, ...(zone ? { timeZone: zone } : {}) }).format(new Date(iso));
export const day = inZone({ weekday: 'short', day: 'numeric', month: 'short' });
export const longDay = inZone({ weekday: 'long', day: 'numeric', month: 'long' });
export const hour = inZone({ hour: 'numeric', minute: '2-digit' });
/** A day without a time, such as 2027-03-04. It must not slip to the day before in another zone. */
export const plainDay = (date: string) => longDay(`${date}T12:00:00Z`, 'UTC');

/** "20 min", "5 hours", "3 days". */
export function ago(iso: string, now = Date.now()): string {
    const minutes = Math.max(1, Math.round((now - Date.parse(iso)) / 60_000));
    if (minutes < 60) return `${minutes} min`;
    const hours = Math.round(minutes / 60);
    if (hours < 48) return `${hours} ${hours === 1 ? 'hour' : 'hours'}`;
    return `${Math.round(hours / 24)} days`;
}

/** "2027-02-06" as 6 February 2027. */
export const fullDate = (date: string) => new Intl.DateTimeFormat('en-AU', { timeZone: 'UTC', day: 'numeric', month: 'long', year: 'numeric' }).format(new Date(`${date}T00:00:00Z`));

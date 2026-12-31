/** Times by the clock of the home. The same on the server and in the browser. */
const make = (options: Intl.DateTimeFormatOptions) => (iso: string, zone: string) => new Intl.DateTimeFormat('en-AU', { timeZone: zone, ...options }).format(new Date(iso));

export const clockDay = make({ weekday: 'long', day: 'numeric', month: 'long' });
export const clockShortDay = make({ weekday: 'short', day: 'numeric', month: 'short' });
export const clockTime = make({ hour: 'numeric', minute: '2-digit' });
export const clockSpan = (start: string, end: string, zone: string) => `${clockTime(start, zone)} to ${clockTime(end, zone)}`;
/** "2027-02-06", for grouping and for date fields. */
export const clockDate = (iso: string, zone: string) => new Intl.DateTimeFormat('en-CA', { timeZone: zone, year: 'numeric', month: '2-digit', day: '2-digit' }).format(new Date(iso));
/** The year in Melbourne, so the server and every browser write the same one. */
export const yearNow = () => clockDate(new Date().toISOString(), 'Australia/Melbourne').slice(0, 4);
export const plainDay = (date: string) => new Intl.DateTimeFormat('en-AU', { timeZone: 'UTC', weekday: 'long', day: 'numeric', month: 'long' }).format(new Date(`${date}T00:00:00Z`));

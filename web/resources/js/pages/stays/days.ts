/** Days as YYYY-MM-DD. A night belongs to the day on which it starts. */
const at = (day: string) => new Date(`${day}T00:00:00Z`);
export const addDays = (day: string, many: number) => new Date(at(day).getTime() + many * 86_400_000).toISOString().slice(0, 10);
export const nightsBetween = (arrive: string, leave: string) => Math.round((at(leave).getTime() - at(arrive).getTime()) / 86_400_000);
export const today = () => new Intl.DateTimeFormat('en-CA', { timeZone: 'Australia/Sydney' }).format(new Date());
/** "Fri 15 Jan", the same on the server and in every browser. */
export const dayWords = (day: string) => `${['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'][at(day).getUTCDay()]} ${Number(day.slice(8))} ${months[Number(day.slice(5, 7)) - 1]?.slice(0, 3)}`;
/** "15 to 17 Jan", and "30 Jan to 2 Feb" over the end of a month. */
export const spanWords = (arrive: string, leave: string) => `${arrive.slice(0, 7) === leave.slice(0, 7) ? Number(arrive.slice(8)) : dayWords(arrive).slice(4)} to ${dayWords(leave).slice(4)}`;
export const months = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
export const hourWords = (time: string) => { const [hour = 0, minute = 0] = time.split(':').map(Number); return `${hour % 12 || 12}${minute ? `.${String(minute).padStart(2, '0')}` : ''} ${hour < 12 ? 'am' : 'pm'}`; };
/** The days of a month in weeks that start on Monday. Null stands for a day of another month. */
export function weeksOf(month: string): (string | null)[][] {
    const first = `${month}-01`;
    const before = (at(first).getUTCDay() + 6) % 7;
    const count = new Date(Date.UTC(Number(month.slice(0, 4)), Number(month.slice(5, 7)), 0)).getUTCDate();
    const cells = [...Array<null>(before).fill(null), ...Array.from({ length: count }, (_, one) => `${month}-${String(one + 1).padStart(2, '0')}`)];
    while (cells.length % 7 !== 0) cells.push(null);
    return Array.from({ length: cells.length / 7 }, (_, one) => cells.slice(one * 7, one * 7 + 7));
}
export const nextMonth = (month: string, many = 1) => { const all = Number(month.slice(0, 4)) * 12 + Number(month.slice(5, 7)) - 1 + many; return `${Math.floor(all / 12)}-${String((all % 12) + 1).padStart(2, '0')}`; };
/** The first taken night from this day on, so nobody can choose days across it. */
export const firstTaken = (arrive: string, taken: ReadonlySet<string>) => [...taken].filter((one) => one >= arrive).sort()[0] ?? null;

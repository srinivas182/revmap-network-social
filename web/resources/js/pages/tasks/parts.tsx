import { formatDay } from '@/lib/format';
import type { Person } from '@/ui/face';

export type Job = { id: number; title: string; about: string | null; when: 'late' | 'today' | 'soon' | 'free'; dueOn: string | null; dueAt: string | null; isUrgent: boolean; repeats: string | null; steps: { all: number; done: number }; notes: number; isAsked: boolean; doneAt: string | null; kind: string; for: { id: number; name: string }; by: string | null };
export type Whole = Job & { details: string | null; link: string | null; list: { text: string; done: boolean }[]; mayChange: boolean; mayAsk: boolean; at: string; words: { id: number; who: string; isMine: boolean; words: string; at: string }[] };
export type Mate = Person & { open: number; late: number; done: number };
export type Ready = { key: string; title: string; steps: string[] };

export const plus = (day: string, days: number) => { const at = new Date(`${day}T00:00:00Z`); at.setUTCDate(at.getUTCDate() + days); return at.toISOString().slice(0, 10); };
export const weekday = (day: string) => new Intl.DateTimeFormat('en-AU', { timeZone: 'UTC', weekday: 'long' }).format(new Date(`${day}T00:00:00Z`));
export const clock = (time: string) => { const [hour = 0, minute = 0] = time.split(':').map(Number); return `${hour % 12 || 12}${minute ? `:${String(minute).padStart(2, '0')}` : ''} ${hour < 12 ? 'am' : 'pm'}`; };

/** A day as a person says it: Today, Tomorrow, Monday, 14 Jan. */
export function dayWords(day: string | null, today: string): string {
    if (day === null) return 'No day';
    if (day === today) return 'Today';
    if (day === plus(today, 1)) return 'Tomorrow';
    if (day === plus(today, -1)) return 'Yesterday';
    return day > today && day < plus(today, 7) ? weekday(day) : formatDay(day);
}

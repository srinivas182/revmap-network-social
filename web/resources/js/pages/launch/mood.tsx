import { formatDateTime } from '@/lib/format';
import { Frown, Meh, Smile } from '@/ui/icons';

export const moods = [{ value: 3, label: 'Good', Icon: Smile, look: 'text-good', soft: 'bg-good-soft text-good' }, { value: 2, label: 'Fine', Icon: Meh, look: 'text-warn', soft: 'bg-warn-soft text-warn' }, { value: 1, label: 'Bad', Icon: Frown, look: 'text-bad', soft: 'bg-bad-soft text-bad' }] as const;

export function Mood({ value, size = 24 }: { value: number; size?: number }) {
    const one = moods.find((mood) => mood.value === value) ?? moods[1];
    return <span className={`inline-flex items-center gap-1.5 font-semibold ${one.look}`}><one.Icon size={size} aria-hidden />{one.label}</span>;
}

export type Earlier = { at: string; mood: number; words: string | null };

/** What someone said before they changed it. Nothing is lost. */
export function Before({ all }: { all: Earlier[] }) {
    if (all.length === 0) return null;
    return <details className="mt-2"><summary className="flex min-h-11 cursor-pointer items-center text-sm font-medium text-action-dark hover:underline">Changed {all.length === 1 ? 'once' : `${all.length} times`}. See what stood here before</summary><ol className="grid gap-2 border-l-2 border-line pl-3">{all.map((one) => <li key={one.at}><p className="flex flex-wrap items-center gap-2"><Mood value={one.mood} size={16} /><span className="text-sm text-ink-soft">{formatDateTime(one.at)}</span></p>{one.words && <p className="text-ink-soft wrap-anywhere">{one.words}</p>}</li>)}</ol></details>;
}

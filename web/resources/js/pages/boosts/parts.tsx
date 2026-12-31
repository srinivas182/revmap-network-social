import { TrendingDown, TrendingUp } from '@/ui/icons';
import { formatNumber } from '@/lib/format';

export type Before = { place: number | null; of: number | null; people: number; asks: number; days: number };
export type Effect = { people: number | null; asks: number | null; days: number; place: number | null; of: number | null; shown: number; verdict: 'wait' | 'more' | 'less'; words: string };
export type Row = { id: number; kind: 'boost' | 'featured'; name: string; paid: number; raise: number | null; hasEnd: boolean; live: boolean; starts: string; ends: string; was: Before; effect: Effect; address: string };

/** People for each day may be a part, such as 2.4. */
export const part = (value: number) => (value >= 100 || Number.isInteger(value) ? formatNumber(Math.round(value)) : value.toFixed(1));
export const daysLeft = (end: string) => Math.max(0, Math.ceil((new Date(end).getTime() - Date.now()) / 86_400_000));

/** Two bars, before and now, on one scale. */
export function BeforeNow({ label, before, now }: { label: string; before: number; now: number | null }) {
    const most = Math.max(before, now ?? 0, 0.1);
    const bar = (name: string, value: number | null, tone: string) => <div className="grid grid-cols-[4rem_1fr_3.5rem] items-center gap-2.5"><span className="text-ink-soft">{name}</span><span aria-hidden className="h-3.5 overflow-hidden rounded-pill bg-canvas"><span className={`block h-full rounded-pill ${tone}`} style={{ width: `${value === null ? 0 : Math.max(value > 0 ? 3 : 0, (value / most) * 100)}%` }} /></span><strong className="text-right font-semibold">{value === null ? 'Soon' : part(value)}</strong></div>;
    return <div><p className="mb-1.5 font-medium">{label}</p><div className="grid gap-1.5">{bar('Before', before, 'bg-line-strong')}{bar('Now', now, 'bg-action')}</div></div>;
}

export function Verdict({ effect }: { effect: Effect }) {
    const Icon = effect.verdict === 'less' ? TrendingDown : TrendingUp;
    return <p className={`flex gap-2.5 ${effect.verdict === 'more' ? 'text-good' : effect.verdict === 'less' ? 'text-warn' : 'text-ink-soft'}`}>{effect.verdict !== 'wait' && <Icon size={21} aria-hidden className="mt-0.5 shrink-0" />}<span>{effect.words}</span></p>;
}

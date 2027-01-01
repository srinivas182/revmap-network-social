import { Link } from '@inertiajs/react';
import { CalendarDays, ChartColumn, ChevronRight, Clock3, House, Inbox, Share2, ShieldCheck, Star, TriangleAlert, Trophy, Users, Wallet, type LucideIcon } from '@/ui/icons';
import { partOf } from '@/lib/scale';
import type { Tone } from './tone';
import { toneText } from './tone';
import { Sparkline } from './charts';

export type KpiData = { label: string; value: string; note: string; tone: Tone; href?: string | null; trend?: number[] };

/** Full rows, so no number stands alone. */
const columns: Record<number, string> = { 1: 'lg:grid-cols-3', 2: 'lg:grid-cols-2', 3: 'lg:grid-cols-3', 5: 'lg:grid-cols-5', 6: 'lg:grid-cols-3 2xl:grid-cols-6', 9: 'lg:grid-cols-3', 10: 'lg:grid-cols-5' };

export function KpiGrid({ items }: { items: KpiData[] }) {
    return (
        <ul className={`mb-5 grid grid-cols-2 gap-2.5 sm:gap-3.5 ${columns[items.length] ?? 'lg:grid-cols-4'}`}>
            {items.map((item) => <li key={item.label} className="last:odd:col-span-2 lg:last:odd:col-span-1"><Kpi {...item} /></li>)}
        </ul>
    );
}

const barTone: Record<Tone, string> = { plain: 'bg-chart-1', info: 'bg-chart-1', good: 'bg-chart-3', warn: 'bg-chart-2', bad: 'bg-bad' };

/** The sign of a number follows its words, so the same thing has the same sign and colour on every page. */
const signs: [RegExp, LucideIcon, string][] = [
    [/stars|choose me/i, Star, 'bg-[#fff3dc] text-[#a86400]'],
    [/late|waiting|wait|usual answer|time|minutes|sla/i, Clock3, 'bg-[#fff3dc] text-[#a86400]'],
    [/earned|wallet|money|taken|pending|paid|owed|\bfee|price|invoice|refund|rent|value|worth|credit/i, Wallet, 'bg-[#e3f5ec] text-[#12805c]'],
    [/lead|enquir|asked|question|message|answer|talk/i, Inbox, 'bg-[#e6f0ff] text-[#0b5fe0]'],
    [/visit|inspection|visitor|booked|open home|calendar|licence|month|day/i, CalendarDays, 'bg-[#e2f4fd] text-[#0277a8]'],
    [/won|sold|joined|reward|goal|offer/i, Trophy, 'bg-[#e3f5ec] text-[#12805c]'],
    [/people|team|member|introduc|agent|person|everyone|seller|buyer|group/i, Users, 'bg-[#e2f4fd] text-[#0277a8]'],
    [/home|listing|market|propert|suburb/i, House, 'bg-[#e6f0ff] text-[#0b5fe0]'],
    [/security|protect|password|step|backup|code|finger|signed/i, ShieldCheck, 'bg-[#e3f5ec] text-[#12805c]'],
    [/share|link|opened|came|saw|view/i, Share2, 'bg-[#fdeaec] text-[#c4283a]'],
    [/problem|fail|error|missing|refused|to do/i, TriangleAlert, 'bg-[#fdeaec] text-[#c4283a]'],
];
const signOf = (label: string) => signs.find(([words]) => words.test(label)) ?? ([/./, ChartColumn, 'bg-[#e6f0ff] text-[#0b5fe0]'] as const);

function Kpi({ label, value, note, tone, href, trend }: KpiData) {
    const hasTrend = trend !== undefined && trend.some((point) => point > 0);
    const part = partOf(value);
    const [, Icon, colour] = signOf(label);
    const body = (
        <>
            <span className="flex items-center gap-2.5"><span aria-hidden className={`grid size-9 shrink-0 place-items-center rounded-xl ${colour}`}><Icon size={19} /></span><span className="min-w-0 flex-1 leading-tight font-medium break-words hyphens-auto text-ink-soft max-sm:text-sm max-sm:leading-tight">{label}</span>{href && <ChevronRight size={16} aria-hidden className="shrink-0 max-sm:absolute max-sm:top-3 max-sm:right-2 text-line-strong transition group-hover:translate-x-0.5 group-hover:text-action" />}</span>
            <span className="mt-3 block text-2xl leading-none font-bold tracking-tight text-ink sm:text-3xl">{value}</span>
            {part !== null && <span aria-hidden className="mt-3 block h-1.5 overflow-hidden rounded-pill bg-line"><span className={`block h-full rounded-pill ${barTone[tone]}`} style={{ width: `${part * 100}%` }} /></span>}
            <span className={`mt-2 block text-sm ${toneText[tone]} ${tone === 'plain' ? '' : 'font-semibold'} ${hasTrend ? 'xl:pr-20' : ''}`}>{note}</span>
            {hasTrend && <Sparkline points={trend} />}
        </>
    );
    const look = 'group relative block h-full rounded-2xl border border-[#edf0f5] bg-surface p-3.5 shadow-[0_1px_2px_#1018260a,0_6px_20px_#1018260d] sm:p-4';
    return href ? <Link href={href} className={`${look} transition hover:-translate-y-0.5 hover:border-action`}>{body}</Link> : <div className={look}>{body}</div>;
}

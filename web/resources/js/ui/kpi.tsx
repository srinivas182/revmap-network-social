import { Link } from '@inertiajs/react';
import { ChevronRight } from 'lucide-react';
import { partOf } from '@/lib/scale';
import type { Tone } from './tone';
import { toneText } from './tone';
import { Sparkline } from './charts';

export type KpiData = { label: string; value: string; note: string; tone: Tone; href?: string | null; trend?: number[] };

export function KpiGrid({ items }: { items: KpiData[] }) {
    return (
        <ul className="mb-5 grid grid-cols-2 gap-2.5 sm:gap-3.5 lg:grid-cols-[repeat(auto-fit,minmax(170px,1fr))]">
            {items.map((item) => <li key={item.label} className="last:odd:col-span-2 lg:last:odd:col-span-1"><Kpi {...item} /></li>)}
        </ul>
    );
}

const barTone: Record<Tone, string> = { plain: 'bg-chart-1', info: 'bg-chart-1', good: 'bg-chart-3', warn: 'bg-chart-2', bad: 'bg-bad' };

function Kpi({ label, value, note, tone, href, trend }: KpiData) {
    const hasTrend = trend !== undefined && trend.some((point) => point > 0);
    const part = partOf(value);
    const body = (
        <>
            <span className="flex items-start justify-between gap-2 text-ink-soft"><span className="min-w-0">{label}</span>{href && <ChevronRight size={18} aria-hidden className="mt-0.5 -mr-1 shrink-0" />}</span>
            <span className="mt-0.5 block text-xl leading-tight font-bold text-ink sm:text-2xl">{value}</span>
            {part !== null && <span aria-hidden className="mt-2 block h-1.5 overflow-hidden rounded-pill bg-line"><span className={`block h-full rounded-pill ${barTone[tone]}`} style={{ width: `${part * 100}%` }} /></span>}
            <span className={`mt-1 block text-sm ${toneText[tone]} ${tone === 'plain' ? '' : 'font-semibold'} ${hasTrend ? 'xl:pr-20' : ''}`}>{note}</span>
            {hasTrend && <Sparkline points={trend} />}
        </>
    );
    const look = 'relative block h-full rounded-card border border-line bg-surface p-3.5 sm:p-4';
    return href ? <Link href={href} className={`${look} transition hover:border-action hover:shadow-sm`}>{body}</Link> : <div className={look}>{body}</div>;
}

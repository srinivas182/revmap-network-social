import { Link } from '@inertiajs/react';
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

function Kpi({ label, value, note, tone, href, trend }: KpiData) {
    const body = (
        <>
            <span className="block text-ink-soft">{label}</span>
            <span className="mt-0.5 block text-xl leading-tight font-bold text-ink sm:text-2xl">{value}</span>
            <span className={`mt-1 block text-sm ${toneText[tone]} ${tone === 'plain' ? '' : 'font-semibold'}`}>{note}</span>
            {trend && trend.some((point) => point > 0) && <Sparkline points={trend} />}
        </>
    );
    const look = 'relative block h-full rounded-card border border-line bg-surface p-3.5 sm:p-4';
    return href ? <Link href={href} className={`${look} transition hover:border-action`}>{body}</Link> : <div className={look}>{body}</div>;
}

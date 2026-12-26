import { Link } from '@inertiajs/react';
import { ChevronRight } from '@/ui/icons';
import { formatDay, formatMoney, formatNumber } from '@/lib/format';
import type { Card as Home } from '@/pages/search/types';
import { Card } from './card';
import { ColumnChart, Donut, RankBars, SegmentBar } from './charts';

export type PanelData = { title: string; kind: 'columns' | 'bars' | 'parts' | 'goal' | 'homes'; items: { label: string; value: number }[]; homes: Home[]; note: string | null; action: string | null; href: string | null; isMoney: boolean };

/** Graphs two in a row, homes over the whole width under them. */
export function Panels({ panels }: { panels: PanelData[] }) {
    const graphs = panels.filter((one) => one.kind !== 'homes');
    const all = [...graphs, ...panels.filter((one) => one.kind === 'homes')];
    if (all.length === 0) return null;
    return <div className="mb-4 grid gap-4 lg:mb-5 lg:grid-cols-2 lg:gap-5">{all.map((panel, index) => <div key={panel.title} className={`grid min-w-0 ${index >= graphs.length || (index === graphs.length - 1 && index % 2 === 0) ? 'lg:col-span-2' : ''}`}><Panel panel={panel} /></div>)}</div>;
}

/** Things that are each in one step are parts of a whole. Others are compared by length. */
const steps = /by step|stand|by kind|by role|of your/i;

/** One question with its answer as a picture, and the page behind it. */
export function Panel({ panel }: { panel: PanelData }) {
    const values = panel.items.map((item) => item.value);
    return (
        <Card title={panel.title} note={panel.note ?? undefined}>
            {panel.kind === 'columns' && <ColumnChart title={panel.title} name={panel.title} height={190} labels={panel.items.map((item) => formatDay(item.label))} values={values} />}
            {panel.kind === 'bars' && (steps.test(panel.title) && panel.items.length <= 6 ? <Donut items={panel.items} what="in all" /> : <RankBars items={panel.items.filter((item) => item.value > 0)} />)}
            {panel.kind === 'parts' && <SegmentBar items={panel.items} />}
            {panel.kind === 'goal' && <Goal raised={values[0] ?? 0} goal={values[1] ?? 0} aim={panel.items[1]?.label ?? ''} />}
            {panel.kind === 'homes' && <ul className="grid grid-cols-2 gap-3 lg:grid-cols-4">{panel.homes.map((home) => (
                <li key={home.id}><Link href={`/property/${home.slug}`} className="block h-full overflow-hidden rounded-2xl border border-line transition hover:-translate-y-0.5 hover:shadow-lg"><img src={home.photos[0]} alt="" loading="lazy" className="aspect-3/2 w-full bg-canvas object-cover" /><span className="block p-3"><strong className="block font-semibold">{home.price}</strong><span className="block text-ink-soft">{home.address}</span></span></Link></li>
            ))}</ul>}
            {panel.action && panel.href && <Link href={panel.href} className="-mb-2 mt-2 flex min-h-11 w-fit items-center gap-1 font-semibold text-action-dark hover:underline">{panel.action}<ChevronRight size={18} aria-hidden /></Link>}
        </Card>
    );
}

export function Goal({ raised, goal, aim }: { raised: number; goal: number; aim: string }) {
    const part = goal === 0 ? 0 : Math.min(100, Math.floor((raised / goal) * 100));
    return (
        <div>
            <p className="text-3xl font-bold tabular-nums">{formatMoney(raised)} <span className="text-lg font-medium text-ink-soft">of {formatMoney(goal)}</span></p>
            <div role="meter" aria-valuemin={0} aria-valuemax={100} aria-valuenow={part} aria-label={aim} className="mt-3 h-5 overflow-hidden rounded-pill bg-canvas"><span className="block h-full rounded-pill bg-chart-3" style={{ width: `${raised > 0 ? Math.max(3, part) : 0}%` }} /></div>
            <p className="mt-3">{raised >= goal ? `You reached your goal: ${aim}.` : `${formatNumber(part)}% is there. ${formatMoney(goal - raised)} to go for: ${aim}.`}</p>
        </div>
    );
}

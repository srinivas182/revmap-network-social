import { TrendingDown, TrendingUp } from 'lucide-react';
import { useState } from 'react';
import { formatDate, formatNumber } from '@/lib/format';
import { CreditLine, dollars, type Credit } from '@/pages/market/parts';
import { LineChart } from '@/ui/charts';

export type Prices = { lines: { kind: string; label: string; isRent: boolean; span: 'year' | 'quarter'; now: number; until: string; change: number | null; points: { at: string; price: number }[]; credit: Credit }[]; sold: { label: string; total: number; middle: number | null; credit: Credit }[] };
const label = (at: string, span: string) => (span === 'year' ? at.slice(0, 4) : new Intl.DateTimeFormat('en-AU', { timeZone: 'UTC', month: 'short', year: '2-digit' }).format(new Date(`${at}T00:00:00Z`)));

export function SuburbPrices({ prices }: { prices: Prices }) {
    const [at, setAt] = useState(0);
    const line = prices.lines[at];
    return (
        <div className="grid gap-5 lg:grid-cols-[1.6fr_1fr] lg:items-start">
            {line && <section className="min-w-0 rounded-card border border-line bg-surface p-5"><div role="group" aria-label="What to show" className="flex flex-wrap gap-2">{prices.lines.map((one, index) => <button key={one.kind} type="button" aria-pressed={index === at} onClick={() => setAt(index)} className={`min-h-11 rounded-pill border px-4 font-medium ${index === at ? 'border-action bg-action text-white' : 'border-line-strong bg-surface hover:bg-canvas'}`}>{one.isRent ? `${one.label}, rent` : one.label}</button>)}</div>
                <p className="mt-4 text-3xl font-bold">{dollars(line.now)}{line.isRent && <span className="text-lg font-medium"> a week</span>}</p><p className="flex flex-wrap items-center gap-x-2 text-ink-soft">Middle {line.isRent ? 'rent' : 'price'}, {line.span === 'year' ? `in ${line.until.slice(0, 4)}` : `quarter to ${formatDate(line.until)}`}{line.change !== null && <span className={`flex items-center gap-1 font-semibold ${line.change >= 0 ? 'text-good' : 'text-warn'}`}>{line.change >= 0 ? <TrendingUp size={18} aria-hidden /> : <TrendingDown size={18} aria-hidden />}{line.change >= 0 ? '+' : ''}{line.change}% in a year</span>}</p>
                {line.points.length > 1 && <div className="mt-2"><LineChart title={`${line.label} over time`} labels={line.points.map((one) => label(one.at, line.span))} series={[{ name: line.label, values: line.points.map((one) => one.price) }]} /></div>}<div className="mt-3"><CreditLine credit={line.credit} /></div></section>}
            {prices.sold.length > 0 && <section className="rounded-card border border-line bg-surface p-5"><h3 className="text-xl font-bold">Sold in 12 months</h3><ul className="mt-2">{prices.sold.map((one, index) => <li key={index} className="border-t border-line py-3 first:border-0"><p className="flex items-baseline justify-between gap-3"><span className="font-semibold">{one.label}</span><strong className="text-xl">{formatNumber(one.total)}</strong></p><p>{one.middle === null ? 'Too few for a middle price' : `Middle price ${dollars(one.middle)}`}</p><CreditLine credit={one.credit} /></li>)}</ul></section>}
        </div>
    );
}

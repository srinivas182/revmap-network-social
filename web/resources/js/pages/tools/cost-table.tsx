import { Link } from '@inertiajs/react';
import { priceOf, stateOf } from '@/lib/price';
import { loan } from '@/lib/loan';
import type { Card as Home } from '@/pages/search/types';
import { Card } from '@/ui/card';
import { useAnswer, useBuyer } from './buyer';
import { useRate, WhoBuys } from './cost-to-buy';
import { dollars, Slide } from './sum-parts';

type Sum = { sum: number; isMost: boolean };
export type Cost = { all: number; monthly: number; duty: number; isMost: boolean };

/** What each home costs for this buyer. Homes without a price, and homes for rent, have none. */
export function useCosts(homes: Home[]): Map<number, Cost> & { waits?: boolean } {
    const [buyer] = useBuyer();
    const rate = useRate();
    const asked = homes.flatMap((home) => { const price = priceOf(home.price); const state = stateOf(home.address); return price && state && ['active', 'under_offer', 'coming_soon'].includes(home.status) ? [{ id: home.id, key: `${state}:${price.sum}`, price: price.sum }] : []; });
    const keys = [...new Set(asked.map((one) => one.key))].slice(0, 40);
    const found = useAnswer<Record<string, Sum>>(keys.length > 0 ? `/calculators/homes?who=${buyer.who}&homes=${keys.join(',')}` : null);
    const costs: Map<number, Cost> & { waits?: boolean } = new Map(asked.flatMap((one) => { const duty = found?.[one.key]; const deposit = Math.round((one.price * buyer.part) / 100); return duty ? [[one.id, { all: deposit + duty.sum + 3000, monthly: loan(one.price - deposit, rate, 30).monthly, duty: duty.sum, isMost: duty.isMost }] as const] : []; }));
    costs.waits = keys.length > 0 && found === null;
    return costs;
}

/** Saved homes by what they really cost, the lowest first. */
export function CostTable({ homes }: { homes: Home[] }) {
    const [buyer, setBuyer] = useBuyer();
    const rate = useRate();
    const costs = useCosts(homes);
    const rows = homes.flatMap((home) => { const cost = costs.get(home.id); return cost ? [{ home, cost }] : []; }).sort((a, b) => a.cost.all - b.cost.all);
    const most = Math.max(1, ...rows.map((one) => one.cost.all));
    if (rows.length === 0) return null;
    return (
        <Card title="Cost to buy" note="your saved homes, the lowest first">
            <div className="grid gap-4 lg:grid-cols-2 lg:items-center lg:gap-8"><WhoBuys /><Slide label="Your deposit" value={buyer.part} onChange={(part) => setBuyer({ part })} min={5} max={60} step={1} show={(value) => `${value}%`} /></div>
            <ul className="mt-3">{rows.map(({ home, cost }) => <li key={home.id} className="grid grid-cols-[3.5rem_1fr] items-center gap-x-3.5 gap-y-2 border-t border-line py-3 sm:grid-cols-[4.5rem_1fr_15rem] lg:grid-cols-[4.5rem_1fr_20rem]">
                {home.photos[0] ? <img src={home.photos[0]} alt="" loading="lazy" className="aspect-4/3 w-full rounded-control object-cover" /> : <span className="aspect-4/3 w-full rounded-control bg-canvas" />}
                <div className="min-w-0"><Link href={`/property/${home.slug}#cost`} className="block font-semibold hover:underline">{home.address}</Link><p className="text-ink-soft">{home.price}</p></div>
                <div className="max-sm:col-span-2"><p className="flex items-baseline justify-between gap-3"><span><strong className="text-lg tabular-nums">{cost.isMost && 'under '}{dollars(cost.all)}</strong> <span className="text-sm text-ink-soft">to start</span></span><span><strong className="tabular-nums">{dollars(cost.monthly)}</strong> <span className="text-sm text-ink-soft">a month</span></span></p><span aria-hidden className="mt-1.5 block h-2.5 overflow-hidden rounded-pill bg-canvas"><span className="block h-full rounded-pill bg-action transition-[width] duration-500 motion-reduce:transition-none" style={{ width: `${(cost.all / most) * 100}%` }} /></span></div>
            </li>)}</ul>
            <p className="border-t border-line pt-3 text-sm text-ink-soft">To start: deposit, stamp duty of its state and about $3,000 of other costs. A price range counts with its higher end. The loan: {rate}% a year for 30 years, as an example. General information, not advice.</p>
        </Card>
    );
}

import { formatMoney } from '@/lib/format';

export type Rate = { paid: number; listing: number; rest: number; used: number; back: number; day: number; days: number; each: number[]; ends: boolean; paused: boolean; onBill?: boolean };

/** What a package that is counted by the day has used so far, and what goes back when the home sells today. */
export function DayRate({ rate, mine }: { rate: Rate; mine: boolean }) {
    const done = rate.day >= rate.days;
    const share = rate.paid === 0 ? 100 : Math.round((rate.used / rate.paid) * 100);
    let used = rate.listing;
    return (
        <div className="mt-4">
            <div className="grid grid-cols-2 gap-2.5">
                <p className="rounded-control bg-canvas px-3.5 py-2.5"><span className="block text-sm text-ink-soft">Used so far</span><strong className="text-lg font-semibold">{formatMoney(rate.used)}</strong></p>
                <p className="rounded-control bg-good-soft px-3.5 py-2.5 text-good"><span className="block text-sm">Back if sold today</span><strong className="text-lg font-semibold">{formatMoney(rate.back)}</strong></p>
            </div>
            <div className="mt-3 flex h-3 overflow-hidden rounded-pill bg-line" role="img" aria-label={`${share}% of ${formatMoney(rate.paid)} is used`}><span className="bg-action" style={{ width: `${share}%` }} /></div>
            <p className="mt-2 text-sm text-ink-soft">{rate.paused ? 'Paused. These days do not count.' : done ? 'All days are used. The home stays on the site until it is sold.' : `Day ${rate.day} of ${rate.days}. Tomorrow counts ${formatMoney(rate.each[rate.day] ?? 0)}.`}{!done && rate.onBill ? ' When the home sells, the unused days come off the next monthly bill of the agency by themselves.' : ` When the home sells, the unused days go back by themselves, to ${mine ? 'the card or account you paid with' : 'the card or account of whoever paid'}.`}</p>
            <details className="mt-2"><summary className="flex min-h-11 cursor-pointer items-center font-medium text-action-dark">What each day counts</summary>
                <div className="max-h-80 overflow-auto rounded-control border border-line"><table className="w-full text-sm"><caption className="sr-only">What each day counts</caption><thead className="sticky top-0 bg-canvas"><tr><th scope="col" className="px-3 py-2 text-left font-semibold">Sold on</th><th scope="col" className="px-3 py-2 text-right font-semibold">The day</th><th scope="col" className="px-3 py-2 text-right font-semibold">Used</th><th scope="col" className="px-3 py-2 text-right font-semibold">Back</th></tr></thead><tbody>
                    {[rate.listing, ...rate.each].map((one, day) => { if (day > 0) used += one; return <tr key={day} className={`border-t border-line ${day === rate.day ? 'bg-action-soft font-semibold' : ''}`}><td className="px-3 py-1.5">{day === 0 ? 'Listing day' : `Day ${day}`}</td><td className="px-3 py-1.5 text-right">{formatMoney(one)}</td><td className="px-3 py-1.5 text-right">{formatMoney(used)}</td><td className="px-3 py-1.5 text-right">{formatMoney(rate.paid - used)}</td></tr>; })}
                </tbody></table></div>
            </details>
        </div>
    );
}

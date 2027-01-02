import { usePage } from '@inertiajs/react';
import { useState } from 'react';
import { loan } from '@/lib/loan';
import { formatNumber } from '@/lib/format';
import { ButtonLink } from '@/ui/button';
import { Calculator } from '@/ui/icons';
import { buyers, useAnswer, useBuyer, type Duty } from './buyer';
import { Counting, digits, dollars, Slide } from './sum-parts';

const other = 3000;
const years = 30;
const colours = { deposit: '#1f8f68', duty: '#e39a1c', other: '#0d6efd' };
export const useRate = () => (usePage().props as unknown as { tools: { rate: number } }).tools.rate;

/** Who buys, in three buttons of one row. */
export function WhoBuys() {
    const [buyer, setBuyer] = useBuyer();
    return <div role="group" aria-label="You buy it" className="grid grid-cols-3 gap-1 rounded-control bg-canvas p-1">{buyers.map(([key, label]) => <button key={key} type="button" aria-pressed={buyer.who === key} onClick={() => setBuyer({ who: key })} className={`min-h-11 rounded-lg px-1.5 leading-tight font-semibold transition ${buyer.who === key ? 'bg-surface text-action-dark shadow-sm ring-1 ring-action' : 'text-ink-soft hover:text-ink'}`}>{label}</button>)}</div>;
}

/** What someone needs to buy at this price: at the start, and each month after. */
export function CostToBuy({ state, price, note, isNew = null }: { state: string; price: number | null; note?: string; isNew?: boolean | null }) {
    const [buyer, setBuyer] = useBuyer();
    const [typed, setTyped] = useState(0);
    const [fresh, setFresh] = useState(isNew ?? false);
    // Two states help with a new first home. When the listing does not say it, the buyer does.
    const asks = buyer.who === 'first' && isNew === null && ['QLD', 'SA'].includes(state);
    const rate = useRate();
    const sum = price ?? typed;
    const isEnough = sum >= 50_000;
    const duty = useAnswer<Duty>(isEnough ? `/calculators/duty?state=${state}&price=${sum}&who=${buyer.who}&new=${fresh ? 1 : 0}` : null);
    const deposit = Math.round((sum * buyer.part) / 100);
    const pays = loan(sum - deposit, rate, years).monthly;
    const all = deposit + (duty?.sum ?? 0) + other;
    const parts: [string, number, string, string][] = [['Deposit', deposit, colours.deposit, ''], [`Stamp duty, ${state}`, duty?.sum ?? 0, colours.duty, duty?.isMost ? 'under ' : ''], ['Other costs', other, colours.other, 'about ']];
    return (
        <div className="overflow-hidden rounded-2xl border border-line shadow-sm">
            <div className="space-y-5 p-4 sm:p-5">
                <WhoBuys />
                {asks && <label className="flex min-h-11 items-center gap-3 font-medium"><input type="checkbox" checked={fresh} onChange={(event) => setFresh(event.target.checked)} className="size-5 accent-action" />Nobody lived in it yet</label>}
                {price === null && <div><label htmlFor="cost-price" className="font-medium">This home shows no price. What would you pay?</label><span className="mt-1.5 flex min-h-13 items-center rounded-control border border-line-strong bg-surface px-3.5 text-xl font-bold focus-within:border-action"><span aria-hidden>$</span><input id="cost-price" inputMode="numeric" placeholder="750,000" value={typed ? formatNumber(typed) : ''} onChange={(event) => setTyped(digits(event.target.value))} className="w-full bg-transparent px-1.5 outline-none placeholder:font-normal placeholder:text-ink-soft" /></span></div>}
                {isEnough && <div aria-live="polite" className={duty === null ? 'opacity-40' : ''}>
                    <div className="grid grid-cols-2 gap-3">
                        <div><p className="text-ink-soft">You need{duty?.isMost ? ', at most' : ' about'}</p><p className="text-2xl font-bold tabular-nums sm:text-4xl">{duty === null ? <span className="text-ink-soft">…</span> : <Counting value={all} />}</p></div>
                        <div className="border-l border-line pl-3 sm:pl-5"><p className="text-ink-soft">Then each month</p><p className="text-2xl font-bold tabular-nums sm:text-4xl"><Counting value={pays} /></p></div>
                    </div>
                    <div aria-hidden className="mt-4 flex h-3.5 gap-0.5 overflow-hidden rounded-pill">{parts.map(([label, value, colour]) => value > 0 && <span key={label} className="h-full transition-[flex-grow] duration-500 motion-reduce:transition-none" style={{ flexGrow: value, flexBasis: 0, minWidth: 5, background: colour }} />)}</div>
                    <dl className="mt-3 grid gap-x-5 gap-y-1.5 sm:grid-cols-3">{parts.map(([label, value, colour, before]) => <div key={label} className="flex items-center gap-x-2.5 max-sm:justify-between sm:flex-col sm:items-start"><dt className="flex items-center gap-2 text-ink-soft"><span aria-hidden className="size-3 shrink-0 rounded-pill" style={{ background: colour }} />{label}</dt><dd className="font-semibold tabular-nums sm:pl-5">{duty === null && label.startsWith('Stamp') ? '…' : value === 0 && label !== 'Deposit' ? 'None' : `${before}${dollars(value)}`}</dd></div>)}</dl>
                    {duty && duty.notes.length > 0 && <p className="mt-3 rounded-control bg-action-soft px-3.5 py-2.5">{duty.notes.join(' ')}{buyer.who === 'let' && <> Rent of about <strong>{dollars((pays * 12) / 52)} a week</strong> pays this loan.</>}</p>}
                </div>}
                {isEnough && <Slide label="Your deposit" value={buyer.part} onChange={(part) => setBuyer({ part })} min={5} max={60} step={1} show={(value) => `${value}%`} help={buyer.part < 20 ? 'Under 20% most banks add lenders mortgage insurance. It is not in this sum.' : undefined} />}
            </div>
            <div className="flex flex-wrap items-center justify-between gap-3 border-t border-line bg-canvas px-4 py-3 sm:px-5"><p className="min-w-0 flex-1 basis-64 text-sm text-ink-soft">{note} The loan: {rate}% a year for {years} years, as an example. General information, not advice.</p><ButtonLink href={`/calculators?state=${state}${isEnough ? `&price=${sum}` : ''}`} className="max-sm:w-full"><Calculator size={18} aria-hidden />See all costs</ButtonLink></div>
        </div>
    );
}

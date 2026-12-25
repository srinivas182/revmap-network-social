import { useState } from 'react';
import { formatDate, formatDay, formatNumber } from '@/lib/format';
import { SelectField, TextField } from '@/ui/field';
import { PlaceBox } from '@/ui/place-box';

export type Used = { id: number; address: string; price: number; soldOn: string; why: string[]; from: string; listing: number | null };
export type Answer = { low: number; middle: number; high: number; trust: 'high' | 'fair' | 'low'; why: string; months: number; isWide: boolean; sales: Used[] };
export type Test = { state: string; day: string; tried: number; given: number; inside: number; close: number; off: number; open: boolean };
export type Asked = { answer: Answer | null; problem: string | null; test: Test | null; place: string };
export type Credit = { name: string; link: string | null; licence: string | null; until: string | null; loaded: string };
export type Facts = { address: string; kind: string; suburb: string; label: string; beds: string; baths: string; cars: string; land: string };

export const dollars = (sum: number) => `$${formatNumber(sum)}`;
export const noFacts: Facts = { address: '', kind: 'house', suburb: '', label: '', beds: '3', baths: '', cars: '', land: '' };
export const toBody = (facts: Facts, leftOut: number[]) => ({ address: facts.address || null, kind: facts.kind, suburb: facts.suburb, leftOut, ...Object.fromEntries((['beds', 'baths', 'cars', 'land'] as const).map((key) => [key, facts[key] === '' || (key !== 'land' && facts.kind === 'land') || (key === 'land' && facts.kind === 'unit') ? null : Number(facts[key])])) });

/** The facts of a home. The same form asks for a range and for a report. */
export function FactsForm({ facts, onChange, errors, needsAddress = false }: { facts: Facts; onChange: (facts: Facts) => void; errors: Record<string, string>; needsAddress?: boolean }) {
    const [typed, setTyped] = useState(facts.label);
    const set = (key: keyof Facts) => (event: { target: { value: string } }) => onChange({ ...facts, [key]: event.target.value });
    const count = (label: string, key: 'beds' | 'baths' | 'cars') => <SelectField label={label} options={[{ value: '', label: 'Not sure' }, ...[0, 1, 2, 3, 4, 5, 6, 7].map((one) => ({ value: String(one), label: String(one) }))]} value={facts[key]} onChange={set(key)} error={errors[key]} />;
    return (
        <div className="grid gap-4">
            <div className="grid gap-4 sm:grid-cols-2"><TextField label={needsAddress ? 'Street and number' : 'Street and number, if you like'} required={needsAddress} value={facts.address} onChange={set('address')} error={errors.address} autoComplete="off" />
                <div><PlaceBox<{ slug: string; label: string }> label="Suburb" value={typed} onChange={(value) => { setTyped(value); if (facts.suburb) onChange({ ...facts, suburb: '', label: '' }); }} address="/places/suburbs" words={(one) => one.label} onPick={(one) => { setTyped(one.label); onChange({ ...facts, suburb: one.slug, label: one.label }); }} />{errors.suburb && <p role="alert" className="mt-1.5 text-sm font-medium text-bad">{errors.suburb}</p>}</div></div>
            <div className="grid grid-cols-2 gap-4 sm:grid-cols-3"><SelectField label="Kind" options={[{ value: 'house', label: 'House' }, { value: 'unit', label: 'Unit or townhouse' }, { value: 'land', label: 'Land' }]} value={facts.kind} onChange={set('kind')} />{facts.kind !== 'land' && <>{count('Beds', 'beds')}{count('Baths', 'baths')}{count('Cars', 'cars')}</>}{facts.kind !== 'unit' && <TextField label="Land (m²)" inputMode="numeric" value={facts.land === '' ? '' : formatNumber(Number(facts.land))} onChange={(event) => onChange({ ...facts, land: event.target.value.replace(/\D/g, '').slice(0, 8) })} error={errors.land} />}</div>
        </div>
    );
}

/** Each sale is a dot, the range is the band. So a person sees how close the prices are. */
export function RangeBar({ low, middle, high, prices }: { low: number; middle: number; high: number; prices: number[] }) {
    const from = Math.min(low, ...prices);
    const to = Math.max(high, ...prices);
    const at = (price: number) => (to === from ? 50 : 4 + ((price - from) / (to - from)) * 92);
    return (
        <div>
            <div aria-hidden className="relative h-14"><span className="absolute top-6 right-0 left-0 h-2 rounded-pill bg-line" /><span className="absolute top-4 h-6 rounded-pill bg-action-soft ring-1 ring-action" style={{ left: `${at(low)}%`, width: `${at(high) - at(low)}%` }} /><span className="absolute top-2.5 h-9 w-0.5 bg-action" style={{ left: `${at(middle)}%` }} />{prices.map((price, index) => <span key={index} className="absolute top-[1.375rem] size-3 -translate-x-1/2 rounded-pill bg-ink ring-2 ring-white" style={{ left: `${at(price)}%` }} />)}</div>
            <p className="flex justify-between gap-3 text-sm text-ink-soft"><span>Lowest sale {dollars(Math.min(...prices))}</span><span className="text-right">Highest sale {dollars(Math.max(...prices))}</span></p>
        </div>
    );
}

/** One sentence from a few short reasons. */
export const reasons = (why: string[]) => why.map((one, index) => (index === 0 ? one : one.charAt(0).toLowerCase() + one.slice(1))).join(', ');
export const trusts = { high: { label: 'High trust', tone: 'good' }, fair: { label: 'Fair trust', tone: 'info' }, low: { label: 'Low trust', tone: 'warn' } } as const;
export const sold = (one: Used) => `Sold ${formatDate(one.soldOn)}`;

export function CreditLine({ credit }: { credit: Credit }) {
    return <p className="text-sm text-ink-soft">From {credit.link ? <a href={credit.link} rel="noopener" target="_blank" className="underline">{credit.name}</a> : credit.name}{credit.until && `, until ${formatDate(credit.until)}`}{credit.licence && `. ${credit.licence}`}. Added {formatDay(credit.loaded)}.</p>;
}

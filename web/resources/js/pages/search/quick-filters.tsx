import { useState } from 'react';
import { Button } from '@/ui/button';
import { SelectField } from '@/ui/field';
import { floors, lands, landSize, sumsFor, type Filters } from './types';

export const ages: [string, string][] = [['', 'All types'], ['new', 'New'], ['established', 'Established']];
export const methods: [string, string][] = [['', 'All types'], ['private', 'Private treaty sale'], ['auction', 'Auction']];

export function Sizes({ label, all, low, high, now, set }: { label: string; all: number[]; low: 'land' | 'floor'; high: 'landmax' | 'floormax'; now: Filters; set: (change: Partial<Filters>) => void }) {
    const list = (edge: 'min' | 'max', mine: number | undefined, other: number | undefined) => [{ value: '', label: 'Any' }, ...sumsFor(all, edge, other, mine).map((size) => ({ value: String(size), label: landSize(size) }))];
    return <fieldset><legend className="mb-1.5 font-semibold">{label}</legend><div className="grid grid-cols-2 gap-3"><SelectField label="Min" options={list('min', now[low], now[high])} value={now[low] ? String(now[low]) : ''} onChange={(event) => set({ [low]: Number(event.target.value) || undefined })} /><SelectField label="Max" options={list('max', now[high], now[low])} value={now[high] ? String(now[high]) : ''} onChange={(event) => set({ [high]: Number(event.target.value) || undefined })} /></div></fieldset>;
}

export function One({ label, name, options, value, onChange }: { label: string; name: string; options: [string, string][]; value: string; onChange: (value: string) => void }) {
    return <fieldset><legend className="mb-1 font-semibold">{label}</legend>{options.map(([key, word]) => <label key={key} className="flex min-h-11 cursor-pointer items-center gap-3 lg:min-h-9"><input type="radio" name={name} checked={value === key} onChange={() => onChange(key)} className="size-5 accent-action" />{word}</label>)}</fieldset>;
}

export const Firm = ({ now, set }: { now: Filters; set: (change: Partial<Filters>) => void }) => <label className="flex min-h-11 cursor-pointer items-center gap-3"><input type="checkbox" checked={now.firm ?? false} onChange={(event) => set({ firm: event.target.checked || undefined })} className="size-5 accent-action" />Exclude properties under contract/offer</label>;

/** The short window of the big screen. What the bar shows already is not here again. */
export function QuickFilters({ filters, family, onDone }: { filters: Filters; family: string; onDone: (filters: Filters) => void }) {
    const [now, setNow] = useState(filters);
    const set = (change: Partial<Filters>) => setNow({ ...now, ...change });
    const isSale = now.market === 'buy' || now.market === 'sold';
    return (
        <form className="space-y-5" onSubmit={(event) => { event.preventDefault(); onDone(now); }}>
            <Sizes label="Land size" all={lands} low="land" high="landmax" now={now} set={set} />
            {family === 'commercial' && <Sizes label="Floor area" all={floors} low="floor" high="floormax" now={now} set={set} />}
            {family === 'residential' && <One label="New or established property" name="age" options={ages} value={now.age ?? ''} onChange={(age) => set({ age: age || undefined })} />}
            {isSale && <One label="Sale method" name="method" options={methods} value={now.method ?? ''} onChange={(method) => set({ method: method || undefined })} />}
            <Firm now={now} set={set} />
            <div className="flex justify-between gap-3 border-t border-line pt-4"><Button look="line" onClick={() => setNow({ ...now, land: undefined, landmax: undefined, floor: undefined, floormax: undefined, age: undefined, method: undefined, firm: undefined })}>Clear filters</Button><Button type="submit" className="bg-[#dc3545]! hover:bg-[#c82333]!">Apply Filters</Button></div>
        </form>
    );
}

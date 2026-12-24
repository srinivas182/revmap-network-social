import { useState } from 'react';
import { Button } from '@/ui/button';
import { SelectField, Toggle } from '@/ui/field';
import { dollars, type Filters } from './types';

const sale = [200, 300, 400, 500, 600, 700, 800, 900, 1000, 1250, 1500, 2000, 3000, 5000].map((k) => k * 1000);
const rent = [250, 300, 350, 400, 450, 500, 550, 600, 700, 800, 1000, 1500];
const lands = [300, 500, 700, 1000, 2000, 4000, 10_000, 40_000, 100_000, 400_000];

/** Every filter in one place. Nothing changes until "Show homes" is pressed. */
export function FilterPanel({ filters, types, features, onDone }: { filters: Filters; types: Record<string, string[]>; features: string[]; onDone: (filters: Filters) => void }) {
    const [now, setNow] = useState<Filters>(filters);
    const set = (change: Partial<Filters>) => setNow({ ...now, ...change });
    const isRent = now.market === 'rent' || now.market === 'let';
    const sums = isRent ? rent : sale;
    const money = (value: number | undefined) => [...new Set([...sums, ...(value ? [value] : [])])].sort((a, b) => a - b).map((sum) => ({ value: String(sum), label: dollars(sum) }));
    const shown = types[now.kinds?.[0] ?? 'residential'] ?? types.residential ?? [];
    const flip = (key: 'types' | 'not' | 'features', value: string) => {
        const list = now[key] ?? [];
        const next = list.includes(value) ? list.filter((one) => one !== value) : [...list, value];
        // A type cannot be both wanted and left out.
        const other = key === 'types' ? 'not' : key === 'not' ? 'types' : null;
        set({ [key]: next, ...(other ? { [other]: (now[other] ?? []).filter((one) => one !== value) } : {}) });
    };
    return (
        <form className="space-y-6" onSubmit={(event) => { event.preventDefault(); onDone(now); }}>
            <Pills label="I want to" options={[['buy', 'Buy'], ['rent', 'Rent'], ['sold', 'See sold'], ['let', 'See let']]} value={now.market} onChange={(market) => set({ market, min: undefined, max: undefined, unpriced: undefined })} />
            <Pills label="Property" options={[['', 'Any'], ['residential', 'Residential'], ['land', 'Land'], ['rural', 'Rural'], ['commercial', 'Commercial'], ['business', 'Business'], ['holiday', 'Holiday']]} value={now.kinds?.[0] ?? ''} onChange={(kind) => set({ kinds: kind ? [kind] : [], types: [], not: [] })} />
            <div className="grid grid-cols-2 gap-3">
                <SelectField label={isRent ? 'Lowest a week' : 'Lowest price'} options={[{ value: '', label: 'Any' }, ...money(now.min)]} value={now.min ? String(now.min) : ''} onChange={(event) => set({ min: Number(event.target.value) || undefined })} />
                <SelectField label={isRent ? 'Highest a week' : 'Highest price'} options={[{ value: '', label: 'Any' }, ...money(now.max)]} value={now.max ? String(now.max) : ''} onChange={(event) => set({ max: Number(event.target.value) || undefined })} />
            </div>
            {(['beds', 'baths', 'cars'] as const).map((key) => <Pills key={key} label={{ beds: 'Bedrooms', baths: 'Bathrooms', cars: 'Car spaces' }[key]} options={[['', 'Any'], ...['1', '2', '3', '4', '5'].map((count): [string, string] => [count, `${count}+`])]} value={now[key] ? String(now[key]) : ''} onChange={(value) => set({ [key]: Number(value) || undefined })} />)}
            <Ticks label="Only these types" all={shown} chosen={now.types ?? []} onFlip={(value) => flip('types', value)} />
            <Ticks label="Leave these out" all={shown} chosen={now.not ?? []} onFlip={(value) => flip('not', value)} bad />
            <Ticks label="Must have" all={[...new Set([...features, ...(now.features ?? [])])]} chosen={now.features ?? []} onFlip={(value) => flip('features', value)} />
            <SelectField label="Land size, at least" options={[{ value: '', label: 'Any' }, ...[...new Set([...lands, ...(now.land ? [now.land] : [])])].sort((a, b) => a - b).map((size) => ({ value: String(size), label: size >= 10_000 ? `${+(size / 10_000).toFixed(1)} hectares` : `${size} m²` }))]} value={now.land ? String(now.land) : ''} onChange={(event) => set({ land: Number(event.target.value) || undefined })} />
            <SelectField label="Order" options={[{ value: 'new', label: 'Newest first' }, { value: 'low', label: 'Lowest price' }, { value: 'high', label: 'Highest price' }, { value: 'visit', label: 'Next open time' }]} value={now.sort ?? 'new'} onChange={(event) => set({ sort: event.target.value === 'new' ? undefined : event.target.value })} />
            <div className="flex items-center justify-between gap-4"><span className="font-medium">Open to visit in the next 7 days</span><Toggle on={now.visits ?? false} label="Open to visit in the next 7 days" onChange={(visits) => set({ visits })} /></div>
            <div className="sticky -bottom-5 -mx-5 -mb-5 grid grid-cols-[auto_1fr] gap-3 border-t border-line bg-surface p-4 sm:-bottom-6 sm:-mx-6 sm:-mb-6"><Button look="line" onClick={() => setNow({ market: now.market, places: now.places, sort: now.sort })}>Clear</Button><Button type="submit" look="action">Show homes</Button></div>
        </form>
    );
}

function Pills({ label, options, value, onChange }: { label: string; options: [string, string][]; value: string; onChange: (value: string) => void }) {
    return <fieldset><legend className="mb-1.5 font-medium">{label}</legend><div className="flex flex-wrap gap-2">{options.map(([key, word]) => <label key={key} className="flex min-h-11 min-w-13 cursor-pointer items-center justify-center rounded-pill border border-line-strong px-4 font-medium has-checked:border-action has-checked:bg-action has-checked:text-white has-focus-visible:outline-3 has-focus-visible:outline-offset-2 has-focus-visible:outline-action"><input type="radio" name={label} className="sr-only" checked={value === key} onChange={() => onChange(key)} />{word}</label>)}</div></fieldset>;
}

function Ticks({ label, all, chosen, onFlip, bad = false }: { label: string; all: string[]; chosen: string[]; onFlip: (value: string) => void; bad?: boolean }) {
    return <fieldset><legend className="mb-1.5 font-medium">{label}</legend><div className="flex flex-wrap gap-2">{all.map((one) => <label key={one} className={`flex min-h-11 cursor-pointer items-center rounded-pill border border-line-strong px-4 has-focus-visible:outline-3 has-focus-visible:outline-offset-2 has-focus-visible:outline-action ${bad ? 'has-checked:border-bad has-checked:bg-bad has-checked:text-white has-checked:line-through' : 'has-checked:border-action has-checked:bg-action has-checked:text-white'}`}><input type="checkbox" className="sr-only" checked={chosen.includes(one)} onChange={() => onFlip(one)} />{one}</label>)}</div></fieldset>;
}

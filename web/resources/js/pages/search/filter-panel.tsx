import { useState } from 'react';
import { Button } from '@/ui/button';
import { SelectField, Toggle } from '@/ui/field';
import { CircleHelp } from '@/ui/icons';
import { KindSign } from './toolbar';
import { dollars, families, familyOf, listed, markets, orders, sums as all, type Filters } from './types';

const lands = [300, 500, 700, 1000, 2000, 4000, 10_000, 40_000, 100_000, 400_000];

/** Every filter in one place. Nothing happens, and nobody leaves, until Search is pressed. */
export function FilterPanel({ filters, types, features, onDone, onHelp }: { onHelp: () => void; filters: Filters; types: Record<string, string[]>; features: string[]; onDone: (filters: Filters) => void }) {
    const [now, setNow] = useState<Filters>(filters);
    const set = (change: Partial<Filters>) => setNow({ ...now, ...change });
    const isRent = now.market === 'rent' || now.market === 'let';
    const sums = isRent ? all.rent : all.sale;
    const money = (value: number | undefined) => [...new Set([...sums, ...(value ? [value] : [])])].sort((a, b) => a - b).map((sum) => ({ value: String(sum), label: dollars(sum) }));
    const family = familyOf(now.kinds);
    const shown = families.find(([key]) => key === family)?.[2].flatMap((kind) => types[kind] ?? []) ?? [];
    const flip = (key: 'types' | 'not' | 'features', value: string) => {
        const list = now[key] ?? [];
        const next = list.includes(value) ? list.filter((one) => one !== value) : [...list, value];
        // A type cannot be both wanted and left out.
        const other = key === 'types' ? 'not' : key === 'not' ? 'types' : null;
        set({ [key]: next, ...(other ? { [other]: (now[other] ?? []).filter((one) => one !== value) } : {}) });
    };
    return (
        <form className="space-y-6" onSubmit={(event) => { event.preventDefault(); onDone(now); }}>
            <div className="rounded-card border border-[#eccb7a] bg-[#fdf6e7] px-4 py-3"><p className="font-semibold">Socialiser Network Bonus</p><div className="flex items-center gap-2"><span className="rounded-[5px] bg-[#c9343f] px-2.5 py-0.5 text-sm font-bold text-white">SNB</span><Toggle on={now.snb ?? false} label="Only homes with a Socialiser Network Bonus" onChange={(snb) => set({ snb: snb || undefined })} /><button type="button" onClick={onHelp} aria-label="About the Socialiser Network Bonus" className="grid size-11 place-items-center text-ink-soft"><CircleHelp size={20} aria-hidden /></button></div></div>
            <Bar label="Kind of property" hide options={families.map(([key, word]) => [key, word])} value={family} sign onChange={(key) => set({ kinds: families.find(([one]) => one === key)?.[2] ?? [], types: [], not: [] })} />
            <Bar label="Transaction Type" options={markets} value={now.market} onChange={(market) => set({ market, min: undefined, max: undefined, unpriced: undefined })} />
            <Ticks label="Property Type" all={shown} chosen={now.types ?? []} onFlip={(value) => flip('types', value)} />
            <div className="grid grid-cols-2 gap-3">
                <SelectField label={isRent ? 'Lowest a week' : 'Lowest price'} options={[{ value: '', label: 'Any' }, ...money(now.min)]} value={now.min ? String(now.min) : ''} onChange={(event) => set({ min: Number(event.target.value) || undefined })} />
                <SelectField label={isRent ? 'Highest a week' : 'Highest price'} options={[{ value: '', label: 'Any' }, ...money(now.max)]} value={now.max ? String(now.max) : ''} onChange={(event) => set({ max: Number(event.target.value) || undefined })} />
            </div>
            {(['beds', 'baths', 'cars'] as const).map((key) => <Pills key={key} label={{ beds: 'Bedrooms', baths: 'Bathrooms', cars: 'Car spaces' }[key]} options={[['', 'Any'], ...['1', '2', '3', '4', '5'].map((count): [string, string] => [count, `${count}+`])]} value={now[key] ? String(now[key]) : ''} onChange={(value) => set({ [key]: Number(value) || undefined })} />)}
            <Ticks label="Leave these out" all={shown} chosen={now.not ?? []} onFlip={(value) => flip('not', value)} bad />
            <Ticks label="Must have" all={[...new Set([...features, ...(now.features ?? [])])]} chosen={now.features ?? []} onFlip={(value) => flip('features', value)} />
            <SelectField label="Land size, at least" options={[{ value: '', label: 'Any' }, ...[...new Set([...lands, ...(now.land ? [now.land] : [])])].sort((a, b) => a - b).map((size) => ({ value: String(size), label: size >= 10_000 ? `${+(size / 10_000).toFixed(1)} hectares` : `${size} m²` }))]} value={now.land ? String(now.land) : ''} onChange={(event) => set({ land: Number(event.target.value) || undefined })} />
            <SelectField label="Listed" options={listed.map(([value, label]) => ({ value, label }))} value={now.days ? String(now.days) : ''} onChange={(event) => set({ days: Number(event.target.value) || undefined })} />
            <SelectField label="Sort by" options={orders.map(([value, label]) => ({ value, label }))} value={now.sort === 'match' ? 'new' : (now.sort ?? 'new')} onChange={(event) => set({ sort: event.target.value === 'new' ? undefined : event.target.value })} />
            <div className="flex items-center justify-between gap-4"><span className="font-medium">Open to visit in the next 7 days</span><Toggle on={now.visits ?? false} label="Open to visit in the next 7 days" onChange={(visits) => set({ visits })} /></div>
            <div className="sticky -bottom-5 -mx-5 -mb-5 grid grid-cols-[auto_1fr] gap-3 border-t border-line bg-surface p-4 sm:-bottom-6 sm:-mx-6 sm:-mb-6"><Button look="line" onClick={() => setNow({ market: now.market, places: now.places, kinds: now.kinds })}>Clear Filters</Button><Button type="submit" className="bg-[#dc3545]! hover:bg-[#c82333]!">Search</Button></div>
        </form>
    );
}

/** The rounded bar of the website, where one part stands out. */
function Bar({ label, options, value, onChange, hide = false, sign = false }: { label: string; options: [string, string][]; value: string; onChange: (value: string) => void; hide?: boolean; sign?: boolean }) {
    const colour: Record<string, string> = { residential: 'text-residential', commercial: 'text-[#c96a12]', rural: 'text-rural' };
    return <fieldset><legend className={hide ? 'sr-only' : 'mb-1.5 text-lg font-semibold'}>{label}</legend><div className="flex rounded-pill border border-line bg-[#f3f5f8] p-1">{options.map(([key, word]) => <label key={key} className="flex min-h-11 flex-1 cursor-pointer flex-col items-center justify-center rounded-pill border border-transparent px-1 font-medium text-ink-soft has-checked:border-[#1b66e0] has-checked:bg-white has-checked:font-semibold has-checked:text-[#1b66e0] has-focus-visible:outline-3 has-focus-visible:outline-action"><input type="radio" name={label} className="sr-only" checked={value === key} onChange={() => onChange(key)} />{sign && <span className={`pt-1.5 ${colour[key]}`}><KindSign kind={key} size={22} /></span>}<span className={sign ? 'pb-1.5' : ''}>{word}</span></label>)}</div></fieldset>;
}

function Pills({ label, options, value, onChange }: { label: string; options: [string, string][]; value: string; onChange: (value: string) => void }) {
    return <fieldset><legend className="mb-1.5 text-lg font-semibold">{label}</legend><div className="flex flex-wrap gap-2">{options.map(([key, word]) => <label key={key} className="flex min-h-11 min-w-13 cursor-pointer items-center justify-center rounded-pill border border-line-strong px-4 font-medium has-checked:border-action has-checked:bg-action has-checked:text-white has-focus-visible:outline-3 has-focus-visible:outline-offset-2 has-focus-visible:outline-action"><input type="radio" name={label} className="sr-only" checked={value === key} onChange={() => onChange(key)} />{word}</label>)}</div></fieldset>;
}

function Ticks({ label, all, chosen, onFlip, bad = false }: { label: string; all: string[]; chosen: string[]; onFlip: (value: string) => void; bad?: boolean }) {
    return <fieldset><legend className="mb-1.5 text-lg font-semibold">{label}</legend><div className="flex flex-wrap gap-2">{all.map((one) => <label key={one} className={`flex min-h-11 cursor-pointer items-center rounded-pill border border-line-strong px-4 has-focus-visible:outline-3 has-focus-visible:outline-offset-2 has-focus-visible:outline-action ${bad ? 'has-checked:border-bad has-checked:bg-bad has-checked:text-white has-checked:line-through' : 'has-checked:border-action has-checked:bg-action has-checked:text-white'}`}><input type="checkbox" className="sr-only" checked={chosen.includes(one)} onChange={() => onFlip(one)} />{one}</label>)}</div></fieldset>;
}

import { useEffect, useRef, useState, type ReactNode } from 'react';
import { ArrowDownUp, Building, Check, ChevronDown, CircleHelp, Funnel, House, Pin, Plus, Search, Split, Square, Tractor, X } from '@/ui/icons';
import { Toggle } from '@/ui/field';
import { PlaceBox } from '@/ui/place-box';
import { dollars, families, listed, markets, orders, sums, type Filters } from './types';

export type Place = { slug: string; label: string; school?: boolean };
const pill = 'inline-flex h-11 shrink-0 items-center gap-2 rounded-pill border border-[#d1d5db] bg-white px-3.5 text-[0.84rem] font-medium whitespace-nowrap text-[#4b5563] hover:border-[#9ca3af] hover:text-ink lg:h-8';
const red = 'inline-flex h-11 shrink-0 items-center justify-center gap-1.5 rounded-pill bg-[#dc3545] px-4 text-[0.84rem] font-semibold text-white hover:bg-[#c82333] lg:h-8';
const round = 'grid size-11 shrink-0 place-items-center rounded-pill border border-[#d1d5db] bg-white text-[#4b5563] lg:size-8.5';

/** Open or not. It closes with a press outside, or Escape. */
function useDrop() {
    const [open, setOpen] = useState(false);
    const box = useRef<HTMLDivElement>(null);
    useEffect(() => {
        if (!open) return;
        const out = (event: PointerEvent) => { if (!box.current?.contains(event.target as Node)) setOpen(false); };
        const key = (event: KeyboardEvent) => { if (event.key === 'Escape') setOpen(false); };
        document.addEventListener('pointerdown', out);
        document.addEventListener('keydown', key);
        return () => { document.removeEventListener('pointerdown', out); document.removeEventListener('keydown', key); };
    }, [open]);
    return { open, setOpen, box };
}

/** A pill with a small menu. It closes with a press outside, or Escape. */
function Drop({ label, value, wide = false, children }: { label: string; value?: string | null; wide?: boolean; children: (close: () => void) => ReactNode }) {
    const { open, setOpen, box } = useDrop();
    return (
        <div ref={box} className="relative">
            <button type="button" aria-expanded={open} onClick={() => setOpen(!open)} className={`${pill} ${value ? 'border-[#9ca3af] text-ink' : ''}`}>{label}{value && <span className="font-normal">{value}</span>}<ChevronDown size={13} aria-hidden className="text-[#9ca3af]" /></button>
            {open && <div className={`absolute top-full left-0 z-40 mt-1.5 max-h-[60dvh] overflow-y-auto rounded-lg border border-[#ddd] bg-white shadow-[0_4px_12px_#00000026] ${wide ? 'w-85 p-4' : 'min-w-44 py-1'}`}>{children(() => setOpen(false))}</div>}
        </div>
    );
}

const Choices = ({ options, value, onPick }: { options: [string, string][]; value: string; onPick: (value: string) => void }) => (
    <ul>{options.map(([key, words]) => <li key={key}><button type="button" aria-pressed={key === value} onClick={() => onPick(key)} className={`flex min-h-11 w-full items-center justify-between gap-4 px-4 text-left text-[0.82rem] hover:bg-[#f1f3f5] lg:min-h-9 ${key === value ? 'bg-[#e7f1ff] text-action' : 'text-[#2d3748]'}`}>{words}{key === value && <Check size={16} aria-hidden />}</button></li>)}</ul>
);

export function Kinds({ value, onPick, agents }: { value: string; onPick: (kinds: string[]) => void; agents: ReactNode }) {
    return <nav aria-label="Kinds of property" className="flex items-center gap-7">{families.map(([key, label, all]) => <button key={key} type="button" aria-pressed={value === key} onClick={() => onPick(all)} className={`flex min-h-11 items-center gap-2 border-b-2 px-0.5 text-[0.92rem] font-semibold ${value === key ? 'border-[#1b66e0] text-[#1b66e0]' : 'border-transparent text-ink-soft hover:text-ink'}`}><KindSign kind={key} />{label}</button>)}{agents}</nav>;
}

export const KindSign = ({ kind, size = 18 }: { kind: string; size?: number }) => { const Icon = { commercial: Building, rural: Tractor }[kind] ?? House; return <Icon size={size} aria-hidden />; };

type Props = {
    now: Filters; set: (change: Partial<Filters>) => void; places: Place[]; setPlaces: (places: Place[]) => void; school: string | null; types: string[]; features: string[]; plain: boolean; typed: string; setTyped: (value: string) => void;
    changed: boolean; onSearch: () => void; onOrder: (sort: string) => void; onRank: (match: boolean) => void; onClear: () => void; onFilters: () => void; onHelp: (what: 'snb' | 'sort') => void; view: 'split' | 'list' | 'map'; onView: ((view: 'split' | 'list' | 'map') => void) | null; bell: ReactNode;
};

/**
 * The bar of the search page. Every choice waits here until Search is pressed, so nobody leaves the page in the middle of choosing.
 * Only the order of what is already found changes at once.
 */
export function Toolbar(props: Props) {
    const { now, set, places, setPlaces, types, typed, setTyped, onSearch, view, onView } = props;
    const isRent = now.market === 'rent' || now.market === 'let';
    const money = isRent ? sums.rent : sums.sale;
    const price = now.min && now.max ? `${dollars(now.min)} - ${dollars(now.max)}` : now.min ? `From ${dollars(now.min)}` : now.max ? `Up to ${dollars(now.max)}` : null;
    const wishes = now.features ?? [];
    const flipType = (one: string) => set({ types: (now.types ?? []).includes(one) ? (now.types ?? []).filter((type) => type !== one) : [...(now.types ?? []), one], not: (now.not ?? []).filter((type) => type !== one) });
    const flipWish = (one: string) => set({ features: wishes.includes(one) ? wishes.filter((wish) => wish !== one) : [...wishes, one].slice(0, 6) });
    const order = now.sort === 'match' ? 'new' : (now.sort ?? 'new');
    const wishList = () => <div className="grid grid-cols-2 gap-1.5">{props.features.map((one) => <button key={one} type="button" aria-pressed={wishes.includes(one)} disabled={!wishes.includes(one) && wishes.length >= 6} onClick={() => flipWish(one)} className="min-h-11 rounded-control border border-line-strong px-3 text-left text-[0.82rem] disabled:opacity-40 aria-pressed:border-action aria-pressed:bg-[#eff6ff] aria-pressed:text-action lg:min-h-9">{one}</button>)}</div>;
    return (
        <section aria-label="Search" className="sticky top-0 z-30 border-b border-[#e2e8f0] bg-[#faf8f9] shadow-[0_2px_10px_#00000008]">
            <div className="mx-auto max-w-[1600px] px-3 py-2 md:px-6">
                <div className="flex items-center gap-2 lg:flex-wrap">
                    <div className="max-lg:hidden"><Drop label={orders.find(([key]) => key === order)?.[1] ?? 'Order'}>{(close) => <Choices options={orders} value={order} onPick={(sort) => { close(); props.onOrder(sort); }} />}</Drop></div>
                    <div className="flex min-w-0 flex-1 items-center rounded-pill border border-[#d1d5db] bg-white pl-1.5 focus-within:border-[#1b66e0] focus-within:shadow-[0_0_0_3px_#1b66e01f] lg:max-w-105 lg:min-w-60">
                        <div className="flex max-w-[55%] shrink-0 gap-1 overflow-x-auto [scrollbar-width:none]">{[...places.map((one): [string, () => void] => [one.label.split(' VIC ')[0] ?? one.label, () => setPlaces(places.filter((place) => place.slug !== one.slug))]), ...(props.school && now.school ? [[props.school, () => set({ school: undefined })] as [string, () => void]] : [])].map(([label, off]) => <span key={label} className="flex items-center rounded-pill bg-[#eaf1fe] pl-2.5 text-[0.75rem] font-semibold whitespace-nowrap text-[#1b66e0]">{label}<button type="button" onClick={off} aria-label={`Take off ${label}`} className="grid h-9 w-7 place-items-center lg:h-6"><X size={12} aria-hidden /></button></span>)}</div>
                        <PlaceBox<Place> label="Suburb, postcode, school or what you want" hideLabel small className="min-w-0 flex-1" value={typed} onChange={setTyped} placeholder={places.length > 0 ? 'Add another…' : 'Select Suburb or Postcode'} address="/places/suburbs?schools=1" words={(one) => one.label} onEnter={onSearch}
                            onPick={(one) => { setTyped(''); if (one.school) { set({ school: one.slug, area: undefined }); setPlaces([]); } else setPlaces([...places.filter((place) => place.slug !== one.slug), one]); }} />
                        <button type="button" onClick={onSearch} aria-label="Search" className="grid h-10 w-10 shrink-0 place-items-center text-[#6b7280] lg:h-7.5"><Search size={17} aria-hidden /></button>
                    </div>
                    <div className="contents max-lg:hidden">
                        <Drop label={markets.find(([key]) => key === now.market)?.[1] ?? 'Buy'}>{(close) => <Choices options={markets} value={now.market} onPick={(market) => { close(); set({ market, min: undefined, max: undefined, unpriced: undefined }); }} />}</Drop>
                        <Drop label="Listed" value={now.days ? `${now.days} days` : null}>{(close) => <Choices options={listed} value={now.days ? String(now.days) : ''} onPick={(days) => { close(); set({ days: Number(days) || undefined }); }} />}</Drop>
                        <Drop label={(now.types ?? []).length > 0 ? 'Property Type' : 'All Types'} value={(now.types ?? []).length > 0 ? `(${now.types?.length})` : null}>{() => <ul className="py-1"><li><Tick on={(now.types ?? []).length === 0} onFlip={() => set({ types: [] })}>All Types</Tick></li>{types.map((one) => <li key={one}><Tick on={(now.types ?? []).includes(one)} onFlip={() => flipType(one)}>{one}</Tick></li>)}</ul>}</Drop>
                        <Drop label="Price" value={price} wide>{() => <div className="grid grid-cols-2 gap-4">{(['min', 'max'] as const).map((edge) => <fieldset key={edge}><legend className="mb-1 w-full border-b border-line pb-1 text-xs font-semibold tracking-wide text-ink-soft uppercase">{edge === 'min' ? 'Min price' : 'Max price'}</legend><div className="grid max-h-72 overflow-y-auto">{[undefined, ...money].map((sum) => <button key={sum ?? 0} type="button" aria-pressed={now[edge] === sum} onClick={() => set({ [edge]: sum })} className="min-h-8 rounded px-3 text-left text-[0.82rem] hover:bg-[#e9ecef] aria-pressed:bg-action aria-pressed:text-white">{sum ? dollars(sum) : 'Any'}</button>)}</div></fieldset>)}</div>}</Drop>
                        {(['beds', 'baths', 'cars'] as const).map((key) => <Drop key={key} label={{ beds: 'Beds', baths: 'Bath', cars: 'Cars' }[key]} value={now[key] ? `${now[key]}+` : null}>{(close) => <Choices options={[['', 'Any'], ...['1', '2', '3', '4', '5'].map((count): [string, string] => [count, `${count}+`])]} value={now[key] ? String(now[key]) : ''} onPick={(count) => { close(); set({ [key]: Number(count) || undefined }); }} />}</Drop>)}
                        <button type="button" onClick={props.onFilters} className={pill}>Filters</button>
                        <button type="button" onClick={onSearch} className={`${red} ${props.changed ? 'ring-2 ring-[#dc3545]/35 ring-offset-1' : ''}`}>Search</button>
                    </div>
                    <div className="ml-auto flex items-center gap-1.5 max-lg:hidden"><Toggle on={now.snb ?? false} label="Only homes with a Socialiser Network Bonus" onChange={(snb) => set({ snb: snb || undefined })} /><span className="text-[0.82rem] font-bold">SNB</span><button type="button" onClick={() => props.onHelp('snb')} aria-label="About the Socialiser Network Bonus" className="grid size-9 place-items-center text-ink-soft"><CircleHelp size={20} aria-hidden /></button>{props.bell}</div>
                    <div className="flex gap-1.5 lg:hidden"><button type="button" onClick={props.onFilters} aria-label="Order and filters" className={round}><Funnel size={19} aria-hidden /></button>{onView && <button type="button" aria-pressed={view === 'map'} aria-label="Map" onClick={() => onView(view === 'map' ? 'split' : 'map')} className={`${round} aria-pressed:bg-[#334155] aria-pressed:text-white`}><Pin size={19} aria-hidden /></button>}</div>
                </div>
                <div className="mt-2 flex flex-wrap items-center gap-2 max-lg:hidden">
                    {Array.from({ length: 6 }, (_, index) => wishes[index]).map((wish, index) => (wish
                        ? <button key={wish} type="button" onClick={() => flipWish(wish)} aria-label={`Take off ${wish}`} className="inline-flex h-7 items-center gap-1.5 rounded-pill border border-[#cbd5e1] bg-white px-3 text-[0.75rem] font-medium">{wish}<X size={13} aria-hidden /></button>
                        : <Slot key={`empty-${index}`}>{wishList}</Slot>))}
                    <Drop label="Add up to 6 feature categories" wide>{wishList}</Drop>
                    <button type="button" disabled={wishes.length === 0} aria-pressed={now.sort === 'match'} onClick={() => props.onRank(true)} className={`${pill} disabled:opacity-45 aria-pressed:bg-[#ddf4db]`}><ArrowDownUp size={14} aria-hidden />Sort</button>
                    <button type="button" disabled={wishes.length === 0} onClick={() => props.onRank(false)} className={`${pill} disabled:opacity-45`}><Funnel size={14} aria-hidden />Filter</button>
                    <button type="button" onClick={props.onClear} className={red}><X size={13} aria-hidden />Clear all</button>
                    <button type="button" onClick={() => props.onHelp('sort')} aria-label="What is the difference between Sort and Filter?" className="grid size-9 place-items-center text-ink-soft"><CircleHelp size={20} aria-hidden /></button>
                    {onView && <div className="ml-auto flex gap-1.5">{(['list', 'split'] as const).map((one) => { const Icon = one === 'list' ? Square : Split; return <button key={one} type="button" aria-pressed={(view === 'map' ? 'split' : view) === one} aria-label={one === 'list' ? 'One home in a row, with a big map' : 'Two homes in a row, with the map'} title={one === 'list' ? 'One in a row, big map' : 'Two in a row, with the map'} onClick={() => onView(one)} className={`${round} aria-pressed:border-[#334155] aria-pressed:bg-[#334155] aria-pressed:text-white`}><Icon size={17} aria-hidden /></button>; })}</div>}
                </div>
            </div>
        </section>
    );
}

const Tick = ({ on, onFlip, children }: { on: boolean; onFlip: () => void; children: ReactNode }) => <label className="flex min-h-9 cursor-pointer items-center gap-2.5 px-4 text-[0.82rem] hover:bg-[#f1f3f5]"><input type="checkbox" checked={on} onChange={onFlip} className="size-4 accent-action" />{children}</label>;

/** An empty place for a wish, with the same list behind it. */
function Slot({ children }: { children: () => ReactNode }) {
    const { open, setOpen, box } = useDrop();
    return <div className="relative" ref={box}><button type="button" aria-expanded={open} onClick={() => setOpen(!open)} className="inline-flex h-7 min-w-17.5 items-center justify-center gap-1 rounded-pill border border-dashed border-[#cbd5e1] bg-white px-3 text-[0.78rem] text-[#64748b] hover:border-[#1b66e0] hover:text-[#1b66e0]"><Plus size={14} aria-hidden />Add</button>{open && <div className="absolute top-full left-0 z-40 mt-1.5 w-85 rounded-lg border border-[#ddd] bg-white p-4 shadow-[0_4px_12px_#00000026]">{children()}</div>}</div>;
}

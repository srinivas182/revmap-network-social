import { useEffect, useRef, useState, type ReactNode } from 'react';
import { ArrowDownUp, Building, Check, ChevronDown, CircleHelp, Funnel, House, Pin, Plus, Search, Split, Square, Tractor, X } from '@/ui/icons';
import { Toggle } from '@/ui/field';
import { PlaceBox } from '@/ui/place-box';
import { TypeGrid } from './type-grid';
import { dollars, families, floors, landSize, lands, listed, markets, marketsOf, MOST_WISHES, orders, sums, sumsFor, typesOf, type Filters } from './types';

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
function Drop({ label, value, wide = null, children }: { label: string; value?: string | null; wide?: string | null; children: (close: () => void) => ReactNode }) {
    const { open, setOpen, box } = useDrop();
    return (
        <div ref={box} className="relative">
            <button type="button" aria-expanded={open} onClick={() => setOpen(!open)} className={`${pill} ${value ? 'border-[#9ca3af] text-ink' : ''}`}>{label}{value && <span className="font-normal">{value}</span>}<ChevronDown size={13} aria-hidden className="text-[#9ca3af]" /></button>
            {open && <div className={`absolute top-full left-0 z-40 mt-1.5 max-h-[60dvh] overflow-y-auto rounded-lg border border-[#ddd] bg-white shadow-[0_4px_12px_#00000026] ${wide ?? 'min-w-44 py-1 whitespace-nowrap'}`}>{children(() => setOpen(false))}</div>}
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
    early: number; /** How many of them this person may open. */ keys: number;
    now: Filters; set: (change: Partial<Filters>) => void; places: Place[]; setPlaces: (places: Place[]) => void; school: string | null; family: string; allTypes: Record<string, string[]>; plain: boolean; typed: string; setTyped: (value: string) => void;
    changed: boolean; /** Something is chosen, so Clear all has something to clear. */ some: boolean; onSearch: () => void; onOrder: (sort: string) => void; onRank: (match: boolean) => void; onClear: () => void; onFilters: () => void; onRefine: () => void; onSnb: (on: boolean) => void; onHelp: (what: 'snb' | 'sort') => void; view: 'split' | 'list' | 'map'; onView: ((view: 'split' | 'list' | 'map') => void) | null; bell: ReactNode;
};

/**
 * The bar of the search page. Every choice waits here until Search is pressed, so nobody leaves the page in the middle of choosing.
 * Only the order of what is already found changes at once.
 */
export function Toolbar(props: Props) {
    const { now, set, places, setPlaces, family, typed, setTyped, onSearch, view, onView } = props;
    const isRent = now.market === 'rent' || now.market === 'let';
    const money = isRent ? sums.rent : sums.sale;
    const wishes = now.features ?? [];
    const types = typesOf(family, props.allTypes);
    const picked = types.filter(([, all]) => all.some((one) => (now.types ?? []).includes(one)));
    const range = (low: number | undefined, high: number | undefined, say: (value: number) => string) => (low && high ? `${say(low)} - ${say(high)}` : low ? `From ${say(low)}` : high ? `Up to ${say(high)}` : null);
    const order = now.sort === 'match' ? 'new' : (now.sort ?? 'new');
    return (
        <section aria-label="Search" className="sticky top-0 z-30 border-b border-[#e2e8f0] bg-[#faf8f9] shadow-[0_2px_10px_#00000008]">
            <div className="mx-auto max-w-[1600px] px-3 py-2 md:px-6">
                <div className="flex items-center gap-2 lg:flex-wrap">
                    <div className="max-lg:hidden"><Drop label={now.early && order === 'new' ? 'Early Access' : (orders.find(([key]) => key === order)?.[1] ?? 'Order')}>{(close) => <Choices options={props.early > 0 ? [...orders, ['early', props.keys > 0 ? `Early Access (${props.keys})` : 'Early Access']] : orders} value={now.early && order === 'new' ? 'early' : order} onPick={(sort) => { close(); props.onOrder(sort); }} />}</Drop></div>
                    <div className="flex min-w-0 flex-1 items-center rounded-pill border border-[#d1d5db] bg-white pl-1.5 focus-within:border-[#1b66e0] focus-within:shadow-[0_0_0_3px_#1b66e01f] lg:max-w-105 lg:min-w-60">
                        <div className="flex max-w-[55%] shrink-0 gap-1 overflow-x-auto [scrollbar-width:none]">{[...places.map((one): [string, () => void] => [one.label.replace(/,? (VIC|NSW|QLD|WA|SA|TAS|ACT|NT) \d{4}$/, ''), () => setPlaces(places.filter((place) => place.slug !== one.slug))]), ...(props.school && now.school ? [[props.school, () => set({ school: undefined })] as [string, () => void]] : [])].map(([label, off]) => <span key={label} className="flex items-center rounded-pill bg-[#eaf1fe] pl-2.5 text-[0.75rem] font-semibold whitespace-nowrap text-[#1b66e0]">{label}<button type="button" onClick={off} aria-label={`Take off ${label}`} className="grid h-9 w-7 place-items-center lg:h-6"><X size={12} aria-hidden /></button></span>)}</div>
                        <PlaceBox<Place> label="Suburb, postcode, school or what you want" hideLabel small className="min-w-0 flex-1" value={typed} onChange={setTyped} placeholder={places.length > 0 ? 'Add another…' : 'Select Suburb or Postcode'} address="/places/suburbs?schools=1" words={(one) => one.label} onEnter={onSearch}
                            onPick={(one) => { setTyped(''); if (one.school) { set({ school: one.slug, area: undefined }); setPlaces([]); } else setPlaces([...places.filter((place) => place.slug !== one.slug), one]); }} />
                        <button type="button" onClick={onSearch} aria-label="Search" className="grid h-10 w-10 shrink-0 place-items-center text-[#6b7280] lg:h-7.5"><Search size={17} aria-hidden /></button>
                    </div>
                    <div className="contents max-lg:hidden">
                        <Drop label={markets.find(([key]) => key === now.market)?.[1] ?? 'Buy'}>{(close) => <Choices options={marketsOf(family)} value={now.market} onPick={(market) => { close(); set({ market, min: undefined, max: undefined, unpriced: undefined }); }} />}</Drop>
                        <Drop label="Listed" value={now.days ? `${now.days} days` : null}>{(close) => <Choices options={listed} value={now.days ? String(now.days) : ''} onPick={(days) => { close(); set({ days: Number(days) || undefined }); }} />}</Drop>
                        <Drop label={picked.length === 1 ? (picked[0]?.[0] ?? '') : picked.length > 1 ? 'Property Type' : 'All Types'} value={picked.length > 1 ? `(${picked.length})` : null} wide="w-140 p-4">{() => <TypeGrid options={types} chosen={now.types ?? []} onChange={(all) => set({ types: all, not: (now.not ?? []).filter((one) => !all.includes(one)) })} />}</Drop>
                        <Between label="Price" low="min" high="max" all={money} now={now} set={set} say={dollars} value={range(now.min, now.max, dollars)} />
                        {family === 'commercial' && <Between label="Floor area" low="floor" high="floormax" all={floors} now={now} set={set} say={landSize} value={range(now.floor, now.floormax, landSize)} />}
                        {family !== 'residential' && <Between label="Land" low="land" high="landmax" all={lands} now={now} set={set} say={landSize} value={range(now.land, now.landmax, landSize)} />}
                        {family !== 'commercial' && (['beds', 'baths', 'cars'] as const).map((key) => <Count key={key} name={key} now={now} set={set} />)}
                        <button type="button" onClick={props.onFilters} className={pill}>Filters</button>
                        <button type="button" onClick={onSearch} className={`${red} ${props.changed ? 'ring-2 ring-[#dc3545]/35 ring-offset-1' : ''}`}>Search</button>
                    </div>
                    <div className="ml-auto flex items-center gap-1.5 max-lg:hidden"><Toggle on={now.snb ?? false} label="Only homes with a Socialiser Network Bonus" onChange={props.onSnb} /><span className="text-[0.82rem] font-bold">SNB only</span><button type="button" onClick={() => props.onHelp('snb')} aria-label="About the Socialiser Network Bonus" className="grid size-9 place-items-center text-ink-soft"><CircleHelp size={20} aria-hidden /></button>{props.bell}</div>
                    <div className="flex gap-1.5 lg:hidden"><button type="button" onClick={props.onFilters} aria-label="Order and filters" className={round}><Funnel size={19} aria-hidden /></button>{onView && <button type="button" aria-pressed={view === 'map'} aria-label="Map" onClick={() => onView(view === 'map' ? 'split' : 'map')} className={`${round} aria-pressed:bg-[#334155] aria-pressed:text-white`}><Pin size={19} aria-hidden /></button>}</div>
                </div>
                <div className="mt-2 flex flex-wrap items-center gap-2 max-lg:hidden">
                    {Array.from({ length: MOST_WISHES }, (_, index) => wishes[index]).map((wish, index) => (wish
                        ? <button key={wish} type="button" onClick={() => set({ features: wishes.filter((one) => one !== wish) })} aria-label={`Take off ${wish}`} className="inline-flex h-7 items-center gap-1.5 rounded-pill border border-[#3fae49] bg-[#b9f3b4] px-3 text-[0.75rem] font-medium">{wish}<X size={13} aria-hidden /></button>
                        : <button key={`empty-${index}`} type="button" onClick={props.onRefine} className="inline-flex h-7 min-w-17.5 items-center justify-center gap-1 rounded-pill border border-dashed border-[#cbd5e1] bg-white px-3 text-[0.78rem] text-[#64748b] hover:border-[#1b66e0] hover:text-[#1b66e0]"><Plus size={14} aria-hidden />Add</button>))}
                    <button type="button" onClick={props.onRefine} className={pill}>Add up to 6 feature categories<ChevronDown size={13} aria-hidden className="text-[#9ca3af]" /></button>
                    <button type="button" disabled={wishes.length === 0} aria-pressed={now.sort === 'match'} onClick={() => props.onRank(true)} className={`${pill} disabled:opacity-45 aria-pressed:bg-[#ddf4db]`}><ArrowDownUp size={14} aria-hidden />Sort</button>
                    <button type="button" disabled={wishes.length === 0} aria-pressed={wishes.length > 0 && now.sort !== 'match'} onClick={() => props.onRank(false)} className={`${pill} disabled:opacity-45 aria-pressed:bg-[#ddf4db]`}><Funnel size={14} aria-hidden />Filter</button>
                    <button type="button" disabled={!props.some} onClick={props.onClear} className={props.some ? red : `${pill} disabled:opacity-45`}><X size={13} aria-hidden />Clear all</button>
                    <button type="button" onClick={() => props.onHelp('sort')} aria-label="What is the difference between Sort and Filter?" className="grid size-9 place-items-center text-ink-soft"><CircleHelp size={20} aria-hidden /></button>
                    {onView && <div className="ml-auto flex gap-1.5">{(['list', 'split'] as const).map((one) => { const Icon = one === 'list' ? Square : Split; return <button key={one} type="button" aria-pressed={(view === 'map' ? 'split' : view) === one} aria-label={one === 'list' ? 'One home in a row, with a big map' : 'Two homes in a row, with the map'} title={one === 'list' ? 'One in a row, big map' : 'Two in a row, with the map'} onClick={() => onView(one)} className={`${round} aria-pressed:border-[#334155] aria-pressed:bg-[#334155] aria-pressed:text-white`}><Icon size={17} aria-hidden /></button>; })}</div>}
                </div>
                {wishes.length > 0 && !now.some && <p role="status" className="pb-2 text-[0.82rem] text-ink-soft">{now.sort === 'match' ? 'Sort is on: every home shows, and the ones with most of your features come first.' : 'Filter is on: only homes that have all of your features show.'}</p>}
            </div>
        </section>
    );
}

type Edge = 'min' | 'max' | 'land' | 'landmax' | 'floor' | 'floormax';

/** From and up to. Each side offers only what still makes sense beside the other. */
function Between({ label, value, low, high, all, now, set, say }: { label: string; value: string | null; low: Edge; high: Edge; all: number[]; now: Filters; set: (change: Partial<Filters>) => void; say: (value: number) => string }) {
    return <Drop label={label} value={value} wide="w-85 p-4">{() => <div className="grid grid-cols-2 gap-4">{([['min', low, high], ['max', high, low]] as const).map(([edge, mine, other]) => <fieldset key={edge}><legend className="mb-1 w-full border-b border-line pb-1 text-xs font-semibold tracking-wide text-ink-soft uppercase">{edge === 'min' ? 'Min' : 'Max'} {label.toLowerCase()}</legend><div className="grid max-h-72 overflow-y-auto">{[undefined, ...sumsFor(all, edge, now[other], now[mine])].map((sum) => <button key={sum ?? 0} type="button" aria-pressed={now[mine] === sum} onClick={() => set({ [mine]: sum })} className="min-h-8 rounded px-3 text-left text-[0.82rem] hover:bg-[#e9ecef] aria-pressed:bg-action aria-pressed:text-white">{sum ? say(sum) : 'Any'}</button>)}</div></fieldset>)}</div>}</Drop>;
}

/** Beds, baths and cars: this many or more, or exactly this many. */
function Count({ name, now, set }: { name: 'beds' | 'baths' | 'cars'; now: Filters; set: (change: Partial<Filters>) => void }) {
    const isExact = (now.exact ?? []).includes(name);
    const [exact, setExact] = useState(isExact);
    const put = (value: number | undefined, on: boolean) => set({ [name]: value, exact: [...(now.exact ?? []).filter((one) => one !== name), ...(on && value ? [name] : [])] });
    return <Drop label={{ beds: 'Beds', baths: 'Bath', cars: 'Cars' }[name]} value={now[name] ? `${now[name]}${isExact ? '' : '+'}` : null}>{(close) => <><div role="group" aria-label="Range or exact" className="m-2 grid grid-cols-2 rounded-control bg-[#f1f3f5] p-1">{[false, true].map((on) => <button key={String(on)} type="button" aria-pressed={exact === on} onClick={() => { setExact(on); if (now[name]) put(now[name], on); }} className="min-h-8 rounded px-3 text-[0.82rem] font-medium aria-pressed:bg-white aria-pressed:text-action aria-pressed:shadow">{on ? 'Exact' : 'Range'}</button>)}</div><Choices options={[['', 'Any'], ...['1', '2', '3', '4', '5'].map((count): [string, string] => [count, exact ? count : `${count}+`])]} value={now[name] ? String(now[name]) : ''} onPick={(count) => { close(); put(Number(count) || undefined, exact); }} /></>}</Drop>;
}

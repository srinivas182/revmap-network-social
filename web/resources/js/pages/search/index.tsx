import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { Bell, ChevronRight, Search, Sparkles, X } from '@/ui/icons';
import { Fragment, lazy, Suspense, useEffect, useState } from 'react';
import { formatNumber } from '@/lib/format';
import { fetchMap, type MapSpec } from '@/lib/map';
import { Button, ButtonLink } from '@/ui/button';
import { Notice } from '@/ui/card';
import { Dialog } from '@/ui/dialog';
import { SelectField, TextField } from '@/ui/field';
import { Toast } from '@/ui/toast';
import { SiteFooter } from '@/ui/public/site-footer';
import { AskSre } from '@/ui/public/ask-sre';
import { SiteHeader } from '@/ui/public/site-header';
import { OpensOn } from '@/pages/boosts/early-homes';
import { ComingSoon } from './coming-soon';
import { FilterPanel } from './filter-panel';
import { FeaturedHome } from './featured';
import { CompareTray } from './compare-tray';
import { Banner, type SiteBanner } from '@/ui/public/banner';
import { HomeCard } from './home-card';
import { QuickFilters } from './quick-filters';
import { Refine } from './refine';
import { SnbWindow } from './snb-window';
import { Kinds, Toolbar, type Place } from './toolbar';
import { families, familyOf, landSize, markets, toQuery, type Card, type FeatureGroup, type Filters } from './types';

const mapCode = () => import('./home-map');
const HomeMap = lazy(mapCode);
type Props = {
    filters: Filters; featured: Card | null; homes: Card[]; total: number; early: number; soon: { id: number | null; suburb: string; state: string; beds: number | null; opens: string }[]; keys: number; days: Record<string, { opens: string; members: string | null }>; countTo: number; page: number; perPage: number; unpriced: number; places: Place[]; name: string; types: Record<string, string[]>; groups: FeatureGroup[]; spots: Record<string, [number, number]>;
    banners: SiteBanner[]; saved: number[]; edges: number[] | null; map: MapSpec | null; plain: boolean; alerts: boolean; often: Record<string, string>; school: { name: string; slug: string; zoned: boolean } | null; heard: { typed: string; left: string[]; ai: boolean } | null; auth: { user: unknown };
};

export default function SearchPage(props: Props) {
    // A new search is a new start for everything someone was choosing.
    // Moving the map only changes which homes are in sight, so the page stays.
    return <Page key={toQuery({ ...props.filters, box: undefined })} {...props} />;
}

function Page(props: Props) {
    const { filters, featured, homes, total, countTo, page, perPage, unpriced, name, map, plain, alerts, heard, school, auth } = props;
    const hasAgents = (usePage().props as unknown as { site: boolean }).site;
    const [typed, setTyped] = useState('');
    const [now, setNow] = useState<Filters>(filters);
    const [places, setPlaces] = useState<Place[]>(props.places);
    const [open, setOpen] = useState<'filters' | 'quick' | 'refine' | 'save' | 'snb' | 'sort' | null>(null);
    const [view, setView] = useState<'split' | 'list' | 'map'>('split');
    // The map draws itself in the browser only.
    const [isHere, setIsHere] = useState(false);
    // Only beside the map a press on a card shows the home there. On a phone it opens the page.
    const [isWide, setIsWide] = useState(false);
    useEffect(() => { const timer = setTimeout(() => { setIsHere(true); setIsWide(window.matchMedia('(min-width: 64rem)').matches); }, 0); return () => clearTimeout(timer); }, []);
    // The code of the map comes while the page still draws itself.
    useEffect(() => { if (map) void mapCode().then(() => fetchMap()); }, [map]);
    // What the window of features works on: the bar, or what was chosen in the filters of a phone.
    const [refined, setRefined] = useState<Filters | null>(null);
    const [picked, setPicked] = useState<{ id: number; at: [number, number] } | null>(null);
    const [fit, setFit] = useState(0);
    // One window can open the next one, so a window only closes itself.
    const closed = (which: typeof open) => () => setOpen((now) => (now === which ? null : now));
    const set = (change: Partial<Filters>) => setNow((old) => ({ ...old, ...change }));
    const chosen: Filters = { ...now, places: places.map((one) => one.slug), area: places.length > props.places.length ? undefined : now.area, box: places.length > props.places.length ? undefined : filters.box };
    const visit = (next: Partial<Filters>, more: Record<string, number> = {}) => router.get(`/search?${toQuery({ ...next, some: undefined }, more)}`, {}, { preserveScroll: Object.keys(more).length === 0 });
    const go = (change: Partial<Filters>, more: Record<string, number> = {}) => visit({ ...filters, ...change }, more);
    const inSight = (box: string | undefined) => router.get(`/search?${toQuery({ ...filters, box })}`, {}, { preserveScroll: true, preserveState: true, replace: true, only: ['filters', 'homes', 'days', 'featured', 'total', 'unpriced', 'page', 'spots', 'offering', 'saved', 'name'] });
    const search = () => {
        if (typed.trim() === '') { visit(chosen); return; }
        if (plain) router.post('/search/words', { words: typed }); else visit(chosen);
    };
    const without = (key: 'places' | 'kinds' | 'types' | 'not' | 'features' | 'words', value: string) => go({ [key]: (filters[key] ?? []).filter((one) => one !== value) });
    const count = total > countTo ? `${formatNumber(countTo)}+` : formatNumber(total);
    const family = familyOf(now.kinds);
    // The search without one filter: what Clear all goes back to.
    const plainly: Partial<Filters> = { market: filters.market, kinds: filters.kinds, early: filters.early };
    // What the bar does not show by itself. The rest stands in its own pill.
    const chips: [string, () => void][] = [
        ...(filters.early ? [['Early Access', () => go({ early: undefined })] as [string, () => void]] : []),
        ...(filters.not ?? []).map((one): [string, () => void] => [`No ${one}`, () => without('not', one)]), ...(filters.unpriced ? [['No price given', () => go({ unpriced: undefined })] as [string, () => void]] : []),
        ...(filters.land || filters.landmax ? [[`Land ${filters.land && filters.landmax ? `${landSize(filters.land)} to ${landSize(filters.landmax)}` : filters.land ? `${landSize(filters.land)} or more` : `up to ${landSize(filters.landmax ?? 0)}`}`, () => go({ land: undefined, landmax: undefined })] as [string, () => void]] : []),
        ...(filters.floor || filters.floormax ? [[`Floor ${filters.floor && filters.floormax ? `${landSize(filters.floor)} to ${landSize(filters.floormax)}` : filters.floor ? `${landSize(filters.floor)} or more` : `up to ${landSize(filters.floormax ?? 0)}`}`, () => go({ floor: undefined, floormax: undefined })] as [string, () => void]] : []),
        ...(filters.age ? [[filters.age === 'new' ? 'New property' : 'Established property', () => go({ age: undefined })] as [string, () => void]] : []), ...(filters.method ? [[filters.method === 'auction' ? 'Auction' : 'Private treaty sale', () => go({ method: undefined })] as [string, () => void]] : []), ...(filters.firm ? [['Not under offer', () => go({ firm: undefined })] as [string, () => void]] : []),
        ...(filters.box ? [['This part of the map', () => { setFit(fit + 1); inSight(undefined); }] as [string, () => void]] : []), ...(filters.words ?? []).map((one): [string, () => void] => [`Mentions “${one}”`, () => without('words', one)]),
        ...(filters.visits ? [['Open in 7 days', () => go({ visits: undefined })] as [string, () => void]] : []), ...(filters.area ? [['My drawn area', () => go({ area: undefined })] as [string, () => void]] : []),
    ];
    // When nothing fits, the pills of the bar can be taken off too, the narrowest first.
    const bar: [string, () => void][] = [
        ...(filters.features ?? []).map((one): [string, () => void] => [one, () => without('features', one)]), ...(filters.beds ? [[`${filters.beds}+ beds`, () => go({ beds: undefined })] as [string, () => void]] : []),
        ...(filters.max ? [[`up to $${formatNumber(filters.max)}`, () => go({ max: undefined })] as [string, () => void]] : []), ...(filters.types ?? []).map((one): [string, () => void] => [one, () => without('types', one)]),
    ];
    const isSplit = map !== null && view === 'split';
    // One home in each row leaves the most room for the map.
    const isSingle = map !== null && view === 'list';
    const trail = [families.find(([key]) => key === familyOf(filters.kinds))?.[1] ?? '', markets.find(([key]) => key === filters.market)?.[1] ?? '', ...props.places.slice(0, 2).map((one) => one.label.split(',')[0] ?? one.label), ...(school ? [school.name] : [])];
    // One after each six homes, or after the last one of a short list.
    const bannerAfter = (at: number) => ((at + 1) % 6 === 0 ? props.banners[(at + 1) / 6 - 1] : homes.length < 6 && at === homes.length - 1 ? props.banners[0] : undefined);
    return (
        <div className="min-h-dvh bg-surface">
            <Head title={name}><meta name="robots" content="noindex" /></Head>
            <SiteHeader middle={<Kinds value={family} onPick={(kinds) => visit({ ...chosen, kinds, types: [], not: [], floor: undefined, floormax: undefined, box: undefined, ...(familyOf(kinds) === 'rural' && (chosen.market === 'rent' || chosen.market === 'let') ? { market: 'buy' } : {}), ...(familyOf(kinds) === 'commercial' ? { beds: undefined, baths: undefined, cars: undefined, exact: undefined } : {}) })} agents={hasAgents ? <Link href="/agents" className="flex min-h-11 items-center gap-2 text-[0.92rem] font-semibold text-ink-soft hover:text-ink"><Search size={18} aria-hidden />Compare Agents</Link> : null} />} />
            <Toolbar now={now} set={set} places={places} setPlaces={setPlaces} school={school?.name ?? null} family={family} allTypes={props.types} plain={plain} typed={typed} setTyped={setTyped} changed={toQuery(chosen) !== toQuery(filters) || typed.trim() !== ''} some={typed.trim() !== '' || [filters, chosen].some((one) => toQuery({ ...one, sort: undefined, some: undefined }) !== toQuery(plainly))} onSearch={search} early={props.early} keys={props.keys} onOrder={(sort) => sort === 'early' ? visit({ ...chosen, early: true, sort: undefined, box: undefined }) : go({ sort: sort === 'new' ? undefined : sort })}
                onRank={(match) => visit({ ...chosen, sort: match ? 'match' : chosen.sort === 'match' ? undefined : chosen.sort })} onClear={() => { setTyped(''); visit(plainly); }} onFilters={() => setOpen(window.matchMedia('(min-width: 64rem)').matches ? 'quick' : 'filters')} onRefine={() => { setRefined(null); setOpen('refine'); }} onSnb={(snb) => visit({ ...chosen, snb: snb || undefined })} onHelp={setOpen} view={view} onView={map ? setView : null}
                bell={alerts && !filters.early && <button type="button" onClick={() => (auth.user ? setOpen('save') : router.visit('/login'))} aria-label="Alert me about new homes" title="Alert me about new homes" className="grid size-9 place-items-center rounded-pill border border-[#d1d5db] bg-white hover:border-[#dc3545] hover:text-[#dc3545]"><Bell size={18} aria-hidden /></button>} />
            <main className="mx-auto max-w-[1600px] px-4 pb-8 md:px-6">
                {heard && <div className="mt-4"><Notice tone={heard.left.length > 0 && !heard.ai ? 'warn' : 'info'}>{heard.ai && <Sparkles size={18} aria-hidden className="mr-1.5 inline" />}This is what we understood. Change it in the bar above, then press Search.{heard.left.length > 0 && !heard.ai && <> We could not use: <strong>{heard.left.join(', ')}</strong>.</>}</Notice></div>}
                {school && !school.zoned && <p className="mt-4 text-ink-soft">Within 2 km of {school.name}. We do not have its zone, or it has none.</p>}
                <h1 className="sr-only">{name}</h1>
                {filters.early && <div className="mt-4"><Notice><strong>Early Access.</strong> You see these homes before everyone else. <Link href="/early" className="inline-flex min-h-11 items-center font-semibold underline">My membership</Link></Notice></div>}
                <div className={isSplit ? 'lg:grid lg:grid-cols-[1fr_31rem] lg:gap-5' : isSingle ? 'lg:grid lg:grid-cols-[27rem_1fr] lg:gap-5' : ''}>
                    <div className="min-w-0">
                        <div className="flex flex-wrap items-center gap-x-4 gap-y-1 py-3">
                            <ol className="flex flex-wrap items-center text-[0.85rem] text-ink-soft">{trail.filter(Boolean).map((one, index) => <li key={one} className="flex items-center">{index > 0 && <ChevronRight size={13} aria-hidden className="mx-1.5" />}{one}</li>)}</ol>
                            <p aria-live="polite" className="mx-auto text-[0.9rem] font-semibold">{count} {total === 1 ? 'property' : 'properties'}</p>
                            {alerts && !filters.early && <button type="button" onClick={() => (auth.user ? setOpen('save') : router.visit('/login'))} className="flex min-h-11 items-center gap-2 font-semibold text-action-dark lg:hidden"><Bell size={18} aria-hidden />Alert me</button>}
                            <div className="max-sm:hidden"><Pages page={page} last={Math.min(100, Math.ceil(total / perPage))} more={total > countTo} go={(to) => go({}, { page: to })} /></div>
                        </div>
                        {chips.length > 0 && <ul aria-label="Chosen filters" className="mb-3 flex flex-wrap gap-2">{chips.map(([label, off]) => <li key={label}><button type="button" onClick={off} aria-label={`Take off ${label}`} className="flex min-h-11 items-center gap-2 rounded-pill bg-[#eaf1fe] px-4 font-semibold text-[#1b66e0] lg:min-h-8 lg:text-[0.8rem]">{label}<X size={14} aria-hidden /></button></li>)}</ul>}
                        <div className={view === 'map' ? 'max-lg:hidden' : ''}>
                            {filters.some && homes.length > 0 && <div className="mb-4"><Notice><strong className="block">No home has all {filters.features?.length} features.</strong>These have some of them, the ones with most first. The green signs show which. <button type="button" onClick={() => setOpen('refine')} className="min-h-11 font-semibold underline">Change the features</button></Notice></div>}
                            {homes.length === 0 && <Nothing chips={[...bar, ...chips]} alerts={alerts && !filters.early} all={() => visit({ market: filters.market, early: filters.early })} />}
                            <ComingSoon homes={props.soon} />
                            {featured && <section aria-label="Featured" className="mb-4"><FeaturedHome home={featured} /></section>}
                            <ul className={`grid grid-flow-row-dense gap-4 *:min-w-0 sm:grid-cols-2 ${isSplit ? '' : isSingle ? 'lg:grid-cols-1' : 'lg:grid-cols-3'}`}>{homes.map((home, at) => <Fragment key={home.id}><li className={`flex flex-col ${home.large && isSplit ? 'sm:col-span-full' : ''} ${home.small ? 'self-start' : ''}`}><div className="flex-1"><HomeCard home={home} wide={isSplit && home.large} secret={!!filters.early} snb={!!chosen.snb} saved={props.saved.includes(home.id)} picked={picked?.id === home.id} onPick={isWide && map && props.spots[home.id] ? () => setPicked({ id: home.id, at: props.spots[home.id] as [number, number] }) : undefined} /></div>{props.days[home.id] && <OpensOn opens={props.days[home.id]?.opens ?? null} members={props.days[home.id]?.members ?? null} />}</li>{bannerAfter(at) && <li className="col-span-full"><Banner banner={bannerAfter(at)} /></li>}</Fragment>)}</ul>
                            {unpriced > 0 && <div className="mt-6 flex flex-wrap items-center justify-between gap-3 rounded-card border border-line bg-surface p-4 sm:p-5"><p><strong className="block text-lg">{unpriced > countTo ? `${formatNumber(countTo)}+` : unpriced} more {unpriced === 1 ? 'home gives' : 'homes give'} no price</strong><span className="text-ink-soft">They fit everything else. We keep them apart, so your price always holds.</span></p><ButtonLink look="line" href={`/search?${toQuery({ ...filters, unpriced: true })}`}>See them</ButtonLink></div>}
                            <div className="mt-7 flex justify-center"><Pages page={page} last={Math.min(100, Math.ceil(total / perPage))} more={total > countTo} go={(to) => go({}, { page: to })} /></div>
                        </div>
                    </div>
                    {map && isHere && <div className={view === 'map' ? 'h-[70dvh] lg:sticky lg:top-32 lg:mt-3 lg:h-[calc(100dvh-9rem)]' : 'max-lg:hidden lg:sticky lg:top-32 lg:mt-3 lg:h-[calc(100dvh-9rem)]'}><Suspense key={`${view === 'list' ? 'wide' : 'side'}-${fit}`} fallback={<div className="grid h-full place-items-center rounded-card border border-line bg-canvas text-ink-soft">Opening the map</div>}><HomeMap map={map} filters={filters} edges={props.edges} picked={picked} onSight={inSight} onArea={(area) => go({ area, places: area ? undefined : filters.places })} /></Suspense></div>}
                </div>
            </main>
            <SiteFooter />
            <Toast message={null} visit="search" />
            <AskSre />
            <CompareTray />
            <Dialog title="Advanced Filters" open={open === 'filters'} onClose={closed('filters')}><FilterPanel early={props.early} keys={props.keys} filters={refined ?? chosen} types={props.types} onRefine={(next) => { setRefined(next); setOpen('refine'); }} onHelp={() => setOpen('snb')} onDone={(next) => { setOpen(null); visit(next); }} /></Dialog>
            <Dialog title="Tell me about new homes" open={open === 'save'} onClose={closed('save')}><SaveSearch name={name} filters={filters} often={props.often} done={() => setOpen(null)} /></Dialog>
            <Dialog title="Filters" open={open === 'quick'} onClose={closed('quick')}><QuickFilters filters={chosen} family={family} onDone={(next) => { setOpen(null); visit(next); }} /></Dialog>
            <Dialog wide title="Refine Your Search" open={open === 'refine'} onClose={closed('refine')}><Refine filters={refined ?? chosen} groups={props.groups.filter((one) => one.label !== 'Commercial' || (refined ?? chosen).kinds?.some((kind) => ['commercial', 'business'].includes(kind)))} onDone={(features) => { setOpen(null); visit({ ...(refined ?? chosen), features, sort: chosen.sort === 'match' ? undefined : chosen.sort }); }} /></Dialog>
            <Dialog title="Socialiser Network Bonus" open={open === 'snb'} onClose={closed('snb')}><SnbWindow onClose={() => setOpen(null)} /></Dialog>
            <Dialog title="Sort or Filter" open={open === 'sort'} onClose={closed('sort')}><p><strong>Sort</strong> shows every property, and puts the best match with your features first.</p><p className="mt-3"><strong>Filter</strong> hides properties that do not have all of your features.</p></Dialog>
        </div>
    );
}

function Nothing({ chips, alerts, all }: { chips: [string, () => void][]; alerts: boolean; all: () => void }) {
    const waiting = (usePage().props as { waiting?: boolean }).waiting;
    return <div className="mt-6 rounded-card border border-line bg-surface p-6 text-center"><p className="text-xl font-semibold">No home fits all of this today</p><p className="mx-auto mt-1 max-w-md text-ink-soft">{chips.length > 0 ? 'Take one filter off, and see what changes.' : 'New homes come every day.'}{alerts && ' Or press Alert me, and we email you when one comes.'}</p><div className="mt-4 flex flex-wrap justify-center gap-2">{chips.slice(0, 4).map(([label, off]) => <Button key={label} look="line" onClick={off}><X size={16} aria-hidden />{label}</Button>)}<Button onClick={all}>See all homes</Button></div>{waiting && <p className="mt-4 text-ink-soft">We open area by area. <Link href="/waiting" className="font-medium text-action-dark hover:underline">Tell me when you open near me</Link></p>}</div>;
}

function Pages({ page, last, more, go }: { page: number; last: number; more: boolean; go: (page: number) => void }) {
    if (last <= 1 && page === 1) return null;
    const near = [...new Set([1, page - 1, page, page + 1, ...(more ? [] : [last])])].filter((one) => one >= 1 && (more || one <= last));
    const box = 'grid h-11 min-w-11 place-items-center rounded-[7px] border border-line px-2 text-[0.85rem] font-semibold text-[#1b66e0] disabled:text-ink-soft disabled:opacity-50 lg:h-8 lg:min-w-8';
    return <nav aria-label="Pages" className="flex items-center gap-1.5"><button type="button" className={box} disabled={page <= 1} onClick={() => go(page - 1)} aria-label="Page before"><ChevronRight size={15} aria-hidden className="rotate-180" /></button>{near.map((one, index) => <span key={one} className="contents">{index > 0 && one - (near[index - 1] ?? 0) > 1 && <span aria-hidden className="text-ink-soft">…</span>}<button type="button" aria-current={one === page ? 'page' : undefined} onClick={() => go(one)} className={`${box} aria-[current]:border-[#1b66e0] aria-[current]:bg-[#1b66e0] aria-[current]:text-white`}>{one}</button></span>)}<button type="button" className={box} disabled={!more && page >= last} onClick={() => go(page + 1)} aria-label="Next page"><ChevronRight size={15} aria-hidden /></button></nav>;
}

function SaveSearch({ name, filters, often, done }: { name: string; filters: Filters; often: Record<string, string>; done: () => void }) {
    const form = useForm({ name, often: 'instant', filters });
    return <form className="space-y-4" onSubmit={(event) => { event.preventDefault(); form.post('/saved/searches', { preserveScroll: true, preserveState: true, onSuccess: done }); }}><TextField label="Name" required maxLength={120} value={form.data.name} onChange={(event) => form.setData('name', event.target.value)} error={form.errors.name} /><SelectField label="Email me" options={Object.entries(often).map(([value, label]) => ({ value, label }))} value={form.data.often} onChange={(event) => form.setData('often', event.target.value)} error={form.errors.often} /><p className="text-ink-soft">Each home comes once. Stop any time with one press in the email.</p><Button type="submit" busy={form.processing} className="w-full">Save</Button></form>;
}

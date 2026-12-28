import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { Bell, ChevronRight, Search, Sparkles, X } from '@/ui/icons';
import { lazy, Suspense, useEffect, useState, type ReactNode } from 'react';
import { formatNumber } from '@/lib/format';
import type { MapSpec } from '@/lib/map';
import { Button, ButtonLink } from '@/ui/button';
import { Notice } from '@/ui/card';
import { Dialog } from '@/ui/dialog';
import { SelectField, TextField } from '@/ui/field';
import { SiteFooter } from '@/ui/public/site-footer';
import { AskSre } from '@/ui/public/ask-sre';
import { SiteHeader } from '@/ui/public/site-header';
import { FilterPanel } from './filter-panel';
import { FeaturedHome } from './featured';
import { HomeCard } from './home-card';
import { Kinds, Toolbar, type Place } from './toolbar';
import { families, familyOf, landSize, markets, toQuery, type Card, type Filters } from './types';

const HomeMap = lazy(() => import('./home-map'));
type Props = {
    filters: Filters; featured: Card | null; homes: Card[]; total: number; countTo: number; page: number; perPage: number; unpriced: number; places: Place[]; name: string; types: Record<string, string[]>; features: string[];
    saved: number[]; map: MapSpec | null; plain: boolean; alerts: boolean; often: Record<string, string>; school: { name: string; slug: string; zoned: boolean } | null; heard: { typed: string; left: string[]; ai: boolean } | null; auth: { user: unknown };
};

export default function SearchPage(props: Props) {
    // A new search is a new start for everything someone was choosing.
    return <Page key={toQuery(props.filters)} {...props} />;
}

function Page(props: Props) {
    const { filters, featured, homes, total, countTo, page, perPage, unpriced, name, map, plain, alerts, heard, school, auth } = props;
    const hasAgents = (usePage().props as unknown as { site: boolean }).site;
    const [typed, setTyped] = useState('');
    const [now, setNow] = useState<Filters>(filters);
    const [places, setPlaces] = useState<Place[]>(props.places);
    const [open, setOpen] = useState<'filters' | 'save' | 'compare' | 'snb' | 'sort' | null>(null);
    const [view, setView] = useState<'split' | 'list' | 'map'>('split');
    // The map draws itself in the browser only.
    const [isHere, setIsHere] = useState(false);
    useEffect(() => { const timer = setTimeout(() => setIsHere(true), 0); return () => clearTimeout(timer); }, []);
    const [compared, setCompared] = useState<Card[]>([]);
    const set = (change: Partial<Filters>) => setNow((old) => ({ ...old, ...change }));
    const chosen: Filters = { ...now, places: places.map((one) => one.slug), area: places.length > props.places.length ? undefined : now.area };
    const visit = (next: Partial<Filters>, more: Record<string, number> = {}) => router.get(`/search?${toQuery(next, more)}`, {}, { preserveScroll: Object.keys(more).length === 0 });
    const go = (change: Partial<Filters>, more: Record<string, number> = {}) => visit({ ...filters, ...change }, more);
    const search = () => {
        if (typed.trim() === '') { visit(chosen); return; }
        if (plain) router.post('/search/words', { words: typed }); else visit(chosen);
    };
    const without = (key: 'places' | 'kinds' | 'types' | 'not' | 'features' | 'words', value: string) => go({ [key]: (filters[key] ?? []).filter((one) => one !== value) });
    const count = total > countTo ? `${formatNumber(countTo)}+` : formatNumber(total);
    const family = familyOf(now.kinds);
    const types = families.find(([key]) => key === family)?.[2].flatMap((kind) => props.types[kind] ?? []) ?? [];
    // What the bar does not show by itself. The rest stands in its own pill.
    const chips: [string, () => void][] = [
        ...(filters.not ?? []).map((one): [string, () => void] => [`No ${one}`, () => without('not', one)]), ...(filters.unpriced ? [['No price given', () => go({ unpriced: undefined })] as [string, () => void]] : []),
        ...(filters.land ? [[`${landSize(filters.land)} or more`, () => go({ land: undefined })] as [string, () => void]] : []), ...(filters.words ?? []).map((one): [string, () => void] => [`Mentions “${one}”`, () => without('words', one)]),
        ...(filters.visits ? [['Open in 7 days', () => go({ visits: undefined })] as [string, () => void]] : []), ...(filters.area ? [['My drawn area', () => go({ area: undefined })] as [string, () => void]] : []),
    ];
    // When nothing fits, the pills of the bar can be taken off too, the narrowest first.
    const bar: [string, () => void][] = [
        ...(filters.features ?? []).map((one): [string, () => void] => [one, () => without('features', one)]), ...(filters.beds ? [[`${filters.beds}+ beds`, () => go({ beds: undefined })] as [string, () => void]] : []),
        ...(filters.max ? [[`up to $${formatNumber(filters.max)}`, () => go({ max: undefined })] as [string, () => void]] : []), ...(filters.types ?? []).map((one): [string, () => void] => [one, () => without('types', one)]),
    ];
    const compare = (home: Card) => setCompared((all) => (all.some((one) => one.id === home.id) ? all.filter((one) => one.id !== home.id) : [...all, home].slice(-3)));
    const isSplit = map !== null && view === 'split';
    // One home in each row leaves the most room for the map.
    const isSingle = map !== null && view === 'list';
    const trail = [families.find(([key]) => key === familyOf(filters.kinds))?.[1] ?? '', markets.find(([key]) => key === filters.market)?.[1] ?? '', ...props.places.slice(0, 2).map((one) => one.label.split(',')[0] ?? one.label), ...(school ? [school.name] : [])];
    return (
        <div className="min-h-dvh bg-surface">
            <Head title={name}><meta name="robots" content="noindex" /></Head>
            <SiteHeader middle={<Kinds value={family} onPick={(kinds) => visit({ ...chosen, kinds, types: [], not: [] })} agents={hasAgents ? <Link href="/agents" className="flex min-h-11 items-center gap-2 text-[0.92rem] font-semibold text-ink-soft hover:text-ink"><Search size={18} aria-hidden />Compare Agents</Link> : null} />} />
            <Toolbar now={now} set={set} places={places} setPlaces={setPlaces} school={school?.name ?? null} types={types} features={props.features} plain={plain} typed={typed} setTyped={setTyped} changed={toQuery(chosen) !== toQuery(filters) || typed.trim() !== ''} onSearch={search} onOrder={(sort) => go({ sort: sort === 'new' ? undefined : sort })}
                onRank={(match) => visit({ ...chosen, sort: match ? 'match' : chosen.sort === 'match' ? undefined : chosen.sort })} onClear={() => visit({ market: filters.market, kinds: filters.kinds })} onFilters={() => setOpen('filters')} onHelp={setOpen} view={view} onView={map ? setView : null}
                bell={alerts && <button type="button" onClick={() => (auth.user ? setOpen('save') : router.visit('/login'))} aria-label="Alert me about new homes" title="Alert me about new homes" className="grid size-9 place-items-center rounded-pill border border-[#d1d5db] bg-white hover:border-[#dc3545] hover:text-[#dc3545]"><Bell size={18} aria-hidden /></button>} />
            <main className="mx-auto max-w-[1600px] px-4 pb-8 md:px-6">
                {heard && <div className="mt-4"><Notice tone={heard.left.length > 0 && !heard.ai ? 'warn' : 'info'}>{heard.ai && <Sparkles size={18} aria-hidden className="mr-1.5 inline" />}This is what we understood. Change it in the bar above, then press Search.{heard.left.length > 0 && !heard.ai && <> We could not use: <strong>{heard.left.join(', ')}</strong>.</>}</Notice></div>}
                {school && !school.zoned && <p className="mt-4 text-ink-soft">Within 2 km of {school.name}. We do not have its zone, or it has none.</p>}
                <h1 className="sr-only">{name}</h1>
                <div className={isSplit ? 'lg:grid lg:grid-cols-[1fr_31rem] lg:gap-5' : isSingle ? 'lg:grid lg:grid-cols-[27rem_1fr] lg:gap-5' : ''}>
                    <div className="min-w-0">
                        <div className="flex flex-wrap items-center gap-x-4 gap-y-1 py-3">
                            <ol className="flex flex-wrap items-center text-[0.85rem] text-ink-soft">{trail.filter(Boolean).map((one, index) => <li key={one} className="flex items-center">{index > 0 && <ChevronRight size={13} aria-hidden className="mx-1.5" />}{one}</li>)}</ol>
                            <p aria-live="polite" className="mx-auto text-[0.9rem] font-semibold">{count} {total === 1 ? 'property' : 'properties'}</p>
                            {alerts && <button type="button" onClick={() => (auth.user ? setOpen('save') : router.visit('/login'))} className="flex min-h-11 items-center gap-2 font-semibold text-action-dark lg:hidden"><Bell size={18} aria-hidden />Alert me</button>}
                            <div className="max-sm:hidden"><Pages page={page} last={Math.min(100, Math.ceil(total / perPage))} more={total > countTo} go={(to) => go({}, { page: to })} /></div>
                        </div>
                        {chips.length > 0 && <ul aria-label="Chosen filters" className="mb-3 flex flex-wrap gap-2">{chips.map(([label, off]) => <li key={label}><button type="button" onClick={off} aria-label={`Take off ${label}`} className="flex min-h-11 items-center gap-2 rounded-pill bg-[#eaf1fe] px-4 font-semibold text-[#1b66e0] lg:min-h-8 lg:text-[0.8rem]">{label}<X size={14} aria-hidden /></button></li>)}</ul>}
                        <div className={view === 'map' ? 'max-lg:hidden' : ''}>
                            {homes.length === 0 && <Nothing chips={[...bar, ...chips]} alerts={alerts} all={() => visit({ market: filters.market })} />}
                            {featured && <section aria-label="Featured" className="mb-4"><FeaturedHome home={featured} /></section>}
                            <ul className={`grid gap-4 *:min-w-0 sm:grid-cols-2 ${isSplit ? '' : isSingle ? 'lg:grid-cols-1' : 'lg:grid-cols-3'}`}>{homes.map((home) => <li key={home.id}><HomeCard home={home} saved={props.saved.includes(home.id)} compared={compared.some((one) => one.id === home.id)} onCompare={() => compare(home)} /></li>)}</ul>
                            {unpriced > 0 && <div className="mt-6 flex flex-wrap items-center justify-between gap-3 rounded-card border border-line bg-surface p-4 sm:p-5"><p><strong className="block text-lg">{unpriced > countTo ? `${formatNumber(countTo)}+` : unpriced} more {unpriced === 1 ? 'home gives' : 'homes give'} no price</strong><span className="text-ink-soft">They fit everything else. We keep them apart, so your price always holds.</span></p><ButtonLink look="line" href={`/search?${toQuery({ ...filters, unpriced: true })}`}>See them</ButtonLink></div>}
                            <div className="mt-7 flex justify-center"><Pages page={page} last={Math.min(100, Math.ceil(total / perPage))} more={total > countTo} go={(to) => go({}, { page: to })} /></div>
                        </div>
                    </div>
                    {map && isHere && <div className={view === 'map' ? 'h-[70dvh] lg:sticky lg:top-32 lg:mt-3 lg:h-[calc(100dvh-9rem)]' : 'max-lg:hidden lg:sticky lg:top-32 lg:mt-3 lg:h-[calc(100dvh-9rem)]'}><Suspense key={view === 'list' ? 'wide' : 'side'} fallback={<div className="grid h-full place-items-center rounded-card border border-line bg-canvas text-ink-soft">Opening the map</div>}><HomeMap map={map} filters={filters} onArea={(area) => go({ area, places: area ? undefined : filters.places })} /></Suspense></div>}
                </div>
                <p className="mt-8 text-sm text-ink-soft">Address places: G-NAF Core © Geoscape Australia, used under the Open G-NAF Core End User Licence Agreement.</p>
            </main>
            <SiteFooter />
            <AskSre />
            {compared.length > 0 && <div data-dock="always" className="fixed inset-x-0 bottom-0 z-30 flex items-center justify-center gap-3 border-t border-line bg-surface p-3 shadow-lg"><Button disabled={compared.length < 2} onClick={() => setOpen('compare')}>{compared.length < 2 ? 'Choose one more to compare' : `Compare ${compared.length} homes`}</Button><Button look="line" onClick={() => setCompared([])}>Clear All</Button></div>}
            <Dialog title="Advanced Filters" open={open === 'filters'} onClose={() => setOpen(null)}><FilterPanel filters={chosen} types={props.types} features={props.features} onHelp={() => setOpen('snb')} onDone={(next) => { setOpen(null); visit(next); }} /></Dialog>
            <Dialog title="Tell me about new homes" open={open === 'save'} onClose={() => setOpen(null)}><SaveSearch name={name} filters={filters} often={props.often} done={() => setOpen(null)} /></Dialog>
            <Dialog title="Compare" open={open === 'compare'} onClose={() => setOpen(null)}><Compare homes={compared} /></Dialog>
            <Dialog title="Socialiser Network Bonus" open={open === 'snb'} onClose={() => setOpen(null)}><p>A bonus for the people who do the most to get a property seen. Switch SNB on and press Search to see only homes that have one.</p></Dialog>
            <Dialog title="Sort or Filter" open={open === 'sort'} onClose={() => setOpen(null)}><p><strong>Sort</strong> shows every property, and puts the best match with your features first.</p><p className="mt-3"><strong>Filter</strong> hides properties that do not have all of your features.</p></Dialog>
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

function Compare({ homes }: { homes: Card[] }) {
    const rows: [string, (home: Card) => ReactNode][] = [['Price', (home) => <strong>{home.price}</strong>], ['Beds', (home) => home.beds ?? '–'], ['Baths', (home) => home.baths ?? '–'], ['Cars', (home) => home.cars ?? '–'], ['Land', (home) => (home.land ? landSize(home.land) : '–')], ['Type', (home) => home.kind ?? '–'], ['Agency', (home) => home.agency]];
    return <div className="overflow-x-auto"><table className="w-full text-left"><thead><tr><td />{homes.map((home) => <th key={home.id} scope="col" className="min-w-32 p-2 align-top"><Link href={`/property/${home.slug}`} className="inline-flex min-h-11 items-center text-action-dark hover:underline">{home.address}</Link></th>)}</tr></thead><tbody>{rows.map(([label, cell]) => <tr key={label} className="border-t border-line"><th scope="row" className="p-2 font-normal text-ink-soft">{label}</th>{homes.map((home) => <td key={home.id} className="p-2">{cell(home)}</td>)}</tr>)}</tbody></table></div>;
}

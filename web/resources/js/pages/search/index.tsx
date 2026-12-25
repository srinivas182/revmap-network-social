import { Head, Link, router, useForm } from '@inertiajs/react';
import { Bell, LayoutGrid, Map as MapIcon, Search, SlidersHorizontal, Sparkles, X } from 'lucide-react';
import { lazy, Suspense, useState, type ReactNode } from 'react';
import { formatNumber } from '@/lib/format';
import type { MapSpec } from '@/lib/map';
import { Button, ButtonLink } from '@/ui/button';
import { Notice } from '@/ui/card';
import { Dialog } from '@/ui/dialog';
import { SelectField, TextField } from '@/ui/field';
import { PlaceBox } from '@/ui/place-box';
import { SiteFooter } from '@/ui/public/site-footer';
import { AskSre } from '@/ui/public/ask-sre';
import { SiteHeader } from '@/ui/public/site-header';
import { FilterPanel } from './filter-panel';
import { FeaturedHome } from './featured';
import { HomeCard } from './home-card';
import { dollars, landSize, toQuery, type Card, type Filters } from './types';

const HomeMap = lazy(() => import('./home-map'));
type Place = { slug: string; label: string; school?: boolean };
type Props = {
    filters: Filters; featured: Card | null; homes: Card[]; total: number; countTo: number; page: number; perPage: number; unpriced: number; places: Place[]; name: string; types: Record<string, string[]>; features: string[];
    saved: number[]; map: MapSpec | null; plain: boolean; alerts: boolean; often: Record<string, string>; school: { name: string; slug: string; zoned: boolean } | null; heard: { typed: string; left: string[]; ai: boolean } | null; auth: { user: unknown };
};

export default function SearchPage(props: Props) {
    const { filters, featured, homes, total, countTo, page, perPage, unpriced, places, name, map, plain, alerts, heard, school, auth } = props;
    const [typed, setTyped] = useState('');
    const [open, setOpen] = useState<'filters' | 'save' | 'compare' | null>(null);
    const [view, setView] = useState<'list' | 'map'>('list');
    const [compared, setCompared] = useState<Card[]>([]);
    const go = (change: Partial<Filters>, more: Record<string, number> = {}) => router.get(`/search?${toQuery({ ...filters, ...change }, more)}`, {}, { preserveState: true, preserveScroll: Object.keys(more).length === 0 });
    const without = (key: 'places' | 'kinds' | 'types' | 'not' | 'features' | 'words', value: string) => go({ [key]: (filters[key] ?? []).filter((one) => one !== value) });
    const ask = () => { if (typed.trim() === '') { go({}); return; } if (plain) router.post('/search/words', { words: typed }, { onSuccess: () => setTyped('') }); };
    const count = total > countTo ? `${formatNumber(countTo)}+` : formatNumber(total);
    const money = filters.min && filters.max ? `${dollars(filters.min)} to ${dollars(filters.max)}` : filters.max ? `Up to ${dollars(filters.max)}` : filters.min ? `From ${dollars(filters.min)}` : null;
    const chips: [string, () => void][] = [
        ...places.map((one): [string, () => void] => [one.label, () => without('places', one.slug)]), ...(filters.kinds ?? []).map((one): [string, () => void] => [one.replace(/^./, (letter) => letter.toUpperCase()), () => without('kinds', one)]),
        ...(filters.types ?? []).map((one): [string, () => void] => [one, () => without('types', one)]), ...(filters.not ?? []).map((one): [string, () => void] => [`No ${one}`, () => without('not', one)]),
        ...(money ? [[money, () => go({ min: undefined, max: undefined, unpriced: undefined })] as [string, () => void]] : []), ...(filters.unpriced ? [['No price given', () => go({ unpriced: undefined })] as [string, () => void]] : []),
        ...(['beds', 'baths', 'cars'] as const).flatMap((key): [string, () => void][] => (filters[key] ? [[`${filters[key]}+ ${key}`, () => go({ [key]: undefined })]] : [])), ...(filters.land ? [[`${landSize(filters.land)} or more`, () => go({ land: undefined })] as [string, () => void]] : []),
        ...(filters.features ?? []).map((one): [string, () => void] => [one, () => without('features', one)]), ...(filters.words ?? []).map((one): [string, () => void] => [`Mentions “${one}”`, () => without('words', one)]),
        ...(filters.visits ? [['Open in 7 days', () => go({ visits: undefined })] as [string, () => void]] : []), ...(filters.school ? [[school ? `${school.zoned ? 'Zone of' : 'Near'} ${school.name}` : 'School', () => go({ school: undefined })] as [string, () => void]] : []), ...(filters.area ? [['My drawn area', () => go({ area: undefined })] as [string, () => void]] : []),
    ];
    const compare = (home: Card) => setCompared((now) => (now.some((one) => one.id === home.id) ? now.filter((one) => one.id !== home.id) : [...now, home].slice(-3)));
    return (
        <div className="min-h-dvh bg-canvas">
            <Head title={name}><meta name="robots" content="noindex" /></Head>
            <SiteHeader />
            <main className="mx-auto max-w-[1500px] px-4 py-5 md:px-[4%]">
                <div className="flex items-center rounded-pill border border-line-strong bg-surface p-1.5 shadow-sm focus-within:outline-3 focus-within:outline-offset-2 focus-within:outline-action">
                    <PlaceBox<Place> label="Suburb, postcode, school or what you want" hideLabel className="flex-1" value={typed} onChange={setTyped} placeholder={plain ? 'Suburb, or “3 bed with a shed under $900k”' : 'Suburb, postcode or school'} address="/places/suburbs?schools=1" words={(one) => one.label} onEnter={ask}
                        onPick={(one) => { setTyped(''); if (one.school) { go({ school: one.slug, area: undefined, places: undefined }); return; } go({ places: [...(filters.places ?? []).filter((slug) => slug !== one.slug), one.slug], area: undefined }); }} />
                    <Button look="search" onClick={ask} aria-label="Search" className="shrink-0 max-sm:px-3.5"><Search size={20} aria-hidden /><span className="max-sm:sr-only">Search</span></Button>
                </div>

                {heard && <div className="mt-4"><Notice tone={heard.left.length > 0 && !heard.ai ? 'warn' : 'info'}>{heard.ai && <Sparkles size={18} aria-hidden className="mr-1.5 inline" />}{chips.length > 0 ? 'This is what we understood. Press any of them to take it off.' : 'We did not find a filter in your words.'}{heard.left.length > 0 && !heard.ai && <> We could not use: <strong>{heard.left.join(', ')}</strong>.</>}</Notice></div>}
                {school && !school.zoned && <p className="mt-4 text-ink-soft">Within 2 km of {school.name}. We do not have its zone, or it has none.</p>}
                {chips.length > 0 && <ul aria-label="Chosen filters" className="mt-4 flex flex-wrap gap-2">{chips.map(([label, off]) => <li key={label}><button type="button" onClick={off} aria-label={`Take off ${label}`} className="flex min-h-11 items-center gap-2 rounded-pill bg-action-soft px-4 font-medium text-action-dark hover:bg-[#d6e5fd]">{label}<X size={16} aria-hidden /></button></li>)}</ul>}

                <div className="mt-5 flex flex-wrap items-end justify-between gap-3">
                    <div><h1 className="text-2xl font-bold sm:text-3xl">{name}</h1><p aria-live="polite" className="mt-0.5 text-lg text-ink-soft">{total === 0 ? 'No homes yet' : `${count} ${total === 1 ? 'home' : 'homes'}`}</p></div>
                    <div className="flex flex-wrap gap-2.5 max-sm:w-full max-sm:flex-nowrap max-sm:gap-2 max-sm:*:flex-1 max-sm:*:px-3">
                        {view === 'list' && homes.length > 0 && <select aria-label="Order" value={filters.sort ?? 'new'} onChange={(event) => go({ sort: event.target.value === 'new' ? undefined : event.target.value })} className="min-h-11 rounded-control border border-line-strong bg-surface px-3 font-semibold max-sm:hidden"><option value="new">Newest first</option><option value="low">Lowest price</option><option value="high">Highest price</option><option value="visit">Next open time</option></select>}
                        <Button look="line" onClick={() => setOpen('filters')}><SlidersHorizontal size={18} aria-hidden />Filters</Button>
                        {map && <Button look="line" aria-pressed={view === 'map'} onClick={() => setView(view === 'map' ? 'list' : 'map')}>{view === 'map' ? <><LayoutGrid size={18} aria-hidden />List</> : <><MapIcon size={18} aria-hidden />Map</>}</Button>}
                        {alerts && <Button onClick={() => (auth.user ? setOpen('save') : router.visit('/login'))}><Bell size={18} aria-hidden />Alert me</Button>}
                    </div>
                </div>

                {view === 'map' && map ? <div className="mt-5"><Suspense fallback={<div className="grid h-[70dvh] place-items-center rounded-2xl border border-line bg-surface text-lg text-ink-soft">Opening the map</div>}><HomeMap map={map} filters={filters} onArea={(area) => go({ area, places: area ? undefined : filters.places })} /></Suspense></div> : (
                    <>
                        {homes.length === 0 && <Nothing chips={chips} alerts={alerts} />}
                        {featured && <section aria-label="Featured" className="mt-5"><FeaturedHome home={featured} /></section>}
                        <ul className="mt-5 grid gap-5 *:min-w-0 sm:grid-cols-2 lg:grid-cols-3 2xl:grid-cols-4">{homes.map((home) => <li key={home.id}><HomeCard home={home} saved={props.saved.includes(home.id)} compared={compared.some((one) => one.id === home.id)} onCompare={() => compare(home)} /></li>)}</ul>
                        {unpriced > 0 && <div className="mt-6 flex flex-wrap items-center justify-between gap-3 rounded-card border border-line bg-surface p-4 sm:p-5"><p><strong className="block text-lg">{unpriced > countTo ? `${formatNumber(countTo)}+` : unpriced} more {unpriced === 1 ? 'home gives' : 'homes give'} no price</strong><span className="text-ink-soft">They fit everything else. We keep them apart, so your price always holds.</span></p><ButtonLink look="line" href={`/search?${toQuery({ ...filters, unpriced: true })}`}>See them</ButtonLink></div>}
                        <Pages page={page} last={Math.min(100, Math.ceil(total / perPage))} more={total > countTo} go={(to) => go({}, { page: to })} />
                    </>
                )}
                <p className="mt-8 text-sm text-ink-soft">Address places: G-NAF Core © Geoscape Australia, used under the Open G-NAF Core End User Licence Agreement.</p>
            </main>
            <SiteFooter />
            <AskSre />
            {compared.length > 0 && <div data-dock="always" className="fixed inset-x-0 bottom-0 z-30 flex items-center justify-center gap-3 border-t border-line bg-surface p-3 shadow-lg"><Button disabled={compared.length < 2} onClick={() => setOpen('compare')}>{compared.length < 2 ? 'Choose one more to compare' : `Compare ${compared.length} homes`}</Button><Button look="line" onClick={() => setCompared([])}>Clear</Button></div>}
            <Dialog title="Filters" open={open === 'filters'} onClose={() => setOpen(null)}><FilterPanel filters={filters} types={props.types} features={props.features} onDone={(now) => { setOpen(null); router.get(`/search?${toQuery(now)}`, {}, { preserveState: true }); }} /></Dialog>
            <Dialog title="Tell me about new homes" open={open === 'save'} onClose={() => setOpen(null)}><SaveSearch name={name} filters={filters} often={props.often} done={() => setOpen(null)} /></Dialog>
            <Dialog title="Compare" open={open === 'compare'} onClose={() => setOpen(null)}><Compare homes={compared} /></Dialog>
        </div>
    );
}

function Nothing({ chips, alerts }: { chips: [string, () => void][]; alerts: boolean }) {
    return <div className="mt-6 rounded-card border border-line bg-surface p-6 text-center"><p className="text-xl font-semibold">No home fits all of this today</p><p className="mx-auto mt-1 max-w-md text-ink-soft">{chips.length > 0 ? 'Take one filter off, and see what changes.' : 'New homes come every day.'}{alerts && ' Or press Alert me, and we email you when one comes.'}</p>{chips.length > 0 && <div className="mt-4 flex flex-wrap justify-center gap-2">{chips.slice(-3).map(([label, off]) => <Button key={label} look="line" onClick={off}>Without {label}</Button>)}</div>}</div>;
}

function Pages({ page, last, more, go }: { page: number; last: number; more: boolean; go: (page: number) => void }) {
    if (last <= 1 && page === 1) return null;
    return <nav aria-label="Pages" className="mt-7 flex items-center justify-center gap-4"><Button look="line" disabled={page <= 1} onClick={() => go(page - 1)}>Back</Button><span className="font-medium">Page {page}{more ? '' : ` of ${last}`}</span><Button look="line" disabled={!more && page >= last} onClick={() => go(page + 1)}>Next</Button></nav>;
}

function SaveSearch({ name, filters, often, done }: { name: string; filters: Filters; often: Record<string, string>; done: () => void }) {
    const form = useForm({ name, often: 'instant', filters });
    return <form className="space-y-4" onSubmit={(event) => { event.preventDefault(); form.post('/saved/searches', { preserveScroll: true, preserveState: true, onSuccess: done }); }}><TextField label="Name" required maxLength={120} value={form.data.name} onChange={(event) => form.setData('name', event.target.value)} error={form.errors.name} /><SelectField label="Email me" options={Object.entries(often).map(([value, label]) => ({ value, label }))} value={form.data.often} onChange={(event) => form.setData('often', event.target.value)} error={form.errors.often} /><p className="text-ink-soft">Each home comes once. Stop any time with one press in the email.</p><Button type="submit" busy={form.processing} className="w-full">Save</Button></form>;
}

function Compare({ homes }: { homes: Card[] }) {
    const rows: [string, (home: Card) => ReactNode][] = [['Price', (home) => <strong>{home.price}</strong>], ['Beds', (home) => home.beds ?? '–'], ['Baths', (home) => home.baths ?? '–'], ['Cars', (home) => home.cars ?? '–'], ['Land', (home) => (home.land ? landSize(home.land) : '–')], ['Type', (home) => home.kind ?? '–'], ['Agency', (home) => home.agency]];
    return <div className="overflow-x-auto"><table className="w-full text-left"><thead><tr><td />{homes.map((home) => <th key={home.id} scope="col" className="min-w-32 p-2 align-top"><Link href={`/property/${home.slug}`} className="inline-flex min-h-11 items-center text-action-dark hover:underline">{home.address}</Link></th>)}</tr></thead><tbody>{rows.map(([label, cell]) => <tr key={label} className="border-t border-line"><th scope="row" className="p-2 font-normal text-ink-soft">{label}</th>{homes.map((home) => <td key={home.id} className="p-2">{cell(home)}</td>)}</tr>)}</tbody></table></div>;
}

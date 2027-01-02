import { Link, router } from '@inertiajs/react';
import { Fragment, useState } from 'react';
import type { MapSpec } from '@/lib/map';
import { Button, ButtonLink } from '@/ui/button';
import { Dialog } from '@/ui/dialog';
import { SelectField, TextField } from '@/ui/field';
import { BedDouble, MapPinned, SlidersHorizontal } from '@/ui/icons';
import { AdvertRow, type Advert } from '@/ui/public/advert';
import { Banner, type SiteBanner } from '@/ui/public/banner';
import type { StarCount } from '@/ui/public/stars';
import { SiteShell } from '@/ui/public/site-shell';
import { addDays, dayWords, spanWords } from './days';
import { dollars, stayButton } from './parts';
import { Friends, Stars } from './reviews';
import { ListAStay, Seek } from './seek';
import { HeardLine, type Heard } from './say';
import StaysMap from './stays-map';
import { guestWords, type Trip } from './ticket';

type One = { id: number; slug: string; number: number; name: string; place: string; away: number | null; photos: string[]; guests: number; bedrooms: number | null; kind: string | null; stars: StarCount; friends: string[]; isFeatured: boolean; has: string[]; total: number | null; from: number | null; taken: string[]; near: [number, number] | null };
type Wish = { kind: string | null; has: string[]; most: number | null; rooms: number | null; sort: string };
type Props = { stays: One[]; count: number; page: number; pages: number; place: { slug: string; name: string; label: string } | null; trip: Trip; wish: Wish; firstDot: string | null; quick: string[]; kinds: string[]; features: Record<string, string[]>; towns: { slug: string; name: string; stays: number }[]; map: MapSpec | null; heard: Heard; mayAsk: boolean; advert: Advert | null; banners: SiteBanner[] };
const sorts = [{ value: 'best', label: 'Best match' }, { value: 'low', label: 'Lowest price' }, { value: 'high', label: 'Highest price' }, { value: 'new', label: 'Latest added' }];

/** What a search for stays finds. The list is the main thing, and the map stands beside it. */
export default function StaysSearch({ stays, count, page, pages, place, trip, wish, firstDot, quick, kinds, features, towns, map, heard, mayAsk, advert, banners }: Props) {
    const [changing, setChanging] = useState(false);
    const [more, setMore] = useState(false);
    const [mapOpen, setMapOpen] = useState(false);
    const [chosen, setChosen] = useState<number | null>(null);
    const [near, setNear] = useState<number | null>(null);
    const days = { arrive: trip.arrive ?? undefined, leave: trip.leave ?? undefined };
    const query = (change: Partial<Wish> & { page?: number } = {}) => { const next = { ...wish, ...change }; return { place: place?.slug, ...days, guests: trip.guests, kind: next.kind ?? undefined, has: next.has.length ? next.has : undefined, most: next.most ?? undefined, rooms: next.rooms ?? undefined, sort: next.sort === 'best' ? undefined : next.sort, page: change.page && change.page > 1 ? change.page : undefined }; };
    const go = (change: Partial<Wish> & { page?: number }) => router.get('/stays', query(change), { preserveState: true, preserveScroll: change.page === undefined });
    const points = stays.flatMap((one) => (one.near ? [{ id: one.id, number: one.number, name: one.name, near: one.near }] : []));
    const show = (id: number) => { setChosen(id); setMapOpen(false); setTimeout(() => document.getElementById(`stay-${id}`)?.scrollIntoView({ behavior: 'smooth', block: 'center' }), 50); };
    const wishes = wish.has.length + Number(wish.kind !== null) + Number(wish.most !== null) + Number(wish.rooms !== null);
    const chip = 'flex min-h-11 shrink-0 items-center gap-2 rounded-pill border border-line-strong bg-surface px-4 font-medium whitespace-nowrap aria-pressed:border-ink aria-pressed:bg-ink aria-pressed:text-white';
    const nights = `${trip.nights} ${trip.nights === 1 ? 'night' : 'nights'}`;
    return (
        <SiteShell title={place ? `Stays in ${place.name}` : 'Stays'}>
            <div className="bg-[linear-gradient(100deg,#4c1d95,#7c3aed)] text-white"><div className="mx-auto flex w-full max-w-[86rem] items-center justify-between gap-4 px-4 py-4 md:px-8 md:py-5"><div className="flex min-w-0 items-center gap-4"><BedDouble size={34} aria-hidden className="shrink-0 max-sm:hidden" /><div className="min-w-0"><h1 className="text-xl font-bold sm:text-2xl">{place?.name ?? 'Stays in Australia'}<span className="font-normal">{trip.arrive && trip.leave && `, ${spanWords(trip.arrive, trip.leave)}`}</span></h1><p role="status" className="text-white/90">{guestWords(trip.guests)}, {count === 0 ? 'no home' : count === 1 ? '1 home' : `${count} homes`}{trip.nights > 0 && count > 0 ? ` free ${trip.nights === 1 ? 'that night' : `all ${nights}`}` : ''}</p></div></div><Button look="line" className="min-h-12 shrink-0 rounded-2xl! border-0! text-stay-dark!" onClick={() => setChanging(true)}>{trip.nights > 0 ? 'Change' : 'Add days'}</Button></div></div>
            <div className="bg-canvas"><div className="mx-auto w-full max-w-[86rem] px-4 py-5 md:px-8">
                <HeardLine heard={heard} />
                <div className="mb-5 flex items-center gap-2.5 overflow-x-auto pb-1 [scrollbar-width:none]">{map && points.length > 0 && <button type="button" onClick={() => setMapOpen(true)} className={`${chip} xl:hidden`}><MapPinned size={18} aria-hidden />Map</button>}<button type="button" onClick={() => setMore(true)} className={chip}><SlidersHorizontal size={18} aria-hidden />Filters{wishes > 0 && <span className="grid size-6 place-items-center rounded-pill bg-stay text-sm text-white">{wishes}</span>}</button>{quick.map((name) => <button key={name} type="button" aria-pressed={wish.has.includes(name)} onClick={() => go({ has: wish.has.includes(name) ? wish.has.filter((one) => one !== name) : [...wish.has, name] })} className={chip}>{name}</button>)}</div>
                <div className={map && points.length > 0 ? 'grid gap-6 xl:grid-cols-[minmax(17rem,22rem)_minmax(0,1fr)] xl:items-start' : ''}>
                    {map && points.length > 0 && <div className="sticky top-4 max-xl:hidden"><StaysMap map={map} points={points} chosen={near ?? chosen} onChoose={show} tall="h-[min(80vh,40rem)]" /></div>}
                    <div className="min-w-0">
                        {count > 0 && <div className="mb-4 flex flex-wrap items-end justify-between gap-3"><p className="min-w-0 flex-1 basis-56 text-sm text-ink-soft">Owners can pay to stand higher. A featured home says so.</p><SelectField label="Sort by" value={wish.sort} options={sorts} onChange={(event) => go({ sort: event.target.value })} /></div>}
                        {count === 0 && <Nothing {...{ place, trip, wishes, towns }} clear={() => go({ kind: null, has: [], most: null, rooms: null })} />}
                        <ul className="grid gap-4">{stays.map((one, at) => <Fragment key={one.id}><li id={`stay-${one.id}`}><Row one={one} trip={trip} firstDot={firstDot} isChosen={one.id === chosen} onLook={(isOn) => setNear(isOn ? one.id : null)} /></li>{advert && page === 1 && at === Math.min(2, stays.length - 1) && <li><AdvertRow advert={advert} /></li>}{(at + 1) % 6 === 0 && banners[(at + 1) / 6 - 1] && <li><Banner banner={banners[(at + 1) / 6 - 1]} /></li>}</Fragment>)}</ul>
                        {pages > 1 && <nav aria-label="Pages" className="mt-6 flex items-center justify-center gap-4"><Button look="line" disabled={page === 1} onClick={() => go({ page: page - 1 })}>Back</Button><span>{page} of {pages}</span><Button look="line" disabled={page === pages} onClick={() => go({ page: page + 1 })}>Next</Button></nav>}
                    </div>
                </div>
                <section className="mt-10 flex flex-wrap items-center justify-between gap-4 rounded-3xl bg-stay-soft p-5 sm:p-6"><p className="min-w-0 flex-1 basis-60"><strong className="block text-xl">Do you have a holiday home?</strong>One fixed price a week. Guests book here, and you keep the whole booking.</p><ListAStay className="grid min-h-13 place-items-center rounded-2xl bg-stay px-6 font-semibold text-white hover:bg-stay-dark hover:text-white max-sm:w-full">List my place</ListAStay></section>
                {towns.length > 1 && count > 0 && <section className="mt-10"><h2 className="mb-3 text-xl font-bold">Where people go</h2><Towns towns={towns} trip={trip} /></section>}
            </div></div>
            <Dialog wide title="Find a stay" open={changing} onClose={() => setChanging(false)}><div className="min-h-64"><Seek start={{ place, arrive: trip.arrive, leave: trip.leave, guests: trip.guests }} keep={{ kind: wish.kind ?? undefined, has: wish.has }} say={mayAsk ? (heard?.typed ?? '') : undefined} onFound={() => setChanging(false)} /></div></Dialog>
            <Dialog title="Filters" open={more} onClose={() => setMore(false)}><Filters {...{ wish, kinds, features }} onDone={(next) => { setMore(false); go(next); }} /></Dialog>
            <Dialog wide title="Map" open={mapOpen} onClose={() => setMapOpen(false)}>{map && mapOpen && <StaysMap map={map} points={points} chosen={chosen} onChoose={show} tall="h-[65dvh]" />}</Dialog>
        </SiteShell>
    );
}

/** One home: a large photo, the free nights around the chosen days, and the whole price. */
function Row({ one, trip, firstDot, isChosen, onLook }: { one: One; trip: Trip; firstDot: string | null; isChosen: boolean; onLook: (isOn: boolean) => void }) {
    const href = `/stays/${one.slug}?${new URLSearchParams({ ...(trip.arrive && trip.leave ? { arrive: trip.arrive, leave: trip.leave } : {}), guests: String(trip.guests) })}`;
    const facts = [one.place, one.away && one.away >= 1 ? `${Math.round(one.away)} km away` : null, guestWords(one.guests), one.bedrooms ? `${one.bedrooms} ${one.bedrooms === 1 ? 'bedroom' : 'bedrooms'}` : null].filter(Boolean).join(', ');
    const nights = trip.nights;
    if (one.isFeatured) return <Large {...{ one, trip, firstDot, href, facts, nights, isChosen, onLook }} />;
    return (
        <Link href={href} onMouseEnter={() => onLook(true)} onMouseLeave={() => onLook(false)} onFocus={() => onLook(true)} onBlur={() => onLook(false)} className={`grid overflow-hidden rounded-3xl bg-surface shadow-[0_5px_22px_rgb(19_37_68/0.09)] transition hover:shadow-[0_10px_34px_rgb(19_37_68/0.18)] md:grid-cols-[minmax(0,20rem)_1fr_auto] md:items-center md:gap-5 md:p-4 ${isChosen ? 'ring-4 ring-stay' : ''}`}>
            <span className="relative block">{one.photos[0] ? <img src={one.photos[0]} alt="" loading="lazy" className="aspect-3/2 w-full object-cover md:rounded-2xl" /> : <span className="grid aspect-3/2 w-full place-items-center bg-stay-soft text-stay md:rounded-2xl"><BedDouble size={46} aria-hidden /></span>}<span aria-hidden className="absolute top-3 left-3 grid size-8 place-items-center rounded-pill bg-ink font-bold text-white">{one.number}</span></span>
            <span className="block min-w-0 p-4 pb-3 md:p-0"><strong className="block text-xl leading-tight">{one.name}</strong><span className="mt-1 block text-ink-soft">{facts}</span>{one.has.length > 0 && <span className="mt-2.5 flex flex-wrap gap-1.5">{one.has.map((name) => <span key={name} className="rounded-pill bg-stay-soft px-3 py-1 text-sm font-medium">{name}</span>)}</span>}{(one.stars || one.friends.length > 0) && <span className="mt-2.5 flex flex-wrap items-center gap-x-4 gap-y-1.5"><Stars stars={one.stars} /><Friends names={one.friends} /></span>}{firstDot && trip.arrive && trip.leave && <Dots first={firstDot} taken={one.taken} trip={trip} />}</span>
            <span className="flex items-center justify-between gap-4 border-dashed border-line-strong p-4 max-md:border-t-2 md:min-h-40 md:flex-col md:items-start md:justify-center md:border-l-2 md:py-0 md:pr-1 md:pl-5"><span>{trip.nights > 0 ? (one.total === null ? <strong className="text-lg">Ask the owner</strong> : <><span className="block text-sm whitespace-nowrap text-ink-soft">{trip.nights} {trip.nights === 1 ? 'night' : 'nights'}, all in</span><strong className="block text-2xl">{dollars(one.total)}</strong></>) : one.from !== null && <><span className="block text-sm text-ink-soft">from</span><strong className="text-2xl">{dollars(one.from)}</strong><span className="text-sm text-ink-soft"> a night</span></>}</span><span className="grid min-h-12 place-items-center rounded-2xl bg-stay px-5 font-semibold whitespace-nowrap text-white">Look inside</span></span>
        </Link>
    );
}

/** A featured home: larger, with three more photos beside the first one. */
function Large({ one, trip, firstDot, href, facts, nights, isChosen, onLook }: { one: One; trip: Trip; firstDot: string | null; href: string; facts: string; nights: number; isChosen: boolean; onLook: (isOn: boolean) => void }) {
    const more = one.photos.slice(1, 4);
    return (
        <Link href={href} onMouseEnter={() => onLook(true)} onMouseLeave={() => onLook(false)} onFocus={() => onLook(true)} onBlur={() => onLook(false)} className={`block overflow-hidden rounded-3xl bg-surface shadow-[0_8px_30px_rgb(19_37_68/0.13)] ring-stay transition hover:shadow-[0_14px_40px_rgb(19_37_68/0.2)] md:p-4 ${isChosen ? 'ring-4' : 'ring-3'}`}>
            <span className={`relative grid gap-1 md:gap-2 ${more.length === 3 ? 'md:aspect-[11/5] md:grid-cols-[2fr_1fr]' : ''}`}><img src={one.photos[0]} alt="" className={`aspect-3/2 w-full object-cover md:rounded-2xl ${more.length === 3 ? 'md:aspect-auto md:h-full md:min-h-0' : ''}`} />{more.length === 3 && <span className="grid grid-cols-3 gap-1 md:min-h-0 md:grid-cols-1 md:grid-rows-3 md:gap-2">{more.map((photo) => <img key={photo} src={photo} alt="" loading="lazy" className="aspect-3/2 size-full min-h-0 object-cover md:aspect-auto md:h-full md:rounded-xl" />)}</span>}<span aria-hidden className="absolute top-3 left-3 grid size-8 place-items-center rounded-pill bg-ink font-bold text-white">{one.number}</span></span>
            <span className="block p-4 md:flex md:items-center md:justify-between md:gap-6 md:px-2 md:pt-4 md:pb-1"><span className="block min-w-0"><span className="rounded-pill bg-[#fff3dc] px-3 py-1 text-sm font-bold text-[#8a5600]">Featured</span><strong className="mt-2 block text-2xl leading-tight">{one.name}</strong><span className="mt-1 block text-ink-soft">{facts}</span>{(one.stars || one.friends.length > 0) && <span className="mt-2.5 flex flex-wrap items-center gap-x-4 gap-y-1.5"><Stars stars={one.stars} /><Friends names={one.friends} /></span>}{firstDot && nights > 0 && <Dots first={firstDot} taken={one.taken} trip={trip} />}</span>
                <span className="mt-4 flex items-center justify-between gap-5 max-md:border-t-2 max-md:border-dashed max-md:border-line-strong max-md:pt-4 md:mt-0">{nights > 0 ? (one.total === null ? <strong className="text-lg">Ask the owner</strong> : <span><span className="block text-sm whitespace-nowrap text-ink-soft">{nights} {nights === 1 ? 'night' : 'nights'}, all in</span><strong className="block text-[1.7rem] leading-tight">{dollars(one.total)}</strong></span>) : one.from !== null && <span><span className="block text-sm text-ink-soft">from</span><strong className="text-[1.7rem] leading-tight">{dollars(one.from)}</strong><span className="text-sm whitespace-nowrap text-ink-soft"> a night</span></span>}<span className="grid min-h-12 place-items-center rounded-2xl bg-stay px-5 font-semibold whitespace-nowrap text-white">Look inside</span></span></span>
        </Link>
    );
}

/** Eight nights around the chosen days. Purple is the stay, crossed out is taken. */
function Dots({ first, taken, trip }: { first: string; taken: string[]; trip: Trip }) {
    return <span className="mt-3 flex gap-1" aria-label="Nights around your days">{Array.from({ length: 8 }, (_, one) => addDays(first, one)).map((day) => { const isIn = trip.arrive !== null && trip.leave !== null && day >= trip.arrive && day < trip.leave; const isTaken = taken.includes(day); return <span key={day} title={`${dayWords(day)}${isTaken ? ', taken' : ''}`} className={`grid size-8 place-items-center rounded-pill text-sm font-bold ${isIn ? 'bg-stay text-white' : isTaken ? 'bg-canvas text-ink-soft/60 line-through' : 'ring-1 ring-line-strong'}`}>{dayWords(day)[0]}<span className="sr-only">{dayWords(day).slice(1)}</span></span>; })}</span>;
}

const Towns = ({ towns, trip }: { towns: Props['towns']; trip: Trip }) => <ul className="flex flex-wrap gap-2.5">{towns.map((one) => <li key={one.slug}><Link href={`/stays?${new URLSearchParams({ place: one.slug, ...(trip.arrive && trip.leave ? { arrive: trip.arrive, leave: trip.leave } : {}), guests: String(trip.guests) })}`} className="flex min-h-11 items-center gap-2 rounded-pill border border-line-strong bg-surface px-4 font-medium hover:border-stay hover:bg-stay-soft">{one.name}<span className="text-ink-soft">{one.stays}</span></Link></li>)}</ul>;

function Nothing({ place, trip, wishes, towns, clear }: { place: Props['place']; trip: Trip; wishes: number; towns: Props['towns']; clear: () => void }) {
    return (
        <section className="rounded-3xl bg-surface p-6 text-center shadow-sm sm:p-10"><span className="mx-auto grid size-16 place-items-center rounded-3xl bg-stay-soft text-stay"><BedDouble size={34} aria-hidden /></span><h2 className="mt-3 text-2xl font-bold">No home is free{place && ` near ${place.name}`}{trip.nights > 0 && ' on these days'}</h2><p className="mt-1 text-ink-soft">Try this:</p>
            <p className="mt-4 flex flex-wrap justify-center gap-2.5">{wishes > 0 && <Button className={stayButton} onClick={clear}>Take the filters off</Button>}{trip.nights > 0 && <ButtonLink look="line" className="min-h-13 rounded-2xl!" href={`/stays?${place ? `place=${place.slug}&` : ''}guests=${trip.guests}`}>Other days</ButtonLink>}</p>{towns.length > 0 && <div className="mt-7 flex justify-center"><Towns towns={towns} trip={trip} /></div>}</section>
    );
}

/** All wishes. Nothing changes until Show is pressed. */
function Filters({ wish, kinds, features, onDone }: { wish: Wish; kinds: string[]; features: Record<string, string[]>; onDone: (wish: Wish) => void }) {
    const [now, setNow] = useState(wish);
    const [find, setFind] = useState('');
    const groups = Object.entries(features).filter(([group]) => group !== 'Not included').map(([group, names]) => [group, names.filter((name) => name.toLowerCase().includes(find.trim().toLowerCase()))] as const).filter(([, names]) => names.length > 0);
    return (
        <form onSubmit={(event) => { event.preventDefault(); onDone(now); }}>
            <div className="grid grid-cols-2 gap-3"><SelectField label="Kind of home" value={now.kind ?? ''} options={[{ value: '', label: 'Any' }, ...kinds.map((one) => ({ value: one, label: one }))]} onChange={(event) => setNow({ ...now, kind: event.target.value || null })} /><SelectField label="Bedrooms" value={String(now.rooms ?? '')} options={[{ value: '', label: 'Any' }, ...[1, 2, 3, 4, 5, 6].map((one) => ({ value: String(one), label: `${one} or more` }))]} onChange={(event) => setNow({ ...now, rooms: Number(event.target.value) || null })} /></div>
            <div className="mt-4"><TextField label="Most for one night ($)" inputMode="numeric" value={now.most ? String(now.most) : ''} placeholder="Any" onChange={(event) => setNow({ ...now, most: Number(event.target.value.replace(/\D/g, '').slice(0, 6)) || null })} /></div>
            <div className="mt-4"><TextField label="What it must have" placeholder="Find, such as pool" value={find} onChange={(event) => setFind(event.target.value)} /></div>
            {groups.map(([group, names]) => <fieldset key={group} className="mt-4"><legend className="mb-2 font-bold">{group}</legend><div className="flex flex-wrap gap-2">{names.map((name) => <button key={name} type="button" aria-pressed={now.has.includes(name)} onClick={() => setNow({ ...now, has: now.has.includes(name) ? now.has.filter((one) => one !== name) : [...now.has, name].slice(-15) })} className="min-h-11 rounded-pill border border-line-strong px-4 font-medium aria-pressed:border-stay aria-pressed:bg-stay aria-pressed:text-white">{name}</button>)}</div></fieldset>)}
            <div className="sticky -bottom-5 -mx-5 mt-5 flex gap-2.5 border-t border-line bg-surface px-5 py-3 sm:-bottom-6 sm:-mx-6 sm:px-6"><Button look="line" className="min-h-13 rounded-2xl!" onClick={() => setNow({ ...wish, kind: null, has: [], most: null, rooms: null })}>Clear</Button><Button type="submit" className={`${stayButton} flex-1`}>Show homes</Button></div>
        </form>
    );
}

import { ArrowLeftRight, Bath, BedDouble, Building, CarFront, ChevronLeft, ChevronRight, CircleHelpFull, Ellipsis, HandCoins, Heart, HeartFull, House, Share2, SquareDashed, Sun, StarFull, type LucideIcon } from '@/ui/icons';
import { reviewWords } from './stars';
import { FeatureSign } from '@/ui/feature-sign';
import { useEffect, useRef, useState, type ReactNode } from 'react';
import { Dialog } from '@/ui/dialog';

export type Property = {
    href: string;
    agency: { name: string; logo?: string; colour?: string };
    agent: { name: string; photo?: string; /** What people say, on a wide card. */ stars?: { average: number; count: number } };
    photo?: string;
    photos?: string[];
    badge?: string | null;
    /** Someone paid for this place, so it says so. */
    mark?: string | null;
    /** Featured: three more photos under the large one. */
    large?: boolean;
    /** Basic: the photos on the left, the facts beside them, and nothing about who sells it. */
    small?: boolean;
    /** Small signs at the bottom of a small card. */
    signs?: string[];
    /** A link to the price guide on the page of the home. */
    guide?: boolean;
    bonus: string | null;
    price: string;
    address: string;
    beds?: number;
    baths?: number;
    cars?: number;
    land?: string;
    kind?: string;
    /** Shown where there is room: on a wide featured card. */
    headline?: string | null;
    /** Chosen in the search, and this home has them. */
    wishes?: string[];
};

const initials = (name: string) => name.split(' ').slice(0, 2).map((part) => part[0]).join('');
const signs: Record<string, LucideIcon> = { House, Townhouse: House, Unit: Building, Apartment: Building };

type Actions = { saved?: boolean; /** False when a window asks first. */ onSave?: (on: boolean) => unknown; onShare?: () => void; compared?: boolean; onCompare?: () => void; offer?: string; /** When the offers of this home close. */ offerEnds?: string; /** From a tablet on: the photos on the left, the facts on the right. */ wide?: boolean; /** Beside a map: a press on the card shows the home there, and the photo or the address opens its page. */ onPick?: () => void; picked?: boolean; /** Opens the features here, without leaving the list. */ onFeatures?: () => void };

/** The card of the website: the bar of the agency, photos with dots, and arrows that come with the mouse. */
export function PropertyCard({ property, saved: savedFirst = false, onSave, onShare, compared, onCompare, offer, onPick, picked = false, onFeatures, offerEnds, wide = false }: { property: Property } & Actions) {
    const [saved, setSaved] = useState(savedFirst);
    const [was, setWas] = useState(savedFirst);
    if (was !== savedFirst) { setWas(savedFirst); setSaved(savedFirst); }
    const [at, setAt] = useState(0);
    const [why, setWhy] = useState(false);
    const finger = useRef<number | null>(null);
    const photos = (property.photos ?? (property.photo ? [property.photo] : [])).slice(0, 5);
    const turn = (by: number) => setAt((at + by + photos.length) % photos.length);
    const Sign = signs[property.kind ?? ''] ?? Sun;
    const facts = ([
        [BedDouble, property.beds, 'beds'], [Bath, property.baths, 'baths'], [CarFront, property.cars, 'car spaces'],
        [SquareDashed, property.land, 'land'], [Sign, property.kind, 'type'],
    ] as [LucideIcon, string | number | undefined, string][]).filter(([, value]) => value !== undefined && value !== 0);
    const more = (place: string) => (onFeatures ? <button type="button" onClick={onFeatures} aria-label={`Features of ${property.address}`} title="Features" className={`relative z-10 grid size-11 place-items-center rounded-pill text-ink hover:bg-canvas md:size-9 ${place}`}><Ellipsis size={20} aria-hidden /></button> : <a href={`${property.href}#features`} aria-label={`All features of ${property.address}`} className={`relative z-10 grid size-9 place-items-center rounded-pill text-ink hover:bg-canvas ${place}`}><Ellipsis size={20} aria-hidden /></a>);
    const arrow = 'absolute top-1/2 z-10 hidden size-7.5 -translate-y-1/2 place-items-center rounded-pill bg-black/50 text-white opacity-0 transition group-hover:opacity-80 hover:opacity-100 focus-visible:opacity-100 md:grid';

    if (property.small) return <SmallCard {...{ property, photos, at, turn, facts, picked, onPick, onShare, compared, onCompare, offer, offerEnds, onFeatures, saved }} onSave={onSave && (() => { if (onSave(!saved) !== false) setSaved(!saved); })} />;

    return (
        <article className={`@container relative flex h-full flex-col overflow-hidden rounded-lg border bg-surface ${picked ? 'border-action ring-2 ring-action' : 'border-line'} shadow-[0_1px_4px_#00000029] transition hover:shadow-[0_12px_26px_#0f1b2d24]`}>
            {/* It lies under the photo, the address and the small buttons, and takes every other press. */}
            {onPick && <button type="button" aria-pressed={picked} aria-label={`Show ${property.address} on the map`} onClick={onPick} className="absolute inset-0" />}
            <div style={property.agency.colour ? { backgroundColor: property.agency.colour } : undefined} className="relative flex h-11 items-center justify-between gap-3 bg-strip pr-20 pl-4 text-white">
                {property.agency.logo ? <img src={property.agency.logo} alt={property.agency.name} className="h-7 w-auto" /> : <strong className="min-w-0 truncate text-sm font-bold">{property.agency.name}</strong>}
                {property.agent.name !== property.agency.name && <span className="truncate text-sm font-semibold">{property.agent.name}</span>}
                {property.mark && <span className="sr-only">{property.mark}. </span>}
                <span aria-hidden className="absolute top-0 right-0.5 z-10 grid size-15 place-items-center overflow-hidden rounded-pill border-2 border-white/60 bg-action font-semibold">
                    {property.agent.photo ? <img src={property.agent.photo} alt="" className="size-full object-cover" /> : initials(property.agent.name)}
                </span>
            </div>
            <div className={wide ? 'flex flex-1 flex-col @xl:grid @xl:grid-cols-[minmax(0,1.6fr)_minmax(0,1fr)]' : 'contents'}><div className={wide ? `relative ${photos.length > 1 ? '@xl:grid @xl:grid-cols-[minmax(0,2fr)_minmax(0,1fr)] @xl:gap-[3px]' : ''}` : 'contents'}>
            {photos.length > 0
                ? <div className={`group relative bg-[#21282e] ${wide ? '@xl:aspect-4/3 @xl:min-h-full @xl:w-full' : ''}`} onTouchStart={(event) => { finger.current = event.touches[0]?.clientX ?? null; }} onTouchEnd={(event) => { const way = (event.changedTouches[0]?.clientX ?? 0) - (finger.current ?? 0); if (finger.current !== null && Math.abs(way) > 40 && photos.length > 1) turn(way < 0 ? 1 : -1); finger.current = null; }}>
                    <a href={property.href} tabIndex={-1} aria-hidden="true"><img src={photos[at]} alt="" loading="lazy" className={`aspect-16/9 w-full object-cover ${wide ? '@xl:absolute @xl:inset-0 @xl:aspect-auto @xl:h-full' : ''}`} /></a>
                    {offer && <LiveOffers ends={offerEnds} />}
                    {wide && property.mark && <span aria-hidden className="absolute top-3 left-3 z-10 rounded-pill bg-action px-3 py-1 text-xs font-semibold text-white @max-xl:hidden">{property.mark}</span>}
                    {property.badge && <span className="absolute bottom-2.5 left-2.5 rounded-[5px] bg-chart-3 px-2.5 py-0.5 text-xs font-bold text-white">{property.badge}</span>}
                    {photos.length > 1 && <>
                        <button type="button" aria-label="Photo before" onClick={() => turn(-1)} className={`${arrow} left-2.5`}><ChevronLeft size={18} aria-hidden /></button>
                        <button type="button" aria-label="Next photo" onClick={() => turn(1)} className={`${arrow} right-2.5`}><ChevronRight size={18} aria-hidden /></button>
                        <span className="sr-only" aria-live="polite">Photo {at + 1} of {photos.length}</span>
                        <span aria-hidden className="pointer-events-none absolute inset-x-0 bottom-1.5 z-10 flex justify-center *:pointer-events-auto">{photos.map((one, index) => <button key={one} type="button" tabIndex={-1} onClick={() => setAt(index)} className="grid h-6 w-3.5 place-items-center"><span className={`rounded-pill bg-white ${index === at ? 'size-2' : 'size-1.75 opacity-50'}`} /></button>)}</span>
                    </>}
                </div>
                : <div className="grid aspect-16/9 place-items-center bg-[linear-gradient(135deg,#c9d6e5,#9fb3c8)] text-ink">Photo coming soon</div>}
            {property.large && photos.length > 1 && <div className={`relative z-10 grid grid-cols-3 gap-[3px] pt-[3px] ${wide ? '@xl:grid-cols-1 @xl:grid-rows-2 @xl:pt-0' : ''}`}>{photos.slice(1, 4).map((one, index) => <a key={one} href={property.href} tabIndex={-1} aria-hidden="true" className={wide ? `relative ${index === 2 ? '@xl:hidden' : ''}` : ''}><img src={one} alt="" loading="lazy" className={`aspect-4/3 w-full object-cover ${wide ? '@xl:absolute @xl:inset-0 @xl:aspect-auto @xl:h-full' : ''}`} /></a>)}</div>}
            </div>
            <div className={`flex flex-1 flex-col px-4 pt-3 pb-3 ${wide ? '@xl:px-5 @xl:pt-4' : ''}`}>
                <div className="relative z-10 flex min-h-9 flex-wrap items-center justify-end gap-0.5">
                    {property.mark && <span className={`mr-auto rounded-pill ${wide ? '@xl:hidden' : ''} ${property.large ? 'bg-action' : 'bg-ink'} px-2.5 py-0.5 text-xs font-semibold text-white`}>{property.mark}</span>}
                    {property.bonus && <button type="button" onClick={() => setWhy(true)} className="mr-1.5 flex items-center gap-1.5 whitespace-nowrap rounded-pill border border-[#b7ebd0] bg-[#e8f8ee] px-2.5 py-[3px] text-xs font-semibold text-[#17683a] hover:bg-[#d4f5e0]">SNB: {property.bonus}<CircleHelpFull size={14} aria-hidden /><span className="sr-only">What is this?</span></button>}
                    {offer && <a href={offer} aria-label={`Make an offer for ${property.address}`} title="Make an offer" className="grid size-11 place-items-center rounded-pill text-ink hover:bg-canvas md:size-9"><HandCoins size={18} aria-hidden /></a>}
                    {onCompare && <IconButton label="Compare" pressed={compared} onClick={onCompare}><ArrowLeftRight size={18} aria-hidden /></IconButton>}
                    {onShare && <IconButton label="Share" onClick={onShare}><Share2 size={17} aria-hidden /></IconButton>}
                    {onSave && <IconButton label="Save" pressed={saved} onClick={() => { if (onSave(!saved) !== false) setSaved(!saved); }}>{saved ? <HeartFull size={18} aria-hidden className="text-[#dc3545]" /> : <Heart size={18} aria-hidden />}</IconButton>}
                </div>
                {wide && property.kind && <p className="mt-1 flex items-center gap-1.5 text-[0.94rem] @max-xl:hidden"><Sign size={19} aria-hidden />{property.kind}</p>}
                <div className="flex items-baseline justify-between gap-3"><p title={property.price} className="truncate text-[1.25rem] leading-snug font-bold text-[#132544]">{property.price}</p>{property.guide && <PriceGuide property={property} />}</div>
                {/* The link covers the card, so the whole card opens the home. */}
                <h3 className={`truncate text-[0.94rem] font-semibold ${wide ? '@xl:font-normal @xl:text-ink-soft' : ''}`}><a href={property.href} title={property.address} className={onPick ? 'relative z-10 hover:underline' : 'after:absolute after:inset-0'}>{property.address}</a></h3>
                <div className="mt-2 flex items-center gap-2"><ul className="flex h-6 min-w-0 flex-1 flex-wrap gap-x-2.5 overflow-hidden text-[0.88rem] text-[#5c6670]">
                    {facts.map(([Icon, value, label]) => <li key={label} className={`flex items-center gap-1.5 ${wide && value === property.kind ? '@xl:hidden' : ''}`}><Icon size={19} aria-hidden /><span className="sr-only">{label}: </span>{value}</li>)}
                </ul>{wide && more('shrink-0 @max-xl:hidden')}</div>
                {wide && <div className="relative z-10 mt-3 flex items-start gap-3 border-t border-line pt-4 @max-xl:hidden">
                    <span aria-hidden className="grid size-11 shrink-0 place-items-center overflow-hidden rounded-pill bg-action font-semibold text-white">{property.agent.photo ? <img src={property.agent.photo} alt="" className="size-full object-cover" /> : initials(property.agent.name)}</span>
                    <div className="min-w-0"><p className="truncate leading-tight font-semibold">{property.agent.name}</p>{property.agent.name !== property.agency.name && <p className="truncate text-sm text-ink-soft">{property.agency.name}</p>}
                        {property.agent.stars && <p className="flex items-center gap-1 text-sm text-ink-soft"><StarFull size={14} aria-hidden className="text-[#ffc107]" />{property.agent.stars.average.toFixed(1)} ({reviewWords(property.agent.stars.count)})</p>}
                        <a href={`${property.href}#enquire`} aria-label={`Enquire about ${property.address}`} className="mt-2.5 inline-flex min-h-11 items-center rounded-control border border-ink px-5 font-medium hover:bg-canvas">Enquire</a></div>
                </div>}
                {property.wishes && property.wishes.length > 0 && <ul aria-label="Has what you asked for" className="relative z-10 mt-2 flex flex-wrap gap-1.5">{property.wishes.map((one) => <li key={one} title={one} className="grid size-8 place-items-center rounded-control border border-[#3fae49] bg-[#f0fdef] text-[#17683a]"><FeatureSign name={one} size={17} /><span className="sr-only">{one}</span></li>)}</ul>}
                {more(`mt-auto ml-auto ${wide ? '@xl:hidden' : ''}`)}
            </div>
            </div>
            <AboutBonus open={why} onClose={() => setWhy(false)} />
        </article>
    );
}

/** For a home with a Basic package, as Wes drew it on 2 January 2027: low, without the bar of the agency, and with round corners on every side. */
function SmallCard({ property, photos, at, turn, facts, picked, onPick, onShare, compared, onCompare, offer, offerEnds, onFeatures, saved, onSave }: { property: Property; photos: string[]; at: number; turn: (by: number) => void; facts: [LucideIcon, string | number | undefined, string][]; saved: boolean; onSave?: () => void } & Omit<Actions, 'saved' | 'onSave' | 'wide'>) {
    const [why, setWhy] = useState(false);
    const arrow = 'absolute top-1/2 z-10 grid size-11 -translate-y-1/2 place-items-center text-white drop-shadow-[0_1px_2px_#000000b3]';
    const bonus = (place: string) => property.bonus && <button type="button" onClick={() => setWhy(true)} className={`relative z-10 flex items-center gap-1.5 whitespace-nowrap rounded-pill border border-[#b7ebd0] bg-[#e8f8ee] px-2.5 py-[3px] text-xs font-semibold text-[#17683a] hover:bg-[#d4f5e0] ${place}`}>SNB: {property.bonus}<span className="sr-only">What is this?</span></button>;
    return (
        <article className={`@container relative overflow-hidden rounded-xl border bg-surface ${picked ? 'border-action ring-2 ring-action' : 'border-line'} shadow-[0_1px_4px_#00000029] transition hover:shadow-[0_12px_26px_#0f1b2d24]`}>
            {onPick && <button type="button" aria-pressed={picked} aria-label={`Show ${property.address} on the map`} onClick={onPick} className="absolute inset-0" />}
            <div className="grid min-h-46 grid-cols-[minmax(0,2fr)_minmax(0,3fr)] @md:grid-cols-2">
                <div className="relative bg-[#21282e]">
                    {photos.length > 0 ? <a href={property.href} tabIndex={-1} aria-hidden="true"><img src={photos[at]} alt="" loading="lazy" className="absolute inset-0 size-full object-cover" /></a> : <div className="grid size-full place-items-center bg-[linear-gradient(135deg,#c9d6e5,#9fb3c8)] p-2 text-center text-sm text-ink">Photo coming soon</div>}
                    {offer && <LiveOffers ends={offerEnds} />}
                    {photos.length > 1 && <><button type="button" aria-label="Photo before" onClick={() => turn(-1)} className={`${arrow} left-0`}><ChevronLeft size={26} aria-hidden /></button><button type="button" aria-label="Next photo" onClick={() => turn(1)} className={`${arrow} right-0`}><ChevronRight size={26} aria-hidden /></button><span className="sr-only" aria-live="polite">Photo {at + 1} of {photos.length}</span></>}
                    {property.badge && <span className="absolute top-2 left-2 rounded-[5px] bg-chart-3 px-2 py-0.5 text-xs font-bold text-white">{property.badge}</span>}
                    {bonus('absolute! bottom-2 left-2 @md:hidden')}
                </div>
                <div className="flex min-w-0 flex-col px-3.5 pt-1.5 pb-1.5">
                    <div className="relative z-10 flex min-h-9 items-center justify-end gap-0.5">
                        {bonus('mr-1 hidden @md:flex')}
                        {onCompare && <IconButton label="Compare" pressed={compared} onClick={onCompare}><ArrowLeftRight size={18} aria-hidden /></IconButton>}
                        {onShare && <IconButton label="Share" onClick={onShare}><Share2 size={17} aria-hidden /></IconButton>}
                        {onSave && <IconButton label="Save" pressed={saved} onClick={onSave}>{saved ? <HeartFull size={18} aria-hidden className="text-[#dc3545]" /> : <Heart size={18} aria-hidden />}</IconButton>}
                    </div>
                    <p title={property.price} className="truncate text-[1.12rem] leading-snug font-bold text-[#132544]">{property.price}</p>
                    <h3 className="mt-0.5 line-clamp-2 text-[0.92rem] leading-snug"><a href={property.href} title={property.address} className={onPick ? 'relative z-10 hover:underline' : 'after:absolute after:inset-0'}>{property.address}</a></h3>
                    <ul className="mt-1.5 flex flex-wrap items-center gap-x-1.5 gap-y-0.5 text-[0.84rem] text-[#3b4551]">{facts.map(([Icon, value, label]) => <li key={label} className="flex items-center gap-0.5 whitespace-nowrap">{label === 'type' ? <span aria-hidden className="mr-0.5">·</span> : <Icon size={16} aria-hidden />}<span className="sr-only">{label}: </span>{value}</li>)}</ul>
                    <div className="mt-auto flex items-center justify-between gap-2">
                        {property.guide ? <PriceGuide property={property} /> : <span />}
                        <div className="flex items-center gap-2.5 text-[#3b4551]"><ul aria-label="Features" className="hidden items-center gap-2.5 @md:flex">{(property.signs ?? []).map((one) => <li key={one} title={one}><FeatureSign name={one} size={16} /><span className="sr-only">{one}</span></li>)}</ul>
                            {onFeatures ? <button type="button" onClick={onFeatures} aria-label={`Features of ${property.address}`} title="Features" className="relative z-10 -mr-2 grid size-11 place-items-center rounded-pill text-ink hover:bg-canvas md:size-9"><Ellipsis size={20} aria-hidden /></button> : <a href={`${property.href}#features`} aria-label={`All features of ${property.address}`} className="relative z-10 -mr-2 grid size-11 place-items-center rounded-pill text-ink hover:bg-canvas md:size-9"><Ellipsis size={20} aria-hidden /></a>}</div>
                    </div>
                </div>
            </div>
            <AboutBonus open={why} onClose={() => setWhy(false)} />
        </article>
    );
}

/** In Victoria an agent must show one for a home for sale. */
function PriceGuide({ property }: { property: Property }) {
    return <a href={`${property.href}#guide`} aria-label={`Price guide of ${property.address}`} className="relative z-10 inline-flex min-h-9 shrink-0 items-center text-[0.84rem] text-[#3b4551] underline hover:text-action-dark max-md:min-h-11">Price guide</a>;
}

function AboutBonus({ open, onClose }: { open: boolean; onClose: () => void }) {
    return <Dialog title="Socialiser Network Bonus" open={open} onClose={onClose}><p>The SNB is a bonus for the people who do the most to get this property seen. It is shared by one network of up to 5 members, or by 5 separate people. Each share depends on their own checked engagement.</p><p className="mt-3">It is paid when the campaign ends, whether the property sells or the seller withdraws it. The more you share, the bigger your part.</p></Dialog>;
}

function IconButton({ label, pressed, onClick, children }: { label: string; pressed?: boolean; onClick?: () => void; children: ReactNode }) {
    return <button type="button" aria-label={label} title={label} aria-pressed={pressed} onClick={onClick} className={`grid size-11 place-items-center rounded-pill text-ink hover:bg-canvas md:size-9 ${pressed && label === 'Compare' ? 'bg-action-soft text-action-dark' : ''}`}>{children}</button>;
}

/** A small sign on the photo while buyers can offer, with the time that is left. It starts to count after the page is there, so nobody sees an old time. */
function LiveOffers({ ends }: { ends?: string }) {
    const [left, setLeft] = useState<number | null>(null);
    useEffect(() => {
        if (!ends) return;
        const look = () => setLeft(Math.max(0, new Date(ends).getTime() - Date.now()));
        look();
        const timer = setInterval(look, 1000);
        return () => clearInterval(timer);
    }, [ends]);
    const [days, rest] = [Math.floor((left ?? 0) / 86_400_000), Math.floor(((left ?? 0) % 86_400_000) / 1000)];
    const clock = [Math.floor(rest / 3600), Math.floor((rest % 3600) / 60), rest % 60].map((one) => String(one).padStart(2, '0')).join(':');
    return <span className="pointer-events-none absolute top-2.5 left-2.5 flex items-center gap-1.5 rounded-pill bg-white/95 px-2.5 py-1 text-xs font-bold text-[#132544] shadow"><span aria-hidden className="size-2 rounded-pill bg-[#dc3545] motion-safe:animate-pulse" />Live offers{left !== null && left > 0 && <span aria-hidden className="font-semibold tabular-nums">{days > 0 ? `${days}d ${clock}` : clock}</span>}</span>;
}

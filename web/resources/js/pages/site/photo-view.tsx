import { ArrowLeft, ChevronLeft, ChevronRight, EnvelopeFull, GridFour, Heart, HeartFull, Map as MapSign, MapPin, PanelsTopLeft, Photo as PhotoSign, Play, Split, Square, Tour3d, VideoBox, type LucideIcon } from '@/ui/icons';
import { useCallback, useEffect, useRef, useState, type ReactNode } from 'react';
import type { MapSpec } from '@/lib/map';
import { AdvertSlide, AdvertTile, type Advert } from '@/ui/public/advert';
import PlaceMap from './place-map';
import { PhotoMark } from '@/ui/public/photo-mark';
import { Watch, type Player } from './watch';

export type Photo = { id: number; caption: string | null; /** The room, and what the agent wrote. */ words?: string | null; urls: { s: string; m: string; l: string } | null };
type Part = 'photos' | 'plan' | 'video' | 'tour' | 'map';
type Layout = 'grid' | 'first' | 'list';
export type ViewProps = {
    photos: Photo[]; name: string; start: { part: Part; at: number }; close: () => void;
    plans: Photo[]; video: Player; tour: Player; map: MapSpec | null; place: { lat: number; lng: number } | null;
    /** In the list beside the photo, and after the last photo. Never between two photos. */
    tile?: Advert; last?: Advert;
    /** The words across each photo of a home in Early Access. */
    mark?: string | null; onSee?: (index: number) => void;
    saved: boolean; onSave: () => void; onAsk: (() => void) | null;
};
const layouts: [Layout, string, LucideIcon][] = [['grid', 'Two in a row', GridFour], ['first', 'First one large', Split], ['list', 'One in a row', Square]];

/** The whole screen for the photos: a list on the left and one large, as on the website before. A phone shows the list first. */
export function PhotoView({ photos, name, start, close, plans, video, tour, map, place, tile, last, saved, onSave, onAsk, mark, onSee }: ViewProps) {
    const box = useRef<HTMLDialogElement>(null);
    const list = useRef<HTMLUListElement>(null);
    const [part, setPart] = useState<Part>(start.part);
    const [at, setAt] = useState(start.at);
    // On a phone there is room for the list or the large photo, not for both.
    const [large, setLarge] = useState(start.part !== 'photos');
    const [layout, setLayout] = useState<Layout>('first');
    const slides = photos.length + (last ? 1 : 0);
    const turn = useCallback((by: number) => setAt((now) => (now + by + slides) % slides), [slides]);
    const alt = (index: number) => photos[index]?.words ?? `${name}, photo ${index + 1}`;

    useEffect(() => {
        const before = document.documentElement.style.overflow;
        document.documentElement.style.overflow = 'hidden';
        box.current?.showModal();
        return () => { document.documentElement.style.overflow = before; };
    }, []);
    // On a wide screen the large photo always stands beside the list.
    useEffect(() => { if (part === 'photos' && at < photos.length && (large || window.matchMedia('(width >= 48rem)').matches)) onSee?.(at); }, [at, large, part, photos.length, onSee]);
    useEffect(() => { list.current?.querySelector('[aria-current="true"]')?.scrollIntoView({ block: 'nearest' }); }, [at, layout, large]);
    // Arrow keys and a swipe turn the photo. The two buttons do the same for everyone else.
    useEffect(() => {
        const view = box.current;
        if (!view || part !== 'photos') return;
        const key = (event: KeyboardEvent) => { if ((event.target as Element).closest('dialog') !== view) return; if (event.key === 'ArrowRight') turn(1); if (event.key === 'ArrowLeft') turn(-1); };
        view.addEventListener('keydown', key);
        return () => view.removeEventListener('keydown', key);
    }, [part, turn]);

    const from = useRef<number | null>(null);
    const see = (index: number) => { setPart('photos'); setAt(index); setLarge(true); };
    const go = (next: Part) => { setPart(next); setLarge(next !== 'photos'); };
    const parts = ([['photos', 'Photos', PhotoSign, true], ['plan', 'Floor plan', PanelsTopLeft, plans.length > 0], ['video', 'Video', VideoBox, video !== null], ['tour', '3D tour', Tour3d, tour !== null], ['map', 'Map', MapSign, place !== null && map !== null]] as [Part, string, LucideIcon, boolean][]);
    const big = layout === 'list' ? 'col-span-2' : '';
    const thumb = 'relative block w-full overflow-hidden rounded-sm border border-line-strong';
    const badge = 'absolute bottom-1 left-1 rounded-sm px-1.5 py-0.5 text-xs font-bold text-white';
    const round = 'absolute top-1/2 z-10 grid size-12 -translate-y-1/2 place-items-center rounded-pill border border-white/15 bg-strip/85 text-white hover:bg-black';
    const still = photos[1]?.urls?.m ?? photos[0]?.urls?.m;
    return (
        <dialog ref={box} onClose={close} aria-label={`Photos of ${name}`} {...(mark ? { onContextMenu: (event: { preventDefault: () => void }) => event.preventDefault() } : {})} className={`size-full max-h-none max-w-none overflow-hidden bg-[#212529] p-0 text-white ${mark ? 'print:hidden' : ''}`}>
            <div className="flex h-dvh flex-col">
                <div className="grid shrink-0 grid-cols-[1fr_auto_1fr] items-center gap-1 px-1.5 py-1 md:gap-3 md:px-4 md:py-1.5">
                    <button type="button" onClick={() => (large && part === 'photos' && window.matchMedia('(width < 48rem)').matches ? setLarge(false) : box.current?.close())} className="flex min-h-11 w-fit items-center gap-2 rounded-control px-2 font-medium hover:bg-white/10"><ArrowLeft size={20} aria-hidden /><span>Back</span></button>
                    <div role="group" aria-label="What to see" className="flex md:gap-2">{parts.map(([key, label, Icon, has]) => <button key={key} type="button" disabled={!has} title={has ? label : `${label}: none for this home`} aria-label={label} aria-pressed={part === key} onClick={() => go(key)} className={`grid size-11 place-items-center rounded-control ${has ? '' : 'opacity-35 max-md:hidden'} ${part === key ? 'bg-white/20' : 'text-white/75 enabled:hover:bg-white/10'}`}><Icon size={28} aria-hidden /></button>)}</div>
                    <div className="flex justify-end gap-2"><button type="button" aria-pressed={saved} onClick={onSave} className="flex min-h-11 items-center gap-1.5 rounded-control border border-white/80 px-3 font-medium hover:bg-white/10 lg:min-h-9">{saved ? <HeartFull size={17} aria-hidden className="text-[#ff6b78]" /> : <Heart size={17} aria-hidden />}<span className="max-md:sr-only">{saved ? 'Saved' : 'Save'}</span></button>{onAsk && <button type="button" onClick={onAsk} className="flex min-h-11 items-center gap-1.5 rounded-control bg-[#dc3545] px-3 font-medium whitespace-nowrap hover:bg-[#c82333] max-md:hidden lg:min-h-9"><EnvelopeFull size={16} aria-hidden />Request Details</button>}</div>
                </div>
                <div className="flex min-h-0 flex-1">
                    <div className={`flex min-h-0 flex-col bg-surface text-ink md:w-72 lg:w-[21.375rem] ${large ? 'max-md:hidden' : 'max-md:w-full'}`}>
                        <div className="shrink-0 px-4 pt-4 pb-3 lg:px-6"><h2 className="font-semibold">{name}</h2><div className="mt-1 flex items-center justify-between gap-3"><p className="text-lg">{photos.length} {photos.length === 1 ? 'photo' : 'photos'}</p><div role="group" aria-label="How the photos stand" className="flex overflow-hidden rounded-control border border-line-strong">{layouts.map(([key, label, Icon]) => <button key={key} type="button" title={label} aria-label={label} aria-pressed={layout === key} onClick={() => setLayout(key)} className={`grid h-11 w-11 place-items-center border-l border-line-strong first:border-l-0 lg:h-9 lg:w-10 ${layout === key ? 'bg-line' : 'hover:bg-canvas'}`}><Icon size={20} aria-hidden className={key === 'first' ? 'rotate-90' : ''} /></button>)}</div></div></div>
                        <ul ref={list} className="grid min-h-0 flex-1 auto-rows-min grid-cols-2 gap-2 overflow-y-auto overscroll-contain px-2 pt-0.5 pb-3">
                            {photos.map((one, index) => { const wide = layout === 'list' || (layout === 'first' && index === 0); return <li key={one.id} className={wide ? 'col-span-2' : ''}><button type="button" aria-label={`Photo ${index + 1}`} aria-current={part === 'photos' && at === index ? 'true' : undefined} onClick={() => see(index)} className={`${thumb} aspect-4/3 ${part === 'photos' && at === index ? 'outline-4 -outline-offset-4 outline-action' : ''}`}><PhotoMark words={mark} small /><img src={wide ? one.urls?.m : one.urls?.s} alt={alt(index)} loading={index < 8 ? 'eager' : 'lazy'} className="size-full object-cover" /></button></li>; })}
                            {tile && <li className={big}><AdvertTile advert={tile} className={`${thumb} aspect-4/3`} /></li>}
                            {video && <li className={big}><button type="button" onClick={() => go('video')} className={`${thumb} aspect-4/3 bg-strip`}>{still && <img src={still} alt="" loading="lazy" className="size-full object-cover opacity-75" />}<span className="absolute inset-0 grid place-items-center"><span className="grid size-11 place-items-center rounded-pill bg-white text-strip"><Play size={24} aria-hidden /></span></span><span className={`${badge} bg-[#dc3545]`}>VIDEO</span></button></li>}
                            {place && map && <li className={big}><button type="button" onClick={() => go('map')} className={`${thumb} grid aspect-4/3 place-content-center justify-items-center gap-1 bg-[#e9ecef] text-sm font-bold`}><MapPin size={30} aria-hidden className="text-[#dc3545]" />MAP VIEW<span className={`${badge} bg-[#198754]`}>MAP</span></button></li>}
                        </ul>
                        {onAsk && <div className="shrink-0 border-t border-line p-3 md:hidden"><button type="button" onClick={onAsk} className="flex min-h-12 w-full items-center justify-center gap-2 rounded-control bg-[#dc3545] font-semibold text-white"><EnvelopeFull size={18} aria-hidden />Request Details</button></div>}
                    </div>
                    <div className={`relative min-w-0 flex-1 ${large ? '' : 'max-md:hidden'}`}>
                        {part === 'photos' ? <>
                            <div className="absolute inset-0 grid touch-pan-y place-items-center px-0 pt-2 pb-12 md:px-24" onPointerDown={(event) => { from.current = event.clientX; }} onPointerUp={(event) => { const by = from.current === null ? 0 : event.clientX - from.current; from.current = null; if (Math.abs(by) > 60) turn(by < 0 ? 1 : -1); }}>{last && at === photos.length ? <AdvertSlide advert={last} /> : <div className={mark ? 'relative' : 'contents'}><img key={at} src={photos[at]?.urls?.l} alt={alt(at)} draggable={false} className={`max-w-full object-contain select-none ${mark ? 'max-h-[calc(100dvh-7.5rem)]' : 'max-h-full min-h-0'}`} /><PhotoMark words={mark} /></div>}</div>
                            {slides > 1 && <><button type="button" onClick={() => turn(-1)} aria-label="Photo before" className={`${round} left-2 md:left-8`}><ChevronLeft size={26} aria-hidden /></button><button type="button" onClick={() => turn(1)} aria-label="Next photo" className={`${round} right-2 md:right-8`}><ChevronRight size={26} aria-hidden /></button></>}
                            <p aria-live="polite" className="absolute inset-x-0 bottom-3.5 text-center text-white/75">{at < photos.length && photos[at]?.words && <span className="mx-auto line-clamp-2 block max-w-3xl px-4 text-white">{photos[at]?.words}</span>}{at === photos.length ? 'After the photos' : `${at + 1} of ${photos.length}`}</p>
                        </> : <div className="absolute inset-0 overflow-y-auto p-3 md:p-8"><div className="mx-auto grid min-h-full max-w-5xl content-center gap-3">
                            {part === 'plan' && <Titled title="Floor Plan">{plans.map((one, index) => <div key={one.id} className="relative"><img src={one.urls?.l} alt={one.caption ?? `Floor plan ${index + 1}`} draggable={!mark} className="w-full rounded-card bg-white object-contain" /><PhotoMark words={mark} /></div>)}</Titled>}
                            {part === 'video' && <Titled title="Property Video"><Watch player={video} label="Play the video" picture={photos[1]?.urls?.l ?? photos[0]?.urls?.l} /></Titled>}
                            {part === 'tour' && <Titled title="3D Tour"><Watch player={tour} label="Walk through the home" picture={photos[2]?.urls?.l ?? photos[0]?.urls?.l} /></Titled>}
                            {part === 'map' && map && place && <Titled title="Location Map"><div className="text-ink"><PlaceMap map={map} place={place} name={name} tall="h-[70dvh]" /></div></Titled>}
                        </div></div>}
                    </div>
                </div>
            </div>
        </dialog>
    );
}

const Titled = ({ title, children }: { title: string; children: ReactNode }) => <><h2 className="text-center text-xl font-semibold">{title}</h2>{children}</>;

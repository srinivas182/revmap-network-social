import { Images, Play } from '@/ui/icons';
import { useCallback, useRef, useState } from 'react';
import { PhotoMark } from '@/ui/public/photo-mark';
import { PhotoView, type Photo, type ViewProps } from './photo-view';

export type { Photo } from './photo-view';

/** On a phone the photos slide under a finger. On a wide screen one is large with three beside it: the video first, then photos. */
export function Gallery({ photos, onLook, plain = false, ...view }: { photos: Photo[]; /** Basic: one photo, and nothing beside it. */ plain?: boolean; onLook?: (what: 'photos' | 'video' | 'allphotos') => void } & Omit<ViewProps, 'photos' | 'start' | 'close' | 'onSee'>) {
    const [open, setOpen] = useState<{ part: 'photos' | 'video'; at: number } | null>(null);
    const [at, setAt] = useState(0);
    /** Each photo that stood large on the screen. All of them says that somebody is serious. */
    const seen = useRef(new Set<number>());
    const count = photos.filter((one) => one.urls !== null).length;
    const see = useCallback((index: number) => { if (index < 0 || index >= count) return; seen.current.add(index); if (seen.current.size === count) onLook?.('allphotos'); }, [count, onLook]);
    const all = photos.filter((one) => one.urls !== null);
    if (all.length === 0) return <div className="grid aspect-3/2 max-h-96 w-full place-items-center bg-linear-to-br from-[#cfe3f7] to-[#dff3e8] text-lg text-ink-soft">Photos coming soon</div>;
    const { name, video, mark } = view;
    // Somebody who may not keep these photos: no menu, no dragging and no print.
    const keep = mark ? { onContextMenu: (event: { preventDefault: () => void }) => event.preventDefault(), onDragStart: (event: { preventDefault: () => void }) => event.preventDefault() } : {};
    const hide = mark ? 'print:hidden' : '';
    const alt = (index: number) => all[index]?.words ?? `${name}, photo ${index + 1}`;
    const show = (index: number) => { onLook?.('photos'); setOpen({ part: 'photos', at: index }); };
    // A home from a CRM can have two or three photos. Then fewer stand beside the large one.
    const small = plain ? 0 : Math.min(video ? 2 : 3, all.length - 1);
    const beside = small > 0;
    const more = all.length - small - 1;
    const rows = small + (video ? 1 : 0);
    return (
        <>
            <div {...keep} className={`relative -mx-4 md:hidden ${hide}`}>
                <div onScroll={(event) => { const to = Math.round(event.currentTarget.scrollLeft / event.currentTarget.clientWidth); setAt(to); see(to); }} className="flex snap-x snap-mandatory overflow-x-auto [scrollbar-width:none]">{all.map((one, index) => <button key={one.id} type="button" onClick={() => show(index)} aria-label={`Open photo ${index + 1}`} className="relative w-full shrink-0 snap-center"><PhotoMark words={mark} /><img src={one.urls?.m} alt={alt(index)} loading={index < 2 ? 'eager' : 'lazy'} fetchPriority={index === 0 ? 'high' : undefined} className="aspect-4/3 w-full object-cover" /></button>)}</div>
                <button type="button" onClick={() => show(at)} aria-label={`Open all ${all.length} photos`} className="absolute right-2 bottom-2 grid min-h-11 min-w-11 place-items-end"><span className="flex items-center gap-1.5 rounded-pill bg-black/60 px-2.5 py-1 text-sm font-semibold text-white"><Images size={16} aria-hidden />{all.length}</span></button>
            </div>
            <div {...keep} className={`relative grid gap-1 max-md:hidden ${hide} ${beside ? 'aspect-[1021/560] grid-cols-[2.69fr_1fr]' : ''}`}>
                <button type="button" onClick={() => show(0)} aria-label="Open the photos" className="relative min-h-0"><PhotoMark words={mark} /><img src={all[0]?.urls?.l} alt={alt(0)} fetchPriority="high" className={`w-full object-cover ${beside ? 'h-full' : plain ? 'aspect-16/9 rounded-2xl' : 'max-h-[35rem]'}`} /></button>
                {beside && <div className={`grid min-h-0 gap-1 ${rows === 1 ? 'grid-rows-1' : rows === 2 ? 'grid-rows-2' : 'grid-rows-3'}`}>
                    {video && <button type="button" onClick={() => { onLook?.('video'); setOpen({ part: 'video', at: 0 }); }} aria-label="Open the video" className="relative min-h-0"><img src={(all[3] ?? all[1])?.urls?.m} alt="" className="size-full object-cover" /><span className="absolute inset-0 grid place-items-center"><span className="grid size-16 place-items-center rounded-pill bg-white/95 text-strip"><Play size={34} aria-hidden className="ml-0.5" /></span></span></button>}
                    {all.slice(1, small + 1).map((one, index) => { const last = index === small - 1 && more > 0; return <button key={one.id} type="button" onClick={() => show(index + 1)} aria-label={last ? `Open all ${all.length} photos` : `Open photo ${index + 2}`} className="relative min-h-0"><PhotoMark words={mark} small /><img src={one.urls?.m} alt={alt(index + 1)} className="size-full object-cover" />{last && <span className="absolute right-2 bottom-2 flex items-center gap-1.5 rounded-pill bg-black/60 px-2.5 py-1 text-sm font-semibold text-white"><Images size={16} aria-hidden />{all.length}</span>}</button>; })}
                </div>}
                {!beside && all.length > 1 && <button type="button" onClick={() => show(0)} aria-label={`Open all ${all.length} photos`} className="absolute right-3 bottom-3 grid min-h-11 min-w-11 place-items-end"><span className="flex items-center gap-1.5 rounded-pill bg-black/60 px-2.5 py-1 text-sm font-semibold text-white"><Images size={16} aria-hidden />{all.length}</span></button>}
            </div>
            {open !== null && <PhotoView photos={all} start={open} close={() => setOpen(null)} onSee={see} {...view} />}
        </>
    );
}

import { ChevronLeft, ChevronRight, Images, X } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';

export type Photo = { id: number; caption: string | null; urls: { s: string; m: string; l: string } | null };

/** On a phone the photos slide under a finger. On a wide screen one is large with three beside it. */
export function Gallery({ photos, name }: { photos: Photo[]; name: string }) {
    const [open, setOpen] = useState<number | null>(null);
    const [at, setAt] = useState(0);
    const all = photos.filter((one) => one.urls !== null);
    if (all.length === 0) return <div className="grid aspect-3/2 max-h-96 w-full place-items-center rounded-card bg-linear-to-br from-[#cfe3f7] to-[#dff3e8] text-lg text-ink-soft">Photos coming soon</div>;
    const alt = (index: number) => all[index]?.caption ?? `${name}, photo ${index + 1}`;
    return (
        <>
            <div className="relative -mx-4 md:hidden">
                <div onScroll={(event) => setAt(Math.round(event.currentTarget.scrollLeft / event.currentTarget.clientWidth))} className="flex snap-x snap-mandatory overflow-x-auto [scrollbar-width:none]">{all.map((one, index) => <button key={one.id} type="button" onClick={() => setOpen(index)} aria-label={`Open photo ${index + 1}`} className="w-full shrink-0 snap-center"><img src={one.urls?.m} alt={alt(index)} loading={index < 2 ? 'eager' : 'lazy'} fetchPriority={index === 0 ? 'high' : undefined} className="aspect-4/3 w-full object-cover" /></button>)}</div>
                <span className="pointer-events-none absolute right-3 bottom-3 rounded-pill bg-black/75 px-3 py-1 text-white">{at + 1} of {all.length} photos</span>
            </div>
            <div className={`relative grid gap-1.5 max-md:hidden ${all.length > 3 ? 'grid-cols-[2.7fr_1fr]' : ''}`}>
                <button type="button" onClick={() => setOpen(0)} aria-label="Open the photos" className="relative"><img src={all[0]?.urls?.l} alt={alt(0)} fetchPriority="high" className={`w-full rounded-l-card object-cover ${all.length > 3 ? 'h-[34rem]' : 'max-h-[34rem] rounded-r-card'}`} /></button>
                {all.length > 3 && <div className="grid h-[34rem] grid-rows-3 gap-1.5">{all.slice(1, 4).map((one, index) => <button key={one.id} type="button" onClick={() => setOpen(index + 1)} aria-label={`Open photo ${index + 2}`} className="min-h-0"><img src={one.urls?.m} alt={alt(index + 1)} className="size-full object-cover" /></button>)}</div>}
                <button type="button" onClick={() => setOpen(0)} className={`absolute bottom-4 flex min-h-11 items-center gap-2 rounded-pill bg-black/75 px-4 text-white ${all.length > 3 ? 'left-4' : 'right-4'}`}><Images size={18} aria-hidden />1 of {all.length} photos</button>
            </div>
            {open !== null && <Lightbox photos={all} at={open} alt={alt} go={setOpen} close={() => setOpen(null)} />}
        </>
    );
}

function Lightbox({ photos, at, alt, go, close }: { photos: Photo[]; at: number; alt: (index: number) => string; go: (at: number) => void; close: () => void }) {
    const ref = useRef<HTMLDialogElement>(null);
    const turn = (by: number) => go((at + by + photos.length) % photos.length);
    useEffect(() => { ref.current?.showModal(); }, []);
    // Arrow keys and a swipe turn the photo. The two buttons do the same for everyone else.
    useEffect(() => {
        const box = ref.current;
        if (!box) return;
        let from = 0;
        const step = (by: number) => go((at + by + photos.length) % photos.length);
        const key = (event: KeyboardEvent) => { if (event.key === 'ArrowRight') step(1); if (event.key === 'ArrowLeft') step(-1); };
        const down = (event: PointerEvent) => { from = event.clientX; };
        const up = (event: PointerEvent) => { if (Math.abs(event.clientX - from) > 60) step(event.clientX < from ? 1 : -1); };
        box.addEventListener('keydown', key);
        box.addEventListener('pointerdown', down);
        box.addEventListener('pointerup', up);
        return () => { box.removeEventListener('keydown', key); box.removeEventListener('pointerdown', down); box.removeEventListener('pointerup', up); };
    }, [at, go, photos.length]);
    const round = 'absolute z-10 grid size-12 place-items-center rounded-pill bg-white/90 text-ink';
    return (
        <dialog ref={ref} onClose={close} aria-label="Photos" className="size-full max-h-none max-w-none bg-black/95 text-white">
            <div className="grid size-full place-items-center"><img key={at} src={photos[at]?.urls?.l} alt={alt(at)} draggable={false} className="max-h-dvh max-w-full object-contain select-none" /></div>
            <button type="button" onClick={() => ref.current?.close()} aria-label="Close" className={`${round} top-4 right-4`}><X size={24} aria-hidden /></button>
            {photos.length > 1 && <><button type="button" onClick={() => turn(-1)} aria-label="Photo before" className={`${round} top-1/2 left-4`}><ChevronLeft size={26} aria-hidden /></button><button type="button" onClick={() => turn(1)} aria-label="Next photo" className={`${round} top-1/2 right-4`}><ChevronRight size={26} aria-hidden /></button></>}
            <p aria-live="polite" className="absolute inset-x-0 bottom-5 text-center">{at + 1} of {photos.length}</p>
        </dialog>
    );
}

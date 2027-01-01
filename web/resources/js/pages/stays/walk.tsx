import { useEffect, useRef, useState } from 'react';
import { ChevronLeft, ChevronRight, X } from '@/ui/icons';
import { AdvertRoom, type Advert } from '@/ui/public/advert';
import type { Shot } from './parts';

/** The home room by room. One photo for each room here, and every photo on the whole screen after a press. */
export function Walk({ photos, last }: { photos: Shot[]; last?: Advert }) {
    const [at, setAt] = useState<number | null>(null);
    const rooms = photos.filter((one, index) => photos.findIndex((first) => first.room === one.room) === index);
    // As many tiles in a row as leave the fewest gaps in the last one.
    const tiles = rooms.length + Number(last !== undefined);
    const gap = (many: number) => (many - (tiles % many)) % many;
    const row = [4, 5, 3].reduce((best, many) => (gap(many) < gap(best) ? many : best));
    return (
        <>
            <div className="mb-3 flex items-center justify-between gap-4"><h2 className="text-2xl font-bold sm:text-[1.7rem]">Walk through the home</h2><button type="button" onClick={() => setAt(0)} className="min-h-11 shrink-0 font-semibold text-stay-dark hover:underline">See all {photos.length}<span className="max-sm:hidden"> photos</span></button></div>
            <ul className={`grid grid-cols-2 gap-x-3 gap-y-4 sm:gap-x-4 md:grid-cols-3 ${{ 3: '', 4: 'lg:grid-cols-4', 5: 'lg:grid-cols-5' }[row]}`}>{rooms.map((one) => { const many = photos.filter((other) => other.room === one.room).length; return <li key={one.id}><button type="button" onClick={() => setAt(photos.indexOf(one))} className="group block w-full text-center"><img src={one.s} alt="" loading="lazy" className="aspect-3/2 w-full rounded-xl object-cover ring-stay transition group-hover:ring-4 group-focus-visible:ring-4" /><span className="mt-1.5 block font-semibold">{one.room}{many > 1 && <span className="font-normal text-ink-soft"> {many}</span>}</span></button></li>; })}{last && <li className={tiles % 2 === 1 ? 'max-md:col-span-2 max-md:[&_img]:aspect-5/2' : ''}><AdvertRoom advert={last} /></li>}</ul>
            {at !== null && <Whole photos={photos} start={at} close={() => setAt(null)} />}
        </>
    );
}

/** The whole photo, never cut. Swipe, press a side, or use the arrows of the keyboard. */
export function Whole({ photos, start, close }: { photos: Shot[]; start: number; close: () => void }) {
    const box = useRef<HTMLDialogElement>(null);
    const row = useRef<HTMLDivElement>(null);
    const [at, setAt] = useState(start);
    const move = (to: number) => { const next = Math.max(0, Math.min(photos.length - 1, to)); row.current?.scrollTo({ left: next * row.current.clientWidth, behavior: 'smooth' }); };
    useEffect(() => { box.current?.showModal(); if (row.current) row.current.scrollLeft = start * row.current.clientWidth; }, [start]);
    useEffect(() => {
        const press = (event: KeyboardEvent) => { const by = { ArrowRight: 1, ArrowLeft: -1 }[event.key]; const wide = row.current?.clientWidth ?? 0; if (by) row.current?.scrollTo({ left: (Math.round(row.current.scrollLeft / wide) + by) * wide, behavior: 'smooth' }); };
        window.addEventListener('keydown', press);
        return () => window.removeEventListener('keydown', press);
    }, []);
    const room = photos[at]?.room ?? '';
    const side = 'absolute top-1/2 grid size-13 -translate-y-1/2 place-items-center rounded-pill bg-white/90 text-ink shadow-lg disabled:opacity-0 max-sm:hidden';
    return (
        <dialog ref={box} aria-label="Photos of the home" onClose={close} className="m-0 h-dvh max-h-none w-screen max-w-none bg-[#0b1220] p-0 text-white backdrop:bg-[#0b1220]">
            <div className="flex h-full flex-col">
                <div className="flex gap-1 px-3 pt-3" aria-hidden>{photos.length <= 30 && photos.map((one, index) => <span key={one.id} className={`h-1 flex-1 rounded-pill ${index <= at ? 'bg-white' : 'bg-white/35'}`} />)}</div>
                <div className="flex items-center justify-between py-1.5 pr-2 pl-4"><p role="status" className="text-lg font-semibold">{room}, {at + 1} of {photos.length}</p><button type="button" aria-label="Close" onClick={() => box.current?.close()} className="grid size-12 place-items-center rounded-pill hover:bg-white/15"><X size={26} aria-hidden /></button></div>
                <div className="relative min-h-0 flex-1">
                    <div ref={row} onScroll={(event) => setAt(Math.round(event.currentTarget.scrollLeft / Math.max(1, event.currentTarget.clientWidth)))} className="flex h-full snap-x snap-mandatory overflow-x-auto [scrollbar-width:none]">{photos.map((one, index) => <div key={one.id} className="grid h-full w-full shrink-0 snap-center place-items-center p-2"><img src={one.l} alt={`${one.room}, ${index + 1}`} loading={Math.abs(index - start) < 2 ? 'eager' : 'lazy'} className="max-h-full max-w-full rounded-xl object-contain" /></div>)}</div>
                    <button type="button" aria-label="Photo before" disabled={at === 0} onClick={() => move(at - 1)} className={`${side} left-4`}><ChevronLeft size={26} aria-hidden /></button>
                    <button type="button" aria-label="Photo after" disabled={at === photos.length - 1} onClick={() => move(at + 1)} className={`${side} right-4`}><ChevronRight size={26} aria-hidden /></button>
                </div>
                <ul className="flex shrink-0 gap-2 overflow-x-auto p-3 [scrollbar-width:none] sm:justify-center">{photos.filter((one, index) => photos.findIndex((first) => first.room === one.room) === index).map((one) => <li key={one.id}><button type="button" aria-pressed={one.room === room} onClick={() => move(photos.indexOf(one))} className="min-h-11 rounded-pill border border-white/40 px-4 font-medium whitespace-nowrap aria-pressed:bg-white aria-pressed:text-ink">{one.room}</button></li>)}</ul>
            </div>
        </dialog>
    );
}

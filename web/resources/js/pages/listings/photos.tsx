import { router } from '@inertiajs/react';
import { ArrowLeft, ArrowRight, Grip, ImagePlus, Pencil, RotateCw, Sparkles, Star, Trash2 } from '@/ui/icons';
import { useEffect, useRef, useState } from 'react';
import { Button } from '@/ui/button';
import { Badge } from '@/ui/card';
import { Dialog } from '@/ui/dialog';
import { TextArea } from '@/ui/text-area';
import type { Photo } from './types';

/** Add many at once, drag them in, move with buttons. Works by touch, mouse and keyboard. */
/** Photos first, floor plans in a part of their own. */
export function Photos({ listing, media, locked, needed = 1 }: { listing: number; media: Photo[]; locked: boolean; needed?: number }) {
    const [photos, plans] = [media.filter((one) => one.kind !== 'floorplan'), media.filter((one) => one.kind === 'floorplan')];
    return <><Some listing={listing} media={photos} all={media} kind="photo" locked={locked} needed={needed} />{(plans.length > 0 || !locked) && <section className="mt-6 border-t border-line pt-5"><h3 className="mb-3 font-semibold">Floor plan</h3><Some listing={listing} media={plans} all={media} kind="floorplan" locked={locked} needed={0} /></section>}</>;
}

/** The same names as on the server. */
const rooms = ['Front', 'Living room', 'Kitchen', 'Dining', 'Main bedroom', 'Bedroom', 'Bathroom', 'Ensuite', 'Laundry', 'Study', 'Hallway', 'Outdoor area', 'Garden', 'Pool', 'Garage', 'View', 'From above', 'Land', 'Office', 'Shop floor', 'Warehouse', 'Other'];

/** Smaller than 1200 x 800, either way round. A picture that the browser cannot open is left to the site. */
async function isSmall(file: File): Promise<boolean> {
    try {
        const picture = await createImageBitmap(file);
        const [long, short] = [Math.max(picture.width, picture.height), Math.min(picture.width, picture.height)];
        picture.close();
        return long < 1200 || short < 800;
    } catch { return false; }
}

function Some({ listing, media, all, kind, locked, needed }: { listing: number; media: Photo[]; all: Photo[]; kind: Photo['kind']; locked: boolean; needed: number }) {
    const [progress, setProgress] = useState<number | null>(null);
    const [problem, setProblem] = useState<string | null>(null);
    const [small, setSmall] = useState(0);
    const input = useRef<HTMLInputElement>(null);
    const waiting = media.some((one) => one.status === 'waiting');
    useEffect(() => {
        if (!waiting) return;
        const timer = setInterval(() => router.reload({ only: ['listing'] }), 2500);
        return () => clearInterval(timer);
    }, [waiting]);
    // AI looks at them a moment after they are ready. The page asks a few times, and then no more.
    const unnamed = kind === 'photo' && !locked && !waiting && media.some((one) => one.status === 'ready' && !one.room);
    const sent = useRef(false);
    useEffect(() => {
        if (!unnamed || !sent.current) return;
        let times = 0;
        const timer = setInterval(() => { times += 1; if (times > 10) clearInterval(timer); else router.reload({ only: ['listing'] }); }, 4000);
        return () => clearInterval(timer);
    }, [unnamed]);
    const add = (files: FileList | null) => {
        if (!files?.length) return;
        setProblem(null);
        setSmall(0);
        sent.current = true;
        if (kind === 'photo') void Promise.all([...files].map(isSmall)).then((all) => setSmall(all.filter(Boolean).length));
        router.post(`/listings/${listing}/photos`, { photos: [...files], kind }, {
            forceFormData: true, preserveScroll: true, preserveState: true, onProgress: (event) => setProgress(event?.percentage ?? 0), onFinish: () => { setProgress(null); if (input.current) input.current.value = ''; },
            onError: (errors) => setProblem(Object.values(errors)[0] ?? 'Please try again.'),
        });
    };
    const move = (from: number, to: number) => {
        const mine = media.map((one) => one.id);
        const [one] = mine.splice(from, 1);
        if (one !== undefined) mine.splice(to, 0, one);
        const rest = all.filter((some) => some.kind !== kind).map((some) => some.id);
        const order = kind === 'photo' ? [...mine, ...rest] : [...rest, ...mine];
        router.put(`/listings/${listing}/photos`, { order }, { preserveScroll: true, preserveState: true });
    };
    const [saying, setSaying] = useState<Photo | null>(null);
    const [words, setWords] = useState('');
    const save = (one: Photo, change: { room?: string | null; caption?: string | null }) => router.put(`/listings/${listing}/photos/${one.id}`, change, { preserveScroll: true, preserveState: true });
    const [held, setHeld] = useState<number | null>(null);
    const [over, setOver] = useState<number | null>(null);
    const tool = 'grid size-11 place-items-center rounded-control bg-surface/95 text-ink shadow hover:bg-canvas disabled:opacity-40';
    return (
        <div>
            {!locked && (
                <label className="relative flex min-h-32 cursor-pointer flex-col items-center justify-center gap-2 rounded-card border-2 border-dashed border-line-strong bg-canvas p-5 text-center focus-within:border-action hover:border-action">
                    <ImagePlus size={30} aria-hidden className="text-action" /><span className="text-lg font-semibold">{progress === null ? (kind === 'photo' ? 'Add photos' : 'Add a floor plan') : `Sending ${Math.round(progress)}%`}</span><span className="text-ink-soft">{kind === 'photo' ? `Choose many at once, or drop them here. The first one is the main photo.${needed > 1 ? ` Add ${needed} or more: one large photo, and three beside it.` : ''} Best is 1600 x 1200 or larger, and at least 1200 x 800.` : 'A picture of the plan: JPG, PNG or WebP.'}</span>
                    <input ref={input} type="file" multiple accept="image/jpeg,image/png,image/webp" className="absolute inset-0 cursor-pointer opacity-0" onChange={(event) => add(event.target.files)} />
                </label>
            )}
            {problem && <p role="alert" className="mt-2 font-medium text-bad">{problem}</p>}
            {small > 0 && <p role="status" className="mt-2 font-medium text-warn">{small === 1 ? 'One photo is' : `${small} photos are`} smaller than 1200 x 800. It is saved, but it can look unsharp on a large screen.</p>}
            {!locked && media.length > 1 && <p className="mt-4 flex items-center gap-3 rounded-control bg-action-soft px-4 py-3 text-action-dark"><Grip size={24} aria-hidden className="shrink-0" /><span><strong className="block font-semibold">Put them in the order you want</strong>Hold a photo and drag it to another place, or use the arrows. The first one is the main photo.</span></p>}
            {!locked && kind === 'photo' && media.some((one) => one.byAi) && <p className="mt-3 flex items-center gap-2.5 text-ink-soft"><Sparkles size={18} aria-hidden className="shrink-0 text-action" />AI named the rooms. Please check each one, and change what is wrong.</p>}
            <ul className="mt-4 grid grid-cols-2 gap-3 sm:grid-cols-3 xl:grid-cols-4">
                {media.map((one, index) => (
                    <li key={one.id} className={`relative overflow-hidden rounded-card border bg-canvas ${held === index ? 'opacity-50' : ''} ${over === index && held !== index ? 'border-action ring-2 ring-action' : 'border-line'}`}>
                        <button type="button" tabIndex={-1} aria-hidden={!locked} disabled={locked} draggable={!locked} onDragStart={(event) => { setHeld(index); event.dataTransfer.effectAllowed = 'move'; }} onDragEnd={() => { setHeld(null); setOver(null); }} onDragOver={(event) => { if (held === null) return; event.preventDefault(); if (over !== index) setOver(index); }} onDrop={(event) => { if (held === null) return; event.preventDefault(); if (held !== index) move(held, index); setHeld(null); setOver(null); }} className={`block w-full ${locked ? 'cursor-default' : 'cursor-grab active:cursor-grabbing'}`}>{one.urls ? <img src={one.urls.s} alt={one.caption ?? `Photo ${index + 1}`} loading="lazy" draggable={false} className="aspect-4/3 w-full object-cover" /> : <span className="grid aspect-4/3 place-items-center p-3 text-center text-sm text-ink-soft">{one.status === 'failed' ? one.error : 'Getting it ready'}</span>}</button>
                        {!locked && media.length > 1 && <span aria-hidden className="pointer-events-none absolute top-2 right-2 flex items-center gap-1 rounded-control bg-[#0b1220]/75 py-1 pr-2 pl-1 text-sm font-semibold text-white"><Grip size={18} />{index + 1}</span>}
                        {((index === 0 && kind === 'photo') || one.kind === 'floorplan') && <span className="absolute top-2 left-2"><Badge tone="info">{one.kind === 'floorplan' ? 'Floor plan' : <><Star size={14} aria-hidden />Main</>}</Badge></span>}
                        {!locked && <div className="flex justify-between p-1.5">
                            <button type="button" className={tool} disabled={index === 0} aria-label={`Move photo ${index + 1} earlier`} onClick={() => move(index, index - 1)}><ArrowLeft size={18} aria-hidden /></button>
                            {one.status === 'failed' && <button type="button" className={tool} aria-label={`Try photo ${index + 1} again`} onClick={() => router.put(`/listings/${listing}/photos/${one.id}`, { again: true }, { preserveScroll: true })}><RotateCw size={18} aria-hidden /></button>}
                            <button type="button" className={tool} aria-label={`Delete photo ${index + 1}`} onClick={() => router.delete(`/listings/${listing}/photos/${one.id}`, { preserveScroll: true, preserveState: true })}><Trash2 size={18} aria-hidden /></button>
                            <button type="button" className={tool} disabled={index === media.length - 1} aria-label={`Move photo ${index + 1} later`} onClick={() => move(index, index + 1)}><ArrowRight size={18} aria-hidden /></button>
                        </div>}
                        {!locked && kind === 'photo' && one.status === 'ready' && <div className="grid gap-1.5 border-t border-line p-2">
                            <label className="relative block"><span className="sr-only">What photo {index + 1} shows</span><select value={one.room ?? ''} onChange={(event) => save(one, { room: event.target.value || null })} className={`min-h-11 w-full rounded-control border bg-surface px-3 font-medium ${one.room ? 'border-line-strong' : 'border-dashed border-line-strong text-ink-soft'} ${one.byAi ? 'pr-9' : ''}`}><option value="">Which room?</option>{rooms.map((room) => <option key={room}>{room}</option>)}</select>{one.byAi && <Sparkles size={16} aria-label="Chosen by AI" className="pointer-events-none absolute top-1/2 right-7 -translate-y-1/2 text-action" />}</label>
                            <button type="button" onClick={() => { setWords(one.caption ?? ''); setSaying(one); }} className="flex min-h-11 items-start gap-2 rounded-control px-1.5 py-2 text-left text-sm hover:bg-canvas"><Pencil size={16} aria-hidden className="mt-0.5 shrink-0 text-action" /><span className={`line-clamp-2 wrap-anywhere ${one.caption ? '' : 'font-medium text-action-dark'}`}>{one.caption ?? 'Add a description'}</span><span className="sr-only"> for photo {index + 1}</span></button>
                        </div>}
                        {locked && (one.room || one.caption) && <p className="p-2 text-sm">{one.room && <strong className="block font-semibold">{one.room}</strong>}{one.caption}</p>}
                    </li>
                ))}
            </ul>
            <Dialog title={saying ? `Describe this photo${saying.room ? `: ${saying.room}` : ''}` : ''} open={saying !== null} onClose={() => setSaying(null)}>{saying && <form className="grid gap-4" onSubmit={(event) => { event.preventDefault(); save(saying, { caption: words.trim() || null }); setSaying(null); }}>
                {saying.urls && <img src={saying.urls.m} alt="" className="max-h-72 w-full rounded-card bg-canvas object-contain" />}
                <TextArea label="Description" rows={3} maxLength={400} value={words} onChange={(event) => setWords(event.target.value)} help="Buyers read it under the photo. It also helps AI to write your advert and your posts." placeholder="Such as: stone bench, gas cooktop, and a window to the garden" />
                {saying.hint && saying.hint !== words && <div className="rounded-control bg-action-soft p-4"><p className="flex gap-2.5"><Sparkles size={18} aria-hidden className="mt-0.5 shrink-0 text-action" /><span><strong className="block font-semibold">AI suggests</strong>{saying.hint}</span></p><Button look="line" className="mt-3 w-full" onClick={() => setWords(saying.hint ?? '')}>Use these words</Button></div>}
                <div className="grid grid-cols-2 gap-2.5"><Button look="line" onClick={() => setSaying(null)}>Cancel</Button><Button type="submit">Save</Button></div>
            </form>}</Dialog>
        </div>
    );
}

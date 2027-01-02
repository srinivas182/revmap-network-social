import { useEffect, useRef, useState } from 'react';
import { ArrowLeft, Camera, Check, House, Mic, PencilLine, Plus, TriangleAlert, X } from '@/ui/icons';
import { MarkFace, markWords } from '@/ui/mark-face';
import { Button } from '@/ui/button';
import { Dialog } from '@/ui/dialog';
import type { Mark } from './keep';
import { isOwnRoom, mayBeMissing, spotOf, thingsOf, type Parts } from './look';
import { Talk } from './talk';
import { photoOf, type Keeper } from './use-check';

type Props = { at: string; address: string; photos: string[]; parts: Parts; part: string; first?: string; keeper: Keeper; done: () => void };

/** One question on each screen, over a photo that moves to what it asks about. One press, and it goes on by itself. */
export function Walk({ at, address, photos, parts, part, first, keeper, done }: Props) {
    const { now, put, took } = keeper;
    const things = thingsOf(part, parts, now.items);
    const [step, setStep] = useState(() => { const from = things.findIndex(([key]) => key === first); const open = things.findIndex(([key]) => now.items[key]?.mark === undefined || now.items[key]?.mark === null); return Math.max(0, from >= 0 ? from : open); });
    const [noting, setNoting] = useState(false);
    const [talking, setTalking] = useState(false);
    const [naming, setNaming] = useState(false);
    const camera = useRef<HTMLInputElement>(null);
    const writes = useRef<HTMLInputElement>(null);
    const title = useRef<HTMLHeadingElement>(null);
    const wait = useRef<ReturnType<typeof setTimeout> | null>(null);
    const shooting = useRef<string | null>(null);
    useEffect(() => { if (noting) writes.current?.focus(); }, [noting]);
    useEffect(() => () => { if (wait.current) clearTimeout(wait.current); }, []);
    const [key, item] = things[Math.min(step, things.length - 1)] ?? ['', null];
    const one = now.items[key];
    const own = keeper.photos.filter((photo) => photo.item === key);
    const front = keeper.photos.find((photo) => photo.item === 'front');
    const last = own[own.length - 1];
    // The buyer's own photo of this thing is better than any other.
    const picture = last ? photoOf(last) : (front ? photoOf(front) : photos[0]);
    const [x, y, near] = own.length > 0 ? [50, 50, 1] : spotOf(key);
    const go = (to: number) => { if (wait.current) clearTimeout(wait.current); setNoting(false); if (to >= things.length) done(); else { setStep(Math.max(0, to)); title.current?.focus({ preventScroll: true }); } };
    const mark = (value: Mark) => {
        const again = one?.mark === value;
        put({ [key]: { mark: again ? null : value } });
        if (!again) wait.current = setTimeout(() => go(step + 1), window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 150 : 420);
    };
    const shoot = (what: string) => { shooting.current = what; camera.current?.click(); };
    const words = typeof one?.mark === 'number' ? (one.mark >= 3 ? item?.best : item?.worst) : null;
    if (!item) return null;
    return (
        <section data-full aria-label={`${parts[part]?.title}: ${address}`} className="fixed inset-0 z-50 flex flex-col overflow-hidden bg-surface lg:static lg:z-auto lg:grid lg:h-[calc(100dvh-9.5rem)] lg:min-h-150 lg:grid-cols-[1fr_27rem] lg:rounded-3xl lg:border lg:border-line lg:shadow-sm">
            <input ref={camera} type="file" accept="image/*" capture="environment" multiple className="hidden" aria-hidden tabIndex={-1} onChange={(event) => { void took(event.target.files, shooting.current).then(() => { if (camera.current) camera.current.value = ''; }); }} />
            <div className="relative min-h-0 flex-1 overflow-hidden bg-[#14263f] lg:h-full">
                {picture ? <img src={picture} alt="" className="absolute inset-0 size-full object-cover transition-[transform,object-position] duration-700 ease-out" style={{ objectPosition: `${x}% ${y}%`, transformOrigin: `${x}% ${y}%`, transform: `scale(${near})` }} />
                    : <div className="absolute inset-0 grid place-items-center bg-linear-to-b from-[#1b3f6e] to-[#14263f] text-center text-white"><div><House size={76} aria-hidden className="mx-auto opacity-60" /><button type="button" onClick={() => shoot('front')} className="mt-4 inline-flex min-h-12 items-center gap-2.5 rounded-pill bg-white px-5 font-semibold text-ink"><Camera size={20} aria-hidden />Take a photo of the front</button></div></div>}
                <div aria-hidden className="pointer-events-none absolute inset-x-0 top-0 h-32 bg-linear-to-b from-[#0b1220]/75 to-transparent" />
                <div className="absolute inset-x-4 top-[max(0.9rem,env(safe-area-inset-top))] text-white">
                    <div className="flex gap-1" role="img" aria-label={`Question ${step + 1} of ${things.length}`}>{things.map(([name], at) => <i key={name} className={`h-1 flex-1 rounded-pill transition-colors ${at === step ? 'bg-white' : now.items[name]?.mark ? 'bg-white/85' : 'bg-white/35'}`} />)}</div>
                    <div className="mt-2.5 flex items-center gap-2.5"><button type="button" aria-label="Back" onClick={() => (step === 0 ? done() : go(step - 1))} className="grid size-11 shrink-0 place-items-center rounded-pill bg-[#0b1220]/65 hover:bg-[#0b1220]"><ArrowLeft size={21} aria-hidden /></button><p className="min-w-0 flex-1 truncate font-semibold [text-shadow:0_1px_4px_#0b1220]">{address}</p><button type="button" aria-label="Finish" onClick={done} className="grid size-11 shrink-0 place-items-center rounded-pill bg-[#0b1220]/65 hover:bg-[#0b1220]"><X size={22} aria-hidden /></button></div>
                </div>
                {own.length > 0 && <ul className="absolute bottom-10 left-4 flex gap-2 lg:bottom-5">{own.slice(-4).map((photo) => <li key={photo.key} className="relative"><img src={photoOf(photo)} alt="Taken by you" className="size-16 rounded-xl border-2 border-white object-cover" /><button type="button" aria-label="Remove this photo" onClick={() => void keeper.drop(photo)} className="absolute -top-3 -right-3 grid size-11 place-items-center"><span className="grid size-6 place-items-center rounded-pill bg-white text-ink shadow"><X size={14} aria-hidden /></span></button></li>)}</ul>}
            </div>
            <div className="relative -mt-7 flex min-h-0 shrink-0 flex-col rounded-t-[2rem] bg-surface px-5 pt-5 pb-[max(1.1rem,env(safe-area-inset-bottom))] max-lg:min-h-[21.5rem] lg:mt-0 lg:h-full lg:overflow-y-auto lg:rounded-none lg:p-7">
                <h1 ref={title} tabIndex={-1} className="text-[1.75rem] leading-[1.1] font-bold tracking-tight outline-none lg:text-3xl">{item.question}</h1>
                <p className="mt-2 min-h-12 text-ink-soft" aria-live="polite">{words ?? <>Great: {item.best.toLowerCase()}. Poor: {item.worst.toLowerCase()}.</>}</p>
                <div role="group" aria-label={item.question} className="-mx-1.5 mt-2 grid grid-cols-5 gap-0.5">{([1, 2, 3, 4, 5] as const).map((value) => <button key={value} type="button" aria-pressed={one?.mark === value} onClick={() => mark(value)} className={`grid min-h-22 justify-items-center gap-1.5 rounded-2xl py-2 text-sm font-semibold transition hover:bg-canvas ${one?.mark === value ? 'scale-105 bg-canvas ring-2 ring-line-strong' : ''}`}><MarkFace mark={value} size={54} />{markWords[value]}</button>)}</div>
                {noting && <input ref={writes} aria-label={`Words about ${item.name}`} maxLength={300} placeholder="A few words, only for you" value={one?.note ?? ''} onChange={(event) => put({ [key]: { note: event.target.value } })} onKeyDown={(event) => { if (event.key === 'Enter') setNoting(false); }} className="mt-3 min-h-12 w-full rounded-xl border border-line-strong bg-surface px-3.5" />}
                {!noting && one?.note && <button type="button" onClick={() => setNoting(true)} className="mt-2 min-h-11 rounded-xl bg-canvas px-3.5 py-2 text-left">“{one.note}”</button>}
                <div className="mt-auto grid grid-cols-[1fr_1fr_1.5fr] gap-2 pt-4 lg:mt-5 lg:pt-0">
                    <Small label="Photo" onClick={() => shoot(key)}><Camera size={19} aria-hidden /></Small>
                    <Small label="Write" pressed={noting} onClick={() => setNoting(!noting)}><PencilLine size={18} aria-hidden /></Small>
                    <button type="button" onClick={() => setTalking(true)} className="flex min-h-13 items-center justify-center gap-2 rounded-2xl bg-side font-semibold text-white hover:bg-side-active"><Mic size={20} aria-hidden />Just talk</button>
                </div>
                <div className={`mt-2 grid gap-2 ${mayBeMissing.has(key) ? 'grid-cols-2' : ''}`}><Small label="Not sure" pressed={one?.mark === 'unknown'} onClick={() => mark('unknown')} />{mayBeMissing.has(key) && <Small label="Not here" pressed={one?.mark === 'none'} onClick={() => mark('none')} />}</div>
                <p role="status" className={`mt-2.5 flex items-center justify-center gap-1.5 text-sm ${keeper.state === 'phone' ? 'font-medium text-warn' : 'text-ink-soft'}`}>{keeper.state === 'phone' ? <><TriangleAlert size={15} aria-hidden />Weak signal. It is safe on this phone.</> : <><Check size={15} aria-hidden />{keeper.state === 'saving' ? 'Saving' : 'Saved. Only you see it.'}</>}</p>
                {/* On a computer there is room for the whole list. */}
                <ul className="mt-4 hidden border-t border-line pt-3 lg:block">{things.map(([name, thing], index) => { const mine = now.items[name]?.mark; return <li key={name}><button type="button" aria-current={index === step} onClick={() => go(index)} className={`flex min-h-11 w-full items-center gap-3 rounded-xl px-2.5 text-left hover:bg-canvas ${index === step ? 'bg-action-soft font-semibold' : ''}`}>{typeof mine === 'number' ? <MarkFace mark={mine} size={26} /> : <i aria-hidden className={`size-[26px] shrink-0 rounded-pill border-2 border-line-strong ${mine ? 'bg-line' : ''}`} />}<span className="flex-1">{thing.name}</span><span className="text-sm text-ink-soft">{typeof mine === 'number' ? markWords[mine] : mine === 'unknown' ? 'Not sure' : mine === 'none' ? 'Not here' : ''}</span></button></li>; })}</ul>
                {part === 'rooms' && <button type="button" onClick={() => setNaming(true)} className="mt-1 inline-flex min-h-11 items-center justify-center gap-2 font-semibold text-action-dark lg:justify-start lg:px-2.5"><Plus size={19} aria-hidden />Add a room</button>}
                {isOwnRoom(key) && <button type="button" onClick={() => { keeper.takeOut(key); setStep(Math.max(0, step - 1)); }} className="min-h-11 font-medium text-bad lg:self-start lg:px-2.5">Remove this room</button>}
            </div>
            <Talk at={at} open={talking} onClose={() => setTalking(false)} onYes={(marks) => { put(Object.fromEntries(marks.map((heard) => [heard.key, { mark: heard.mark, ...(heard.note && !now.items[heard.key]?.note ? { note: heard.note } : {}) }]))); setTalking(false); if (marks.some((heard) => heard.key === key)) go(step + 1); }} />
            <Dialog title="Add a room" open={naming} onClose={() => setNaming(false)}>{naming && <AddRoom taken={Object.keys(now.items).filter(isOwnRoom)} add={(at, name) => { put({ [at]: { name } }); setNaming(false); setStep(things.length); }} />}</Dialog>
        </section>
    );
}

function Small({ label, pressed, onClick, children }: { label: string; pressed?: boolean; onClick: () => void; children?: React.ReactNode }) {
    return <button type="button" aria-pressed={pressed} onClick={onClick} className={`flex min-h-12 items-center justify-center gap-2 rounded-2xl font-semibold ${pressed ? 'bg-action-soft text-action-dark ring-2 ring-action' : 'bg-canvas hover:bg-line'}`}>{children}{label}</button>;
}

const usual = ['Bedroom 3', 'Bedroom 4', 'Ensuite', 'Study', 'Second living room', 'Rumpus room', 'Theatre', 'Powder room', 'Pantry', 'Walk-in robe', 'Hallway', 'Sun room'];

function AddRoom({ taken, add }: { taken: string[]; add: (at: string, name: string) => void }) {
    const [name, setName] = useState('');
    const free = Array.from({ length: 15 }, (_, at) => `room-${at + 1}`).find((one) => !taken.includes(one));
    if (!free) return <p>You have 15 rooms of your own here. Remove one first.</p>;
    return <form className="space-y-4" onSubmit={(event) => { event.preventDefault(); if (name.trim()) add(free, name.trim()); }}>
        <div className="flex flex-wrap gap-2">{usual.map((one) => <button key={one} type="button" onClick={() => add(free, one)} className="min-h-11 rounded-pill bg-canvas px-4 font-semibold hover:bg-line">{one}</button>)}</div>
        <label className="block"><span className="font-medium">Or another name</span><input value={name} maxLength={40} onChange={(event) => setName(event.target.value)} className="mt-1.5 min-h-12 w-full rounded-control border border-line-strong bg-surface px-3.5" /></label>
        <Button type="submit" className="w-full" disabled={name.trim() === ''}>Add it</Button>
    </form>;
}

import { Link, router, usePage, useRemember } from '@inertiajs/react';
import { useState, type ReactNode } from 'react';
import { Button } from '@/ui/button';
import { Dialog } from '@/ui/dialog';
import { SearchFull } from '@/ui/icons';
import { PlaceBox } from '@/ui/place-box';
import { dayWords } from './days';
import { MonthPicker } from './month-picker';
import { stayButton } from './parts';
import { Say } from './say';

export type Seeking = { place: { slug: string; label: string } | null; arrive: string | null; leave: string | null; guests: number };
const none: ReadonlySet<string> = new Set();

/** Where, when and how many. Nothing happens until Search is pressed. */
export function Seek({ start, keep = {}, say, onFound }: { start?: Seeking; /** Wishes that stay as they are. */ keep?: Record<string, string | string[] | undefined>; /** Also ask in plain words, and what was typed before. */ say?: string; onFound?: () => void }) {
    // On the front page the boxes are as they were when someone comes back. A page with a result has its own in the address.
    const [kept, setKept] = useRemember<{ now: Seeking; typed: string }>({ now: { place: null, arrive: null, leave: null, guests: 2 }, typed: '' }, 'seek');
    const [own, setOwn] = useState({ now: start ?? kept.now, typed: start?.place?.label ?? '' });
    const { now, typed } = start ? own : kept;
    const set = start ? setOwn : setKept;
    const setNow = (next: Seeking, words = typed) => set({ now: next, typed: words });
    const [open, setOpen] = useState(false);
    const find = (place = now.place) => router.get('/stays', { ...keep, ...(place ? { place: place.slug } : {}), ...(now.arrive && now.leave ? { arrive: now.arrive, leave: now.leave } : {}), guests: now.guests });
    // With only the first day chosen, the window asks for the last one. A chosen day is never lost.
    const go = () => (now.arrive && !now.leave ? setOpen(true) : find());
    const cell = 'flex min-h-14 flex-col justify-center px-4 text-left max-sm:rounded-2xl max-sm:border max-sm:border-line-strong max-sm:bg-white';
    const end = (label: string, day: string | null) => <button type="button" onClick={() => setOpen(true)} className={`${cell} sm:border-l sm:border-line hover:bg-stay-soft sm:rounded-none`}><span className="text-sm font-semibold">{label}</span><span className={`whitespace-nowrap ${day ? 'font-medium' : 'text-ink-soft'}`}>{day ? dayWords(day) : 'Add a day'}</span></button>;
    return (<>
        <form className="grid grid-cols-2 gap-2.5 sm:flex sm:items-center sm:gap-0 sm:rounded-pill sm:border sm:border-line-strong sm:bg-white sm:p-1.5" onSubmit={(event) => { event.preventDefault(); go(); }}>
            <div className={`${cell} col-span-2 min-w-0 flex-1 sm:pl-5`}><span aria-hidden className="text-sm font-semibold">Where</span><PlaceBox<{ slug: string; label: string }> label="Where" hideLabel className="[&_input]:min-h-7! [&_input]:px-0! [&_input]:py-0!" value={typed} onChange={(words) => setNow({ ...now, place: null }, words)} placeholder="Town or suburb" address="/places/suburbs" words={(one) => one.label} onPick={(one) => setNow({ ...now, place: one }, one.label)} none="We do not know this place. Try the town beside it." /></div>
            {end('Arrive', now.arrive)}{end('Leave', now.leave)}
            <div className={`${cell} max-sm:col-span-2 sm:border-l sm:border-line`}><span className="text-sm font-semibold">Guests</span><span className="flex items-center gap-1.5 max-sm:justify-between"><button type="button" aria-label="One guest fewer" disabled={now.guests <= 1} onClick={() => setNow({ ...now, guests: now.guests - 1 })} className="grid size-11 place-items-center rounded-pill text-xl font-bold text-stay hover:bg-stay-soft disabled:opacity-30 sm:size-7">−</button><output className="min-w-5 text-center font-semibold">{now.guests}</output><button type="button" aria-label="One guest more" disabled={now.guests >= 30} onClick={() => setNow({ ...now, guests: now.guests + 1 })} className="grid size-11 place-items-center rounded-pill text-xl font-bold text-stay hover:bg-stay-soft disabled:opacity-30 sm:size-7">+</button></span></div>
            <Button type="submit" look="search" className="shrink-0 bg-[#fb0000]! max-sm:col-span-2 max-sm:min-h-13"><SearchFull size={20} aria-hidden />Search</Button>
            <Dialog title="When do you go?" open={open} onClose={() => setOpen(false)} wide><MonthPicker arrive={now.arrive} leave={now.leave} taken={none} onPick={(arrive, leave) => setNow({ ...now, arrive, leave })} /><div className="mt-4 flex flex-wrap justify-end gap-2.5 border-t border-line pt-4">{now.arrive && <Button look="line" className="rounded-2xl!" onClick={() => setNow({ ...now, arrive: null, leave: null })}>Any days</Button>}<Button className={`${stayButton} max-sm:flex-1 sm:min-w-44`} disabled={now.arrive !== null && now.leave === null} onClick={() => setOpen(false)}>Done</Button></div></Dialog>
        </form>
        {say !== undefined && <Say start={say} with={now} onFound={onFound} />}
    </>);
}

/** Someone who is signed in gets the role of an owner with one press. Everybody else joins first. */
export function ListAStay({ className, children }: { className: string; children: ReactNode }) {
    const { auth: { user } } = usePage().props as unknown as { auth: { user: object | null } };
    return user ? <button type="button" className={className} onClick={() => router.post('/roles', { role: 'host' })}>{children}</button> : <Link href="/join?role=host" className={className}>{children}</Link>;
}

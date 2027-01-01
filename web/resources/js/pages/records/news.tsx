import { useState } from 'react';
import { Button } from '@/ui/button';
import { Dialog } from '@/ui/dialog';
import { Check, UserPlus, X } from '@/ui/icons';
import { decide } from './parts';

export type Fresh = { photos: number; things: number; rooms: number; by: string[] };
const count = (many: number, one: string, more: string) => (many === 0 ? [] : [`${many} ${many === 1 ? one : more}`]);

/** On top of the card: what helpers added, and both answers for all of it. */
export function News({ card, news }: { card: number; news: Fresh }) {
    const [going, setGoing] = useState(false);
    const words = [...count(news.photos, 'photo', 'photos'), ...count(news.things, 'appliance', 'appliances'), ...count(news.rooms, 'room with sizes or surfaces', 'rooms with sizes or surfaces')];
    return (
        <section aria-label="New from helpers" className="mt-4 flex flex-wrap items-center gap-4 rounded-3xl bg-good-soft p-4.5 sm:p-5">
            <span aria-hidden className="grid size-13 shrink-0 place-items-center rounded-2xl bg-white text-good"><UserPlus size={25} /></span>
            <p className="min-w-0 flex-1 basis-60"><strong className="block text-xl">New from {news.by.join(' and ') || 'your helper'}</strong>{words.join(', ')}. Photos and appliances go into your PDF and your listing after you keep them.</p>
            <div className="flex gap-2.5 max-sm:w-full max-sm:*:flex-1"><Button look="line" className="min-h-12 rounded-2xl" onClick={() => setGoing(true)}>Take all out</Button><Button className="min-h-12 rounded-2xl" onClick={() => decide(card, true, 'all')}><Check size={19} aria-hidden />Keep all</Button></div>
            <Dialog title="Take all of it out?" open={going} onClose={() => setGoing(false)}><p>The new photos and appliances are deleted. Sizes and surfaces go back to what you had.</p><div className="mt-5 grid grid-cols-2 gap-2.5"><Button look="line" onClick={() => setGoing(false)}>Go back</Button><Button look="danger" onClick={() => decide(card, false, 'all', undefined, () => setGoing(false))}>Take it out</Button></div></Dialog>
        </section>
    );
}

/** For one thing: who added it, and keep or take out with one press. */
export function KeepIt({ card, by, what, id, words, onPhoto = false }: { card: number; by: string | null; what: 'photo' | 'thing' | 'room'; id: number; words?: string; onPhoto?: boolean }) {
    const name = by ?? 'your helper';
    return (
        <div className={`flex flex-wrap items-center gap-2 rounded-2xl px-3 py-1.5 max-sm:pb-3 ${onPhoto ? 'bg-white text-ink shadow-lg' : 'bg-good-soft'}`}><span className="min-w-0 flex-1 max-sm:basis-full max-sm:pt-1.5 font-semibold">{words ?? `Added by ${name}`}</span>
            <button type="button" onClick={() => decide(card, true, what, id)} className="inline-flex min-h-11 items-center justify-center gap-1.5 rounded-pill max-sm:flex-1 bg-good px-4 font-semibold text-white"><Check size={18} aria-hidden />Keep</button>
            <button type="button" onClick={() => decide(card, false, what, id)} className="inline-flex min-h-11 items-center justify-center gap-1.5 rounded-pill max-sm:flex-1 bg-white px-4 font-semibold text-bad ring-1 ring-line-strong"><X size={18} aria-hidden />Take out</button></div>
    );
}

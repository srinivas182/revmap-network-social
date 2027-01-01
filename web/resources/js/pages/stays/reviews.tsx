import { useForm } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';
import { sendForm } from '@/lib/post-json';
import { Button } from '@/ui/button';
import { Dialog } from '@/ui/dialog';
import { PickStars, reviewWords, StarRow, type StarCount } from '@/ui/public/stars';
import { TextArea } from '@/ui/text-area';
import { stayButton } from './parts';

export type Said = { id: number; name: string; when: string; stars: number; words: string | null; answer: string | null };

/** "4.8, 12 reviews" beside one star. */
export const Stars = ({ stars }: { stars: StarCount }) => stars && <span className="inline-flex items-center gap-1.5"><StarRow value={stars.average} size={16} /><strong>{stars.average.toFixed(1)}</strong><span className="text-ink-soft">{reviewWords(stars.count)}</span></span>;
export const friendWords = (names: string[]) => `${names.length > 1 ? `${names.slice(0, -1).join(', ')} and ${names.at(-1)}` : names[0]} stayed here`;

/** The names of people from your network who stayed there, when they said that you may know. */
export const Friends = ({ names }: { names: string[] }) => names.length > 0 && <span className="inline-flex items-center gap-2 font-semibold"><span aria-hidden className="flex">{names.map((name, at) => <span key={name} className={`grid size-7 place-items-center rounded-pill text-sm font-bold text-white ring-2 ring-white ${['bg-[#1e7f50]', 'bg-[#b45309]', 'bg-[#0b5fd6]'][at]} ${at > 0 ? '-ml-2' : ''}`}>{name[0]}</span>)}</span>{friendWords(names)}</span>;

/** What guests say. Each one had a stay that the owner confirmed. */
export function GuestsSay({ stars, reviews, host, signedIn, why }: { stars: StarCount; reviews: Said[]; host: string; signedIn: boolean; why: Record<string, string> }) {
    const [all, setAll] = useState(false);
    const [wrong, setWrong] = useState<number | null>(null);
    return (
        <div>{stars && <p className="mb-4 flex flex-wrap items-center gap-3"><strong className="text-4xl">{stars.average.toFixed(1)}</strong><span><StarRow value={stars.average} /><span className="block text-ink-soft">{reviewWords(stars.count)}, each from a real stay</span></span></p>}
            <ul className="grid gap-4 md:grid-cols-2 lg:grid-cols-3">{(all ? reviews : reviews.slice(0, 3)).map((one) => <li key={one.id} className="rounded-[1.4rem] rounded-bl-md bg-stay-soft p-4 sm:p-5"><p className="flex flex-wrap items-center justify-between gap-2"><strong>{one.name}</strong><StarRow value={one.stars} size={15} /></p><p className="text-sm text-ink-soft">{one.when}</p>{one.words && <p className="mt-2 whitespace-pre-line wrap-anywhere">{one.words}</p>}{one.answer && <p className="mt-3 border-l-4 border-stay/40 pl-3 wrap-anywhere"><strong>{host} answered:</strong> {one.answer}</p>}{signedIn && <button type="button" onClick={() => setWrong(one.id)} className="mt-1 min-h-11 text-sm font-medium text-ink-soft hover:underline">Something is wrong</button>}</li>)}</ul>
            {!all && reviews.length > 3 && <Button look="line" className="mt-4 rounded-2xl!" onClick={() => setAll(true)}>All {reviews.length}</Button>}
            <Dialog title="Something is wrong" open={wrong !== null} onClose={() => setWrong(null)}>{wrong !== null && <Wrong id={wrong} why={why} done={() => setWrong(null)} />}</Dialog>
        </div>
    );
}

function Wrong({ id, why, done }: { id: number; why: Record<string, string>; done: () => void }) {
    const [form, setForm] = useState({ why: '', words: '' });
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [state, setState] = useState<'new' | 'busy' | 'sent'>('new');
    const send = async (event: FormEvent) => { event.preventDefault(); setState('busy'); const answer = await sendForm(`/report/stay-review/${id}`, form); if (answer.ok) setState('sent'); else { setErrors(answer.errors); setState('new'); } };
    if (state === 'sent') return <div role="status"><p>Thank you. A person at SRE looks at it.</p><Button className="mt-5 w-full" onClick={done}>Done</Button></div>;
    return (
        <form onSubmit={send} className="space-y-4"><p>A review stays when it is bad but honest.</p><fieldset className="space-y-2"><legend className="sr-only">What is wrong?</legend>{Object.entries(why).map(([key, label]) => <label key={key} className="flex min-h-11 cursor-pointer items-center gap-3 rounded-control border border-line px-3.5 py-2 has-checked:border-stay has-checked:bg-stay-soft"><input type="radio" name="why" checked={form.why === key} onChange={() => setForm({ ...form, why: key })} className="size-5 shrink-0 accent-stay" />{label}</label>)}</fieldset>
            {(errors.why ?? errors.form) && <p role="alert" className="font-medium text-bad">{errors.why ?? errors.form}</p>}<TextArea label="Tell us more" rows={2} maxLength={1000} value={form.words} onChange={(event) => setForm({ ...form, words: event.target.value })} /><Button type="submit" busy={state === 'busy'} className="w-full">Send to SRE</Button></form>
    );
}

/** One to five stars and a few words. The other one reads it only after both wrote. */
export function WriteReview({ address, about, place, asksFriends = false, done }: { address: string; about: string; place: string; asksFriends?: boolean; done?: () => void }) {
    const form = useForm({ stars: 0, words: '', friends: false });
    return (
        <form className="space-y-4" onSubmit={(event) => { event.preventDefault(); form.post(address, { preserveScroll: true, onSuccess: done }); }}>
            <PickStars value={form.data.stars} onPick={(stars) => form.setData('stars', stars)} error={form.errors.stars} />
            <TextArea label={about} rows={4} maxLength={1000} placeholder={place} value={form.data.words} onChange={(event) => form.setData('words', event.target.value)} error={form.errors.words} />
            {asksFriends && <label className="flex min-h-11 cursor-pointer items-start gap-3"><input type="checkbox" checked={form.data.friends} onChange={(event) => form.setData('friends', event.target.checked)} className="mt-0.5 size-6 shrink-0 accent-stay" /><span>People in my network may see that I stayed here.</span></label>}
            <Button type="submit" busy={form.processing} className={`${stayButton} w-full`}>Send</Button>
        </form>
    );
}

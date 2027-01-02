import { Link } from '@inertiajs/react';
import { Check } from '@/ui/icons';
import { useEffect, useState, type FormEvent } from 'react';
import { count } from '@/lib/measure';
import { sendForm } from '@/lib/post-json';
import { PickTime, type Choices, type Pick } from '@/pages/inspections/pick-time';
import { Button, ButtonLink } from '@/ui/button';
import { Dialog } from '@/ui/dialog';
import { SelectField, TextField } from '@/ui/field';
import { ByVideo } from './by-video';

type Offer = Choices & { members?: true; to: string; video?: boolean; agreement: string; name: string | null; email: string | null; phone: string | null };

export function BookDialog({ home, address, first, open, onClose }: { home: number; address: string; first: number | null; open: boolean; onClose: () => void }) {
    return <Dialog title="Book a visit" open={open} onClose={onClose}><Book home={home} address={address} first={first} done={onClose} /></Dialog>;
}

function Book({ home, address, first, done }: { home: number; address: string; first: number | null; done: () => void }) {
    const [offer, setOffer] = useState<Offer | null | false>(null);
    const [pick, setPick] = useState<Pick>(first === null ? null : { visit: first });
    const [video, setVideo] = useState(false);
    const [form, setForm] = useState({ name: '', email: '', phone: '', people: '1', agree: false, company_url: '' });
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [busy, setBusy] = useState(false);
    const [sent, setSent] = useState<{ asked: boolean; mine: boolean } | null>(null);
    useEffect(() => {
        const stop = new AbortController();
        fetch(`/book/${home}`, { headers: { Accept: 'application/json' }, signal: stop.signal }).then(async (answer) => {
            if (!answer.ok) { setOffer(false); return; }
            const found = (await answer.json()) as Offer;
            setOffer(found);
            setForm((now) => ({ ...now, name: found.name ?? '', email: found.email ?? '', phone: found.phone ?? '' }));
        }).catch(() => { if (!stop.signal.aborted) setOffer(false); });
        return () => stop.abort();
    }, [home]);
    if (offer === null) return <p role="status" className="py-8 text-center text-ink-soft">One moment</p>;
    if (offer !== false && offer.members) return <div className="py-3 text-center"><p className="text-lg font-semibold">Sign in once to see all inspection times</p><p className="mt-1 text-ink-soft">Then you see the times of this home and of every other home on SRE, and you can book. It is free.</p><div className="mt-5 grid grid-cols-2 gap-2.5"><ButtonLink look="line" href="/login">Sign in</ButtonLink><ButtonLink href="/join?role=buyer">Join free</ButtonLink></div></div>;
    if (offer === false || offer.times.length + offer.slots.length === 0) return <p role="alert" className="py-6 text-center">There is no time to book now. Please call the agent.</p>;
    if (sent) return <div role="status" className="py-4 text-center"><span aria-hidden className="mx-auto grid size-14 place-items-center rounded-pill bg-good-soft text-good"><Check size={30} /></span><p className="mt-3 text-xl font-bold">{sent.asked ? 'We asked the agent' : 'You are booked'}</p><p className="mt-1 text-ink-soft">{sent.asked ? 'You get an email when they say yes.' : 'The time is in your email, ready for your calendar. You can change or cancel there.'}</p><div className="mt-5 grid gap-2.5">{sent.mine && <Link href="/my-visits" className="flex min-h-12 items-center justify-center rounded-control border border-line-strong font-semibold hover:bg-canvas">See my visits</Link>}<Button onClick={done}>Done</Button></div></div>;
    const isPrivate = pick !== null && 'at' in pick;
    const send = async (event: FormEvent) => {
        event.preventDefault();
        if (pick === null) { setErrors({ visit: 'Choose a time first.' }); return; }
        setBusy(true);
        const answer = await sendForm<{ asked: boolean; mine: boolean }>(`/book/${home}`, { ...form, ...pick, people: Number(form.people), video: video && isPrivate, phone: form.phone || null, agreement: offer.agreement });
        setBusy(false);
        if (answer.ok) { count('visit'); setSent(answer.answer); } else setErrors(answer.errors);
    };
    const text = (key: 'name' | 'email' | 'phone') => ({ value: form[key], error: errors[key], onChange: (event: { target: { value: string } }) => setForm({ ...form, [key]: event.target.value }) });
    const wrong = errors.visit ?? errors.at ?? errors.form ?? errors.agreement;
    return (
        <form onSubmit={send} className="space-y-4" noValidate>
            <p className="-mt-2 text-ink-soft">{address}</p>
            <PickTime choices={offer} pick={pick} onPick={setPick} />
            {offer.video && isPrivate && <ByVideo first="home" value={video} onChange={setVideo} />}
            <TextField label="Name" required autoComplete="name" maxLength={80} {...text('name')} />
            <div className="grid gap-4 sm:grid-cols-2"><TextField label="Email" type="email" required autoComplete="email" {...text('email')} /><TextField label="Phone" type="tel" autoComplete="tel" {...text('phone')} /></div>
            <SelectField label="How many people?" options={['1', '2', '3', '4', '5', '6'].map((value) => ({ value, label: value }))} value={form.people} onChange={(event) => setForm({ ...form, people: event.target.value })} />
            <div aria-hidden className="absolute -left-[9999px]"><label>Leave this empty<input tabIndex={-1} autoComplete="off" value={form.company_url} onChange={(event) => setForm({ ...form, company_url: event.target.value })} /></label></div>
            <div><label className="flex cursor-pointer items-start gap-3"><input type="checkbox" checked={form.agree} onChange={(event) => setForm({ ...form, agree: event.target.checked })} aria-invalid={!!errors.agree} className="mt-0.5 size-6 shrink-0 accent-action" /><span>{offer.agreement}</span></label>{errors.agree && <p role="alert" className="mt-1.5 text-sm font-medium text-bad">{errors.agree}</p>}</div>
            {wrong && <p role="alert" className="font-medium text-bad">{wrong}</p>}
            <Button type="submit" busy={busy} busyText="Booking" className="min-h-13 w-full">{isPrivate ? video ? 'Ask for a video visit' : 'Ask for this time' : 'Book'}</Button>
        </form>
    );
}

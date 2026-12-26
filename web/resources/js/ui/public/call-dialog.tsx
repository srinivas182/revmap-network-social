import { Check } from '@/ui/icons';
import { useEffect, useState, type FormEvent } from 'react';
import { clockDay, clockTime } from '@/lib/clock';
import { sendForm } from '@/lib/post-json';
import { PickTime, type Choices, type Pick } from '@/pages/inspections/pick-time';
import { Button, ButtonLink } from '@/ui/button';
import { Dialog } from '@/ui/dialog';
import { TextField } from '@/ui/field';
import { PlaceBox } from '@/ui/place-box';
import { TextArea } from '@/ui/text-area';
import { AskForm } from './ask';
import { ByVideo } from './by-video';

/** Who gets the call. Without a kind, the visitor chooses an agent first. */
export type CallTo = { kind: string | null; id: number | null; about: string };
type Place = { home?: number | null; page?: number | null; chat?: string };
type Offer = Choices & { to: string; video?: boolean; agreement: string; name: string | null; email: string | null; phone: string | null };
type Agent = { id: number; name: string; photo: string | null; agency: string | null; live: number; sold: number };
type Suburb = { slug: string; label: string };

export function CallDialog({ to, onClose, words = '', ...place }: { to: CallTo | null; onClose: () => void; words?: string } & Place) {
    const [chosen, setChosen] = useState<number | null>(null);
    const close = () => { setChosen(null); onClose(); };
    const kind = to?.kind ?? (chosen === null ? null : 'agent');
    return <Dialog title={kind === null ? 'Choose an agent' : 'Book a call'} open={to !== null} onClose={close}>{to && (kind === null ? <ChooseAgent onChoose={setChosen} /> : <CallForm key={`${kind}${to.id ?? chosen}`} kind={kind} id={to.id ?? chosen ?? 0} about={to.about} words={words} place={place} done={close} />)}</Dialog>;
}

function ChooseAgent({ onChoose }: { onChoose: (id: number) => void }) {
    const [typed, setTyped] = useState('');
    const [agents, setAgents] = useState<Agent[] | null>(null);
    const find = (one: Suburb) => { setTyped(one.label); void fetch(`/assistant/agents?suburb=${encodeURIComponent(one.slug)}`, { headers: { Accept: 'application/json' } }).then(async (answer) => setAgents(answer.ok ? ((await answer.json()) as { agents: Agent[] }).agents : [])).catch(() => setAgents([])); };
    return (
        <div className="min-h-72 space-y-4">
            <PlaceBox<Suburb> label="Where is the home?" value={typed} onChange={setTyped} address="/places/suburbs" words={(one) => one.label} onPick={find} placeholder="Suburb or postcode" />
            {agents !== null && agents.length === 0 && <p role="status">No agent has a home there yet. Try a suburb close by.</p>}
            {agents !== null && agents.length > 0 && <><p className="text-ink-soft">Only the one you choose gets your details.</p><ul className="grid gap-2.5">{agents.map((one) => <li key={one.id}><button type="button" onClick={() => onChoose(one.id)} className="flex min-h-16 w-full items-center gap-3 rounded-card border border-line-strong p-2.5 text-left hover:border-action hover:bg-canvas"><Face name={one.name} photo={one.photo} /><span className="min-w-0 flex-1"><strong className="block">{one.name}</strong><span className="block text-ink-soft">{[one.agency, `${one.live} ${one.live === 1 ? 'home' : 'homes'} now`, one.sold > 0 ? `${one.sold} sold` : null].filter(Boolean).join(', ')}</span></span></button></li>)}</ul></>}
        </div>
    );
}

export function Face({ name, photo }: { name: string; photo: string | null }) {
    return photo ? <img src={photo} alt="" className="size-11 shrink-0 rounded-pill object-cover" /> : <span aria-hidden className="grid size-11 shrink-0 place-items-center rounded-pill bg-action text-lg font-semibold text-white">{name.slice(0, 1)}</span>;
}

function CallForm({ kind, id, about, words, place, done }: { kind: string; id: number; about: string; words: string; place: Place; done: () => void }) {
    const [offer, setOffer] = useState<Offer | null | false>(null);
    const [pick, setPick] = useState<Pick>(null);
    const [video, setVideo] = useState(false);
    const [form, setForm] = useState({ name: '', phone: '', email: '', words, agree: false, company_url: '' });
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [busy, setBusy] = useState(false);
    const [sent, setSent] = useState<{ link: string | null } | null>(null);
    const address = `/assistant/calls/${kind}/${id}`;
    useEffect(() => {
        const stop = new AbortController();
        fetch(address, { headers: { Accept: 'application/json' }, signal: stop.signal }).then(async (answer) => {
            if (!answer.ok) { setOffer(false); return; }
            const found = (await answer.json()) as Offer;
            setOffer(found);
            setForm((now) => ({ ...now, name: found.name ?? '', email: found.email ?? '', phone: found.phone ?? '' }));
        }).catch(() => { if (!stop.signal.aborted) setOffer(false); });
        return () => stop.abort();
    }, [address]);
    if (offer === null) return <p role="status" className="py-8 text-center text-ink-soft">One moment</p>;
    if (offer === false) return <p role="alert" className="py-6 text-center">Nobody can take a call here now.</p>;
    // No free time is no dead end: a message goes to the same person.
    if (offer.slots.length === 0 && (kind === 'home' || kind === 'agent')) return <><p className="mb-4 text-ink-soft">{offer.to} has no free time for a call this week. Send a message.</p><AskForm kind={kind} id={id} words={words} done={done} /></>;
    const at = pick !== null && 'at' in pick ? pick.at : null;
    if (sent) return <div role="status" className="py-4 text-center"><span aria-hidden className="mx-auto grid size-14 place-items-center rounded-pill bg-good-soft text-good"><Check size={30} /></span><p className="mt-3 text-xl font-bold">Your call is booked</p>{at && <p className="mt-1 text-lg">{clockDay(at, offer.zone)}, {clockTime(at, offer.zone)}</p>}<p className="mt-1 text-ink-soft">{video ? `By video with ${offer.to}. The link is on the page of your call${form.email ? ' and in your email' : ''}.` : `${offer.to} calls you on ${form.phone}.`}</p><div className={`mt-5 grid gap-2.5 ${sent.link ? 'grid-cols-2' : ''}`}>{sent.link && <ButtonLink href={sent.link} look="line">See or cancel</ButtonLink>}<Button onClick={done}>Done</Button></div></div>;
    const send = async (event: FormEvent) => {
        event.preventDefault();
        if (at === null) { setErrors({ at: 'Choose a time first.' }); return; }
        setBusy(true);
        const answer = await sendForm<{ link: string | null }>(address, { ...form, email: form.email || null, words: form.words || null, at, about, video, ...place, agreement: offer.agreement });
        setBusy(false);
        if (answer.ok) setSent(answer.answer); else setErrors(answer.errors);
    };
    const text = (key: 'name' | 'phone' | 'email') => ({ value: form[key], error: errors[key], onChange: (event: { target: { value: string } }) => setForm({ ...form, [key]: event.target.value }) });
    return (
        <form onSubmit={send} className="space-y-4" noValidate>
            <p className="-mt-2 text-ink-soft">With {offer.to}</p>
            {offer.video && <ByVideo first="phone" value={video} onChange={setVideo} />}
            <PickTime choices={offer} pick={pick} onPick={setPick} note={`${video ? 'By video.' : 'They call you.'} ${offer.zone.split('/')[1]?.replace('_', ' ')} time.`} />
            {errors.at && <p role="alert" className="font-medium text-bad">{errors.at}</p>}
            <TextField label="Name" required autoComplete="name" maxLength={80} {...text('name')} />
            <div className="grid gap-4 sm:grid-cols-2"><TextField label="Phone" type="tel" required autoComplete="tel" {...text('phone')} /><TextField label="Email" type="email" autoComplete="email" help={video ? 'We send the link there.' : 'For your calendar.'} {...text('email')} /></div>
            <TextArea label="What is it about?" rows={2} maxLength={500} value={form.words} onChange={(event) => setForm({ ...form, words: event.target.value })} error={errors.words} />
            <div aria-hidden className="absolute -left-[9999px]"><label>Leave this empty<input tabIndex={-1} autoComplete="off" value={form.company_url} onChange={(event) => setForm({ ...form, company_url: event.target.value })} /></label></div>
            <div><label className="flex cursor-pointer items-start gap-3"><input type="checkbox" checked={form.agree} onChange={(event) => setForm({ ...form, agree: event.target.checked })} aria-invalid={!!errors.agree} className="mt-0.5 size-6 shrink-0 accent-action" /><span>{offer.agreement}</span></label>{errors.agree && <p role="alert" className="mt-1.5 text-sm font-medium text-bad">{errors.agree}</p>}</div>
            {(errors.form ?? errors.agreement) && <p role="alert" className="font-medium text-bad">{errors.form ?? errors.agreement}</p>}
            <Button type="submit" busy={busy} busyText="Booking" className="min-h-13 w-full">{video ? 'Book the video call' : 'Book the call'}</Button>
        </form>
    );
}

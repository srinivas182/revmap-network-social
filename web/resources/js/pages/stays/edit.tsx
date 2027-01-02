import { Head, Link, router, useForm } from '@inertiajs/react';
import { useRef, useState, type FormEvent, type ReactNode } from 'react';
import { formatDateTime } from '@/lib/format';
import { postJson } from '@/lib/post-json';
import { newKey } from '@/lib/waiting-list';
import { ask } from '@/pages/records/parts';
import { Button, ButtonLink } from '@/ui/button';
import { AiTools, type AiOffer, type AiWay } from '@/ui/ai-tools';
import { Badge, Card, Notice } from '@/ui/card';
import { Dialog } from '@/ui/dialog';
import { SelectField, TextField, Toggle } from '@/ui/field';
import { FileField } from '@/ui/file-field';
import { ArrowLeft, ArrowRight, Check, CircleCheck, FileText, ImagePlus, Lock, Search, Send, Star, Trash2, X } from '@/ui/icons';
import { PlaceBox } from '@/ui/place-box';
import { PlaceFields } from '@/ui/place-fields';
import { StreetField } from '@/ui/street-field';
import { TextArea } from '@/ui/text-area';
import { TextButton } from '@/ui/text-button';
import { dollars, StayHead, statusWords, type Shot, type Status, type Terms } from './parts';

type Words = Record<string, string>;
type Stay = {
    id: number; slug: string; name: string; status: Status; reason: string | null; address: string; nextLinks: { site_link: string | null; pay_link: string | null } | null; proof: string[]; needsNumber: boolean;
    title: string | null; about: string | null; kind: string | null; is_room: boolean; unit: string | null; street_number: string | null; street: string | null; suburb: string | null; state: string | null; postcode: string | null;
    guests: number | null; bedrooms: number | null; beds: number | null; baths: number | null; cars: number | null; features: string[]; distances: Record<string, string>; prices: Record<string, number>; asks_longer: boolean; cleaning: number | null; bond: number | null; min_nights: number;
    pays: string | null; pay_at_home: boolean; part: number | null; now_off: number | null; cancel: string | null; cancel_words: string | null; site_link: string | null; pay_link: string | null; arrive: string; leave: string; early_from: string | null; early_price: number | null; late_until: string | null; late_price: number | null; house_rules: string | null; registration: string | null; video: string | null; tour: string | null; private_notes: string | null; right: string | null;
};
type Lists = { kinds: string[]; rooms: string[]; features: Record<string, string[]>; near: string[]; pays: Words; cancel: Words; rights: Words };
type Props = { stay: Stay; photos: Shot[]; missing: Record<string, string[]>; lists: Lists; terms: Terms; agreed: string | null; me: string; ai: AiOffer; stripe: 'ready' | 'open' | null };

const steps = [['place', 'The place'], ['photos', 'Photos'], ['features', 'What it has'], ['price', 'Price'], ['rules', 'Booking'], ['check', 'Send']] as const;
type Step = (typeof steps)[number][0];
const purple = 'min-h-13 rounded-2xl! bg-stay! hover:bg-stay-dark! text-lg';
const text = (value: string | number | null) => (value === null ? '' : String(value));
const digits = (value: string) => value.replace(/\D/g, '').slice(0, 6);
const choose = (all: Words, first = 'Choose one') => [{ value: '', label: first }, ...Object.entries(all).map(([value, label]) => ({ value, label }))];

/** Adding or changing a stay, in six steps. Every step is saved with Continue, and someone can leave and come back. */
export default function EditStay(props: Props) {
    const { stay, missing } = props;
    const firstOpen = steps.find(([key]) => key in missing)?.[0] ?? 'check';
    const [at, setAt] = useState<Step>(stay.status === 'draft' && stay.title === null ? 'place' : stay.status === 'draft' ? firstOpen : 'place');
    const [leaving, setLeaving] = useState(false);
    const locked = stay.status === 'waiting';
    const go = (to: Step) => { setAt(to); window.scrollTo({ top: 0 }); };
    const index = steps.findIndex(([key]) => key === at);
    const foot = { back: index > 0 ? () => go(steps[index - 1]?.[0] ?? 'place') : null, next: () => go(steps[index + 1]?.[0] ?? 'check') };
    const [words, tone] = statusWords[stay.status];
    return (
        <>
            <Head title={stay.name} />
            <Link href="/host" className="mb-2 inline-flex min-h-11 items-center gap-2 font-medium text-stay-dark hover:underline"><ArrowLeft size={18} aria-hidden />My stays</Link>
            <StayHead title={stay.name} action={<span className="flex items-center gap-3"><Badge tone={tone}>{words}</Badge><a href={`/stays/${stay.slug}`} target="_blank" rel="noopener" className="inline-flex min-h-11 items-center gap-2 font-semibold text-white underline">See the page</a></span>}>{locked ? 'You can change it again when we have answered.' : 'Saved with each Continue. Leave and come back any time.'}</StayHead>
            {stay.status === 'more' && stay.reason && <div className="mb-4"><Notice tone="warn"><strong>SRE asks:</strong> {stay.reason} Change it, and send it again under Send.</Notice></div>}
            {stay.nextLinks && <div className="mb-4"><Notice>We look at your new link first. Until then guests go to the old one.</Notice></div>}
            {locked ? <Card><p className="text-lg"><strong>SRE looks at your stay now.</strong> We check that you may let it and that the links are yours. You hear from us by email.</p></Card> : (
                <div className="grid grid-cols-1 gap-5 lg:grid-cols-[230px_minmax(0,1fr)] lg:items-start">
                    <nav aria-label="Steps" className="lg:sticky lg:top-24">
                        <ol className="flex justify-between lg:grid lg:gap-1 lg:rounded-2xl lg:bg-surface lg:p-2.5 lg:shadow-sm">{steps.map(([key, label], one) => {
                            const isDone = !(key in missing) && (key !== 'check' || stay.status === 'live');
                            return <li key={key}><button type="button" aria-label={label} aria-current={key === at ? 'step' : undefined} onClick={() => go(key)} className="grid min-h-12 min-w-12 place-items-center gap-3 rounded-2xl lg:flex lg:w-full lg:px-3 lg:text-left lg:hover:bg-canvas lg:aria-[current]:bg-stay-soft"><span className={`grid size-9 shrink-0 place-items-center rounded-pill font-bold ${key === at ? 'bg-stay text-white' : isDone ? 'bg-good-soft text-good' : 'bg-surface ring-1 ring-line lg:bg-canvas lg:ring-0'}`}>{isDone && key !== at ? <Check size={18} aria-hidden /> : one + 1}</span><span className="font-semibold max-lg:hidden">{label}</span></button></li>;
                        })}</ol>
                    </nav>
                    <Card>
                        <p className="text-sm font-semibold text-stay-dark">Step {index + 1} of {steps.length}</p><h2 className="mb-4 text-2xl font-bold">{steps[index]?.[1]}</h2>
                        {at === 'place' && <PlaceStep {...props} {...foot} />}
                        {at === 'photos' && <PhotoStep {...props} {...foot} />}
                        {at === 'features' && <FeatureStep {...props} {...foot} />}
                        {at === 'price' && <PriceStep {...props} {...foot} />}
                        {at === 'rules' && <RulesStep {...props} {...foot} />}
                        {at === 'check' && <CheckStep {...props} back={foot.back} go={go} />}
                    </Card>
                </div>
            )}
            <div className="mt-5 flex flex-wrap gap-2.5">
                {(stay.status === 'live' || stay.status === 'off' || stay.status === 'unpaid') && <ButtonLink look="line" href="/host/fees">{stay.status === 'live' ? 'Fee, boost and pause' : stay.status === 'off' ? 'Bring it back' : 'Pay and show it again'}</ButtonLink>}
                {stay.title !== null && <Button look="line" onClick={() => router.post(`/host/stays/${stay.id}/copy`)}>Make a copy</Button>}
                <Button look="line" className="text-bad" onClick={() => setLeaving(true)}>Delete this property</Button>
            </div>
            <Dialog title="Delete this property?" open={leaving} onClose={() => setLeaving(false)}><p>It goes away with its photos and papers, for good. To stop for a while, take it off the site instead.</p><div className="mt-5 grid grid-cols-2 gap-2.5"><Button look="line" onClick={() => setLeaving(false)}>Keep it</Button><Button look="danger" onClick={() => router.delete(`/host/stays/${stay.id}`)}>Delete</Button></div></Dialog>
        </>
    );
}

type StepProps = Props & { back: (() => void) | null; next: () => void };

const Foot = ({ back, busy, children = 'Continue' }: { back: (() => void) | null; busy: boolean; children?: ReactNode }) => <div className={`border-t border-line pt-5 ${back ? 'grid grid-cols-[auto_1fr] gap-2.5' : ''}`}>{back && <Button look="line" className="min-h-13 rounded-2xl!" onClick={back}><ArrowLeft size={19} aria-hidden /><span className="max-sm:sr-only">Back</span></Button>}<Button type="submit" busy={busy} busyText="Saving" className={`w-full ${purple}`}>{children}</Button></div>;

/** Saves the boxes of one step. Empty boxes are sent as nothing. */
function useStep<Data extends Record<string, unknown>>(stay: Stay, start: Data, next: () => void, change: (data: Data) => object = (data) => data) {
    const form = useForm(start as never) as unknown as { data: Data; setData: { (key: keyof Data, value: unknown): void; (change: (was: Data) => Data): void }; errors: Record<string, string | undefined>; processing: boolean; isDirty: boolean; transform: (change: (data: Data) => object) => void; put: (address: string, options: object) => void };
    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.transform((data) => Object.fromEntries(Object.entries(change(data)).map(([key, value]) => [key, value === '' ? null : value])));
        form.put(`/host/stays/${stay.id}`, { preserveScroll: true, onSuccess: next });
    };
    const box = (key: keyof Data & string) => ({ value: String(form.data[key] ?? ''), error: form.errors[key], onChange: (event: { target: { value: string } }) => form.setData(key, event.target.value) });
    const number = (key: keyof Data & string) => ({ ...box(key), inputMode: 'numeric' as const, onChange: (event: { target: { value: string } }) => form.setData(key, digits(event.target.value)) });
    return { ...form, submit, box, number };
}

type Found = { id: string; unit: string; street_number: string; street: string; suburb: string; state: string; postcode: string };
const line = (one: Pick<Found, 'unit' | 'street_number' | 'street' | 'suburb' | 'state' | 'postcode'>) => `${one.unit ? `${one.unit}/` : ''}${one.street_number} ${one.street}, ${one.suburb} ${one.state} ${one.postcode}`;

function PlaceStep({ stay, photos, lists, back, next, ai }: StepProps) {
    const isKnown = !['draft', 'more'].includes(stay.status);
    const form = useStep(stay, { title: text(stay.title), kind: text(stay.kind), is_room: stay.is_room, about: text(stay.about), unit: text(stay.unit), street_number: text(stay.street_number), street: text(stay.street), suburb: text(stay.suburb), state: text(stay.state), postcode: text(stay.postcode), guests: text(stay.guests), bedrooms: text(stay.bedrooms), beds: text(stay.beds), baths: text(stay.baths), cars: text(stay.cars), video: text(stay.video), tour: text(stay.tour) }, next);
    const [find, setFind] = useState('');
    const [byHand, setByHand] = useState(false);
    const { data } = form;
    const [busy, setBusy] = useState(false);
    const [left, setLeft] = useState(ai.left);
    const [older, setOlder] = useState<{ title: string; about: string } | null>(null);
    const [said, setSaid] = useState<{ tone: 'info' | 'warn'; text: string } | null>(null);
    // The AI gets these facts, never the street, a name or the notes for guests.
    const write = async (way: string, body: Record<string, unknown>) => {
        setBusy(true);
        const mine = { title: data.title, about: data.about };
        const answer = await postJson<{ headline: string | null; description: string | null; byAi?: boolean; left: number | null; problem: string | null }>(`/host/stays/${stay.id}/${way}`, { ...body, kind: data.kind, is_room: data.is_room, suburb: data.suburb, state: data.state, guests: data.guests, bedrooms: data.bedrooms || null, beds: data.beds || null, baths: data.baths || null });
        if (answer?.left != null) setLeft(answer.left);
        if (answer?.description) { form.setData((was) => ({ ...was, title: answer.headline || was.title, about: answer.description ?? was.about })); if (mine.about.trim() !== '') setOlder(mine); }
        setSaid(answer === null ? { tone: 'warn', text: 'That did not work. Please try again.' } : answer.problem ? { tone: 'warn', text: answer.problem } : { tone: 'info', text: answer.byAi === false ? 'A simple start from your facts. Add what makes it special.' : 'Written by AI from your facts. Read it and change anything that is not right.' });
        setBusy(false);
    };
    const picked = data.street !== '' && !byHand;
    return (
        <form noValidate className="space-y-5" onSubmit={form.submit}>
            <TextField label="Name of the stay" required maxLength={60} placeholder="Such as Quiet garden home near the surf" help={`${data.title.length} of 60. Guests see it first.`} {...form.box('title')} />
            <div className="grid gap-4 sm:grid-cols-2"><SelectField label="What is it?" required options={[{ value: '', label: 'Choose one' }, ...lists.kinds.map((one) => ({ value: one, label: one }))]} {...form.box('kind')} />
                <fieldset><legend className="font-medium">Guests get</legend><div className="mt-1.5 grid grid-cols-2 gap-2">{([[false, 'The whole place'], [true, 'A room in it']] as const).map(([room, label]) => <button key={label} type="button" aria-pressed={data.is_room === room} onClick={() => form.setData('is_room', room)} className={`min-h-12 rounded-control border px-2 font-medium ${data.is_room === room ? 'border-stay bg-stay text-white' : 'border-line-strong'}`}>{label}</button>)}</div></fieldset></div>
            {isKnown ? <div className="flex items-center gap-3 rounded-2xl bg-canvas px-4 py-3"><Lock size={19} aria-hidden className="text-ink-soft" /><p><strong className="block">{stay.address}</strong><span className="text-sm text-ink-soft">SRE checked this address, so it stays. Did you move? Add a new stay.</span></p></div>
                : picked ? <div className="flex items-center gap-3 rounded-2xl bg-good-soft px-4 py-3"><p className="min-w-0 flex-1 text-lg font-semibold">{line(data)}</p><TextButton onClick={() => { setByHand(false); form.setData((was) => ({ ...was, unit: '', street_number: '', street: '', suburb: '', state: '', postcode: '' })); }}>Change</TextButton></div>
                    : byHand ? <><div className="grid grid-cols-[5.5rem_5.5rem_1fr] gap-3"><TextField label="Unit" maxLength={20} {...form.box('unit')} /><TextField label="Number" required maxLength={20} {...form.box('street_number')} /><StreetField required maxLength={120} value={data.street} suburb={data.suburb} onChange={(parts) => form.setData((was) => ({ ...was, ...parts }))} error={form.errors.street} /></div><PlaceFields required value={{ suburb: data.suburb, state: data.state, postcode: data.postcode }} onChange={(place) => form.setData((was) => ({ ...was, ...place }))} errors={form.errors} /></>
                        : <div><PlaceBox<Found> label="Address" must placeholder="Such as 14 Station Street" value={find} onChange={setFind} address="/places/addresses" none="Not in our list. Type it in by hand." words={line} onPick={(one) => { setFind(''); form.setData((was) => ({ ...was, unit: one.unit, street_number: one.street_number, street: one.street, suburb: one.suburb, state: one.state, postcode: one.postcode })); }} /><TextButton onClick={() => setByHand(true)}>Type it in by hand</TextButton></div>}
            <p className="-mt-2 text-sm text-ink-soft">Guests see the town and the area on a map. They get the street after they booked.</p>
            <div className="grid grid-cols-2 gap-3 sm:grid-cols-5">{([['guests', 'Guests', true], ['bedrooms', 'Bedrooms', false], ['beds', 'Beds', true], ['baths', 'Bathrooms', false], ['cars', 'Cars', false]] as const).map(([key, label, must]) => <TextField key={key} label={label} required={must} maxLength={2} {...form.number(key)} />)}</div>
            {data.kind !== '' && data.suburb !== '' && data.guests !== '' && <><AiTools offer={ai} task="listing" hasText={data.about.trim().split(/\s+/).length >= 5} busy={busy} left={left} seen={photos.length > 0 ? () => write('draft', { photos: true }) : null} draft={() => write('draft', {})} improve={(how: AiWay) => write('improve', { how, title: data.title, about: data.about })} undo={older && (() => { form.setData((was) => ({ ...was, ...older })); setOlder(null); setSaid(null); })} />{said && <Notice tone={said.tone}>{said.text}</Notice>}</>}
            <TextArea label="About the place" required rows={7} maxLength={5000} placeholder="What makes it special? What can people do near by?" help={data.about.length < 50 ? `${50 - data.about.length} more letters, or more` : `${data.about.length.toLocaleString('en-AU')} of 5,000`} {...form.box('about')} />
            <div className="grid gap-4 sm:grid-cols-2"><TextField label="Video" type="url" placeholder="https://" {...form.box('video')} /><TextField label="Online tour" type="url" placeholder="https://" {...form.box('tour')} /></div>
            <Foot back={back} busy={form.processing} />
        </form>
    );
}

function PhotoStep({ stay, photos, lists, back, next }: StepProps) {
    const [room, setRoom] = useState(lists.rooms[0] ?? 'Outside');
    const [busy, setBusy] = useState<[number, number] | null>(null);
    const [problem, setProblem] = useState<string | null>(null);
    const input = useRef<HTMLInputElement>(null);
    const add = async (files: FileList | null) => {
        const all = [...(files ?? [])];
        setProblem(null);
        for (const [at, file] of all.entries()) {
            setBusy([at + 1, all.length]);
            const body = new FormData();
            body.append('key', newKey()); body.append('room', room); body.append('photo', file);
            const answer = await ask<{ photo: Shot }>(`/host/stays/${stay.id}/photos`, 'POST', body);
            if (typeof answer === 'string') { setProblem(`${file.name}: ${answer}`); break; }
        }
        setBusy(null);
        if (input.current) input.current.value = '';
        router.reload({ only: ['photos', 'missing'] });
    };
    const save = (all: Shot[]) => router.put(`/host/stays/${stay.id}/photos`, { photos: all.map((one) => ({ id: one.id, room: one.room })) }, { preserveScroll: true, preserveState: true });
    const move = (from: number, to: number) => { const all = [...photos]; const [one] = all.splice(from, 1); if (one) all.splice(to, 0, one); save(all); };
    const tool = 'grid size-11 place-items-center rounded-control hover:bg-canvas disabled:opacity-30';
    return (
        <form className="space-y-5" onSubmit={(event) => { event.preventDefault(); next(); }}>
            <p>Guests walk through your home room by room. Choose the room first, then its photos. Five photos or more.</p>
            <div role="group" aria-label="Room" className="flex flex-wrap gap-2">{lists.rooms.map((one) => { const many = photos.filter((photo) => photo.room === one).length; return <button key={one} type="button" aria-pressed={room === one} onClick={() => setRoom(one)} className={`min-h-11 rounded-pill px-4 font-semibold ${room === one ? 'bg-stay text-white' : 'ring-1 ring-line-strong hover:bg-canvas'}`}>{one}{many > 0 && <span className="ml-1.5 font-normal">{many}</span>}</button>; })}</div>
            <label className="relative flex min-h-34 cursor-pointer flex-col items-center justify-center gap-1.5 rounded-2xl border-2 border-dashed border-stay bg-stay-soft p-5 text-center focus-within:outline-3 focus-within:outline-stay"><ImagePlus size={32} aria-hidden className="text-stay" /><span className="text-lg font-semibold">{busy ? `Sending ${busy[0]} of ${busy[1]}` : `Add photos of ${room}`}</span><span className="text-ink-soft">Best is 1600 x 1200 or larger, and at least 1200 x 800. Up to 20 MB each.</span><input ref={input} type="file" multiple disabled={busy !== null} accept="image/jpeg,image/png,image/webp" className="absolute inset-0 cursor-pointer opacity-0" onChange={(event) => void add(event.target.files)} /></label>
            {problem && <p role="alert" className="font-medium text-bad">{problem}</p>}
            {photos.length > 0 && <ul className="grid grid-cols-2 gap-3 sm:grid-cols-3">{photos.map((one, at) => <li key={one.id} className="overflow-hidden rounded-2xl border border-line"><div className="relative"><img src={one.s} alt={one.room} loading="lazy" className="aspect-3/2 w-full object-cover" />{at === 0 && <span className="absolute top-2 left-2"><Badge tone="info"><Star size={14} aria-hidden />Main</Badge></span>}</div>
                <select aria-label={`Room of photo ${at + 1}`} value={one.room} onChange={(event) => save(photos.map((photo) => (photo.id === one.id ? { ...photo, room: event.target.value } : photo)))} className="min-h-11 w-full border-b border-line bg-surface px-3 font-medium">{lists.rooms.map((name) => <option key={name}>{name}</option>)}</select>
                {one.isSmall && <p className="px-3 pt-1.5 text-sm font-medium text-warn">A small photo. It can look unsharp.</p>}
                <div className="flex justify-between"><button type="button" className={tool} disabled={at === 0} aria-label={`Move photo ${at + 1} earlier`} onClick={() => move(at, at - 1)}><ArrowLeft size={18} aria-hidden /></button><button type="button" className={`${tool} text-bad`} aria-label={`Delete photo ${at + 1}`} onClick={() => router.delete(`/host/stays/${stay.id}/photos/${one.id}`, { preserveScroll: true, preserveState: true })}><Trash2 size={18} aria-hidden /></button><button type="button" className={tool} disabled={at === photos.length - 1} aria-label={`Move photo ${at + 1} later`} onClick={() => move(at, at + 1)}><ArrowRight size={18} aria-hidden /></button></div></li>)}</ul>}
            <Foot back={back} busy={busy !== null} />
        </form>
    );
}

function FeatureStep({ stay, lists, back, next }: StepProps) {
    const form = useStep(stay, { features: stay.features, distances: Object.fromEntries(lists.near.map((one) => [one, stay.distances[one] ?? ''])) as Record<string, string> }, next);
    const [find, setFind] = useState('');
    const { features } = form.data;
    const groups = Object.entries(lists.features).map(([group, all]) => [group, all.filter((one) => one.toLowerCase().includes(find.trim().toLowerCase()))] as const).filter(([, all]) => all.length > 0);
    return (
        <form className="space-y-5" onSubmit={form.submit}>
            <fieldset><legend className="text-lg font-bold">How far is it?</legend><p className="mb-3 text-ink-soft">Guests ask this most. What you write here, Ask SRE answers for you. Leave out what does not fit.</p><div className="grid gap-4 sm:grid-cols-2">{lists.near.map((one, at) => <TextField key={one} label={one} maxLength={60} placeholder={at === 0 ? 'Such as 5 minutes on foot' : at === 4 ? 'Such as 1 hour by car' : undefined} value={form.data.distances[one] ?? ''} onChange={(event) => form.setData('distances', { ...form.data.distances, [one]: event.target.value })} error={form.errors[`distances.${one}`]} />)}</div></fieldset>
            <label className="relative block"><span className="sr-only">Find a feature</span><Search size={20} aria-hidden className="absolute top-3.5 left-3.5 text-ink-soft" /><input value={find} onChange={(event) => setFind(event.target.value)} onKeyDown={(event) => { if (event.key === 'Enter') event.preventDefault(); }} placeholder="Find, such as pool" className="min-h-12 w-full rounded-control border border-line-strong bg-surface pr-3 pl-11" /></label>
            <p role="status" className="font-medium">{features.length} chosen</p>
            {groups.length === 0 && <p className="py-4 text-center text-ink-soft">Nothing found. Write it in the words about the place.</p>}
            {groups.map(([group, all]) => <fieldset key={group}><legend className="mb-2 text-lg font-bold">{group}</legend><div className="flex flex-wrap gap-2">{all.map((one) => { const on = features.includes(one); return <button key={one} type="button" aria-pressed={on} onClick={() => form.setData('features', on ? features.filter((some) => some !== one) : [...features, one])} className={`inline-flex min-h-11 items-center gap-1.5 rounded-pill px-4 ${on ? 'bg-stay font-semibold text-white' : 'ring-1 ring-line-strong hover:bg-canvas'}`}>{on && <Check size={16} aria-hidden />}{one}</button>; })}</div></fieldset>)}
            <Foot back={back} busy={form.processing} />
        </form>
    );
}

function PriceStep({ stay, back, next }: StepProps) {
    const nights = [1, 2, 3, 4, 5, 7];
    const form = useStep(stay, { ...Object.fromEntries(nights.map((one) => [`p${one}`, text(stay.prices[one] ?? null)])), asks_longer: stay.asks_longer, cleaning: text(stay.cleaning), bond: text(stay.bond), min_nights: String(stay.min_nights) } as Record<string, string | boolean>, next, ({ cleaning, bond, min_nights, asks_longer, ...rest }) => ({ prices: Object.fromEntries(nights.map((one) => [one, rest[`p${one}`] === '' ? null : Number(rest[`p${one}`])])), asks_longer, cleaning, bond, min_nights }));
    const { data } = form;
    const one = Number(data.p1) || 0;
    const sum = one + (Number(data.cleaning) || 0);
    return (
        <form noValidate className="space-y-5" onSubmit={form.submit}>
            <div className="grid gap-4 sm:grid-cols-2"><TextField label="Price for 1 night ($)" required {...form.number('p1')} error={form.errors['prices.1']} /><TextField label="Cleaning, once ($)" help="And every other fee that each guest must pay. By law the price must show them." {...form.number('cleaning')} /></div>
            {one > 0 && <p className="rounded-2xl bg-stay-soft px-4 py-3 text-lg">A guest sees <strong>{dollars(sum)}</strong> for 1 night, all in.</p>}
            <fieldset><legend className="text-lg font-bold">Better price for more nights</legend><p className="mb-3 text-ink-soft">The price for all nights together. Empty: each night costs as much as in the shorter stay before it.</p><div className="grid grid-cols-2 gap-3 sm:grid-cols-5">{nights.slice(1).map((many) => <TextField key={many} label={`${many} nights ($)`} placeholder={one > 0 ? String(one * many) : ''} {...form.number(`p${many}`)} error={form.errors[`prices.${many}`]} />)}</div></fieldset>
            <div className="grid gap-4 sm:grid-cols-2"><SelectField label="Shortest stay" options={[1, 2, 3, 4, 5, 6, 7, 14, 28].map((many) => ({ value: String(many), label: many === 1 ? '1 night' : `${many} nights` }))} {...form.box('min_nights')} /><TextField label="Bond ($)" help="You hold it and give it back. SRE has nothing to do with it." {...form.number('bond')} /></div>
            <div className="flex min-h-14 items-center justify-between gap-3 rounded-2xl bg-canvas px-4 py-2"><span><strong className="block">Longer than 7 nights: ask me</strong><span className="text-sm text-ink-soft">Guests see “Contact the owner” in place of a price.</span></span><Toggle label="Longer than 7 nights: ask me" on={Boolean(data.asks_longer)} onChange={(on) => form.setData('asks_longer', on)} /></div>
            <Foot back={back} busy={form.processing} />
        </form>
    );
}

function RulesStep({ stay, lists, back, next, stripe }: StepProps) {
    const form = useStep(stay, { pays: text(stay.pays), pay_at_home: stay.pay_at_home, part: text(stay.part ?? 30), now_off: text(stay.now_off), cancel: text(stay.cancel), cancel_words: text(stay.cancel_words), arrive: stay.arrive, leave: stay.leave, early_from: text(stay.early_from), early_price: text(stay.early_price), late_until: text(stay.late_until), late_price: text(stay.late_price), house_rules: text(stay.house_rules), private_notes: text(stay.private_notes) }, next, (data) => ({ ...data, part: data.pays === 'part' ? data.part : null }));
    const { data } = form;
    const pays = data.pays || 'now';
    const isCardOnly = stripe === 'ready' && pays !== 'arrival' && !data.pay_at_home;
    return (
        <form noValidate className="space-y-6" onSubmit={form.submit}>
            <div className="space-y-4"><h3 className="text-lg font-bold">How do guests pay you?</h3>
                <p className="flex items-start gap-3 rounded-2xl bg-stay-soft px-4 py-3"><CircleCheck size={22} aria-hidden className="mt-0.5 shrink-0 text-stay" /><span><strong className="block">{isCardOnly ? 'Only by card' : 'At the property'}</strong>{isCardOnly ? 'Every guest pays when they book.' : 'They book here, you say yes, and they pay you when they arrive.'}</span></p>
                {stripe === 'open' && <div className="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-line-strong px-4 py-3"><p className="min-w-0 flex-1 basis-60"><strong className="block">Take cards too?</strong><span className="text-ink-soft">Guests then pay you when they book. It goes to your own Stripe account.</span></p><Button look="line" className="rounded-2xl! max-sm:w-full" onClick={() => router.post('/host/guests/stripe')}>Connect Stripe</Button></div>}
                {stripe === 'ready' && <><fieldset className="grid gap-2"><legend className="mb-2 font-semibold">By card they pay</legend>{Object.entries(lists.pays).map(([key, label]) => <label key={key} className="flex min-h-13 cursor-pointer items-center gap-3 rounded-2xl border border-line-strong px-4 has-checked:border-stay has-checked:bg-stay-soft has-focus-visible:outline-3 has-focus-visible:outline-stay"><input type="radio" name="pays" className="size-5 accent-stay" checked={pays === key} onChange={() => form.setData('pays', key)} /><span className="font-medium">{key === 'arrival' ? 'Nothing. No cards for this home' : label}</span></label>)}</fieldset>
                    {pays === 'part' && <div className="sm:w-1/2"><TextField label="Part to book (%)" maxLength={2} {...form.number('part')} /></div>}{pays === 'now' && <div className="sm:w-1/2"><TextField label="Discount for paying by card (%)" maxLength={2} help="Leave it empty for none" {...form.number('now_off')} /></div>}
                    {pays !== 'arrival' && <div className="flex min-h-14 items-center justify-between gap-3 rounded-2xl bg-canvas px-4 py-2"><span><strong className="block">Guests may also pay at the property</strong><span className="text-sm text-ink-soft">You say yes to each of these. Some people book and do not come, so a card is safer.</span></span><Toggle label="Guests may also pay at the property" on={Boolean(data.pay_at_home)} onChange={(on) => form.setData('pay_at_home', on)} /></div>}</>}
                {form.errors.pays && <p role="alert" className="font-medium text-bad">{form.errors.pays}</p>}</div>
            <div className="space-y-4 border-t border-line pt-5"><h3 className="text-lg font-bold">If a guest cancels</h3><SelectField label="Your rule" required options={choose(lists.cancel)} {...form.box('cancel')} />{data.cancel === 'own' && <TextArea label="Your rule in plain words" required rows={3} maxLength={1000} {...form.box('cancel_words')} />}</div>
            <div className="space-y-4 border-t border-line pt-5"><h3 className="text-lg font-bold">House rules</h3><div className="grid grid-cols-2 gap-3"><TextField label="Arrive from" type="time" {...form.box('arrive')} /><TextField label="Leave by" type="time" {...form.box('leave')} /></div><fieldset className="rounded-2xl bg-canvas p-4"><legend className="sr-only">Early and late</legend><p className="mb-3"><strong className="block">Early or late, for a little more</strong><span className="text-ink-soft">Guests ask, and you say yes only when the home is ready. Leave it empty if you do not want this.</span></p><div className="grid grid-cols-2 gap-3"><TextField label="Come early, from" type="time" {...form.box('early_from')} /><TextField label="Price ($)" maxLength={4} {...form.number('early_price')} /><TextField label="Leave late, until" type="time" {...form.box('late_until')} /><TextField label="Price ($)" maxLength={4} {...form.number('late_price')} /></div></fieldset><TextArea label="Rules of the home" rows={4} maxLength={3000} placeholder="Such as: no parties, quiet after 10 pm, shoes off inside" {...form.box('house_rules')} /><TextArea label="Only for you" rows={2} maxLength={2000} placeholder="Such as where the key is, or the alarm" help="Locked. Guests and SRE do not see it." {...form.box('private_notes')} /></div>
            <Foot back={back} busy={form.processing} />
        </form>
    );
}

function CheckStep({ stay, lists, missing, terms, agreed, me, back, go }: Props & { back: (() => void) | null; go: (step: Step) => void }) {
    const number = useStep(stay, { registration: text(stay.registration) }, () => undefined);
    const paper = useForm<{ right: string; paper: File | null }>({ right: stay.right ?? '', paper: null });
    const sign = useForm({ name: me, agree: false, version: terms.version });
    const open = ['draft', 'more'].includes(stay.status);
    const left = steps.filter(([key]) => key in missing);
    if (!open) return <div className="space-y-4"><p className="flex items-center gap-2.5 text-lg font-semibold text-good"><CircleCheck size={24} aria-hidden />SRE checked this stay.</p>{agreed && <p className="text-ink-soft">You agreed to the terms on {formatDateTime(agreed)}.</p>}<p>Photos, words, prices and rules change at once.</p></div>;
    return (
        <div className="space-y-6">
            <form noValidate className="space-y-4" onSubmit={number.submit}><h3 className="text-lg font-bold">Registration number</h3><p className="text-ink-soft">{stay.needsNumber ? `${stay.state} asks for a number for short stays. Guests see it on the page.` : 'If your state or council gave you a number, write it here.'}</p><div className="grid grid-cols-[1fr_auto] items-end gap-2.5"><TextField label="Number" required={stay.needsNumber} maxLength={60} {...number.box('registration')} /><Button type="submit" look="line" className="min-h-12" busy={number.processing}>Save</Button></div></form>
            <form noValidate className="space-y-4 border-t border-line pt-5" onSubmit={(event) => { event.preventDefault(); paper.post(`/host/stays/${stay.id}/papers`, { forceFormData: true, preserveScroll: true, onSuccess: () => paper.setData('paper', null) }); }}>
                <h3 className="text-lg font-bold">You may let this home</h3><p className="text-ink-soft">Show us one paper with your name and this address, such as a rates notice, a lease or a letter of the owner. Only SRE sees it, and it is locked.</p>
                <SelectField label="Who are you?" required options={choose(lists.rights)} value={paper.data.right} onChange={(event) => paper.setData('right', event.target.value)} error={paper.errors.right} />
                {stay.proof.map((name, at) => <p key={`${name}-${at}`} className="flex items-center gap-3 rounded-2xl bg-good-soft px-4 py-1.5"><FileText size={20} aria-hidden className="shrink-0" /><span className="min-w-0 flex-1 font-medium wrap-anywhere">{name}</span><button type="button" aria-label={`Take ${name} away`} onClick={() => router.delete(`/host/stays/${stay.id}/papers/${at}`, { preserveScroll: true, preserveState: true })} className="grid size-11 place-items-center"><X size={18} aria-hidden /></button></p>)}
                <FileField label={stay.proof.length > 0 ? 'Another paper' : 'The paper'} required={stay.proof.length === 0} help="PDF or photo, up to 15 MB" file={paper.data.paper} onChange={(file) => paper.setData('paper', file)} error={paper.errors.paper} />
                {paper.data.paper && <Button type="submit" busy={paper.processing} busyText="Sending" className={`w-full ${purple}`}>Add this paper</Button>}
            </form>
            <form noValidate className="space-y-4 border-t border-line pt-5" onSubmit={(event) => { event.preventDefault(); sign.post(`/host/stays/${stay.id}/send`, { preserveScroll: true }); }}>
                <h3 className="text-lg font-bold">What we agree on</h3><ol className="space-y-2.5 rounded-2xl bg-canvas p-4 sm:p-5">{terms.points.map((point, at) => <li key={point} className="grid grid-cols-[1.6rem_1fr]"><strong className="text-stay-dark">{at + 1}.</strong><span>{point}</span></li>)}</ol>
                <TextField label="Your first name and surname" required maxLength={120} value={sign.data.name} onChange={(event) => sign.setData('name', event.target.value)} error={sign.errors.name} />
                <label className="flex cursor-pointer items-start gap-3"><input type="checkbox" checked={sign.data.agree} onChange={(event) => sign.setData('agree', event.target.checked)} aria-invalid={!!sign.errors.agree} className="mt-0.5 size-6 shrink-0 accent-stay" /><span className="font-medium">I read this and agree. What I wrote about the home is true.</span></label>
                {sign.errors.agree && <p role="alert" className="font-medium text-bad">{sign.errors.agree}</p>}
                {left.length > 0 && <div className="rounded-2xl bg-warn-soft p-4"><strong>Still needed</strong><ul className="mt-1.5 space-y-1">{left.map(([key, label]) => <li key={key}>{key === 'check' ? label : <TextButton onClick={() => go(key)}>{label}</TextButton>}: {missing[key]?.join(', ')}</li>)}</ul></div>}
                <div className="grid grid-cols-[auto_1fr] gap-2.5">{back && <Button look="line" className="min-h-13 rounded-2xl!" onClick={back}><ArrowLeft size={19} aria-hidden /><span className="max-sm:sr-only">Back</span></Button>}<Button type="submit" busy={sign.processing} busyText="Sending" disabled={left.length > 0} className={`w-full ${purple}`}><Send size={19} aria-hidden />Send it to SRE</Button></div>
            </form>
        </div>
    );
}

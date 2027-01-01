import { Head, router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { formatMoney } from '@/lib/format';
import { Button, ButtonLink } from '@/ui/button';
import { Badge } from '@/ui/card';
import { Dialog } from '@/ui/dialog';
import { SelectField, TextField } from '@/ui/field';
import { Check, KeyRound, Luggage } from '@/ui/icons';
import { StarRow, type StarCount } from '@/ui/public/stars';
import { TextArea } from '@/ui/text-area';
import { TextButton } from '@/ui/text-button';
import { dayWords, hourWords } from './days';
import { dollars, StayHead, stayButton } from './parts';
import { Stars, WriteReview } from './reviews';
import { guestWords } from './ticket';

type One = { id: number; stay: string; photo: string | null; guest: string; arrive: string; leave: string; nights: number; guests: number; total: number | null; paid: number | null; status: 'asked' | 'confirmed' | 'cancelled' | 'missed'; thread: number | null; mayRate: boolean; isLonger: boolean; endedByOwner: boolean; kept: number; byRule: number | null; over: number; problem: string | null; early: string | null; late: string | null; mayMiss: boolean; stars: StarCount };
type Review = { id: number; name: string; stay: string; stars: number; words: string | null; answer: string | null };
type Guide = { way: string; door: string; wifi: string; tips: string; out: string };
type Ask = { id: number; guest: string; stay: string; photo: string | null; kind: string; what: string; price: string; now: string };
type Props = { reviews: Review[]; today: string; trips: One[]; wishes: Ask[]; stays: { id: number; name: string; guide: Guide }[]; stripe: 'ready' | 'open' | null };

/** The guests of an owner: who waits for a yes, who comes next, and what everybody needs to get in. */
export default function Guests({ reviews, today, trips, wishes, stays, stripe }: Props) {
    const asked = trips.filter((one) => one.status === 'asked');
    const coming = trips.filter((one) => one.status === 'confirmed' && one.leave >= today);
    const before = trips.filter((one) => one.status === 'cancelled' || one.status === 'missed' || (one.status === 'confirmed' && one.leave < today)).reverse();
    return (
        <>
            <Head title="Guests" />
            <StayHead title="Guests">{asked.length + wishes.length > 0 ? `${asked.length + wishes.length} ${asked.length + wishes.length === 1 ? 'question waits' : 'questions wait'} for you` : coming.length > 0 ? `${coming.length} ${coming.length === 1 ? 'stay' : 'stays'} to come` : 'Here you say yes to a booking.'}</StayHead>
            {asked.length + wishes.length > 0 && <section className="mb-7"><h2 className="mb-3 text-2xl font-bold">They wait for your answer</h2><ul className="grid gap-4">{asked.map((one) => <li key={one.id}><Asked one={one} /></li>)}{wishes.map((one) => <li key={`wish-${one.id}`}><Wished one={one} /></li>)}</ul></section>}
            <div className="grid gap-6 xl:grid-cols-[1.5fr_1fr] xl:items-start">
                <div>{coming.length > 0 ? <section><h2 className="mb-3 text-2xl font-bold">Who comes</h2><ul className="grid gap-3">{coming.map((one) => <li key={one.id}><Coming one={one} today={today} /></li>)}</ul></section> : asked.length === 0 && <section className="rounded-3xl bg-surface p-8 text-center shadow-sm"><span className="mx-auto grid size-16 place-items-center rounded-3xl bg-stay-soft text-stay"><Luggage size={34} aria-hidden /></span><p className="mt-3 text-lg font-bold">No guests yet</p><p className="text-ink-soft">When somebody books, you see it here.</p></section>}
                    {before.length > 0 && <section className="mt-7"><h2 className="mb-3 text-xl font-bold">Before</h2><ul className="divide-y divide-line rounded-3xl bg-surface px-5 shadow-sm">{before.slice(0, 30).map((one) => <li key={one.id} className="flex flex-wrap items-center justify-between gap-2 py-3"><span><strong>{one.guest}</strong>, {one.stay}<span className="block text-ink-soft">{dayWords(one.arrive)} to {dayWords(one.leave)}</span></span>{one.status === 'cancelled' || one.status === 'missed' ? <span className="flex flex-wrap items-center gap-2">{one.paid !== null && one.paid > one.kept && <Badge tone="good">{formatMoney(one.paid - one.kept)} went back</Badge>}<Badge>{one.status === 'missed' ? 'Did not come' : 'Cancelled'}</Badge>{one.kept > 0 && <Back one={one} />}</span> : one.mayRate && <Rate one={one} />}</li>)}</ul></section>}
                    {reviews.length > 0 && <section className="mt-7"><h2 className="mb-3 text-xl font-bold">What guests say</h2><ul className="grid gap-3">{reviews.map((one) => <li key={one.id} className="rounded-3xl bg-surface p-5 shadow-sm"><Answer one={one} /></li>)}</ul></section>}</div>
                <div className="grid gap-5">{stays.length > 0 && <GetIn stays={stays} />}{stripe && <section className="rounded-3xl bg-surface p-5 shadow-sm"><h2 className="text-xl font-bold">Get paid right here</h2>{stripe === 'ready' ? <p className="mt-2 flex items-start gap-2"><Check size={20} aria-hidden className="mt-0.5 shrink-0 text-good" />Guests can pay you with a card. The money goes to your own Stripe account, and the nights close by themselves.</p> : <><p className="mt-1">Now guests pay you at the property. With a card they pay you when they book, and you have nothing to confirm. The money goes straight to your own Stripe account. SRE takes nothing of it.</p><Button className={`${stayButton} mt-3 w-full`} onClick={() => router.post('/host/guests/stripe')}>Connect my Stripe account</Button></>}</section>}</div>
            </div>
        </>
    );
}

/** Early, late or other days. A no changes nothing. */
function Wished({ one }: { one: Ask }) {
    const [no, setNo] = useState(false);
    const form = useForm<{ yes: boolean; words: string }>({ yes: true, words: '' });
    const answer = (yes: boolean) => { form.transform((data) => ({ yes, words: yes ? '' : data.words })); form.post(`/host/wishes/${one.id}`, { preserveScroll: true, onSuccess: () => setNo(false) }); };
    return (
        <section aria-label={`${one.guest}, ${one.what}`} className="flex flex-wrap items-center gap-4 rounded-3xl bg-surface p-4 shadow-[0_8px_28px_rgb(19_37_68/0.12)] ring-3 ring-stay sm:p-5">{one.photo && <img src={one.photo} alt="" className="h-20 w-30 rounded-2xl object-cover max-sm:hidden" />}<div className="min-w-0 flex-1 basis-60"><p className="text-xl font-bold">{one.guest} asks: {one.what}</p><p>{one.stay}, {one.now}</p><p className="font-semibold">{one.price.charAt(0).toUpperCase() + one.price.slice(1)}</p></div>
            <div className="flex gap-2 max-sm:w-full [&>*]:max-sm:flex-1"><Button look="line" className="min-h-13 rounded-2xl! px-6" onClick={() => setNo(true)}>No</Button><Button className={`${stayButton} px-6`} busy={form.processing} onClick={() => answer(true)}>Yes, that is fine</Button></div><p className="w-full text-ink-soft">{one.kind === 'early' ? 'Say yes only when the home is ready by then.' : one.kind === 'late' ? 'Look if another guest comes on that day.' : 'The new days are free. We keep them until you answer.'} With a no everything stays as it is.</p>
            <Dialog title="Not this time?" open={no} onClose={() => setNo(false)}><div className="space-y-4"><TextArea label={`What ${one.guest} reads`} rows={3} maxLength={300} placeholder="Such as: the cleaner is there until 2 pm" value={form.data.words} onChange={(event) => form.setData('words', event.target.value)} error={form.errors.words} /><Button className={`${stayButton} w-full`} busy={form.processing} onClick={() => answer(false)}>Send</Button></div></Dialog>
        </section>
    );
}

function Asked({ one }: { one: One }) {
    const [no, setNo] = useState(false);
    const form = useForm<{ yes: boolean; words: string; trip?: string }>({ yes: true, words: '' });
    const answer = (yes: boolean) => { form.transform((data) => ({ yes, ...(yes ? {} : { words: data.words }) }) as typeof data); form.post(`/host/guests/${one.id}`, { preserveScroll: true, onSuccess: () => setNo(false) }); };
    return (
        <section aria-label={`${one.guest}, ${one.stay}`} className="flex flex-wrap items-center gap-4 rounded-3xl bg-surface p-4 shadow-[0_8px_28px_rgb(19_37_68/0.12)] ring-3 ring-stay sm:p-5">{one.photo && <img src={one.photo} alt="" className="h-20 w-30 rounded-2xl object-cover max-sm:hidden" />}<div className="min-w-0 flex-1 basis-60"><p className="text-xl font-bold">{one.isLonger ? `${one.guest} wants to stay longer` : `${one.guest} wants to book`}</p><p>{one.stay}</p><p className="font-semibold">{one.isLonger ? `Until ${dayWords(one.leave)} and not ${dayWords(one.arrive)}, ${one.nights} ${one.nights === 1 ? 'night' : 'nights'} more${one.total ? `, + ${dollars(one.total)}` : ''}` : `${dayWords(one.arrive)} to ${dayWords(one.leave)}, ${guestWords(one.guests)}${one.total !== null ? `, ${dollars(one.total)}` : ''}`}</p>{one.stars && <p className="mt-1">Other owners: <Stars stars={one.stars} /></p>}</div>
            <div className="flex gap-2 max-sm:w-full [&>*]:max-sm:flex-1"><Button look="line" className="min-h-13 rounded-2xl! px-6" onClick={() => setNo(true)}>No</Button><Button className={`${stayButton} px-6`} busy={form.processing} onClick={() => answer(true)}>{one.isLonger ? 'Yes, they can stay' : 'Yes, they can come'}</Button></div><p className="w-full text-ink-soft">{one.isLonger ? `The nights are free. With a no, they leave on ${dayWords(one.arrive)}.` : 'They pay you at the property. We keep the nights for a day, and then they are free again.'}</p>{form.errors.trip && <p role="alert" className="w-full font-medium text-bad">{form.errors.trip}</p>}
            <Dialog title={one.isLonger ? 'They cannot stay?' : 'Not these days?'} open={no} onClose={() => setNo(false)}><div className="space-y-4"><TextArea label={`What ${one.guest} reads`} rows={3} maxLength={300} placeholder="Such as: I need these days for my family" value={form.data.words} onChange={(event) => form.setData('words', event.target.value)} error={form.errors.words} /><Button className={`${stayButton} w-full`} busy={form.processing} onClick={() => answer(false)}>Send</Button></div></Dialog>
        </section>
    );
}

/** The guest cancelled after paying by card. The rule gives the number, and the owner can change it. */
function Back({ one }: { one: One }) {
    const [open, setOpen] = useState(false);
    const first = one.guest.split(' ')[0];
    const form = useForm({ dollars: String((one.byRule ?? one.kept) / 100) });
    return <><Button look="line" className="min-h-12 rounded-2xl!" onClick={() => setOpen(true)}>Give money back</Button><Dialog title={`Money back for ${first}`} open={open} onClose={() => setOpen(false)}>
        <p className="mb-4">{first} paid you {formatMoney(one.kept)} by card. {one.status === 'missed' ? 'They did not come, so by your rule nothing has to go back. You can still give something.' : one.over > 0 ? `The new days cost less, so ${formatMoney(one.over)} goes back.` : one.endedByOwner ? 'You cancelled, so all of it goes back.' : one.byRule === null ? 'You wrote your own rule, so you choose.' : one.byRule === 0 ? 'By your rule nothing goes back. You can still give something.' : `By your rule ${formatMoney(one.byRule)} goes back.`}</p>
        <TextField label="How much goes back ($)" inputMode="decimal" value={form.data.dollars} onChange={(event) => form.setData('dollars', event.target.value)} error={form.errors.dollars} help="Stripe sends it to the card that paid" />
        <Button className={`${stayButton} mt-4 w-full`} busy={form.processing} onClick={() => form.post(`/host/guests/${one.id}/back`, { preserveScroll: true, onSuccess: () => setOpen(false) })}>Send it back</Button>
    </Dialog></>;
}

function Rate({ one }: { one: One }) {
    const [open, setOpen] = useState(false);
    const first = one.guest.split(' ')[0] ?? one.guest;
    return <><Button look="line" className="min-h-12 rounded-2xl!" onClick={() => setOpen(true)}>Rate {first}</Button><Dialog title={`${first} as a guest`} open={open} onClose={() => setOpen(false)}><p className="mb-3 text-center text-ink-soft">Only other owners see it. {first} reads it after both of you wrote.</p><WriteReview address={`/host/guests/${one.id}/review`} about="What should other owners know?" place="Such as: kind, and left it clean" done={() => setOpen(false)} /></Dialog></>;
}

function Answer({ one }: { one: Review }) {
    const [open, setOpen] = useState(false);
    const form = useForm({ answer: '' });
    return <><p className="flex flex-wrap items-center justify-between gap-2"><strong>{one.name}, {one.stay}</strong><StarRow value={one.stars} size={16} /></p>{one.words && <p className="mt-1.5 whitespace-pre-line wrap-anywhere">{one.words}</p>}{one.answer ? <p className="mt-2 border-l-4 border-stay/40 pl-3"><strong>You answered:</strong> {one.answer}</p> : open ? <form className="mt-3 space-y-3" onSubmit={(event) => { event.preventDefault(); form.post(`/host/reviews/${one.id}/answer`, { preserveScroll: true }); }}><TextArea label="Your answer, for everybody" help="You can answer once." rows={3} maxLength={600} value={form.data.answer} onChange={(event) => form.setData('answer', event.target.value)} error={form.errors.answer} /><Button type="submit" className={stayButton} busy={form.processing}>Send</Button></form> : <TextButton onClick={() => setOpen(true)}>Answer</TextButton>}</>;
}

function Coming({ one, today }: { one: One; today: string }) {
    const [ending, setEnding] = useState(false);
    const isHere = one.arrive <= today;
    const [missing, setMissing] = useState(false);
    const first = one.guest.split(' ')[0];
    const form = useForm({ words: '' });
    return (
        <section aria-label={`${one.guest}, ${one.stay}`} className="rounded-3xl bg-surface p-4 shadow-sm sm:p-5"><div className="flex flex-wrap items-center justify-between gap-3"><div className="min-w-0"><p className="flex flex-wrap items-center gap-2 text-lg font-bold">{one.guest}{isHere ? <Badge tone="good">Here now</Badge> : one.paid !== null && <Badge tone="good">{formatMoney(one.paid)} paid</Badge>}</p><p className="text-ink-soft">{one.stay}</p><p className="font-semibold">{dayWords(one.arrive)} to {dayWords(one.leave)}, {guestWords(one.guests)}</p>{(one.early || one.late) && <p className="text-stay-dark">{[one.early && `Comes at ${hourWords(one.early)}`, one.late && `leaves at ${hourWords(one.late)}`].filter(Boolean).join(', ')}</p>}</div>{one.thread !== null && <ButtonLink look="line" href={`/messages/${one.thread}`} className="min-h-12 rounded-2xl! max-sm:w-full">Write to {one.guest.split(' ')[0]}</ButtonLink>}</div>{one.problem && <div role="status" className="mt-3 flex flex-wrap items-center justify-between gap-3 rounded-2xl bg-warn-soft p-4"><p className="min-w-0 flex-1 basis-52"><strong className="block">{first} says: {one.problem}</strong>Read it in the chat, and answer now.</p><Button look="line" className="rounded-2xl! bg-white" onClick={() => router.post(`/host/guests/${one.id}/solved`, {}, { preserveScroll: true })}>It is solved</Button></div>}<div className="flex flex-wrap items-center gap-x-5"><TextButton className="text-bad" onClick={() => setEnding(true)}>Cancel this stay</TextButton>{one.mayMiss && <TextButton onClick={() => setMissing(true)}>Did not come</TextButton>}{one.over > 0 && <Back one={one} />}</div>
            <Dialog title={`${first} did not come?`} open={missing} onClose={() => setMissing(false)}><p>The nights that are left are open again. {one.kept > 0 ? `You keep the ${formatMoney(one.kept)} that ${first} paid by card, as your rule says. You can still give some of it back.` : 'Nothing was paid by card.'} {first} hears it, and can say “I was there”. Then a person at SRE looks at it.</p><div className="mt-5 grid grid-cols-2 gap-2.5"><Button look="line" className="min-h-13 rounded-2xl!" onClick={() => setMissing(false)}>Go back</Button><Button look="danger" className="min-h-13 rounded-2xl!" onClick={() => router.post(`/host/guests/${one.id}/missed`, {}, { preserveScroll: true, onSuccess: () => setMissing(false) })}>Did not come</Button></div></Dialog>
            <Dialog title="Cancel this stay?" open={ending} onClose={() => setEnding(false)}><p className="mb-4">{first} hears it at once, and the nights are open again. {one.kept > 0 ? <strong>{formatMoney(one.kept)} goes back to the card of {first}.</strong> : 'Nothing was paid by card.'}</p><TextArea label={`What ${first} reads`} required rows={3} maxLength={300} placeholder="Such as: a pipe broke, and the home has no water" value={form.data.words} onChange={(event) => form.setData('words', event.target.value)} error={form.errors.words} /><div className="mt-5 grid grid-cols-2 gap-2.5"><Button look="line" className="min-h-13 rounded-2xl!" onClick={() => setEnding(false)}>Keep it</Button><Button look="danger" className="min-h-13 rounded-2xl!" busy={form.processing} onClick={() => form.post(`/host/guests/${one.id}/cancel`, { preserveScroll: true, onSuccess: () => setEnding(false) })}>Cancel it</Button></div></Dialog>
        </section>
    );
}

/** Written once for each home, and every guest gets it at the right time. */
function GetIn({ stays }: { stays: Props['stays'] }) {
    const [id, setId] = useState(stays[0]?.id ?? 0);
    const stay = stays.find((one) => one.id === id);
    return <section className="rounded-3xl bg-surface p-5 shadow-sm"><h2 className="flex items-center gap-2.5 text-xl font-bold"><KeyRound size={22} aria-hidden className="text-stay" />Get there, and get in</h2><p className="mt-1 mb-4 text-ink-soft">Write it once. Every confirmed guest gets it by themselves.</p>{stays.length > 1 && <div className="mb-4"><SelectField label="Home" value={String(id)} options={stays.map((one) => ({ value: String(one.id), label: one.name }))} onChange={(event) => setId(Number(event.target.value))} /></div>}{stay && <GuideForm key={id} id={id} guide={stay.guide} />}</section>;
}

function GuideForm({ id, guide }: { id: number; guide: Guide }) {
    const form = useForm(guide);
    return (
        <form className="space-y-4" onSubmit={(event) => { event.preventDefault(); form.put(`/host/stays/${id}/guide`, { preserveScroll: true }); }}>
            <TextArea label="The way there" rows={2} maxLength={1500} placeholder="Such as: the blue gate after the bakery" value={form.data.way} onChange={(event) => form.setData('way', event.target.value)} error={form.errors.way} />
            <TextArea label="How to get in" help="Guests see this and the wifi from the day before." rows={2} maxLength={1500} placeholder="Such as: the key box is on the left" value={form.data.door} onChange={(event) => form.setData('door', event.target.value)} error={form.errors.door} />
            <TextField label="Wifi, name and password" maxLength={200} value={form.data.wifi} onChange={(event) => form.setData('wifi', event.target.value)} error={form.errors.wifi} />
            <TextArea label="Good to know" rows={2} maxLength={1500} placeholder="Such as: bins go out on Tuesday" value={form.data.tips} onChange={(event) => form.setData('tips', event.target.value)} error={form.errors.tips} />
            <TextArea label="Before they leave" help="Guests get it on the evening before." rows={2} maxLength={1500} placeholder="Such as: keys back in the box, rubbish out" value={form.data.out} onChange={(event) => form.setData('out', event.target.value)} error={form.errors.out} />
            <Button type="submit" className={`${stayButton} w-full`} busy={form.processing}>Save</Button>
        </form>
    );
}

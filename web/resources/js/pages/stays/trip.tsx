import { Head, Link, router, useForm } from '@inertiajs/react';
import { useState, type ReactNode } from 'react';
import { formatMoney, formatWholeDay } from '@/lib/format';
import { Button, ButtonLink } from '@/ui/button';
import { Notice } from '@/ui/card';
import { CopyButton } from '@/ui/copy-button';
import { Dialog } from '@/ui/dialog';
import { ArrowLeft, CalendarDays, CircleCheck, KeyRound, MapPin, MessageCircle, type LucideIcon } from '@/ui/icons';
import { StarRow } from '@/ui/public/stars';
import { dayWords, hourWords } from './days';
import { MonthPicker } from './month-picker';
import { dollars, stayButton } from './parts';
import { TextArea } from '@/ui/text-area';
import { WriteReview } from './reviews';
import { guestWords } from './ticket';
import { tripWords, type TripCard } from './trips';

type Wish = { id: number; kind: 'early' | 'late' | 'dates'; arrive: string | null; leave: string | null; extra: number };
/** A no of the owner, or no answer in time. */
type Answer = { why: string | null; isLate: boolean; on: string };
type Answers = Partial<Record<Wish['kind'] | 'longer', Answer>>;
type Offer = { at: string; price: number };
type Wrote = { stars: number; words: string | null };
type Props = {
    trip: TripCard & { words: string | null; paid: number | null; thread: number | null; isNear: boolean; rest: number; kept: number; endedByOwner: boolean; early: string | null; late: string | null; isHere: boolean; problem: string | null; wasThere: boolean };
    wishes: Wish[]; answers: Answers; offers: { early: Offer | null; late: Offer | null }; taken: string[]; wrong: Record<string, string>;
    longer: { asked: { id: number; leave: string; extra: number | null } | null; until: string | null; isOpenEnd: boolean; prices: Record<string, number | null> };
    stay: { slug: string | null; host: string; arrive: string; leave: string; rules: string | null; cancelWords: string | null; address: string | null };
    guide: { way: string | null; tips: string | null; door: string | null; wifi: string | null; hasDoor: boolean; out: string | null }; review: { mayWrite: boolean; mine: Wrote | null; theirs: Wrote | null }; today: string; terms: string[];
};
const Part = ({ sign: Sign, title, children }: { sign: LucideIcon; title: string; children: ReactNode }) => <section className="rounded-3xl bg-surface p-5 shadow-sm"><h2 className="mb-2 flex items-center gap-2.5 text-lg font-bold"><Sign size={22} aria-hidden className="text-stay" />{title}</h2>{children}</section>;

/** One trip: when, where, how to get in, and a chat with the owner. */
export default function TripPage({ trip, wishes, answers, offers, taken, wrong, longer, stay, guide, review, today, terms }: Props) {
    const [ending, setEnding] = useState(false);
    const isSure = trip.status === 'confirmed';
    const isOver = trip.leave < today;
    const mayEnd = trip.status === 'asked' || (isSure && trip.arrive > today);
    return (
        <>
            <Head title={trip.name} />
            <Link href="/trips" className="mb-2 inline-flex min-h-11 items-center gap-2 font-medium text-stay-dark hover:underline"><ArrowLeft size={18} aria-hidden />My trips</Link>
            <section className="overflow-hidden rounded-3xl bg-surface shadow-[0_10px_34px_rgb(19_37_68/0.12)]">
                {trip.photo && <img src={trip.photo} alt="" className="aspect-3/2 max-h-96 w-full object-cover sm:aspect-5/2" />}
                <div className="p-5 sm:p-7"><p className={`flex items-center gap-2 text-lg font-bold ${isSure ? 'text-good' : trip.status === 'asked' ? 'text-stay-dark' : 'text-bad'}`}>{isSure && <CircleCheck size={23} aria-hidden />}{tripWords(trip, today)}</p><h1 className="mt-1 text-3xl font-bold">{trip.name}</h1><p className="text-ink-soft">{trip.place}</p>
                    <div className="mt-5 grid grid-cols-2 gap-4 border-t-2 border-dashed border-line-strong pt-5 sm:grid-cols-4"><Fact label="You arrive" strong={dayWords(trip.arrive)} words={`from ${hourWords(trip.early ?? stay.arrive)}`} /><Fact label="You leave" strong={dayWords(trip.leave)} words={`by ${hourWords(trip.late ?? stay.leave)}`} /><Fact label="Who" strong={guestWords(trip.guests)} words={`${trip.nights} ${trip.nights === 1 ? 'night' : 'nights'}`} />{trip.total !== null && <Fact label="All in" strong={dollars(trip.total)} words={trip.paid === null ? 'you pay at the property' : trip.total !== null && trip.paid < trip.total * 100 ? `${formatMoney(trip.paid)} paid, ${formatMoney(trip.total * 100 - trip.paid)} left` : 'paid'} />}</div></div>
            </section>
            {trip.status === 'asked' && <div className="mt-4"><Notice>{stay.host} has your booking, and says yes or no within a day. We keep the nights for you, and you hear it by email. You paid nothing.</Notice></div>}
            {trip.status === 'refused' && <div className="mt-4"><Notice tone="warn">{trip.words ? <p><strong className="block">Why {stay.host} said no</strong>{trip.words}</p> : <p>{stay.host} did not answer in time.</p>}<p className="mt-3 border-t border-current/20 pt-3"><strong className="block">What you can do</strong>You paid nothing. Try other days, or look at other homes.</p></Notice></div>}
            {trip.status === 'cancelled' && (trip.words || trip.paid !== null) && <div className="mt-4"><Notice tone="warn">{trip.endedByOwner && trip.words && <p><strong>{stay.host} says:</strong> {trip.words}</p>}{trip.paid !== null && <p>{trip.paid > trip.kept ? `${formatMoney(trip.paid - trip.kept)} went back to your card. Your bank shows it in 5 to 10 days.` : trip.endedByOwner ? `${stay.host} sends back what you paid by card.` : `You paid ${formatMoney(trip.paid)} by card. ${stay.host} sends back what the rule says.`}</p>}</Notice></div>}
            {trip.status === 'missed' && <Missed id={trip.id} host={stay.host} paid={trip.paid} />}
            {trip.isHere && <Wrong id={trip.id} host={stay.host} why={wrong} now={trip.problem} />}
            {isSure && guide.out && <section aria-label="Before you leave" className="mt-5 rounded-3xl bg-stay-soft p-5"><h2 className="text-lg font-bold">Before you leave, by {hourWords(trip.late ?? stay.leave)}</h2><p className="mt-1 whitespace-pre-line">{guide.out}</p></section>}
            {isSure && trip.rest > 0 && <Rest id={trip.id} cents={trip.rest} host={stay.host} />}
            {isSure && !isOver && <Longer id={trip.id} leave={trip.leave} hour={trip.late ?? stay.leave} host={stay.host} longer={longer} no={answers.longer} thread={trip.thread} isHere={trip.arrive <= today} />}
            {isSure && !isOver && <Changes trip={trip} host={stay.host} wishes={wishes} answers={answers} offers={offers} taken={taken} mayMove={trip.arrive > today} />}
            {(review.mayWrite || review.mine || review.theirs) && <section className="mt-5 rounded-3xl bg-surface p-5 shadow-sm sm:p-7">{review.mayWrite ? <div className="mx-auto max-w-xl"><h2 className="text-center text-2xl font-bold">You were at {trip.name}</h2><p className="mb-4 text-center text-ink-soft">{stay.host} reads it only after both of you wrote.</p><WriteReview address={`/trips/${trip.id}/review`} about="What should the next guest know?" place="Such as: warm pool, five minutes to the beach" asksFriends /></div> : <div className="grid gap-5 md:grid-cols-2">{review.mine && <div><h2 className="font-bold">You wrote</h2><StarRow value={review.mine.stars} /><p className="mt-1 whitespace-pre-line">{review.mine.words}</p></div>}{review.theirs ? <div><h2 className="font-bold">{stay.host} wrote about you</h2><StarRow value={review.theirs.stars} /><p className="mt-1 whitespace-pre-line">{review.theirs.words}</p></div> : review.mine && <p className="text-ink-soft">You can read what {stay.host} says when both of you wrote, or after 14 days.</p>}</div>}</section>}
            {isSure && <div className="mt-5 grid gap-4 lg:grid-cols-2">
                <Part sign={MapPin} title="The way there"><p className="text-lg font-semibold">{stay.address}</p>{guide.way && <p className="mt-2 whitespace-pre-line">{guide.way}</p>}<a href={`https://www.google.com/maps/search/?${new URLSearchParams({ api: '1', query: stay.address ?? '' })}`} target="_blank" rel="noopener noreferrer" className={`mt-4 flex min-h-13 items-center justify-center rounded-2xl bg-stay px-5 font-semibold text-white hover:bg-stay-dark hover:text-white`}>Open the map</a></Part>
                <Part sign={KeyRound} title="Get in">{trip.isNear ? (guide.door || guide.wifi ? <>{guide.door && <p className="text-lg whitespace-pre-line">{guide.door}</p>}{guide.wifi && <div className="mt-3 rounded-2xl bg-canvas p-3.5"><p><span className="text-ink-soft">Wifi:</span> <strong>{guide.wifi}</strong></p><CopyButton text={guide.wifi} name="the wifi" className="mt-2" /></div>}</> : <p>Ask {stay.host} how to get in.</p>) : <p>{isOver ? 'This stay is over.' : guide.hasDoor ? 'You see this from the day before you arrive.' : `${stay.host} tells you how to get in. Ask in the chat.`}</p>}</Part>
                {trip.thread !== null && <Part sign={MessageCircle} title={`Write to ${stay.host}`}><p>The chat is open until two days after you leave. Never send card or bank numbers there.</p><ButtonLink href={`/messages/${trip.thread}`} className={`${stayButton} mt-4 w-full`}>Open the chat</ButtonLink></Part>}
                <Part sign={CalendarDays} title="Good to know">{guide.tips && <p className="mb-3 whitespace-pre-line">{guide.tips}</p>}{stay.rules && <p className="mb-3 whitespace-pre-line"><strong>House rules:</strong> {stay.rules}</p>}{stay.cancelWords && <p><strong>If you cancel:</strong> {stay.cancelWords}</p>}{!isOver && <a href={`/trips/${trip.id}/calendar.ics`} className="mt-4 flex min-h-12 items-center justify-center rounded-2xl border border-line-strong px-5 font-semibold hover:bg-canvas">Put it in my calendar</a>}</Part>
            </div>}
            <div className="mt-5 flex flex-wrap items-center gap-x-6">{stay.slug && <Link href={`/stays/${stay.slug}`} className="inline-flex min-h-11 items-center font-semibold text-stay-dark hover:underline">See the home again</Link>}{mayEnd && <button type="button" onClick={() => setEnding(true)} className="min-h-11 font-medium text-bad hover:underline">{isSure ? 'I cannot come' : 'Take it back'}</button>}</div>
            <details className="mt-3"><summary className="inline-flex min-h-11 cursor-pointer items-center font-medium text-ink-soft">What you agreed to</summary><ol className="list-decimal space-y-1.5 pl-5 text-ink-soft">{terms.map((one) => <li key={one}>{one}</li>)}</ol></details>
            <Dialog title={isSure ? 'You cannot come?' : 'Take it back?'} open={ending} onClose={() => setEnding(false)}><p>{isSure ? `We tell ${stay.host}, and the nights are open again.` : 'We do not ask the owner any more.'}</p>{isSure && <p className="mt-3"><strong>{trip.paid === null ? 'The rule:' : 'Your money:'}</strong> speak with {stay.host}. {stay.cancelWords && <>The rule is: {stay.cancelWords.toLowerCase()}.</>}</p>}<div className="mt-5 grid grid-cols-2 gap-2.5"><Button look="line" className="min-h-13 rounded-2xl!" onClick={() => setEnding(false)}>Keep it</Button><Button look="danger" className="min-h-13 rounded-2xl!" onClick={() => router.post(`/trips/${trip.id}/cancel`, {}, { onSuccess: () => setEnding(false) })}>Cancel it</Button></div></Dialog>
        </>
    );
}
const more = (extra: number) => (extra > 0 ? `${dollars(extra)} more` : extra < 0 ? `${dollars(-extra)} less` : 'the same price');
const row = 'flex flex-wrap items-center justify-between gap-3 border-t border-line py-3.5 first:border-0';

/** Stands under the question until the guest asks again. */
function SaidNo({ host, no }: { host: string; no?: Answer }) {
    if (!no) return null;
    return <p className="mt-1 w-full rounded-2xl bg-warn-soft px-4 py-3 text-warn"><strong>{no.isLate ? `${host} did not answer in time` : `${host} said no`}, {formatWholeDay(no.on)}.</strong>{no.why && <span className="block">The reason: {no.why}</span>}</p>;
}

/** Early, late, or other days. The guest sees the price first, and only a yes of the owner changes something. */
function Changes({ trip, host, wishes, answers, offers, taken, mayMove }: { trip: Props['trip']; host: string; wishes: Wish[]; answers: Answers; offers: Props['offers']; taken: string[]; mayMove: boolean }) {
    const [asking, setAsking] = useState<'early' | 'late' | 'dates' | null>(null);
    const [pick, setPick] = useState<{ arrive: string | null; leave: string | null }>({ arrive: trip.arrive, leave: trip.leave });
    const [found, setFound] = useState<{ why: string | null; extra: number | null } | null>(null);
    const form = useForm<{ wish?: string }>({});
    const open = (kind: Wish['kind']) => wishes.find((one) => one.kind === kind);
    const send = () => { form.transform(() => ({ kind: asking, ...(asking === 'dates' ? pick : {}) }) as unknown as object); form.post(`/trips/${trip.id}/wish`, { preserveScroll: true, onSuccess: () => setAsking(null) }); };
    const choose = (arrive: string | null, leave: string | null) => {
        setPick({ arrive, leave });
        setFound(null);
        if (arrive && leave) void fetch(`/trips/${trip.id}/price?${new URLSearchParams({ arrive, leave, guests: String(trip.guests) })}`, { headers: { Accept: 'application/json' } }).then((answer) => (answer.ok ? answer.json() : Promise.reject(new Error(String(answer.status))))).then((answer: { why: string | null; extra: number | null }) => setFound(answer)).catch(() => setFound({ why: 'We cannot look up the price now. Please try again.', extra: null }));
    };
    const rows = ([['early', 'Arrive early', offers.early], ['late', 'Leave late', offers.late]] as const).filter(([kind, , offer]) => offer || open(kind));
    if (rows.length === 0 && !mayMove) return null;
    const waits = (wish: Wish) => <><p className="min-w-0 flex-1 basis-60"><strong className="block">{wish.kind === 'dates' && wish.arrive && wish.leave ? `${dayWords(wish.arrive)} to ${dayWords(wish.leave)}` : wish.kind === 'early' ? 'Arrive early' : 'Leave late'}, {more(wish.extra)}</strong><span className="text-ink-soft">{host} has your question. Nothing changes before a yes.</span></p><Button look="line" className="rounded-2xl! max-sm:w-full" onClick={() => router.post(`/trips/${trip.id}/wish/${wish.id}/back`, {}, { preserveScroll: true })}>Take it back</Button></>;
    const dates = open('dates');
    const offer = asking === 'early' ? offers.early : asking === 'late' ? offers.late : null;
    return (
        <section aria-label="Change something" className="mt-5 rounded-3xl bg-surface px-5 py-2 shadow-sm">
            {rows.map(([kind, label, one]) => { const wish = open(kind); return <div key={kind} className={row}>{wish ? waits(wish) : one && <><p className="min-w-0 flex-1 basis-60"><strong className="block">{label}</strong><span className="text-ink-soft">{kind === 'early' ? 'From' : 'Until'} {hourWords(one.at)}, {one.price === 0 ? 'at no cost' : `${dollars(one.price)} more`}</span></p><Button look="line" className="rounded-2xl! max-sm:w-full" onClick={() => setAsking(kind)}>{answers[kind] ? 'Ask again' : `Ask ${host}`}</Button><SaidNo host={host} no={answers[kind]} /></>}</div>; })}
            {mayMove && <div className={row}>{dates ? waits(dates) : <><p className="min-w-0 flex-1 basis-60"><strong className="block">Other days</strong><span className="text-ink-soft">Choose free days, and see the price first.</span></p><Button look="line" className="rounded-2xl! max-sm:w-full" onClick={() => setAsking('dates')}>Change the days</Button><SaidNo host={host} no={answers.dates} /></>}</div>}
            <Dialog title={asking === 'dates' ? 'When do you come?' : asking === 'early' ? 'Arrive early' : 'Leave late'} open={asking !== null} onClose={() => setAsking(null)} wide={asking === 'dates'}>
                {asking === 'dates' ? <><MonthPicker arrive={pick.arrive} leave={pick.leave} taken={new Set(taken)} onPick={choose} />{pick.arrive && pick.leave && found && <p role="status" className={`mt-4 rounded-2xl p-4 text-lg ${found.why ? 'bg-warn-soft text-warn' : 'bg-stay-soft'}`}>{found.why ?? <><strong>{dayWords(pick.arrive)} to {dayWords(pick.leave)}</strong>, {more(found.extra ?? 0)}</>}</p>}</>
                    : offer && <p className="text-lg">{asking === 'early' ? `You can come from ${hourWords(offer.at)}` : `You can stay until ${hourWords(offer.at)}`}{offer.price > 0 && <>, for <strong>{dollars(offer.price)} more</strong></>}. {host} says yes when the home is free and ready.</p>}
                {form.errors.wish && <p role="alert" className="mt-3 font-medium text-bad">{form.errors.wish}</p>}
                <Button className={`${stayButton} mt-4 w-full`} busy={form.processing} disabled={asking === 'dates' && (!found || found.why !== null)} onClick={send}>Ask {host}</Button>
                <p className="mt-2 text-center text-ink-soft">With a yes you agree to the new price. With a no everything stays as it is.</p>
            </Dialog>
        </section>
    );
}

/** While somebody is there. It goes into the chat, and the owner hears it at once. */
function Wrong({ id, host, why, now }: { id: number; host: string; why: Record<string, string>; now: string | null }) {
    const [open, setOpen] = useState(false);
    const form = useForm<{ why: string; words: string; files: File[] }>({ why: '', words: '', files: [] });
    const bad = form.errors.files ?? Object.entries(form.errors).find(([key]) => key.startsWith('files.'))?.[1];
    return (
        <section aria-label="Something is wrong" className={`mt-5 flex flex-wrap items-center justify-between gap-3 rounded-3xl bg-surface p-5 shadow-sm ${now ? 'ring-3 ring-warn/50' : ''}`}><p className="min-w-0 flex-1 basis-60"><strong className="block text-lg">{now ? `${host} knows: ${now.charAt(0).toLowerCase()}${now.slice(1)}` : 'Is everything good?'}</strong><span className="text-ink-soft">{now ? 'If nobody solves it in 12 hours, a person at SRE looks at it. In danger call 000.' : `If not, tell ${host} now, with a photo.`}</span></p><Button look="line" className="rounded-2xl! max-sm:w-full" onClick={() => setOpen(true)}>{now ? 'Tell more' : 'Something is wrong'}</Button>
            <Dialog title="What is wrong?" open={open} onClose={() => setOpen(false)}><form className="space-y-4" onSubmit={(event) => { event.preventDefault(); form.post(`/trips/${id}/problem`, { preserveScroll: true, forceFormData: true, onSuccess: () => { setOpen(false); form.reset(); } }); }}>
                <fieldset><legend className="sr-only">What is wrong?</legend><div className="grid gap-2 sm:grid-cols-2">{Object.entries(why).map(([key, label]) => <label key={key} className="flex min-h-12 cursor-pointer items-center gap-3 rounded-2xl border border-line-strong px-4 has-checked:border-stay has-checked:bg-stay-soft"><input type="radio" name="why" checked={form.data.why === key} onChange={() => form.setData('why', key)} className="size-5 shrink-0 accent-stay" />{label}</label>)}</div>{form.errors.why && <p role="alert" className="mt-1.5 font-medium text-bad">{form.errors.why}</p>}</fieldset>
                <TextArea label={`Tell ${host}`} required rows={3} maxLength={1000} placeholder="Such as: the hot water does not come" value={form.data.words} onChange={(event) => form.setData('words', event.target.value)} error={form.errors.words} />
                <label className="block"><span className="mb-1.5 block font-medium">Photos, up to 3</span><input type="file" multiple accept="image/jpeg,image/png,image/webp" onChange={(event) => form.setData('files', [...(event.target.files ?? [])].slice(0, 3))} className="block min-h-12 w-full rounded-control border border-line-strong p-2 file:mr-3 file:min-h-8 file:rounded-pill file:border-0 file:bg-stay-soft file:px-4 file:font-semibold" />{bad && <span role="alert" className="mt-1 block font-medium text-bad">{bad}</span>}</label>
                <Button type="submit" className={`${stayButton} w-full`} busy={form.processing}>Send it now</Button>
            </form></Dialog>
        </section>
    );
}

/** The owner said that the guest did not come. */
function Missed({ id, host, paid }: { id: number; host: string; paid: number | null }) {
    return <section aria-label="Did not come" className="mt-4 flex flex-wrap items-center justify-between gap-4 rounded-3xl bg-warn-soft p-5"><p className="min-w-0 flex-1 basis-60"><strong className="block text-lg">{host} says that you did not come</strong>{paid === null ? 'You paid nothing by card.' : `${host} keeps what the rule allows.`} Were you there? Then tell us, and a person at SRE looks at it.</p><Button look="line" className="min-h-13 rounded-2xl! bg-white max-sm:w-full" onClick={() => router.post(`/trips/${id}/there`, {}, { preserveScroll: true })}>I was there</Button></section>;
}

/** The rest by card, now or later. Paying at the property stays possible. */
function Rest({ id, cents, host }: { id: number; cents: number; host: string }) {
    const form = useForm<{ pay?: string }>({});
    return <section aria-label="Left to pay" className="mt-5 flex flex-wrap items-center justify-between gap-4 rounded-3xl bg-stay-soft p-5"><p className="min-w-0 flex-1 basis-60"><strong className="block text-xl">{formatMoney(cents)} left to pay</strong>Pay it now by card, or at the property.{form.errors.pay && <span role="alert" className="block font-medium text-bad">{form.errors.pay}</span>}</p><Button look="search" className="min-h-13 rounded-2xl! px-6 max-sm:w-full" busy={form.processing} onClick={() => form.post(`/trips/${id}/pay`, { preserveScroll: true })}>Pay {host} {formatMoney(cents)}</Button></section>;
}

/** The next nights: free or taken, what they cost, and a question to the owner. */
function Longer({ id, leave, hour, host, longer, no, thread, isHere }: { no?: Answer; id: number; leave: string; hour: string; host: string; longer: Props['longer']; thread: number | null; isHere: boolean }) {
    const days = Object.entries(longer.prices);
    const [open, setOpen] = useState(false);
    const form = useForm({ leave: '' });
    const sum = form.data.leave ? longer.prices[form.data.leave] : undefined;
    const out = `${dayWords(leave)}, by ${hourWords(hour)}`;
    return (
        <section aria-label="Stay longer" className="mt-5 rounded-3xl bg-surface p-5 shadow-sm">
            {longer.asked ? <div className="flex flex-wrap items-center justify-between gap-3"><p className="min-w-0 flex-1 basis-60"><strong className="block text-lg">{host} has your question to stay until {dayWords(longer.asked.leave)}</strong>Until {host} says yes, you leave on {out}.</p><Button look="line" className="rounded-2xl! max-sm:w-full" onClick={() => router.post(`/trips/${longer.asked?.id}/cancel`, {}, { preserveScroll: true })}>Take it back</Button></div>
                : days.length === 0 ? <p><strong className="block text-lg">You leave on {out}</strong>Another guest has the next night, so you cannot stay longer.</p>
                    : <div className="flex flex-wrap items-center justify-between gap-3"><p className="min-w-0 flex-1 basis-60"><strong className="block text-lg">{isHere ? 'Do you like it here?' : 'One more night?'}</strong>{longer.isOpenEnd ? 'The next nights are free.' : `The nights until ${dayWords(longer.until ?? leave)} are free. Then another guest comes.`}</p><Button className={`${stayButton} max-sm:w-full`} onClick={() => setOpen(true)}>Stay longer</Button></div>}
            {!longer.asked && <SaidNo host={host} no={no} />}
            <Dialog title="Until when?" open={open && !longer.asked} onClose={() => setOpen(false)}>
                <fieldset><legend className="sr-only">The new day to leave</legend><div className="grid max-h-80 gap-2 overflow-y-auto">{days.map(([day, more], at) => <label key={day} className="flex min-h-13 cursor-pointer items-center gap-3 rounded-2xl border border-line-strong px-4 has-checked:border-stay has-checked:bg-stay-soft"><input type="radio" name="leave" aria-label={dayWords(day)} checked={form.data.leave === day} onChange={() => form.setData('leave', day)} className="size-5 accent-stay" /><span className="flex-1"><strong>{dayWords(day)}</strong>, {at + 1} {at === 0 ? 'night' : 'nights'} more</span><strong>{more === null ? 'ask in the chat' : more === 0 ? 'no extra' : `+ ${dollars(more)}`}</strong></label>)}</div></fieldset>
                {form.errors.leave && <p role="alert" className="mt-3 font-medium text-bad">{form.errors.leave}</p>}
                {sum === null && thread !== null ? <ButtonLink href={`/messages/${thread}`} className={`${stayButton} mt-4 w-full`}>Open the chat</ButtonLink> : <Button className={`${stayButton} mt-4 w-full`} disabled={!form.data.leave} busy={form.processing} onClick={() => form.post(`/trips/${id}/longer`, { preserveScroll: true, onSuccess: () => setOpen(false) })}>Ask {host}</Button>}
                <p className="mt-2 text-center text-ink-soft">You pay nothing before {host} says yes.</p>
            </Dialog>
        </section>
    );
}

const Fact = ({ label, strong, words }: { label: string; strong: string; words: string }) => <p><span className="block text-sm text-ink-soft">{label}</span><strong className="block text-xl">{strong}</strong><span className="block text-sm text-ink-soft">{words}</span></p>;

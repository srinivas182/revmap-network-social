import { Link } from '@inertiajs/react';
import { useState, type FormEvent, type ReactNode } from 'react';
import type { MapSpec } from '@/lib/map';
import { sendForm } from '@/lib/post-json';
import PlaceMap from '@/pages/site/place-map';
import { Button, ButtonLink } from '@/ui/button';
import { Notice } from '@/ui/card';
import { Dialog } from '@/ui/dialog';
import { BedDouble, Check, ChevronDown, CirclePlay, ExternalLink, Flag, House, Share2, Tour3d } from '@/ui/icons';
import { AdvertStrip, AdvertWide, type Advert } from '@/ui/public/advert';
import { Banner, type SiteBanner } from '@/ui/public/banner';
import { ShareDialog } from '@/ui/public/share-dialog';
import type { StarCount } from '@/ui/public/stars';
import { SiteShell } from '@/ui/public/site-shell';
import { TextArea } from '@/ui/text-area';
import { dayWords, hourWords, spanWords } from './days';
import { dollars, stayButton, type Shot } from './parts';
import { Friends, GuestsSay, Stars, type Said } from './reviews';
import { FreeNights, guestWords, Ticket, type Price, type Trip } from './ticket';
import { Walk, Whole } from './walk';

type Stay = { id: number; slug: string; name: string; place: string; kind: string | null; isRoom: boolean; about: string | null; guests: number; bedrooms: number | null; beds: number | null; baths: number | null; cars: number | null; bond: number | null; min_nights: number; asks_longer: boolean; pays: string | null; part: number | null; now_off: number | null; arrive: string; leave: string; house_rules: string | null; registration: string | null; from: number | null; paysWords: string | null; cancelWords: string | null; site: string | null; video: string | null; tour: string | null; status: string };
type Props = { stay: Stay; special: { name: string; words: string }[]; features: { group: string; names: string[] }[]; photos: Shot[]; host: string; trip: Trip; price: Price | null; isFree: boolean; taken: string[]; weekends: { arrive: string; leave: string; nights: number; total: number }[]; map: MapSpec | null; near: { lat: number; lng: number } | null; terms: string[]; wrong: Record<string, string>; stars: StarCount; friends: string[]; reviews: Said[]; signedIn: boolean; whyReview: Record<string, string>; canPay: boolean; isMine: boolean; isStaff: boolean; adverts: Record<number, Advert>; others: { isFree: boolean; stays: { slug: string; name: string; place: string; photo: string | null; price: number | null; isWhole: boolean }[] }; banners: Partial<Record<'middle' | 'side', SiteBanner>> };

const colours = ['bg-stay text-white', 'bg-[#1e7f50] text-white', 'bg-[#0b5fd6] text-white', 'bg-[#f4a322] text-ink'];
const box = 'mx-auto w-full max-w-6xl px-4 md:px-8';
const Title = ({ children }: { children: ReactNode }) => <h2 className="mb-3 text-2xl font-bold sm:text-[1.7rem]">{children}</h2>;
const many = (count: number | null, one: string, more = `${one}s`) => (count ? `${count} ${count === 1 ? one : more}` : null);

/** The page of a stay. It looks like a travel ticket and not like a home for sale, so nobody mixes them up. */
export default function StayPage({ stay, special, features, photos, host, trip, price, isFree, taken, weekends, map, near, terms, wrong, stars, friends, reviews, signedIn, whyReview, canPay, isMine, isStaff, adverts, banners, others }: Props) {
    const [booking, setBooking] = useState(false);
    const [went, setWent] = useState(false);
    const [sharing, setSharing] = useState(false);
    const [look, setLook] = useState<number | null>(null);
    const [allOpen, setAllOpen] = useState(false);
    const nights = new Set(taken);
    const facts = [stay.isRoom ? `A room in a ${stay.kind?.toLowerCase()}` : `Whole ${stay.kind?.toLowerCase()}`, guestWords(stay.guests), many(stay.bedrooms, 'bedroom'), many(stay.beds, 'bed'), many(stay.baths, 'bathroom'), many(stay.cars, 'car')].filter(Boolean).join(', ');
    const book = `Book with ${host}`;
    const start = (pay: boolean) => `/trips/new?${new URLSearchParams({ stay: stay.slug, arrive: trip.arrive ?? '', leave: trip.leave ?? '', guests: String(trip.guests), ...(pay ? { pay: '1' } : {}) })}`;
    const count = features.reduce((sum, one) => sum + one.names.length, 0);
    return (
        <SiteShell title={`${stay.name}, ${stay.place}`}>
            {stay.status !== 'live' && <div className={`${box} pt-4`}><Notice tone="warn">{isMine ? 'Only you see this page now.' : 'Only SRE and the owner see this page now.'} {isMine && <Link href={`/host/stays/${stay.id}`} className="font-semibold underline">Back to my stay</Link>}</Notice></div>}
            <div className="relative bg-strip">
                {photos.length > 0 ? <button type="button" aria-label="Look at the photos" onClick={() => setLook(0)} className="block w-full"><img src={photos[0]?.l} alt={stay.name} fetchPriority="high" className="aspect-4/3 w-full object-cover sm:aspect-video lg:aspect-auto lg:h-[min(72vh,44rem)]" /></button> : <span className="grid aspect-3/1 place-items-center text-white"><BedDouble size={70} aria-hidden /></span>}
                <div className="pointer-events-none absolute inset-0 bg-[linear-gradient(transparent_45%,rgb(11_18_32/0.85))] max-md:hidden" />
                <div className="pointer-events-none absolute inset-x-0 bottom-24 max-md:hidden"><div className={`${box} flex items-end justify-between gap-6 text-white`}><Name stay={stay} facts={facts} /><Friends names={friends} /></div></div>
            </div>
            <div className={`${box} relative z-10 md:-mt-16`}>
                <div className="py-4 md:hidden"><Name stay={stay} facts={facts} />{friends.length > 0 && <p className="mt-2"><Friends names={friends} /></p>}</div>
                <Ticket trip={trip} price={price} from={stay.from} arriveAt={stay.arrive} leaveAt={stay.leave} most={stay.guests} leastNights={stay.min_nights} asksLonger={stay.asks_longer} taken={nights} isFree={isFree} button={book} onBook={() => setBooking(true)} />
                <div className="mt-3 flex flex-wrap items-center gap-x-5"><button type="button" onClick={() => setSharing(true)} className="inline-flex min-h-11 items-center gap-2 font-semibold text-stay-dark hover:underline"><Share2 size={18} aria-hidden />Share</button>{stars && <Stars stars={stars} />}<p className="text-ink-soft">You book and pay with the owner. SRE only advertises this home.</p></div>
            </div>
            <div className={`${box} grid gap-12 py-9 md:py-12`}>
                {photos.length > 0 && <section><Walk photos={photos} last={adverts[6]} /></section>}
                {adverts[2] ? <AdvertStrip advert={adverts[2]} green /> : banners.middle && <Banner banner={banners.middle} />}
                <div className="grid gap-12 lg:grid-cols-[1.15fr_1fr] lg:gap-10">
                    <div className="grid min-w-0 content-start gap-10">
                        {special.length > 0 && <section><Title>Why people come here</Title><ul className="grid grid-cols-2 gap-3">{special.map((one, index) => <li key={one.name} className={`relative overflow-hidden rounded-3xl p-4 sm:p-5 ${colours[index]}`}><House size={84} aria-hidden className="absolute -right-4 -bottom-5 opacity-20" /><strong className="relative block text-lg leading-tight sm:text-xl">{one.name}</strong><span className="relative">{one.words}</span></li>)}</ul></section>}
                        {stay.about && <section><Title>About the home</Title><p className="text-lg whitespace-pre-line">{stay.about}</p><div className="mt-3 flex flex-wrap gap-3">{stay.video && <Out href={stay.video} sign={<CirclePlay size={20} aria-hidden />}>Watch the video</Out>}{stay.tour && <Out href={stay.tour} sign={<Tour3d size={20} aria-hidden />}>Walk through online</Out>}</div></section>}
                        <section><Title>What it has</Title><ul className="flex flex-wrap gap-2.5">{features.flatMap((one) => one.names).slice(0, 12).map((name) => <li key={name} className="flex min-h-11 items-center gap-2 rounded-pill bg-stay-soft px-4 font-medium"><Check size={17} aria-hidden className="text-stay" />{name}</li>)}</ul>{count > 12 && <Button look="line" className="mt-4 rounded-2xl!" onClick={() => setAllOpen(true)}>All {count}</Button>}</section>
                    </div>
                    <div className="grid min-w-0 content-start gap-10">
                        {weekends.length > 0 && <section><Title>Next free weekends</Title><ul className="grid grid-cols-2 gap-3">{weekends.map((one) => <li key={one.arrive}><Link href={`/stays/${stay.slug}?arrive=${one.arrive}&leave=${one.leave}&guests=${trip.guests}`} preserveState className="block rounded-2xl border border-line-strong p-4 hover:border-stay hover:bg-stay-soft"><strong className="block text-lg leading-tight">{spanWords(one.arrive, one.leave)}</strong><span className="text-ink-soft">{many(one.nights, 'night')}, {dollars(one.total)}</span></Link></li>)}</ul></section>}
                        <section><Title>Good to know</Title><dl className="rounded-3xl border border-line px-5">{([['Arrive', `From ${hourWords(stay.arrive)}`], ['Leave', `By ${hourWords(stay.leave)}`], ['Shortest stay', many(stay.min_nights, 'night')], ['You pay', stay.pays === 'part' && stay.part ? `${stay.part}% to book, the rest before you arrive` : stay.pays === 'now' ? 'All when you book' : stay.paysWords], ['If you cancel', stay.cancelWords], ['Bond', stay.bond ? `${dollars(stay.bond)}. ${host} holds it and gives it back` : null], ['House rules', stay.house_rules]] as const).filter(([, words]) => words).map(([label, words]) => <div key={label} className="grid grid-cols-[8.5rem_1fr] gap-3 border-t border-line py-3 first:border-0"><dt className="text-ink-soft">{label}</dt><dd className="font-medium whitespace-pre-line">{words}</dd></div>)}</dl></section>
                        <AdvertWide advert={adverts[3]} />
                    </div>
                </div>
                {stay.status === 'live' && <section><Title>Free nights</Title><FreeNights trip={trip} price={price} taken={nights} isFree={isFree} leastNights={stay.min_nights} most={stay.guests} button={book} onBook={() => setBooking(true)} /></section>}
                <div className={map && near ? 'grid gap-10 lg:grid-cols-[1.9fr_1fr]' : ''}>
                    {map && near ? <section className="min-w-0"><Title>Where it is</Title><PlaceMap map={map} place={{ ...near, exact: false, around: 700 }} name={stay.place} tall="h-72 lg:h-100" /><p className="mt-2 text-ink-soft">Somewhere in the circle. You get the address after you book.</p></section> : null}
                    <div className={`grid min-w-0 content-start gap-6 ${map && near ? 'lg:pt-12' : 'md:grid-cols-2'}`}>
                        <section className="flex items-center gap-4 rounded-3xl bg-canvas p-5"><span className="grid size-14 shrink-0 place-items-center rounded-pill bg-stay text-2xl font-bold text-white">{host[0]}</span><p className="min-w-0"><strong className="block text-lg">{host} is the owner</strong><span className="block text-ink-soft">SRE looked at a paper for this home.</span>{stay.registration && <span className="block text-ink-soft">Registration number: {stay.registration}</span>}</p></section>
                        <AdvertWide advert={adverts[4]} />{(!adverts[3] || !adverts[4]) && <Banner square banner={banners.side} />}
                        {stay.status === 'live' && !isMine && !isStaff && <ReportStay id={stay.id} wrong={wrong} />}
                    </div>
                </div>
                {reviews.length > 0 && <section><Title>What guests say</Title><GuestsSay {...{ stars, reviews, host, signedIn }} why={whyReview} /></section>}
                {others.stays.length > 0 && <section><Title>{others.isFree ? 'Free on your days, near here' : `More homes of ${host}`}</Title><ul className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">{others.stays.map((one) => <li key={one.slug}><Link href={`/stays/${one.slug}?${new URLSearchParams({ ...(trip.arrive && trip.leave ? { arrive: trip.arrive, leave: trip.leave } : {}), guests: String(trip.guests) })}`} className="flex h-full items-center gap-4 rounded-3xl border border-line p-3 hover:border-stay hover:bg-stay-soft">{one.photo && <img src={one.photo} alt="" loading="lazy" className="h-22 w-30 shrink-0 rounded-2xl object-cover" />}<span className="min-w-0"><strong className="block leading-tight">{one.name}</strong><span className="block text-ink-soft">{one.place}</span>{one.price !== null && <span className="block font-medium">{one.isWhole ? `${dollars(one.price)} all in` : `from ${dollars(one.price)} a night`}</span>}</span></Link></li>)}</ul></section>}
                {adverts[1] && <AdvertStrip advert={adverts[1]} />}
            </div>
            <Dialog title={book} open={booking} onClose={() => setBooking(false)}>
                {trip.arrive && trip.leave && <div className="rounded-2xl bg-stay-soft p-4"><strong className="block text-lg">{dayWords(trip.arrive)} to {dayWords(trip.leave)}</strong><span>{many(trip.nights, 'night')}, {guestWords(trip.guests)}</span>{price && <dl className="mt-2 border-t border-stay/20 pt-2">{([[`${many(trip.nights, 'night')}`, price.nights], ['Cleaning', price.cleaning], ['Off for paying now', -price.off]] as const).filter(([, sum]) => sum !== 0).map(([label, sum]) => <div key={label} className="flex justify-between"><dt>{label}</dt><dd>{sum < 0 ? '−' : ''}{dollars(Math.abs(sum))}</dd></div>)}<div className="flex justify-between text-lg font-bold"><dt>All in</dt><dd>{dollars(price.total)}</dd></div>{price.now !== null && <div className="flex justify-between font-medium"><dt>To book now</dt><dd>{dollars(price.now)}</dd></div>}</dl>}</div>}
                <p className="mt-4"><strong>You book and pay with {host},</strong> not with SRE. {stay.cancelWords && <>If you cancel: {stay.cancelWords.charAt(0).toLowerCase() + stay.cancelWords.slice(1)}.</>}</p>
                <details className="group mt-3 rounded-2xl border border-line px-4"><summary className="flex min-h-12 cursor-pointer items-center justify-between font-semibold">What you agree to<ChevronDown size={18} aria-hidden className="transition group-open:rotate-180" /></summary><ol className="list-decimal space-y-2 pb-4 pl-5">{terms.map((one) => <li key={one}>{one}</li>)}</ol></details>
                {canPay && price && <><ButtonLink look="search" href={start(true)} className="mt-5 min-h-13 w-full rounded-2xl! text-lg">Book and pay {dollars(price.now ?? price.total)}</ButtonLink><p className="mt-2 text-center text-ink-soft">You pay {host}, on the secure page of Stripe.</p></>}
                {went ? <div className="mt-5 rounded-2xl bg-stay-soft p-4 text-center"><p className="text-lg font-bold">Did you book it with {host}?</p><p className="mt-1">Tell us, and you get the address, the way there and a chat with {host}.</p><ButtonLink href={start(false)} className={`${stayButton} mt-3 w-full text-lg`}>Yes, I booked it</ButtonLink><button type="button" onClick={() => setWent(false)} className="mt-1 min-h-11 font-medium text-stay-dark hover:underline">Not yet</button></div> : <>
                <a onClick={() => setTimeout(() => setWent(true), 600)} href={`/stays/${stay.slug}/go?to=book`} target="_blank" rel="noopener nofollow" className={`mt-5 flex min-h-13 w-full items-center justify-center gap-2 rounded-2xl px-5 text-lg font-semibold ${canPay ? 'border border-line-strong hover:bg-canvas' : 'bg-[#e60000] text-white hover:bg-[#c00000] hover:text-white'}`}>{canPay ? 'Or go' : 'Go'} to {host}’s page<ExternalLink size={19} aria-hidden /></a>
                {stay.site && <p className="mt-2 text-center text-ink-soft">It opens {stay.site}. Choose the same days there.</p>}<p className="text-center"><Link href={start(false)} className="inline-flex min-h-11 items-center font-medium text-stay-dark hover:underline">I booked this already</Link></p></>}
            </Dialog>
            <Dialog title="What it has" open={allOpen} onClose={() => setAllOpen(false)}>{features.map((one) => <section key={one.group} className="mb-5"><h3 className="mb-1.5 text-lg font-bold">{one.group}</h3><ul className="grid gap-x-4 sm:grid-cols-2">{one.names.map((name) => <li key={name} className="flex items-center gap-2 py-1"><Check size={17} aria-hidden className="text-stay" />{name}</li>)}</ul></section>)}</Dialog>
            <ShareDialog open={sharing} onClose={() => setSharing(false)} path={`/stays/${stay.slug}`} title={`${stay.name}, ${stay.place}`} card={{ photo: photos[0]?.s ?? null, price: stay.from === null ? '' : `From ${dollars(stay.from)} a night`, line: `${guestWords(stay.guests)}, ${many(stay.bedrooms, 'bedroom') ?? stay.kind}` }} />
            {look !== null && <Whole photos={photos} start={look} close={() => setLook(null)} />}
        </SiteShell>
    );
}

const Name = ({ stay, facts }: { stay: Stay; facts: string }) => <div className="min-w-0"><span className="inline-flex items-center gap-2 rounded-pill bg-stay px-3.5 py-1 font-semibold text-white"><BedDouble size={17} aria-hidden />{stay.place}</span><h1 className="mt-2 text-3xl font-bold md:text-5xl">{stay.name}</h1><p className="mt-1 text-lg max-md:text-ink-soft">{facts}</p></div>;
const Out = ({ href, sign, children }: { href: string; sign: ReactNode; children: ReactNode }) => <a href={href} target="_blank" rel="noopener noreferrer nofollow" className="inline-flex min-h-12 items-center gap-2 rounded-2xl border border-line-strong px-5 font-semibold hover:bg-canvas">{sign}{children}</a>;

/** A quiet link at the end. A person at SRE reads each report. */
function ReportStay({ id, wrong }: { id: number; wrong: Record<string, string> }) {
    const [open, setOpen] = useState(false);
    const [form, setForm] = useState({ why: '', words: '', company_url: '' });
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [state, setState] = useState<'new' | 'busy' | 'sent'>('new');
    const send = async (event: FormEvent) => { event.preventDefault(); setState('busy'); const answer = await sendForm(`/report/stay/${id}`, form); if (answer.ok) setState('sent'); else { setErrors(answer.errors); setState('new'); } };
    return (
        <>
            <button type="button" onClick={() => setOpen(true)} className="inline-flex min-h-11 items-center gap-2 justify-self-start font-medium text-ink-soft hover:underline"><Flag size={18} aria-hidden />Report this stay</button>
            <Dialog title="Report this stay" open={open} onClose={() => setOpen(false)}>{state === 'sent' ? <div role="status"><p>Thank you. A person at SRE looks at it.</p><Button className="mt-5 w-full" onClick={() => setOpen(false)}>Done</Button></div> : (
                <form onSubmit={send} className="space-y-4">
                    <fieldset><legend className="mb-2 font-medium">What is wrong?</legend><div className="space-y-2">{Object.entries(wrong).map(([key, label]) => <label key={key} className="flex min-h-11 cursor-pointer items-center gap-3 rounded-control border border-line px-3.5 py-2 has-checked:border-stay has-checked:bg-stay-soft"><input type="radio" name="why" checked={form.why === key} onChange={() => setForm({ ...form, why: key })} className="size-5 shrink-0 accent-stay" />{label}</label>)}</div>{errors.why && <p role="alert" className="mt-1.5 text-sm font-medium text-bad">{errors.why}</p>}</fieldset>
                    <TextArea label="Tell us more" rows={2} maxLength={1000} value={form.words} onChange={(event) => setForm({ ...form, words: event.target.value })} error={errors.words} />
                    <div aria-hidden className="absolute -left-[9999px]"><label>Leave this empty<input tabIndex={-1} autoComplete="off" value={form.company_url} onChange={(event) => setForm({ ...form, company_url: event.target.value })} /></label></div>
                    {errors.form && <p role="alert" className="font-medium text-bad">{errors.form}</p>}
                    <p className="text-ink-soft">Did you pay someone? Call your bank at once.</p>
                    <Button type="submit" busy={state === 'busy'} className="w-full">Send to SRE</Button>
                </form>
            )}</Dialog>
        </>
    );
}

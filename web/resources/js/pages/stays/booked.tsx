import { Link, router, useForm } from '@inertiajs/react';
import { useEffect } from 'react';
import { Button, ButtonLink } from '@/ui/button';
import { SiteShell } from '@/ui/public/site-shell';
import { ArrowLeft } from '@/ui/icons';
import { dayWords, hourWords } from './days';
import { dollars } from './parts';
import { guestWords, type Price, type Trip } from './ticket';

type Way = 'card' | 'home';
type Props = {
    stay: { slug: string; name: string; place: string; photo: string | null; host: string; rules: string | null; keeps: boolean; cancelWords: string | null; arrive: string; leave: string };
    trip: Trip; price: Price | null; isFree: boolean; terms: string[]; ways: Record<Way, boolean>; way: Way; part: number | null; hours: number; signedIn: boolean;
};

/** The one page to book: the days, the whole price, how to pay, and one button. */
export default function Booked({ stay, trip, price, isFree, terms, ways, way, part, hours, signedIn }: Props) {
    const first: Way = ways[way] ? way : ways.card ? 'card' : 'home';
    const form = useForm<{ stay: string; arrive: string | null; leave: string | null; guests: number; agree: boolean; way: Way; trip?: string }>({ stay: stay.slug, arrive: trip.arrive, leave: trip.leave, guests: trip.guests, agree: false, way: first });
    const days = { arrive: trip.arrive ?? '', leave: trip.leave ?? '', guests: String(trip.guests) };
    const door = `/trips/in?${new URLSearchParams({ stay: stay.slug, ...days, way: form.data.way })}`;
    const byCard = form.data.way === 'card' && price !== null && price.now !== null;
    const send = () => { form.transform((data) => ({ ...data, pay: data.way === 'card' }) as typeof data); form.post('/trips', { preserveScroll: true }); };
    // The browser may keep this page while Stripe is open. Coming back, we ask the server again, and the nights are free.
    useEffect(() => {
        const back = (event: PageTransitionEvent) => { if (event.persisted) router.reload(); };
        window.addEventListener('pageshow', back);
        return () => window.removeEventListener('pageshow', back);
    }, []);
    const choices = ([
        ['card', part === null ? `Pay ${dollars(price?.now ?? 0)} now by card` : `Pay ${dollars(price?.now ?? 0)} now by card, the rest at the property`, `You are booked at once.${price && price.off > 0 ? ` You save ${dollars(price.off)}.` : ''}`],
        ['home', price ? `Pay ${dollars(price.total)} at the property` : 'Pay at the property', `${stay.host} says yes or no in ${hours} hours. We keep the nights for you.`],
    ] as const).filter(([key]) => ways[key]);
    return (
        <SiteShell title={`Book ${stay.name}`}>
            <div className="bg-canvas"><div className="mx-auto w-full max-w-5xl px-4 py-6 md:py-10">
                <Link href={`/stays/${stay.slug}?${new URLSearchParams(days)}`} className="mb-3 inline-flex min-h-11 items-center gap-2 font-medium text-stay-dark hover:underline"><ArrowLeft size={18} aria-hidden />Back to the home</Link>
                <form onSubmit={(event) => { event.preventDefault(); send(); }} className="grid overflow-hidden rounded-3xl bg-surface shadow-[0_14px_40px_rgb(19_37_68/0.13)] md:grid-cols-[1fr_1.3fr]">
                    <div className="bg-stay-soft">{stay.photo && <img src={stay.photo} alt="" className="aspect-3/2 w-full object-cover" />}<div className="p-5">
                        <h1 className="text-2xl leading-tight font-bold">{stay.name}</h1><p>{stay.place}</p>
                        <dl className="mt-4 grid grid-cols-2 gap-3"><div><dt className="text-sm text-ink-soft">You arrive</dt><dd className="text-lg font-bold">{trip.arrive && dayWords(trip.arrive)}</dd><dd className="text-sm">from {hourWords(stay.arrive)}</dd></div><div><dt className="text-sm text-ink-soft">You leave</dt><dd className="text-lg font-bold">{trip.leave && dayWords(trip.leave)}</dd><dd className="text-sm">by {hourWords(stay.leave)}</dd></div></dl>
                        <p className="mt-3">{trip.nights} {trip.nights === 1 ? 'night' : 'nights'}, {guestWords(trip.guests)}</p>
                        {price ? <dl className="mt-3 border-t border-stay/20 pt-3">{([[`${trip.nights} ${trip.nights === 1 ? 'night' : 'nights'}`, price.nights], ['Cleaning', price.cleaning], ['Off for paying now', byCard ? -price.off : 0]] as const).filter(([, sum]) => sum !== 0).map(([label, sum]) => <div key={label} className="flex justify-between"><dt>{label}</dt><dd>{sum < 0 ? '−' : ''}{dollars(Math.abs(sum))}</dd></div>)}<div className="flex justify-between text-xl font-bold"><dt>All in</dt><dd>{dollars(price.total - (byCard ? price.off : 0))}</dd></div></dl> : <p className="mt-3 border-t border-stay/20 pt-3">{stay.host} tells you the price for so many nights in the chat. You can still cancel.</p>}
                    </div></div>
                    <div className="p-5 sm:p-7">
                        {!isFree && !form.errors.trip && <p className="mb-4 rounded-2xl bg-warn-soft p-3 text-warn">Some of these nights are taken. Please go back and choose other days.</p>}
                        <fieldset><legend className="mb-2.5 text-xl font-bold">How do you pay?</legend><div className="grid gap-2.5">{choices.map(([key, title, words]) => <label key={key} className="flex cursor-pointer items-start gap-3 rounded-2xl border border-line-strong p-4 has-checked:border-stay has-checked:bg-stay-soft has-focus-visible:outline-3 has-focus-visible:outline-stay"><input type="radio" name="way" aria-label={title} checked={form.data.way === key} onChange={() => form.setData('way', key)} className="mt-0.5 size-6 shrink-0 accent-stay" /><span><strong className="block text-lg leading-snug">{title}</strong><span className="text-ink-soft">{words}</span></span></label>)}</div></fieldset>
                        <h2 className="mt-5 font-bold">The rules of {stay.host}</h2><ul className="mt-1.5 list-disc space-y-1 pl-5">{stay.cancelWords && <li>If you cancel: {stay.cancelWords.charAt(0).toLowerCase() + stay.cancelWords.slice(1)}</li>}{stay.keeps ? <li>If you do not come: nothing that you paid by card goes back</li> : <li>If you do not come: the rule above counts too</li>}{stay.rules && <li className="whitespace-pre-line">{stay.rules}</li>}</ul>
                        <p className="mt-4 rounded-2xl border-2 border-stay/25 bg-stay-soft p-3.5"><strong>SRE only advertises this property.</strong> Your booking, your money and any refund are between you and {stay.host}. SRE does not own, manage, insure or guard it.</p>
                        <details className="mt-3"><summary className="inline-flex min-h-11 cursor-pointer items-center font-semibold text-stay-dark">What you agree to</summary><ol className="list-decimal space-y-1.5 rounded-2xl bg-canvas p-4 pl-9">{terms.map((one) => <li key={one}>{one}</li>)}</ol></details>
                        {signedIn ? <>
                            <label className="mt-2 flex min-h-11 cursor-pointer items-start gap-3"><input type="checkbox" checked={form.data.agree} onChange={(event) => form.setData('agree', event.target.checked)} className="mt-0.5 size-6 shrink-0 accent-stay" /><span>I read the rules and what I agree to. I say yes to both.</span></label>
                            {(form.errors.agree ?? form.errors.trip) && <p role="alert" className="mt-2 font-medium text-bad">{form.errors.agree ?? form.errors.trip}</p>}
                            <Button type="submit" look="search" busy={form.processing} disabled={!isFree} className="mt-4 min-h-13 w-full rounded-2xl! text-lg">{byCard ? `Pay ${dollars(price.now ?? 0)}` : 'Book'}</Button>
                            <p className="mt-2 text-center text-ink-soft">{byCard ? `On the secure page of Stripe. The money goes to ${stay.host}.` : 'You pay nothing now.'}</p>
                        </> : <><ButtonLink look="search" href={`${door}&new=1`} className="mt-4 min-h-13 w-full rounded-2xl! text-lg">Go on</ButtonLink><p className="mt-2 text-center text-ink-soft">You need a name and an email. Then you are back here.</p><p className="text-center">Have an account? <Link href={door} className="inline-flex min-h-11 items-center font-semibold text-stay-dark hover:underline">Sign in</Link></p></>}
                    </div>
                </form>
            </div></div>
        </SiteShell>
    );
}

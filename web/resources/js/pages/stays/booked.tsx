import { Link, useForm } from '@inertiajs/react';
import { Button } from '@/ui/button';
import { SiteShell } from '@/ui/public/site-shell';
import { ArrowLeft } from '@/ui/icons';
import { dayWords, hourWords } from './days';
import { dollars, stayButton } from './parts';
import { guestWords, type Price, type Trip } from './ticket';

type Props = { stay: { slug: string; name: string; place: string; photo: string | null; host: string; rules: string | null; cancelWords: string | null; arrive: string; leave: string }; trip: Trip; price: Price | null; isFree: boolean; terms: string[]; canPay: boolean };

/** The last step of a guest: "I booked this", or on to the payment page of the owner. */
export default function Booked({ stay, trip, price, isFree, terms, canPay }: Props) {
    const form = useForm<{ stay: string; arrive: string | null; leave: string | null; guests: number; agree: boolean; pay: boolean; trip?: string }>({ stay: stay.slug, arrive: trip.arrive, leave: trip.leave, guests: trip.guests, agree: false, pay: canPay });
    const back = `/stays/${stay.slug}?arrive=${trip.arrive}&leave=${trip.leave}&guests=${trip.guests}`;
    const sum = price ? (price.now ?? price.total) : null;
    return (
        <SiteShell title={canPay ? 'Book and pay' : 'I booked this'}>
            <div className="bg-canvas"><div className="mx-auto w-full max-w-4xl px-4 py-6 md:py-10">
                <Link href={back} className="mb-3 inline-flex min-h-11 items-center gap-2 font-medium text-stay-dark hover:underline"><ArrowLeft size={18} aria-hidden />Back to the home</Link>
                <form onSubmit={(event) => { event.preventDefault(); form.post('/trips', { preserveScroll: true }); }} className="grid overflow-hidden rounded-3xl bg-surface shadow-[0_14px_40px_rgb(19_37_68/0.13)] md:grid-cols-[1fr_1.3fr]">
                    <div className="bg-stay-soft">{stay.photo && <img src={stay.photo} alt="" className="aspect-3/2 w-full object-cover" />}<div className="p-5"><h1 className="text-2xl leading-tight font-bold">{stay.name}</h1><p>{stay.place}</p><dl className="mt-4 grid grid-cols-2 gap-3"><div><dt className="text-sm text-ink-soft">You arrive</dt><dd className="text-lg font-bold">{trip.arrive && dayWords(trip.arrive)}</dd><dd className="text-sm">from {hourWords(stay.arrive)}</dd></div><div><dt className="text-sm text-ink-soft">You leave</dt><dd className="text-lg font-bold">{trip.leave && dayWords(trip.leave)}</dd><dd className="text-sm">by {hourWords(stay.leave)}</dd></div></dl><p className="mt-3">{trip.nights} {trip.nights === 1 ? 'night' : 'nights'}, {guestWords(trip.guests)}{price && <>, <strong>{dollars(price.total)}</strong> all in</>}</p></div></div>
                    <div className="p-5 sm:p-7">
                        <h2 className="text-xl font-bold">{canPay ? `Pay ${stay.host}` : `Did you book with ${stay.host}?`}</h2>
                        <p className="mt-1">{canPay ? <>You pay {sum !== null && dollars(sum)} to {stay.host}, on the secure page of Stripe. After that you come back here by yourself.</> : <>We ask {stay.host}. With a yes you get the address, the way there and a chat.</>}</p>
                        {!isFree && !form.errors.trip && <p className="mt-3 rounded-2xl bg-warn-soft p-3 text-warn">Some of these nights are taken on SRE.</p>}
                        <h3 className="mt-5 font-bold">The rules of {stay.host}</h3><ul className="mt-1.5 list-disc space-y-1 pl-5">{stay.cancelWords && <li>If you cancel: {stay.cancelWords.charAt(0).toLowerCase() + stay.cancelWords.slice(1)}</li>}{stay.rules && <li className="whitespace-pre-line">{stay.rules}</li>}</ul>
                        <h3 className="mt-5 font-bold">What you agree to</h3><ol className="mt-1.5 max-h-48 list-decimal space-y-1.5 overflow-y-auto rounded-2xl bg-canvas p-4 pl-9">{terms.map((one) => <li key={one}>{one}</li>)}</ol>
                        <label className="mt-4 flex min-h-11 cursor-pointer items-start gap-3"><input type="checkbox" checked={form.data.agree} onChange={(event) => form.setData('agree', event.target.checked)} className="mt-0.5 size-6 shrink-0 accent-stay" /><span>I read this and agree.</span></label>
                        {(form.errors.agree ?? form.errors.trip) && <p role="alert" className="mt-2 font-medium text-bad">{form.errors.agree ?? form.errors.trip}</p>}
                        <Button type="submit" look={canPay ? 'search' : 'action'} busy={form.processing} className={canPay ? 'mt-4 min-h-13 w-full rounded-2xl! text-lg' : `${stayButton} mt-4 w-full text-lg`}>{canPay ? `Go on and pay ${sum === null ? '' : dollars(sum)}` : 'Yes, I booked this'}</Button>
                    </div>
                </form>
            </div></div>
        </SiteShell>
    );
}

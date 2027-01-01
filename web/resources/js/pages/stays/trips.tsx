import { Head, Link, router } from '@inertiajs/react';
import { Button } from '@/ui/button';
import { BedDouble, Luggage } from '@/ui/icons';
import { spanWords } from './days';
import { dollars, StayHead } from './parts';
import { guestWords } from './ticket';

type One = { id: number; slug: string; name: string; place: string; photo: string | null; price: number | null; guests: number | null; bedrooms: number | null };
export type TripCard = { id: number; name: string; place: string; photo: string | null; host: string; arrive: string; leave: string; nights: number; guests: number; total: number | null; status: 'asked' | 'confirmed' | 'refused' | 'cancelled' | 'missed'; left: number };
/** Where a trip stands, in a few words. */
export const tripWords = (one: TripCard, today: string) => one.status === 'asked' ? `Waits for ${one.host}` : one.status === 'refused' ? 'Not booked' : one.status === 'cancelled' ? 'Cancelled' : one.status === 'missed' ? 'You did not come' : one.leave < today ? 'You were there' : one.arrive <= today ? 'You are there now' : one.left === 1 ? 'Tomorrow you go' : `You are booked, ${one.left} days to go`;

/** The first page of a guest: the trips, and new places. */
export default function Trips({ firstName, today, trips, stays, isHost }: { firstName: string; today: string; trips: TripCard[]; stays: One[]; isHost: boolean }) {
    const next = trips.filter((one) => (one.status === 'confirmed' || one.status === 'asked') && one.leave >= today).sort((a, b) => a.arrive.localeCompare(b.arrive));
    const before = trips.filter((one) => !next.includes(one));
    return (
        <>
            <Head title="My trips" />
            <StayHead title={`Where to next, ${firstName}?`} action={<Link href="/stays" className="grid min-h-12 place-items-center rounded-2xl bg-white px-5 font-semibold text-stay-dark hover:bg-stay-soft max-sm:w-full">Find a stay</Link>}>Everything you booked, in one place.</StayHead>
            {next.length > 0 ? <ul className="mb-8 grid gap-4">{next.map((one) => <li key={one.id}><Link href={`/trips/${one.id}`} className="grid overflow-hidden rounded-3xl bg-surface shadow-[0_6px_24px_rgb(19_37_68/0.1)] transition hover:shadow-lg sm:grid-cols-[17rem_1fr]">{one.photo && <img src={one.photo} alt="" className="aspect-3/2 w-full object-cover sm:h-full" />}<span className="block p-5"><span className={`block font-bold ${one.status === 'confirmed' ? 'text-good' : 'text-stay-dark'}`}>{tripWords(one, today)}</span><strong className="mt-1 block text-2xl leading-tight">{one.name}</strong><span className="mt-1 block text-ink-soft">{one.place}</span><span className="mt-3 block border-t-2 border-dashed border-line-strong pt-3 text-lg font-semibold">{spanWords(one.arrive, one.leave)}, {guestWords(one.guests)}</span></span></Link></li>)}</ul>
                : <section className="mb-7 flex flex-wrap items-center gap-4 rounded-2xl bg-surface p-5 shadow-sm"><span className="grid size-13 place-items-center rounded-2xl bg-stay-soft text-stay"><Luggage size={27} aria-hidden /></span><p className="min-w-0 flex-1 basis-52"><strong className="block text-lg">No trip yet</strong><span className="text-ink-soft">What you book stands here, with the way there and the house rules.</span></p></section>}
            {before.length > 0 && <section className="mb-8"><h2 className="mb-3 text-2xl font-bold">Before</h2><ul className="grid gap-3 sm:grid-cols-2">{before.map((one) => <li key={one.id}><Link href={`/trips/${one.id}`} className="flex items-center gap-4 rounded-2xl bg-surface p-3 shadow-sm ring-1 ring-line hover:shadow-md">{one.photo && <img src={one.photo} alt="" loading="lazy" className="h-18 w-26 shrink-0 rounded-xl object-cover" />}<span className="min-w-0"><strong className="block leading-tight">{one.name}</strong><span className="block text-ink-soft">{spanWords(one.arrive, one.leave)}</span><span className="block text-sm font-medium">{tripWords(one, today)}</span></span></Link></li>)}</ul></section>}
            {stays.length > 0 && <><h2 className="mb-3 text-2xl font-bold">New places</h2><ul className="grid gap-5 sm:grid-cols-2 xl:grid-cols-3">{stays.map((one) => <li key={one.id}><Link href={`/stays/${one.slug}`} className="block h-full overflow-hidden rounded-2xl bg-surface shadow-sm ring-1 ring-line transition hover:shadow-lg">
                {one.photo ? <img src={one.photo} alt="" loading="lazy" className="aspect-3/2 w-full object-cover" /> : <span className="grid aspect-3/2 w-full place-items-center bg-stay-soft text-stay"><BedDouble size={46} aria-hidden /></span>}
                <span className="block p-4"><strong className="block text-lg leading-tight">{one.name}</strong><span className="block text-ink-soft">{[one.place, one.guests && `${one.guests} guests`, one.bedrooms && `${one.bedrooms} ${one.bedrooms === 1 ? 'bedroom' : 'bedrooms'}`].filter(Boolean).join(', ')}</span>{one.price && <span className="mt-1.5 block">from <strong className="text-xl">{dollars(one.price)}</strong> a night</span>}</span>
            </Link></li>)}</ul></>}
            {!isHost && <section className="mt-8 flex flex-wrap items-center justify-between gap-4 rounded-2xl bg-stay-soft p-5"><p className="min-w-0 flex-1 basis-60"><strong className="block text-lg">Do you have a holiday home?</strong>Show it here. Guests book here, and you keep the whole booking.</p><Button className="bg-stay! hover:bg-stay-dark! max-sm:w-full" onClick={() => router.post('/roles', { role: 'host' })}>List my place</Button></section>}
        </>
    );
}

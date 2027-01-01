import { Head, Link, router } from '@inertiajs/react';
import { Button } from '@/ui/button';
import { BedDouble, Luggage } from '@/ui/icons';
import { dollars, StayHead } from './parts';

type One = { id: number; slug: string; name: string; place: string; photo: string | null; price: number | null; guests: number | null; bedrooms: number | null };

/** The first page of a guest: the trips, and new places. */
export default function Trips({ firstName, stays, isHost }: { firstName: string; stays: One[]; isHost: boolean }) {
    return (
        <>
            <Head title="My trips" />
            <StayHead title={`Where to next, ${firstName}?`}>You book with the owner of each home.</StayHead>
            <section className="mb-7 flex flex-wrap items-center gap-4 rounded-2xl bg-surface p-5 shadow-sm"><span className="grid size-13 place-items-center rounded-2xl bg-stay-soft text-stay"><Luggage size={27} aria-hidden /></span><p className="min-w-0 flex-1 basis-52"><strong className="block text-lg">No trip yet</strong><span className="text-ink-soft">What you book stands here, with the way there and the house rules.</span></p></section>
            {stays.length > 0 && <><h2 className="mb-3 text-2xl font-bold">New places</h2><ul className="grid gap-5 sm:grid-cols-2 xl:grid-cols-3">{stays.map((one) => <li key={one.id}><Link href={`/stays/${one.slug}`} className="block h-full overflow-hidden rounded-2xl bg-surface shadow-sm ring-1 ring-line transition hover:shadow-lg">
                {one.photo ? <img src={one.photo} alt="" loading="lazy" className="aspect-3/2 w-full object-cover" /> : <span className="grid aspect-3/2 w-full place-items-center bg-stay-soft text-stay"><BedDouble size={46} aria-hidden /></span>}
                <div className="p-4"><strong className="block text-lg leading-tight">{one.name}</strong><p className="text-ink-soft">{[one.place, one.guests && `${one.guests} guests`, one.bedrooms && `${one.bedrooms} ${one.bedrooms === 1 ? 'bedroom' : 'bedrooms'}`].filter(Boolean).join(', ')}</p>{one.price && <p className="mt-1.5">from <strong className="text-xl">{dollars(one.price)}</strong> a night</p>}</div>
            </Link></li>)}</ul></>}
            {!isHost && <section className="mt-8 flex flex-wrap items-center justify-between gap-4 rounded-2xl bg-stay-soft p-5"><p className="min-w-0 flex-1 basis-60"><strong className="block text-lg">Do you have a holiday home?</strong>Show it here. Guests book with you, and you keep the whole booking.</p><Button className="bg-stay! hover:bg-stay-dark! max-sm:w-full" onClick={() => router.post('/roles', { role: 'host' })}>List my place</Button></section>}
        </>
    );
}

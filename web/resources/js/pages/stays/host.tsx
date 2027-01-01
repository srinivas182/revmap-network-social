import { Head, Link, router } from '@inertiajs/react';
import { formatNumber } from '@/lib/format';
import { Button } from '@/ui/button';
import { Badge } from '@/ui/card';
import { BedDouble, Camera, ExternalLink, Plus, Wallet } from '@/ui/icons';
import { dollars, StayHead, statusWords, type Status } from './parts';

type One = { id: number; name: string; place: string | null; status: Status; photo: string | null; price: number | null; guests: number | null; left: number; reason: string | null; newLink: boolean };

/** The homes of one owner. */
export default function Host({ firstName, stays }: { firstName: string; stays: One[] }) {
    const add = () => router.post('/host/stays');
    return (
        <>
            <Head title="My stays" />
            <StayHead title={`Hello, ${firstName}`} action={stays.length > 0 && <Button look="line" className="min-h-12 rounded-2xl border-0 max-sm:w-full" onClick={add}><Plus size={20} aria-hidden />Add a stay</Button>}>{stays.length === 0 ? 'Show your holiday home to people who look for one.' : `${stays.filter((one) => one.status === 'live').length} on the site`}</StayHead>
            {stays.length === 0 ? (
                <section className="rounded-3xl bg-surface p-6 text-center shadow-sm sm:p-10">
                    <span className="mx-auto grid size-18 place-items-center rounded-3xl bg-stay-soft text-stay"><BedDouble size={38} aria-hidden /></span>
                    <h2 className="mt-4 text-2xl font-bold">Add your first stay</h2>
                    <ul className="mx-auto mt-6 grid max-w-3xl gap-3 text-left sm:grid-cols-3">{([[Camera, 'Add photos and facts', 'Room by room. It takes about ten minutes.'], [ExternalLink, 'Guests come to you', 'They book here, and pay you at the property or by card.'], [Wallet, 'No commission', 'You keep the whole booking.']] as const).map(([Sign, title, words]) => <li key={title} className="rounded-2xl bg-canvas p-4"><Sign size={24} aria-hidden className="text-stay" /><strong className="mt-2 block text-lg">{title}</strong><span className="text-ink-soft">{words}</span></li>)}</ul>
                    <Button className="mt-6 min-h-13 rounded-2xl! bg-stay! text-lg hover:bg-stay-dark! max-sm:w-full sm:px-8" onClick={add}><Plus size={20} aria-hidden />Add a stay</Button>
                </section>
            ) : <ul className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">{stays.map((one) => <li key={one.id}><Link href={`/host/stays/${one.id}`} className="block h-full overflow-hidden rounded-2xl bg-surface shadow-sm ring-1 ring-line transition hover:shadow-lg">
                {one.photo ? <img src={one.photo} alt="" loading="lazy" className="aspect-3/2 w-full object-cover" /> : <span className="grid aspect-3/2 w-full place-items-center bg-stay-soft text-stay"><BedDouble size={46} aria-hidden /></span>}
                <span className="block p-4"><span className="flex flex-wrap gap-2"><Badge tone={statusWords[one.status][1]}>{statusWords[one.status][0]}</Badge>{one.newLink && <Badge tone="info">New link is checked</Badge>}</span>
                    <strong className="mt-2 block text-lg leading-tight">{one.name}</strong>
                    <span className="mt-0.5 block text-ink-soft">{[one.place, one.guests && `${formatNumber(one.guests)} guests`, one.price && `${dollars(one.price)} a night`].filter(Boolean).join(', ') || 'Not filled in yet'}</span>
                    {one.status === 'draft' && <span className="mt-2 block font-semibold text-stay-dark">{one.left === 0 ? 'Ready to send' : `${one.left} ${one.left === 1 ? 'thing' : 'things'} to go`}</span>}
                    {one.status === 'more' && one.reason && <span className="mt-2 block font-medium text-warn">{one.reason}</span>}</span>
            </Link></li>)}</ul>}
        </>
    );
}

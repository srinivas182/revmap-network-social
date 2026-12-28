import { Head, router, usePage } from '@inertiajs/react';
import { Rocket, Star } from '@/ui/icons';
import { useState } from 'react';
import { formatDay, formatMoney, formatNumber, formatDateTime } from '@/lib/format';
import { Button, ButtonLink } from '@/ui/button';
import { Badge, Card, Empty, Notice, PageTitle } from '@/ui/card';
import { Dialog } from '@/ui/dialog';
import { SelectField } from '@/ui/field';
import { KpiGrid } from '@/ui/kpi';
import { BeforeNow, daysLeft, part, Verdict, type Before, type Row } from './parts';

type Boost = { id: number; name: string; price: number; days: number; raise: number | null };
type Featured = { id: number; name: string; price: number; days: number; share: number; full: boolean };
type Shelf = { boosts: Boost[]; featured: Featured[]; now: Before; running: string[]; until: Record<string, string>; top: number; others: number; featuredOthers: number };
type Home = { id: number; address: string; photo: string | null; price: string; suburb: string; postcode: string; bonus: number | null; early: boolean };
type Props = { homes: Record<string, string>; home: Home | null; shelf: Shelf | null; canPay: boolean; again: number | null; boosts: Row[] };

export default function Boosts({ homes, home, shelf, canPay, again, boosts }: Props) {
    const [buying, setBuying] = useState<Boost | Featured | null>(null);
    const [busy, setBusy] = useState(false);
    const wrong = (usePage().props.errors as Record<string, string>).order;
    const live = boosts.filter((one) => one.live);
    const list = Object.entries(homes);
    const pay = () => router.post('/boosts', { home: home?.id, product: buying?.id }, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => { setBusy(false); setBuying(null); } });
    return (
        <>
            <Head title="Boost" />
            <PageTitle title="Be seen first">Pay to show a home first, and see what it did.</PageTitle>
            {wrong && <div className="mb-4"><Notice tone="bad">{wrong}</Notice></div>}
            {!canPay && <div className="mb-4"><Notice>Paying online is not open yet. You can look, and buy soon.</Notice></div>}
            {list.length === 0 || !home || !shelf ? <Card><Empty title="No home to show">When a home is on the site, you can show it first here.</Empty></Card> : <>
                <div className="mb-4 max-w-xl lg:mb-5"><SelectField label="Home" options={list.map(([value, label]) => ({ value, label }))} value={String(home.id)} onChange={(event) => router.get('/boosts', { home: event.target.value }, { preserveScroll: true })} /></div>
                <KpiGrid items={[{ label: `Place in ${home.suburb}`, value: shelf.now.place === null ? 'None' : formatNumber(shelf.now.place), note: shelf.now.of === null ? 'Not in search yet' : `of ${formatNumber(shelf.now.of)}, newest first`, tone: 'plain' }, { label: 'People looked', value: part(shelf.now.people), note: `A day, last ${shelf.now.days} ${shelf.now.days === 1 ? 'day' : 'days'}`, tone: 'plain' }, { label: 'Asked', value: part(shelf.now.asks), note: 'A day', tone: 'plain' }, { label: 'Bonus for sharers', value: home.bonus ? `$${formatNumber(home.bonus)}` : 'None', note: 'On the card of the home', tone: home.bonus ? 'good' : 'plain' }]} />
                {home.early && <div className="mb-4"><Notice>This home is in Early Access. You can boost it when everyone can see it.</Notice></div>}
                <div className="mb-4 grid gap-4 lg:mb-5 lg:grid-cols-2 lg:gap-5">
                    <Card title="Boost">
                        <div className="flex gap-3"><Rocket size={26} aria-hidden className="shrink-0 text-action-dark" /><p>Your home stands on top when someone looks in {home.suburb} and it fits. The bonus for people who share it goes up too.</p></div>
                        {shelf.running.includes('boost') ? <p className="mt-4 rounded-control bg-good-soft px-4 py-3 font-medium text-good">Paid. It runs until {formatDateTime(shelf.until.boost ?? '')}. You can buy it again after that.</p> : shelf.boosts.length === 0 ? <p className="mt-4 text-ink-soft">Not on sale yet.</p> : <ul className="mt-4 grid gap-2.5">{shelf.boosts.map((one) => <li key={one.id} className="flex flex-wrap items-center gap-3 rounded-card border border-line p-4"><div className="min-w-0 flex-1 basis-40"><p className="text-xl font-bold">{formatMoney(one.price)}</p><p className="text-ink-soft">{one.days} days{one.raise ? `, bonus +${formatMoney(one.raise - (one.raise % 100))}` : ''}</p></div><Button className="max-sm:w-full sm:w-28" disabled={home.early} onClick={() => setBuying(one)}>Choose</Button></li>)}</ul>}
                        <p className="mt-3 text-sm text-ink-soft">{shelf.others === 0 ? `Nobody else boosts in ${home.postcode} now.` : `${shelf.others} other ${shelf.others === 1 ? 'home is' : 'homes are'} boosted in ${home.postcode}.`} The first {shelf.top} stand on top. Who paid more stands first, and the same price takes turns.</p>
                    </Card>
                    <Card title="Featured">
                        <div className="flex gap-3"><Star size={26} aria-hidden className="shrink-0 text-action-dark" /><p>A large place above the results in {home.postcode}, at one fixed price. Everyone who buys it gets the same share.</p></div>
                        {shelf.running.includes('featured') ? <p className="mt-4 rounded-control bg-good-soft px-4 py-3 font-medium text-good">Paid. It runs until {formatDateTime(shelf.until.featured ?? '')}. You can buy it again after that.</p> : shelf.featured.length === 0 ? <p className="mt-4 text-ink-soft">Not on sale yet.</p> : <ul className="mt-4 grid gap-2.5">{shelf.featured.map((one) => <li key={one.id} className="flex flex-wrap items-center gap-3 rounded-card border border-line p-4"><div className="min-w-0 flex-1 basis-40"><p className="text-xl font-bold">{formatMoney(one.price)}</p><p className="text-ink-soft">{one.days} days, {one.full ? 'all places are taken' : one.share === 100 ? 'the whole place today' : `about ${one.share}% of the views today`}</p></div><Button className="max-sm:w-full sm:w-28" disabled={home.early || one.full} onClick={() => setBuying(one)}>Choose</Button></li>)}</ul>}
                        <p className="mt-3 text-sm text-ink-soft">{shelf.featuredOthers === 0 ? 'Nobody else has it now.' : `You share it with ${shelf.featuredOthers} ${shelf.featuredOthers === 1 ? 'home' : 'homes'} now.`} When others join, your share gets smaller.</p>
                    </Card>
                </div>
            </>}
            {boosts.length > 0 && <Card title="What it did" note={live.length > 0 ? `${live.length} running` : undefined}><ul className="grid gap-3 lg:grid-cols-2">{boosts.map((one) => <li key={one.id} className="flex flex-col rounded-card border border-line p-4"><div className="flex items-start justify-between gap-3"><div className="min-w-0"><p className="font-semibold">{one.address}</p><p className="text-ink-soft">{one.name}, {one.paid > 0 ? formatMoney(one.paid) : 'free'}</p></div><Badge tone={one.live ? 'good' : 'plain'}>{one.live ? `${daysLeft(one.ends)} days left` : `Ended ${formatDay(one.ends.slice(0, 10))}`}</Badge></div><div className="my-4"><BeforeNow label="People who look, a day" before={one.was.people} now={one.effect.people} /></div><Verdict effect={one.effect} /><div className="mt-auto pt-4"><ButtonLink href={`/boosts/${one.id}`} look="line" className="w-full">See each day</ButtonLink></div></li>)}</ul></Card>}
            <Dialog title={buying ? buying.name : ''} open={buying !== null} onClose={() => setBuying(null)}>{buying && home && <div className="grid gap-4"><p className="text-3xl font-bold">{formatMoney(buying.price)}</p><ul className="list-disc space-y-1.5 pl-5"><li>For {home.address}, {buying.days} days from the moment you pay.</li><li>You pay once. It ends by itself.</li><li>{'raise' in buying ? `Buyers see “Boosted” on it.${buying.raise ? ` ${formatMoney(buying.raise - (buying.raise % 100))} of it goes to the people who share the home.` : ''}` : 'Buyers see “Featured” on it.'}</li><li>It shows only to people whose search it fits.</li><li>When the home sells or comes off the market, it stops, and the rest is not paid back.</li>{again !== null && <li>When it does not bring at least {again}% more people, you get the same days again for free, once.</li>}</ul><p className="text-ink-soft">Nobody can promise more buyers. You see each day what it did.</p><div className="grid grid-cols-2 gap-2.5"><Button look="line" onClick={() => setBuying(null)}>Not now</Button><Button busy={busy} disabled={!canPay} onClick={pay}>Pay</Button></div></div>}</Dialog>
        </>
    );
}

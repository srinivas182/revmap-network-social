import { Head, router, usePage } from '@inertiajs/react';
import { Star } from '@/ui/icons';
import { useState } from 'react';
import { formatDay, formatMoney, formatNumber, formatDateTime } from '@/lib/format';
import { Button, ButtonLink } from '@/ui/button';
import { Badge, Card, Empty, Notice, PageTitle } from '@/ui/card';
import { ChooseField, homeChoice } from '@/ui/choose-field';
import { Dialog } from '@/ui/dialog';
import { KpiGrid } from '@/ui/kpi';
import { RaiseSnb, type Raise } from './raise';
import { BeforeNow, daysLeft, part, Verdict, type Before, type Row } from './parts';

type Boost = { id: number; name: string; price: number; days: number; raise: number | null };
type Featured = { id: number; name: string; price: number; days: number; share: number; full: boolean };
type Shelf = { boosts: Boost[]; featured: Featured[]; now: Before; running: string[]; until: Record<string, string>; top: number; others: number; featuredOthers: number };
type Home = { id: number; address: string; photo: string | null; price: string; suburb: string; postcode: string; bonus: number | null; early: boolean };
type Props = { raise: Raise | null; homes: Record<string, string>; home: Home | null; shelf: Shelf | null; canPay: boolean; again: number | null; boosts: Row[] };

/** Whole dollars, always down: nobody reads more than there is. */
const whole = (cents: number) => cents - (cents % 100);
const Line = ({ label, value, strong = false }: { label: string; value: string; strong?: boolean }) => <div><p className="mb-1.5 font-medium">{label}</p><p className={`flex min-h-12 items-center rounded-control bg-canvas px-4 ${strong ? 'text-lg font-semibold' : 'text-ink-soft'}`}>{value}</p></div>;

export default function Boosts({ raise, homes, home, shelf, canPay, again, boosts }: Props) {
    const [buying, setBuying] = useState<Boost | Featured | null>(null);
    const [chosen, setChosen] = useState<number | null>(null);
    const pick = shelf?.boosts.find((one) => one.id === chosen) ?? null;
    const [busy, setBusy] = useState(false);
    const wrong = (usePage().props.errors as Record<string, string>).order;
    const live = boosts.filter((one) => one.live);
    const list = Object.entries(homes);
    const pay = () => router.post('/boosts', { home: home?.id, product: buying?.id }, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => { setBusy(false); setBuying(null); } });
    return (
        <>
            <Head title="Boost property ranking" />
            <PageTitle title="Boost property ranking">Raise the SNB of a home, so more people share it, and see what it did.</PageTitle>
            {wrong && <div className="mb-4"><Notice tone="bad">{wrong}</Notice></div>}
            {!canPay && <div className="mb-4"><Notice>Paying online is not open yet. You can look, and buy soon.</Notice></div>}
            {list.length === 0 || !home || !shelf ? <Card><Empty title="No home to show">When a home is on the site, you can show it first here.</Empty></Card> : <>
                {home.early && <div className="mb-4"><Notice>This home is in Early Access. You can boost it when everyone can see it.</Notice></div>}
                {raise && <RaiseSnb key={home.id} homes={homes} home={home} raise={raise} canPay={canPay} />}
                {!raise && <div className="mb-4 grid gap-4 lg:mb-5 lg:grid-cols-[1.1fr_1fr] lg:items-start lg:gap-5">
                    <Card title="Raise the bonus of a home">
                        <div className="grid gap-4">
                            <ChooseField label="Select property" required choices={list.map(([value, label]) => homeChoice(value, label))} value={String(home.id)} onChange={(value) => { setChosen(null); router.get('/boosts', { home: value }, { preserveScroll: true }); }} />
                            <Line label="Current social network bonus (SNB)" value={home.bonus === null ? 'None yet' : formatMoney(home.bonus * 100)} />
                            {shelf.running.includes('boost') ? <p className="rounded-control bg-good-soft px-4 py-3 font-medium text-good">Boosted until {formatDateTime(shelf.until.boost ?? '')}. You can boost it again after that.</p> : shelf.boosts.length === 0 ? <Notice>No boost is on sale yet. SRE sets the prices.</Notice> : <>
                                <fieldset><legend className="mb-1.5 font-medium">Boost social engagement ($)</legend><div className="grid grid-cols-2 gap-2.5 sm:grid-cols-3">{shelf.boosts.map((one) => <button key={one.id} type="button" aria-pressed={pick?.id === one.id} onClick={() => setChosen(one.id)} className={`min-h-14 rounded-control border px-3 py-2 text-center ${pick?.id === one.id ? 'border-action bg-action-soft font-semibold text-action-dark' : 'border-line-strong hover:bg-canvas'}`}><span className="block text-lg font-semibold">{formatMoney(one.price)}</span><span className="block text-sm">{one.days} days</span></button>)}</div></fieldset>
                                <Line label="New advertised social network bonus (SNB)" value={pick === null ? 'Choose an amount' : pick.raise === null ? 'The bonus is off now' : formatMoney((home.bonus ?? 0) * 100 + whole(pick.raise))} strong={pick !== null && pick.raise !== null} />
                                <Line label="Total payable, with GST" value={pick === null ? formatMoney(0) : formatMoney(pick.price)} strong={pick !== null} />
                                <Button className="w-full" disabled={pick === null || home.early} onClick={() => setBuying(pick)}>Update SNB</Button>
                            </>}
                        </div>
                    </Card>
                    <Card title="Three steps">
                        <ol className="grid gap-3">{['Choose a property. You see its bonus of today.', 'Choose an amount. The bonus for people who share it goes up.', 'Press Update SNB, read it once more, and pay.'].map((words, at) => <li key={words} className="flex gap-3"><span aria-hidden className="grid size-7 shrink-0 place-items-center rounded-full bg-action-soft font-semibold text-action-dark">{at + 1}</span><span>{words}</span></li>)}</ol>
                        <h3 className="mt-5 mb-2 font-semibold">What it does</h3>
                        <ul className="list-disc space-y-1.5 pl-5"><li>The home stands on top when someone looks in {home.suburb} and it fits.</li><li>People see a higher bonus when they choose what to share.</li><li>You see each day how many people looked, before and after.</li></ul>
                        <p className="mt-3 text-sm text-ink-soft">{shelf.others === 0 ? `Nobody else boosts in ${home.postcode} now.` : `${shelf.others} other ${shelf.others === 1 ? 'home is' : 'homes are'} boosted in ${home.postcode}.`} The first {shelf.top} stand on top. Who paid more stands first, and the same price takes turns.</p>
                    </Card>
                </div>}
                <KpiGrid items={[{ label: `Place in ${home.suburb}`, value: shelf.now.place === null ? 'None' : formatNumber(shelf.now.place), note: shelf.now.of === null ? 'Not in search yet' : `of ${formatNumber(shelf.now.of)}, newest first`, tone: 'plain' }, { label: 'People looked', value: part(shelf.now.people), note: `A day, last ${shelf.now.days} ${shelf.now.days === 1 ? 'day' : 'days'}`, tone: 'plain' }, { label: 'Asked', value: part(shelf.now.asks), note: 'A day', tone: 'plain' }, { label: 'Bonus for sharers', value: home.bonus ? `$${formatNumber(home.bonus)}` : 'None', note: 'On the card of the home', tone: home.bonus ? 'good' : 'plain' }]} />
                {!raise && <div className="mb-4 lg:mb-5">
                    <Card title="Featured">
                        <div className="flex gap-3"><Star size={26} aria-hidden className="shrink-0 text-action-dark" /><p>A large place above the results in {home.postcode}, at one fixed price. Everyone who buys it gets the same share.</p></div>
                        {shelf.running.includes('featured') ? <p className="mt-4 rounded-control bg-good-soft px-4 py-3 font-medium text-good">Paid. It runs until {formatDateTime(shelf.until.featured ?? '')}. You can buy it again after that.</p> : shelf.featured.length === 0 ? <p className="mt-4 text-ink-soft">Not on sale yet.</p> : <ul className="mt-4 grid gap-2.5">{shelf.featured.map((one) => <li key={one.id} className="flex flex-wrap items-center gap-3 rounded-card border border-line p-4"><div className="min-w-0 flex-1 basis-40"><p className="text-xl font-bold">{formatMoney(one.price)}</p><p className="text-ink-soft">{one.days} days, {one.full ? 'all places are taken' : one.share === 100 ? 'the whole place today' : `about ${one.share}% of the views today`}</p></div><Button className="max-sm:w-full sm:w-28" disabled={home.early || one.full} onClick={() => setBuying(one)}>Choose</Button></li>)}</ul>}
                        <p className="mt-3 text-sm text-ink-soft">{shelf.featuredOthers === 0 ? 'Nobody else has it now.' : `You share it with ${shelf.featuredOthers} ${shelf.featuredOthers === 1 ? 'home' : 'homes'} now.`} When others join, your share gets smaller.</p>
                    </Card>
                </div>}
            </>}
            {boosts.length > 0 && <Card title="What it did" note={live.length > 0 ? `${live.length} running` : undefined}><ul className="grid gap-3 lg:grid-cols-2">{boosts.map((one) => <li key={one.id} className="flex flex-col rounded-card border border-line p-4"><div className="flex items-start justify-between gap-3"><div className="min-w-0"><p className="font-semibold">{one.address}</p><p className="text-ink-soft">{one.name}, {one.paid > 0 ? formatMoney(one.paid) : 'free'}</p></div><Badge tone={one.live ? 'good' : 'plain'}>{one.live ? (one.hasEnd ? `${daysLeft(one.ends)} days left` : 'Until sold') : `Ended ${formatDay(one.ends.slice(0, 10))}`}</Badge></div><div className="my-4"><BeforeNow label="People who look, a day" before={one.was.people} now={one.effect.people} /></div><Verdict effect={one.effect} /><div className="mt-auto pt-4"><ButtonLink href={`/boosts/${one.id}`} look="line" className="w-full">See each day</ButtonLink></div></li>)}</ul></Card>}
            <Dialog title={buying ? buying.name : ''} open={buying !== null} onClose={() => setBuying(null)}>{buying && home && <div className="grid gap-4"><p className="text-3xl font-bold">{formatMoney(buying.price)}</p><ul className="list-disc space-y-1.5 pl-5"><li>For {home.address}, {buying.days} days from the moment you pay.</li><li>You pay once. It ends by itself.</li><li>{'raise' in buying ? `Buyers see “Boosted” on it.${buying.raise ? ` ${formatMoney(buying.raise - (buying.raise % 100))} of it goes to the people who share the home.` : ''}` : 'Buyers see “Featured” on it.'}</li><li>It shows only to people whose search it fits.</li><li>When the home sells or comes off the market, it stops, and the rest is not paid back.</li>{again !== null && <li>When it does not bring at least {again}% more people, you get the same days again for free, once.</li>}</ul><p className="text-ink-soft">Nobody can promise more buyers. You see each day what it did.</p><div className="grid grid-cols-2 gap-2.5"><Button look="line" onClick={() => setBuying(null)}>Not now</Button><Button busy={busy} disabled={!canPay} onClick={pay}>Pay</Button></div></div>}</Dialog>
        </>
    );
}

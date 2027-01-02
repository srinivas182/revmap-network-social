import { Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { formatMoney, formatNumber } from '@/lib/format';
import { Button } from '@/ui/button';
import { Badge, Card } from '@/ui/card';
import { ChooseField, homeChoice } from '@/ui/choose-field';
import { Dialog } from '@/ui/dialog';
import { TextField } from '@/ui/field';

export type Raise = { basic: boolean; least: number; percent: number; days: number; base: number; raised: number; /** What the package cost, in dollars. */ package: number; /** The whole raise from which the home is Featured. */ line: number | null; /** The whole raise that puts it first in its postcode. */ first: number | null; featured: boolean; share: number | null; top: number; others: number };
type Home = { id: number; address: string; suburb: string; postcode: string; bonus: number | null; early: boolean };

const dollars = (value: number) => formatMoney(value * 100);
/** The same sum as the server: whole dollars, rounded up, so that the SNB goes up by exactly what was typed. */
export const toPay = (raise: number, share: number) => Math.ceil((raise * 100_000_000) / share);

/** An agent types how much the SNB goes up, and sees the place, the price and when the home becomes Featured. */
export function RaiseSnb({ homes, home, raise, canPay }: { homes: Record<string, string>; home: Home; raise: Raise; canPay: boolean }) {
    const [typed, setTyped] = useState('');
    const [asking, setAsking] = useState(false);
    const [busy, setBusy] = useState(false);
    const wrong = (usePage().props.errors as Record<string, string>).raise;
    const sum = Number(typed) || 0;
    const small = typed !== '' && sum < raise.least;
    const good = sum >= raise.least && raise.share !== null && !home.early;
    const all = raise.raised + sum;
    const line = raise.line ?? 0;
    const becomes = raise.line !== null && all >= line;
    /** More percent of its package than any other home here: then it stands first. */
    const first = (raise.first ?? 0) - raise.raised;
    const picks = [...new Set([raise.least, raise.least * 2, raise.least * 4, ...(raise.line !== null && line - raise.raised > raise.least ? [line - raise.raised] : []), ...(raise.line !== null && first > raise.least ? [first] : [])])].sort((a, b) => a - b).slice(0, 5);
    const until = raise.days === 0 ? 'until it is sold or withdrawn' : `for ${raise.days} days`;
    const pay = () => router.post('/boosts', { home: home.id, raise: sum }, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => { setBusy(false); setAsking(false); } });
    const row = (label: string, value: string, strong = false) => <div><p className="mb-1.5 font-medium">{label}</p><p className={`flex min-h-12 items-center rounded-control bg-canvas px-4 ${strong ? 'text-lg font-semibold' : 'text-ink-soft'}`}>{value}</p></div>;
    return (
        <div className="mb-4 grid gap-4 lg:mb-5 lg:grid-cols-[1.2fr_1fr] lg:items-start lg:gap-5">
            <Card title="Raise the SNB of a home"><div className="grid gap-4">
                <ChooseField label="Select property" required choices={Object.entries(homes).map(([value, label]) => homeChoice(value, label))} value={String(home.id)} onChange={(value) => router.get('/boosts', { home: value }, { preserveScroll: true })} />
                <div className="grid gap-4 sm:grid-cols-2">{row('Current SNB', home.bonus === null ? 'None yet' : dollars(home.bonus))}{row('Raised so far', raise.raised === 0 ? 'Not yet' : dollars(raise.raised))}</div>
                <TextField label="Raise the SNB by ($)" required inputMode="numeric" placeholder={`From ${raise.least}`} value={typed === '' ? '' : formatNumber(Number(typed))} onChange={(event) => setTyped(event.target.value.replace(/\D/g, '').slice(0, 6))} error={small ? `The smallest raise is ${dollars(raise.least)}.` : wrong} />
                <div role="group" aria-label="Quick choices" className="flex flex-wrap gap-2">{picks.map((one) => <button key={one} type="button" aria-pressed={sum === one} onClick={() => setTyped(String(one))} className={`min-h-11 rounded-control border px-4 font-medium ${sum === one ? 'border-action bg-action-soft text-action-dark' : 'border-line-strong hover:bg-canvas'}`}>{dollars(one)}{raise.line === null ? '' : one === first && raise.top > 0 ? ', first place' : one === line - raise.raised && !raise.featured ? ', Featured' : ''}</button>)}</div>
                <div className="grid gap-4 sm:grid-cols-2">{row('New SNB', good ? dollars((home.bonus ?? 0) + sum) : 'Type an amount', good)}{row('Total payable, with GST', good && raise.share !== null ? dollars(toPay(sum, raise.share)) : formatMoney(0), good)}</div>
                {good && <p className={`rounded-control px-4 py-3 ${becomes ? 'bg-action-soft text-action-dark' : 'bg-canvas'}`}>{becomes ? <><strong>This home is Featured</strong>, with three more photos under the large one, {until}.</> : raise.line !== null ? <>This home is <strong>Boosted</strong>: it stands above homes that raised less or nothing, with the card it has now. It becomes <strong>Featured</strong>, with a wide card above all Boosted homes, when you pay {dollars((raise.package * raise.percent) / 100)} or more on top of the package of {dollars(raise.package)}. That is a raise of {dollars(line)} or more.</> : 'This home has no package, so it can be Boosted but not become Featured.'}</p>}
                {raise.share === null && <p className="rounded-control bg-canvas px-4 py-3">{raise.basic ? 'This home has the Basic package. It goes up to a normal package first. After that you can boost it. ' : 'The SNB is off now, so it cannot be raised.'}{raise.basic && <Link href={`/publish/${home.id}/upgrade`} className="font-semibold text-action-dark underline">Upgrade it</Link>}</p>}
                <Button className="min-h-12 w-full" disabled={!good} onClick={() => setAsking(true)}>Update SNB</Button>
            </div></Card>
            <Card title="Where the home stands">
                <ul className="list-disc space-y-1.5 pl-5"><li><strong>Featured:</strong> you pay {raise.percent}% of the package on top, or more{raise.package > 0 && <> (from {dollars((raise.package * raise.percent) / 100)} for this home)</>}. When somebody searches and the home fits, it stands on top, with a larger card.</li><li><strong>Boosted:</strong> from {dollars(raise.least)}. The home stands under the Featured homes, and above all homes without a raise. The card stays as it is.</li><li>In both groups the highest percent of the package stands first, so a home with a small package can stand above one with a large package.</li><li>All other homes stand from the newest to the oldest, and Basic listings under them.</li><li>It stays {until}. Each raise adds to the one before.</li></ul>
                <p className="mt-4 rounded-control bg-canvas px-4 py-3">{raise.others === 0 ? `No other home in ${home.postcode} has a raise now.` : <>{raise.others === 1 ? 'One other home' : `${raise.others} other homes`} in {home.postcode} {raise.others === 1 ? 'has' : 'have'} a raise. The highest paid <strong>{raise.top}%</strong> of its package on top.</>}</p>
                {raise.raised > 0 && <p className="mt-3 flex items-center gap-2"><Badge tone="good">{raise.featured ? 'Featured now' : 'Boosted now'}</Badge>up by {dollars(raise.raised)}</p>}
            </Card>
            <Dialog title="Raise the SNB" open={asking} onClose={() => setAsking(false)}>{asking && raise.share !== null && <div className="grid gap-4"><p className="text-3xl font-bold">{dollars(toPay(sum, raise.share))}</p><ul className="list-disc space-y-1.5 pl-5"><li>For {home.address}.</li><li>The SNB goes up by {dollars(sum)}, to {dollars((home.bonus ?? 0) + sum)}. The rest is the fee of SRE, with GST.</li><li>{becomes ? <>It is Featured, and stands on top, {until}.</> : <>It is Boosted, {until}. It stands above homes that raised less or nothing, and the card looks as before.</>}</li><li>It shows only to people whose search it fits, and never changes an order by price.</li><li>When the home sells or comes off the market, it stops, and nothing is paid back.</li></ul><p className="text-ink-soft">Nobody can promise more buyers. You see each day what it did.</p><div className="grid grid-cols-2 gap-2.5"><Button look="line" onClick={() => setAsking(false)}>Not now</Button><Button busy={busy} disabled={!canPay} onClick={pay}>Pay</Button></div></div>}</Dialog>
        </div>
    );
}

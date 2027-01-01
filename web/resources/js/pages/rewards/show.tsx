import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft, TriangleAlert } from '@/ui/icons';
import { useState } from 'react';
import { formatDateTime, formatMoney, formatNumber } from '@/lib/format';
import { Button } from '@/ui/button';
import { Badge, Card, Notice, PageTitle } from '@/ui/card';
import { TextField } from '@/ui/field';
import { ReasonDialog } from '@/ui/reason-dialog';
import { tones, type Row } from './admin';

type Brought = { person: string; step: string; at: string; shares: { name: string; at: string; own: boolean }[] };
type Group = { account: number; name: string; suburb: string | null; isNear: boolean };
type Equal = { most: number; people: { id: number; name: string; opened: number }[]; groups: Group[]; picked: number[] };
type Props = { equal: Equal | null; reward: Row & { reason: string | null; decider: string | null; decidedAt: string | null; why: string[]; email: string | null; since: string | null; pot: boolean; asked: string | null }; signs: { title: string; words: string }[]; source: { about: string; bill: number; paidAt: string; amount: number; full: number; withGst: boolean; back: number; net: number | null; gross: number | null; home: string | null }; rule: { id: number; name: string; version: number; words: string[] }; parts: Row[]; brought: Brought[]; more: number };

const did: Record<string, string> = { opened: 'Opened the link', asked: 'Asked the agent', booked: 'Booked a visit', came: 'Came to see it', offered: 'Made an offer', contract: 'Asked for the contract', bought: 'Bought the home' };

export default function RewardPage({ equal, reward, signs, source, rule, parts, brought, more }: Props) {
    const form = useForm({ ok: false, reason: '' });
    const [buyer, setBuyer] = useState<Brought | null>(null);
    const [most, setMost] = useState(8);
    const send = (ok: boolean) => { form.transform((now) => ({ ...now, ok })); form.post(`/admin/rewards/${reward.id}${reward.asked ? '/again' : ''}`); };
    const noBuyer = reward.pot && !brought.some((one) => one.step === 'bought');
    return (
        <>
            <Head title="Reward" />
            <Link href="/admin/rewards" className="mb-2 inline-flex min-h-11 items-center gap-2 font-medium text-action-dark hover:underline"><ArrowLeft size={18} aria-hidden />Rewards</Link>
            <PageTitle title={`${formatMoney(reward.left)} for ${reward.name ?? 'people who shared'}`}>{source.about}</PageTitle>
            <div className="grid gap-4 lg:grid-cols-[1.35fr_1fr] lg:items-start lg:gap-5">
                <div className="grid gap-4 lg:gap-5">
                    {equal && <GiveIt id={reward.id} money={reward.left} equal={equal} />}
                    {(reward.status === 'check' || reward.asked) && <Card title={reward.asked ? 'Look again' : equal ? 'Or decide something else' : 'Decide'}>
                        {reward.asked && <blockquote className="mb-4 border-l-4 border-line-strong pl-4 text-lg wrap-anywhere">{reward.asked}</blockquote>}
                        {signs.length > 0 ? <ul className="mb-4 grid gap-2.5">{signs.map((one) => <li key={one.title} className="flex gap-3 rounded-control bg-warn-soft p-3.5"><TriangleAlert size={22} aria-hidden className="mt-0.5 shrink-0 text-warn" /><span><strong>{one.title}</strong><span className="block">{one.words}</span></span></li>)}</ul> : !reward.asked && <p className="mb-4">Nothing looks wrong. The rule asks for your yes.</p>}
                        <TextField required label="Why?" help={reward.pot ? 'Kept in the history.' : reward.asked ? 'The person reads this.' : 'Kept in the history. When you say no, the person reads this.'} maxLength={300} value={form.data.reason} onChange={(event) => form.setData('reason', event.target.value)} error={form.errors.reason} />
                        <div className="mt-4 grid grid-cols-2 gap-2.5"><Button look="line" busy={form.processing} onClick={() => send(false)}>{reward.pot ? 'Keep with SRE' : reward.asked ? 'It stays no' : 'Say no'}</Button><Button busy={form.processing} onClick={() => send(true)}>{equal ? 'Look for people again' : reward.pot ? 'Divide it' : 'Agree'}</Button></div>
                    </Card>}
                    <Card title="Why they earn it"><ul className="grid gap-2">{reward.why.map((words) => <li key={words} className="rounded-control bg-canvas px-4 py-3">{words}</li>)}</ul>{reward.decider && <p className="mt-3 text-ink-soft">{reward.decider} decided on {reward.decidedAt && formatDateTime(reward.decidedAt)}: {reward.reason}</p>}{!reward.decider && reward.reason && <p className="mt-3">{reward.reason}</p>}</Card>
                    {brought.length > 0 && <Card title="People who came through a shared link" note={more > 0 ? `the first 50, and ${formatNumber(more)} more` : undefined}>
                        <ul>{brought.slice(0, most).map((one) => <li key={one.person} className="flex flex-col gap-3 border-t border-line py-3.5 first:border-0 first:pt-0 sm:flex-row sm:items-center"><div className="min-w-0 flex-1"><p className="flex flex-wrap items-center gap-2 font-semibold">{did[one.step]}{one.step === 'bought' && <Badge tone="good">Buyer</Badge>}</p><p className="text-ink-soft">{formatDateTime(one.at)}. Shared by {one.shares.map((share) => `${share.name}${share.own ? ' (own browser)' : ''}`).join(', then ')}</p></div>{noBuyer && reward.status === 'check' && one.step !== 'opened' && <Button look="line" className="shrink-0 px-3 sm:w-48" onClick={() => setBuyer(one)}>This one bought it</Button>}</li>)}</ul>
                        {brought.length > most && <Button look="line" className="mb-2 w-full" onClick={() => setMost(brought.length)}>Show {brought.length - most} more</Button>}
                        <p className="mt-2 text-sm text-ink-soft">Names of buyers stay with the agent.</p>
                    </Card>}
                </div>
                <div className="grid gap-4 lg:gap-5">
                    <Card title="The payment"><dl className="grid gap-2.5"><Pair name="Paid" value={formatDateTime(source.paidAt)} />{source.gross !== null && source.net !== null && <><Pair name="The customer paid, with GST" value={formatMoney(source.gross)} /><Pair name="GST" value={formatMoney(source.gross - source.net)} /><Pair name="Without GST" value={formatMoney(source.net)} /></>}<Pair name={source.net ? `To divide, ${Math.round((source.amount / source.net) * 1000) / 10}% of ${source.withGst ? 'the price' : 'that'}` : 'To divide'} value={formatMoney(source.full)} />{source.back > 0 && <Pair name="Given back" value={formatMoney(source.back)} />}</dl><h3 className="mt-5 font-semibold">All of it</h3><ul>{parts.map((one) => <li key={one.id} className="border-t border-line first:border-0"><Link href={`/admin/rewards/${one.id}`} aria-current={one.id === reward.id ? 'page' : undefined} className="flex min-h-13 items-center justify-between gap-3 py-2 hover:text-action-dark"><span className={one.id === reward.id ? 'font-semibold' : ''}>{one.name ?? one.who}<span className="block text-sm font-normal text-ink-soft">{one.share}</span></span><span className="text-right"><strong className="block">{formatMoney(one.left)}</strong><Badge tone={tones[one.status]}>{one.label}</Badge></span></Link></li>)}</ul></Card>
                    <Card title="The rule" action={{ label: 'Open', href: `/admin/rewards/rules/${rule.id}` }}><p className="font-semibold">{rule.name}, version {rule.version}</p><ul className="mt-2 list-disc space-y-1 pl-5">{rule.words.map((words) => <li key={words}>{words}</li>)}</ul></Card>
                    {reward.name && <Card title="The person"><p className="font-semibold">{reward.name}</p><p className="text-ink-soft wrap-anywhere">{reward.email}</p>{reward.since && <p className="text-ink-soft">Member since {formatDateTime(reward.since)}</p>}</Card>}
                    {signs.some((one) => one.title === 'Payment is disputed') && <Notice tone="warn">Wait until the bank decides. We look at this again by ourselves.</Notice>}
                </div>
            </div>
            <ReasonDialog title={buyer ? 'This person bought the home' : null} text="Ask the agent first. Say here who told you." action={`/admin/rewards/${reward.id}/buyer`} data={{ person: buyer?.person ?? '' }} onClose={() => setBuyer(null)} />
        </>
    );
}

const Pair = ({ name, value }: { name: string; value: string }) => <div className="flex justify-between gap-3"><dt className="text-ink-soft">{name}</dt><dd className="font-semibold">{value}</dd></div>;

/** Nobody did marketing that counts. The bonus is paid all the same, in equal parts. */
function GiveIt({ id, money, equal }: { id: number; money: number; equal: Equal }) {
    const form = useForm<{ who: number[]; reason: string }>({ who: equal.picked, reason: 'Nobody did marketing that counts' });
    const chosen = form.data.who;
    const isFull = chosen.length >= equal.most;
    const flip = (one: number) => form.setData('who', chosen.includes(one) ? chosen.filter((other) => other !== one) : [...chosen, one]);
    const row = (one: number, name: string, words: string, isNear = false) => <li key={one}><label className={`flex min-h-14 items-center gap-3 rounded-control border px-4 py-2.5 ${chosen.includes(one) ? 'cursor-pointer border-action bg-action-soft' : isFull ? 'border-line opacity-60' : 'cursor-pointer border-line-strong hover:bg-canvas'}`}><input type="checkbox" checked={chosen.includes(one)} disabled={isFull && !chosen.includes(one)} onChange={() => flip(one)} className="size-6 shrink-0 accent-action" /><span className="min-w-0 flex-1"><strong className="block font-semibold wrap-anywhere">{name}</strong><span className="block text-sm text-ink-soft">{words}</span></span>{isNear && <Badge tone="good">Near the home</Badge>}</label></li>;
    return (
        <Card title="Divide it equally" note={`up to ${equal.most}`}>
            <p>Nobody asked, visited or bought through a shared link. So people whose link was opened come first. Community groups near the home fill the places up to five.</p>
            {equal.people.length + equal.groups.length === 0 ? <p className="mt-3">Nobody shared it, and no community group is open yet. HQ adds one under People, Groups.</p> : <form noValidate className="mt-4 grid gap-4" onSubmit={(event) => { event.preventDefault(); form.post(`/admin/rewards/${id}/give`); }}>
                {equal.people.length > 0 && <div><h3 className="mb-2 font-semibold">People who shared it</h3><ul className="grid gap-2">{equal.people.map((one) => row(one.id, one.name, `${one.opened} people opened the link`))}</ul></div>}
                {equal.groups.length > 0 && <div><h3 className="mb-2 font-semibold">Community groups</h3><ul className="grid max-h-96 gap-2 overflow-y-auto">{equal.groups.map((one) => row(one.account, one.name, one.suburb ?? 'No suburb', one.isNear))}</ul></div>}
                <TextField required label="Why?" help="Kept in the history." maxLength={300} value={form.data.reason} onChange={(event) => form.setData('reason', event.target.value)} error={form.errors.reason ?? form.errors.who} />
                <Button type="submit" busy={form.processing} disabled={chosen.length === 0} className="w-full">{chosen.length === 0 ? 'Choose somebody' : chosen.length === 1 ? `Give ${formatMoney(money)}` : `Give ${chosen.length} of them about ${formatMoney(Math.floor(money / chosen.length))} each`}</Button>
            </form>}
        </Card>
    );
}

import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft, TriangleAlert } from '@/ui/icons';
import { useState } from 'react';
import { formatDateTime, formatMoney, formatNumber } from '@/lib/format';
import { Button } from '@/ui/button';
import { Badge, Card, Notice, PageTitle } from '@/ui/card';
import { SelectField, TextField } from '@/ui/field';
import { ReasonDialog } from '@/ui/reason-dialog';
import { tones, type Row } from './admin';

type Brought = { person: string; step: string; at: string; shares: { name: string; at: string; own: boolean }[] };
type Group = { account: number; name: string; suburb: string | null; isNear: boolean };
type GiftOf = { state: 'nobody' | 'asked' | 'silent' | 'wish' | 'chosen'; money: number; groups: Group[]; group: string | null; wish: string | null; name: string | null; byPhone: boolean; askedAt: string | null; chosenAt: string | null };
type Props = { gift: GiftOf | null; reward: Row & { reason: string | null; decider: string | null; decidedAt: string | null; why: string[]; email: string | null; since: string | null; pot: boolean; asked: string | null }; signs: { title: string; words: string }[]; source: { about: string; bill: number; paidAt: string; amount: number; full: number; withGst: boolean; back: number; net: number | null; gross: number | null; home: string | null }; rule: { id: number; name: string; version: number; words: string[] }; parts: Row[]; brought: Brought[]; more: number };

const did: Record<string, string> = { opened: 'Opened the link', asked: 'Asked the agent', booked: 'Booked a visit', came: 'Came to see it', offered: 'Made an offer', contract: 'Asked for the contract', bought: 'Bought the home' };

export default function RewardPage({ gift, reward, signs, source, rule, parts, brought, more }: Props) {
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
                    {gift && <Gift key={`${gift.state}-${gift.group}`} id={reward.id} gift={gift} />}
                    {(reward.status === 'check' || reward.asked) && <Card title={reward.asked ? 'Look again' : gift ? 'Or look for people again' : 'Decide'}>
                        {reward.asked && <blockquote className="mb-4 border-l-4 border-line-strong pl-4 text-lg wrap-anywhere">{reward.asked}</blockquote>}
                        {signs.length > 0 ? <ul className="mb-4 grid gap-2.5">{signs.map((one) => <li key={one.title} className="flex gap-3 rounded-control bg-warn-soft p-3.5"><TriangleAlert size={22} aria-hidden className="mt-0.5 shrink-0 text-warn" /><span><strong>{one.title}</strong><span className="block">{one.words}</span></span></li>)}</ul> : !reward.asked && <p className="mb-4">Nothing looks wrong. The rule asks for your yes.</p>}
                        <TextField required label="Why?" help={reward.pot ? 'Kept in the history.' : reward.asked ? 'The person reads this.' : 'Kept in the history. When you say no, the person reads this.'} maxLength={300} value={form.data.reason} onChange={(event) => form.setData('reason', event.target.value)} error={form.errors.reason} />
                        <div className={`mt-4 grid gap-2.5 ${gift ? '' : 'grid-cols-2'}`}>{!gift && <Button look="line" busy={form.processing} onClick={() => send(false)}>{reward.pot ? 'Keep with SRE' : reward.asked ? 'It stays no' : 'Say no'}</Button>}<Button look={gift ? 'line' : 'action'} busy={form.processing} onClick={() => send(true)}>{gift ? 'Look for people again' : reward.pot ? 'Divide it' : 'Agree'}</Button></div>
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

/** Nobody did marketing that counts. The seller chooses a community group, and HQ agrees. */
function Gift({ id, gift }: { id: number; gift: GiftOf }) {
    const agree = useForm({ reason: 'The seller chose this group' });
    const ask = useForm({ email: '' });
    const phone = useForm({ group: '', reason: '' });
    const [calls, setCalls] = useState(gift.state === 'silent' || gift.state === 'wish');
    const words: Record<string, string> = {
        nobody: 'We know no seller of this home. Ask the agent for the email of the seller.', asked: `The seller has the question since ${gift.askedAt ? formatDateTime(gift.askedAt) : 'now'}. We remind them after 3 and after 7 days.`,
        silent: 'No answer after two reminders. Please call the seller, and write down what they choose.', wish: 'The seller wants a group that is not on SRE yet. Invite it, and choose it here when it is approved.', chosen: gift.byPhone ? 'The seller chose it on the phone.' : 'The seller chose it.',
    };
    return (
        <Card title="A gift to a community group" note={formatMoney(gift.money)}>
            <p>Nobody earned the bonus of this home, so it goes to a community group. <strong>The seller chooses, never SRE.</strong></p>
            <div className="mt-3"><Notice tone={gift.state === 'asked' ? 'info' : gift.state === 'chosen' ? 'good' : 'warn'}><strong className="block">{gift.state === 'chosen' ? (gift.group ?? 'This group cannot get money now') : gift.state === 'wish' ? gift.wish : gift.state === 'asked' ? 'We wait for the seller' : gift.state === 'silent' ? 'Call the seller' : 'Who is the seller?'}</strong>{words[gift.state]}</Notice></div>
            {gift.state === 'chosen' && gift.group && <form noValidate className="mt-4 grid gap-4" onSubmit={(event) => { event.preventDefault(); agree.post(`/admin/rewards/${id}/give`); }}><TextField required label="Why?" help="Kept in the history." maxLength={300} value={agree.data.reason} onChange={(event) => agree.setData('reason', event.target.value)} error={agree.errors.reason} /><Button type="submit" busy={agree.processing} className="w-full">Give {formatMoney(gift.money)} to {gift.group}</Button></form>}
            {gift.state !== 'chosen' && <form noValidate className="mt-4 grid gap-3 sm:grid-cols-[1fr_auto] sm:items-end" onSubmit={(event) => { event.preventDefault(); ask.post(`/admin/rewards/${id}/seller`, { preserveScroll: true }); }}><TextField label="Email of the seller" type="email" help={gift.state === 'nobody' ? undefined : 'Leave it empty to use the one we have.'} value={ask.data.email} onChange={(event) => ask.setData('email', event.target.value)} error={ask.errors.email} /><Button type="submit" look="line" busy={ask.processing} className="min-h-12">{gift.state === 'nobody' ? 'Ask the seller' : 'Send it again'}</Button></form>}
            {!calls && <Button look="line" className="mt-3" onClick={() => setCalls(true)}>{gift.state === 'chosen' ? 'The seller wants another group' : 'The seller told me'}</Button>}
            {calls && <form noValidate className="mt-4 grid gap-3 rounded-control border border-line p-4" onSubmit={(event) => { event.preventDefault(); phone.post(`/admin/rewards/${id}/phone`, { preserveScroll: true, onSuccess: () => setCalls(false) }); }}><SelectField label="The seller chose" required options={[{ value: '', label: 'Choose one' }, ...gift.groups.map((one) => ({ value: String(one.account), label: `${one.name}${one.suburb ? `, ${one.suburb}` : ''}` }))]} value={phone.data.group} onChange={(event) => phone.setData('group', event.target.value)} error={phone.errors.group} /><TextField label="Who did you speak to, and when?" required maxLength={300} value={phone.data.reason} onChange={(event) => phone.setData('reason', event.target.value)} error={phone.errors.reason} /><Button type="submit" busy={phone.processing}>Save</Button></form>}
        </Card>
    );
}

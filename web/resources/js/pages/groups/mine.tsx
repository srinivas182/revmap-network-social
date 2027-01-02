import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { ExternalLink, Landmark, Share2, UserPlus, X } from '@/ui/icons';
import { useEffect, useState } from 'react';
import { formatDateTime, formatDay, formatMoney, formatNumber, formatWholeDay } from '@/lib/format';
import { postJson } from '@/lib/post-json';
import { Movements, type Movement } from '@/pages/ledger/wallet';
import { SumLines, type Sum } from '@/pages/payouts/parts';
import type { Card as Home } from '@/pages/search/types';
import type { AiOffer } from '@/ui/ai-tools';
import { Button, ButtonLink } from '@/ui/button';
import { Badge, Card, Empty, Notice, PageTitle } from '@/ui/card';
import { ColumnChart, RankBars } from '@/ui/charts';
import { Dialog } from '@/ui/dialog';
import { TextField } from '@/ui/field';
import { FileField, sending } from '@/ui/file-field';
import { KpiGrid } from '@/ui/kpi';
import { ShareDialog } from '@/ui/public/share-dialog';
import { TextArea } from '@/ui/text-area';
import type { Tone } from '@/ui/tone';
import { Raised } from './parts';

type Form = { name: string; cause: string; aim: string | null; goal: number | null; suburb: string | null; give?: string | null; picture: string | null };
type Group = { id: number; name: string; legal: string; abn: string; status: string; slug: string; reason: string | null; sent: boolean; form: Form };
type Manager = { id: number; name: string | null; email: string; invited: boolean; isMe: boolean };
type Asked = { id: number; kind: string; words: string; status: string; by: string; decider: string | null; reason: string | null; isMine: boolean; at: string };
type Payout = { details: { status: string; reason: string | null; name: string; bankEnd: string; from: string | null } | null; least: number; most: number; days: number; payments: { id: number; number: string; label: string; status: string; net: number; at: string; reason: string | null; papers: { id: number; number: string; label: string }[] }[] };
type Props = { groups: { id: number; name: string }[]; group: Group; raised: number; gifts: { given: number; homes: number; coming: number }; available: number; pending: number; leaving: number; rows: Movement[]; steps: Record<string, number>; links: number; days: { at: string; total: number }[]; managers: Manager[]; supporters: { id: number; name: string; links: number; people: number; since: string | null }[]; asks: Asked[]; payout: Payout | null; homes: Home[]; ai: AiOffer };

export default function MyGroup(props: Props) {
    const { groups, group, raised, gifts, available, pending, leaving, rows, steps, days, managers, supporters, asks, payout, ai } = props;
    const [editing, setEditing] = useState(false);
    const [sharing, setSharing] = useState(false);
    const live = group.status === 'live';
    const waiting = asks.filter((one) => one.status === 'waiting');
    const wrong = (usePage().props.errors as Record<string, string>).ask;
    return (
        <>
            <Head title={group.name} />
            <PageTitle title={group.name} actions={live ? <><ButtonLink href={`/groups/${group.slug}`} look="line"><ExternalLink size={18} aria-hidden />See the page</ButtonLink><Button onClick={() => setSharing(true)}><Share2 size={18} aria-hidden />Share it</Button></> : undefined}>{group.legal}, ABN {group.abn}</PageTitle>
            {groups.length > 1 && <nav aria-label="Your groups" className="mb-4 flex gap-2 overflow-x-auto pb-1">{groups.map((one) => <Link key={one.id} href={`/group?id=${one.id}`} aria-current={one.id === group.id ? 'page' : undefined} className={`inline-flex min-h-11 items-center rounded-pill px-4 font-medium whitespace-nowrap ${one.id === group.id ? 'bg-action text-white' : 'border border-line-strong bg-surface'}`}>{one.name}</Link>)}</nav>}
            {wrong && <div className="mb-4"><Notice tone="bad">{wrong}</Notice></div>}
            {group.status === 'stopped' && <div className="mb-4"><Notice tone="bad">{`SRE stopped this group: ${group.reason ?? ''} Please ask SRE for help.`}</Notice></div>}
            {live && group.sent && !editing && <div className="mb-4"><Notice><strong className="block">Your change is with SRE</strong>The public page shows the old words and the old goal until a person at SRE says yes. You get an email then.</Notice></div>}
            {waiting.length > 0 && <div className="mb-4 lg:mb-5"><Card title="Needs a second manager"><ul>{waiting.map((one) => <AskRow key={one.id} group={group.id} one={one} />)}</ul></Card></div>}
            {!live && group.status !== 'stopped' && !editing && <div className="mb-4 lg:mb-5"><Card title={group.sent ? 'SRE looks at your page' : group.reason ? 'Please change your page' : 'First, make your page'}><p>{group.sent ? 'You get an email when it is live. You can still change it.' : group.reason ?? 'Say what you raise money for, add a photo, and send it. A person at SRE looks at it before the public does.'}</p><Button look={group.sent ? 'line' : 'action'} className="mt-4 w-full" onClick={() => setEditing(true)}>{group.sent ? 'Change it' : 'Make the page'}</Button></Card></div>}
            {editing && <div className="mb-4 lg:mb-5"><PageForm group={group} ai={ai} done={() => { setEditing(false); window.scrollTo({ top: 0 }); }} /></div>}
            <KpiGrid items={[
                { label: 'Raised', value: formatMoney(raised), note: gifts.given > 0 ? `${formatMoney(raised - gifts.given)} from sharing, ${formatMoney(gifts.given)} from ${gifts.homes === 1 ? '1 sold home' : `${gifts.homes} sold homes`}` : gifts.coming > 0 ? `${gifts.coming === 1 ? '1 home helps' : `${gifts.coming} homes help`} you when sold` : 'In all', tone: raised > 0 ? 'good' : 'plain' }, { label: 'Available', value: formatMoney(available), note: leaving > 0 ? `${formatMoney(leaving)} on its way` : pending > 0 ? `${formatMoney(pending)} pending` : 'In the wallet of the group', tone: 'plain' },
                { label: 'Supporters', value: formatNumber(supporters.length), note: `And ${formatNumber(managers.filter((one) => !one.invited).length)} managers`, tone: 'plain' }, { label: 'People came', value: formatNumber(steps.opened ?? 0), note: `${formatNumber(steps.asked ?? 0)} asked an agent`, tone: 'plain', trend: days.map((one) => one.total) },
            ]} />
            <div className="grid gap-4 lg:grid-cols-[1.5fr_1fr] lg:items-start lg:gap-5">
                <div className="grid min-w-0 gap-4 lg:gap-5">
                    {payout && <Money group={group} payout={payout} available={available} waits={waiting.some((one) => one.kind === 'pay' || one.kind === 'bank')} managers={managers.filter((one) => !one.invited).length} />}
                    <Card title="Opened each day" note="last 28 days"><ColumnChart title="Opened each day" name="Opened" labels={days.map((one) => formatDay(one.at))} values={days.map((one) => one.total)} /></Card>
                    <Card title="What moved" note="this tax year">{rows.length === 0 ? <Empty title="Nothing yet">Money comes when a home that was shared for your group leads to a result, under the reward rules.</Empty> : <Movements rows={rows} />}</Card>
                </div>
                <div className="grid min-w-0 gap-4 lg:gap-5">
                    {live && !editing && <Card title="Your page"><Raised raised={raised} goal={group.form.goal === null ? null : group.form.goal * 100} aim={group.form.aim} />{group.sent && <p className="mt-3">Your change waits for SRE.</p>}{group.reason && <p className="mt-3">SRE asks: {group.reason}</p>}<Button look="line" className="mt-4 w-full" onClick={() => { setEditing(true); window.scrollTo({ top: 0 }); }}>Change the goal or the page</Button></Card>}
                    <Managers group={group.id} managers={managers} />
                    <Card title="Who brings most people">{supporters.some((one) => one.people > 0) ? <RankBars items={supporters.filter((one) => one.people > 0).slice(0, 8).map((one) => ({ label: one.name, value: one.people }))} /> : <p className="text-ink-soft">{supporters.length === 0 ? 'Nobody supports your group yet. Share the page with your members.' : 'Nobody came yet.'}</p>}{supporters.length > 0 && <p className="mt-3 text-sm text-ink-soft">{formatNumber(supporters.length)} {supporters.length === 1 ? 'supporter' : 'supporters'}. Their names show on the page only when they said yes.</p>}</Card>
                    {asks.some((one) => one.status !== 'waiting') && <Card title="Decided"><ul>{asks.filter((one) => one.status !== 'waiting').map((one) => <li key={one.id} className="border-t border-line py-3 first:border-0 first:pt-0"><div className="flex items-start justify-between gap-3"><span>{one.words}</span><Badge tone={one.status === 'agreed' ? 'good' : 'plain'}>{one.status === 'agreed' ? 'Agreed' : 'No'}</Badge></div><p className="text-sm text-ink-soft">{one.by} asked, {one.decider} decided, {formatDateTime(one.at)}</p>{one.reason && <p>{one.reason}</p>}</li>)}</ul></Card>}
                </div>
            </div>
            <ShareDialog open={sharing} onClose={() => setSharing(false)} path={`/groups/${group.slug}`} title={`Help ${group.name}`} />
        </>
    );
}

function AskRow({ group, one }: { group: number; one: Asked }) {
    const [busy, setBusy] = useState(false);
    const send = (ok: boolean) => router.post(`/group/${group}/asks/${one.id}`, { ok }, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) });
    return <li className="border-t border-line py-3.5 first:border-0 first:pt-0"><p className="text-lg font-semibold wrap-anywhere">{one.words}</p><p className="text-ink-soft">{one.isMine ? 'You asked' : `${one.by} asked`}, {formatDateTime(one.at)}</p>{one.isMine ? <><p className="mt-1">Another manager must agree.</p><Button look="line" className="mt-2 w-full sm:w-52" busy={busy} onClick={() => send(false)}>Take it back</Button></> : <div className="mt-3 grid grid-cols-2 gap-2.5 sm:max-w-md"><Button look="line" busy={busy} onClick={() => send(false)}>Say no</Button><Button busy={busy} onClick={() => send(true)}>Agree</Button></div>}</li>;
}

function Money({ group, payout, available, waits, managers }: { group: Group; payout: Payout; available: number; waits: boolean; managers: number }) {
    const { details } = payout;
    const [text, setText] = useState('');
    const [sum, setSum] = useState<Sum | null>(null);
    const form = useForm({});
    const cents = Math.round(Number(text.replace(/[$,\s]/g, '')) * 100);
    const fine = Number.isFinite(cents) && cents >= payout.least && cents <= available;
    useEffect(() => {
        if (!fine) return;
        const stop = new AbortController();
        const timer = setTimeout(() => { fetch(`/group/${group.id}/sum?cents=${cents}`, { headers: { Accept: 'application/json' }, signal: stop.signal }).then(async (answer) => { if (answer.ok) setSum((await answer.json()) as Sum); }).catch(() => undefined); }, 250);
        return () => { clearTimeout(timer); stop.abort(); };
    }, [cents, fine, group.id]);
    const known = fine && sum?.gross === cents;
    const error = (form.errors as Record<string, string>).amount;
    return (
        <Card title="Money to the group">
            {managers < 2 ? <Notice>A group needs two managers before money can move. Invite another one.</Notice> : details === null ? <><p>Add the bank account of the group. It must be in the name of {group.legal}. Another manager agrees, and SRE checks it.</p>{!waits && <ButtonLink href={`/group/${group.id}/bank`} className="mt-4 w-full">Add the bank account</ButtonLink>}</> : <>
                <div className="flex gap-3"><Landmark size={22} aria-hidden className="mt-0.5 shrink-0 text-ink-soft" /><p className="flex-1"><strong className="block font-semibold">{details.name}</strong><span className="text-ink-soft">Account ending in {details.bankEnd}</span></p>{!waits && <Link href={`/group/${group.id}/bank`} className="inline-flex min-h-11 items-center font-medium text-action-dark hover:underline">Change</Link>}</div>
                {details.status === 'waiting' && <div className="mt-3"><Notice>SRE checks this account now. The managers get an email.</Notice></div>}
                {details.status === 'refused' && <div className="mt-3"><Notice tone="warn">{details.reason ?? 'Please add the account again.'}</Notice></div>}
                {details.status === 'ok' && !waits && (available < payout.least ? <p className="mt-3">You can move money from {formatMoney(payout.least)}.</p> : <form className="mt-4 grid grid-cols-1 gap-3" onSubmit={(event) => { event.preventDefault(); form.transform(() => ({ amount: cents })); form.post(`/group/${group.id}/pay`, { preserveScroll: true, onSuccess: () => setText('') }); }}>
                    <TextField label="Amount in dollars" inputMode="decimal" autoComplete="off" placeholder={(Math.min(available, payout.most) / 100).toFixed(2)} value={text} onChange={(event) => setText(event.target.value)} error={error ?? (text !== '' && !fine ? (cents > available ? `There is ${formatMoney(available)}.` : `Type ${formatMoney(payout.least)} or more.`) : undefined)} />
                    {known && sum && <div className="rounded-control bg-canvas p-4"><SumLines sum={sum} /><p className="mt-2 text-ink-soft">{sum.why}</p></div>}
                    <Button type="submit" busy={form.processing} disabled={!known}>Ask another manager</Button>
                </form>)}
            </>}
            {payout.payments.length > 0 && <><h3 className="mt-5 font-semibold">Payments</h3><ul>{payout.payments.map((one) => <li key={one.id} className="border-t border-line py-3 first:border-0"><div className="flex items-center justify-between gap-3"><span><strong className="block">{formatMoney(one.net)}</strong><span className="text-ink-soft">{formatWholeDay(one.at)}</span></span><Badge tone={({ paid: 'good', failed: 'bad', cancelled: 'plain' } as Record<string, Tone>)[one.status] ?? 'info'}>{one.status === 'paid' ? 'In the bank' : one.status === 'failed' ? 'Came back' : one.label}</Badge></div>{one.papers.map((paper) => <a key={paper.id} href={`/group/${group.id}/papers/${paper.id}`} className="inline-flex min-h-11 items-center font-medium text-action-dark hover:underline">{paper.label}, {paper.number}</a>)}{one.reason && <p>{one.reason}</p>}</li>)}</ul></>}
        </Card>
    );
}

function Managers({ group, managers }: { group: number; managers: Manager[] }) {
    const [open, setOpen] = useState(false);
    const [leaving, setLeaving] = useState<Manager | null>(null);
    const [busy, setBusy] = useState(false);
    const needsYes = managers.filter((one) => !one.invited).length > 1;
    const form = useForm({ email: '' });
    const remove = () => router.delete(`/group/${group}/people/${leaving?.id}`, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false), onSuccess: () => { setLeaving(null); window.scrollTo({ top: 0, behavior: 'smooth' }); } });
    return (
        <Card title="Managers">
            <ul>{managers.map((one) => <li key={one.id} className="flex min-h-14 items-center gap-3 border-t border-line py-2 first:border-0"><span className="min-w-0 flex-1"><strong className="block font-semibold wrap-anywhere">{one.name ?? one.email}</strong><span className="block text-sm text-ink-soft wrap-anywhere">{one.isMe ? 'You' : one.invited ? 'Invited' : one.email}</span></span>{!one.isMe && <button type="button" aria-label={one.invited ? `Take back the invitation to ${one.email}` : `Ask to remove ${one.name}`} onClick={() => setLeaving(one)} className="grid size-11 place-items-center rounded-control text-ink-soft hover:bg-canvas"><X size={20} aria-hidden /></button>}</li>)}</ul>
            <Button look="line" className="mt-3 w-full" onClick={() => setOpen(true)}><UserPlus size={18} aria-hidden />Invite a manager</Button>
            <p className="mt-2 text-sm text-ink-soft">Two managers must agree on money, on the bank account and on who manages.</p>
            <Dialog title={leaving?.invited ? 'Take back the invitation' : `Remove ${leaving?.name ?? ''}`} open={leaving !== null} onClose={() => setLeaving(null)}><p>{leaving?.invited ? `The link in the email to ${leaving.email} stops working.` : `Another manager must agree first. Until then ${leaving?.name ?? 'this person'} stays a manager.`}</p><div className="mt-5 grid grid-cols-2 gap-2.5"><Button look="line" onClick={() => setLeaving(null)}>Close</Button><Button look="danger" busy={busy} onClick={remove}>{leaving?.invited ? 'Take it back' : 'Ask to remove'}</Button></div></Dialog>
            <Dialog title="Invite a manager" open={open} onClose={() => setOpen(false)}><form className="grid gap-4" onSubmit={(event) => { event.preventDefault(); form.post(`/group/${group}/invite`, { preserveScroll: true, onSuccess: () => { setOpen(false); form.reset(); } }); }}><p>Choose someone you trust, such as the treasurer. They need their own account.</p>{needsYes && <Notice>You are two managers or more already, so <strong>another manager must say yes first</strong>. They hear it now. After their yes the invitation goes out by email.</Notice>}<TextField required label="Their email" type="email" value={form.data.email} onChange={(event) => form.setData('email', event.target.value)} error={form.errors.email ?? (form.errors as Record<string, string>).ask} /><Button type="submit" busy={form.processing}>{needsYes ? 'Ask the other manager' : 'Send the invitation'}</Button></form></Dialog>
        </Card>
    );
}

function PageForm({ group, ai, done }: { group: Group; ai: AiOffer; done: () => void }) {
    const { form: now } = group;
    const form = useForm<{ name: string; cause: string; aim: string; goal: string; suburb: string; give: string; picture: File | null }>({ name: now.name, cause: now.cause, aim: now.aim ?? '', goal: now.goal === null ? '' : String(now.goal), suburb: now.suburb ?? '', give: now.give ?? '', picture: null });
    const [busy, setBusy] = useState(false);
    const [note, setNote] = useState<string | null>(null);
    const { data, errors } = form;
    const cost = ai.costs['profile-draft'] ?? 0;
    const write = async () => { if (data.cause.trim().length < 10) { form.setError('cause', 'Type a few words first, such as: new lights for the oval.'); return; } setBusy(true); form.clearErrors(); const answer = await postJson<{ text: string | null; problem: string | null }>(`/group/${group.id}/words`, { cause: data.cause, aim: data.aim || null, suburb: data.suburb || null }); setBusy(false); if (answer?.text) form.setData('cause', answer.text); setNote(answer?.text ? 'Written by AI. Read it, and change what is not right.' : answer?.problem ?? 'That did not work. Please try again.'); };
    return (
        <Card title="The page of your group">
            <form className="grid grid-cols-1 gap-4" onSubmit={(event) => { event.preventDefault(); form.transform((all) => ({ ...all, goal: all.goal.replace(/[$,\s]/g, '') || null })); form.post(`/group/${group.id}/page`, { preserveScroll: true, forceFormData: true, onSuccess: done }); }}>
                <TextField required label="Name people know" maxLength={120} value={data.name} onChange={(event) => form.setData('name', event.target.value)} error={errors.name} />
                <div className="grid gap-4 sm:grid-cols-3"><TextField label="Suburb" help="With the state, such as Torquay VIC. It puts your group on the map." maxLength={80} value={data.suburb} onChange={(event) => form.setData('suburb', event.target.value)} error={errors.suburb} /><TextField label="Raising money for" placeholder="New lights for the oval" maxLength={80} value={data.aim} onChange={(event) => form.setData('aim', event.target.value)} error={errors.aim} /><TextField label="Goal in dollars" inputMode="numeric" value={data.goal} onChange={(event) => form.setData('goal', event.target.value)} error={errors.goal} /></div>
                <TextField label="Your own page for gifts" help="Only if you have one. People give there, not here." type="url" placeholder="https://" maxLength={250} value={data.give} onChange={(event) => form.setData('give', event.target.value)} error={errors.give} />
                <TextArea required label="Your story" rows={6} maxLength={1500} help="Who you are, and what the money changes." value={data.cause} onChange={(event) => form.setData('cause', event.target.value)} error={errors.cause} />
                {ai.on && <div><Button look="line" className="w-full" busy={busy} busyText="Writing" disabled={ai.left < cost} onClick={write}>Improve it with AI</Button><p className="mt-1.5 text-sm text-ink-soft">Uses {cost} {cost === 1 ? 'credit' : 'credits'}. {ai.left} left.</p></div>}
                {note && <Notice>{note}</Notice>}
                {now.picture && !data.picture && <img src={now.picture} alt="On the page now" className="h-36 w-auto justify-self-start rounded-control" />}
                <FileField label={now.picture ? 'Another photo' : 'A photo'} help="Ask everyone in it first, and parents of children" accept="image/*" file={data.picture} onChange={(file) => form.setData('picture', file)} error={errors.picture} />
                <div className="grid grid-cols-2 gap-2.5"><Button look="line" onClick={done}>Close</Button><Button type="submit" busy={form.processing} busyText={sending(form.progress)}>Send to SRE</Button></div>
            </form>
        </Card>
    );
}

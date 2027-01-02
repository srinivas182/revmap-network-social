import { Head, useForm } from '@inertiajs/react';
import { ChevronRight, Landmark } from '@/ui/icons';
import { useState } from 'react';
import { formatDateTime, formatMoney, formatMonth, formatNumber } from '@/lib/format';
import { Button, ButtonLink } from '@/ui/button';
import { Badge, Card, Empty, PageTitle } from '@/ui/card';
import { ColumnChart } from '@/ui/charts';
import { Dialog } from '@/ui/dialog';
import { KpiGrid } from '@/ui/kpi';
import { TextArea } from '@/ui/text-area';
import { tones } from './admin';

type Mine = { id: number; title: string; about: string; purpose: string; left: number; back: number; status: string; label: string; why: string[]; pot: number; withGst: boolean; whole: number; reason: string | null; paidAt: string; readyOn: string | null; mayAsk: boolean; asked: boolean };
type Props = { sums: { key: string; label: string; money: number; total: number }[]; months: { at: string; money: number }[]; rewards: Mine[]; how: { name: string; words: string[] }[]; bank: { status: string; end: string } | null; canMove: boolean; coming: { id: number; about: string; state: string; words: string; on: string | null; steps: string[] }[] };

const notes: Record<string, string> = { ready: 'Earned and checked', waiting: 'Waits for the sale, or for the days after it', check: 'A person at SRE looks at it' };

export default function MyRewards({ sums, months, rewards, how, coming, bank, canMove }: Props) {
    const [open, setOpen] = useState<Mine | null>(null);
    return (
        <>
            <Head title="My rewards" />
            <PageTitle title="My rewards" actions={<><ButtonLink href="/shares" look="line">My shares</ButtonLink><ButtonLink href="/search">Share a home</ButtonLink></>}>What you earned, what waits, and why.</PageTitle>
            <KpiGrid items={sums.map((one) => ({ label: one.label, value: formatMoney(one.money), note: one.total === 0 ? 'Nothing now' : (notes[one.key] ?? ''), tone: one.total === 0 ? 'plain' : (tones[one.key] ?? 'plain') }))} />
            <div className="grid gap-4 lg:grid-cols-[1.6fr_1fr] lg:items-start lg:gap-5">
                <div className="grid gap-4 lg:gap-5">
                    {coming.length > 0 && <Card title="On its way" note="not earned yet"><ul>{coming.map((one) => (
                        <li key={one.id} className="border-t border-line py-3.5 first:border-0 first:pt-0"><div className="flex flex-wrap items-start justify-between gap-2"><strong className="min-w-0 flex-1 basis-52 font-semibold">{one.about}</strong><Badge tone={one.state === 'Waits for the sale' ? 'plain' : 'warn'}>{one.state}</Badge></div><p className="mt-1">{one.steps.join(', ')}.</p><p className="text-ink-soft">{one.words}{one.on && ` On ${formatDateTime(one.on)}.`}</p></li>
                    ))}</ul></Card>}
                    <Card title="Each reward">{rewards.length === 0 ? <Empty title="No rewards yet">Share a home with someone who may like it, or bring an agent or a local business to SRE.</Empty> : <ul>{rewards.map((one) => (
                        <li key={one.id} className="border-t border-line first:border-0"><button type="button" onClick={() => setOpen(one)} className="flex min-h-18 w-full items-center gap-3 py-3 text-left hover:text-action-dark"><span className="min-w-0 flex-1"><strong className="block font-semibold">{one.title}</strong><span className="block text-ink-soft">{one.about}</span><span className="block text-sm font-medium wrap-anywhere">{one.purpose}</span></span><span className="shrink-0 text-right"><strong className="block text-lg">{formatMoney(one.left)}</strong><Badge tone={tones[one.status]}>{one.label}</Badge></span><ChevronRight size={20} aria-hidden className="shrink-0 text-ink-soft" /></button></li>
                    ))}</ul>}</Card>
                    {months.some((one) => one.money > 0) && <Card title="Earned each month" note="in dollars"><ColumnChart title="Earned each month" name="Dollars" labels={months.map((one) => formatMonth(one.at))} values={months.map((one) => Math.round(one.money / 100))} /></Card>}
                </div>
                <div className="grid gap-4 lg:gap-5">
                {canMove && <Card title="Where your money goes"><p className="flex gap-3"><Landmark size={22} aria-hidden className="mt-0.5 shrink-0 text-ink-soft" /><span>{bank === null ? 'Add your bank account, and your ABN if you have one. Then you can move your money.' : <><strong className="block font-semibold">Account ending in {bank.end}</strong>{bank.status === 'ok' ? 'Checked' : bank.status === 'waiting' ? 'A person at SRE checks it' : 'Please look at your details again'}</>}</span></p><ButtonLink href="/payout/details" look={bank === null || bank.status === 'refused' ? 'action' : 'line'} className="mt-4 w-full">{bank === null ? 'Add bank account and ABN' : 'Change bank account or ABN'}</ButtonLink></Card>}
                <Card title="How it works">
                    {how.length === 0 ? <p>There is no reward now. We tell you here when that changes.</p> : <div className="grid gap-5">{how.map((one) => <section key={one.name}><h3 className="font-semibold">{one.name}</h3><ul className="mt-1.5 list-disc space-y-1 pl-5">{one.words.map((words) => <li key={words}>{words}</li>)}</ul></section>)}</div>}
                    <ul className="mt-5 space-y-1.5 border-t border-line pt-4 text-ink-soft"><li>A link counts for 90 days after someone opens it.</li><li>Your own visits do not count.</li><li>Early Access: when several members invite the same person, the first invitation that they accept counts. When the agent knew that buyer before, a person at SRE looks at it and decides.</li><li>Most shared homes bring no reward. Do not count on it.</li></ul>
                </Card>
                </div>
            </div>
            <Dialog title={open?.title ?? ''} open={open !== null} onClose={() => setOpen(null)}>{open && <div className="space-y-4">
                <div className="flex items-center justify-between gap-3"><strong className="text-3xl">{formatMoney(open.left)}</strong><Badge tone={tones[open.status]}>{open.label}</Badge></div>
                <p>{open.about}</p><p className="font-medium">{open.purpose}</p>
                <div><h3 className="font-semibold">Why</h3><ul className="mt-1.5 grid gap-2">{open.why.map((words) => <li key={words} className="rounded-control bg-canvas px-4 py-3">{words}</li>)}</ul></div>
                {open.pot > open.whole && <dl className="grid gap-1.5 rounded-control border border-line px-4 py-3"><div className="flex justify-between gap-3"><dt>To divide, {open.withGst ? 'with' : 'without'} GST</dt><dd className="font-semibold">{formatMoney(open.pot)}</dd></div><div className="flex justify-between gap-3"><dt>Your part, {Math.round((open.whole / open.pot) * 1000) / 10}%</dt><dd className="font-semibold">{formatMoney(open.whole)}</dd></div></dl>}
                {open.back > 0 && <p>The customer got money back, so {formatMoney(open.back)} went back too.</p>}
                {open.reason && <p>{open.reason}</p>}
                <p className="text-ink-soft">The customer paid on {formatDateTime(open.paidAt)}.{open.status === 'waiting' && (open.readyOn ? ` Ready on ${formatDateTime(open.readyOn)}.` : ' It waits for the sale.')}{open.status === 'check' && ' This can take two days. You hear from us.'}</p>
                {open.asked && <p className="rounded-control bg-canvas px-4 py-3">You asked us to look again. You hear from us.</p>}
                {open.mayAsk && <Again id={open.id} done={() => setOpen(null)} />}
            </div>}</Dialog>
            {rewards.length === 100 && <p className="mt-3 text-ink-soft">The newest {formatNumber(100)}.</p>}
        </>
    );
}

/** Someone who does not agree can say so once, and another person looks. */
function Again({ id, done }: { id: number; done: () => void }) {
    const form = useForm({ words: '' });
    return (
        <form className="space-y-3 border-t border-line pt-4" onSubmit={(event) => { event.preventDefault(); form.post(`/rewards/${id}/again`, { preserveScroll: true, onSuccess: done }); }}>
            <TextArea required label="Do you think this is not right?" help="Tell us why. You can ask once, and another person looks at it." rows={3} maxLength={500} value={form.data.words} onChange={(event) => form.setData('words', event.target.value)} error={form.errors.words} />
            <Button type="submit" busy={form.processing} className="w-full">Ask us to look again</Button>
        </form>
    );
}

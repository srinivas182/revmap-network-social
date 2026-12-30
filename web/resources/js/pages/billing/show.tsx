import { Head, Link, router, useForm, usePage, usePoll } from '@inertiajs/react';
import { ArrowLeft, Download, ExternalLink, Lock } from '@/ui/icons';
import { useState } from 'react';
import { formatDateTime, formatDay, formatMoney } from '@/lib/format';
import { Button } from '@/ui/button';
import { Card, Notice, PageTitle } from '@/ui/card';
import { Dialog } from '@/ui/dialog';
import { TextArea } from '@/ui/text-area';
import { BillStatus, type Bill } from './bill-status';

type Full = Bill & { gst: number; problem: string | null; tryAt: string | null; lines: { id: number; words: string; amount: number; later: number }[]; refunds: { number: string; amount: number; on: string; reason: string; done: boolean }[] };

type Ask = { status: 'waiting' | 'given' | 'refused'; words: string; answer: string | null; at: string } | null;

type Settle = { lender: string; link: string | null; status: string; reason: string | null } | null;

export default function Show({ bill, ask, mayAsk, mayPay, settlement }: { bill: Full; ask: Ask; mayAsk: boolean; mayPay: boolean; settlement: Settle }) {
    const [asking, setAsking] = useState(false);
    const errors = usePage().props.errors as Record<string, string>;
    const [busy, setBusy] = useState(false);
    const waits = ['cart', 'moving'].includes(bill.status);
    return (
        <>
            <Head title={bill.number ?? 'Your order'} />
            {waits && <Look />}
            <Link href="/billing" className="mb-2 inline-flex min-h-11 items-center gap-2 font-medium text-action-dark hover:underline"><ArrowLeft size={18} aria-hidden />Invoices</Link>
            <PageTitle title={bill.number ?? 'Your order'} actions={bill.number ? <a href={`/billing/${bill.id}/pdf`} className="inline-flex min-h-11 items-center justify-center gap-2 rounded-control border border-line-strong bg-surface px-5 font-semibold hover:bg-canvas"><Download size={18} aria-hidden />PDF</a> : undefined}>{bill.on ? `Of ${formatDay(bill.on)}` : undefined}</PageTitle>
            {errors.order && <div className="mb-4"><Notice tone="bad">{errors.order}</Notice></div>}
            {bill.status === 'moving' && <div className="mb-4"><Notice>Your bank is sending the money. This can take some days, and we tell you when it arrives.</Notice></div>}
            {bill.status === 'cart' && <div className="mb-4"><Notice>We are waiting for your bank. This page changes by itself.</Notice></div>}
            {settlement?.status === 'asked' && <div className="mb-4"><Card title="Pay at settlement: what is next">
                <ol className="list-decimal space-y-1.5 pl-5"><li>Apply at {settlement.lender}. They ask for your details, not SRE.</li><li>They say yes or no, and tell SRE.</li><li>With a yes, they pay SRE {formatMoney(bill.total)}. Your package starts at once, and you hear from us.</li><li>You pay {settlement.lender} when your home settles, with their fees and interest.</li></ol>
                {settlement.link && <a href={settlement.link} target="_blank" rel="noopener" className="mt-4 inline-flex min-h-13 w-full items-center justify-center gap-2 rounded-control bg-action px-5 font-semibold text-white hover:bg-action-dark sm:w-auto">Apply at {settlement.lender}<ExternalLink size={18} aria-hidden /></a>}
                <p className="mt-3 text-sm text-ink-soft">Credit comes from {settlement.lender}, not from SRE. Read their terms, fees and interest first. Did you change your mind? Choose the package again and pay by card.</p>
            </Card></div>}
            {settlement?.status === 'no' && <div className="mb-4"><Notice tone="warn"><strong className="block">{settlement.lender} did not say yes.</strong>{settlement.reason} Nothing was paid. Choose the package again and pay by card.</Notice></div>}
            {bill.problem && <div className="mb-4"><Notice tone="warn"><strong className="block">The last payment did not work.</strong>{bill.problem}{bill.tryAt && ` We try again on ${formatDay(bill.tryAt)}.`}</Notice></div>}
            <div className="grid gap-4 lg:grid-cols-[1.7fr_1fr] lg:items-start lg:gap-5">
                <Card title="For">
                    <ul>{bill.lines.map((one) => <li key={one.id} className="flex justify-between gap-4 border-t border-line py-3 first:border-0 first:pt-0"><span className="min-w-0 wrap-anywhere">{one.words}{one.later > 0 && <span className="block text-ink-soft">Up to {formatMoney(one.later)} comes later</span>}</span><strong>{formatMoney(one.amount)}</strong></li>)}</ul>
                    {bill.refunds.length > 0 && <><h3 className="mt-4 mb-1 font-semibold">Refunds</h3><ul>{bill.refunds.map((one) => <li key={one.number} className="flex justify-between gap-4 border-t border-line py-3"><span>{one.reason}<span className="block text-ink-soft">{one.number}, {formatDay(one.on)}{one.done ? '' : ', on its way'}</span>{one.number && <a href={`/billing/${bill.id}/pdf?refund=${one.number}`} className="inline-flex min-h-11 items-center font-medium text-action-dark underline">PDF of this refund</a>}</span><strong>{formatMoney(-one.amount)}</strong></li>)}</ul></>}
                </Card>
                <Card>
                    <div className="mb-3 flex items-center justify-between"><span className="text-2xl font-bold">{formatMoney(bill.total)}</span><BillStatus bill={bill} /></div>
                    <dl className="grid grid-cols-[1fr_auto] gap-x-4 gap-y-2">{bill.gst > 0 && <><dt className="text-ink-soft">GST in it</dt><dd className="text-right">{formatMoney(bill.gst)}</dd></>}{bill.paidWith && <><dt className="text-ink-soft">Paid with</dt><dd className="text-right">{bill.paidWith}</dd></>}{bill.status !== 'paid' && bill.due && <><dt className="text-ink-soft">Pay by</dt><dd className="text-right">{formatDay(bill.due)}</dd></>}</dl>
                    {mayPay && <Button className="mt-4 min-h-13 w-full" busy={busy} busyText="Opening the payment page" onClick={() => router.post(`/billing/${bill.id}/pay`, {}, { onStart: () => setBusy(true), onError: () => setBusy(false) })}><Lock size={18} aria-hidden />Pay {formatMoney(bill.total)}</Button>}
                    {ask && <div className="mt-4"><Notice tone={ask.status === 'waiting' ? 'info' : ask.status === 'given' ? 'good' : 'warn'}>{ask.status === 'waiting' ? `You asked for a refund on ${formatDateTime(ask.at)}. We answer soon.` : ask.status === 'given' ? 'Your refund was agreed.' : `We could not give a refund. ${ask.answer ?? ''}`}</Notice></div>}
                    {mayAsk && <Button look="line" className="mt-4 w-full" onClick={() => setAsking(true)}>Ask for a refund</Button>}
                </Card>
            </div>
            <Dialog title="Ask for a refund" open={asking} onClose={() => setAsking(false)}><AskBack id={bill.id} done={() => setAsking(false)} /></Dialog>
        </>
    );
}

function AskBack({ id, done }: { id: number; done: () => void }) {
    const form = useForm({ words: '' });
    return <form className="space-y-4" onSubmit={(event) => { event.preventDefault(); form.post(`/billing/${id}/refund`, { preserveScroll: true, onSuccess: done }); }}><TextArea label="What went wrong?" required rows={4} maxLength={1000} help="A person at SRE reads it and answers you by email." value={form.data.words} onChange={(event) => form.setData('words', event.target.value)} error={form.errors.words} /><Button type="submit" busy={form.processing} className="w-full">Send</Button></form>;
}

function Look() {
    usePoll(3000);
    return null;
}

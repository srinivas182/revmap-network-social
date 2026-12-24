import { Head, router, useForm } from '@inertiajs/react';
import { Download } from 'lucide-react';
import { useState } from 'react';
import { formatDay, formatMoney, formatMonth, formatNumber } from '@/lib/format';
import { Button, ButtonLink } from '@/ui/button';
import { Badge, Card, Empty, PageTitle } from '@/ui/card';
import { LineChart, RankBars } from '@/ui/charts';
import { DataTable } from '@/ui/data-table';
import { Dialog } from '@/ui/dialog';
import { TextField, Toggle } from '@/ui/field';
import { KpiGrid } from '@/ui/kpi';
import { BillStatus, type Bill } from './bill-status';

type Row = Bill & { payer: string; problem: string | null; mayRefund: boolean; xero: string | null; refundProblem: string | null };
type Month = { at: string; total: number; listing: number; credits: number; advert: number };
type Props = { show: string; search: string; shows: Record<string, string>; months: Month[]; owed: number; owedCount: number; late: number; lateCount: number; coming: number; packages: { label: string; value: number }[]; bills: Row[]; older: string | null; newer: string | null };

export default function Money({ show, search, shows, months, owed, owedCount, late, lateCount, coming, packages, bills, older, newer }: Props) {
    const [text, setText] = useState(search);
    const [giving, setGiving] = useState<Row | null>(null);
    const [taking, setTaking] = useState(false);
    const [now, before] = [months.at(-1)?.total ?? 0, months.at(-2)?.total ?? 0];
    const go = (find: string, which: string) => router.get('/admin/money', { ...(find && { search: find }), ...(which !== 'all' && { show: which }) }, { preserveState: true, preserveScroll: true });
    const dollars = (key: 'listing' | 'credits' | 'advert') => months.map((one) => Math.round(one[key] / 100));
    return (
        <>
            <Head title="Money" />
            <PageTitle title="Money" actions={<Button look="line" onClick={() => setTaking(true)}><Download size={18} aria-hidden />For the accountant</Button>}>What came in, what is still to come, and every invoice.</PageTitle>
            <KpiGrid items={[
                { label: 'This month', value: formatMoney(now), note: `Last month ${formatMoney(before)}`, tone: now >= before ? 'good' : 'plain', trend: months.map((one) => Math.max(0, one.total)) },
                { label: 'In 12 months', value: formatMoney(months.reduce((sum, one) => sum + one.total, 0)), note: 'After refunds', tone: 'plain' },
                { label: 'Coming in 30 days', value: formatMoney(coming), note: 'Later parts of packages', tone: 'plain' },
                { label: 'To pay', value: formatMoney(owed), note: `${formatNumber(owedCount)} ${owedCount === 1 ? 'invoice' : 'invoices'}`, tone: 'plain', href: '/admin/money?show=owed' },
                { label: 'Overdue', value: formatMoney(late), note: lateCount ? `${formatNumber(lateCount)} to call` : 'None', tone: lateCount ? 'bad' : 'good', href: '/admin/money?show=late' },
            ]} />
            <div className="mb-5 grid gap-4 lg:grid-cols-[1.7fr_1fr] lg:gap-5">
                <Card title="Money in" note="dollars by month, after refunds"><LineChart title="Money in by month" labels={months.map((one) => formatMonth(one.at))} series={[{ name: 'Packages', values: dollars('listing') }, { name: 'AI credits', values: dollars('credits') }, { name: 'Adverts', values: dollars('advert') }]} /></Card>
                <Card title="Sold most" note="last 90 days">{packages.length === 0 ? <p className="text-ink-soft">Nothing sold yet.</p> : <RankBars items={packages.map((one) => ({ label: one.label, value: Number(one.value) }))} />}</Card>
            </div>
            <Card title="Invoices">
                <form onSubmit={(event) => { event.preventDefault(); go(text, show); }} className="mb-3 flex items-end gap-2.5"><div className="flex-1"><TextField label="Name, email, number or address" type="search" value={text} onChange={(event) => setText(event.target.value)} /></div><Button type="submit" className="min-h-12">Search</Button></form>
                <div role="group" aria-label="Show" className="-mx-4 mb-2 flex gap-2 overflow-x-auto px-4 pb-2 sm:-mx-5 sm:px-5">{Object.entries(shows).map(([key, label]) => <button key={key} type="button" aria-pressed={show === key} onClick={() => go(text, key)} className={`min-h-11 rounded-pill border px-4 font-medium whitespace-nowrap ${show === key ? 'border-action bg-action text-white' : 'border-line-strong hover:bg-canvas'}`}>{label}</button>)}</div>
                <DataTable caption="Invoices" rows={bills} rowKey={(one) => one.id} empty={<Empty title="Nothing here">Try another word or list.</Empty>} columns={[
                    { key: 'number', label: 'Invoice', cell: (one) => <a href={`/admin/money/${one.id}/pdf`} className="inline-flex min-h-11 items-center font-semibold text-action-dark hover:underline">{one.number}</a> }, { key: 'who', label: 'Customer', cell: (one) => one.payer }, { key: 'for', label: 'For', cell: (one) => <span className="wrap-anywhere">{one.words}</span> },
                    { key: 'on', label: 'Date', cell: (one) => formatDay(one.on) }, { key: 'total', label: 'Total', right: true, cell: (one) => formatMoney(one.total) },
                    { key: 'state', label: 'State', cell: (one) => <span className="flex flex-wrap gap-1.5"><BillStatus bill={one} />{one.problem === 'disputed' && <Badge tone="bad">Disputed</Badge>}{one.xero && <span title={one.xero} className="text-sm text-warn">Not in Xero: {one.xero}</span>}{one.refundProblem && <Badge tone="bad">Refund failed</Badge>}</span> },
                    { key: 'do', label: 'Change', cell: (one) => (one.mayRefund ? <Button look="line" className="px-3.5" aria-label={`Refund ${one.number}`} onClick={() => setGiving(one)}>Refund</Button> : null) },
                ]} />
                {(older || newer) && <div className="mt-4 flex justify-between gap-3">{newer ? <ButtonLink look="line" href={newer}>Newer</ButtonLink> : <span />}{older && <ButtonLink look="line" href={older}>Older</ButtonLink>}</div>}
            </Card>
            <Dialog title={`Refund ${giving?.number ?? ''}`} open={giving !== null} onClose={() => setGiving(null)}>{giving && <Give key={giving.id} bill={giving} done={() => setGiving(null)} />}</Dialog>
            <Dialog title="For the accountant" open={taking} onClose={() => setTaking(false)}><Take /></Dialog>
        </>
    );
}

function Give({ bill, done }: { bill: Row; done: () => void }) {
    const most = bill.total - bill.refunded;
    const form = useForm({ amount: String(most / 100), reason: '', stop: true });
    return (
        <form className="space-y-4" onSubmit={(event) => { event.preventDefault(); form.post(`/admin/money/${bill.id}/refund`, { preserveScroll: true, onSuccess: done }); }}>
            <p>{bill.payer}, {bill.words}</p>
            <TextField label="Amount ($)" required inputMode="decimal" help={`At most ${formatMoney(most)}`} value={form.data.amount} onChange={(event) => form.setData('amount', event.target.value.replace(/[^\d.]/g, ''))} error={form.errors.amount} />
            <TextField label="Why?" required help="The customer reads this" value={form.data.reason} onChange={(event) => form.setData('reason', event.target.value)} error={form.errors.reason} />
            <div className="flex items-center justify-between gap-4"><span className="font-medium">Also stop its later payments</span><Toggle on={form.data.stop} label="Also stop its later payments" onChange={(on) => form.setData('stop', on)} /></div>
            <p className="text-ink-soft">The home stays on the site. Take it off in Listings if you need to.</p>
            <Button type="submit" look="danger" busy={form.processing} className="w-full">Send {form.data.amount ? formatMoney(Math.round(Number(form.data.amount) * 100)) : ''} back</Button>
        </form>
    );
}

function Take() {
    const [[first, last]] = useState(() => { const at = new Date(); return [new Date(Date.UTC(at.getFullYear(), at.getMonth() - 1, 1)), new Date(Date.UTC(at.getFullYear(), at.getMonth(), 0))].map((one) => one.toISOString().slice(0, 10)); });
    const [from, setFrom] = useState(first ?? '');
    const [to, setTo] = useState(last ?? '');
    return <div className="space-y-4"><p>Every invoice and refund, with GST, as a file for Excel.</p><div className="grid grid-cols-2 gap-3"><TextField label="From" type="date" value={from} onChange={(event) => setFrom(event.target.value)} /><TextField label="To" type="date" value={to} onChange={(event) => setTo(event.target.value)} /></div><a href={`/admin/money/download?from=${from}&to=${to}`} className="flex min-h-11 items-center justify-center gap-2 rounded-control bg-action px-5 font-semibold text-white hover:bg-action-dark"><Download size={18} aria-hidden />Download</a></div>;
}

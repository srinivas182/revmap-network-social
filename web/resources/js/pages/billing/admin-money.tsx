import { Head, router, useForm } from '@inertiajs/react';
import { Download } from '@/ui/icons';
import { useState } from 'react';
import { formatDateTime, formatDay, formatMoney, formatMonth, formatNumber } from '@/lib/format';
import { Button, ButtonLink } from '@/ui/button';
import { Badge, Card, Empty, PageTitle } from '@/ui/card';
import { LineChart, RankBars } from '@/ui/charts';
import { DataTable } from '@/ui/data-table';
import { Dialog } from '@/ui/dialog';
import { SelectField, TextField, Toggle } from '@/ui/field';
import { KpiGrid } from '@/ui/kpi';
import { ReasonDialog } from '@/ui/reason-dialog';
import { BillStatus, type Bill } from './bill-status';

type Row = Bill & { payer: string; problem: string | null; mayRefund: boolean; xero: string | null; refundProblem: string | null };
type Month = { at: string; total: number; listing: number; credits: number; advert: number; seen: number };
type Account = { id: number; name: string; limit: number; used: number };
type Ask = { id: number; words: string; who: string | null; at: string; bill: Row };
type ByDay = { id: number; listing: number; address: string; by: string; seller: boolean; day: number; days: number; paid: number; used: number; back: number; paused: boolean };
type Settling = { asks: { id: number; bill: number; lender: string; who: string; words: string; total: number; at: string }[]; back: { id: number; number: string; lender: string; words: string; amount: number; reason: string }[] };
type Props = { settlement: Settling; byDay: ByDay[]; isTest: boolean; asks: Ask[]; agencies: Record<string, string>; monthly: Account[]; show: string; search: string; shows: Record<string, string>; months: Month[]; owed: number; owedCount: number; late: number; lateCount: number; coming: number; packages: { label: string; value: number }[]; bills: Row[]; older: string | null; newer: string | null };

export default function Money({ asks, agencies, monthly, show, search, shows, months, owed, owedCount, late, lateCount, coming, packages, bills, older, newer, byDay, isTest, settlement }: Props) {
    const [text, setText] = useState(search);
    const [giving, setGiving] = useState<Row | null>(null);
    const [refusing, setRefusing] = useState<Ask | null>(null);
    const [taking, setTaking] = useState(false);
    const [account, setAccount] = useState<Account | 'new' | null>(null);
    const [now, before] = [months.at(-1)?.total ?? 0, months.at(-2)?.total ?? 0];
    const go = (find: string, which: string) => router.get('/admin/money', { ...(find && { search: find }), ...(which !== 'all' && { show: which }) }, { preserveState: true, preserveScroll: true });
    const dollars = (key: 'listing' | 'credits' | 'advert' | 'seen') => months.map((one) => Math.round(one[key] / 100));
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
            {asks.length > 0 && <div className="mb-5"><Card title="Asked for money back" note={`${asks.length} to answer`}><ul>{asks.map((one) => <li key={one.id} className="flex flex-col gap-3 border-t border-line py-4 first:border-0 first:pt-0 last:pb-0 md:flex-row md:items-center md:gap-5"><div className="min-w-0 flex-1"><p className="font-semibold">{one.bill.payer}, {one.bill.number}, {formatMoney(one.bill.total - one.bill.refunded)}</p><p className="text-ink-soft">{one.bill.words}</p><blockquote className="mt-1.5 border-l-4 border-line-strong pl-3 wrap-anywhere">{one.words}</blockquote><p className="mt-1 text-sm text-ink-soft">{one.who ?? 'Someone who left'}, {formatDateTime(one.at)}</p></div><div className="grid grid-cols-2 gap-2.5 md:w-72"><Button look="line" className="px-3" onClick={() => setRefusing(one)}>Say no</Button><Button className="px-3" disabled={!one.bill.mayRefund} onClick={() => setGiving(one.bill)}>Give back</Button></div></li>)}</ul></Card></div>}
            <div className="mb-5 grid gap-4 lg:grid-cols-[1.7fr_1fr] lg:gap-5">
                <Card title="Money in" note="dollars by month, after refunds"><LineChart title="Money in by month" labels={months.map((one) => formatMonth(one.at))} series={[{ name: 'Packages', values: dollars('listing') }, { name: 'AI credits', values: dollars('credits') }, { name: 'Adverts', values: dollars('advert') }, ...(months.some((one) => one.seen !== 0) ? [{ name: 'Seen first', values: dollars('seen') }] : [])]} /></Card>
                <Card title="Sold most" note="last 90 days">{packages.length === 0 ? <p className="text-ink-soft">Nothing sold yet.</p> : <RankBars items={packages.map((one) => ({ label: one.label, value: Number(one.value) }))} />}</Card>
            </div>
            <div className="mb-5"><Card title="One bill a month" note="publish now, pay on the first">
                {monthly.length === 0 ? <p className="text-ink-soft">No agency has this yet. Everyone pays for each home at once.</p> : <ul>{monthly.map((one) => <li key={one.id} className="flex items-center gap-4 border-t border-line py-2.5 first:border-0 first:pt-0"><div className="min-w-0 flex-1"><p className="font-semibold">{one.name}</p><p className="text-ink-soft">{formatMoney(one.used)} open, of at most {formatMoney(one.limit)}</p><div aria-hidden className="mt-1.5 h-2 max-w-md overflow-hidden rounded-pill bg-canvas"><div className={`h-full ${one.used > one.limit * 0.8 ? 'bg-commercial' : 'bg-action'}`} style={{ width: `${Math.min(100, (one.used * 100) / one.limit)}%` }} /></div></div><Button look="line" className="w-24 px-3" aria-label={`Change ${one.name}`} onClick={() => setAccount(one)}>Change</Button></li>)}</ul>}
                <Button look="line" className="mt-4" onClick={() => setAccount('new')}>Add an agency</Button>
            </Card></div>
            {(settlement.asks.length > 0 || settlement.back.length > 0) && <AtTheLender {...settlement} />}
            {byDay.length > 0 && <div className="mb-5"><Card title="Packages by the day" note="paid at the start, unused days go back when sold"><DataTable caption="Packages by the day" rows={byDay} rowKey={(one) => one.id} empty={null} columns={[
                { key: 'home', label: 'Home', cell: (one) => <span className="font-semibold wrap-anywhere">{one.address}<span className="block font-normal text-ink-soft">{one.seller ? 'Seller Paid' : 'Agent Paid'}, {one.by}</span></span> },
                { key: 'day', label: 'Day', cell: (one) => `${one.day} of ${one.days}${one.paused ? ', paused' : ''}` }, { key: 'paid', label: 'Paid', right: true, cell: (one) => formatMoney(one.paid) }, { key: 'used', label: 'Used', right: true, cell: (one) => formatMoney(one.used) }, { key: 'back', label: 'Back if sold today', right: true, cell: (one) => formatMoney(one.back) },
                ...(isTest ? [{ key: 'test', label: 'Test server', cell: (one: ByDay) => <span className="flex gap-2">{[1, 5].map((days) => <Button key={days} look="line" className="px-3 whitespace-nowrap" disabled={one.paused || one.day >= one.days} aria-label={`${days} ${days === 1 ? 'day' : 'days'} later for ${one.address}`} onClick={() => router.post(`/admin/money/days/${one.id}`, { days }, { preserveScroll: true })}>+{days} {days === 1 ? 'day' : 'days'}</Button>)}</span> }] : []),
            ]} /></Card></div>}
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
            <Dialog title={account === 'new' || account === null ? 'One bill a month' : account.name} open={account !== null} onClose={() => setAccount(null)}>{account && <Monthly account={account === 'new' ? null : account} agencies={agencies} done={() => setAccount(null)} />}</Dialog>
            <ReasonDialog title={refusing ? 'Say no to this refund' : null} text="They read your reason in an email. Think of Australian Consumer Law: a service that was not given, or not as promised, must be put right." action={`/admin/money/asks/${refusing?.id}/refuse`} onClose={() => setRefusing(null)} />
            <Dialog title="For the accountant" open={taking} onClose={() => setTaking(false)}><Take /></Dialog>
        </>
    );
}

/** Until the lender is connected, a person at SRE types what they said. */
function AtTheLender({ asks, back }: Settling) {
    const [yes, setYes] = useState<Settling['asks'][number] | null>(null);
    const [no, setNo] = useState<number | null>(null);
    const form = useForm({ reference: '' });
    return (
        <div className="mb-5"><Card title="Pay at settlement" note={asks.length > 0 ? `${asks.length} wait for the lender` : undefined}>
            <ul>{asks.map((one) => <li key={one.id} className="flex flex-col gap-3 border-t border-line py-4 first:border-0 first:pt-0 md:flex-row md:items-center"><div className="min-w-0 flex-1"><p className="font-semibold wrap-anywhere">{one.who}, order SRE-{one.bill}, {formatMoney(one.total)}</p><p className="text-ink-soft wrap-anywhere">{one.words}</p><p className="text-sm text-ink-soft">Asked {one.lender}, {formatDateTime(one.at)}</p></div><div className="grid grid-cols-2 gap-2.5 md:w-80"><Button look="line" className="px-3" onClick={() => setNo(one.id)}>They said no</Button><Button className="px-3" onClick={() => { form.reset(); setYes(one); }}>They paid SRE</Button></div></li>)}
                {back.map((one) => <li key={`b${one.id}`} className="flex flex-col gap-3 border-t border-line py-4 first:border-0 first:pt-0 md:flex-row md:items-center"><div className="min-w-0 flex-1"><p className="font-semibold">Send {formatMoney(one.amount)} back to the lender, {one.number}</p><p className="text-ink-soft wrap-anywhere">{one.reason}</p></div><Button look="line" className="md:w-40" onClick={() => router.post(`/admin/money/settlement/sent/${one.id}`, {}, { preserveScroll: true })}>It is sent</Button></li>)}</ul>
            <Dialog title="The lender paid SRE" open={yes !== null} onClose={() => setYes(null)}>{yes && <form className="space-y-4" onSubmit={(event) => { event.preventDefault(); form.post(`/admin/money/settlement/${yes.id}/yes`, { preserveScroll: true, onSuccess: () => setYes(null) }); }}><p>Only when {formatMoney(yes.total)} is in the bank account of SRE. The package of {yes.who} starts at once.</p><TextField label="Number of the lender" required maxLength={80} help="As it stands on the payment" value={form.data.reference} onChange={(event) => form.setData('reference', event.target.value)} error={form.errors.reference} /><Button type="submit" busy={form.processing} className="w-full">Yes, it is paid</Button></form>}</Dialog>
            <ReasonDialog title={no !== null ? 'The lender said no' : null} text="They read your words in an email, and can pay by card. Never write anything about their money here." action={`/admin/money/settlement/${no}/no`} onClose={() => setNo(null)} />
        </Card></div>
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

function Monthly({ account, agencies, done }: { account: Account | null; agencies: Record<string, string>; done: () => void }) {
    const form = useForm<{ agency: string; limit: string | null }>({ agency: account ? String(account.id) : (Object.keys(agencies)[0] ?? ''), limit: account ? String(account.limit / 100) : '5000' });
    const save = (limit: string | null) => { form.transform((now) => ({ ...now, limit })); form.put('/admin/money/monthly', { preserveScroll: true, onSuccess: done }); };
    return (
        <form className="space-y-4" onSubmit={(event) => { event.preventDefault(); save(form.data.limit); }}>
            {!account && <SelectField label="Agency" options={Object.entries(agencies).map(([value, label]) => ({ value, label }))} value={form.data.agency} onChange={(event) => form.setData('agency', event.target.value)} error={form.errors.agency} />}
            <TextField label="At most open at once ($)" required inputMode="numeric" help="Their homes go live before they pay, so this is what SRE can lose." value={form.data.limit ?? ''} onChange={(event) => form.setData('limit', event.target.value.replace(/\D/g, ''))} error={form.errors.limit} />
            <Button type="submit" busy={form.processing} className="w-full">Save</Button>
            {account && <Button look="line" className="w-full" onClick={() => save(null)}>Stop. They pay for each home at once</Button>}
        </form>
    );
}

function Take() {
    const [[first, last]] = useState(() => { const at = new Date(); return [new Date(Date.UTC(at.getFullYear(), at.getMonth() - 1, 1)), new Date(Date.UTC(at.getFullYear(), at.getMonth(), 0))].map((one) => one.toISOString().slice(0, 10)); });
    const [from, setFrom] = useState(first ?? '');
    const [to, setTo] = useState(last ?? '');
    return <div className="space-y-4"><p>Every invoice and refund, with GST, as a file for Excel.</p><div className="grid grid-cols-2 gap-3"><TextField label="From" type="date" value={from} onChange={(event) => setFrom(event.target.value)} /><TextField label="To" type="date" value={to} onChange={(event) => setTo(event.target.value)} /></div><a href={`/admin/money/download?from=${from}&to=${to}`} className="flex min-h-11 items-center justify-center gap-2 rounded-control bg-action px-5 font-semibold text-white hover:bg-action-dark"><Download size={18} aria-hidden />Download</a></div>;
}

import { Head, Link, router, useForm } from '@inertiajs/react';
import { CreditCard } from '@/ui/icons';
import { useState } from 'react';
import { formatDay, formatMoney, formatMonth } from '@/lib/format';
import { useMayOpen } from '@/lib/may-open';
import { Button, ButtonLink } from '@/ui/button';
import { Card, Empty, Notice, PageTitle } from '@/ui/card';
import { ColumnChart } from '@/ui/charts';
import { DataTable } from '@/ui/data-table';
import { Dialog } from '@/ui/dialog';
import { TextField } from '@/ui/field';
import { KpiGrid } from '@/ui/kpi';
import { BillStatus, type Bill } from './bill-status';
import { ComingBill, type Coming } from './coming';

type Payer = { name: string; email: string; abn: string | null };
type Show = 'all' | 'homes' | 'early' | 'subscription' | 'leads' | 'other';
const tabs: [Show, string][] = [['all', 'All'], ['homes', 'Homes'], ['early', 'Early Access'], ['subscription', 'Subscription'], ['leads', 'Leads'], ['other', 'Other']];
type Props = { coming: Coming[]; refused: { id: number; lender: string; words: string; reason: string | null; on: string }[]; agencyRole: { id: string; name: string } | null; show: Show; kinds: Record<Show, number>; self: boolean; monthly: { limit: number; used: number; on: string; next: number } | null; payer: Payer; method: string | null; owed: number; owedCount: number; late: number; months: { at: string; total: number }[]; next: { id: number; on: string; amount: number; words: string; home: string | null; mayChange: boolean }[]; bills: (Bill & { payer: string | null; back: { number: string; amount: number }[] })[]; older: string | null; newer: string | null };

export default function Billing({ coming, refused, agencyRole, show, kinds, self, monthly, payer, method, owed, owedCount, late, months, next, bills, older, newer }: Props) {
    const mayOpen = useMayOpen();
    const [open, setOpen] = useState<'details' | 'forget' | null>(null);
    const year = months.reduce((sum, one) => sum + one.total, 0);
    const first = next[0];
    return (
        <>
            <Head title="Invoices" />
            <PageTitle title={show === 'early' ? 'Early Access invoices' : show === 'subscription' ? 'Subscription invoices' : 'Invoices'} actions={mayOpen('/listings') || mayOpen('/sell') ? <ButtonLink href="/publish">Choose a package</ButtonLink> : undefined}>What you paid, what comes next, and every invoice.</PageTitle>
            {agencyRole && <div className="mb-4"><Notice><strong className="block">Looking for the invoices of {agencyRole.name}?</strong>You are here as yourself now. <button type="button" onClick={() => router.post('/roles/switch', { id: agencyRole.id }, { onSuccess: () => router.visit('/billing') })} className="min-h-11 font-semibold underline">Change to the agency</button></Notice></div>}
            {self && <div className="mb-4"><Notice>Here is what you pay yourself, and the invoices of your homes that the agency pays. The agency owner sees all of them.</Notice></div>}
            {refused.map((one) => <div key={one.id} className="mb-4"><Notice tone="warn"><strong className="block">{one.lender} did not say yes on {formatDay(one.on)}.</strong>{one.words}. Their reason: {(one.reason ?? '').replace(/[.!?]\s*$/, '')}. Nothing was paid. <Link href={`/billing/${one.id}`} className="font-semibold underline">See the order</Link></Notice></div>)}
            {late > 0 && <div className="mb-4"><Notice tone="bad"><strong className="block">{late === 1 ? 'One invoice is' : `${late} invoices are`} overdue.</strong>Your homes stay on the site. New ones wait until it is paid.</Notice></div>}
            <KpiGrid items={[
                { label: 'To pay now', value: formatMoney(owed), note: owedCount === 0 ? 'Nothing open' : `${owedCount} ${owedCount === 1 ? 'invoice' : 'invoices'}`, tone: late > 0 ? 'bad' : owedCount > 0 ? 'warn' : 'good' },
                monthly ? { label: 'Next monthly bill', value: formatMoney(monthly.next), note: `So far, for ${formatDay(monthly.on)}`, tone: 'plain' } : { label: 'Next payment', value: first ? formatMoney(first.amount) : 'None', note: first ? `On ${formatDay(first.on)}` : 'Nothing is planned', tone: 'plain' },
                { label: 'Paid this month', value: formatMoney(months.at(-1)?.total ?? 0), note: 'After refunds', tone: 'plain' },
                { label: 'Paid in 12 months', value: formatMoney(year), note: 'After refunds', tone: 'plain', trend: months.map((one) => one.total) },
            ]} />
            <div className="grid gap-4 2xl:grid-cols-[1.7fr_1fr] 2xl:items-start xl:gap-5">
                <div className="grid min-w-0 gap-4 xl:gap-5">
                    <Card title="Every invoice">
                        <nav aria-label="Kind of invoice" className="mb-4 flex flex-wrap gap-2">{tabs.filter(([key]) => key === 'all' || key === show || kinds[key] > 0).map(([key, label]) => <Link key={key} href={key === 'all' ? '/billing' : `/billing?show=${key}`} preserveScroll aria-current={show === key ? 'page' : undefined} className={`flex min-h-11 items-center gap-1.5 rounded-pill border px-4 font-medium ${show === key ? 'border-action bg-action text-white' : 'border-line-strong bg-surface hover:bg-canvas'}`}>{label}<span className={show === key ? '' : 'text-ink-soft'}>{kinds[key]}</span></Link>)}</nav>
                        <DataTable caption="Invoices" rows={bills} rowKey={(one) => one.id} empty={<Empty title="No invoices yet">They appear here when you buy something.</Empty>} columns={[
                            { key: 'number', label: 'Invoice', cell: (one) => <Link href={`/billing/${one.id}`} className="inline-flex min-h-11 items-center font-semibold text-action-dark hover:underline">{one.number}</Link> },
                            { key: 'for', label: 'For', cell: (one) => <span className="block wrap-anywhere md:min-w-44">{one.words}{one.payer && <span className="block text-sm text-ink-soft">{one.payer} pays</span>}{one.back.map((back) => <span key={back.number} className="block text-sm text-ink-soft">Refund {back.number}: {formatMoney(back.amount)}</span>)}</span> }, { key: 'on', label: 'Date', cell: (one) => formatDay(one.on) }, { key: 'total', label: 'Total', right: true, cell: (one) => formatMoney(one.total) }, { key: 'state', label: 'State', cell: (one) => <BillStatus bill={one} /> },
                            { key: 'open', label: 'Open', right: true, cell: (one) => <span className="flex justify-end gap-2">{!one.payer && ['open', 'late'].includes(one.status) && <ButtonLink href={`/billing/${one.id}`} className="px-3 whitespace-nowrap">Pay now</ButtonLink>}<ButtonLink plain look="line" href={`/billing/${one.id}/pdf`} aria-label={`PDF of ${one.number}`} className="px-3">PDF</ButtonLink></span> },
                        ]} />
                        {(older || newer) && <div className="mt-4 flex justify-between gap-3">{newer ? <ButtonLink look="line" href={newer}>Newer</ButtonLink> : <span />}{older && <ButtonLink look="line" href={older}>Older</ButtonLink>}</div>}
                    </Card>
                    <ComingBill rows={coming} />
                    <Card title="Paid by month"><ColumnChart title="Paid by month, in dollars" name="Dollars" height={200} labels={months.map((one) => formatMonth(one.at))} values={months.map((one) => Math.round(one.total / 100))} /></Card>
                </div>
                <div className="grid gap-4 md:grid-cols-2 2xl:grid-cols-1 xl:gap-5">
                    {monthly && <Card title="Your monthly bill"><p>Homes go live at once. You pay on the first of the month.</p><div role="meter" aria-label="Used of your limit" aria-valuemin={0} aria-valuemax={monthly.limit} aria-valuenow={monthly.used} className="mt-3 h-2.5 overflow-hidden rounded-pill bg-canvas"><div className={`h-full rounded-pill ${monthly.used > monthly.limit * 0.8 ? 'bg-commercial' : 'bg-action'}`} style={{ width: `${Math.min(100, (monthly.used * 100) / monthly.limit)}%` }} /></div><p className="mt-1.5 text-ink-soft">{formatMoney(monthly.used)} open, of at most {formatMoney(monthly.limit)}</p></Card>}
                    <Card title="Coming up">{next.length === 0 ? <p className="text-ink-soft">Nothing is planned.</p> : <ul>{next.slice(0, 8).map((one) => <li key={one.id} className="flex justify-between gap-4 border-t border-line py-3 first:border-0 first:pt-0"><span><strong className="block font-semibold">{one.home ?? one.words}</strong><span className="text-ink-soft">{formatDay(one.on)}{one.mayChange ? ', less if it sells first' : ''}</span></span><strong>{formatMoney(one.amount)}</strong></li>)}</ul>}{next.length > 8 && <p className="mt-2 text-ink-soft">And {next.length - 8} more.</p>}</Card>
                    <Card title="How you pay">{method ? <><p className="flex items-center gap-3 text-lg font-semibold"><CreditCard size={24} aria-hidden />{method}</p><p className="mt-1 text-ink-soft">Later payments use this.</p><Button look="line" className="mt-3" onClick={() => setOpen('forget')}>Remove</Button></> : <p className="text-ink-soft">Nothing is saved. When a package has a later payment, we save the card or account you use then.</p>}</Card>
                    <Card title="On your invoices"><p className="font-semibold">{payer.name}</p><p className="text-ink-soft wrap-anywhere">{payer.email}{payer.abn && <><br />ABN {payer.abn}</>}</p><Button look="line" className="mt-3" onClick={() => setOpen('details')}>Change</Button></Card>
                </div>
            </div>
            <Dialog title="On your invoices" open={open === 'details'} onClose={() => setOpen(null)}><Details payer={payer} done={() => setOpen(null)} /></Dialog>
            <Dialog title="Remove it?" open={open === 'forget'} onClose={() => setOpen(null)}><p className="mb-4">We then email you an invoice for each later payment, and you pay it yourself.</p><Button className="w-full" onClick={() => router.delete('/billing/method', { preserveScroll: true, onSuccess: () => setOpen(null) })}>Yes, remove it</Button></Dialog>
        </>
    );
}

function Details({ payer, done }: { payer: Payer; done: () => void }) {
    const form = useForm({ name: payer.name, email: payer.email, abn: payer.abn ?? '' });
    return <form className="space-y-4" onSubmit={(event) => { event.preventDefault(); form.put('/billing/details', { preserveScroll: true, onSuccess: done }); }}><TextField label="Name" required maxLength={120} value={form.data.name} onChange={(event) => form.setData('name', event.target.value)} error={form.errors.name} /><TextField label="Email for invoices" type="email" required value={form.data.email} onChange={(event) => form.setData('email', event.target.value)} error={form.errors.email} /><TextField label="ABN" inputMode="numeric" help="11 numbers. Leave empty if you have none" value={form.data.abn} onChange={(event) => form.setData('abn', event.target.value)} error={form.errors.abn} /><Button type="submit" busy={form.processing} className="w-full">Save</Button></form>;
}

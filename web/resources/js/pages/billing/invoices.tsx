import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';
import { formatDateTime, formatDay, formatMoney, formatNumber } from '@/lib/format';
import { Button } from '@/ui/button';
import { Badge, Card, Empty, PageTitle } from '@/ui/card';
import { DataTable } from '@/ui/data-table';
import { TextField } from '@/ui/field';
import { Download, FileText, Search } from '@/ui/icons';
import { KpiGrid } from '@/ui/kpi';
import { PageNumbers } from '@/ui/page-numbers';
import { Chips } from '../sharing/tabs';
import { BillStatus, type Bill } from './bill-status';
import { ComingBill, type Coming } from './coming';

type Row = Bill & { order: number; who: string; email: string; payer: string; kind: string; paidAt: string | null; left: number; back: Back[] };
/** Money that went back. It stands on a line of its own, under the payment. */
type Back = { id: number; number: string | null; cents: number; at: string; why: string; status: string };
type Line = Row & { refund?: Back };
const sent: Record<string, string> = { done: 'Given back', failed: 'Not sent' };
type Props = {
    coming: Coming[]; kind: string; title: string; words: string; kinds: Record<string, string>; state: string; states: Record<string, string>; search: string; page: number; pages: number; found: number; show: number;
    sums: { total: number; paid: number; open: number; open_count: number; late: number; late_count: number }; bills: Row[];
};

/** One page for every kind of invoice. The kind stands in the address, so each has its own line in the menu. */
export default function Invoices({ coming, kind, title, words, kinds, state, states, search, page, pages, found, show, sums, bills }: Props) {
    const [text, setText] = useState(search);
    const asked = (more: Record<string, string | number>) => Object.fromEntries(Object.entries({ kind, state, search: text.trim(), show, ...more }).filter(([key, value]) => value !== '' && value !== 'all' && !(key === 'show' && value === 25) && !(key === 'page' && value === 1)));
    const go = (more: Record<string, string | number>) => router.get('/admin/invoices', asked(more), { preserveState: true, preserveScroll: true });
    const isAll = kind === 'all';
    const lines: Line[] = bills.flatMap((one) => [one, ...one.back.map((refund) => ({ ...one, refund }))]);
    return (
        <>
            <Head title={title} />
            <PageTitle title={title} actions={<a href={`/admin/invoices/download?${new URLSearchParams(Object.entries(asked({})).map(([key, value]) => [key, String(value)]))}`} className="inline-flex min-h-11 items-center justify-center gap-2 rounded-control border border-line-strong bg-surface px-5 font-semibold hover:bg-canvas"><Download size={18} aria-hidden />Export</a>}>{words}</PageTitle>
            <KpiGrid items={[
                { label: 'Invoices', value: formatNumber(sums.total), note: 'All of this kind', tone: 'plain' }, { label: 'Paid', value: formatMoney(sums.paid), note: 'After refunds, with GST', tone: 'good' },
                { label: 'Pending', value: formatMoney(sums.open), note: `${formatNumber(sums.open_count)} to pay`, tone: sums.open_count > 0 ? 'warn' : 'plain' }, { label: 'Overdue', value: formatMoney(sums.late), note: sums.late_count === 0 ? 'None' : `${formatNumber(sums.late_count)} to call`, tone: sums.late_count > 0 ? 'bad' : 'good' },
            ]} />
            {/* On a phone the menu is closed, so the kinds stand here too. */}
            <nav aria-label="Kind of invoice" className="-mx-4 mb-4 flex gap-2 overflow-x-auto px-4 pb-1 [scrollbar-width:none] lg:hidden">{Object.entries(kinds).map(([key, label]) => <Link key={key} href={key === 'all' ? '/admin/invoices' : `/admin/invoices?kind=${key}`} aria-current={key === kind ? 'page' : undefined} className="flex min-h-11 items-center rounded-pill border border-line-strong bg-surface px-4 font-medium whitespace-nowrap aria-[current]:border-action aria-[current]:bg-action aria-[current]:text-white">{label.replace(' invoices', '')}</Link>)}</nav>
            {coming.length > 0 && <div className="mb-4 xl:mb-5"><ComingBill isHq rows={coming} /></div>}
            <Card>
                <form role="search" onSubmit={(event) => { event.preventDefault(); go({ page: 1 }); }} className="mb-4 flex items-end gap-2.5"><div className="min-w-0 flex-1"><TextField label="Invoice number, order ID, name, email or home" type="search" value={text} onChange={(event) => setText(event.target.value)} /></div><Button type="submit" className="min-h-12"><Search size={18} aria-hidden />Search</Button></form>
                <div className="mb-3 flex flex-wrap items-center justify-between gap-3"><Chips label="Status" items={Object.entries(states).map(([key, label]) => ({ key, label }))} value={state} onChange={(key) => go({ state: key, page: 1 })} />
                    <label className="flex items-center gap-2 text-ink-soft">Show <select value={show} onChange={(event) => go({ show: Number(event.target.value), page: 1 })} className="min-h-11 rounded-control border border-line-strong bg-surface px-3 text-ink">{[10, 25, 100].map((one) => <option key={one}>{one}</option>)}</select></label></div>
                <DataTable caption={title} rows={lines} rowKey={(one) => (one.refund ? `${one.id}-${one.refund.id}` : one.id)} empty={<Empty title="No invoices here" icon={FileText}>{search !== '' || state !== 'all' ? 'Try another word or status.' : 'A new one comes here by itself, as soon as somebody pays or gets a bill.'}</Empty>} columns={[
                    { key: 'number', label: 'Invoice', cell: (one) => (one.refund ? <span><strong className="inline-flex min-h-11 items-center font-semibold">{one.refund.number ?? 'Refund'}</strong><span className="block text-sm text-ink-soft">Of {one.number}</span></span> : <span><a href={`/admin/money/${one.id}/pdf`} className="inline-flex min-h-11 items-center font-semibold text-action-dark hover:underline">{one.number}</a><span className="block text-sm text-ink-soft">Order {one.order}</span></span>) },
                    { key: 'who', label: 'Member', cell: (one) => <span className="wrap-anywhere"><strong className="block font-semibold">{one.who}</strong><span className="text-sm text-ink-soft">{one.payer !== one.who ? `${one.payer} pays` : one.email}</span></span> },
                    { key: 'for', label: 'For', cell: (one) => (one.refund ? <span className="wrap-anywhere">Refund: {one.words}<span className="block text-sm text-ink-soft">{one.refund.why}</span></span> : <span className="wrap-anywhere">{one.words}{isAll && <span className="block text-sm text-ink-soft">{one.kind}</span>}</span>) },
                    { key: 'total', label: 'Amount', right: true, cell: (one) => (one.refund ? <span className="font-semibold whitespace-nowrap">−{formatMoney(one.refund.cents)}</span> : <span className="whitespace-nowrap">{formatMoney(one.total)}{one.left > 0 && one.left !== one.total && <span className="block text-sm text-ink-soft">{formatMoney(one.left)} left</span>}</span>) },
                    { key: 'on', label: 'Date', cell: (one) => (one.refund ? <span className="whitespace-nowrap">{formatDay(one.refund.at.slice(0, 10))}</span> : <span className="whitespace-nowrap">{formatDay(one.on)}{one.left > 0 && one.due && <span className="block text-sm text-ink-soft">Due {formatDay(one.due)}</span>}</span>) },
                    { key: 'paid', label: 'Paid', cell: (one) => (one.refund ? <span>{formatDateTime(one.refund.at)}{one.paidWith && <span className="block text-sm text-ink-soft">Back to {one.paidWith}</span>}</span> : (one.paidAt ? <span>{formatDateTime(one.paidAt)}{one.paidWith && <span className="block text-sm text-ink-soft">{one.paidWith}</span>}</span> : <span className="text-ink-soft">Not yet</span>)) },
                    { key: 'state', label: 'Status', cell: (one) => (one.refund ? <Badge tone={one.refund.status === 'failed' ? 'bad' : one.refund.status === 'done' ? 'plain' : 'warn'}>{sent[one.refund.status] ?? 'On its way'}</Badge> : <BillStatus bill={one} />) },
                    { key: 'do', label: 'Open', cell: (one) => <a href={`/admin/money/${one.id}/pdf${one.refund?.number ? `?refund=${one.refund.number}` : ''}`} aria-label={`Download ${one.refund?.number ?? one.number}`} className="grid size-11 place-items-center rounded-control text-action-dark hover:bg-canvas"><Download size={19} aria-hidden /></a> },
                ]} />
                <PageNumbers page={page} pages={pages} go={(to) => go({ page: to })} />
                {found > 0 && <p className="mt-3 text-center text-sm text-ink-soft">{formatNumber(found)} in all</p>}
            </Card>
        </>
    );
}

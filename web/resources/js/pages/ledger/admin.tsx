import { Head, router, useForm } from '@inertiajs/react';
import { BadgeCheck, FileDown, PenLine, TriangleAlert } from '@/ui/icons';
import { useState } from 'react';
import { formatDateTime, formatMoney, formatMonth, formatNumber } from '@/lib/format';
import { Button, ButtonLink } from '@/ui/button';
import { Card, Empty, Notice, PageTitle } from '@/ui/card';
import { ColumnChart } from '@/ui/charts';
import { DataTable } from '@/ui/data-table';
import { Dialog } from '@/ui/dialog';
import { SelectField, TextField } from '@/ui/field';
import { KpiGrid } from '@/ui/kpi';

type Account = { key: string; label: string; open: number; close: number; owed: boolean };
type Posting = { id: number; number: string; at: string; topic: string; title: string; words: string; by: string | null; lines: { account: string; name: string | null; cents: number }[] };
type Props = { period: string; label: string; periods: { value: string; label: string }[]; accounts: Account[]; proof: { at: string; postings: number; problems: string[] } | null; member: string; topic: string; trend: { at: string; owed: number }[]; postings: Posting[]; older: string | null; newer: string | null };

const button = 'inline-flex min-h-11 items-center justify-center gap-2 rounded-control border border-line-strong bg-surface px-4 font-semibold hover:bg-canvas';

export default function LedgerPage({ period, label, periods, accounts, proof, member, trend, postings, older, newer }: Props) {
    const [open, setOpen] = useState(false);
    const [email, setEmail] = useState(member);
    const at = (key: string) => accounts.find((one) => one.key === key) ?? { open: 0, close: 0 };
    const owed = accounts.filter((one) => one.owed).reduce((sum, one) => sum + one.close, 0);
    const go = (next: Record<string, string>) => router.get('/admin/ledger', { period, member: email, ...next }, { preserveState: true, preserveScroll: true });
    const kept = at('sre').close - at('sre').open;
    return (
        <>
            <Head title="Ledger" />
            <PageTitle title="Ledger" actions={<Button look="line" onClick={() => setOpen(true)}><PenLine size={18} aria-hidden />Correct</Button>}>Every movement of money for members. Nothing is ever changed: a mistake is put right with a new entry.</PageTitle>
            <div className="mb-4">{proof === null ? <Notice>The first proof runs tonight.</Notice> : proof.problems.length > 0 ? <Notice tone="bad"><span className="flex gap-3"><TriangleAlert size={22} aria-hidden className="mt-0.5 shrink-0" /><span><strong>Something is not right.</strong> {proof.problems.join(' ')} Do not pay anyone until this is solved.</span></span></Notice> : <Notice tone="good"><span className="flex gap-3"><BadgeCheck size={22} aria-hidden className="mt-0.5 shrink-0" /><span>All {formatNumber(proof.postings)} entries balance, and none was changed. Checked {formatDateTime(proof.at)}.</span></span></Notice>}</div>
            <KpiGrid items={[
                { label: 'SRE owes members', value: formatMoney(owed), note: 'Now or later', tone: 'plain' }, { label: 'Available to them', value: formatMoney(at('ready').close), note: 'Ready to be paid', tone: 'warn' },
                { label: 'Paid out', value: formatMoney(at('paid').close - at('paid').open), note: label, tone: 'plain' }, { label: kept < 0 ? 'Given by SRE' : 'Kept by SRE', value: formatMoney(Math.abs(kept)), note: kept < 0 ? `${label}, more than came in` : label, tone: kept < 0 ? 'plain' : 'good' },
            ]} />
            <div className="mb-4 grid gap-4 lg:mb-5 lg:grid-cols-[1.4fr_1fr] lg:items-start lg:gap-5">
                <Card title="Accounts">
                    <div className="mb-4 grid gap-3 sm:grid-cols-[1fr_auto] sm:items-end"><SelectField label="Time" value={period} onChange={(event) => go({ period: event.target.value })} options={periods} /><div className="grid grid-cols-2 gap-2.5"><a href={`/admin/ledger/table?period=${period}`} className={button}><FileDown size={18} aria-hidden />Entries</a><a href={`/admin/ledger/owed?period=${period}`} className={button}><FileDown size={18} aria-hidden />Members</a></div></div>
                    <DataTable caption="Accounts" rows={accounts} rowKey={(one) => one.key} empty="" columns={[
                        { key: 'label', label: 'Account', cell: (one) => <span className="font-semibold">{one.label}</span> }, { key: 'open', label: 'Start', right: true, cell: (one) => formatMoney(one.open) }, { key: 'change', label: 'Change', right: true, cell: (one) => formatMoney(one.close - one.open) }, { key: 'close', label: 'End', right: true, cell: (one) => <strong>{formatMoney(one.close)}</strong> },
                    ]} />
                    <p className="mt-3 flex justify-between rounded-control bg-canvas px-4 py-3 font-semibold"><span>Together</span><span>{formatMoney(accounts.reduce((sum, one) => sum + one.close, 0))}</span></p>
                </Card>
                <Card title="Owed to members" note="end of each month, in dollars"><ColumnChart title="Owed to members" name="Dollars" labels={trend.map((one) => formatMonth(one.at))} values={trend.map((one) => Math.max(0, Math.round(one.owed / 100)))} /></Card>
            </div>
            <Card title="Entries" note={label}>
                <form className="mb-4 grid gap-2.5 sm:grid-cols-[1fr_auto] sm:items-end" onSubmit={(event) => { event.preventDefault(); go({}); }}><TextField label="Only this member" type="email" placeholder="Email" value={email} onChange={(event) => setEmail(event.target.value)} /><Button type="submit" look="line">Show</Button></form>
                {postings.length === 0 ? <Empty title="No entries here">Choose another time, or another member.</Empty> : <ul>{postings.map((one) => (
                    <li key={one.id} className="grid gap-2 border-t border-line py-4 first:border-0 first:pt-0 lg:grid-cols-[1fr_1fr] lg:gap-6"><div className="min-w-0"><p className="font-semibold">{one.title}</p><p className="wrap-anywhere">{one.words}</p><p className="text-sm text-ink-soft">{one.number}, {formatDateTime(one.at)}{one.by && `, by ${one.by}`}</p></div><ul>{one.lines.map((line, index) => <li key={index} className="flex justify-between gap-3 py-0.5"><span className="min-w-0 wrap-anywhere">{line.account}{line.name && <span className="text-ink-soft">, {line.name}</span>}</span><span className="font-semibold whitespace-nowrap">{formatMoney(line.cents)}</span></li>)}</ul></li>
                ))}</ul>}
                {(older || newer) && <div className="mt-4 grid grid-cols-2 gap-2.5">{newer ? <ButtonLink href={newer} look="line">Newer</ButtonLink> : <span />}{older && <ButtonLink href={older} look="line">Older</ButtonLink>}</div>}
            </Card>
            <Dialog title="Correct a wallet" open={open} onClose={() => setOpen(false)}><Correct done={() => setOpen(false)} /></Dialog>
        </>
    );
}

function Correct({ done }: { done: () => void }) {
    const form = useForm({ email: '', amount: '', reason: '' });
    return (
        <form className="space-y-4" onSubmit={(event) => { event.preventDefault(); form.post('/admin/ledger/correct', { preserveScroll: true, onSuccess: done }); }}>
            <p>This writes a new entry. Nothing old changes. If you have a second person at SRE, they must agree first.</p>
            <TextField required label="Member's email" type="email" value={form.data.email} onChange={(event) => form.setData('email', event.target.value)} error={form.errors.email} />
            <TextField required label="Amount ($)" help="With a minus, it is taken away." inputMode="text" value={form.data.amount} onChange={(event) => form.setData('amount', event.target.value)} error={form.errors.amount} />
            <TextField required label="Why?" help="The member reads this." maxLength={250} value={form.data.reason} onChange={(event) => form.setData('reason', event.target.value)} error={form.errors.reason} />
            <Button type="submit" busy={form.processing} className="w-full">Write the correction</Button>
        </form>
    );
}

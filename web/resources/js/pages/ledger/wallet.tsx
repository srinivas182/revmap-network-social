import { Head, Link } from '@inertiajs/react';
import { CalendarClock, ChevronRight, Hourglass, SearchCheck } from '@/ui/icons';
import { formatDateTime, formatMoney, formatMonth, formatWholeDay } from '@/lib/format';
import { ButtonLink } from '@/ui/button';
import { Card, Empty, PageTitle } from '@/ui/card';
import { ColumnChart } from '@/ui/charts';
import { KpiGrid } from '@/ui/kpi';

export type Movement = { number: string; at: string; title: string; words: string; why: string[]; cents: number; left: number };
type Coming = { title: string; about: string; cents: number; on: string | null; isHeld: boolean };
type Props = { canMove: boolean; leaving: number; available: number; pending: number; check: number; paid: number; coming: Coming[]; rows: Movement[]; month: string; months: { at: string; money: number }[]; statements: { key: string; label: string; isOver: boolean }[] };

export default function Wallet({ canMove, leaving, available, pending, check, paid, coming, rows, month, months, statements }: Props) {
    return (
        <>
            <Head title="My wallet" />
            <PageTitle title="My wallet" actions={<><ButtonLink href="/rewards" look="line">My rewards</ButtonLink><ButtonLink href="/search">Share a home</ButtonLink></>}>What is yours now, what comes, and why.</PageTitle>
            <section aria-label="Available" className="mb-4 rounded-card bg-action p-5 text-white sm:p-7 lg:mb-5">
                <p className="text-lg">Available</p>
                <p className="mt-1 text-4xl font-bold sm:text-5xl">{formatMoney(available)}</p>
                <p className="mt-2">{available < 0 ? 'A customer got money back after you were paid. We take this from your next rewards. You do not have to pay it.' : available > 0 ? (canMove ? 'Yours. Move it to your bank when you like.' : 'Yours. Soon you can move it to your bank from here.') : 'Money comes here when a reward is ready.'}</p>
                <p className="mt-1 text-sm">Money back for an invoice does not come here. It goes to the card or bank you paid with. See <Link href="/billing" className="font-semibold underline">Invoices</Link>.</p>
                {canMove && <Link href="/payout" className="mt-4 inline-flex min-h-12 w-full items-center justify-center rounded-control bg-white px-5 font-semibold text-action-dark hover:bg-action-soft sm:w-64">Move to my bank</Link>}
            </section>
            <KpiGrid items={[
                { label: 'Pending', value: formatMoney(pending), note: 'Waits for a sale, or for the days after it', tone: 'plain' }, { label: 'Being checked', value: formatMoney(check), note: check > 0 ? 'A person at SRE looks at it' : 'Nothing now', tone: check > 0 ? 'warn' : 'plain' }, { label: 'Paid to you', value: formatMoney(paid), note: leaving > 0 ? `${formatMoney(leaving)} waits for SRE to send it` : 'Until today', tone: paid > 0 ? 'good' : 'plain' },
            ]} />
            <div className="grid gap-4 lg:grid-cols-[1.5fr_1fr] lg:items-start lg:gap-5">
                <div className="grid gap-4 lg:gap-5">
                    <Card title="This month" note={month}>{rows.length === 0 ? <Empty title="Nothing yet this month">Older months are in your statements.</Empty> : <Movements rows={rows} />}</Card>
                    {months.some((one) => one.money !== 0) && <Card title="Added each month" note="in dollars, after refunds"><ColumnChart title="Added each month" name="Dollars" labels={months.map((one) => formatMonth(one.at))} values={months.map((one) => Math.max(0, Math.round(one.money / 100)))} /></Card>}
                </div>
                <div className="grid gap-4 lg:gap-5">
                    <Card title="Coming">{coming.length === 0 ? <p className="text-ink-soft">Nothing is on its way.</p> : <ul>{coming.slice(0, 8).map((one, index) => { const Icon = one.isHeld ? SearchCheck : one.on ? CalendarClock : Hourglass; return <li key={index} className="flex gap-3 border-t border-line py-3 first:border-0 first:pt-0"><Icon size={21} aria-hidden className="mt-0.5 shrink-0 text-ink-soft" /><span className="min-w-0 flex-1"><strong className="block font-semibold">{one.title}</strong>{one.about !== '' && <span className="block text-sm">{one.about}</span>}<span className="text-ink-soft">{one.isHeld ? 'Being checked' : one.on ? `Ready on ${formatWholeDay(one.on)}` : 'Waits for the sale'}</span></span><strong>{formatMoney(one.cents)}</strong></li>; })}</ul>}{coming.length > 8 && <Link href="/rewards" className="mt-2 inline-flex min-h-11 items-center font-medium text-action-dark hover:underline">See all {coming.length}</Link>}</Card>
                    <Card title="Statements">
                        <ul>{statements.map((one) => <li key={one.key} className="border-t border-line first:border-0"><Link href={`/wallet/${one.key}`} className="flex min-h-13 items-center justify-between gap-3 hover:text-action-dark"><span>{one.label}{!one.isOver && <span className="ml-2 text-ink-soft">until today</span>}</span><ChevronRight size={20} aria-hidden className="text-ink-soft" /></Link></li>)}</ul>
                        <p className="mt-3 text-sm text-ink-soft">Rewards may count as income. An accountant can tell you.</p>
                    </Card>
                </div>
            </div>
        </>
    );
}

export function Movements({ rows }: { rows: Movement[] }) {
    return <ul>{rows.map((one, index) => <li key={`${one.number}${index}`} className="flex items-start gap-4 border-t border-line py-3.5 first:border-0 first:pt-0"><span className="min-w-0 flex-1"><strong className="block font-semibold">{one.title}</strong><span className="block wrap-anywhere">{one.words}</span>{one.why.map((why) => <span key={why} className="block text-sm font-medium wrap-anywhere">{why}</span>)}<span className="text-sm text-ink-soft">{formatDateTime(one.at)}, {one.number}</span></span><span className="shrink-0 text-right"><strong className={`block text-lg ${one.cents < 0 ? 'text-bad' : 'text-good'}`}>{one.cents > 0 ? '+' : ''}{formatMoney(one.cents)}</strong><span className="text-sm text-ink-soft">{formatMoney(one.left)}</span></span></li>)}</ul>;
}



import { Head, Link } from '@inertiajs/react';
import { formatDateTime, formatDay, formatMoney, formatNumber } from '@/lib/format';
import { ButtonLink } from '@/ui/button';
import { Badge, Card, Empty, Notice, PageTitle } from '@/ui/card';
import { ColumnChart, RankBars } from '@/ui/charts';
import { DataTable } from '@/ui/data-table';
import { KpiGrid } from '@/ui/kpi';
import type { Tone } from '@/ui/tone';

export type Row = { id: number; who: string; name: string | null; about: string; share: string; amount: number; back: number; left: number; status: string; label: string; readyOn: string | null; paidAt: string; signs: string[]; /** Introduction with its level, or marketing. */ type?: string; /** The percent, and of which sum. */ of?: string | null; /** First payment, last payment, difference and so on. */ payment?: string | null; invoice?: string | null };
type State = { key: string; label: string; money: number; total: number };
type Props = { show: string; states: State[]; weeks: { at: string; sre: number; people: number }[]; who: { label: string; value: number }[]; rewards: Row[]; older: string | null; newer: string | null; rules: number };

/** What each list is for, in one look. */
const told: Record<string, string> = {
    waiting: 'These wait for the sale, or for the days after it. Nobody can take this money yet. A payment of a home makes a payout only after the home is sold, or after the package is over.',
    ready: 'The sale and the waiting days are over. This money is in the wallet of the member, and they can ask for it.',
    kept: 'The part of a payment that SRE keeps: its own admin fee, a level where nobody stands (nobody invited that person), and a part that nobody earned. It is never paid out.',
    cancelled: 'The customer got the money back, or a person at SRE said no.',
};

export const tones: Record<string, Tone> = { check: 'warn', waiting: 'info', ready: 'good', cancelled: 'bad', kept: 'plain' };

export default function Rewards({ show, states, weeks, who, rewards, older, newer, rules }: Props) {
    const state = (key: string) => states.find((one) => one.key === key) ?? { key, label: '', money: 0, total: 0 };
    const any = states.some((one) => one.total > 0);
    return (
        <>
            <Head title="Rewards" />
            <PageTitle title="Rewards" actions={<ButtonLink href="/admin/rewards/rules" look="line">Rules</ButtonLink>}>Every cent of a payment has a place here, with who gets it and why.</PageTitle>
            {rules === 0 && <div className="mb-4"><Notice tone="warn">No rule is live, so nobody earns anything. <Link href="/admin/rewards/rules" className="font-semibold underline">Open the rules</Link></Notice></div>}
            <KpiGrid items={[
                { label: 'To check', value: formatNumber(state('check').total), note: formatMoney(state('check').money), tone: state('check').total > 0 ? 'warn' : 'good', href: '/admin/rewards?show=check' }, { label: 'Pending', value: formatMoney(state('waiting').money), note: `${formatNumber(state('waiting').total)} rewards`, tone: 'plain', href: '/admin/rewards?show=waiting' },
                { label: 'Ready', value: formatMoney(state('ready').money), note: 'Earned by people', tone: 'good', href: '/admin/rewards?show=ready' }, { label: 'Kept by SRE', value: formatMoney(state('kept').money + state('cancelled').money), note: 'Of the same payments', tone: 'plain', href: '/admin/rewards?show=kept' },
            ]} />
            {any && <div className="mb-4 grid gap-4 lg:mb-5 lg:grid-cols-[1.6fr_1fr] lg:gap-5"><Card title="For people, by week" note="12 weeks, in dollars"><ColumnChart title="For people, by week" name="Dollars" labels={weeks.map((one) => formatDay(one.at))} values={weeks.map((one) => Math.round(one.people / 100))} /></Card><Card title="Who earns" note="in dollars">{who.length > 0 ? <RankBars items={who} /> : <p className="text-ink-soft">Nobody yet.</p>}</Card></div>}
            <nav aria-label="Show" className="mb-3 flex gap-2 overflow-x-auto pb-1">{states.map((one) => <Link key={one.key} href={`/admin/rewards?show=${one.key}`} preserveScroll aria-current={one.key === show ? 'page' : undefined} className={`inline-flex min-h-11 items-center rounded-pill px-4 font-medium whitespace-nowrap ${one.key === show ? 'bg-action text-white' : 'border border-line-strong bg-surface'}`}>{one.label} {formatNumber(one.total)}</Link>)}</nav>
            <Card>{told[show] && <p className="mb-4 rounded-control bg-canvas px-4 py-3">{told[show]}</p>}<DataTable caption="Rewards" rows={rewards} rowKey={(one) => one.id} empty={<Empty title={show === 'check' ? 'Nothing to check' : 'Nothing here'}>{show === 'check' ? 'A reward comes here when the rule asks for a yes, or when something looks wrong.' : 'Rewards come when customers pay.'}</Empty>} columns={[
                { key: 'who', label: 'Who', cell: (one) => <Link href={`/admin/rewards/${one.id}`} className="inline-flex min-h-11 flex-col justify-center font-semibold text-action-dark hover:underline">{one.name ?? one.who}{one.name && <span className="font-normal text-ink-soft">{one.type ?? one.who}</span>}</Link> }, { key: 'about', label: 'For', cell: (one) => <span>{one.about}<span className="block text-ink-soft">{[one.payment, one.invoice && `invoice ${one.invoice}`, `paid ${formatDateTime(one.paidAt)}`].filter(Boolean).join(', ')}</span></span> }, { key: 'share', label: 'Share', cell: (one) => one.of ?? one.share },
                { key: 'left', label: 'Amount', right: true, cell: (one) => <strong>{formatMoney(one.left)}</strong> }, { key: 'state', label: 'Now', cell: (one) => one.signs.length > 0 ? <span className="flex flex-wrap gap-1.5">{one.signs.map((sign) => <Badge key={sign} tone="bad">{sign}</Badge>)}</span> : <Badge tone={tones[one.status]}>{one.status === 'waiting' ? (one.readyOn ? `Ready ${formatDateTime(one.readyOn)}` : 'Waits for the sale') : one.label}</Badge> },
            ]} />
                {(older || newer) && <div className="mt-4 grid grid-cols-2 gap-2.5">{newer ? <ButtonLink href={newer} look="line">Newer</ButtonLink> : <span />}{older && <ButtonLink href={older} look="line">Older</ButtonLink>}</div>}
            </Card>
        </>
    );
}

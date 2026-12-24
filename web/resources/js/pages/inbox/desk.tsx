import { Head, Link } from '@inertiajs/react';
import { Flag } from 'lucide-react';
import { formatDateTime, formatDay, formatNumber } from '@/lib/format';
import { ButtonLink } from '@/ui/button';
import { Badge, Card, Empty, PageTitle } from '@/ui/card';
import { ColumnChart, RankBars } from '@/ui/charts';
import { KpiGrid } from '@/ui/kpi';

type Ticket = { id: number; name: string; about: string; words: string | null; topic: string | null; isUrgent: boolean; dueAt: string | null; isLate: boolean; at: string; staff: string | null; helped: boolean | null };
type Props = { show: string; older: string | null; newer: string | null; reports: number; tickets: Ticket[]; numbers: { waiting: number; late: number; came: number; wait: number | null; good: number | null }; days: { at: string; total: number }[]; topics: { label: string; value: number }[] };
const tabs = [['waiting', 'Waiting'], ['mine', 'Mine'], ['answered', 'Answered'], ['done', 'Done']] as const;
const howLong = (minutes: number | null) => (minutes === null ? 'None yet' : minutes < 60 ? `${minutes} min` : `${+(minutes / 60).toFixed(1)} h`);

export default function Desk({ show, older, newer, reports, tickets, numbers, days, topics }: Props) {
    return (
        <>
            <Head title="Help desk" />
            <PageTitle title={numbers.late > 0 ? `${numbers.late} ${numbers.late === 1 ? 'person waits' : 'people wait'} too long` : numbers.waiting > 0 ? `${numbers.waiting} ${numbers.waiting === 1 ? 'person is' : 'people are'} waiting` : 'Everyone has an answer'} actions={<ButtonLink href="/admin/support/reports" look={reports > 0 ? 'action' : 'line'}><Flag size={18} aria-hidden />Reports ({reports})</ButtonLink>}>Whoever waits longest is first.</PageTitle>
            <KpiGrid items={[
                { label: 'Waiting now', value: formatNumber(numbers.waiting), note: numbers.late > 0 ? `${numbers.late} late` : 'None is late', tone: numbers.late > 0 ? 'bad' : 'good' },
                { label: 'First answer', value: howLong(numbers.wait), note: 'Half are faster, 30 days', tone: 'plain' },
                { label: 'Said it helped', value: numbers.good === null ? 'None yet' : `${numbers.good}%`, note: 'Last 30 days', tone: numbers.good === null ? 'plain' : numbers.good >= 80 ? 'good' : 'warn' },
                { label: 'Requests', value: formatNumber(numbers.came), note: 'Last 30 days', tone: 'plain' },
            ]} />
            <div className="grid gap-4 lg:grid-cols-[1.7fr_1fr] lg:items-start lg:gap-5">
                <div className="min-w-0">
                    <div className="mb-3 flex gap-2" role="group" aria-label="Which ones">{tabs.map(([key, label]) => <Link key={key} href={key === 'waiting' ? '/admin/support' : `/admin/support?show=${key}`} aria-current={show === key ? 'true' : undefined} className={`flex min-h-11 flex-auto items-center justify-center rounded-pill px-3 font-medium ${show === key ? 'bg-action text-white' : 'border border-line-strong bg-surface hover:bg-canvas'}`}>{label}</Link>)}</div>
                    <Card>{tickets.length === 0 ? <Empty title="Nothing here">New requests come here by themselves.</Empty> : <ul>{tickets.map((one) => (
                        <li key={one.id} className="border-t border-line first:border-0"><Link href={`/admin/support/${one.id}`} className="block py-3.5 hover:text-action-dark">
                            <span className="flex flex-wrap items-center gap-2"><strong className="font-semibold">{one.about}</strong>{one.isUrgent && <Badge tone="bad">Safety</Badge>}{one.isLate ? <Badge tone="bad">Late since {formatDateTime(one.dueAt ?? one.at)}</Badge> : one.dueAt && <Badge tone="info">Before {formatDateTime(one.dueAt)}</Badge>}{one.helped !== null && <Badge tone={one.helped ? 'good' : 'warn'}>{one.helped ? 'Helped' : 'Did not help'}</Badge>}</span>
                            <span className="mt-0.5 block truncate text-ink-soft">{one.words}</span>
                            <span className="mt-0.5 block text-sm text-ink-soft">{one.name}, {one.topic}{one.staff ? `, ${one.staff} looks after it` : ''}</span>
                        </Link></li>
                    ))}</ul>}</Card>
                    {(older || newer) && <div className="mt-3 grid grid-cols-2 gap-2.5">{newer ? <ButtonLink href={newer} look="line">Newer</ButtonLink> : <span />}{older && <ButtonLink href={older} look="line">Older</ButtonLink>}</div>}
                </div>
                <div className="grid min-w-0 gap-4 lg:gap-5">
                    <Card title="Requests by day" note="last 14 days"><ColumnChart title="Help requests by day" name="Requests" labels={days.map((one) => formatDay(one.at))} values={days.map((one) => one.total)} /></Card>
                    <Card title="What they ask about" note="30 days"><RankBars items={topics} /></Card>
                </div>
            </div>
        </>
    );
}

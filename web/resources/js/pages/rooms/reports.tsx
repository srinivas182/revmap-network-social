import { Head, router } from '@inertiajs/react';
import { formatDateTime, formatNumber } from '@/lib/format';
import { Button } from '@/ui/button';
import { Badge, Card, Empty, PageTitle } from '@/ui/card';
import { ShieldCheck } from '@/ui/icons';
import { KpiGrid } from '@/ui/kpi';

type Report = { id: number; group: string; who: string; whoId: number | null; why: string; total: number; at: string; lines: { id: number; who: string; words: string; isIt: boolean }[] };
type Props = { reports: Report[]; rooms: { id: number; name: string; people: number; week: number; isShut: boolean; isOpen: boolean }[] };

/** What people reported in group rooms, and the rooms themselves. SRE sees the lines around a report and nothing else. */
export default function RoomReports({ reports, rooms }: Props) {
    const decide = (id: number, decision: string) => router.put(`/admin/rooms/reports/${id}`, { decision }, { preserveScroll: true });
    return (
        <>
            <Head title="Group rooms" />
            <PageTitle title="Group rooms">The managers of each group look after their room. You decide about what someone reports.</PageTitle>
            <KpiGrid items={[{ label: 'To decide', value: formatNumber(reports.length), note: reports.length ? 'Oldest first' : 'Nothing waits', tone: reports.length ? 'warn' : 'good' }, { label: 'Open rooms', value: formatNumber(rooms.filter((one) => one.isOpen && !one.isShut).length), note: `Of ${formatNumber(rooms.length)}`, tone: 'plain' }, { label: 'People', value: formatNumber(rooms.reduce((sum, one) => sum + one.people, 0)), note: 'In all rooms', tone: 'plain' }, { label: 'Messages', value: formatNumber(rooms.reduce((sum, one) => sum + one.week, 0)), note: 'Last 7 days', tone: 'plain' }]} />
            <div className="grid gap-4 *:min-w-0 xl:grid-cols-[1.6fr_1fr] xl:items-start xl:gap-5">
                <div className="grid gap-4">{reports.length === 0 ? <Card><Empty title="Nothing to decide" icon={ShieldCheck}>When someone reports a message, it stands here with the lines around it.</Empty></Card> : reports.map((one) => (
                    <Card key={one.id}><div className="mb-3 flex flex-wrap items-center gap-2"><Badge tone="bad">{one.why}</Badge><strong>{one.group}</strong><span className="text-sm text-ink-soft">{formatDateTime(one.at)}, {one.total === 1 ? '1 person' : `${one.total} people`} told us</span></div>
                        <ul className="mb-4 grid gap-1.5">{one.lines.map((line) => <li key={line.id} className={`rounded-xl px-3.5 py-2 wrap-anywhere ${line.isIt ? 'bg-bad-soft ring-1 ring-bad' : 'bg-canvas'}`}><strong className="font-semibold">{line.who}: </strong>{line.words}</li>)}</ul>
                        <div className="grid gap-2.5 sm:grid-cols-3"><Button look="line" onClick={() => decide(one.id, 'fine')}>It is fine</Button><Button onClick={() => decide(one.id, 'removed')}>Remove it</Button><Button look="danger" onClick={() => decide(one.id, 'stopped')}>Remove, and stop {one.who.split(' ')[0]}</Button></div>
                    </Card>))}</div>
                <Card title="Rooms">{rooms.length === 0 ? <p className="text-ink-soft">No group opened a room yet.</p> : <ul>{rooms.map((one) => <li key={one.id} className="flex items-center gap-3 border-t border-line py-2.5 first:border-0"><span className="min-w-0 flex-1"><strong className="block truncate font-semibold">{one.name}</strong><span className="text-sm text-ink-soft">{formatNumber(one.people)} people, {formatNumber(one.week)} messages this week{!one.isOpen && !one.isShut && ', closed by the group'}</span></span><Button look={one.isShut ? 'line' : 'danger'} onClick={() => router.put(`/admin/rooms/${one.id}`, { on: !one.isShut }, { preserveScroll: true })}>{one.isShut ? 'Open again' : 'Close'}</Button></li>)}</ul>}</Card>
            </div>
        </>
    );
}

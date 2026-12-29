import { Head, Link } from '@inertiajs/react';
import { ChevronRight } from '@/ui/icons';
import { formatNumber } from '@/lib/format';
import { Badge, Card, Empty, PageTitle } from '@/ui/card';
import { KpiGrid } from '@/ui/kpi';

export type Row = { id: number; name: string; email: string; userId: number; role: string; business: string | null; abnOk: boolean | null; sentAt: string; waitingHours: number; renewal: boolean; agency: string | null; asks: string | null };
const waited = (hours: number) => (hours < 1 ? 'Just now' : hours < 48 ? `${hours} h` : `${Math.floor(hours / 24)} days`);

export default function Approvals({ waiting, total, decided, approved, hours }: { waiting: Row[]; total: number; decided: number; approved: number; hours: number | null }) {
    const oldest = waiting[0]?.waitingHours ?? 0;
    return (
        <>
            <Head title="Approvals" />
            <PageTitle title={total === 0 ? 'Nobody is waiting' : `${formatNumber(total)} waiting for approval`}>Oldest first. After each one, the next opens by itself.</PageTitle>
            <KpiGrid items={[
                { label: 'Waiting', value: formatNumber(total), note: total ? 'Open the first one' : 'All done', tone: total ? 'warn' : 'good' },
                { label: 'Longest wait', value: total ? waited(oldest) : 'None', note: 'Target under 24 h', tone: oldest >= 24 ? 'bad' : 'good' },
                { label: 'Usual time', value: hours === null ? 'No data yet' : `${hours} h`, note: 'Last 30 days', tone: hours !== null && hours > 24 ? 'warn' : 'plain' },
                { label: 'Approved', value: decided ? `${Math.round((approved / decided) * 100)}%` : 'No data yet', note: `${formatNumber(decided)} decided in 30 days`, tone: 'plain' },
            ]} />
            <Card title="Waiting">
                {waiting.length === 0 ? <Empty title="You are up to date">New requests appear here and on the dashboard.</Empty> : (
                    <ul>{waiting.map((row) => (
                        <li key={row.id} className="border-t border-line first:border-0"><Link href={`/admin/approvals/${row.id}`} prefetch className="flex min-h-18 items-center gap-3 py-2.5 hover:text-action-dark sm:gap-5">
                            <span className="min-w-0 flex-1"><strong className="block font-semibold">{row.business ?? row.name}</strong><span className="block text-ink-soft">{row.role}{row.business ? `, ${row.name}` : ''}</span></span>
                            <span className="flex flex-col items-end gap-1 sm:flex-row sm:items-center sm:gap-2.5">{(row.asks ?? row.agency) && <Badge tone="info">{row.asks ? `${row.asks} may say yes first` : `At ${row.agency}`}</Badge>}{row.renewal && <Badge tone="info">Renewal</Badge>}{row.abnOk !== null && <Badge tone={row.abnOk ? 'good' : 'bad'}>{row.abnOk ? 'ABN active' : 'ABN not active'}</Badge>}<Badge tone={row.waitingHours >= 24 ? 'warn' : 'plain'}>{waited(row.waitingHours)}</Badge></span>
                            <ChevronRight size={20} aria-hidden className="text-ink-soft" />
                        </Link></li>
                    ))}</ul>
                )}
            </Card>
        </>
    );
}

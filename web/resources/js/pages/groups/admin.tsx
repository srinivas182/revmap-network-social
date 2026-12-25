import { Head, Link } from '@inertiajs/react';
import { formatMoney, formatNumber } from '@/lib/format';
import { ButtonLink } from '@/ui/button';
import { Badge, Card, Empty, PageTitle } from '@/ui/card';
import { RankBars } from '@/ui/charts';
import { DataTable } from '@/ui/data-table';
import { KpiGrid } from '@/ui/kpi';

type Row = { id: number; name: string; status: string; waits: boolean; managers: number; supporters: number; raised: number };
type Props = { groups: Row[]; numbers: { live: number; waits: number; supporters: number; raised: number } };

export default function AdminGroups({ groups, numbers }: Props) {
    const top = [...groups].filter((one) => one.raised > 0).sort((a, b) => b.raised - a.raised).slice(0, 8);
    return (
        <>
            <Head title="Groups" />
            <PageTitle title="Community groups" actions={<ButtonLink href="/groups" look="line">See the public page</ButtonLink>}>SRE looks at each page before the public does.</PageTitle>
            <KpiGrid items={[{ label: 'Live', value: formatNumber(numbers.live), note: 'With a public page', tone: 'plain' }, { label: 'To look at', value: formatNumber(numbers.waits), note: numbers.waits > 0 ? 'Pages wait for you' : 'Nothing waits', tone: numbers.waits > 0 ? 'warn' : 'good' }, { label: 'Raised', value: formatMoney(numbers.raised), note: 'By all groups', tone: 'good' }, { label: 'Supporters', value: formatNumber(numbers.supporters), note: 'Share for a group', tone: 'plain' }]} />
            <div className="grid gap-4 lg:grid-cols-[1.7fr_1fr] lg:items-start lg:gap-5">
                <Card><DataTable caption="Groups" rows={groups} rowKey={(one) => one.id} empty={<Empty title="No groups yet">A group comes here after its check under People.</Empty>} columns={[
                    { key: 'name', label: 'Group', cell: (one) => <Link href={`/admin/groups/${one.id}`} className="inline-flex min-h-11 items-center font-semibold text-action-dark hover:underline">{one.name}</Link> }, { key: 'state', label: 'Now', cell: (one) => <Badge tone={one.waits ? 'warn' : one.status === 'live' ? 'good' : one.status === 'stopped' ? 'bad' : 'plain'}>{one.waits ? 'Look at it' : one.status === 'live' ? 'Live' : one.status === 'stopped' ? 'Stopped' : 'No page yet'}</Badge> },
                    { key: 'managers', label: 'Managers', right: true, cell: (one) => formatNumber(one.managers) }, { key: 'supporters', label: 'Supporters', right: true, cell: (one) => formatNumber(one.supporters) }, { key: 'raised', label: 'Raised', right: true, cell: (one) => formatMoney(one.raised) },
                ]} /></Card>
                <Card title="Raised most" note="in dollars">{top.length > 0 ? <RankBars items={top.map((one) => ({ label: one.name, value: Math.round(one.raised / 100) }))} /> : <p className="text-ink-soft">Nothing yet.</p>}</Card>
            </div>
        </>
    );
}

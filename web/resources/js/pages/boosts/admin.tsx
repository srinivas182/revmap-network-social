import { Head, Link } from '@inertiajs/react';
import { clockShortDay, clockTime } from '@/lib/clock';
import { formatDay, formatNumber } from '@/lib/format';
import { ButtonLink } from '@/ui/button';
import { Badge, Card, Empty, PageTitle } from '@/ui/card';
import { RankBars } from '@/ui/charts';
import { DataTable } from '@/ui/data-table';
import { KpiGrid } from '@/ui/kpi';
import { part, type Effect } from './parts';

type Line = Effect & { id: number; address: string; name: string; kind: string; live: boolean; free: boolean; ends: string; was: number };
type Props = { rows: Line[]; numbers: { boosts: number; featured: number; members: number; early: number; helped: number | null; judged: number }; busy: { label: string; value: number }[]; early: { id: number; address: string; opens: string; guests: number }[] };

const verdicts = { more: { label: 'More people', tone: 'good' }, less: { label: 'No more people', tone: 'warn' }, wait: { label: 'Too early', tone: 'plain' } } as const;

export default function AdminBoosts({ rows, numbers, busy, early }: Props) {
    return (
        <>
            <Head title="Seen first" />
            <PageTitle title="Seen first" actions={<><ButtonLink href="/admin/modules?find=seen%20first" look="line">Settings</ButtonLink><ButtonLink href="/admin/packages" look="line">Prices</ButtonLink></>}>Boosts, featured homes and Early Access, and if they help.</PageTitle>
            <KpiGrid items={[{ label: 'Did it help?', value: numbers.helped === null ? 'None yet' : `${numbers.helped}%`, note: numbers.judged === 0 ? 'Nothing to judge yet' : `More people looked, of ${formatNumber(numbers.judged)}`, tone: numbers.helped === null ? 'plain' : numbers.helped >= 70 ? 'good' : 'warn' }, { label: 'Boosted', value: formatNumber(numbers.boosts), note: 'Homes now', tone: 'plain' }, { label: 'Featured', value: formatNumber(numbers.featured), note: 'Homes now', tone: 'plain' }, { label: 'Early Access members', value: formatNumber(numbers.members), note: `${formatNumber(numbers.early)} homes to see`, tone: 'plain' }]} />
            <div className="grid gap-4 lg:grid-cols-[1.8fr_1fr] lg:items-start lg:gap-5">
                <Card title="What people bought"><DataTable caption="Boosts and featured homes" rows={rows} rowKey={(one) => one.id} empty={<Empty title="Nobody bought one yet">Set the prices under Packages, then turn on Boost and Featured.</Empty>} columns={[{ key: 'home', label: 'Home', cell: (one) => <span><Link href={`/boosts/${one.id}`} className="inline-flex min-h-11 items-center font-semibold text-action-dark hover:underline">{one.address}</Link><span className="block text-sm text-ink-soft">{one.name}{one.free ? ', again for free' : ''}</span></span> }, { key: 'end', label: 'Until', cell: (one) => (one.live ? formatDay(one.ends.slice(0, 10)) : <Badge>Ended</Badge>) }, { key: 'was', label: 'People a day', right: true, cell: (one) => `${part(one.was)} to ${one.people === null ? 'soon' : part(one.people)}` }, { key: 'did', label: 'Result', cell: (one) => <Badge tone={verdicts[one.verdict].tone}>{verdicts[one.verdict].label}</Badge> }]} /></Card>
                <div className="grid min-w-0 gap-4 lg:gap-5">
                    <Card title="Featured by postcode">{busy.length > 0 ? <RankBars items={busy} /> : <p className="text-ink-soft">Nothing yet.</p>}</Card>
                    <Card title="Early Access now">{early.length === 0 ? <p className="text-ink-soft">No home is in Early Access.</p> : <ul>{early.map((one) => <li key={one.id} className="border-t border-line py-2.5 first:border-0 first:pt-0"><p className="font-semibold">{one.address}</p><p className="text-ink-soft">Opens {clockShortDay(one.opens, 'Australia/Melbourne')}, {clockTime(one.opens, 'Australia/Melbourne')}{one.guests > 0 && `, ${one.guests} ${one.guests === 1 ? 'guest' : 'guests'}`}</p></li>)}</ul>}</Card>
                </div>
            </div>
        </>
    );
}

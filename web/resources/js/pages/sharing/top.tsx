import { Head, Link, router } from '@inertiajs/react';
import { formatDay, formatNumber } from '@/lib/format';
import type { Card as Home } from '@/pages/search/types';
import { Card, Empty, PageTitle } from '@/ui/card';
import { ColumnChart } from '@/ui/charts';
import { DataTable } from '@/ui/data-table';
import { Face, type Person } from '@/ui/face';
import { Trophy } from '@/ui/icons';
import { KpiGrid } from '@/ui/kpi';
import { Chips } from './tabs';

type Sharer = Person & { people: number };
type Row = Sharer & { homes: number; asked: number; came: number; bought: number };
type Props = { people: Row[]; homes: { home: Home; people: number; sharers: Sharer[] }[]; suburbs: string[]; totals: { people: number; sharers: number; homes: number; asked: number }; weeks: { at: string; total: number }[]; days: number; suburb: string | null; of: string; address: string; introducers: Sharer[] | null };
const medals = ['#f5a91c', '#9aa7b8', '#c98146'];

/** Who brought the most people: first the best three, then everyone, then the best five of each home. */
export default function Top({ people, homes, suburbs, totals, weeks, days, suburb, of, address, introducers }: Props) {
    const go = (change: Record<string, string | number | null>) => router.get(address, Object.fromEntries(Object.entries({ days, suburb, ...change }).filter(([, value]) => value !== null && value !== '')) as Record<string, string>, { preserveState: true, preserveScroll: true });
    return (
        <>
            <Head title="Top sharers" />
            <PageTitle title="Top sharers">Who brings people to {of}. Say thank you to them: they are your best marketing.</PageTitle>
            <div className="mb-5 flex flex-wrap items-center gap-3">
                <Chips label="Time" items={[{ key: '30', label: '30 days' }, { key: '90', label: '90 days' }, { key: '365', label: 'Year' }]} value={String(days)} onChange={(key) => go({ days: Number(key) })} />
                {(suburbs.length > 1 || suburb) && <label className="flex items-center gap-2"><span className="font-medium">Suburb</span><select value={suburb ?? ''} onChange={(event) => go({ suburb: event.target.value })} className="min-h-11 rounded-control border border-line-strong bg-surface px-3"><option value="">All suburbs</option>{suburbs.map((one) => <option key={one}>{one}</option>)}</select></label>}
            </div>
            <KpiGrid items={[
                { label: 'People came', value: formatNumber(totals.people), note: 'Through a shared link', tone: totals.people > 0 ? 'good' : 'plain', trend: weeks.map((one) => one.total) }, { label: 'People who share', value: formatNumber(totals.sharers), note: 'With at least one visitor', tone: 'plain' },
                { label: 'Homes shared', value: formatNumber(totals.homes), note: 'With at least one visitor', tone: 'plain' }, { label: 'Asked an agent', value: formatNumber(totals.asked), note: 'After a shared link', tone: totals.asked > 0 ? 'good' : 'plain' },
            ]} />
            {people.length === 0 ? <Card><Empty title="Nobody shared in this time" icon={Trophy}>As soon as someone opens a shared link to one of these homes, the person who shared it stands here.</Empty></Card> : (
                <>
                    <ol className="mb-4 grid gap-3 sm:grid-cols-3 lg:mb-5 lg:gap-5">{people.slice(0, 3).map((one, at) => (
                        <li key={one.id} className="relative flex items-center gap-4 overflow-hidden rounded-2xl border border-[#edf0f5] bg-surface p-4 shadow-[0_6px_20px_#1018260d] sm:p-5"><span aria-hidden className="absolute -top-5 -right-4 text-[5.5rem] leading-none font-bold opacity-15" style={{ color: medals[at] }}>{at + 1}</span><Face person={one} size={58} /><span className="min-w-0"><span className="flex items-center gap-2 text-sm font-semibold text-ink-soft"><Trophy size={16} aria-hidden /><span className="sr-only">Place </span>{['First', 'Second', 'Third'][at]}</span><strong className="block truncate text-lg">{one.name}</strong><span className="block text-ink-soft"><strong className="text-ink">{formatNumber(one.people)}</strong> {one.people === 1 ? 'person' : 'people'}, {one.homes} {one.homes === 1 ? 'home' : 'homes'}</span></span></li>
                    ))}</ol>
                    <div className="grid gap-4 xl:grid-cols-[1.5fr_1fr] xl:items-start xl:gap-5">
                        <div className="grid min-w-0 gap-4 lg:gap-5">
                            <Card title="Everyone who shared"><DataTable caption="People who shared" rows={people} rowKey={(one) => one.id} empty="" columns={[
                                { key: 'who', label: 'Person', cell: (one) => <span className="flex items-center gap-3.5 pl-1"><Face person={one} size={34} />{one.link ? <Link href={one.link} className="inline-flex min-h-11 items-center hover:text-action-dark hover:underline">{one.name}</Link> : one.name}</span> }, { key: 'role', label: 'Role', cell: (one) => one.label },
                                { key: 'homes', label: 'Homes', right: true, cell: (one) => formatNumber(one.homes) }, { key: 'people', label: 'Came', right: true, cell: (one) => <strong>{formatNumber(one.people)}</strong> }, { key: 'asked', label: 'Asked', right: true, cell: (one) => formatNumber(one.asked) }, { key: 'visit', label: 'Visited', right: true, cell: (one) => formatNumber(one.came) }, { key: 'bought', label: 'Bought', right: true, cell: (one) => formatNumber(one.bought) },
                            ]} /></Card>
                            <Card title="People who came" note="each week"><ColumnChart title="People who came each week" name="People" height={190} labels={weeks.map((one) => formatDay(one.at))} values={weeks.map((one) => one.total)} /></Card>
                        </div>
                        <div className="grid min-w-0 gap-4 lg:gap-5">
                            {introducers !== null && <Card title="Who invites the most" note="people who joined">{introducers.length === 0 ? <p className="text-ink-soft">Nobody joined with a link in this time.</p> : <ol className="grid gap-3">{introducers.slice(0, 8).map((one) => <li key={one.id} className="flex items-center gap-3.5 pl-1"><Face person={one} size={34} /><Link href={one.link ?? '#'} className="min-w-0 flex-1 truncate font-medium hover:underline">{one.name}</Link><strong>{formatNumber(one.people)}</strong></li>)}</ol>}</Card>}
                            <Card title="The best five of each home"><ul className="grid gap-4">{homes.map(({ home, people: came, sharers }) => (
                                <li key={home.id} className="border-t border-line pt-4 first:border-0 first:pt-0"><Link href={`/property/${home.slug}`} className="flex items-center gap-3 hover:text-action-dark">{home.photos[0] && <img src={home.photos[0]} alt="" loading="lazy" className="h-12 w-16 shrink-0 rounded-lg object-cover" />}<span className="min-w-0 flex-1 truncate font-semibold">{home.address}</span><span className="text-ink-soft">{came}</span></Link><ol className="mt-3 flex flex-wrap gap-x-4 gap-y-2.5">{sharers.map((one) => <li key={one.id} className="flex items-center gap-2.5 pl-1 text-sm"><Face person={one} size={24} />{one.name} <strong>{one.people}</strong></li>)}</ol></li>
                            ))}</ul></Card>
                        </div>
                    </div>
                    <p className="mt-4 text-sm text-ink-soft">Only a link that a real person opened counts. Robots, and the browser of the person who shares, do not.</p>
                </>
            )}
        </>
    );
}

import { Head, Link } from '@inertiajs/react';
import { useState } from 'react';
import { formatNumber } from '@/lib/format';
import { Card, Empty, PageTitle } from '@/ui/card';
import { RankBars } from '@/ui/charts';
import { DataTable } from '@/ui/data-table';
import { TextField } from '@/ui/field';
import { Activity } from '@/ui/icons';
import { KpiGrid } from '@/ui/kpi';

type Home = { id: number; address: string; views: number; people: number; acts: number; members: number; asks: number };

/** All homes side by side, so an agent sees which one needs help. */
export default function PulseHomes({ homes }: { homes: Home[] }) {
    const [words, setWords] = useState('');
    const sum = (key: 'views' | 'people' | 'acts' | 'asks') => homes.reduce((all, one) => all + one[key], 0);
    const shown = homes.filter((one) => one.address.toLowerCase().includes(words.trim().toLowerCase()));
    const quiet = homes.filter((one) => one.views > 0 && one.asks === 0).length;
    const top = homes.filter((one) => one.acts > 0).slice(0, 6);
    return (
        <>
            <Head title="Property pulse" />
            <PageTitle title="Property pulse">What people did on the pages of your homes in the last 30 days. Open a home for the whole report.</PageTitle>
            <KpiGrid items={[{ label: 'Page opened', value: formatNumber(sum('views')), note: `by ${formatNumber(sum('people'))} people`, tone: 'plain' }, { label: 'Did something', value: formatNumber(sum('acts')), note: 'Photos, map, plan and more', tone: 'plain' }, { label: 'Enquiries', value: formatNumber(sum('asks')), note: sum('views') > 0 ? `${Math.round((sum('asks') / sum('views')) * 1000) / 10}% of visits` : 'No visits yet', tone: sum('asks') > 0 ? 'good' : 'plain' }, { label: 'Seen, and nobody asked', value: formatNumber(quiet), note: quiet > 0 ? 'Look at their price and photos' : 'None', tone: quiet > 0 ? 'warn' : 'good' }]} />
            {top.length > 1 && <div className="mb-4 lg:mb-5"><Card title="Where most happens" note="last 30 days"><RankBars items={top.map((one) => ({ label: one.address, value: one.acts }))} /></Card></div>}
            <Card title="Homes">
                {homes.length > 8 && <div className="mb-4 max-w-md"><TextField label="Find a home" type="search" value={words} onChange={(event) => setWords(event.target.value)} /></div>}
                <DataTable caption="Homes and what happened on their pages" rows={shown} rowKey={(one) => one.id} empty={<Empty title={homes.length === 0 ? 'No homes yet' : 'No home with these words'} icon={Activity}>{homes.length === 0 ? 'As soon as a home is live, you see here what people do on its page.' : 'Try fewer letters.'}</Empty>} columns={[
                    { key: 'home', label: 'Home', cell: (one) => <Link href={`/pulse/${one.id}`} className="inline-flex min-h-11 items-center font-semibold text-action-dark hover:underline">{one.address}</Link> },
                    { key: 'views', label: 'Opened', right: true, cell: (one) => formatNumber(one.views) }, { key: 'people', label: 'People', right: true, cell: (one) => formatNumber(one.people) }, { key: 'acts', label: 'Did something', right: true, cell: (one) => formatNumber(one.acts) }, { key: 'members', label: 'Members', right: true, cell: (one) => formatNumber(one.members) }, { key: 'asks', label: 'Enquiries', right: true, cell: (one) => formatNumber(one.asks) },
                ]} />
            </Card>
        </>
    );
}

import { Head, Link } from '@inertiajs/react';
import { Share2 } from 'lucide-react';
import { useState } from 'react';
import { formatDateTime, formatDay, formatNumber } from '@/lib/format';
import { Button, ButtonLink } from '@/ui/button';
import { Card, Empty, PageTitle } from '@/ui/card';
import { ColumnChart, RankBars } from '@/ui/charts';
import { DataTable } from '@/ui/data-table';
import { KpiGrid } from '@/ui/kpi';
import { ShareDialog } from '@/ui/public/share-dialog';

type Row = { id: number; link: string; path: string; title: string; for: string | null; visits: number; people: number; last: string | null };
type Props = { links: Row[]; shared: number; people: number; joined: number; days: { at: string; total: number }[] };

export default function Shares({ links, shared, people, joined, days }: Props) {
    const [again, setAgain] = useState<Row | null>(null);
    const opened = links.reduce((sum, one) => sum + one.visits, 0);
    const best = links.filter((one) => one.people > 0).slice(0, 5);
    return (
        <>
            <Head title="My shares" />
            <PageTitle title="My shares" actions={<ButtonLink href="/search">Find a home to share</ButtonLink>}>Who opened your links. Programs and your own visits are not counted.</PageTitle>
            <KpiGrid items={[
                { label: 'Shared', value: formatNumber(shared), note: 'Links made', tone: 'plain' },
                { label: 'Opened', value: formatNumber(opened), note: 'Once a day for each person', tone: 'plain', trend: days.map((one) => one.total) },
                { label: 'People', value: formatNumber(people), note: 'Different visitors', tone: people > 0 ? 'good' : 'plain' },
                { label: 'Joined', value: formatNumber(joined), note: 'After your link', tone: joined > 0 ? 'good' : 'plain' },
            ]} />
            {links.length === 0 ? <Card><Empty title="Nothing shared yet">Open a home, press Share, and send it to someone who may like it.</Empty></Card> : (
                <div className="grid gap-4 lg:gap-5">
                    <div className="grid gap-4 lg:grid-cols-[1.6fr_1fr] lg:gap-5"><Card title="Opened each day" note="last 28 days"><ColumnChart title="Opened each day" name="Opened" labels={days.map((one) => formatDay(one.at))} values={days.map((one) => one.total)} /></Card><Card title="Most people">{best.length > 0 ? <RankBars items={best.map((one) => ({ label: one.title, value: one.people }))} /> : <p className="text-ink-soft">Nobody opened a link yet.</p>}</Card></div>
                    <Card title="Your links"><DataTable caption="Your links" rows={links} rowKey={(one) => one.id} empty="" columns={[
                        { key: 'title', label: 'Page', cell: (one) => <Link href={one.path} className="inline-flex min-h-11 items-center text-action-dark hover:underline">{one.title}</Link> }, { key: 'for', label: 'For', cell: (one) => one.for ?? 'Me' }, { key: 'people', label: 'People', right: true, cell: (one) => formatNumber(one.people) }, { key: 'visits', label: 'Opened', right: true, cell: (one) => formatNumber(one.visits) },
                        { key: 'last', label: 'Last time', cell: (one) => (one.last ? formatDateTime(one.last) : 'Not yet') }, { key: 'do', label: 'Share', cell: (one) => <Button look="line" className="px-3.5" aria-label={`Share ${one.title} again`} onClick={() => setAgain(one)}><Share2 size={18} aria-hidden />Again</Button> },
                    ]} /></Card>
                </div>
            )}
            {again && <ShareDialog open onClose={() => setAgain(null)} path={again.path} title={again.title} />}
        </>
    );
}

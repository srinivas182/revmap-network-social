import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';
import { formatDateTime, formatNumber } from '@/lib/format';
import { Button } from '@/ui/button';
import { Badge, Card, Empty, Notice, PageTitle } from '@/ui/card';
import { RankBars } from '@/ui/charts';
import { DataTable } from '@/ui/data-table';
import { Dialog } from '@/ui/dialog';
import { KpiGrid } from '@/ui/kpi';
import { StepsLine } from '@/ui/steps-line';
import { LaunchTabs } from './tabs';

type Counts = Record<string, { old: number; moved: number; here: number; left: number }>;
type Run = { id: number; real: boolean; ok: boolean; counts: Counts; problems: Record<string, number>; samples: { kind: string; old: string; new: string; link: string | null }[]; at: string };
type Props = { connected: boolean; runs: Run[]; links: { all: number; uses: number; top: { label: string; value: number }[] }; people: { all: number; told: number }; canEmail: boolean };
const kinds: Record<string, string> = { people: 'People', agencies: 'Agencies', homes: 'Homes', person: 'Person', agency: 'Agency', home: 'Home' };

export default function Move({ connected, runs, links, people, canEmail }: Props) {
    const [asking, setAsking] = useState(false);
    // A second run finds everything here already, so the one that brought something says more.
    const last = runs.find((one) => one.samples.length > 0) ?? runs[0];
    const practised = runs.filter((one) => !one.real && one.ok).length;
    const isMoved = runs.some((one) => one.real && one.ok);
    const untold = people.all - people.told;
    const rows = last ? ['people', 'agencies', 'homes'].flatMap((kind) => { const one = last.counts[kind]; return one ? [{ kind, ...one }] : []; }) : [];
    const left = rows.reduce((sum, one) => sum + one.left, 0);
    return (
        <>
            <Head title="From the old site" />
            <PageTitle title={isMoved ? 'The old site is moved' : 'From the old site'} actions={isMoved && untold > 0 ? <Button disabled={!canEmail} onClick={() => setAsking(true)}>Tell {formatNumber(untold)} members</Button> : undefined}>People, agencies, homes and links. A practice does everything and then takes it back.</PageTitle>
            <LaunchTabs now="/admin/launch/move" />
            <StepsLine label="The move" steps={[{ label: 'Connect', done: connected || runs.length > 0 }, { label: 'Try once', done: practised > 0 || isMoved }, { label: 'Try again', done: practised > 1 || isMoved }, { label: 'Move', done: isMoved }, { label: 'Tell', done: isMoved && untold === 0 }]} />
            {!last ? <Card><Empty title="Not practised yet">Our team connects the old database, so that it can only be read, and runs “php artisan platform:move”. The result shows here.</Empty></Card> : <>
                <KpiGrid items={[...rows.map((one) => ({ label: kinds[one.kind] ?? one.kind, value: `${formatNumber(one.moved + one.here)} of ${formatNumber(one.old)}`, note: one.left > 0 ? `${formatNumber(one.left)} left behind` : 'All of them', tone: one.left > 0 ? 'info' as const : 'good' as const })), { label: 'Old links', value: formatNumber(links.all), note: `Used ${formatNumber(links.uses)} times`, tone: 'plain' as const }]} />
                {!last.ok && <div className="mb-4"><Notice tone="bad">The counts do not match. Do not move yet.</Notice></div>}
                <div className="grid gap-4 lg:grid-cols-[1.6fr_1fr] lg:items-start lg:gap-5">
                    <Card title="Beside each other" note="a sample to check"><DataTable caption="Samples of what moved" rows={last.samples.map((one, id) => ({ id, ...one }))} rowKey={(one) => one.id} empty="" columns={[{ key: 'old', label: 'On the old site', cell: (one) => one.old }, { key: 'kind', label: 'What', cell: (one) => <Badge>{kinds[one.kind]}</Badge> }, { key: 'new', label: 'Here', cell: (one) => (one.link && last.real ? <Link href={one.link} className="inline-flex min-h-11 items-center text-action-dark underline">{one.new}</Link> : one.new) }]} /></Card>
                    <div className="grid min-w-0 gap-4 lg:gap-5">
                        <Card title="What to know" note={`${formatNumber(left)} left behind`}>{Object.keys(last.problems).length === 0 ? <p>Everything came.</p> : <RankBars items={Object.entries(last.problems).map(([label, value]) => ({ label, value }))} />}</Card>
                        {links.top.length > 0 && <Card title="Which old links do people use?"><RankBars items={links.top} /></Card>}
                        <Card title="Each run"><ul>{runs.map((one) => <li key={one.id} className="flex items-center justify-between gap-3 border-t border-line py-2.5 first:border-0 first:pt-0"><span>{one.real ? 'Moved' : 'Practice'}<span className="block text-sm text-ink-soft">{formatDateTime(one.at)}</span></span><Badge tone={one.ok ? 'good' : 'bad'}>{one.ok ? 'Counts match' : 'Counts differ'}</Badge></li>)}</ul></Card>
                        <Card title="What we never take"><p>Passwords, bank and tax details, messages, and keys. Everyone signs in with a code by email. Whoever needs a licence sends it again, because we check it ourselves.</p></Card>
                    </div>
                </div>
            </>}
            <Dialog title={`Tell ${formatNumber(untold)} members?`} open={asking} onClose={() => setAsking(false)}><div className="space-y-4"><p>Each gets one email: we moved, your old password did not, sign in with a code. It cannot be called back.</p><Button className="w-full" onClick={() => router.post('/admin/launch/tell', {}, { onSuccess: () => setAsking(false) })}>Send the emails</Button></div></Dialog>
        </>
    );
}

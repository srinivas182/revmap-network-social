import { Head, Link, useForm } from '@inertiajs/react';
import { ChevronRight, Plus } from '@/ui/icons';
import { useState } from 'react';
import { formatDay, formatNumber, formatShortDay } from '@/lib/format';
import { Button } from '@/ui/button';
import { HowItWorks } from '@/ui/how-it-works';
import { Badge, Card, Empty, PageTitle } from '@/ui/card';
import { Donut, RankBars } from '@/ui/charts';
import { Dialog } from '@/ui/dialog';
import { KpiGrid } from '@/ui/kpi';
import { Ring } from '@/ui/ring';
import { RegionForm, type Goals, type Region } from './form';

export default function Regions({ regions, goals, waiting }: { regions: Region[]; goals: Goals; waiting: { total: number; week: number; what: { buy: number; sell: number; agent: number }; suburbs: { label: string; value: number }[] } }) {
    const [adding, setAdding] = useState(false);
    const open = regions.filter((one) => one.openedAt);
    const ready = regions.filter((one) => !one.openedAt && one.must === 0);
    const next = regions.find((one) => !one.openedAt && one.opensOn);
    const form = useForm({ name: '', state: '', postcodes: '', opens_on: '', agencies: String(goals.agencies), homes: String(goals.homes), buyers: String(goals.buyers), adverts: String(goals.adverts) });
    return (
        <>
            <Head title="Regions" />
            <PageTitle title={ready.length ? `${ready[0]?.name} is ready to open` : 'Regions'} actions={<Button onClick={() => setAdding(true)}><Plus size={18} aria-hidden />Add a region</Button>}>One list of steps for every region. What Geelong teaches us is used for the next one.</PageTitle>
            <HowItWorks lines={[
                ['A region', 'One area where SRE opens, such as Geelong with its postcodes. We open Australia area by area, not all at once.'],
                ['The steps', 'Things that must be ready first: agencies, homes, buyers and local businesses. Most of them count themselves. A person ticks the rest.'],
                ['Goals', 'How many agencies, homes, buyers and businesses you want before the area opens. You choose them for each region.'],
                ['Opens on', 'The day you plan. The region does not open by itself: a person presses Open region.'],
                ['When it opens', 'Everyone who asked to be told about a suburb there gets one email.'],
                ['What it does not do', 'It never hides homes. A home outside an open region still shows.'],
            ]} />
            <KpiGrid items={[
                { label: 'Open', value: formatNumber(open.length), note: open.length ? open.map((one) => one.name).join(', ') : 'None yet', tone: open.length ? 'good' : 'plain' },
                { label: 'Getting ready', value: formatNumber(regions.length - open.length), note: 'Steps still open', tone: 'plain' },
                { label: 'Ready to open', value: formatNumber(ready.length), note: 'Every needed step is done', tone: ready.length ? 'good' : 'plain' },
                { label: 'Next opening', value: next?.opensOn ? formatDay(next.opensOn) : 'No date', note: next?.name ?? 'Set one on a region', tone: next ? 'good' : 'warn' },
            ]} />
            {regions.length === 0 ? <Empty title="No region yet">Start with Geelong. The steps are ready, and most of them count themselves.</Empty> : (
                <ul className="grid gap-4 lg:grid-cols-2 lg:gap-5">{regions.map((one) => (
                    <li key={one.id}>
                        <Link href={`/admin/regions/${one.id}`} className="flex min-h-11 items-center gap-4 rounded-card border border-line bg-surface p-4 hover:border-action sm:p-5">
                            <Ring done={one.done} total={one.total} />
                            <span className="min-w-0 flex-1">
                                <span className="block text-lg font-bold">{one.name}, {one.state}</span>
                                <span className="mb-2 block text-ink-soft">{one.postcodes.length} {one.postcodes.length === 1 ? 'postcode' : 'postcodes'}{one.opensOn && !one.openedAt ? `, opens ${formatDay(one.opensOn)}` : ''}</span>
                                {one.openedAt ? <Badge tone="good">Open since {formatShortDay(one.openedAt)}</Badge> : one.must === 0 ? <Badge tone="good">Ready to open</Badge> : <Badge tone="warn">{one.must} needed {one.must === 1 ? 'step' : 'steps'} open</Badge>}
                            </span>
                            <ChevronRight size={20} className="shrink-0 text-ink-soft" aria-hidden />
                        </Link>
                    </li>
                ))}</ul>
            )}
            {waiting.total > 0 && <div className="mt-4 lg:mt-5"><Card title="Where people wait for you" note={`${formatNumber(waiting.total)} people, ${formatNumber(waiting.week)} new this week`}><div className="grid gap-6 lg:grid-cols-[1.6fr_1fr]"><RankBars items={waiting.suburbs} /><div><Donut what="people" items={[{ label: 'Look for a home', value: waiting.what.buy }, { label: 'Want to sell', value: waiting.what.sell }, { label: 'Agents', value: waiting.what.agent }]} /></div></div><p className="mt-4 text-sm text-ink-soft">Each of them gets one email when a region with their postcode opens. Then we forget the address.</p></Card></div>}
            <Dialog title="Add a region" open={adding} onClose={() => setAdding(false)}><RegionForm form={form} button="Add region" onSend={() => form.post('/admin/regions')} /></Dialog>
        </>
    );
}

import { Head, router, usePage } from '@inertiajs/react';
import { Megaphone, Plus } from 'lucide-react';
import { formatDay, formatNumber } from '@/lib/format';
import { Button, ButtonLink } from '@/ui/button';
import { Badge, Card, Empty, Notice, PageTitle } from '@/ui/card';
import { LineChart } from '@/ui/charts';
import { KpiGrid } from '@/ui/kpi';
import type { Tone } from '@/ui/tone';

type Row = { id: number; business: string; title: string; words: string | null; spot: string; postcode: string; state: string; starts: string; ends: string; reason: string | null; daysLeft: number | null; picture: string | null; views: number; clicks: number; visits: number };
type Props = { open: boolean; approved: boolean; adverts: Row[]; days: { at: string; views: number; clicks: number; visits: number }[]; waits: { id: number; postcode: string; spot: string; told: boolean }[] };
const states: Record<string, [Tone, string]> = { live: ['good', 'Showing'], paused: ['warn', 'Paused by SRE'], planned: ['info', 'Starts soon'], ended: ['plain', 'Ended'], waiting: ['info', 'We are checking it'], refused: ['bad', 'Not approved'], unpaid: ['warn', 'Not paid'] };

export default function Mine({ open, approved, adverts, days, waits }: Props) {
    const errors = usePage().props.errors as Record<string, string>;
    const sum = (key: 'views' | 'clicks' | 'visits') => days.reduce((all, one) => all + one[key], 0);
    const live = adverts.filter((one) => one.state === 'live');
    return (
        <>
            <Head title="My adverts" />
            <PageTitle title="My adverts" actions={<ButtonLink href="/my-adverts/new"><Plus size={19} aria-hidden />New advert</ButtonLink>}>Your business, on the pages of homes near you.</PageTitle>
            {!approved && <div className="mb-4"><Notice tone="warn">You can buy an advert once your ABN is checked. See My checks.</Notice></div>}
            {approved && !open && <div className="mb-4"><Notice>Buying opens soon. You can look at the spots now.</Notice></div>}
            {errors.order && <div className="mb-4"><Notice tone="bad">{errors.order}</Notice></div>}
            {adverts.length === 0 ? <Card><div className="flex flex-col items-center py-6 text-center"><span aria-hidden className="grid size-16 place-items-center rounded-pill bg-action-soft text-action-dark"><Megaphone size={30} /></span><h2 className="mt-4 text-xl font-bold">Reach people who are moving nearby</h2><p className="mt-1 max-w-md text-ink-soft">Choose a postcode, pick a spot and write two lines. We check it, then it shows on homes there.</p><ButtonLink href="/my-adverts/new" className="mt-5">Make my first advert</ButtonLink></div></Card> : <>
                <KpiGrid items={[
                    { label: 'Showing now', value: formatNumber(live.length), note: live.length ? `In ${new Set(live.map((one) => one.postcode)).size} ${new Set(live.map((one) => one.postcode)).size === 1 ? 'postcode' : 'postcodes'}` : 'None', tone: live.length ? 'good' : 'plain' },
                    { label: 'Seen', value: formatNumber(sum('views')), note: 'Last 30 days', tone: 'plain', trend: days.map((one) => one.views) },
                    { label: 'Opened', value: formatNumber(sum('clicks')), note: sum('views') ? `${((sum('clicks') * 100) / sum('views')).toFixed(1)} of 100 who saw it` : 'Last 30 days', tone: 'plain', trend: days.map((one) => one.clicks) },
                    { label: 'Went to your website', value: formatNumber(sum('visits')), note: 'Last 30 days', tone: 'plain', trend: days.map((one) => one.visits) },
                ]} />
                <div className="grid gap-4 xl:grid-cols-[1.5fr_1fr] xl:items-start xl:gap-5">
                    <section aria-label="Adverts" className="grid gap-3.5">{adverts.map((one) => <One key={one.id} one={one} open={open} />)}</section>
                    <div className="grid gap-4 xl:gap-5">
                        <Card title="Opened and visited" note="last 30 days"><LineChart title="Opened and visited each day" height={210} labels={days.map((one) => formatDay(one.at))} series={[{ name: 'Opened', values: days.map((one) => one.clicks) }, { name: 'Went to your website', values: days.map((one) => one.visits) }]} /></Card>
                        <Waits waits={waits} />
                    </div>
                </div>
            </>}
            {adverts.length === 0 && waits.length > 0 && <div className="mt-4"><Waits waits={waits} /></div>}
        </>
    );
}

function One({ one, open }: { one: Row; open: boolean }) {
    const [tone, word] = states[one.state] ?? ['plain', one.state];
    const soon = one.daysLeft !== null && one.daysLeft <= 14;
    return (
        <Card>
            <div className="flex gap-4">
                {one.picture && <img src={one.picture} alt="" width="112" height="112" className="size-20 shrink-0 rounded-control object-cover sm:size-28" />}
                <div className="min-w-0 flex-1">
                    <div className="flex flex-wrap items-center gap-2"><Badge tone={tone}>{word}</Badge>{soon && <span className="font-semibold text-warn">{one.daysLeft === 1 ? 'Last day' : `${one.daysLeft} days left`}</span>}</div>
                    <h2 className="mt-1.5 text-lg font-bold wrap-anywhere">{one.title}</h2>
                    <p className="text-ink-soft">{one.business}</p>
                    <p className="mt-1">{one.postcode}, {one.spot}. {formatDay(one.starts)} to {formatDay(one.ends)}</p>
                </div>
            </div>
            {one.reason && <div className="mt-3"><Notice tone="warn">{one.reason}</Notice></div>}
            {one.views > 0 && <dl className="mt-4 grid grid-cols-3 gap-2 border-t border-line pt-3">{([['Seen', one.views], ['Opened', one.clicks], ['Website', one.visits]] as const).map(([label, value]) => <div key={label}><dt className="text-ink-soft">{label}</dt><dd className="text-xl font-bold">{formatNumber(value)}</dd></div>)}</dl>}
            <div className="mt-4 flex flex-wrap gap-2">
                {one.state === 'unpaid' && <Button disabled={!open} onClick={() => router.post(`/my-adverts/${one.id}/pay`, {}, { preserveScroll: true })}>Pay and send</Button>}
                {['live', 'planned'].includes(one.state) && <ButtonLink look={soon ? 'action' : 'line'} href={`/my-adverts/new?again=${one.id}`}>Keep it longer</ButtonLink>}
                {['ended', 'refused', 'unpaid', 'paused'].includes(one.state) && <ButtonLink look="line" href={`/my-adverts/new?again=${one.id}`}>Use again</ButtonLink>}
            </div>
        </Card>
    );
}

function Waits({ waits }: { waits: Props['waits'] }) {
    return <Card title="Waiting for a place">{waits.length === 0 ? <Empty title="No lists">When a spot is full, you can wait for it here.</Empty> : <ul>{waits.map((one) => <li key={one.id} className="flex items-center justify-between gap-3 border-t border-line py-2 first:border-0"><span><strong>{one.postcode}</strong>, {one.spot}{one.told && <span className="block text-good">A place is free now</span>}</span><Button look="line" className="px-3.5" aria-label={`Leave the list for ${one.postcode}, ${one.spot}`} onClick={() => router.delete(`/my-adverts/waits/${one.id}`, { preserveScroll: true })}>Leave</Button></li>)}</ul>}</Card>;
}

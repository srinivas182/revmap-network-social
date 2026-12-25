import { Head, Link } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import { formatDay, formatMoney, formatNumber } from '@/lib/format';
import { useMayOpen } from '@/lib/may-open';
import { Badge, Card, Notice, PageTitle } from '@/ui/card';
import { ColumnChart, LineChart } from '@/ui/charts';
import { KpiGrid } from '@/ui/kpi';
import { BeforeNow, daysLeft, part, Verdict, type Before, type Row } from './parts';

type Props = { boost: Row & { home: number; before: Before; why: string | null; isAgain: boolean; again: number | null }; days: { at: string; people: number; asks: number; place: number | null; on: boolean }[] };

export default function BoostResults({ boost, days }: Props) {
    const mayOpen = useMayOpen();
    const { effect, before } = boost;
    const ranks = days.filter((one) => one.place !== null);
    return (
        <>
            <Head title={`${boost.name}, ${boost.address}`} />
            <Link href={mayOpen('/boosts') ? `/boosts?home=${boost.home}` : '/admin/boosts'} className="mb-2 inline-flex min-h-11 items-center gap-2 font-medium text-action-dark hover:underline"><ArrowLeft size={18} aria-hidden />Be seen first</Link>
            <PageTitle title={boost.address}><Badge tone={boost.live ? 'good' : 'plain'}>{boost.live ? `${daysLeft(boost.ends)} days left` : 'Ended'}</Badge> <span className="ml-1">{boost.name}, {boost.paid > 0 ? formatMoney(boost.paid) : 'free'}, from {formatDay(boost.starts.slice(0, 10))} to {formatDay(boost.ends.slice(0, 10))}</span></PageTitle>
            {boost.why && <div className="mb-4"><Notice>{`It stopped early. ${boost.why}`}</Notice></div>}
            {boost.again !== null && <div className="mb-4"><Notice tone="good">It did not help, so you got the same days again for free. <Link href={`/boosts/${boost.again}`} className="font-semibold underline">See how that goes</Link></Notice></div>}
            <KpiGrid items={[{ label: 'People looked', value: effect.people === null ? 'Soon' : part(effect.people), note: `A day. Before: ${part(before.people)}`, tone: effect.verdict === 'more' ? 'good' : effect.verdict === 'less' ? 'warn' : 'plain' }, { label: 'Asked', value: effect.asks === null ? 'Soon' : part(effect.asks), note: `A day. Before: ${part(before.asks)}`, tone: 'plain' }, { label: 'Place in its suburb', value: effect.place === null ? 'None' : formatNumber(effect.place), note: before.place === null ? 'Newest first' : `Before: ${formatNumber(before.place)}`, tone: effect.place !== null && before.place !== null && effect.place < before.place ? 'good' : 'plain' }, { label: boost.kind === 'boost' ? 'Shown on top' : 'Shown as Featured', value: formatNumber(effect.shown), note: 'Times', tone: 'plain' }]} />
            <div className="grid gap-4 lg:grid-cols-[1.6fr_1fr] lg:items-start lg:gap-5">
                <div className="grid min-w-0 gap-4 lg:gap-5">
                    <Card title="People who looked" note={`it started ${formatDay(boost.starts.slice(0, 10))}`}><ColumnChart title="People who looked each day" name="People" labels={days.map((one) => formatDay(one.at))} values={days.map((one) => one.people)} /></Card>
                    {ranks.length > 1 && <Card title="Place in its suburb" note="1 is the top"><LineChart title="Place each day" labels={ranks.map((one) => formatDay(one.at))} series={[{ name: 'Place', values: ranks.map((one) => one.place) }]} /></Card>}
                </div>
                <div className="grid min-w-0 gap-4 lg:gap-5">
                    <Card title="Did it help?"><Verdict effect={effect} /><div className="mt-5 grid gap-5"><BeforeNow label="People who look, a day" before={before.people} now={effect.people} /><BeforeNow label="People who ask, a day" before={before.asks} now={effect.asks} /></div></Card>
                    <Card title="How we count"><p>Before is the {before.days} full {before.days === 1 ? 'day' : 'days'} before it started. One person counts once a day. You and your agent do not count.</p><p className="mt-2 text-ink-soft">Other things change too, such as the season and the price. So this shows what happened, and is not proof of why.</p></Card>
                </div>
            </div>
        </>
    );
}

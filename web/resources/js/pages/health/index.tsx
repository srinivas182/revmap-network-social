import { Head, router } from '@inertiajs/react';
import { CircleAlert, CircleCheck, TriangleAlert } from 'lucide-react';
import { useState } from 'react';
import { formatDateTime, formatDay, formatHour, formatNumber } from '@/lib/format';
import { Button } from '@/ui/button';
import { Card, Empty, PageTitle } from '@/ui/card';
import { ColumnChart, DayStrip, LineChart, type DayState } from '@/ui/charts';
import { KpiGrid } from '@/ui/kpi';
import { toneText } from '@/ui/tone';

type State = 'ok' | 'warn' | 'down';
type Props = {
    last: { status: State; at: string; checks: { name: string; status: State; message: string }[] } | null;
    uptime: number | null;
    days: DayState[];
    traffic: { hours: { at: string; requests: number; errors: number; p95: number | null }[]; requests: number; errors: number; errorRate: number | null };
};

const look = { ok: [CircleCheck, 'good', 'Working'], warn: [TriangleAlert, 'warn', 'Look at this'], down: [CircleAlert, 'bad', 'Down'] } as const;
const title = { ok: 'Everything is working', warn: 'Working, with something to look at', down: 'Part of the platform is down' };

export default function Health({ last, uptime, days, traffic }: Props) {
    const [checking, setChecking] = useState(false);
    const hours = traffic.hours.map((hour) => formatHour(hour.at));
    const slowest = Math.max(0, ...traffic.hours.map((hour) => hour.p95 ?? 0));
    const check = () => router.post('/admin/health', {}, { preserveScroll: true, onStart: () => setChecking(true), onFinish: () => setChecking(false) });
    return (
        <>
            <Head title="Platform health" />
            <PageTitle title={last ? title[last.status] : 'Not checked yet'} actions={<Button onClick={check} busy={checking} busyText="Checking">Check now</Button>}>{last ? `Checked ${formatDateTime(last.at)}. The next check runs within 5 minutes.` : 'Press Check now for the first result.'}</PageTitle>
            <KpiGrid items={[
                { label: 'Time online', value: uptime === null ? 'No data yet' : `${uptime}%`, note: 'Last 30 days, target 99.9%', tone: uptime === null ? 'plain' : uptime >= 99.9 ? 'good' : 'warn' },
                { label: 'Page speed', value: slowest ? `${formatNumber(slowest)} ms` : 'No data yet', note: '95 of 100 are faster', tone: slowest === 0 ? 'plain' : slowest <= 500 ? 'good' : 'warn' },
                { label: 'Requests', value: formatNumber(traffic.requests), note: 'Last 24 hours', tone: 'plain' },
                { label: 'Errors', value: formatNumber(traffic.errors), note: traffic.errorRate === null ? 'No requests yet' : `${traffic.errorRate}% of requests`, tone: traffic.errors === 0 ? 'good' : (traffic.errorRate ?? 0) >= 1 ? 'bad' : 'warn' },
            ]} />
            <div className="grid gap-4 lg:grid-cols-[1.6fr_1fr] lg:gap-5">
                <div className="grid min-w-0 content-start gap-4 lg:gap-5">
                    <Card title="Last 30 days"><DayStrip days={days} label={formatDay} /></Card>
                    <Card title="Page speed by hour" note="milliseconds, 95 of 100 are faster">{traffic.requests === 0 ? <Empty title="No visits yet">Speed appears after the first visits.</Empty> : <LineChart title="Page speed by hour in milliseconds" labels={hours} unit=" ms" series={[{ name: 'Page speed', values: traffic.hours.map((hour) => hour.p95) }]} />}</Card>
                    <Card title="Requests by hour" note="last 24 hours"><ColumnChart title="Requests by hour" name="Requests" labels={hours} values={traffic.hours.map((hour) => hour.requests)} /></Card>
                </div>
                <Card title="Every part" className="self-start">
                    {!last ? <Empty title="No checks yet">Results appear here.</Empty> : (
                        <ul>{last.checks.map((item) => {
                            const [Icon, tone, word] = look[item.status];
                            return <li key={item.name} className="flex items-center gap-3 border-t border-line py-3 first:border-0 first:pt-0 last:pb-0"><Icon size={22} aria-hidden className={toneText[tone]} /><div className="min-w-0 flex-1"><p className="font-semibold">{item.name}</p><p className="text-ink-soft">{item.message}</p></div><span className={`text-sm font-semibold whitespace-nowrap ${toneText[tone]}`}>{word}</span></li>;
                        })}</ul>
                    )}
                </Card>
            </div>
        </>
    );
}

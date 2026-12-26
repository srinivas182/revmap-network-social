import { Head, useForm } from '@inertiajs/react';
import { clockShortDay, clockSpan } from '@/lib/clock';
import { formatDay, formatNumber } from '@/lib/format';
import { Button, ButtonLink } from '@/ui/button';
import { Badge, Card, Empty, PageTitle } from '@/ui/card';
import { ColumnChart, Donut } from '@/ui/charts';
import { TextField } from '@/ui/field';
import { CircleCheck, Webcam } from '@/ui/icons';
import { KpiGrid } from '@/ui/kpi';

type Coming = { id: number; page: string; state: string; about: string; guest: string | null; start: string; end: string; zone: string; isThere: boolean };
type Props = { link: string | null; services: string[]; numbers: { coming: number; month: number; both: number; missed: number }; weeks: { at: string; total: number }[]; coming: Coming[] };
const names: Record<string, string> = { 'google-meet': 'Google Meet', zoom: 'Zoom' };

export default function Video({ link, services, numbers, weeks, coming }: Props) {
    const isOn = link !== null || services.length > 0;
    return (
        <>
            <Head title="Video calls" />
            <PageTitle title="Video calls">People choose video when they book a call or a private visit. You both get the same link.</PageTitle>
            <KpiGrid items={[
                { label: 'Coming', value: formatNumber(numbers.coming), note: 'Booked by video', tone: numbers.coming > 0 ? 'good' : 'plain' }, { label: 'Video calls', value: formatNumber(numbers.month), note: 'Last 28 days', tone: 'plain', trend: weeks.map((one) => one.total) },
                { label: 'Both came', value: numbers.month === 0 ? '0%' : `${Math.round((numbers.both / numbers.month) * 100)}%`, note: `${formatNumber(numbers.both)} of ${formatNumber(numbers.month)}`, tone: numbers.both > 0 ? 'good' : 'plain' }, { label: 'Guest did not come', value: formatNumber(numbers.missed), note: 'Last 28 days', tone: numbers.missed > 0 ? 'warn' : 'plain' },
            ]} />
            <div className="grid gap-4 *:min-w-0 xl:grid-cols-[1.7fr_1fr] xl:items-start xl:gap-5">
                <div className="grid gap-4 *:min-w-0 xl:gap-5">
                    <Card title="Next">{coming.length === 0 ? <Empty title="No video call is booked" icon={Webcam}>{isOn ? 'It shows here as soon as someone books one.' : 'Add your room first. Then people can choose video.'}</Empty> : <ul>{coming.map((one) => <li key={one.id} className="flex flex-wrap items-center gap-x-4 gap-y-2.5 border-t border-line py-3.5 first:border-0 first:pt-0 last:pb-0"><div className="min-w-0 flex-1 basis-56"><p className="text-lg font-semibold">{clockShortDay(one.start, one.zone)}, {clockSpan(one.start, one.end, one.zone)}</p><p>{one.guest && <strong>{one.guest}. </strong>}{one.about}</p>{one.isThere && <Badge tone="good">Waits for you</Badge>}</div><ButtonLink href={one.page} look={one.state === 'open' ? 'action' : 'line'} className="max-sm:w-full sm:w-32">{one.state === 'open' ? 'Join' : 'See it'}</ButtonLink></li>)}</ul>}</Card>
                    <Card title="Video calls" note="last 8 weeks"><ColumnChart title="Video calls, by week" name="Calls" height={200} labels={weeks.map((one) => formatDay(one.at))} values={weeks.map((one) => one.total)} /></Card>
                </div>
                <div className="grid gap-4 *:min-w-0 xl:gap-5">
                    <MyRoom link={link} services={services} />
                    {numbers.month > 0 && <Card title="Who came" note="last 28 days"><Donut what="calls" items={[{ label: 'Both', value: numbers.both }, { label: 'Only you', value: numbers.missed }, { label: 'Only the guest', value: Math.max(0, numbers.month - numbers.both - numbers.missed) }].filter((one) => one.value > 0)} /></Card>}
                </div>
            </div>
        </>
    );
}

function MyRoom({ link, services }: { link: string | null; services: string[] }) {
    const form = useForm({ link: link ?? '' });
    return (
        <Card title="My room">
            <p className="mb-4 flex items-start gap-2.5">{link || services.length > 0 ? <><CircleCheck size={20} aria-hidden className="mt-0.5 shrink-0 text-good" /><span>{link ? 'On. Every video call opens in your own room.' : `On. We make a new ${names[services[0] ?? ''] ?? 'video'} room for each call, so there is nothing to do.`}</span></> : <span>Off. Add the link of a room that you always use, and people can choose video.</span>}</p>
            <form onSubmit={(event) => { event.preventDefault(); form.put('/video', { preserveScroll: true }); }} className="space-y-3">
                <TextField label={services.length > 0 && !link ? 'Your own room, if you like' : 'Link of your room'} inputMode="url" maxLength={300} placeholder="meet.google.com/abc-defg-hij" help="Google Meet, Zoom, Teams, Webex or Whereby." value={form.data.link} onChange={(event) => form.setData('link', event.target.value)} error={form.errors.link} />
                <Button type="submit" busy={form.processing} className="w-full">Save</Button>
            </form>
            <p className="mt-3 text-sm text-ink-soft">In Google Meet press New meeting, then Create a meeting for later, and copy the link. In Zoom copy your Personal Meeting link.</p>
        </Card>
    );
}

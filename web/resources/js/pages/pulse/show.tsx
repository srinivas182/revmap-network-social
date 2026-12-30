import { Head, Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { formatDay, formatNumber } from '@/lib/format';
import { Chips } from '@/pages/sharing/tabs';
import { Button, ButtonLink } from '@/ui/button';
import { Badge, Card, Empty, Notice } from '@/ui/card';
import { ColumnChart, LineChart, RankBars } from '@/ui/charts';
import { SelectField, TextField } from '@/ui/field';
import { ArrowLeft, Calculator, CalendarDays, CircleHelpFull, Eye, FileDown, FileText, Heart, Images, MapPin, MessageCircle, PanelsTopLeft, Phone, Play, Share2, Users, type LucideIcon } from '@/ui/icons';
import { KpiGrid } from '@/ui/kpi';
import type { Tone } from '@/ui/tone';

type Member = { code: string; points: number; level: 'Hot' | 'Warm' | 'Looking'; days: number; last: string; did: { label: string; times: number }[] };
type Report = { counts: Record<string, number>; days: { at: string; views: number; acts: number; asks: number }[]; busiest: string | null; hours: number[]; week: number[]; ways: { label: string; value: number }[]; members: Member[]; guests: number };
type Props = { home: { id: number; address: string; price: string; link: string; photo: string | null }; report: Report; seesMembers: boolean; from: string; to: string; span: number | null; spans: Record<string, string>; points: { label: string; points: number }[]; again: number; hot: number; warm: number };

const signs: [string, string, LucideIcon][] = [['views', 'Page opened', Eye], ['saves', 'Saved', Heart], ['times', 'Inspection times', CalendarDays], ['shares', 'Shared', Share2], ['photos', 'Photos opened', Images], ['plan', 'Floor plan', PanelsTopLeft], ['video', 'Video played', Play], ['map', 'Map', MapPin], ['papers', 'Documents', FileText], ['cost', 'Cost to buy', Calculator], ['calls', 'Pressed Call', Phone], ['asks', 'Enquiries', MessageCircle]];
const tones: Record<Member['level'], Tone> = { Hot: 'good', Warm: 'warn', Looking: 'plain' };
const week = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
const clock = (hour: number) => `${hour % 12 === 0 ? 12 : hour % 12} ${hour < 12 ? 'am' : 'pm'}`;

/** Everything that happened around one home. The first page says what happened, the second who seems serious. */
export default function PulseShow(props: Props) {
    const { home, report, seesMembers, from, to, span, spans } = props;
    const errors = usePage().props.errors as Record<string, string>;
    const [tab, setTab] = useState<'activity' | 'members'>('activity');
    const [own, setOwn] = useState(span === null);
    const [days, setDays] = useState({ from, to });
    const { counts } = report;
    const query = span === null ? `from=${from}&to=${to}` : `span=${span}`;
    const look = (data: Record<string, string>) => router.get(`/pulse/${home.id}`, data, { preserveScroll: true, preserveState: true });
    const hot = report.members.filter((one) => one.level === 'Hot').length;
    const warm = report.members.filter((one) => one.level === 'Warm').length;
    const count = (key: string) => counts[key] ?? 0;
    return (
        <>
            <Head title={`Property pulse, ${home.address}`} />
            <Link href={seesMembers ? '/pulse' : home.link} className="mb-2 inline-flex min-h-11 items-center gap-2 font-medium text-action-dark hover:underline"><ArrowLeft size={18} aria-hidden />{seesMembers ? 'All homes' : 'The home'}</Link>
            <div className="mb-4 flex flex-wrap items-center gap-4 lg:mb-5">{home.photo && <img src={home.photo} alt="" className="h-16 w-24 shrink-0 rounded-control object-cover" />}<div className="min-w-0 flex-1 basis-56"><h1 className="text-2xl font-bold sm:text-3xl">Property pulse</h1><p className="wrap-anywhere text-ink-soft">{home.address}. {home.price}</p></div>{seesMembers && <ButtonLink look="line" href={`/engagement/${home.id}`}>Who brought people</ButtonLink>}<ButtonLink look="line" href={home.link}>See the page</ButtonLink></div>
            <div className="mb-4 flex flex-wrap items-end justify-between gap-4 rounded-card border border-line bg-surface p-4 lg:mb-5">
                <div className="flex flex-wrap items-end gap-3"><div className="min-w-44"><SelectField label="Days" value={own ? 'own' : String(span ?? 30)} options={[...Object.entries(spans).map(([value, label]) => ({ value, label })), { value: 'own', label: 'Choose the days' }]} onChange={(event) => { if (event.target.value === 'own') setOwn(true); else { setOwn(false); look({ span: event.target.value }); } }} /></div>
                    {own && <><TextField label="From" type="date" max={days.to} value={days.from} onChange={(event) => setDays({ ...days, from: event.target.value })} error={errors.from} /><TextField label="Until" type="date" min={days.from} value={days.to} onChange={(event) => setDays({ ...days, to: event.target.value })} error={errors.to} /><Button onClick={() => look(days)}>Show</Button></>}</div>
                <div className="flex flex-wrap gap-2" role="group" aria-label="Take it with you">{(['pdf', 'xlsx', 'csv'] as const).map((kind) => <a key={kind} href={`/pulse/${home.id}/file/${kind}?${query}`} className="inline-flex min-h-11 items-center gap-2 rounded-control border border-line-strong px-4 font-semibold hover:bg-canvas"><FileDown size={18} aria-hidden />{{ pdf: 'PDF', xlsx: 'Excel', csv: 'CSV' }[kind]}</a>)}</div>
            </div>
            {seesMembers && <div className="mb-4"><Chips label="Part of the report" items={[{ key: 'activity' as const, label: 'Activity' }, { key: 'members' as const, label: 'Engagement score', total: report.members.length }]} value={tab} onChange={setTab} /></div>}
            {tab === 'activity' ? <Activity {...{ report, count }} /> : <Members {...props} hotCount={hot} warmCount={warm} />}
        </>
    );
}

function Activity({ report, count }: { report: Report; count: (key: string) => number }) {
    const day = report.week.indexOf(Math.max(...report.week));
    const hour = report.hours.indexOf(Math.max(...report.hours));
    const any = report.hours.some((one) => one > 0);
    const rate = count('people') > 0 ? Math.round((count('asks') / count('people')) * 1000) / 10 : null;
    // Counted by three hours, so the labels stay readable on a phone.
    const parts = Array.from({ length: 8 }, (_, at) => ({ label: clock(at * 3), value: report.hours.slice(at * 3, at * 3 + 3).reduce((sum, one) => sum + one, 0) }));
    return (
        <>
            <KpiGrid items={[{ label: 'People', value: formatNumber(count('people')), note: `opened it ${formatNumber(count('views'))} times`, tone: 'plain' }, { label: 'Enquiries', value: formatNumber(count('asks')), note: rate === null ? 'No visits yet' : `${rate}% of people asked`, tone: count('asks') > 0 ? 'good' : 'plain' }, { label: 'Inspections asked for', value: formatNumber(count('visits')), note: 'In these days', tone: 'plain' }, { label: 'Busiest day', value: report.busiest ? formatDay(report.busiest).replace(/ \d{4}$/, '') : 'None yet', note: any ? `Most on ${week[day]}, around ${clock(hour)}` : 'Nothing counted yet', tone: 'plain' }]} />
            <div className="grid gap-4 lg:gap-5">
                <Card title="Engagement with this home" note="in these days"><ul className="grid grid-cols-2 gap-2.5 md:grid-cols-3 xl:grid-cols-4">{signs.map(([key, label, Icon]) => <li key={key} className="flex items-center gap-3 rounded-control bg-canvas px-3.5 py-3"><Icon size={21} aria-hidden className="shrink-0 text-action-dark" /><span className="min-w-0"><strong className="block text-xl leading-tight tabular-nums">{formatNumber(count(key))}</strong><span className="text-sm text-ink-soft">{label}</span></span></li>)}</ul></Card>
                <Card title="Day by day"><LineChart title="Page opened, things people did, and enquiries by day" labels={report.days.map((one) => formatDay(one.at).replace(/ \d{4}$/, ''))} series={[{ name: 'Page opened', values: report.days.map((one) => one.views) }, { name: 'Did something', values: report.days.map((one) => one.acts) }, { name: 'Enquiries', values: report.days.map((one) => one.asks) }]} /></Card>
                <div className="grid gap-4 lg:grid-cols-2 lg:gap-5">
                    <Card title="When people look" note="by the clock where the home is"><ColumnChart title="Things people did, by time of day" labels={parts.map((one) => one.label)} name="Times" values={parts.map((one) => one.value)} /></Card>
                    <Card title="Which days of the week"><RankBars items={report.week.map((value, at) => ({ label: week[at] ?? '', value }))} /></Card>
                    <Card title="How it was shared">{report.ways.length === 0 ? <Empty title="Nobody shared it in these days" icon={Share2}>Share it yourself first. People follow what others do.</Empty> : <><RankBars items={report.ways} /><p className="mt-4 text-ink-soft">{formatNumber(count('brought'))} {count('brought') === 1 ? 'person' : 'people'} came through a shared link.</p></>}</Card>
                    <Card title="What people look at"><RankBars items={signs.filter(([key]) => ['photos', 'plan', 'video', 'map', 'times', 'papers', 'cost'].includes(key)).map(([key, label]) => ({ label, value: count(key) })).sort((a, b) => b.value - a.value)} /></Card>
                </div>
            </div>
        </>
    );
}

function Members({ report, points, again, hot, warm, hotCount, warmCount }: Props & { hotCount: number; warmCount: number }) {
    const [level, setLevel] = useState<'all' | Member['level']>('all');
    const [most, setMost] = useState(12);
    const shown = report.members.filter((one) => level === 'all' || one.level === level);
    const top = Math.max(1, ...report.members.map((one) => one.points));
    return (
        <>
            <KpiGrid items={[{ label: 'Hot', value: formatNumber(hotCount), note: `${hot} points or more`, tone: hotCount > 0 ? 'good' : 'plain' }, { label: 'Warm', value: formatNumber(warmCount), note: `${warm} to ${hot - 1} points`, tone: warmCount > 0 ? 'warn' : 'plain' }, { label: 'Members in all', value: formatNumber(report.members.length), note: 'In these days', tone: 'plain' }, { label: 'Without an account', value: formatNumber(report.guests), note: 'Things that visitors did', tone: 'plain' }]} />
            <div className="grid gap-4 lg:grid-cols-[1.7fr_1fr] lg:items-start lg:gap-5">
                <Card title="Members, the most serious first">
                    {report.members.length === 0 ? <Empty title="No members yet" icon={Users}>Members who open the page while they are signed in stand here, with a code.</Empty> : <>
                        <div className="mb-4"><Chips label="How serious" items={[{ key: 'all' as const, label: 'All', total: report.members.length }, ...(['Hot', 'Warm', 'Looking'] as const).map((key) => ({ key, label: key, total: report.members.filter((one) => one.level === key).length }))]} value={level} onChange={setLevel} /></div>
                        {shown.length === 0 && <p className="text-ink-soft">Nobody is on this step now.</p>}
                        <ul className="grid gap-3">{shown.slice(0, most).map((one) => <li key={one.code} className="rounded-card border border-line p-4"><div className="flex flex-wrap items-center justify-between gap-2"><p className="flex items-center gap-2.5"><strong className="font-mono text-lg">{one.code}</strong><Badge tone={tones[one.level]}>{one.level}</Badge></p><p><strong className="text-lg tabular-nums">{one.points}</strong> points</p></div><div aria-hidden className="mt-2 h-2.5 overflow-hidden rounded-pill bg-canvas"><div className="h-full rounded-pill bg-action" style={{ width: `${(one.points / top) * 100}%` }} /></div><ul className="mt-3 flex flex-wrap gap-2">{one.did.map((some) => <li key={some.label} className="rounded-pill bg-canvas px-3 py-1 text-sm">{some.label}{some.times > 1 ? `, ${some.times} times` : ''}</li>)}</ul><p className="mt-2 text-sm text-ink-soft">Here on {one.days} {one.days === 1 ? 'day' : 'days'}, the last time on {formatDay(one.last)}</p></li>)}</ul>
                        {shown.length > most && <Button look="line" className="mt-3 w-full" onClick={() => setMost(shown.length)}>Show all {shown.length}</Button>}
                    </>}
                </Card>
                <div className="grid gap-4 lg:gap-5">
                    <Notice><span className="flex gap-2.5"><CircleHelpFull size={20} aria-hidden className="mt-0.5 shrink-0" /><span>You see a code and never a name, because these people have not asked you anything. Who wants to talk with you sends an enquiry, and then you see the name under <Link href="/enquiries" className="font-semibold underline">Enquiries</Link>.</span></span></Notice>
                    <Card title="How the points work"><dl>{points.map((one) => <div key={one.label} className="flex justify-between gap-4 border-t border-line py-2 first:border-0"><dt>{one.label}</dt><dd className="font-semibold tabular-nums">{one.points}</dd></div>)}<div className="flex justify-between gap-4 border-t border-line py-2"><dt>Comes back on another day</dt><dd className="font-semibold tabular-nums">{again}</dd></div></dl><p className="mt-3 text-sm text-ink-soft">The same thing counts three times a day at most. The points help you to choose whom to look after first. They are no promise that someone buys.</p></Card>
                </div>
            </div>
        </>
    );
}

import { Head, Link, router, useForm, usePoll } from '@inertiajs/react';
import { CircleAlert, CircleCheck, ShieldAlert } from '@/ui/icons';
import { useState } from 'react';
import { formatClock, formatDateTime, formatHour, formatNumber } from '@/lib/format';
import { Button, ButtonLink } from '@/ui/button';
import { Badge, Card, Empty, Notice, PageTitle } from '@/ui/card';
import { ColumnChart, SegmentBar } from '@/ui/charts';
import { DataTable } from '@/ui/data-table';
import { KpiGrid } from '@/ui/kpi';
import { ReasonDialog } from '@/ui/reason-dialog';

type Alarm = { id: number; level: 'high' | 'medium'; title: string; words: string; advice: string; state: 'new' | 'looking' | 'closed'; owner: string | null; note: string | null; practice: boolean; firstAt: string; lastAt: string; userId: number | null; after: number };
type Props = {
    sums: { wrong: number; blocked: number; before: number; devices: number; places: number; notMe: number; files: number; leaked: number };
    hours: { at: string; wrong: number; blocked: number }[]; alerts: Alarm[];
    addresses: { address: string; times: number; people: number; lastAt: string }[]; closed: { address: string; until: string; reason: string }[];
    people: { who: string; userId: number | null; name: string | null; times: number; places: number; lastAt: string }[];
    brakes: { key: string; label: string; words: string; on: boolean }[];
    protections: { label: string; ok: boolean; words: string; href: string | null }[];
    team: { id: number; name: string; ways: string[]; strong: boolean; seenAt: string | null }[];
    case: { id: number; title: string; is_drill: boolean } | null;
};

export default function Security({ sums, hours, alerts, addresses, closed, people, brakes, protections, team, case: open }: Props) {
    usePoll(20000, { only: ['sums', 'hours', 'alerts', 'addresses', 'closed', 'people'] });
    const practice = useForm({});
    const [ending, setEnding] = useState<Alarm | null>(null);
    const [closing, setClosing] = useState<string | null>(null);
    const [stopping, setStopping] = useState<string | null>(null);
    const waiting = alerts.filter((one) => one.state !== 'closed');
    const real = waiting.filter((one) => !one.practice);
    const done = alerts.filter((one) => one.state === 'closed');
    const tries = sums.wrong + sums.blocked;
    const on = protections.filter((one) => one.ok).length;
    const shut = new Set(closed.map((one) => one.address));
    const change = sums.before === 0 ? 'None yesterday' : tries === sums.before ? 'The same as yesterday' : `${Math.abs(Math.round(((tries - sums.before) / sums.before) * 100))}% ${tries > sums.before ? 'more' : 'less'} than yesterday`;
    return (
        <>
            <Head title="Security watch" />
            <PageTitle title={real.length === 0 ? 'No attack right now' : real.length === 1 ? 'One thing needs you now' : `${real.length} things need you now`} actions={<><Button look="line" className="sm:min-w-48" busy={practice.processing} onClick={() => practice.post('/admin/security/practice', { preserveScroll: true })}>Practise an attack</Button><ButtonLink className="sm:min-w-48" href="/admin/security/plan">Data breach plan</ButtonLink></>}>The last 24 hours. We look every minute, and the team hears it at once.</PageTitle>
            {open && <Link href="/admin/security/plan" className="mb-4 block"><Notice tone="bad"><strong>{open.is_drill ? 'Practice' : 'Data breach'}:</strong> {open.title}. Open the plan.</Notice></Link>}
            <KpiGrid items={[
                { label: 'Wrong tries', value: formatNumber(tries), note: change, tone: sums.before > 0 && tries > sums.before * 2 ? 'warn' : 'plain', trend: hours.map((one) => one.wrong + one.blocked) },
                { label: 'Stopped by us', value: formatNumber(sums.blocked), note: tries === 0 ? 'Nothing to stop' : `${Math.round((sums.blocked / tries) * 100)}% of all`, tone: sums.blocked > 0 ? 'good' : 'plain' },
                { label: 'New devices', value: formatNumber(sums.devices), note: sums.places === 0 ? 'None from a new country' : `${sums.places} from a new country`, tone: sums.places > 0 ? 'warn' : 'plain' },
                { label: 'Said "Not me"', value: formatNumber(sums.notMe), note: sums.notMe === 0 ? 'Nobody' : 'Accounts are locked', tone: sums.notMe > 0 ? 'bad' : 'good' },
                { label: 'Bad files and passwords', value: formatNumber(sums.files + sums.leaked), note: `Files ${sums.files}, passwords ${sums.leaked}`, tone: 'plain' },
                { label: 'Protections on', value: `${on} of ${protections.length}`, note: on === protections.length ? 'All of them' : `${protections.length - on} still open`, tone: on === protections.length ? 'good' : 'warn' },
            ]} />
            <div className="grid gap-4 lg:grid-cols-[1.5fr_1fr] lg:gap-5">
                <div className="grid min-w-0 content-start gap-4 lg:gap-5">
                    <Card title="To look at" note={waiting.length ? String(waiting.length) : undefined}>
                        {waiting.length === 0 ? <Empty title="Nothing to look at">An alert comes here and to your email within minutes.</Empty> : (
                            <ul className="grid gap-3">{waiting.map((one) => (
                                <li key={one.id} className={`rounded-control border p-4 ${one.level === 'high' && !one.practice ? 'border-bad' : 'border-line'}`}>
                                    <div className="flex items-start gap-3">
                                        <ShieldAlert size={24} aria-hidden className={`mt-0.5 shrink-0 ${one.practice ? 'text-ink-soft' : one.level === 'high' ? 'text-bad' : 'text-warn'}`} />
                                        <div className="min-w-0 flex-1">
                                            <div className="flex flex-wrap items-center gap-2"><h3 className="text-lg font-semibold">{one.title}</h3>{one.practice && <Badge>Practice</Badge>}{one.state === 'looking' && <Badge tone="info">{one.owner}</Badge>}</div>
                                            <p className="mt-1 wrap-anywhere">{one.words}</p>
                                            <p className="mt-2 text-ink-soft">{one.advice}</p>
                                            <p className="mt-2 text-sm text-ink-soft">Since {formatDateTime(one.firstAt)}{one.lastAt !== one.firstAt && `, last at ${formatClock(one.lastAt)}`}</p>
                                        </div>
                                    </div>
                                    <div className="mt-4 flex flex-wrap gap-2.5 *:flex-1 sm:*:max-w-44">
                                        {one.userId !== null && <ButtonLink look="line" href={`/admin/people/${one.userId}`}>Open person</ButtonLink>}
                                        {one.state === 'new' && <Button look="line" onClick={() => router.post(`/admin/security/alerts/${one.id}`, { state: 'looking' }, { preserveScroll: true })}>I take it</Button>}
                                        <Button onClick={() => setEnding(one)}>Close</Button>
                                    </div>
                                </li>
                            ))}</ul>
                        )}
                        {done.length > 0 && <details className="mt-3"><summary className="flex min-h-11 cursor-pointer items-center font-medium text-action-dark">Closed in the last 14 days ({done.length})</summary><ul>{done.map((one) => <li key={one.id} className="border-t border-line py-3"><p className="font-semibold">{one.title}{one.practice && ' (practice)'}</p><p className="text-ink-soft">{formatDateTime(one.lastAt)}. {one.owner}: {one.note}</p></li>)}</ul></details>}
                    </Card>
                    <Card title="Wrong tries each hour" note="last 24 hours">
                        <ColumnChart title="Wrong codes and passwords each hour" name="Tries" labels={hours.map((one) => formatHour(one.at))} values={hours.map((one) => one.wrong + one.blocked)} />
                        {tries > 0 && <div className="mt-4"><SegmentBar items={[{ label: 'Stopped before we read it', value: sums.blocked }, { label: 'Read, and wrong', value: sums.wrong }]} /></div>}
                    </Card>
                    <Card title="Addresses with the most tries">
                        <DataTable caption="Addresses" rows={addresses} rowKey={(one) => one.address} empty={<Empty title="None today">Nobody typed a wrong code or password.</Empty>} columns={[
                            { key: 'address', label: 'Address', cell: (one) => one.address },
                            { key: 'people', label: 'Accounts', right: true, cell: (one) => formatNumber(one.people) },
                            { key: 'times', label: 'Tries', right: true, cell: (one) => formatNumber(one.times) },
                            { key: 'last', label: 'Last', cell: (one) => formatClock(one.lastAt) },
                            { key: 'do', label: 'Sign-in', cell: (one) => shut.has(one.address) ? <Badge tone="bad">Closed</Badge> : <Button look="line" className="w-28 px-3" onClick={() => setClosing(one.address)}>Close</Button> },
                        ]} />
                        {closed.length > 0 && <><h3 className="mt-5 mb-1 font-semibold">Closed now</h3><ul>{closed.map((one) => <li key={one.address} className="flex items-center justify-between gap-3 border-t border-line py-3"><div className="min-w-0"><p className="font-medium wrap-anywhere">{one.address}</p><p className="text-ink-soft">{one.reason}. Until {formatDateTime(one.until)}</p></div><Button look="line" className="w-28 shrink-0 px-3" onClick={() => router.delete('/admin/security/addresses', { data: { address: one.address }, preserveScroll: true })}>Open</Button></li>)}</ul></>}
                    </Card>
                    <Card title="Accounts that were tried most">
                        <DataTable caption="Accounts" rows={people} rowKey={(one) => one.who} empty={<Empty title="None today">No account was tried.</Empty>} columns={[
                            { key: 'who', label: 'Account', cell: (one) => one.userId && one.name ? <Link href={`/admin/people/${one.userId}`} className="-my-2.5 inline-flex min-h-11 items-center text-action-dark hover:underline">{one.name}</Link> : <span className="font-normal text-ink-soft">No account has this email</span> },
                            { key: 'times', label: 'Tries', right: true, cell: (one) => formatNumber(one.times) },
                            { key: 'places', label: 'Addresses', right: true, cell: (one) => formatNumber(one.places) },
                            { key: 'last', label: 'Last', cell: (one) => formatClock(one.lastAt) },
                        ]} />
                    </Card>
                </div>
                <div className="grid min-w-0 content-start gap-4 lg:gap-5">
                    <Card title="Emergency stop"><p className="mb-2 text-ink-soft">During an attack, one press stops this part for everyone. People can still look at the site.</p><ul>{brakes.map((one) => <li key={one.key} className="flex items-center gap-3 border-t border-line py-2.5"><span className="min-w-0 flex-1"><strong className="block font-semibold">{one.label}</strong><span className="text-sm text-ink-soft">{one.words}</span></span><Button look={one.on ? 'action' : 'danger'} className="min-w-28" onClick={() => (one.on ? router.post('/admin/security/stop', { key: one.key, on: false }, { preserveScroll: true }) : setStopping(one.key))}>{one.on ? 'Go on' : 'Stop'}</Button></li>)}</ul></Card>
                    <Card title="What protects us" note={`${on} of ${protections.length}`}>
                        <ul>{protections.map((one) => (
                            <li key={one.label} className="flex items-start gap-3 border-t border-line py-3 first:border-0 first:pt-0 last:pb-0">
                                {one.ok ? <CircleCheck size={22} aria-label="On" className="mt-0.5 shrink-0 text-good" /> : <CircleAlert size={22} aria-label="Open" className="mt-0.5 shrink-0 text-warn" />}
                                <div className="min-w-0 flex-1"><p className="font-medium">{one.label}</p><p className="text-ink-soft">{one.words}</p></div>
                                {one.href && <ButtonLink look="line" href={one.href} className="w-20 shrink-0 px-2">Open</ButtonLink>}
                            </li>
                        ))}</ul>
                    </Card>
                    <Card title="The SRE team" note="how they sign in">
                        <ul>{team.map((one) => <li key={one.id} className="flex items-center justify-between gap-3 border-t border-line py-3 first:border-0 first:pt-0 last:pb-0"><div className="min-w-0"><p className="font-medium">{one.name}</p><p className="text-ink-soft">{one.ways.join(', ') || 'Only a code by email'}</p></div><Badge tone={one.strong ? 'good' : 'warn'}>{one.strong ? 'Strong' : 'Too weak'}</Badge></li>)}</ul>
                    </Card>
                </div>
            </div>
            <ReasonDialog title={stopping === null ? null : `Stop: ${brakes.find((one) => one.key === stopping)?.label}`} text="It works at once, for everyone. The team sees who did it and why." action="/admin/security/stop" data={{ key: stopping ?? '', on: '1' }} danger onClose={() => setStopping(null)} />
            <ReasonDialog title={ending ? 'Close this alert' : null} text="Write in a few words what it was and what you did." action={`/admin/security/alerts/${ending?.id}`} data={{ state: 'closed' }} onClose={() => setEnding(null)} />
            <ReasonDialog title={closing ? 'Close sign-in for a day' : null} text={`Nobody at ${closing} can sign in for a day, except on a device that they used before.`} action="/admin/security/addresses" data={{ address: closing ?? '' }} danger onClose={() => setClosing(null)} />
        </>
    );
}

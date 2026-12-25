import { Head, router, usePage } from '@inertiajs/react';
import { Check, CircleAlert, CircleCheck, Clock3, Copy, Lightbulb, TriangleAlert, UserRound } from 'lucide-react';
import { useState } from 'react';
import { formatDay, formatNumber } from '@/lib/format';
import { useMayOpen } from '@/lib/may-open';
import { Button, ButtonLink } from '@/ui/button';
import { Card, Empty, PageTitle } from '@/ui/card';
import { ColumnChart } from '@/ui/charts';
import { HelperSigns } from '@/ui/helper-signs';
import { KpiGrid, type KpiData } from '@/ui/kpi';
import { Panels, type PanelData } from '@/ui/panel';
import { Ring } from '@/ui/ring';
import { roleIcons, type RoleChoice } from '@/ui/role-tiles';
import { toneSoft, type Tone } from '@/ui/tone';

type Step = { title: string; detail: string; href: string; done: boolean; waiting: boolean };
type Task = { title: string; detail: string; action: string; href: string; tone: Tone };
const taskIcon = { bad: CircleAlert, warn: TriangleAlert, good: CircleCheck, plain: Lightbulb, info: Clock3 };
type Props = { more: RoleChoice[]; panels: PanelData[]; kpis: KpiData[]; tasks: Task[]; works: boolean; firstName: string; purpose: string; steps: Step[]; shareLink: string | null; introduced: number; introducedByWeek: { at: string; total: number }[]; team: number | null; licenceEnds: string | null };

export default function Home({ panels, kpis: work, tasks, works, more, firstName, purpose, steps, shareLink, introduced, introducedByWeek, team, licenceEnds }: Props) {
    const mayOpen = useMayOpen();
    const done = steps.filter((step) => step.done).length;
    const left = steps.length - done;
    const kpis: KpiData[] = [
        ...work,
        ...(left === 0 ? [] : [{ label: 'Set-up', value: `${done} of ${steps.length}`, note: `${left} to go`, tone: 'warn' as const }]),
        ...(introduced === 0 && work.length > 1 ? [] : [{ label: 'People you introduced', value: formatNumber(introduced), note: `${introducedByWeek.at(-1)?.total ?? 0} this week`, tone: introduced ? 'good' as const : 'plain' as const, trend: introducedByWeek.map((week) => week.total) }]),
        ...(team === null ? [] : [{ label: 'Your team', value: formatNumber(team), note: team === 1 ? 'Person' : 'People', tone: 'plain' as const, href: mayOpen('/team') ? '/team' : null }]),
        ...(licenceEnds === null ? [] : [{ label: 'Licence ends', value: formatDay(licenceEnds), note: licenceEnds.slice(0, 4), tone: 'plain' as const }]),
    ];
    return (
        <>
            <Head title="Dashboard" />
            <PageTitle title={tasks.length > 0 ? `${tasks.length} ${tasks.length === 1 ? 'thing' : 'things'} to do, ${firstName}` : left === 0 ? `You are all set, ${firstName}` : `${left} ${left === 1 ? 'step' : 'steps'} to finish, ${firstName}`}>{tasks.length > 0 ? 'The most urgent one is first.' : purpose}</PageTitle>
            {(works || tasks.length > 0) && <div className="mb-4 lg:mb-5"><Today tasks={tasks} /></div>}
            <HelperSigns />
            <KpiGrid items={kpis} />
            <Panels panels={panels} />
            <div className="grid gap-4 lg:grid-cols-2 lg:items-start lg:gap-5">
                {left > 0 && <Card>
                    <div className="mb-4 flex items-center gap-4"><Ring done={done} total={steps.length} /><div><h2 className="text-lg font-semibold">Getting started</h2><p className="text-ink-soft">Do these once.</p></div></div>
                    <ol>{steps.map((step) => (
                        <li key={step.title} className="flex items-center gap-3.5 border-t border-line py-3">
                            <span className={`grid size-9 shrink-0 place-items-center rounded-pill ${step.done ? 'bg-chart-3 text-white' : step.waiting ? 'bg-action-soft text-action-dark' : 'border-2 border-line-strong'}`}>{step.done ? <Check size={19} aria-label="Done" /> : step.waiting ? <Clock3 size={19} aria-label="Waiting" /> : null}</span>
                            <div className="min-w-0 flex-1"><p className="font-semibold">{step.title}</p>{!step.done && <p className="text-ink-soft">{step.detail}</p>}</div>
                            {!step.done && <ButtonLink href={step.href} look={step.waiting ? 'line' : 'action'} className="w-24 px-3">{step.waiting ? 'See' : 'Start'}</ButtonLink>}
                        </li>
                    ))}</ol>
                </Card>}
                {shareLink && <ShareLink link={shareLink} />}
                {introduced > 0 && <Card title="People you introduced" note="by week"><ColumnChart title="People you introduced by week" name="People" height={180} labels={introducedByWeek.map((week) => formatDay(week.at))} values={introducedByWeek.map((week) => week.total)} /></Card>}
                {more.length > 0 && <More roles={more} />}
            </div>
        </>
    );
}

/** The first job is big, so it is found in a moment. */
function Today({ tasks }: { tasks: Task[] }) {
    const [first, ...rest] = tasks;
    if (!first) return <Card title="Today"><Empty title="Nothing is waiting">New jobs appear here by themselves.</Empty></Card>;
    const First = taskIcon[first.tone];
    return (
        <Card title="Today">
            <div className={`flex flex-col gap-4 rounded-card p-4 sm:flex-row sm:items-center sm:p-5 ${toneSoft[first.tone]}`}><First size={34} aria-hidden className="shrink-0 max-sm:hidden" /><div className="min-w-0 flex-1"><p className="text-xl font-bold text-ink wrap-anywhere sm:text-2xl">{first.title}</p><p className="mt-0.5 text-ink">{first.detail}</p></div><ButtonLink href={first.href} className="min-h-13 px-3 sm:w-32">{first.action}</ButtonLink></div>
            {rest.length > 0 && <ul className="mt-2">{rest.map((task, index) => { const Icon = taskIcon[task.tone]; return <li key={`${index}${task.title}`} className="flex items-center gap-3 border-t border-line py-3 first:border-0 last:pb-0 sm:gap-4 sm:px-5"><span className={`grid size-11 shrink-0 place-items-center rounded-pill ${toneSoft[task.tone]}`}><Icon size={20} aria-hidden /></span><div className="min-w-0 flex-1"><p className="font-semibold wrap-anywhere">{task.title}</p><p className="text-ink-soft">{task.detail}</p></div><ButtonLink href={task.href} look="line" className="w-28 shrink-0 px-3 sm:w-32">{task.action}</ButtonLink></li>; })}</ul>}
        </Card>
    );
}

/** One press, and the same person can do something new here. */
function More({ roles }: { roles: RoleChoice[] }) {
    const [busy, setBusy] = useState<string | null>(null);
    return (
        <Card title="Do more with this account" action={{ label: 'All my roles', href: '/roles' }}>
            <ul>{roles.map((one) => { const Icon = roleIcons[one.key] ?? UserRound; return <li key={one.key} className="flex items-center gap-3.5 border-t border-line py-3 first:border-0 first:pt-0 last:pb-0"><span className="grid size-11 shrink-0 place-items-center rounded-pill bg-action-soft text-action-dark"><Icon size={20} aria-hidden /></span><div className="min-w-0 flex-1"><p className="font-semibold">{one.label}</p><p className="text-ink-soft">{one.purpose}</p></div><Button look="line" className="w-24 shrink-0 px-3" aria-label={`Add ${one.label}`} busy={busy === one.key} onClick={() => router.post('/roles', { role: one.key }, { onStart: () => setBusy(one.key), onFinish: () => setBusy(null) })}>Add</Button></li>; })}</ul>
        </Card>
    );
}

function ShareLink({ link }: { link: string }) {
    const [copied, setCopied] = useState(false);
    // Whoever may earn says so first. The law asks for it.
    const { ad } = usePage().props as unknown as { ad: string | null };
    const words = [ad, link].filter(Boolean).join('\n');
    const share = async () => {
        if (navigator.share) { await navigator.share({ title: 'Social Real Estate', text: words }).catch(() => undefined); return; }
        await navigator.clipboard.writeText(words);
        setCopied(true);
        setTimeout(() => setCopied(false), 3000);
    };
    return (
        <Card title="Your own link">
            <p>Share it with people you know. We remember that you introduced them.</p>{ad && <p className="mt-2">Your message starts with: <strong className="font-semibold">{ad}</strong></p>}
            <div className="mt-3 flex flex-col gap-2.5 sm:flex-row"><code className="flex min-h-11 min-w-0 flex-1 items-center rounded-control bg-canvas px-3.5 text-sm wrap-anywhere">{link}</code><Button onClick={share}><Copy size={18} aria-hidden /><span aria-live="polite">{copied ? 'Copied' : 'Share'}</span></Button></div>
        </Card>
    );
}

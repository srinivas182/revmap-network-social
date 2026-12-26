import { Head } from '@inertiajs/react';
import { CircleAlert, CircleCheck, Lightbulb, TriangleAlert } from '@/ui/icons';
import { describeAction } from '@/lib/activity';
import { formatDateTime, formatDay } from '@/lib/format';
import { ButtonLink } from '@/ui/button';
import { Card, Empty } from '@/ui/card';
import { Hero } from '@/ui/hero';
import { ColumnChart, SegmentBar } from '@/ui/charts';
import { HelperSigns } from '@/ui/helper-signs';
import { KpiGrid, type KpiData } from '@/ui/kpi';
import { toneSoft, type Tone } from '@/ui/tone';

type Task = { title: string; detail: string; action: string; href: string; tone: Tone };
type Props = {
    kpis: KpiData[];
    tasks: Task[];
    switches: Partial<Record<'off' | 'team' | 'pilot' | 'everyone', number>>;
    changes: { at: string; total: number }[];
    mayAll: boolean; recent: { id: number; at: string; who: string; action: string; subject: string }[];
};

const taskIcon = { bad: CircleAlert, warn: TriangleAlert, good: CircleCheck, plain: Lightbulb, info: Lightbulb };

export default function Overview({ kpis, tasks, switches, changes, mayAll, recent }: Props) {
    const urgent = tasks.filter((task) => task.tone === 'bad').length;
    const title = urgent > 0 ? `${urgent} ${urgent === 1 ? 'problem needs' : 'problems need'} you now` : tasks.length > 0 ? `${tasks.length} ${tasks.length === 1 ? 'thing' : 'things'} to do` : 'Everything is running well';
    return (
        <>
            <Head title="Dashboard" />
            <Hero title={title} text="Live figures from every part of the platform." />
            <KpiGrid items={kpis} />
            <div className="grid gap-4 lg:grid-cols-[1.6fr_1fr] lg:gap-5">
                <div className="grid min-w-0 content-start gap-4 lg:gap-5">
                    <HelperSigns />
                    <Card title="Do next">
                        {tasks.length === 0 ? <Empty title="Nothing is waiting">New jobs appear here by themselves.</Empty> : (
                            <ul>{tasks.map((task) => {
                                const Icon = taskIcon[task.tone];
                                return (
                                    <li key={task.title} className="flex items-center gap-3 border-t border-line py-3 first:border-0 first:pt-0 last:pb-0 sm:gap-4">
                                        <span className={`grid size-11 shrink-0 place-items-center rounded-pill ${toneSoft[task.tone]}`}><Icon size={20} aria-hidden /></span>
                                        <div className="min-w-0 flex-1"><p className="font-semibold">{task.title}</p><p className="text-ink-soft">{task.detail}</p></div>
                                        <ButtonLink href={task.href} look={task.tone === 'bad' ? 'action' : 'line'} className="w-28 shrink-0 px-2 text-center whitespace-normal">{task.action}</ButtonLink>
                                    </li>
                                );
                            })}</ul>
                        )}
                    </Card>
                    <Card title="Changes by day" note="last 14 days"><ColumnChart title="Changes made in Admin by day" name="Changes" labels={changes.map((day) => formatDay(day.at))} values={changes.map((day) => day.total)} /></Card>
                </div>
                <div className="grid min-w-0 content-start gap-4 lg:gap-5">
                    {mayAll && <><Card title="Who sees each feature" action={{ label: 'Change', href: '/admin/modules' }}>
                        <SegmentBar items={[{ label: 'Everyone', value: switches.everyone ?? 0 }, { label: 'Pilot agencies', value: switches.pilot ?? 0 }, { label: 'SRE team', value: switches.team ?? 0 }, { label: 'Off', value: switches.off ?? 0 }]} />
                    </Card>
                    <Card title="Latest activity" action={{ label: 'See all', href: '/admin/activity' }}>
                        {recent.length === 0 ? <Empty title="No activity yet">Every change is kept here.</Empty> : (
                            <ul>{recent.map((entry) => <li key={entry.id} className="border-t border-line py-2.5 first:border-0 first:pt-0 last:pb-0"><p className="font-medium">{describeAction(entry.action, entry.subject)}</p><p className="text-sm text-ink-soft">{entry.who}, {formatDateTime(entry.at)}</p></li>)}</ul>
                        )}
                    </Card></>}
                </div>
            </div>
        </>
    );
}

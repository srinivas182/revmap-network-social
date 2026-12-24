import { Head } from '@inertiajs/react';
import { Check, Clock3, Copy } from 'lucide-react';
import { useState } from 'react';
import { formatDay, formatNumber } from '@/lib/format';
import { Button, ButtonLink } from '@/ui/button';
import { Card, PageTitle } from '@/ui/card';
import { ColumnChart } from '@/ui/charts';
import { KpiGrid, type KpiData } from '@/ui/kpi';
import { Ring } from '@/ui/ring';

type Step = { title: string; detail: string; href: string; done: boolean; waiting: boolean };
type Props = { firstName: string; purpose: string; steps: Step[]; shareLink: string | null; introduced: number; introducedByWeek: { at: string; total: number }[]; team: number | null; licenceEnds: string | null };

export default function Home({ firstName, purpose, steps, shareLink, introduced, introducedByWeek, team, licenceEnds }: Props) {
    const done = steps.filter((step) => step.done).length;
    const left = steps.length - done;
    const kpis: KpiData[] = [
        { label: 'Set-up', value: `${done} of ${steps.length}`, note: left === 0 ? 'All done' : `${left} to go`, tone: left === 0 ? 'good' : 'warn' },
        { label: 'People you introduced', value: formatNumber(introduced), note: `${introducedByWeek.at(-1)?.total ?? 0} this week`, tone: introduced ? 'good' : 'plain', trend: introducedByWeek.map((week) => week.total) },
        ...(team === null ? [] : [{ label: 'Your team', value: formatNumber(team), note: team === 1 ? 'Person' : 'People', tone: 'plain' as const, href: '/team' }]),
        ...(licenceEnds === null ? [] : [{ label: 'Licence ends', value: formatDay(licenceEnds), note: licenceEnds.slice(0, 4), tone: 'plain' as const }]),
    ];
    return (
        <>
            <Head title="Dashboard" />
            <PageTitle title={left === 0 ? `You are all set, ${firstName}` : `${left} ${left === 1 ? 'step' : 'steps'} to finish, ${firstName}`}>{purpose}</PageTitle>
            <KpiGrid items={kpis} />
            <div className="grid gap-4 lg:grid-cols-2 lg:gap-5">
                <Card>
                    <div className="mb-4 flex items-center gap-4"><Ring done={done} total={steps.length} /><div><h2 className="text-lg font-semibold">Getting started</h2><p className="text-ink-soft">{left === 0 ? 'Everything is ready.' : 'Do these once.'}</p></div></div>
                    <ol>{steps.map((step) => (
                        <li key={step.title} className="flex items-center gap-3.5 border-t border-line py-3">
                            <span className={`grid size-9 shrink-0 place-items-center rounded-pill ${step.done ? 'bg-chart-3 text-white' : step.waiting ? 'bg-action-soft text-action-dark' : 'border-2 border-line-strong'}`}>{step.done ? <Check size={19} aria-label="Done" /> : step.waiting ? <Clock3 size={19} aria-label="Waiting" /> : null}</span>
                            <div className="min-w-0 flex-1"><p className="font-semibold">{step.title}</p>{!step.done && <p className="text-ink-soft">{step.detail}</p>}</div>
                            {!step.done && <ButtonLink href={step.href} look={step.waiting ? 'line' : 'action'} className="px-4">{step.waiting ? 'See' : 'Start'}</ButtonLink>}
                        </li>
                    ))}</ol>
                </Card>
                <div className="grid content-start gap-4 lg:gap-5">
                    {shareLink && <ShareLink link={shareLink} />}
                    <Card title="People you introduced" note="by week"><ColumnChart title="People you introduced by week" name="People" height={180} labels={introducedByWeek.map((week) => formatDay(week.at))} values={introducedByWeek.map((week) => week.total)} /></Card>
                </div>
            </div>
        </>
    );
}

function ShareLink({ link }: { link: string }) {
    const [copied, setCopied] = useState(false);
    const share = async () => {
        if (navigator.share) { await navigator.share({ title: 'Social Real Estate', url: link }).catch(() => undefined); return; }
        await navigator.clipboard.writeText(link);
        setCopied(true);
        setTimeout(() => setCopied(false), 3000);
    };
    return (
        <Card title="Your own link">
            <p>Share it with people you know. We remember that you introduced them.</p>
            <div className="mt-3 flex flex-col gap-2.5 sm:flex-row"><code className="flex min-h-11 min-w-0 flex-1 items-center rounded-control bg-canvas px-3.5 text-sm wrap-anywhere">{link}</code><Button onClick={share}><Copy size={18} aria-hidden /><span aria-live="polite">{copied ? 'Copied' : 'Share'}</span></Button></div>
        </Card>
    );
}

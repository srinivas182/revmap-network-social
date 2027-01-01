import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';
import { formatDateTime, formatDay, formatNumber } from '@/lib/format';
import { Button, ButtonLink } from '@/ui/button';
import { Badge, Card, Empty, PageTitle } from '@/ui/card';
import { ColumnChart } from '@/ui/charts';
import { Star } from '@/ui/icons';
import { KpiGrid } from '@/ui/kpi';
import { ReasonDialog } from '@/ui/reason-dialog';
import { ReviewView, Spread, type ReviewCard } from './parts';

type Row = ReviewCard & { agent: { id: number; name: string }; status: string; why: string | null; replyWaits: boolean; home: number | null; complaints: { id: number; reason: string; words: string | null; byAgent: boolean; status: string; at: string }[] };
type Props = { show: string; older: string | null; newer: string | null; reviews: Row[]; numbers: { todo: number; live: number; average: number | null; answered: number; asked: number; wrote: number; off: number; agents: number }; spread: { stars: number; total: number }[]; weeks: { at: string; total: number }[] };
const part = (some: number, all: number) => (all === 0 ? 'None yet' : `${Math.round((some / all) * 100)}%`);

export default function AdminReviews({ show, older, newer, reviews, numbers, spread, weeks }: Props) {
    const [asked, setAsked] = useState<{ id: number; live: boolean } | null>(null);
    const chip = (on: boolean) => `min-h-11 rounded-control border px-2 font-medium ${on ? 'border-action bg-action text-white' : 'border-line-strong bg-surface hover:bg-canvas'}`;
    return (
        <>
            <Head title="Reviews" />
            <PageTitle title="Reviews" actions={<ButtonLink look="line" href="/reviews/rules">Our rules</ButtonLink>}>Complaints, and words that need a person. Few stars alone are never a reason to take a review off.</PageTitle>
            <KpiGrid items={[
                { label: 'Waiting for you', value: formatNumber(numbers.todo), note: numbers.todo ? 'Look at these first' : 'Nothing waits', tone: numbers.todo ? 'warn' : 'good' },
                { label: 'Stars on the site', value: numbers.average === null ? 'None yet' : numbers.average.toFixed(1), note: `${formatNumber(numbers.live)} for ${formatNumber(numbers.agents)} ${numbers.agents === 1 ? 'agent' : 'agents'}`, tone: 'plain' },
                { label: 'People who wrote', value: part(numbers.wrote, numbers.asked), note: `Of ${formatNumber(numbers.asked)} we asked`, tone: 'plain' },
                { label: 'Answered by agents', value: part(numbers.answered, numbers.live), note: `${formatNumber(numbers.off)} taken off`, tone: 'plain' },
            ]} />
            <div className="grid gap-4 lg:grid-cols-[1.6fr_1fr] lg:items-start lg:gap-5">
                <Card>
                    <div role="group" aria-label="Show" className="grid grid-cols-3 gap-2">{([['todo', `To do ${numbers.todo || ''}`], ['live', 'On the site'], ['off', 'Taken off']] as const).map(([key, label]) => <button key={key} type="button" aria-pressed={show === key} onClick={() => router.get('/admin/reviews', { show: key })} className={chip(show === key)}>{label}</button>)}</div>
                    {reviews.length === 0 ? <Empty title="Nothing here" icon={Star}>Reviews with good words go live by themselves.</Empty> : <ul className="mt-5 divide-y divide-line *:py-5 *:first:pt-0 *:last:pb-0">{reviews.map((one) => (
                        <li key={one.id}>
                            <p className="mb-2 flex flex-wrap items-center gap-2">About <Link href={`/admin/people/${one.agent.id}`} className="inline-flex min-h-11 items-center font-semibold text-action-dark hover:underline">{one.agent.name}</Link>{one.status === 'waiting' && <Badge tone="warn">Not on the site yet</Badge>}{one.status === 'off' && <Badge tone="bad">Taken off</Badge>}{one.replyWaits && <Badge tone="warn">The answer waits</Badge>}</p>
                            <ReviewView one={one} agent={one.agent.name.split(' ')[0]} />
                            {one.why && <p className="mt-3 rounded-control bg-warn-soft px-4 py-3 font-medium">{one.why}</p>}
                            {one.complaints.map((two) => <div key={two.id} className={`mt-3 rounded-control px-4 py-3 ${two.status === 'open' ? 'bg-warn-soft' : 'bg-canvas'}`}><p className="font-semibold">{two.reason}</p>{two.words && <p>{two.words}</p>}<p className="text-sm text-ink-soft">{two.byAgent ? 'From the agent' : 'From a visitor'}, {formatDateTime(two.at)}{two.status === 'open' ? '' : two.status === 'kept' ? '. The review stayed.' : '. The review went.'}</p></div>)}
                            <div className="mt-4 grid grid-cols-2 gap-2.5"><Button look="line" onClick={() => setAsked({ id: one.id, live: false })} disabled={one.status === 'off'}>Take it off</Button><Button onClick={() => setAsked({ id: one.id, live: true })}>{one.status === 'live' ? 'It stays' : 'Put it on the site'}</Button></div>
                        </li>
                    ))}</ul>}
                    {(older || newer) && <div className="mt-4 grid grid-cols-2 gap-2.5">{newer ? <ButtonLink href={newer} look="line">Back</ButtonLink> : <span />}{older && <ButtonLink href={older} look="line">Next</ButtonLink>}</div>}
                </Card>
                <div className="grid min-w-0 gap-4 lg:gap-5"><Card title="Stars"><Spread spread={Object.fromEntries(spread.map((one) => [one.stars, one.total]))} count={numbers.live} /></Card><Card title="Reviews each week" note="last 12 weeks"><ColumnChart title="Reviews each week" name="Reviews" labels={weeks.map((one) => formatDay(one.at))} values={weeks.map((one) => one.total)} /></Card></div>
            </div>
            <ReasonDialog title={asked === null ? null : asked.live ? 'Keep this review' : 'Take this review off'} text={asked?.live ? 'Whoever complained reads your reason.' : 'Only for one of our five reasons. The writer reads your reason and can change the review.'} action={`/admin/reviews/${asked?.id}`} data={{ live: asked?.live ? '1' : '0' }} danger={asked?.live === false} onClose={() => setAsked(null)} />
        </>
    );
}

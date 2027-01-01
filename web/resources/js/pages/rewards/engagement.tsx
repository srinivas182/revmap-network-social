import { Head, Link } from '@inertiajs/react';
import { useState } from 'react';
import { formatDateTime, formatMoney, formatNumber } from '@/lib/format';
import { ButtonLink } from '@/ui/button';
import { Badge, Card, Empty, PageTitle } from '@/ui/card';
import { DataTable } from '@/ui/data-table';
import { ArrowLeft, ChevronDown, Download } from '@/ui/icons';
import { KpiGrid } from '@/ui/kpi';
import type { Tone } from '@/ui/tone';

type Step = { step: string; at: string; days: number; points: number; factor: number; score: number };
type Row = { code: string; name: string | null; place: number; score: number; share: number; in: boolean; cents: number; people: number; steps: Step[] };
type Activity = { no: number; group: string; words: string; tier: number; points: number; paid: boolean; times: number | null };
type Props = { home: { id: number; address: string; price: string; link: string }; report: { rows: Row[]; activities: Activity[]; bonus: number; top: number; least: number; fades: number; ended: string | null }; tiers: Record<string, string>; isHq: boolean };

const tones: Record<number, Tone> = { 0: 'bad', 1: 'plain', 2: 'plain', 3: 'info', 4: 'warn', 5: 'good' };

/** The ranking of the reward model: who brought people, what each step counts today, and who would earn. */
export default function Engagement({ home, report, tiers, isHq }: Props) {
    const [tier, setTier] = useState<number | null>(null);
    const [counted, setCounted] = useState(true);
    const { rows, bonus, top, least, fades, ended } = report;
    const shown = report.activities.filter((one) => (tier === null || one.tier === tier) && (!counted || one.times !== null));
    const pill = (on: boolean) => `min-h-11 rounded-pill border px-4 font-medium ${on ? 'border-action bg-action text-white' : 'border-line-strong hover:bg-canvas'}`;
    return (
        <>
            <Head title={`Engagement, ${home.address}`} />
            <Link href="/engagement" className="mb-2 inline-flex min-h-11 items-center gap-2 font-medium text-action-dark hover:underline"><ArrowLeft size={18} aria-hidden />Engagement</Link>
            <PageTitle title="Who brought people" actions={<><a href={`/engagement/${home.id}/file`} className="inline-flex min-h-11 items-center justify-center gap-2 rounded-control border border-line-strong bg-surface px-5 font-semibold hover:bg-canvas"><Download size={18} aria-hidden />Export</a><ButtonLink look="line" href={home.link}>See the page</ButtonLink></>}>{home.address}. {home.price}</PageTitle>
            <KpiGrid items={[
                { label: ended ? 'Bonus divided' : 'Bonus now', value: formatMoney(bonus), note: ended ? 'The package is over' : 'If it were sold today', tone: bonus > 0 ? 'good' : 'plain' }, { label: 'People who shared', value: formatNumber(rows.length), note: rows.length === 20 ? 'The first 20' : 'With somebody who came', tone: 'plain' },
                { label: ended ? 'Earned' : 'Would earn', value: formatNumber(rows.filter((one) => one.in).length), note: top >= 50 ? `Everyone with ${least}% or more` : `The best ${top}, with ${least}% or more`, tone: 'plain' }, { label: 'Points together', value: formatNumber(Math.round(rows.reduce((all, one) => all + one.score, 0))), note: fades > 0 ? `Less each day, 0 after ${fades} days` : 'They stay the same', tone: 'plain' },
            ]} />
            <div className="grid gap-4 lg:gap-5">
                <Card title="Ranking" note={isHq ? 'names are for SRE only' : 'member codes, never names'}>
                    {rows.length === 0 ? <Empty title="Nobody yet">When somebody comes through a shared link, the person who shared stands here.</Empty> : <ol>{rows.map((one) => <Person key={one.place} one={one} isOver={ended !== null} />)}</ol>}
                </Card>
                <Card title="All 51 activities" note="points and tiers of the reward model">
                    <div role="group" aria-label="Show" className="mb-3 flex flex-wrap gap-2"><button type="button" aria-pressed={tier === null} onClick={() => setTier(null)} className={pill(tier === null)}>All</button>{Object.entries(tiers).filter(([key]) => key !== '0').map(([key, label]) => <button key={key} type="button" aria-pressed={tier === Number(key)} onClick={() => setTier(Number(key))} className={pill(tier === Number(key))}>{key} {label}</button>)}</div>
                    <label className="mb-2 flex min-h-11 cursor-pointer items-center gap-3"><input type="checkbox" checked={counted} onChange={(event) => setCounted(event.target.checked)} className="size-6 accent-action" />Only what is counted on each home</label>
                    <DataTable caption="Activities" rows={shown} rowKey={(one) => one.no} empty={<p className="text-ink-soft">Nothing in this tier.</p>} columns={[
                        { key: 'words', label: 'Activity', cell: (one) => <span>{one.no}. {one.words}<span className="block text-sm font-normal text-ink-soft">{one.group}</span></span> }, { key: 'tier', label: 'Tier', cell: (one) => <Badge tone={tones[one.tier]}>{one.tier} {tiers[one.tier]}</Badge> },
                        { key: 'points', label: 'Points', cell: (one) => formatNumber(one.points), right: true }, { key: 'paid', label: 'Can bring money', cell: (one) => (one.paid ? 'Yes' : 'No') }, { key: 'times', label: 'On this home', cell: (one) => (one.times === null ? 'Not per home' : formatNumber(one.times)), right: true },
                    ]} />
                    <p className="mt-3 text-ink-soft">Tier 1 and 2 show interest and never bring money. The bonus of a home counts these six steps through a shared link: asked, inspection booked, came, offer, contract and bought. HQ can change their points in the rule.</p>
                </Card>
            </div>
        </>
    );
}

function Person({ one, isOver }: { one: Row; isOver: boolean }) {
    return (
        <li className="border-t border-line first:border-0">
            <details className="group">
                <summary className="flex min-h-16 cursor-pointer list-none items-center gap-3 py-3 hover:bg-canvas">
                    <span className={`grid size-9 shrink-0 place-items-center rounded-full font-semibold ${one.in ? 'bg-good-soft text-good' : 'bg-canvas text-ink-soft'}`}>{one.place}</span>
                    <span className="min-w-0 flex-1"><strong className="block font-semibold wrap-anywhere">{one.name ?? `Member ${one.code}`}</strong><span className="block text-sm text-ink-soft">{formatNumber(one.score)} points, {one.share}%. {formatNumber(one.people)} {one.people === 1 ? 'person' : 'people'} came</span><span aria-hidden className="mt-1.5 block h-1.5 max-w-md rounded-pill bg-canvas"><span className={`block h-1.5 rounded-pill ${one.in ? 'bg-good' : 'bg-line-strong'}`} style={{ width: `${Math.max(1, one.share)}%` }} /></span></span>
                    <span className="text-right"><strong className="block text-lg">{one.in ? formatMoney(one.cents) : '$0'}</strong><span className="text-sm text-ink-soft">{one.in ? (isOver ? 'earned' : 'would earn') : 'not in'}</span></span>
                    <ChevronDown size={20} aria-hidden className="shrink-0 text-ink-soft transition group-open:rotate-180" />
                </summary>
                <div className="pb-4 md:pl-12"><DataTable caption="Steps" rows={one.steps.map((step, at) => ({ ...step, id: at }))} rowKey={(step) => step.id} empty={null} columns={[
                    { key: 'step', label: 'What happened', cell: (step) => step.step }, { key: 'at', label: 'When', cell: (step) => formatDateTime(step.at) }, { key: 'days', label: 'Days ago', cell: (step) => formatNumber(step.days), right: true }, { key: 'points', label: 'Points', cell: (step) => formatNumber(step.points), right: true }, { key: 'factor', label: 'Counts now', cell: (step) => `${Math.round(step.factor * 1000) / 10}%`, right: true }, { key: 'score', label: 'Score', cell: (step) => formatNumber(step.score), right: true },
                ]} /></div>
            </details>
        </li>
    );
}

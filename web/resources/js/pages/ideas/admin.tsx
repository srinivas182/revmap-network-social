import { Head, Link, router } from '@inertiajs/react';
import { Bug, ChevronRight, Lightbulb, ShieldAlert, type LucideIcon } from 'lucide-react';
import { formatDateTime, formatDay, formatNumber } from '@/lib/format';
import { ButtonLink } from '@/ui/button';
import { Badge, Card, Empty, PageTitle } from '@/ui/card';
import { ColumnChart, RankBars } from '@/ui/charts';
import { KpiGrid } from '@/ui/kpi';

type Row = { id: number; kind: string; title: string; who: string; role: string; people: number; maybeSame: boolean; at: string };
type Props = { show: string; kind: string | null; kinds: Record<string, string>; older: string | null; newer: string | null; steps: { key: string; label: string; total: number }[]; ideas: Row[]; numbers: { came: number; live: number; wait: number | null; credits: number; wall: number }; days: { at: string; total: number }[] };
export const kindIcon: Record<string, LucideIcon> = { idea: Lightbulb, issue: Bug, security: ShieldAlert };

export default function AdminIdeas({ show, kind, kinds, older, newer, steps, ideas, numbers, days }: Props) {
    const go = (next: { show?: string; kind?: string | null }) => router.get('/admin/ideas', { show: next.show ?? show, ...((next.kind === undefined ? kind : next.kind) ? { kind: (next.kind === undefined ? kind : next.kind) as string } : {}) }, { preserveScroll: true, preserveState: true });
    const chip = (on: boolean) => `min-h-11 rounded-control border px-2 font-medium ${on ? 'border-action bg-action text-white' : 'border-line-strong bg-surface hover:bg-canvas'}`;
    return (
        <>
            <Head title="Ideas" />
            <PageTitle title="Ideas and issues" actions={<ButtonLink href="/thanks" look="line">Recognition wall</ButtonLink>}>What members tell us. They see each step, and get a thank-you when it is live.</PageTitle>
            <KpiGrid items={[
                { label: 'Came in', value: formatNumber(numbers.came), note: 'Last 30 days', tone: 'plain', trend: days.map((one) => one.total) }, { label: 'Went live', value: formatNumber(numbers.live), note: 'Last 90 days', tone: numbers.live > 0 ? 'good' : 'plain' },
                { label: 'From told to live', value: numbers.wait === null ? 'None yet' : `${formatNumber(numbers.wait)} ${numbers.wait === 1 ? 'day' : 'days'}`, note: 'The middle one', tone: 'plain' }, { label: 'Credits given', value: formatNumber(numbers.credits), note: `${formatNumber(numbers.wall)} on the wall`, tone: 'plain' },
            ]} />
            <div className="grid gap-4 lg:grid-cols-[1.6fr_1fr] lg:items-start lg:gap-5">
                <Card>
                    <div role="group" aria-label="Step" className="grid grid-cols-3 gap-2 sm:grid-cols-6">{steps.map((one) => <button key={one.key} type="button" aria-pressed={show === one.key} onClick={() => go({ show: one.key })} className={chip(show === one.key)}>{one.label}{one.total > 0 && ` ${formatNumber(one.total)}`}</button>)}</div>
                    <select aria-label="Kind" value={kind ?? ''} onChange={(event) => go({ kind: event.target.value || null })} className="mt-2 min-h-11 w-full rounded-control border border-line-strong bg-surface px-3 font-medium sm:w-60"><option value="">Every kind</option>{Object.entries(kinds).map(([key, label]) => <option key={key} value={key}>{label}</option>)}</select>
                    {ideas.length === 0 ? <Empty title="Nothing here">When someone tells us something, it comes here first.</Empty> : <ul className="mt-2">{ideas.map((one) => { const Icon = kindIcon[one.kind] ?? Lightbulb; return <li key={one.id} className="border-t border-line first:border-0"><Link href={`/admin/ideas/${one.id}`} className="flex min-h-18 items-center gap-3.5 py-3 hover:bg-canvas"><Icon size={22} aria-hidden className={`shrink-0 ${one.kind === 'security' ? 'text-bad' : 'text-ink-soft'}`} /><span className="min-w-0 flex-1"><strong className="block font-semibold wrap-anywhere">{one.title}</strong><span className="block text-sm text-ink-soft">{one.who}, {one.role}, {formatDateTime(one.at)}</span></span>{one.kind === 'security' && <Badge tone="bad">Private</Badge>}{one.people > 1 && <Badge tone="info">{`${one.people} people`}</Badge>}{one.maybeSame && <Badge tone="warn">Same?</Badge>}<ChevronRight size={20} aria-hidden className="shrink-0 text-ink-soft" /></Link></li>; })}</ul>}
                    {(older || newer) && <div className="mt-3 grid grid-cols-2 gap-2.5">{newer ? <ButtonLink href={newer} look="line">Back</ButtonLink> : <span />}{older && <ButtonLink href={older} look="line">Next</ButtonLink>}</div>}
                </Card>
                <div className="grid min-w-0 gap-4 lg:gap-5"><Card title="Each day" note="last 14 days"><ColumnChart title="Ideas each day" name="Ideas" labels={days.map((one) => formatDay(one.at))} values={days.map((one) => one.total)} /></Card><Card title="Where they are">{steps.some((one) => one.total > 0) ? <RankBars items={steps.filter((one) => one.total > 0).map((one) => ({ label: one.label, value: one.total }))} /> : <p className="text-ink-soft">Nothing yet.</p>}</Card></div>
            </div>
        </>
    );
}

import { Head, Link, router } from '@inertiajs/react';
import { Bug, ChevronRight, Lightbulb, Radar, ShieldAlert, type LucideIcon } from 'lucide-react';
import { useState } from 'react';
import { formatBytes, formatDateTime, formatDay, formatNumber } from '@/lib/format';
import { ButtonLink } from '@/ui/button';
import { Badge, Card, Empty, Notice, PageTitle } from '@/ui/card';
import { ColumnChart, RankBars } from '@/ui/charts';
import { KpiGrid } from '@/ui/kpi';
import { ScoreMark } from './score';

type Row = { id: number; kind: string; title: string; who: string; role: string; people: number; maybeSame: boolean; at: string; score: number | null; why: string | null; level: string | null; back: boolean; until: string | null };
type Pack = { id: number; total: number; who: string; at: string; size: number; opened: number; isPrivate: boolean };
type Props = { show: string; kind: string | null; kinds: Record<string, string>; older: string | null; newer: string | null; steps: { key: string; label: string; total: number }[]; ideas: Row[]; packs: Pack[]; readers: { id: number; name: string; every: number }[]; every: Record<string, string>; numbers: { unscored: number; faults: number; back: number; came: number; live: number; wait: number | null; credits: number; wall: number }; days: { at: string; total: number }[] };
export const kindIcon: Record<string, LucideIcon> = { idea: Lightbulb, issue: Bug, security: ShieldAlert, fault: Radar };

export default function AdminIdeas({ show, kind, kinds, older, newer, steps, ideas, numbers, days, packs, readers, every }: Props) {
    const [picked, setPicked] = useState<number[]>([]);
    const canPick = !['live', 'notnow'].includes(show);
    const go = (next: { show?: string; kind?: string | null }) => router.get('/admin/ideas', { show: next.show ?? show, ...((next.kind === undefined ? kind : next.kind) ? { kind: (next.kind === undefined ? kind : next.kind) as string } : {}) }, { preserveScroll: true, preserveState: true });
    const chip = (on: boolean) => `min-h-11 rounded-control border px-2 font-medium ${on ? 'border-action bg-action text-white' : 'border-line-strong bg-surface hover:bg-canvas'}`;
    return (
        <>
            <Head title="Ideas" />
            <PageTitle title="Ideas and issues" actions={<><ButtonLink href="/thanks" look="line">Recognition wall</ButtonLink><ButtonLink href={picked.length ? `/admin/ideas/pack?ids=${picked.join(',')}` : '/admin/ideas/pack?top=1'}>{picked.length ? `Work pack with ${picked.length}` : 'Work pack'}</ButtonLink></>}>What members tell us and what our monitor finds. When a fix holds for a day, people are thanked by themselves.</PageTitle>
            {numbers.back > 0 && <div className="mb-4"><Notice tone="bad">{numbers.back === 1 ? 'One thing' : `${numbers.back} things`} came back after a fix. Look under Building.</Notice></div>}
            <KpiGrid items={[
                { label: 'Without a score', value: formatNumber(numbers.unscored), note: numbers.unscored ? 'Score these first' : 'All have one', tone: numbers.unscored ? 'warn' : 'good' }, { label: 'Faults open', value: formatNumber(numbers.faults), note: 'Found by our monitor', tone: numbers.faults ? 'warn' : 'good' },
                { label: 'Came in', value: formatNumber(numbers.came), note: 'Last 30 days', tone: 'plain', trend: days.map((one) => one.total) }, { label: 'Went live', value: formatNumber(numbers.live), note: 'Last 90 days', tone: numbers.live > 0 ? 'good' : 'plain' },
                { label: 'From told to live', value: numbers.wait === null ? 'None yet' : `${formatNumber(numbers.wait)} ${numbers.wait === 1 ? 'day' : 'days'}`, note: 'The middle one', tone: 'plain' }, { label: 'Credits given', value: formatNumber(numbers.credits), note: `${formatNumber(numbers.wall)} on the wall`, tone: 'plain' },
            ]} />
            <div className="grid gap-4 lg:grid-cols-[1.6fr_1fr] lg:items-start lg:gap-5">
                <Card>
                    <div role="group" aria-label="Step" className="grid grid-cols-2 gap-2 sm:grid-cols-4">{steps.map((one) => <button key={one.key} type="button" aria-pressed={show === one.key} onClick={() => go({ show: one.key })} className={chip(show === one.key)}>{one.label}{one.total > 0 && ` ${formatNumber(one.total)}`}</button>)}</div>
                    <select aria-label="Kind" value={kind ?? ''} onChange={(event) => go({ kind: event.target.value || null })} className="mt-2 min-h-11 w-full rounded-control border border-line-strong bg-surface px-3 font-medium sm:w-60"><option value="">Every kind</option>{Object.entries(kinds).map(([key, label]) => <option key={key} value={key}>{label}</option>)}</select>
                    {ideas.length === 0 ? <Empty title="Nothing here">When someone tells us something, it comes here first.</Empty> : <ul className="mt-2">{ideas.map((one) => { const Icon = kindIcon[one.kind] ?? Lightbulb; return <li key={one.id} className="flex items-stretch border-t border-line first:border-0">{canPick && <label className="grid w-11 shrink-0 cursor-pointer place-items-center"><input type="checkbox" className="size-5 accent-action" aria-label={`Choose ${one.title}`} checked={picked.includes(one.id)} onChange={() => setPicked((now) => now.includes(one.id) ? now.filter((id) => id !== one.id) : [...now, one.id])} /></label>}<Link href={`/admin/ideas/${one.id}`} className="flex min-h-18 min-w-0 flex-1 items-center gap-3 py-3 hover:bg-canvas"><ScoreMark score={one.score} level={one.level} /><span className="min-w-0 flex-1"><strong className="block font-semibold wrap-anywhere">{one.title}</strong><span className="block text-sm text-ink-soft"><Icon size={15} aria-hidden className={`mr-1.5 inline align-[-2px] ${one.kind === 'security' ? 'text-bad' : ''}`} />{one.who}{one.kind !== 'fault' && `, ${one.role}`}, {formatDateTime(one.at)}</span>{one.why && <span className="block text-sm text-ink-soft">{one.why}</span>}<span className="flex flex-wrap gap-1.5 empty:hidden [&>*]:mt-1.5">{one.back && <Badge tone="bad">Came back</Badge>}{one.until && show === 'checking' && <Badge tone="info">Until {formatDateTime(one.until)}</Badge>}{one.kind === 'security' && <Badge tone="bad">Private</Badge>}{one.people > 1 && <Badge tone="info">{`${one.people} people`}</Badge>}{one.maybeSame && <Badge tone="warn">Same?</Badge>}</span></span><ChevronRight size={20} aria-hidden className="shrink-0 text-ink-soft" /></Link></li>; })}</ul>}
                    {(older || newer) && <div className="mt-3 grid grid-cols-2 gap-2.5">{newer ? <ButtonLink href={newer} look="line">Back</ButtonLink> : <span />}{older && <ButtonLink href={older} look="line">Next</ButtonLink>}</div>}
                </Card>
                <div className="grid min-w-0 gap-4 lg:gap-5"><Card title="Each day" note="last 14 days"><ColumnChart title="Ideas each day" name="Ideas" labels={days.map((one) => formatDay(one.at))} values={days.map((one) => one.total)} /></Card><Card title="Where they are">{steps.some((one) => one.total > 0) ? <RankBars items={steps.filter((one) => one.total > 0).map((one) => ({ label: one.label, value: one.total }))} /> : <p className="text-ink-soft">Nothing yet.</p>}</Card>
                    <Card title="Work packs" note="for whoever fixes it">{packs.length === 0 ? <p className="text-ink-soft">None yet. Tick what should be in one, or press Work pack for the ten with the highest score.</p> : <ul>{packs.map((one) => <li key={one.id} className="flex items-center gap-3 border-t border-line py-3 first:border-0 first:pt-0"><span className="min-w-0 flex-1"><strong className="block font-semibold">Pack {one.id}, {one.total} {one.total === 1 ? 'item' : 'items'}</strong><span className="block text-sm text-ink-soft">{one.who}, {formatDateTime(one.at)}, {formatBytes(one.size)}{one.isPrivate && '. Private'}</span></span><a href={`/admin/ideas/pack/${one.id}`} download className="inline-flex min-h-11 w-28 items-center justify-center rounded-control border border-line-strong font-semibold hover:bg-canvas">Download</a></li>)}</ul>}</Card>
                    <Card title="Summary by email" note="who gets it"><ul>{readers.map((one) => <li key={one.id} className="flex items-center gap-3 border-t border-line py-2.5 first:border-0 first:pt-0"><span className="min-w-0 flex-1 font-medium">{one.name}</span><select aria-label={`How often ${one.name} gets the summary`} value={one.every} onChange={(event) => router.put('/admin/ideas/readers', { user: one.id, every: Number(event.target.value) }, { preserveScroll: true })} className="min-h-11 w-44 rounded-control border border-line-strong bg-surface px-3"><option value={0}>Never</option>{Object.entries(every).map(([days, label]) => <option key={days} value={days}>{label}</option>)}</select></li>)}</ul></Card>
                </div>
            </div>
        </>
    );
}

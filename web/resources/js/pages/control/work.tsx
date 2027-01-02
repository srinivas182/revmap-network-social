import { Head, Link, router } from '@inertiajs/react';
import { ChevronRight } from '@/ui/icons';
import { useState } from 'react';
import { formatDateTime, formatDay, formatNumber } from '@/lib/format';
import { Button } from '@/ui/button';
import { Badge, Card, Empty, PageTitle } from '@/ui/card';
import { ColumnChart, RankBars } from '@/ui/charts';
import { KpiGrid } from '@/ui/kpi';

type Item = { key: string; kind: string; title: string; detail: string; href: string; since: string; dueAt: string; isLate: boolean; ownerId: number | null; owner: string | null; mayOwn: Record<string, string> };
type Props = { show: string; kind: string; me: number; items: Item[]; kinds: { label: string; value: number }[]; numbers: { waiting: number; mine: number; late: number; done: number; good: number | null; wait: number | null }; days: { at: string; total: number }[] };
const howLong = (minutes: number | null) => (minutes === null ? 'None yet' : minutes < 60 ? `${minutes} min` : `${+(minutes / 60).toFixed(1)} h`);

export default function Work({ show, kind, me, items, kinds, numbers, days }: Props) {
    const [most, setMost] = useState(10);
    const [allKinds, setAllKinds] = useState(false);
    const go = (which: string, what: string) => router.get('/admin/work', { ...(which !== 'all' && { show: which }), ...(what && { kind: what }) }, { preserveState: true, preserveScroll: true });
    const pill = (on: boolean) => `flex min-h-11 items-center justify-center rounded-pill px-2.5 font-medium sm:px-4 whitespace-nowrap ${on ? 'bg-action text-white' : 'border border-line-strong bg-surface hover:bg-canvas'}`;
    return (
        <>
            <Head title="To decide" />
            <PageTitle title={numbers.late > 0 ? `${formatNumber(numbers.late)} ${numbers.late === 1 ? 'waits' : 'wait'} too long` : numbers.waiting > 0 ? `${formatNumber(numbers.waiting)} to decide` : 'Nothing to decide'}>Everything that waits for SRE. Each one has an owner and a time.</PageTitle>
            <KpiGrid items={[
                { label: 'Waiting', value: formatNumber(numbers.waiting), note: numbers.late > 0 ? `${numbers.late} late` : 'None is late', tone: numbers.late > 0 ? 'bad' : 'good' },
                { label: 'Yours', value: formatNumber(numbers.mine), note: numbers.mine > 0 ? 'Start with the first' : 'You are done', tone: 'plain' },
                { label: 'Usual wait', value: howLong(numbers.wait), note: 'Half are faster, 30 days', tone: 'plain' },
                { label: 'Decided in time', value: numbers.good === null ? 'None yet' : `${numbers.good}%`, note: `Of ${formatNumber(numbers.done)}, 30 days`, tone: numbers.good === null ? 'plain' : numbers.good >= 90 ? 'good' : 'warn' },
            ]} />
            <div className="grid gap-4 lg:grid-cols-[1.9fr_1fr] lg:items-start lg:gap-5">
                <div className="min-w-0">
                    <div className="mb-3 grid grid-cols-3 gap-2" role="group" aria-label="Which ones">{([['all', 'All', numbers.waiting], ['mine', 'Mine', numbers.mine], ['late', 'Late', numbers.late]] as const).map(([key, label, total]) => <button key={key} type="button" aria-pressed={show === key} onClick={() => go(key, kind)} className={pill(show === key)}>{label} ({total})</button>)}</div>
                    {kinds.length > 1 && <div className="mb-3 flex flex-wrap gap-2" role="group" aria-label="Kind"><button type="button" aria-pressed={kind === ''} onClick={() => go(show, '')} className={pill(kind === '')}>All kinds</button>{kinds.filter((one, at) => allKinds || at < 5 || one.label === kind).map((one) => <button key={one.label} type="button" aria-pressed={kind === one.label} onClick={() => go(show, kind === one.label ? '' : one.label)} className={pill(kind === one.label)}>{one.label} ({one.value})</button>)}{kinds.length > 5 && <button type="button" aria-expanded={allKinds} onClick={() => setAllKinds(!allKinds)} className="min-h-11 px-2 font-semibold text-action-dark underline">{allKinds ? 'Fewer' : `${kinds.length - 5} more`}</button>}</div>}
                    {show === 'mine' && items.some((one) => one.isLate) && <p className="mb-3 text-ink-soft">These are yours. The late ones stand first.</p>}
                    <Card>{items.length === 0 ? <Empty title="Nothing here">New things come here by themselves.</Empty> : <ul>{items.slice(0, most).map((one) => (
                        <li key={one.key} className="grid gap-x-4 gap-y-2.5 border-t border-line py-3.5 first:border-0 first:pt-0 last:pb-0 md:grid-cols-[1fr_13rem] md:items-center">
                            <Link href={one.href} className="flex min-w-0 items-center gap-3 hover:text-action-dark"><span className="min-w-0 flex-1"><span className="flex flex-wrap items-center gap-2"><Badge tone="info">{one.kind}</Badge>{one.isLate && <Badge tone="bad">Late</Badge>}</span><strong className="mt-1.5 block font-semibold wrap-anywhere">{one.title}</strong><span className="line-clamp-2 text-ink-soft">{one.detail}</span><span className="block text-sm text-ink-soft">Came {formatDateTime(one.since)}, decide before {formatDateTime(one.dueAt)}</span></span><ChevronRight size={22} aria-hidden className="shrink-0 text-ink-soft" /></Link>
                            <select aria-label={`Who decides ${one.title}`} value={one.ownerId ?? ''} onChange={(event) => router.put(`/admin/work/${one.key}`, { owner: event.target.value }, { preserveScroll: true })} className="min-h-11 w-full rounded-control border border-line-strong bg-surface px-3">{one.ownerId === null && <option value="">Nobody can yet</option>}{Object.entries(one.mayOwn).map(([id, name]) => <option key={id} value={id}>{Number(id) === me ? `${name} (you)` : name}</option>)}</select>
                        </li>
                    ))}</ul>}{items.length > most && <Button look="line" className="mt-3.5 w-full" onClick={() => setMost(items.length)}>Show {items.length - most} more</Button>}</Card>
                </div>
                <div className="grid min-w-0 gap-4 lg:gap-5">
                    <Card title="Waiting by kind">{kinds.length === 0 ? <p className="text-ink-soft">Nothing waits.</p> : <RankBars items={kinds} />}</Card>
                    <Card title="Decided by day" note="last 14 days"><ColumnChart title="Decided by day" name="Decided" labels={days.map((one) => formatDay(one.at))} values={days.map((one) => one.total)} /></Card>
                </div>
            </div>
        </>
    );
}

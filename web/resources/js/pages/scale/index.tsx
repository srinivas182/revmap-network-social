import { Head } from '@inertiajs/react';
import { formatDateTime, formatNumber } from '@/lib/format';
import { Badge, Card, Empty, Notice, PageTitle } from '@/ui/card';
import { DataTable } from '@/ui/data-table';
import { KpiGrid } from '@/ui/kpi';

type Result = { name: string; first: number; usual: number; target: number; unit: string; note: string; ok: boolean };
type Last = { place: string; homes: number | null; people: number | null; ok: boolean; at: string; results: Result[] };
type Kind = { key: string; label: string; last: Last | null; isOld: boolean };
type Past = { id: number; label: string; place: string; homes: number | null; people: number | null; ok: boolean; at: string; slow: number };

const amount = (value: number, unit: string) => `${formatNumber(value)}${unit === '%' ? '%' : unit ? ` ${unit}` : ''}`;
/** How each kind of test names its two numbers. */
const heads: Record<string, [string, string]> = { speed: ['First time', 'Usual'], visitors: ['Middle', '95 of 100 under'], restore: ['', 'Result'], standby: ['', 'Result'] };

export default function Trials({ kinds, history }: { kinds: Kind[]; history: Past[] }) {
    const done = kinds.filter((one) => one.last);
    const bad = done.filter((one) => one.last && !one.last.ok);
    return (
        <>
            <Head title="Speed and drills" />
            <PageTitle title={done.length === 0 ? 'Nothing tested yet' : bad.length ? `${bad.length} of ${kinds.length} tests missed a target` : done.length < kinds.length ? 'Good so far, some tests are missing' : 'Every target was met'}>Only tests that were really done show here, with the place where they ran. A test computer is not the real server, so do them again there before launch.</PageTitle>
            <KpiGrid items={kinds.map((one) => ({ label: one.label, value: one.last === null ? 'Not done' : one.last.ok ? 'Passed' : 'Missed', note: one.last === null ? 'Do it before launch' : one.isOld ? 'Older than 90 days. Do it again' : formatDateTime(one.last.at), tone: one.last === null || one.isOld ? 'warn' as const : one.last.ok ? 'good' as const : 'bad' as const }))} />
            <div className="grid gap-4 lg:gap-5">
                {kinds.map(({ key, label, last }) => last && (
                    <Card key={key} title={label} note={last.place}>
                        <p className="mb-3 text-ink-soft">{[last.homes && `${formatNumber(last.homes)} invented homes`, last.people && `${formatNumber(last.people)} people at once`, formatDateTime(last.at)].filter(Boolean).join(', ')}</p>
                        <DataTable
                            caption={label} rows={last.results} rowKey={(one) => one.name} empty={null}
                            columns={[
                                { key: 'name', label: 'What', cell: (one) => <>{one.name}{one.note && <span className="block text-sm text-ink-soft">{one.note}</span>}</> },
                                ...(heads[key]?.[0] ? [{ key: 'first', label: heads[key][0], right: true, cell: (one: Result) => amount(one.first, one.unit) }] : []),
                                { key: 'usual', label: heads[key]?.[1] ?? 'Result', right: true, cell: (one) => <strong>{amount(one.usual, one.unit)}</strong> },
                                { key: 'bar', label: 'Of the target', cell: (one) => { const part = one.target ? Math.round((one.usual * 100) / one.target) : one.usual ? 200 : 0; return <span className="mt-1.5 block h-2.5 w-full min-w-24 rounded-pill bg-canvas" role="img" aria-label={`${part}% of the target`}><span className={`block h-2.5 rounded-pill ${one.ok ? 'bg-chart-3' : 'bg-bad'}`} style={{ width: `${Math.min(100, Math.max(2, part))}%` }} /></span>; } },
                                { key: 'target', label: 'Target', right: true, cell: (one) => amount(one.target, one.unit) },
                                { key: 'ok', label: '', cell: (one) => <Badge tone={one.ok ? 'good' : 'bad'}>{one.ok ? 'Good' : 'Too slow'}</Badge> },
                            ]}
                        />
                    </Card>
                ))}
                {done.length < kinds.length && <Notice tone="warn">Not done yet: {kinds.filter((one) => !one.last).map((one) => one.label.toLowerCase()).join(', ')}. The guide "recovery" in the docs folder has the steps.</Notice>}
                <Card title="All tests">
                    <DataTable
                        caption="All tests" rows={history} rowKey={(one) => one.id} empty={<Empty title="No tests yet">Results come here with platform:trial-save.</Empty>}
                        columns={[
                            { key: 'at', label: 'When', cell: (one) => formatDateTime(one.at) }, { key: 'label', label: 'Test', cell: (one) => one.label }, { key: 'place', label: 'Where', cell: (one) => one.place },
                            { key: 'size', label: 'Size', cell: (one) => [one.homes && `${formatNumber(one.homes)} homes`, one.people && `${formatNumber(one.people)} people`].filter(Boolean).join(', ') || null },
                            { key: 'ok', label: 'Result', cell: (one) => one.ok ? <Badge tone="good">Passed</Badge> : <Badge tone="bad">{one.slow} missed</Badge> },
                        ]}
                    />
                </Card>
            </div>
        </>
    );
}

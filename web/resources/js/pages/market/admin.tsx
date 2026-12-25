import { Head, router, useForm } from '@inertiajs/react';
import { Trash2 } from 'lucide-react';
import { useState } from 'react';
import { formatDate, formatDateTime, formatDay, formatNumber } from '@/lib/format';
import { Button, ButtonLink } from '@/ui/button';
import { Badge, Card, Empty, Notice, PageTitle } from '@/ui/card';
import { ColumnChart, LineChart, RankBars } from '@/ui/charts';
import { DataTable } from '@/ui/data-table';
import { Dialog } from '@/ui/dialog';
import { SelectField, TextField } from '@/ui/field';
import { FileField } from '@/ui/file-field';
import { KpiGrid } from '@/ui/kpi';
import { dollars, type Test } from './parts';

type Source = { value: string; label: string; what: 'sales' | 'middles'; kind: string | null; state: string | null; publisher: string | null; licence: string | null; link: string | null; help: string };
type File_ = { id: number; name: string; publisher: string; state: string; what: string; kind: string | null; status: 'reading' | 'ready' | 'failed'; problem: string | null; rows: number; skipped: number; until: string | null; at: string };
type Doubt = { id: number; words: string; at: string; address: string; price: number; soldOn: string; from: string; listing: number | null };
type Props = { sources: Source[]; kinds: Record<string, string>; files: File_[]; numbers: { sales: number; own: number; suburbs: number; middles: number }; states: Record<string, number>; tests: Test[]; history: { day: string; state: string; close: number | null }[]; doubts: Doubt[] };

export default function AdminMarket({ sources, kinds, files, numbers, states, tests, history, doubts }: Props) {
    const [drop, setDrop] = useState<File_ | null>(null);
    const [busy, setBusy] = useState(false);
    const days = [...new Set(history.map((one) => one.day))];
    const shown = tests.slice(0, 4).map((one) => one.state);
    return (
        <>
            <Head title="Sales data" />
            <PageTitle title="Sales data" actions={<><ButtonLink href="/price-range/how" look="line">Public test page</ButtonLink><Button busy={busy} onClick={() => router.post('/admin/market/test', {}, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) })}>Test now</Button></>}>Official files for suburb pages and price ranges. Every figure shows its source.</PageTitle>
            <KpiGrid items={[{ label: 'Sales we know', value: formatNumber(numbers.sales), note: `${formatNumber(numbers.own)} from our agents`, tone: numbers.sales > 0 ? 'good' : 'warn' }, { label: 'Suburbs with sales', value: formatNumber(numbers.suburbs), note: 'For ranges', tone: 'plain' }, { label: 'Suburbs with prices', value: formatNumber(numbers.middles), note: 'For suburb pages', tone: 'plain' }, { label: 'States that show ranges', value: formatNumber(tests.filter((one) => one.open).length), note: tests.length === 0 ? 'No test yet' : `Of ${tests.length} tested`, tone: tests.some((one) => one.open) ? 'good' : 'plain' }]} />
            <div className="grid gap-4 lg:grid-cols-[1.6fr_1fr] lg:items-start lg:gap-5">
                <div className="grid min-w-0 gap-4 lg:gap-5">
                    {doubts.length > 0 && <Card title="Is this sale right?" note={`${doubts.length} waiting`}><ul>{doubts.map((one) => <li key={one.id} className="border-t border-line py-3.5 first:border-0 first:pt-0"><p className="font-semibold">{one.address}, {dollars(one.price)}</p><p className="text-ink-soft">Sold {formatDate(one.soldOn)}. From {one.from}.</p><p className="my-2 rounded-control bg-canvas px-3.5 py-2.5">{one.words}</p><div className="grid grid-cols-2 gap-2.5 sm:max-w-sm"><Button look="line" onClick={() => router.post(`/admin/market/doubts/${one.id}`, { do: 'right' }, { preserveScroll: true })}>It is right</Button><Button look="line" onClick={() => router.post(`/admin/market/doubts/${one.id}`, { do: 'wrong' }, { preserveScroll: true })}>Do not use it</Button></div></li>)}</ul></Card>}
                    <Card title="How close are our ranges?" note="of 100 homes, within 15%">{tests.length === 0 ? <Empty title="No test yet">Add sales, then press Test now.</Empty> : <>{days.length > 1 ? <LineChart title="Homes within 15% by test" labels={days.map(formatDay)} series={shown.map((state) => ({ name: state, values: days.map((day) => history.find((one) => one.day === day && one.state === state)?.close ?? null) }))} /> : <RankBars items={tests.map((one) => ({ label: one.state, value: one.close }))} />}<div className="mt-4"><DataTable caption="The last test" rows={tests} rowKey={(one) => one.state} empty={null} columns={[{ key: 'state', label: 'State', cell: (one) => one.state }, { key: 'close', label: 'Within 15%', right: true, cell: (one) => `${one.close} of 100` }, { key: 'in', label: 'In the range', right: true, cell: (one) => `${one.inside} of 100` }, { key: 'off', label: 'Usually off by', right: true, cell: (one) => `${one.off}%` }, { key: 'tried', label: 'Tried', right: true, cell: (one) => formatNumber(one.tried) }, { key: 'open', label: 'Shown', cell: (one) => <Badge tone={one.open ? 'good' : 'warn'}>{one.open ? 'Yes' : 'Not yet'}</Badge> }]} /></div></>}</Card>
                    <Card title="Files"><DataTable caption="Files" rows={files} rowKey={(one) => one.id} empty={<Empty title="No file yet">Start with Victoria, then New South Wales. Both are free.</Empty>} columns={[{ key: 'name', label: 'File', cell: (one) => <span>{one.publisher}<span className="block text-sm font-normal text-ink-soft">{one.state}, {one.kind ? kinds[one.kind] : 'every sale'}, {formatDateTime(one.at)}</span>{one.problem && <span className="block text-sm font-normal text-bad">{one.problem}</span>}</span> }, { key: 'state', label: 'Read', cell: (one) => <Badge tone={one.status === 'ready' ? 'good' : one.status === 'failed' ? 'bad' : 'info'}>{one.status === 'ready' ? 'Ready' : one.status === 'failed' ? 'Did not work' : 'Reading'}</Badge> }, { key: 'rows', label: 'Used', right: true, cell: (one) => formatNumber(one.rows) }, { key: 'skip', label: 'Left out', right: true, cell: (one) => formatNumber(one.skipped) }, { key: 'until', label: 'Until', cell: (one) => (one.until ? formatDate(one.until) : null) }, { key: 'do', label: 'Take away', cell: (one) => <Button look="line" className="px-3.5" aria-label={`Take away ${one.name}`} onClick={() => setDrop(one)}><Trash2 size={17} aria-hidden /></Button> }]} /></Card>
                </div>
                <div className="grid min-w-0 gap-4 lg:gap-5"><AddFile sources={sources} kinds={kinds} /><Card title="Sales by state">{Object.keys(states).length === 0 ? <p className="text-ink-soft">Nothing yet.</p> : <ColumnChart title="Sales in each state" name="Sales" labels={Object.keys(states)} values={Object.values(states)} />}</Card></div>
            </div>
            <Dialog title="Take this file away?" open={drop !== null} onClose={() => setDrop(null)}>{drop && <div className="grid gap-4"><p>{formatNumber(drop.rows)} figures from {drop.name} go with it. Suburb pages and ranges use what is left.</p><div className="grid grid-cols-2 gap-2.5"><Button look="line" onClick={() => setDrop(null)}>Keep it</Button><Button look="danger" onClick={() => router.delete(`/admin/market/${drop.id}`, { preserveScroll: true, onSuccess: () => setDrop(null) })}>Take it away</Button></div></div>}</Dialog>
        </>
    );
}

function AddFile({ sources, kinds }: { sources: Source[]; kinds: Record<string, string> }) {
    const form = useForm<{ source: string; file: File | null; state: string; kind: string; publisher: string; licence: string; link: string }>({ source: sources[0]?.value ?? '', file: null, state: 'QLD', kind: 'house', publisher: '', licence: '', link: '' });
    const now = sources.find((one) => one.value === form.data.source);
    const text = (key: 'publisher' | 'licence' | 'link') => ({ value: form.data[key], onChange: (event: { target: { value: string } }) => form.setData(key, event.target.value), error: form.errors[key] });
    if (!now) return null;
    return (
        <Card title="Add a file"><form className="grid gap-4" onSubmit={(event) => { event.preventDefault(); form.post('/admin/market', { forceFormData: true, preserveScroll: true, onSuccess: () => form.setData('file', null) }); }}>
            <SelectField label="Which one" options={sources.map(({ value, label }) => ({ value, label }))} value={form.data.source} onChange={(event) => form.setData((old) => ({ ...old, source: event.target.value, file: null }))} />
            {now.publisher ? <div className="rounded-control bg-canvas px-4 py-3"><p className="font-medium">{now.publisher}</p><p className="text-ink-soft">{now.licence}</p><a href={now.link ?? ''} target="_blank" rel="noopener" className="inline-flex min-h-11 items-center font-medium text-action-dark underline">Open their page</a></div>
                : <><Notice>Only use a list that you may show to everyone.</Notice><SelectField label="State" options={['VIC', 'NSW', 'QLD', 'SA', 'WA', 'TAS', 'ACT', 'NT'].map((one) => ({ value: one, label: one }))} value={form.data.state} onChange={(event) => form.setData('state', event.target.value)} error={form.errors.state} />{now.what === 'middles' && <SelectField label="What it holds" options={Object.entries(kinds).map(([value, label]) => ({ value, label }))} value={form.data.kind} onChange={(event) => form.setData('kind', event.target.value)} error={form.errors.kind} />}<TextField label="Who published it" required {...text('publisher')} /><TextField label="Licence" required placeholder="For example, our contract with them" {...text('licence')} /><TextField label="Page it came from" type="url" required placeholder="https://" {...text('link')} /></>}
            <FileField label="The file" help={now.what === 'sales' ? '.zip, .DAT or .csv, up to 200 MB' : 'Ends in .csv, up to 200 MB'} accept={now.what === 'sales' ? '.zip,.dat,.csv' : '.csv,text/csv'} file={form.data.file} onChange={(file) => form.setData('file', file)} error={form.errors.file} />
            <p className="text-sm text-ink-soft">{now.help}</p><Button type="submit" disabled={!form.data.file} busy={form.processing}>Add it</Button>
        </form></Card>
    );
}

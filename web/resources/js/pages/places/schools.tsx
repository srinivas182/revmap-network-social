import { Head, useForm } from '@inertiajs/react';
import { formatDay, formatNumber } from '@/lib/format';
import { Button } from '@/ui/button';
import { Card, Empty, PageTitle } from '@/ui/card';
import { ColumnChart } from '@/ui/charts';
import { FileField } from '@/ui/file-field';
import { KpiGrid } from '@/ui/kpi';

type Props = { total: number; loadedAt: string | null; states: Record<string, number>; government: number; zones: number; zoneYear: number | null; matched: number };

export default function Schools({ total, loadedAt, states, government, zones, zoneYear, matched }: Props) {
    const form = useForm<{ file: File | null }>({ file: null });
    return (
        <>
            <Head title="Schools" />
            <PageTitle title="Schools">Shown on every home, with a page for each school.</PageTitle>
            <KpiGrid items={[
                { label: 'Schools', value: formatNumber(total), note: loadedAt ? `Loaded ${formatDay(loadedAt)}` : 'Not loaded yet', tone: total ? 'good' : 'warn' },
                { label: 'Government', value: formatNumber(government), note: total ? `${Math.round((government * 100) / total)} of 100` : 'None yet', tone: 'plain' },
                { label: 'Schools with a zone file', value: formatNumber(zones), note: zoneYear ? `For ${zoneYear}` : 'Set it under Integrations', tone: zones ? 'good' : 'warn', href: '/admin/integrations/school-zones' },
                { label: 'Pages that use the zone', value: formatNumber(matched), note: 'The others show homes within 2 km', tone: 'plain' },
            ]} />
            <div className="grid gap-4 lg:grid-cols-[1.4fr_1fr] lg:items-start lg:gap-5">
                <Card title="By state">{total === 0 ? <Empty title="No schools yet">Add the list, and it shows here.</Empty> : <ColumnChart title="Schools in each state" name="Schools" labels={Object.keys(states)} values={Object.values(states)} />}</Card>
                <Card title="Add the new list" note="once a year">
                    <ol className="mb-4 list-decimal space-y-1.5 pl-5"><li>Open the ACARA website and find Data Access Program.</li><li>Download the newest School Location file.</li><li>Save the sheet with the schools as CSV.</li></ol>
                    <form className="space-y-4" onSubmit={(event) => { event.preventDefault(); form.post('/admin/schools', { forceFormData: true, preserveScroll: true, onSuccess: () => form.reset() }); }}><FileField label="School list" help="Ends in .csv, up to 20 MB" accept=".csv,text/csv" file={form.data.file} onChange={(file) => form.setData('file', file)} error={form.errors.file} /><Button type="submit" className="w-full" disabled={!form.data.file} busy={form.processing} busyText="Reading the list">Use this list</Button></form>
                    <p className="mt-3 text-sm text-ink-soft">The new list takes the place of the old one. A file that is cut off is refused.</p>
                </Card>
            </div>
        </>
    );
}

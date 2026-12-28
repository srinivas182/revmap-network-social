import { Head, useForm, usePoll } from '@inertiajs/react';
import { useState } from 'react';
import { formatDay, formatNumber } from '@/lib/format';
import { Button } from '@/ui/button';
import { Badge, Card, Empty, Notice, PageTitle } from '@/ui/card';
import { ColumnChart } from '@/ui/charts';
import { TextField } from '@/ui/field';
import { FileField } from '@/ui/file-field';
import { ExternalLink, GraduationCap, List, MapPinned, House } from '@/ui/icons';
import { KpiGrid } from '@/ui/kpi';

type Props = { total: number; loadedAt: string | null; states: Record<string, number>; government: number; zones: number; zoneYear: number | null; matched: number; file: { on: boolean; note: string | null; values: { address?: string; year?: string } } };

/** Two files make one answer: which schools belong to this home. */
export default function Schools({ total, loadedAt, states, government, zones, zoneYear, matched, file }: Props) {
    const loading = file.note?.startsWith('Loading') ?? false;
    usePoll(loading ? 5000 : 60000);
    return (
        <>
            <Head title="Schools and zones" />
            <PageTitle title="Schools and zones">Families search by school. Two files make that work, and both are here.</PageTitle>
            <KpiGrid items={[
                { label: 'Schools', value: formatNumber(total), note: loadedAt ? `Loaded ${formatDay(loadedAt)}` : 'Add the list below', tone: total ? 'good' : 'warn' },
                { label: 'Government schools', value: formatNumber(government), note: total ? `${Math.round((government * 100) / total)}% of all` : 'None yet', tone: 'plain' },
                { label: 'Schools with a zone', value: formatNumber(zones), note: zoneYear ? `Victoria, ${zoneYear}` : 'Load the zones below', tone: zones ? 'good' : 'warn' },
                { label: 'Zones on a school page', value: formatNumber(matched), note: 'The others show homes within 2 km', tone: 'plain' },
            ]} />
            <Card title="What is the difference?" className="mb-4 lg:mb-5">
                <div className="grid gap-3 md:grid-cols-3">
                    <Point icon={List} title="1. The list" colour="bg-[#e6f0ff] text-[#0b5fe0]">The name, type and place of every school in Australia. It gives each school a page, and shows how far it is from a home.</Point>
                    <Point icon={MapPinned} title="2. The zones" colour="bg-[#e3f5ec] text-[#12805c]">Lines on a map. A child inside the line has a place at that government school. Only Victoria is loaded so far.</Point>
                    <Point icon={House} title="Together" colour="bg-[#fff3dc] text-[#a86400]">A home says “in the zone of Bay Primary School”. With the list only, it says “Bay Primary School, 1.2 km”.</Point>
                </div>
            </Card>
            <div className="grid gap-4 lg:grid-cols-2 lg:items-stretch lg:gap-5">
                <ListCard total={total} loadedAt={loadedAt} />
                <ZoneCard file={file} zones={zones} year={zoneYear} loading={loading} />
            </div>
            <div className="mt-4 lg:mt-5"><Card title="Schools in each state">{total === 0 ? <Empty title="No schools yet" icon={GraduationCap}>Add the list, and it shows here.</Empty> : <ColumnChart title="Schools in each state" name="Schools" labels={Object.keys(states)} values={Object.values(states)} />}</Card></div>
        </>
    );
}

const Point = ({ icon: Icon, title, colour, children }: { icon: typeof List; title: string; colour: string; children: string }) => <div className="flex gap-3.5 rounded-2xl bg-canvas p-4"><span aria-hidden className={`grid size-11 shrink-0 place-items-center rounded-xl ${colour}`}><Icon size={22} /></span><p className="min-w-0 text-ink-soft"><strong className="block font-semibold text-ink">{title}</strong>{children}</p></div>;
const Out = ({ href, children }: { href: string; children: string }) => <a href={href} target="_blank" rel="noreferrer" className="inline-flex min-h-11 items-center gap-2 font-medium text-action-dark hover:underline">{children}<ExternalLink size={16} aria-hidden /></a>;

function ListCard({ total, loadedAt }: { total: number; loadedAt: string | null }) {
    const form = useForm<{ file: File | null }>({ file: null });
    return (
        <Card className="flex flex-col">
            <div className="mb-3 flex items-center justify-between gap-3"><h2 className="text-lg font-bold">1. The list of schools</h2><Badge tone={total ? 'good' : 'warn'}>{total ? `${formatNumber(total)} schools` : 'To do'}</Badge></div>
            <p className="text-ink-soft">{loadedAt ? `Loaded ${formatDay(loadedAt)}. Add a new one once a year.` : 'You have this file already if you gave us your school table.'}</p>
            <ol className="mt-3 list-decimal space-y-1.5 pl-5"><li>Open the page of ACARA and take the newest School Location file.</li><li>Save the sheet with the schools as CSV.</li><li>Choose it here.</li></ol>
            <Out href="https://acara.edu.au/contact-us/acara-data-access">Open ACARA</Out>
            <form className="mt-auto space-y-3 pt-2" onSubmit={(event) => { event.preventDefault(); form.post('/admin/schools', { forceFormData: true, preserveScroll: true, onSuccess: () => form.reset() }); }}><FileField label="School list" help="Ends in .csv, up to 20 MB" accept=".csv,text/csv" file={form.data.file} onChange={(file) => form.setData('file', file)} error={form.errors.file} /><Button type="submit" className="w-full" disabled={!form.data.file} busy={form.processing} busyText="Reading the list">Use this list</Button><p className="text-sm text-ink-soft">The new list takes the place of the old one. A file that is cut off is refused.</p></form>
        </Card>
    );
}

function ZoneCard({ file, zones, year, loading }: { file: Props['file']; zones: number; year: number | null; loading: boolean }) {
    const form = useForm({ address: file.values.address ?? '', year: file.values.year ?? '' });
    const [other, setOther] = useState(false);
    const failed = file.note?.startsWith('It did not load') ?? false;
    return (
        <Card className="flex flex-col">
            <div className="mb-3 flex items-center justify-between gap-3"><h2 className="text-lg font-bold">2. The school zones</h2><Badge tone={loading ? 'info' : failed ? 'bad' : zones ? 'good' : 'warn'}>{loading ? 'Loading' : failed ? 'Look' : zones ? `${formatNumber(zones)} zones` : 'To do'}</Badge></div>
            <p className="text-ink-soft">{zones ? `Victoria, for ${year}. Load the new year when the state publishes it.` : 'Nothing to download or upload. The website fetches the official file of Victoria by itself.'}</p>
            {!file.note && <ol className="mt-3 list-decimal space-y-1.5 pl-5"><li>Press the button.</li><li>We check it, and read every zone. This takes some minutes.</li><li>Homes in Victoria then name their schools.</li></ol>}
            {file.note && <div className="mt-3"><Notice tone={failed ? 'bad' : loading ? 'info' : 'good'}>{file.note}</Notice></div>}
            <form className="mt-auto space-y-3 pt-4" onSubmit={(event) => { event.preventDefault(); form.post('/admin/schools/zones', { preserveScroll: true }); }}>
                {(other || form.errors.address || form.errors.year) && <><TextField required label="Address of the zip file" help="From the data site of Victoria" value={form.data.address} onChange={(event) => form.setData('address', event.target.value)} error={form.errors.address} spellCheck={false} /><TextField required label="School year" inputMode="numeric" maxLength={4} value={form.data.year} onChange={(event) => form.setData('year', event.target.value)} error={form.errors.year} /><Out href="https://discover.data.vic.gov.au/dataset/?q=school+zones">Open the data site</Out></>}
                <Button type="submit" className="w-full" busy={form.processing || loading} busyText={loading ? 'Loading' : 'Checking the file'}>{zones ? 'Load again' : 'Load the zones'} for {form.data.year}</Button>
                <button type="button" onClick={() => setOther(!other)} className="min-h-11 w-full text-center font-medium text-action-dark hover:underline">{other ? 'Use the usual file' : 'Another year or file'}</button>
            </form>
        </Card>
    );
}

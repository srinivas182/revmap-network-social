import { Head, Link, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { formatDateTime } from '@/lib/format';
import { Button } from '@/ui/button';
import { Badge, Card, Empty, PageTitle } from '@/ui/card';
import { DataTable } from '@/ui/data-table';
import { Dialog } from '@/ui/dialog';
import { KpiGrid } from '@/ui/kpi';
import { SelectField } from '@/ui/field';
import { TextArea } from '@/ui/text-area';
import { TextButton } from '@/ui/text-button';
import { statusWords, type Status, type Terms } from './parts';

type Row = { id: number; name: string; place: string; host: string; status: Status; newLink: boolean; photo: string | null; at: string };
type Report = { id: number; why: string; words: string | null; review: { stars: number; words: string | null } | null; stay: string; stayId: number; at: string };
type Props = { reports: Report[]; whyOff: Record<string, string>; numbers: { waiting: number; live: number; drafts: number; links: number; hosts: number }; stays: Row[]; terms: Record<'owner' | 'guest', Terms> };

/** For SRE: what waits for a look, what is on the site, and the words people agree to. */
export default function AdminStays({ numbers, stays, reports, whyOff, terms }: Props) {
    const [reader, setReader] = useState<'owner' | 'guest' | null>(null);
    return (
        <>
            <Head title="Stays" />
            <PageTitle title="Stays" actions={<><Button look="line" onClick={() => setReader('owner')}>Terms for owners</Button><Button look="line" onClick={() => setReader('guest')}>Terms for guests</Button></>}>Holiday homes. SRE advertises them, and guests book with the owner.</PageTitle>
            <KpiGrid items={[{ label: 'To look at', value: String(numbers.waiting + numbers.links), note: numbers.links > 0 ? `${numbers.links} with a new link` : 'New homes', tone: numbers.waiting + numbers.links > 0 ? 'warn' : 'good' }, { label: 'On the site', value: String(numbers.live), note: 'Guests can find them', tone: 'good' }, { label: 'Drafts', value: String(numbers.drafts), note: 'Owners still write', tone: 'plain' }, { label: 'Owners', value: String(numbers.hosts), note: 'With one stay or more', tone: 'plain' }]} />
            {reports.length > 0 && <div className="mb-5"><Card title="Reports" note={`${reports.length}`}><ul className="divide-y divide-line">{reports.map((one) => <ReportRow key={one.id} one={one} whyOff={whyOff} />)}</ul></Card></div>}
            <Card title="Homes"><DataTable caption="Stays" rows={stays} rowKey={(one) => one.id} empty={<Empty title="No stays yet">They come here when an owner sends one.</Empty>} columns={[
                { key: 'name', label: 'Stay', cell: (one) => <Link href={`/admin/stays/${one.id}`} className="inline-flex min-h-11 items-center gap-3 font-semibold text-action-dark hover:underline">{one.photo && <img src={one.photo} alt="" loading="lazy" className="h-11 w-16 rounded-lg object-cover" />}{one.name}</Link> },
                { key: 'place', label: 'Where', cell: (one) => one.place }, { key: 'host', label: 'Owner', cell: (one) => one.host }, { key: 'at', label: 'Sent', cell: (one) => formatDateTime(one.at) },
                { key: 'status', label: 'Status', cell: (one) => <Badge tone={one.status === 'waiting' || one.newLink ? 'warn' : statusWords[one.status][1]}>{one.newLink ? 'New link' : one.status === 'waiting' ? 'To look at' : statusWords[one.status][0]}</Badge> },
            ]} /></Card>
            <Dialog wide title={reader === 'guest' ? 'Terms for guests' : 'Terms for owners'} open={reader !== null} onClose={() => setReader(null)}>{reader && <Edit key={reader} reader={reader} terms={terms[reader]} done={() => setReader(null)} />}</Dialog>
        </>
    );
}

/** Somebody says that something is wrong. The stay stays, or goes off the site. */
function ReportRow({ one, whyOff }: { one: Report; whyOff: Record<string, string> }) {
    const [off, setOff] = useState(false);
    const form = useForm<{ off: boolean; reason: string }>({ off: false, reason: '' });
    const send = (isOff: boolean) => { form.transform((data) => ({ ...data, off: isOff })); form.post(`/admin/stays/reports/${one.id}`, { preserveScroll: true, onSuccess: () => setOff(false) }); };
    return (
        <li className="flex flex-wrap items-center gap-3 py-3"><p className="min-w-0 flex-1 basis-64"><Link href={`/admin/stays/${one.stayId}`} className="font-semibold text-action-dark hover:underline">{one.stay}</Link><span className="block">{one.why}</span>{one.review && <span className="my-1 block rounded-xl bg-canvas p-2.5 wrap-anywhere">{one.review.stars} of 5: {one.review.words ?? 'no words'}</span>}{one.words && <span className="block wrap-anywhere text-ink-soft">{one.words}</span>}<span className="text-sm text-ink-soft">{formatDateTime(one.at)}</span></p>
            <div className="flex gap-2"><Button look="line" busy={form.processing} onClick={() => send(false)}>It is fine</Button><Button look="danger" onClick={() => setOff(true)}>Take it off</Button></div>
            <Dialog title="Take it off the site" open={off} onClose={() => setOff(false)}><div className="space-y-4">{one.review ? <><p>Only for one of these reasons. A bad but honest review stays.</p><SelectField label="Why" value={form.data.reason} options={[{ value: '', label: 'Choose one' }, ...Object.entries(whyOff).map(([value, label]) => ({ value, label }))]} onChange={(event) => form.setData('reason', event.target.value)} error={form.errors.reason} /></> : <><p>Guests do not see {one.stay} any more. The owner can change it and send it again.</p><TextArea label="What the owner reads" rows={3} maxLength={300} value={form.data.reason} onChange={(event) => form.setData('reason', event.target.value)} error={form.errors.reason} /></>}<Button look="danger" className="w-full" busy={form.processing} onClick={() => send(true)}>Take it off</Button></div></Dialog>
        </li>
    );
}

function Edit({ reader, terms, done }: { reader: 'owner' | 'guest'; terms: Terms; done: () => void }) {
    const form = useForm({ reader, points: terms.points });
    const errors = form.errors as Record<string, string | undefined>;
    return (
        <form noValidate className="space-y-4" onSubmit={(event) => { event.preventDefault(); form.put('/admin/stays/terms', { preserveScroll: true, onSuccess: done }); }}>
            <p>Version {terms.version}. {reader === 'owner' ? 'An owner agrees before a home goes live. Who agreed before keeps the words of that day.' : 'Guests read them on the page of a stay.'} Let the lawyer read a change first.</p>
            {form.data.points.map((point, at) => <div key={at}><TextArea label={`Point ${at + 1}`} rows={2} maxLength={600} value={point} onChange={(event) => form.setData('points', form.data.points.map((one, index) => (index === at ? event.target.value : one)))} error={errors[`points.${at}`]} /><TextButton className="text-bad" onClick={() => form.setData('points', form.data.points.filter((_, index) => index !== at))}>Take it away</TextButton></div>)}
            {errors.points && <p role="alert" className="font-medium text-bad">{errors.points}</p>}
            <div className="flex flex-wrap gap-2.5"><Button look="line" onClick={() => form.setData('points', [...form.data.points, ''])}>Add a point</Button><Button type="submit" busy={form.processing}>Save as a new version</Button></div>
        </form>
    );
}

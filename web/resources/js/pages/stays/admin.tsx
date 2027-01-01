import { Head, Link, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { formatDateTime } from '@/lib/format';
import { Button } from '@/ui/button';
import { Badge, Card, Empty, PageTitle } from '@/ui/card';
import { DataTable } from '@/ui/data-table';
import { Dialog } from '@/ui/dialog';
import { KpiGrid } from '@/ui/kpi';
import { TextArea } from '@/ui/text-area';
import { TextButton } from '@/ui/text-button';
import { statusWords, type Status, type Terms } from './parts';

type Row = { id: number; name: string; place: string; host: string; status: Status; newLink: boolean; photo: string | null; at: string };
type Props = { numbers: { waiting: number; live: number; drafts: number; links: number; hosts: number }; stays: Row[]; terms: Record<'owner' | 'guest', Terms> };

/** For SRE: what waits for a look, what is on the site, and the words people agree to. */
export default function AdminStays({ numbers, stays, terms }: Props) {
    const [reader, setReader] = useState<'owner' | 'guest' | null>(null);
    return (
        <>
            <Head title="Stays" />
            <PageTitle title="Stays" actions={<><Button look="line" onClick={() => setReader('owner')}>Terms for owners</Button><Button look="line" onClick={() => setReader('guest')}>Terms for guests</Button></>}>Holiday homes. SRE advertises them, and guests book with the owner.</PageTitle>
            <KpiGrid items={[{ label: 'To look at', value: String(numbers.waiting + numbers.links), note: numbers.links > 0 ? `${numbers.links} with a new link` : 'New homes', tone: numbers.waiting + numbers.links > 0 ? 'warn' : 'good' }, { label: 'On the site', value: String(numbers.live), note: 'Guests can find them', tone: 'good' }, { label: 'Drafts', value: String(numbers.drafts), note: 'Owners still write', tone: 'plain' }, { label: 'Owners', value: String(numbers.hosts), note: 'With one stay or more', tone: 'plain' }]} />
            <Card title="Homes"><DataTable caption="Stays" rows={stays} rowKey={(one) => one.id} empty={<Empty title="No stays yet">They come here when an owner sends one.</Empty>} columns={[
                { key: 'name', label: 'Stay', cell: (one) => <Link href={`/admin/stays/${one.id}`} className="inline-flex min-h-11 items-center gap-3 font-semibold text-action-dark hover:underline">{one.photo && <img src={one.photo} alt="" loading="lazy" className="h-11 w-16 rounded-lg object-cover" />}{one.name}</Link> },
                { key: 'place', label: 'Where', cell: (one) => one.place }, { key: 'host', label: 'Owner', cell: (one) => one.host }, { key: 'at', label: 'Sent', cell: (one) => formatDateTime(one.at) },
                { key: 'status', label: 'Status', cell: (one) => <Badge tone={one.status === 'waiting' || one.newLink ? 'warn' : statusWords[one.status][1]}>{one.newLink ? 'New link' : one.status === 'waiting' ? 'To look at' : statusWords[one.status][0]}</Badge> },
            ]} /></Card>
            <Dialog wide title={reader === 'guest' ? 'Terms for guests' : 'Terms for owners'} open={reader !== null} onClose={() => setReader(null)}>{reader && <Edit key={reader} reader={reader} terms={terms[reader]} done={() => setReader(null)} />}</Dialog>
        </>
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

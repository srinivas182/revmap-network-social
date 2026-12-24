import { Head, useForm } from '@inertiajs/react';
import { UserPlus } from 'lucide-react';
import { useState } from 'react';
import { formatDateTime } from '@/lib/format';
import { Button } from '@/ui/button';
import { Badge, Card, PageTitle } from '@/ui/card';
import { DataTable } from '@/ui/data-table';
import { Dialog } from '@/ui/dialog';
import { TextField, Toggle } from '@/ui/field';
import { ReasonDialog } from '@/ui/reason-dialog';

type Person = { id: number; name: string; email: string; areas: string[] | null; seenAt: string | null; you: boolean };
type Area = { key: string; label: string };

export default function Staff({ people, areas, mayGive }: { people: Person[]; areas: Area[]; mayGive: string[] | null }) {
    const [open, setOpen] = useState<Person | 'new' | null>(null);
    const [leaving, setLeaving] = useState<Person | null>(null);
    return (
        <>
            <Head title="SRE team" />
            <PageTitle title="SRE team" actions={<Button onClick={() => setOpen('new')}><UserPlus size={19} aria-hidden />Add someone</Button>}>Who works in Admin, and which parts they may open. Nobody can change their own access.</PageTitle>
            <Card><DataTable caption="SRE team" rows={people} rowKey={(person) => person.id} empty="" columns={[
                { key: 'name', label: 'Name', cell: (person) => <>{person.name}<span className="block font-normal text-ink-soft">{person.email}</span></> },
                { key: 'areas', label: 'May open', cell: (person) => person.areas === null ? <Badge tone="info">Everything</Badge> : <span className="flex flex-wrap justify-end gap-1.5 md:justify-start">{areas.filter((area) => person.areas?.includes(area.key)).map((area) => <Badge key={area.key}>{area.label}</Badge>)}</span> },
                { key: 'seen', label: 'Last here', cell: (person) => person.seenAt ? formatDateTime(person.seenAt) : 'Not yet' },
                { key: 'do', label: 'Change', cell: (person) => person.you ? <Badge tone="good">You</Badge> : <span className="flex flex-wrap justify-end gap-2 md:justify-start"><Button look="line" className="px-3.5" onClick={() => setOpen(person)}>Access</Button><Button look="line" className="px-3.5" onClick={() => setLeaving(person)}>Remove</Button></span> },
            ]} /></Card>
            <Dialog title={open === 'new' ? 'Add someone' : `What ${open?.name ?? ''} may open`} open={open !== null} onClose={() => setOpen(null)}>{open && <Form key={open === 'new' ? 0 : open.id} person={open === 'new' ? null : open} areas={mayGive === null ? areas : areas.filter((area) => mayGive.includes(area.key))} full={mayGive === null} done={() => setOpen(null)} />}</Dialog>
            <ReasonDialog title={leaving ? `Remove ${leaving.name}` : null} text="They lose Admin at once and are signed out. Their member account stays." action={`/admin/team/${leaving?.id}`} method="delete" danger onClose={() => setLeaving(null)} />
        </>
    );
}

function Form({ person, areas, full, done }: { person: Person | null; areas: Area[]; full: boolean; done: () => void }) {
    const form = useForm<{ name: string; email: string; areas: string[] | null; reason: string }>({ name: '', email: '', areas: person ? person.areas : [], reason: '' });
    const chosen = form.data.areas;
    const options = { preserveScroll: true, onSuccess: done };
    return (
        <form className="space-y-4" onSubmit={(event) => { event.preventDefault(); if (person) form.put(`/admin/team/${person.id}`, options); else form.post('/admin/team', options); }}>
            {!person && <><TextField label="Full name" required value={form.data.name} onChange={(event) => form.setData('name', event.target.value)} error={form.errors.name} /><TextField label="Email" type="email" required value={form.data.email} onChange={(event) => form.setData('email', event.target.value)} error={form.errors.email} /></>}
            <ul>
                {full && <li className="flex items-center justify-between gap-3 py-1 font-semibold"><span>Everything</span><Toggle on={chosen === null} label="Everything" onChange={(on) => form.setData('areas', on ? null : [])} /></li>}
                {chosen !== null && areas.map((area) => <li key={area.key} className="flex items-center justify-between gap-3 border-t border-line py-1"><span>{area.label}</span><Toggle on={chosen.includes(area.key)} label={area.label} onChange={(on) => form.setData('areas', on ? [...chosen, area.key] : chosen.filter((key) => key !== area.key))} /></li>)}
            </ul>
            {form.errors.areas && <p role="alert" className="font-medium text-bad">Choose at least one part.</p>}
            <TextField label="Why?" help="Kept in the history." required value={form.data.reason} onChange={(event) => form.setData('reason', event.target.value)} error={form.errors.reason} />
            <Button type="submit" busy={form.processing} className="w-full">Save</Button>
        </form>
    );
}

import { Head, router, useForm } from '@inertiajs/react';
import { UserPlus } from 'lucide-react';
import { useState } from 'react';
import { formatDateTime } from '@/lib/format';
import { Button } from '@/ui/button';
import { Badge, Card, PageTitle } from '@/ui/card';
import { DataTable } from '@/ui/data-table';
import { Dialog } from '@/ui/dialog';
import { TextField, Toggle } from '@/ui/field';
import { KpiGrid } from '@/ui/kpi';
import { ReasonDialog } from '@/ui/reason-dialog';

type Person = { id: number; name: string; email: string; areas: string[] | null; seenAt: string | null; you: boolean };
type Area = { key: string; label: string };
type Kit = { key: string; name: string; words: string; rights: string[]; own: boolean };

export default function Staff({ strong, people, areas, mayGive, kits }: { strong: number; people: Person[]; areas: Area[]; mayGive: string[] | null; kits: Kit[] }) {
    const [now] = useState(() => Date.now());
    const away = people.filter((one) => one.seenAt === null || now - Date.parse(one.seenAt) > 30 * 86400000).length;
    const [open, setOpen] = useState<Person | 'new' | null>(null);
    const [leaving, setLeaving] = useState<Person | null>(null);
    return (
        <>
            <Head title="SRE team" />
            <PageTitle title="SRE team" actions={<Button onClick={() => setOpen('new')}><UserPlus size={19} aria-hidden />Add someone</Button>}>Who works in Admin, and which parts they may open. Nobody can change their own access.</PageTitle>
            <KpiGrid items={[{ label: 'People', value: String(people.length), note: 'Work in Admin', tone: 'plain' }, { label: 'May open everything', value: String(people.filter((one) => one.areas === null).length), note: 'Two or three is best', tone: people.filter((one) => one.areas === null).length > 3 ? 'warn' : 'good' }, { label: 'Safe sign-in', value: `${strong} of ${people.length}`, note: strong === people.length ? 'Everyone has it' : 'Face, key or app', tone: strong === people.length ? 'good' : 'warn' }, { label: 'Not here for 30 days', value: String(away), note: away > 0 ? 'Do they still need it?' : 'Everyone uses it', tone: away > 0 ? 'warn' : 'good' }]} />
            <Card><DataTable caption="SRE team" rows={people} rowKey={(person) => person.id} empty="" columns={[
                { key: 'name', label: 'Name', cell: (person) => <>{person.name}<span className="block font-normal text-ink-soft">{person.email}</span></> },
                { key: 'areas', label: 'May open', cell: (person) => person.areas === null ? <Badge tone="info">Everything</Badge> : <span className="flex flex-wrap justify-end gap-1.5 md:justify-start">{areas.filter((area) => person.areas?.includes(area.key)).map((area) => <Badge key={area.key}>{area.label}</Badge>)}</span> },
                { key: 'seen', label: 'Last here', cell: (person) => person.seenAt ? formatDateTime(person.seenAt) : 'Not yet' },
                { key: 'do', label: 'Change', cell: (person) => person.you ? <Badge tone="good">You</Badge> : <span className="flex flex-wrap justify-end gap-2 md:justify-start"><Button look="line" className="px-3.5" onClick={() => setOpen(person)}>Access</Button><Button look="line" className="px-3.5" onClick={() => setLeaving(person)}>Remove</Button></span> },
            ]} /></Card>
            <Dialog title={open === 'new' ? 'Add someone' : `What ${open?.name ?? ''} may open`} open={open !== null} onClose={() => setOpen(null)}>{open && <Form key={open === 'new' ? 0 : open.id} person={open === 'new' ? null : open} areas={mayGive === null ? areas : areas.filter((area) => mayGive.includes(area.key))} kits={kits.filter((one) => mayGive === null || one.rights.every((right) => mayGive.includes(right)))} full={mayGive === null} done={() => setOpen(null)} />}</Dialog>
            <ReasonDialog title={leaving ? `Remove ${leaving.name}` : null} text="They lose Admin at once and are signed out. Their member account stays." action={`/admin/team/${leaving?.id}`} method="delete" danger onClose={() => setLeaving(null)} />
        </>
    );
}

const tile = 'flex min-h-16 cursor-pointer flex-col justify-center rounded-control border border-line-strong px-3.5 py-2 has-checked:border-action has-checked:bg-action-soft has-focus-visible:outline-3 has-focus-visible:outline-offset-2 has-focus-visible:outline-action';

function Form({ person, areas, kits, full, done }: { person: Person | null; areas: Area[]; kits: Kit[]; full: boolean; done: () => void }) {
    const [name, setName] = useState('');
    const form = useForm<{ name: string; email: string; areas: string[] | null; reason: string }>({ name: '', email: '', areas: person ? person.areas : [], reason: '' });
    const chosen = form.data.areas;
    const options = { preserveScroll: true, onSuccess: done };
    const kit = chosen === null ? undefined : kits.find((one) => one.rights.length === chosen.length && one.rights.every((right) => chosen.includes(right)));
    return (
        <form className="space-y-4" onSubmit={(event) => { event.preventDefault(); if (person) form.put(`/admin/team/${person.id}`, options); else form.post('/admin/team', options); }}>
            {!person && <><TextField label="Full name" required value={form.data.name} onChange={(event) => form.setData('name', event.target.value)} error={form.errors.name} /><TextField label="Email" type="email" required value={form.data.email} onChange={(event) => form.setData('email', event.target.value)} error={form.errors.email} /></>}
            <fieldset><legend className="mb-1.5 font-medium">What is their work?</legend><div className="grid grid-cols-2 gap-2">{kits.map((one) => <label key={one.key} className={tile}><input type="radio" name="kit" className="sr-only" checked={kit?.key === one.key} onChange={() => form.setData('areas', one.rights)} /><strong>{one.name}</strong><span className="text-sm text-ink-soft">{one.words}</span></label>)}{full && <label className={tile}><input type="radio" name="kit" className="sr-only" checked={chosen === null} onChange={() => form.setData('areas', null)} /><strong>Everything</strong><span className="text-sm text-ink-soft">A full Admin</span></label>}</div></fieldset>
            {chosen !== null && <details open={person !== null} className="rounded-control border border-line px-4 py-1"><summary className="min-h-11 cursor-pointer content-center font-medium">What they may open ({chosen.length} of {areas.length})</summary><ul>{areas.map((area) => <li key={area.key} className="flex items-center justify-between gap-3 border-t border-line py-1"><span>{area.label}</span><Toggle on={chosen.includes(area.key)} label={area.label} onChange={(on) => form.setData('areas', on ? [...chosen, area.key] : chosen.filter((key) => key !== area.key))} /></li>)}</ul>
                {!kit && chosen.length > 0 && <div className="flex items-end gap-2 border-t border-line py-3"><div className="min-w-0 flex-1"><TextField label="Keep this as a role" maxLength={40} value={name} onChange={(event) => setName(event.target.value)} /></div><Button look="line" className="min-h-12 w-24" disabled={name.trim() === ''} onClick={() => router.post('/admin/team/kits', { name, areas: chosen }, { preserveScroll: true, preserveState: true, onSuccess: () => setName('') })}>Keep</Button></div>}
                {kit?.own && <Button look="line" className="my-2 w-full" onClick={() => router.delete(`/admin/team/kits/${kit.key.slice(4)}`, { preserveScroll: true, preserveState: true })}>Delete the role {kit.name}</Button>}
            </details>}
            {form.errors.areas && <p role="alert" className="font-medium text-bad">Choose at least one part.</p>}
            <TextField label="Why?" help="Kept in the history." required value={form.data.reason} onChange={(event) => form.setData('reason', event.target.value)} error={form.errors.reason} />
            <Button type="submit" busy={form.processing} className="w-full">Save</Button>
        </form>
    );
}

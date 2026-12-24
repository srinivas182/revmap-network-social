import { Head, router, useForm } from '@inertiajs/react';
import { UserPlus } from 'lucide-react';
import { useState } from 'react';
import { formatDateTime } from '@/lib/format';
import { Button } from '@/ui/button';
import { Badge, Card, Empty, PageTitle } from '@/ui/card';
import { DataTable } from '@/ui/data-table';
import { Dialog } from '@/ui/dialog';
import { SelectField, TextField, Toggle } from '@/ui/field';
import { KpiGrid } from '@/ui/kpi';
import { ReasonDialog } from '@/ui/reason-dialog';
import { Status } from '@/ui/status';

type Person = { id: number; name: string; email: string; role: string; owner: boolean; status: string; permissions: string[] | null; seenAt: string | null; licenceEnds: string | null };
type Permission = { key: string; label: string };
type Props = { people: Person[]; invitations: { id: number; email: string; role: string; ends: string }[]; permissions: Permission[]; usual: Record<'agent' | 'staff', string[]> };

export default function Team({ people, invitations, permissions, usual }: Props) {
    const [inviting, setInviting] = useState(false);
    const [changing, setChanging] = useState<Person | null>(null);
    const [leaving, setLeaving] = useState<Person | null>(null);
    const waiting = people.filter((person) => person.status !== 'active').length;
    return (
        <>
            <Head title="Team" />
            <PageTitle title="Your team" actions={<Button onClick={() => setInviting(true)}><UserPlus size={19} aria-hidden />Invite someone</Button>}>Add and remove people yourself. Changes work at once.</PageTitle>
            <KpiGrid items={[
                { label: 'People', value: String(people.length), note: 'In your agency', tone: 'plain' },
                { label: 'Agents', value: String(people.filter((person) => person.role === 'Agent').length), note: 'With their own licence', tone: 'plain' },
                { label: 'Still to finish', value: String(waiting), note: waiting ? 'Need details or approval' : 'Everyone is ready', tone: waiting ? 'warn' : 'good' },
                { label: 'Invited', value: String(invitations.length), note: 'Not joined yet', tone: 'plain' },
            ]} />
            <div className="grid gap-4 lg:gap-5">
                <Card title="People">
                    <DataTable caption="Your team" rows={people} rowKey={(person) => person.id} empty="" columns={[
                        { key: 'name', label: 'Name', cell: (person) => <>{person.name}<span className="block font-normal text-ink-soft">{person.email}</span></> },
                        { key: 'role', label: 'Role', cell: (person) => person.role },
                        { key: 'status', label: 'Status', cell: (person) => <Status value={person.status} /> },
                        { key: 'can', label: 'Can do', cell: (person) => person.permissions === null ? 'Everything' : `${person.permissions.length} of ${permissions.length}` },
                        { key: 'seen', label: 'Last here', cell: (person) => person.seenAt ? formatDateTime(person.seenAt) : 'Not yet' },
                        { key: 'do', label: 'Change', cell: (person) => person.owner ? null : <span className="flex flex-wrap justify-end gap-2 md:justify-start"><Button look="line" className="px-3.5" onClick={() => setChanging(person)}>Access</Button><Button look="line" className="px-3.5" onClick={() => setLeaving(person)}>Remove</Button></span> },
                    ]} />
                </Card>
                {invitations.length > 0 && <Card title="Invited"><DataTable caption="Invitations" rows={invitations} rowKey={(one) => one.id} empty={<Empty title="None">.</Empty>} columns={[
                    { key: 'email', label: 'Email', cell: (one) => one.email }, { key: 'role', label: 'Role', cell: (one) => <Badge>{one.role}</Badge> }, { key: 'ends', label: 'Link works until', cell: (one) => formatDateTime(one.ends) },
                    { key: 'do', label: 'Change', cell: (one) => <Button look="line" className="px-3.5" onClick={() => router.delete(`/team/invitations/${one.id}`, { preserveScroll: true })}>Cancel</Button> },
                ]} /></Card>}
            </div>
            <Dialog title="Invite someone" open={inviting} onClose={() => setInviting(false)}><Invite {...{ permissions, usual }} done={() => setInviting(false)} /></Dialog>
            <Dialog title={changing ? `What ${changing.name} can do` : ''} open={changing !== null} onClose={() => setChanging(null)}>{changing && <Access key={changing.id} person={changing} permissions={permissions} done={() => setChanging(null)} />}</Dialog>
            <ReasonDialog title={leaving ? `Remove ${leaving.name}` : null} text="They lose access to your agency at once. Their own member account stays." action={`/team/${leaving?.id}`} method="delete" danger onClose={() => setLeaving(null)} />
        </>
    );
}

function Permissions({ all, chosen, onChange }: { all: Permission[]; chosen: string[]; onChange: (chosen: string[]) => void }) {
    return <ul>{all.map((one) => <li key={one.key} className="flex items-center justify-between gap-3 border-t border-line py-1 first:border-0"><span>{one.label}</span><Toggle on={chosen.includes(one.key)} label={one.label} onChange={(on) => onChange(on ? [...chosen, one.key] : chosen.filter((key) => key !== one.key))} /></li>)}</ul>;
}

function Invite({ permissions, usual, done }: { permissions: Permission[]; usual: Props['usual']; done: () => void }) {
    const form = useForm<{ email: string; role: 'agent' | 'staff'; permissions: string[] }>({ email: '', role: 'agent', permissions: usual.agent });
    return (
        <form className="space-y-4" onSubmit={(event) => { event.preventDefault(); form.post('/team/invitations', { preserveScroll: true, onSuccess: done }); }}>
            <TextField label="Email" type="email" required value={form.data.email} onChange={(event) => form.setData('email', event.target.value)} error={form.errors.email} />
            <SelectField label="Role" options={[{ value: 'agent', label: 'Agent' }, { value: 'staff', label: 'Office staff' }]} value={form.data.role} onChange={(event) => { const role = event.target.value as 'agent' | 'staff'; form.setData({ ...form.data, role, permissions: usual[role] }); }} error={form.errors.role} />
            <details className="rounded-control border border-line px-4 py-1"><summary className="min-h-11 cursor-pointer content-center font-medium">What they can do ({form.data.permissions.length} of {permissions.length})</summary><Permissions all={permissions} chosen={form.data.permissions} onChange={(chosen) => form.setData('permissions', chosen)} /></details>
            {(form.errors as Record<string, string>)['permissions.0'] && <p role="alert" className="font-medium text-bad">You can only give what you can do yourself.</p>}
            <Button type="submit" busy={form.processing} busyText="Sending" className="w-full">Send invitation</Button>
        </form>
    );
}

function Access({ person, permissions, done }: { person: Person; permissions: Permission[]; done: () => void }) {
    const form = useForm({ permissions: person.permissions ?? [] });
    return <form className="space-y-4" onSubmit={(event) => { event.preventDefault(); form.put(`/team/${person.id}`, { preserveScroll: true, onSuccess: done }); }}><Permissions all={permissions} chosen={form.data.permissions} onChange={(chosen) => form.setData('permissions', chosen)} /><Button type="submit" busy={form.processing} className="w-full">Save</Button></form>;
}

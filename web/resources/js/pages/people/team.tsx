import { Head, router, useForm } from '@inertiajs/react';
import { Building2, Plus, UserPlus } from 'lucide-react';
import { useState } from 'react';
import { formatDateTime, formatDay } from '@/lib/format';
import { Button } from '@/ui/button';
import { Badge, Card, Empty, Notice, PageTitle } from '@/ui/card';
import { DataTable } from '@/ui/data-table';
import { Dialog } from '@/ui/dialog';
import { SelectField, TextField, Toggle } from '@/ui/field';
import { KpiGrid } from '@/ui/kpi';
import { Status } from '@/ui/status';

type Person = { id: number; userId: number; name: string; email: string; role: string; owner: boolean; status: string; permissions: string[] | null; seenAt: string | null; licenceEnds: string | null; office: number | null; pays: 'agency' | 'own'; mayPay: boolean; homes: number; leads: number; leavesOn: string | null; heir: number | null };
type Permission = { key: string; label: string };
type Office = { id: number; name: string; address: string | null };
type Props = { people: Person[]; offices: Office[]; heirs: Record<string, string>; invitations: { id: number; email: string; role: string; ends: string }[]; permissions: Permission[]; usual: Record<'agent' | 'staff', string[]> };

export default function Team({ people, offices, heirs, invitations, permissions, usual }: Props) {
    const [inviting, setInviting] = useState(false);
    const [changing, setChanging] = useState<Person | null>(null);
    const [leaving, setLeaving] = useState<Person | null>(null);
    const [office, setOffice] = useState<Office | 'new' | null>(null);
    const waiting = people.filter((person) => person.status !== 'active').length;
    const soon = people.filter((person) => person.leavesOn);
    const place = (id: number | null) => offices.find((one) => one.id === id)?.name;
    return (
        <>
            <Head title="Team" />
            <PageTitle title="Your team" actions={<Button onClick={() => setInviting(true)}><UserPlus size={19} aria-hidden />Invite someone</Button>}>Add and remove people yourself. Changes work at once.</PageTitle>
            <KpiGrid items={[
                { label: 'People', value: String(people.length), note: offices.length > 0 ? `In ${offices.length} ${offices.length === 1 ? 'office' : 'offices'}` : 'In your agency', tone: 'plain' },
                { label: 'Still to finish', value: String(waiting), note: waiting ? 'Need details or approval' : 'Everyone is ready', tone: waiting ? 'warn' : 'good' },
                { label: 'Leaving', value: String(soon.length), note: soon[0]?.leavesOn ? `${soon[0].name}, ${formatDay(soon[0].leavesOn)}` : 'Nobody', tone: soon.length ? 'warn' : 'plain' },
                { label: 'Invited', value: String(invitations.length), note: 'Not joined yet', tone: 'plain' },
            ]} />
            <div className="grid gap-4 lg:gap-5">
                {soon.map((one) => <Notice key={one.id} tone="warn"><span className="flex flex-wrap items-center justify-between gap-3"><span><strong>{one.name} leaves after {formatDay(one.leavesOn ?? '')}.</strong> {one.homes + one.leads === 0 ? 'Nothing to hand over.' : `${one.homes} homes and ${one.leads} open leads go to ${one.heir ? (heirs[one.heir] ?? 'the owner') : 'the owner'}.`}</span><span className="flex gap-2"><Button look="line" className="px-3.5" onClick={() => setLeaving(one)}>Change</Button><Button look="line" className="px-3.5" onClick={() => router.post(`/team/${one.id}/stay`, {}, { preserveScroll: true })}>They stay</Button></span></span></Notice>)}
                <Card title="People">
                    <DataTable caption="Your team" rows={people} rowKey={(person) => person.id} empty="" columns={[
                        { key: 'name', label: 'Name', cell: (person) => <>{person.name}<span className="block font-normal text-ink-soft wrap-anywhere">{person.email}</span></> },
                        { key: 'role', label: 'Role', cell: (person) => <>{person.role}{place(person.office) && <span className="block text-ink-soft">{place(person.office)}</span>}</> },
                        { key: 'status', label: 'Status', cell: (person) => <Status value={person.status} /> },
                        { key: 'holds', label: 'Looks after', cell: (person) => (person.homes + person.leads === 0 ? '–' : `${person.homes} homes, ${person.leads} leads`) },
                        { key: 'pays', label: 'Who pays', cell: (person) => (person.pays === 'own' ? 'They do' : 'Agency') },
                        { key: 'seen', label: 'Last here', cell: (person) => person.seenAt ? formatDateTime(person.seenAt) : 'Not yet' },
                        { key: 'do', label: 'Change', right: true, cell: (person) => person.owner ? null : <span className="flex justify-end gap-2"><Button look="line" className="w-24 px-3" aria-label={`Change ${person.name}`} onClick={() => setChanging(person)}>Change</Button><Button look="line" className="w-24 px-3" aria-label={`Remove ${person.name}`} onClick={() => setLeaving(person)}>Remove</Button></span> },
                    ]} />
                </Card>
                <div className="grid gap-4 lg:grid-cols-2 lg:items-start lg:gap-5">
                    <Card title="Offices">
                        {offices.length === 0 ? <p className="text-ink-soft">One office? Then you need nothing here. With more, you can see results for each.</p> : <ul>{offices.map((one) => <li key={one.id} className="flex items-center gap-3 border-t border-line py-2.5 first:border-0 first:pt-0"><Building2 size={22} aria-hidden className="shrink-0 text-action" /><div className="min-w-0 flex-1"><p className="font-semibold">{one.name}</p><p className="text-ink-soft">{[one.address, ((count) => `${count} ${count === 1 ? 'person' : 'people'}`)(people.filter((person) => person.office === one.id).length)].filter(Boolean).join('. ')}</p></div><Button look="line" className="w-24 px-3" aria-label={`Change ${one.name}`} onClick={() => setOffice(one)}>Change</Button></li>)}</ul>}
                        <Button look="line" className="mt-4 w-full" onClick={() => setOffice('new')}><Plus size={18} aria-hidden />Add an office</Button>
                    </Card>
                    {invitations.length > 0 && <Card title="Invited"><DataTable caption="Invitations" rows={invitations} rowKey={(one) => one.id} empty={<Empty title="None">.</Empty>} columns={[
                        { key: 'email', label: 'Email', cell: (one) => one.email }, { key: 'role', label: 'Role', cell: (one) => <Badge>{one.role}</Badge> }, { key: 'ends', label: 'Link works until', cell: (one) => formatDateTime(one.ends) },
                        { key: 'do', label: 'Change', cell: (one) => <Button look="line" className="px-3.5" aria-label={`Cancel ${one.email}`} onClick={() => router.delete(`/team/invitations/${one.id}`, { preserveScroll: true })}>Cancel</Button> },
                    ]} /></Card>}
                </div>
            </div>
            <Dialog title="Invite someone" open={inviting} onClose={() => setInviting(false)}><Invite {...{ permissions, usual, offices }} done={() => setInviting(false)} /></Dialog>
            <Dialog title={changing?.name ?? ''} open={changing !== null} onClose={() => setChanging(null)}>{changing && <Change key={changing.id} {...{ permissions, offices }} person={changing} done={() => setChanging(null)} />}</Dialog>
            <Dialog title={leaving ? `Remove ${leaving.name}` : ''} open={leaving !== null} onClose={() => setLeaving(null)}>{leaving && <Leave key={leaving.id} person={leaving} heirs={heirs} done={() => setLeaving(null)} />}</Dialog>
            <Dialog title={office === 'new' ? 'Add an office' : 'Change the office'} open={office !== null} onClose={() => setOffice(null)}>{office && <OfficeForm office={office === 'new' ? null : office} done={() => setOffice(null)} />}</Dialog>
        </>
    );
}

function Permissions({ all, chosen, onChange }: { all: Permission[]; chosen: string[]; onChange: (chosen: string[]) => void }) {
    return <ul>{all.map((one) => <li key={one.key} className="flex items-center justify-between gap-3 border-t border-line py-1 first:border-0"><span>{one.label}</span><Toggle on={chosen.includes(one.key)} label={one.label} onChange={(on) => onChange(on ? [...chosen, one.key] : chosen.filter((key) => key !== one.key))} /></li>)}</ul>;
}

const officeOptions = (offices: Office[]) => [{ value: '', label: 'No office' }, ...offices.map((one) => ({ value: String(one.id), label: one.name }))];
const payOptions = [{ value: 'agency', label: 'The agency' }, { value: 'own', label: 'They pay themselves' }];

function Invite({ permissions, usual, offices, done }: { permissions: Permission[]; usual: Props['usual']; offices: Office[]; done: () => void }) {
    const form = useForm<{ email: string; role: 'agent' | 'staff'; permissions: string[]; office: string; pays: string }>({ email: '', role: 'agent', permissions: usual.agent, office: '', pays: 'agency' });
    return (
        <form className="space-y-4" onSubmit={(event) => { event.preventDefault(); form.post('/team/invitations', { preserveScroll: true, onSuccess: done }); }}>
            <TextField label="Email" type="email" required value={form.data.email} onChange={(event) => form.setData('email', event.target.value)} error={form.errors.email} />
            <SelectField label="Role" options={[{ value: 'agent', label: 'Agent' }, { value: 'staff', label: 'Office staff' }]} value={form.data.role} onChange={(event) => { const role = event.target.value as 'agent' | 'staff'; form.setData({ ...form.data, role, permissions: usual[role] }); }} error={form.errors.role} />
            {offices.length > 0 && <SelectField label="Office" options={officeOptions(offices)} value={form.data.office} onChange={(event) => form.setData('office', event.target.value)} error={form.errors.office} />}
            {form.data.role === 'agent' && <SelectField label="Who pays for their homes?" options={payOptions} value={form.data.pays} onChange={(event) => form.setData('pays', event.target.value)} error={form.errors.pays} />}
            <details className="rounded-control border border-line px-4 py-1"><summary className="min-h-11 cursor-pointer content-center font-medium">What they can do ({form.data.permissions.length} of {permissions.length})</summary><Permissions all={permissions} chosen={form.data.permissions} onChange={(chosen) => form.setData('permissions', chosen)} /></details>
            {(form.errors as Record<string, string>)['permissions.0'] && <p role="alert" className="font-medium text-bad">You can only give what you can do yourself.</p>}
            <Button type="submit" busy={form.processing} busyText="Sending" className="w-full">Send invitation</Button>
        </form>
    );
}

function Change({ person, permissions, offices, done }: { person: Person; permissions: Permission[]; offices: Office[]; done: () => void }) {
    const form = useForm({ permissions: person.permissions ?? [], office: person.office === null ? '' : String(person.office), pays: person.pays as string });
    return (
        <form className="space-y-4" onSubmit={(event) => { event.preventDefault(); form.put(`/team/${person.id}`, { preserveScroll: true, onSuccess: done }); }}>
            {offices.length > 0 && <SelectField label="Office" options={officeOptions(offices)} value={form.data.office} onChange={(event) => form.setData('office', event.target.value)} error={form.errors.office} />}
            {person.mayPay && <SelectField label="Who pays for their homes?" options={payOptions} value={form.data.pays} onChange={(event) => form.setData('pays', event.target.value)} error={form.errors.pays} help="For homes from now on. Homes on the site stay with who bought them." />}
            <fieldset><legend className="font-medium">What they can do</legend><Permissions all={permissions} chosen={form.data.permissions} onChange={(chosen) => form.setData('permissions', chosen)} /></fieldset>
            <Button type="submit" busy={form.processing} className="w-full">Save</Button>
        </form>
    );
}

/** Says what is handed over, and to whom, before anything happens. */
function Leave({ person, heirs, done }: { person: Person; heirs: Props['heirs']; done: () => void }) {
    const others = Object.entries(heirs).filter(([id]) => +id !== person.userId);
    const form = useForm({ heir: person.heir ? String(person.heir) : (others[0]?.[0] ?? ''), last_day: person.leavesOn ?? '', reason: '' });
    const [later, setLater] = useState(person.leavesOn !== null);
    const holds = person.homes + person.leads > 0;
    return (
        <form className="space-y-4" onSubmit={(event) => { event.preventDefault(); form.transform((now) => ({ ...now, last_day: later ? now.last_day : null })); form.delete(`/team/${person.id}`, { preserveScroll: true, onSuccess: done }); }}>
            <div role="group" aria-label="When" className="grid grid-cols-2 gap-2.5">{[false, true].map((one) => <button key={String(one)} type="button" aria-pressed={later === one} onClick={() => setLater(one)} className={`min-h-12 rounded-control border font-medium ${later === one ? 'border-action bg-action text-white' : 'border-line-strong hover:bg-canvas'}`}>{one ? 'On a day' : 'Now'}</button>)}</div>
            {later && <TextField label="Last day" type="date" required value={form.data.last_day} onChange={(event) => form.setData('last_day', event.target.value)} error={form.errors.last_day} help="They work as usual until the end of this day." />}
            {holds && others.length > 0 && <SelectField label={`Who takes over ${person.homes} homes and ${person.leads} open leads?`} options={others.map(([value, label]) => ({ value, label }))} value={form.data.heir} onChange={(event) => form.setData('heir', event.target.value)} error={form.errors.heir} />}
            <TextField label="Why?" required maxLength={300} help="Only your agency and SRE can read this." value={form.data.reason} onChange={(event) => form.setData('reason', event.target.value)} error={form.errors.reason} />
            <p className="text-ink-soft">{later ? 'After that day they lose access by themselves.' : 'They lose access at once.'} Sales they made stay in your results. Their own member account stays.</p>
            <Button type="submit" look="danger" busy={form.processing} className="w-full">{later ? 'Save the last day' : 'Remove now'}</Button>
        </form>
    );
}

function OfficeForm({ office, done }: { office: Office | null; done: () => void }) {
    const form = useForm({ name: office?.name ?? '', address: office?.address ?? '' });
    return (
        <form className="space-y-4" onSubmit={(event) => { event.preventDefault(); form.post(`/team/offices${office ? `/${office.id}` : ''}`, { preserveScroll: true, onSuccess: done }); }}>
            <TextField label="Name" required maxLength={60} placeholder="Such as Geelong" value={form.data.name} onChange={(event) => form.setData('name', event.target.value)} error={form.errors.name} />
            <TextField label="Address" maxLength={160} value={form.data.address} onChange={(event) => form.setData('address', event.target.value)} error={form.errors.address} />
            <Button type="submit" busy={form.processing} className="w-full">Save</Button>
            {office && <Button look="line" className="w-full" onClick={() => router.delete(`/team/offices/${office.id}`, { preserveScroll: true, onSuccess: done })}>Close this office</Button>}
        </form>
    );
}

import { Head, Link } from '@inertiajs/react';
import { ArrowLeft } from '@/ui/icons';
import { useState } from 'react';
import { describeAction } from '@/lib/activity';
import { formatDateTime, formatNumber } from '@/lib/format';
import { Button, ButtonLink } from '@/ui/button';
import { Badge, Card, Notice, PageTitle } from '@/ui/card';
import { DataTable } from '@/ui/data-table';
import { KpiGrid } from '@/ui/kpi';
import { ReasonDialog } from '@/ui/reason-dialog';
import { Status } from '@/ui/status';

type Person = {
    id: number; name: string; email: string; phone: string | null; paused: boolean; closes: string | null; staff: boolean; joinedAt: string; seenAt: string | null; introducedBy: string | null; introduced: number; brought: { id: number; name: string; email: string; joinedAt: string }[];
    roles: { id: number; label: string; agency: string | null; status: string; isOwner: boolean; licenceEnds: string | null; check: number | null }[];
    history: { id: number; at: string; who: string; action: string; subject: string; reason: string | null }[];
};
const jobs = { pause: ['Pause this account', 'They are signed out now and cannot sign in. Nothing is deleted.'], open: ['Open this account', 'They can sign in again.'], reset: ['Reset sign-in', 'Removes the password and every fingerprint. They sign in with an email code and set up again. First make sure it is really them.'], 'sign-out': ['Sign out everywhere', 'Every device is signed out. A page that is open there stops at the next press.'] } as const;

export default function PersonPage({ person }: { person: Person }) {
    const [job, setJob] = useState<keyof typeof jobs | null>(null);
    const [role, setRole] = useState<Person['roles'][number] | null>(null);
    const pausing = role?.status === 'active';
    return (
        <>
            <Head title={person.name} />
            <Link href="/admin/people" className="mb-2 inline-flex min-h-11 items-center gap-2 font-medium text-action-dark hover:underline"><ArrowLeft size={18} aria-hidden />People</Link>
            <PageTitle title={person.name}>{person.email}{person.phone ? `, ${person.phone}` : ''}</PageTitle>
            {person.closes && <div className="mb-4"><Notice tone="warn">This person closed the account. The details go away on {formatDateTime(person.closes).split(',')[0]}. Until then they can sign in and have everything back.</Notice></div>}
            {person.paused && <div className="mb-4"><Notice tone="bad">This account is paused.</Notice></div>}
            <KpiGrid items={[
                { label: 'Joined', value: formatDateTime(person.joinedAt).split(',')[0] ?? '', note: person.introducedBy ? `Introduced by ${person.introducedBy}` : 'Came directly', tone: 'plain' },
                { label: 'Last here', value: person.seenAt ? formatDateTime(person.seenAt) : 'Not yet', note: 'Melbourne time', tone: 'plain' },
                { label: 'Roles', value: String(person.roles.filter((role) => role.status !== 'ended').length), note: person.staff ? 'Also SRE staff' : 'On this account', tone: 'plain' },
                { label: 'Introduced', value: formatNumber(person.introduced), note: 'People', tone: person.introduced ? 'good' : 'plain' },
            ]} />
            <div className="grid gap-4 lg:grid-cols-[1.6fr_1fr] lg:items-start lg:gap-5">
                <div className="grid gap-4 lg:gap-5">
                    <Card title="Roles"><DataTable caption="Roles" rows={person.roles} rowKey={(role) => role.id} empty="No roles yet." columns={[{ key: 'role', label: 'Role', cell: (role) => role.label }, { key: 'agency', label: 'Agency', cell: (role) => role.agency }, { key: 'status', label: 'Status', cell: (role) => <Status value={role.status} /> }, { key: 'licence', label: 'Licence ends', cell: (role) => role.licenceEnds }, { key: 'do', label: 'Change', cell: (role) => ['active', 'paused', 'stopped'].includes(role.status) ? <Button look="line" className="w-24 px-3" onClick={() => setRole(role)}>{role.status === 'active' ? 'Pause' : 'Open'}</Button> : role.check ? <ButtonLink href={`/admin/approvals/${role.check}`} className="px-3">Look and decide</ButtonLink> : ['todo', 'more'].includes(role.status) ? <span className="text-ink-soft">Nothing sent yet</span> : null }]} /></Card>
                    {person.introduced > 0 && <Card title="People they introduced" note={formatNumber(person.introduced)}><ul>{person.brought.map((one) => <li key={one.id} className="border-t border-line first:border-0"><Link href={`/admin/people/${one.id}`} className="flex min-h-13 flex-wrap items-center justify-between gap-x-4 py-2 hover:text-action-dark"><span className="min-w-0"><strong className="font-semibold">{one.name}</strong><span className="block text-sm text-ink-soft wrap-anywhere">{one.email}</span></span><span className="text-sm text-ink-soft">Joined {formatDateTime(one.joinedAt)}</span></Link></li>)}</ul>{person.introduced > person.brought.length && <p className="mt-2 text-sm text-ink-soft">The newest {person.brought.length} of {formatNumber(person.introduced)}.</p>}</Card>}
                    <Card title="History"><ul>{person.history.map((entry) => <li key={entry.id} className="border-t border-line py-2.5 first:border-0 first:pt-0"><p className="font-medium">{describeAction(entry.action, entry.subject)}</p><p className="text-sm text-ink-soft">{entry.who}, {formatDateTime(entry.at)}{entry.reason ? `. ${entry.reason}` : ''}</p></li>)}</ul></Card>
                </div>
                <Card title="Help this person"><div className="grid gap-2.5">
                    <Button look="line" onClick={() => setJob('sign-out')}>Sign out everywhere</Button><Button look="line" onClick={() => setJob('reset')}>Reset sign-in</Button>
                    {person.paused ? <Button onClick={() => setJob('open')}>Open the account</Button> : <Button look="line" className="text-bad" onClick={() => setJob('pause')}>Pause the account</Button>}
                    {person.staff && <Badge tone="info">SRE staff</Badge>}
                </div></Card>
            </div>
            <ReasonDialog title={role ? `${pausing ? 'Pause' : 'Open'} ${role.isOwner && role.agency ? role.agency : role.label}` : null} text={role?.isOwner ? (pausing ? 'Nobody in this agency can work until you open it again. Their homes stay on the site.' : 'Everyone in this agency can work again. Someone whose licence has ended stays paused.') : pausing ? 'Only this role stops. Their other roles go on.' : 'This role works again.'} action={`/admin/people/roles/${role?.id}`} data={{ do: pausing ? 'pause' : 'open' }} danger={pausing} onClose={() => setRole(null)} />
            <ReasonDialog title={job ? jobs[job][0] : null} text={job ? jobs[job][1] : ''} action={`/admin/people/${person.id}`} data={{ do: job ?? '' }} danger={job === 'pause'} onClose={() => setJob(null)} />
        </>
    );
}

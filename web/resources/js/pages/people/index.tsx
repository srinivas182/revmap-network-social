import { Head, Link, router, usePage } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';
import { formatDateTime, formatNumber } from '@/lib/format';
import { Button, ButtonLink } from '@/ui/button';
import { Badge, Card, Empty, Notice, PageTitle } from '@/ui/card';
import { RankBars } from '@/ui/charts';
import { DataTable } from '@/ui/data-table';
import { SelectField, TextField } from '@/ui/field';
import { KpiGrid } from '@/ui/kpi';

type Person = { id: number; name: string; email: string; paused: boolean; closes: string | null; joinedAt: string; seenAt: string | null; roles: string[]; agency: string };
type Props = { closed: boolean; closing: number; gone: number; toApprove: number; waiting: Record<string, number>; search: string; chosenRole: string | null; people: Person[]; noRole: number; older: string | null; newer: string | null; total: number; week: number; active: number; paused: number; byRole: { key: string; label: string; value: number }[] };

export default function People({ toApprove, waiting, search, chosenRole, people, older, newer, total, week, active, paused, byRole, noRole, closed, closing, gone }: Props) {
    const maySet = usePage<{ menu: { href: string }[] }>().props.menu.some((one) => one.href === '/admin/modules');
    const [text, setText] = useState(search);
    const go = (find: string, which: string) => router.get('/admin/people', { ...(find && { search: find }), ...(which && { role: which }) }, { preserveState: true, preserveScroll: true });
    return (
        <>
            <Head title="People" />
            <PageTitle title="People" actions={maySet ? <ButtonLink look="line" href="/admin/modules?only=people">Role rules</ButtonLink> : undefined}>Everyone with an account, and every role they hold.</PageTitle>
            {toApprove > 0 && <div className="mb-4"><Notice tone="warn"><span className="flex flex-wrap items-center justify-between gap-3"><span><strong>{formatNumber(toApprove)} {toApprove === 1 ? 'person waits' : 'people wait'} for your approval.</strong> Look at the ABN and the licence, then say yes or no.</span><ButtonLink href="/admin/approvals">Approve now</ButtonLink></span></Notice></div>}
            <KpiGrid items={[
                { label: 'Everyone', value: formatNumber(total), note: noRole > 0 ? `${formatNumber(noRole)} ${noRole === 1 ? 'is' : 'are'} SRE staff only` : 'Accounts', tone: 'plain' }, { label: 'Joined', value: formatNumber(week), note: 'Last 7 days', tone: week ? 'good' : 'plain' },
                { label: 'Active', value: formatNumber(active), note: 'Last 30 days', tone: 'plain' }, { label: 'Paused', value: formatNumber(paused), note: 'By the SRE team', tone: paused ? 'warn' : 'plain' },
            ]} />
            <div className="grid gap-4 xl:grid-cols-[1.9fr_1fr] xl:items-start xl:gap-5">
                <Card>
                    <form onSubmit={(event: FormEvent) => { event.preventDefault(); go(text, chosenRole ?? ''); }} className="mb-3 grid gap-2.5 sm:grid-cols-[1fr_200px_auto] sm:items-end">
                        <TextField label="Name, email or agency" type="search" value={text} onChange={(event) => setText(event.target.value)} />
                        <SelectField label="Role" options={[{ value: '', label: 'Every role' }, ...byRole.map((one) => ({ value: one.key, label: one.label }))]} value={chosenRole ?? ''} onChange={(event) => go(text, event.target.value)} />
                        <Button type="submit" className="min-h-12">Search</Button>
                    </form>
                    {(closing > 0 || gone > 0 || closed) && <div className="mb-3 flex flex-wrap items-center justify-between gap-3 rounded-control bg-canvas px-4 py-2.5"><p><strong className="font-semibold">{formatNumber(closing)} closed their account</strong> in the last 14 days, and can still come back. {formatNumber(gone)} are gone for good.</p><Link href={closed ? '/admin/people' : '/admin/people?closed=1'} className="inline-flex min-h-11 items-center font-medium text-action-dark underline">{closed ? 'Show everyone' : 'Show closed accounts'}</Link></div>}
                    <DataTable caption="People" rows={people} rowKey={(person) => person.id} empty={<Empty title="Nobody found">Try part of the name, email or agency.</Empty>} columns={[
                        { key: 'name', label: 'Name', cell: (person) => <Link href={`/admin/people/${person.id}`} prefetch className="inline-flex min-h-11 flex-col justify-center text-action-dark hover:underline">{person.name}<span className="font-normal text-ink-soft">{person.email}</span>{person.agency && <span className="font-normal text-ink-soft">{person.agency}</span>}</Link> },
                        { key: 'roles', label: 'Roles', cell: (person) => <span className="flex flex-wrap items-center justify-end gap-1.5 md:justify-start">{waiting[person.id] && <Link href={`/admin/approvals/${waiting[person.id]}`} className="inline-flex min-h-11 md:min-h-9 items-center rounded-pill bg-action px-3 text-sm font-semibold text-white hover:bg-action-dark">Approve</Link>}{person.paused && <Badge tone="bad">Paused</Badge>}{person.closes && <Badge tone="warn">{`Closed. Gone on ${formatDateTime(person.closes).split(',')[0]}`}</Badge>}{person.roles.map((one) => <Badge key={one}>{one}</Badge>)}</span> },
                        { key: 'joined', label: 'Joined', cell: (person) => formatDateTime(person.joinedAt).split(',')[0] },
                        { key: 'seen', label: 'Last here', cell: (person) => person.seenAt ? formatDateTime(person.seenAt) : 'Not yet' },
                    ]} />
                    {(older || newer) && <div className="mt-4 flex justify-between gap-3">{newer ? <ButtonLink look="line" href={newer}>Newer</ButtonLink> : <span />}{older && <ButtonLink look="line" href={older}>Older</ButtonLink>}</div>}
                </Card>
                <Card title="People by role"><RankBars items={[...byRole].sort((a, b) => b.value - a.value)} /><p className="mt-3 text-sm text-ink-soft">One person can have more than one role, so these add up to more than Everyone. {noRole > 0 && 'An SRE staff account has no member role.'}</p></Card>
            </div>
        </>
    );
}

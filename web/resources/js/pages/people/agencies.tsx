import { Head, Link, router } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';
import { formatDateTime, formatNumber } from '@/lib/format';
import { Button, ButtonLink } from '@/ui/button';
import { Badge, Card, Empty, PageTitle } from '@/ui/card';
import { DataTable } from '@/ui/data-table';
import { TextField } from '@/ui/field';
import type { Tone } from '@/ui/tone';

type One = { id: number; name: string; abn: string | null; owner: { id: number; name: string; email: string }; people: number; homes: number; status: string; check: number | null; joinedAt: string };
type Props = { search: string; state: string; total: number; counts: Record<string, number>; agencies: One[]; older: string | null; newer: string | null };

const states: [string, string][] = [['', 'All'], ['waiting', 'Not approved yet'], ['active', 'Working'], ['paused', 'Paused']];
const words: Record<string, [string, Tone]> = { todo: ['Papers not sent yet', 'plain'], waiting: ['Waits for your approval', 'warn'], more: ['Asked for more', 'warn'], refused: ['Refused', 'bad'], active: ['Working', 'good'], paused: ['Paused, licence ended', 'bad'], stopped: ['Paused by SRE', 'bad'] };
const abn = (number: string) => number.replace(/^(\d{2})(\d{3})(\d{3})(\d{3})$/, '$1 $2 $3 $4');

/** HQ finds an agency by its name, its ABN or its owner. */
export default function Agencies({ search, state, total, counts, agencies, older, newer }: Props) {
    const [text, setText] = useState(search);
    const go = (find: string, which: string) => router.get('/admin/agencies', { ...(find && { search: find }), ...(which && { state: which }) }, { preserveState: true, preserveScroll: true });
    return (
        <>
            <Head title="Agencies" />
            <PageTitle title="Agencies" actions={<ButtonLink look="line" href="/admin/people?role=agent">All agents</ButtonLink>}>Every agency, who owns it, and if it works already.</PageTitle>
            <Card>
                <form onSubmit={(event: FormEvent) => { event.preventDefault(); go(text, state); }} className="mb-3 grid gap-2.5 sm:grid-cols-[1fr_auto] sm:items-end"><TextField label="Agency, ABN, or name or email of the owner" type="search" value={text} onChange={(event) => setText(event.target.value)} /><Button type="submit" className="min-h-12">Search</Button></form>
                <div role="group" aria-label="Show" className="mb-4 flex flex-wrap gap-2">{states.map(([key, label]) => <button key={key} type="button" aria-pressed={state === key} onClick={() => go(text, key)} className={`min-h-11 rounded-pill border px-4 font-medium ${state === key ? 'border-action bg-action text-white' : 'border-line-strong hover:bg-canvas'}`}>{label} <span className={state === key ? '' : 'text-ink-soft'}>{formatNumber(key === '' ? total : (counts[key] ?? 0))}</span></button>)}</div>
                <DataTable caption="Agencies" rows={agencies} rowKey={(one) => one.id} empty={<Empty title="No agency found">Try a part of the name, or press All.</Empty>} columns={[
                    { key: 'name', label: 'Agency', cell: (one) => <span className="block"><strong className="font-semibold">{one.name}</strong><span className="block text-ink-soft">{one.abn ? `ABN ${abn(one.abn)}` : 'No ABN yet'}</span></span> },
                    { key: 'owner', label: 'Owner', cell: (one) => <Link href={`/admin/people/${one.owner.id}`} prefetch className="inline-flex min-h-11 flex-col justify-center text-action-dark hover:underline wrap-anywhere">{one.owner.name}<span className="font-normal text-ink-soft">{one.owner.email}</span></Link> },
                    { key: 'state', label: 'State', cell: (one) => <span className="inline-flex flex-wrap items-center justify-end gap-2 md:justify-start"><Badge tone={words[one.status]?.[1] ?? 'plain'}>{words[one.status]?.[0] ?? one.status}</Badge>{one.check && <ButtonLink href={`/admin/approvals/${one.check}`} className="px-4">Approve</ButtonLink>}</span> },
                    { key: 'people', label: 'Team', cell: (one) => formatNumber(one.people), right: true }, { key: 'homes', label: 'Homes on the site', cell: (one) => formatNumber(one.homes), right: true }, { key: 'joined', label: 'Joined', cell: (one) => formatDateTime(one.joinedAt).split(',')[0] },
                ]} />
                {(older || newer) && <div className="mt-4 flex justify-between gap-3">{newer ? <ButtonLink look="line" href={newer}>Newer</ButtonLink> : <span />}{older && <ButtonLink look="line" href={older}>Older</ButtonLink>}</div>}
            </Card>
        </>
    );
}

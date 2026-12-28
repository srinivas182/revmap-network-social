import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft } from '@/ui/icons';
import { useState } from 'react';
import { formatMoney, formatWholeDay } from '@/lib/format';
import { Pair } from '@/pages/payouts/parts';
import { Button, ButtonLink } from '@/ui/button';
import { Card, Notice, PageTitle } from '@/ui/card';
import { TextField } from '@/ui/field';
import { ReasonDialog } from '@/ui/reason-dialog';
import { Cover } from './parts';

type Page = { name?: string; cause: string; aim: string | null; goal: number | null; suburb: string | null; give?: string | null; picture: string | null };
type Props = { group: { id: number; name: string; legal: string; abn: string; status: string; slug: string; raised: number; reason: string | null }; draft: Page | null; page: Page | null; isMine: boolean; managers: { name: string | null; email: string; invited: boolean; since: string | null }[] };

export default function CheckGroup({ group, draft, page, isMine, managers }: Props) {
    const form = useForm({ reason: '' });
    const [stopping, setStopping] = useState(false);
    const stopped = group.status === 'stopped';
    const send = (ok: boolean) => { form.transform((now) => ({ ...now, ok })); form.post(`/admin/groups/${group.id}`); };
    return (
        <>
            <Head title={group.name} />
            <Link href="/admin/groups" className="mb-2 inline-flex min-h-11 items-center gap-2 font-medium text-action-dark hover:underline"><ArrowLeft size={18} aria-hidden />Groups</Link>
            <PageTitle title={group.name} actions={group.status === 'live' ? <ButtonLink href={`/groups/${group.slug}`} look="line">See the page</ButtonLink> : undefined}>{group.legal}, ABN {group.abn}</PageTitle>
            <div className="grid gap-4 lg:grid-cols-[1.4fr_1fr] lg:items-start lg:gap-5">
                <div className="grid min-w-0 gap-4 lg:gap-5">
                    {draft && <Card title={page ? 'They want to change it to this' : 'May the public see this?'}><Look page={draft} /><p className="mt-4 text-ink-soft">Look for: is it true, is it kind, are there children in the photo, does it promise money or say that gifts are tax deductible?</p>{isMine ? <div className="mt-4"><Notice>You belong to this group. Another person must look.</Notice></div> : <div className="mt-4 grid gap-3"><TextField required label="What must they change?" help="Only when you say no. They read it." maxLength={300} value={form.data.reason} onChange={(event) => form.setData('reason', event.target.value)} error={form.errors.reason} /><div className="grid grid-cols-2 gap-2.5"><Button look="line" busy={form.processing} onClick={() => send(false)}>Ask for a change</Button><Button busy={form.processing} onClick={() => send(true)}>Make it live</Button></div></div>}</Card>}
                    {page && <Card title="What people see now"><Look page={page} /></Card>}
                    {!draft && !page && <Card title="No page yet"><p>The managers have not sent it.</p></Card>}
                </div>
                <div className="grid min-w-0 gap-4 lg:gap-5">
                    <Card title="Managers"><ul>{managers.map((one) => <li key={one.email} className="border-t border-line py-2.5 first:border-0"><strong className="block font-semibold">{one.name ?? one.email}</strong><span className="text-sm text-ink-soft wrap-anywhere">{one.invited ? 'Invited' : `${one.email}${one.since ? `, since ${formatWholeDay(one.since)}` : ''}`}</span></li>)}</ul></Card>
                    <Card title="Money"><dl><Pair name="Raised">{formatMoney(group.raised)}</Pair></dl></Card>
                    <Card title={stopped ? 'This group is stopped' : 'Something is wrong?'}><p>{stopped ? group.reason : 'Stopping hides the page at once. Its rewards wait until a person looks.'}</p><Button look={stopped ? 'line' : 'danger'} className="mt-4 w-full" onClick={() => setStopping(true)}>{stopped ? 'Let it go on' : 'Stop this group'}</Button></Card>
                </div>
            </div>
            <ReasonDialog title={stopping ? (stopped ? 'Let it go on' : 'Stop this group') : null} text={stopped ? 'The page is there again.' : 'The managers read your reason.'} action={`/admin/groups/${group.id}/stop`} data={{ stop: stopped ? '0' : '1' }} danger={!stopped} onClose={() => setStopping(false)} />
        </>
    );
}

const Look = ({ page }: { page: Page }) => <div className="grid gap-4 sm:grid-cols-[1fr_1.4fr]"><Cover picture={page.picture} name="" className="aspect-3/2 rounded-control" /><div>{page.name && <p className="text-lg font-semibold">{page.name}</p>}<p className="text-ink-soft">{[page.suburb, page.aim && `for ${page.aim}`, page.goal && `goal ${formatMoney(page.goal)}`].filter(Boolean).join(', ')}</p><p className="mt-2 whitespace-pre-line">{page.cause}</p>{page.give && <p className="mt-2 wrap-anywhere">Gifts go to: {page.give}</p>}</div></div>;

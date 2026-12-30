import { Head, Link, router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { formatNumber } from '@/lib/format';
import { Button } from '@/ui/button';
import { Badge, Card, Empty, PageTitle } from '@/ui/card';
import { DataTable } from '@/ui/data-table';
import { Dialog } from '@/ui/dialog';
import { TextField } from '@/ui/field';
import { Users } from '@/ui/icons';
import { PageNumbers } from '@/ui/page-numbers';

type Agent = { id: number; name: string; email: string; code: string | null; agency: string | null; least: number; rate: number; own: boolean };
type Props = { search: string; page: number; pages: number; found: number; usual: number; most: number; agents: Agent[] };

/** SRE sets the lowest percentage of each agent for a seller. The agent can go higher, never lower. */
export default function LeadValues({ search, page, pages, found, usual, most, agents }: Props) {
    const [text, setText] = useState(search);
    const [open, setOpen] = useState<Agent | null>(null);
    const go = (change: Record<string, string | number>) => router.get('/admin/lead-values', Object.fromEntries(Object.entries({ search, ...change }).filter(([, value]) => value !== '').map(([key, value]) => [key, String(value)])), { preserveState: true, preserveScroll: true });
    return (
        <>
            <Head title="Seller lead value" />
            <PageTitle title="Seller lead value">The percent of the sold price that an agent pays for a seller who was sent to them. The usual lowest is {usual / 100}%. You can set another one for an agent, and the agent can go higher.</PageTitle>
            <Card>
                <form onSubmit={(event) => { event.preventDefault(); go({ search: text }); }} className="mb-4 grid gap-2.5 sm:grid-cols-[1fr_auto] sm:items-end"><TextField label="Agent" type="search" placeholder="Name, email or member code" value={text} onChange={(event) => setText(event.target.value)} /><Button type="submit" className="min-h-12">Search</Button></form>
                <p role="status" className="mb-2 text-ink-soft">{formatNumber(found)} {found === 1 ? 'agent' : 'agents'}</p>
                <DataTable caption="Agents" rows={agents} rowKey={(one) => one.id} empty={<Empty title="Nobody found" icon={Users}>Try part of the name.</Empty>} columns={[
                    { key: 'name', label: 'Agent', cell: (one) => <Link href={`/admin/people/${one.id}`} className="font-semibold text-action-dark hover:underline">{one.name}<span className="block text-sm font-normal text-ink-soft">{[one.code, one.agency].filter(Boolean).join(', ')}</span></Link> },
                    { key: 'least', label: 'Lowest, from SRE', right: true, cell: (one) => <span>{one.least / 100}% {!one.own && <Badge>Usual</Badge>}</span> },
                    { key: 'rate', label: 'What the agent pays', right: true, cell: (one) => <strong>{one.rate / 100}%</strong> },
                    { key: 'do', label: '', right: true, cell: (one) => <Button look="line" className="px-4" onClick={() => setOpen(one)}>Change</Button> },
                ]} />
                <PageNumbers page={page} pages={pages} go={(to) => go({ page: to })} />
            </Card>
            <Dialog title={open?.name ?? ''} open={open !== null} onClose={() => setOpen(null)}>{open && <Change key={open.id} one={open} {...{ usual, most }} done={() => setOpen(null)} />}</Dialog>
        </>
    );
}

function Change({ one, usual, most, done }: { one: Agent; usual: number; most: number; done: () => void }) {
    const form = useForm({ least: one.own ? String(one.least / 100) : '' });
    return (
        <form noValidate className="space-y-4" onSubmit={(event) => { event.preventDefault(); form.transform((data) => ({ least: data.least.trim().replace(',', '.') || null })); form.put(`/admin/lead-values/${one.id}`, { preserveScroll: true, onSuccess: done }); }}>
            <TextField label="Lowest, % of the sold price" inputMode="decimal" placeholder={String(usual / 100)} help={`Empty means the usual ${usual / 100}%. At most ${most / 100}%.`} value={form.data.least} onChange={(event) => form.setData('least', event.target.value)} error={form.errors.least} />
            <p className="text-ink-soft">An agent who pays less is lifted to the new lowest. Leads that were accepted already keep their percentage.</p>
            <Button type="submit" busy={form.processing} className="w-full">Save</Button>
        </form>
    );
}

import { Head, Link, useForm } from '@inertiajs/react';
import { Download, Plus } from 'lucide-react';
import { useState } from 'react';
import { formatMoney, formatNumber } from '@/lib/format';
import { Button, ButtonLink } from '@/ui/button';
import { Badge, Card, Empty, PageTitle } from '@/ui/card';
import { RankBars } from '@/ui/charts';
import { DataTable } from '@/ui/data-table';
import { Dialog } from '@/ui/dialog';
import { TextField } from '@/ui/field';
import { KpiGrid } from '@/ui/kpi';
import { TextArea } from '@/ui/text-area';

type Row = { id: number; name: string; status: string; waits: boolean; managers: number; supporters: number; raised: number };
type Props = { groups: Row[]; numbers: { live: number; waits: number; supporters: number; raised: number }; gifts: { homes: number; given: number; pending: number; chosen: number } };

export default function AdminGroups({ groups, numbers, gifts }: Props) {
    const [adding, setAdding] = useState(false);
    const top = [...groups].filter((one) => one.raised > 0).sort((a, b) => b.raised - a.raised).slice(0, 8);
    return (
        <>
            <Head title="Groups" />
            <PageTitle title="Community groups" actions={<><ButtonLink href="/groups" look="line">See the public page</ButtonLink><Button onClick={() => setAdding(true)}><Plus size={18} aria-hidden />Add a charity</Button></>}>SRE looks at each page before the public does.</PageTitle>
            <KpiGrid items={[{ label: 'Live', value: formatNumber(numbers.live), note: 'With a public page', tone: 'plain' }, { label: 'To look at', value: formatNumber(numbers.waits), note: numbers.waits > 0 ? 'Pages wait for you' : 'Nothing waits', tone: numbers.waits > 0 ? 'warn' : 'good' }, { label: 'Raised', value: formatMoney(numbers.raised), note: 'By all groups', tone: 'good' }, { label: 'Supporters', value: formatNumber(numbers.supporters), note: 'Share for a group', tone: 'plain' }]} />
            <div className="grid gap-4 lg:grid-cols-[1.7fr_1fr] lg:items-start lg:gap-5">
                <Card><DataTable caption="Groups" rows={groups} rowKey={(one) => one.id} empty={<Empty title="No groups yet">A group comes here after its check under People.</Empty>} columns={[
                    { key: 'name', label: 'Group', cell: (one) => <Link href={`/admin/groups/${one.id}`} className="inline-flex min-h-11 items-center font-semibold text-action-dark hover:underline">{one.name}</Link> }, { key: 'state', label: 'Now', cell: (one) => <Badge tone={one.waits ? 'warn' : one.status === 'live' ? 'good' : one.status === 'stopped' ? 'bad' : 'plain'}>{one.waits ? 'Look at it' : one.status === 'live' ? 'Live' : one.status === 'stopped' ? 'Stopped' : 'No page yet'}</Badge> },
                    { key: 'managers', label: 'Managers', right: true, cell: (one) => formatNumber(one.managers) }, { key: 'supporters', label: 'Supporters', right: true, cell: (one) => formatNumber(one.supporters) }, { key: 'raised', label: 'Raised', right: true, cell: (one) => formatMoney(one.raised) },
                ]} /></Card>
                <div className="grid min-w-0 gap-4 lg:gap-5">
                <Card title="Raised most" note="in dollars">{top.length > 0 ? <RankBars items={top.map((one) => ({ label: one.name, value: Math.round(one.raised / 100) }))} /> : <p className="text-ink-soft">Nothing yet.</p>}</Card>
                <Card title="From sold homes"><dl className="grid grid-cols-[1fr_auto] gap-x-4 gap-y-2"><dt>Given, {gifts.homes === 1 ? '1 home' : `${formatNumber(gifts.homes)} homes`}</dt><dd className="text-right font-semibold">{formatMoney(gifts.given)}</dd><dt>Sold, on its way</dt><dd className="text-right font-semibold">{formatMoney(gifts.pending)}</dd><dt>For sale, a group is picked</dt><dd className="text-right font-semibold">{formatNumber(gifts.chosen)}</dd></dl><a href="/admin/groups/gifts" className="mt-4 flex min-h-11 items-center justify-center gap-2 rounded-control border border-line-strong px-5 font-semibold hover:bg-canvas"><Download size={18} aria-hidden />Download</a></Card>
                </div>
            </div>
            <Dialog title="Add a charity" open={adding} onClose={() => setAdding(false)}><Add /></Dialog>
        </>
    );
}

function Add() {
    const form = useForm({ legal: '', abn: '', name: '', cause: '', aim: '', suburb: '', give: '', first: '', second: '' });
    const text = (key: keyof typeof form.data) => ({ value: form.data[key], error: form.errors[key], onChange: (event: { target: { value: string } }) => form.setData(key, event.target.value) });
    return (
        <form className="grid grid-cols-1 gap-4" onSubmit={(event) => { event.preventDefault(); form.post('/admin/groups'); }}>
            <p>Two people from the charity get an invitation. The public sees nothing before they both say yes and you look at the page.</p>
            <div className="grid gap-4 sm:grid-cols-2"><TextField label="ABN" required inputMode="numeric" {...text('abn')} /><TextField label="Legal name" required {...text('legal')} /></div>
            <TextField label="Name people know" required {...text('name')} />
            <TextArea label="What it does" required rows={4} {...text('cause')} />
            <div className="grid gap-4 sm:grid-cols-2"><TextField label="Raising money for" maxLength={80} {...text('aim')} /><TextField label="Suburb" maxLength={80} {...text('suburb')} /></div>
            <TextField label="Its own page for gifts" type="url" placeholder="https://" {...text('give')} />
            <div className="grid gap-4 sm:grid-cols-2"><TextField label="Email, first manager" type="email" required {...text('first')} /><TextField label="Email, second manager" type="email" required {...text('second')} /></div>
            <Button type="submit" busy={form.processing}>Add and invite</Button>
        </form>
    );
}

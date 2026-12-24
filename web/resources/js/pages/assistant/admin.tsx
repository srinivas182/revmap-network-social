import { Head, Link, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { formatDay, formatNumber } from '@/lib/format';
import { Button, ButtonLink } from '@/ui/button';
import { Badge, Card, Empty, Notice, PageTitle } from '@/ui/card';
import { ColumnChart, RankBars } from '@/ui/charts';
import { DataTable } from '@/ui/data-table';
import { Dialog } from '@/ui/dialog';
import { TextField } from '@/ui/field';
import { KpiGrid } from '@/ui/kpi';

type Purse = { id: number; name: string; agency: boolean; free: number; extra: number; used: number; asked: boolean };
type Props = { ready: boolean; audience: string; credits: number; done: number; returned: number; tokens: number; purses: Purse[]; tasks: { label: string; value: number; cost: number }[]; days: { at: string; total: number }[]; free: { agency: number; person: number } };

export default function AiAdmin({ ready, audience, credits, done, returned, tokens, purses, tasks, days, free }: Props) {
    const [giving, setGiving] = useState<Purse | null>(null);
    const failed = done + returned === 0 ? 0 : Math.round((returned / (done + returned)) * 100);
    return (
        <>
            <Head title="AI and credits" />
            <PageTitle title="AI and credits" actions={<ButtonLink look="line" href="/admin/ai/answers">What people ask</ButtonLink>}>Free each month: {free.agency} for an agency, {free.person} for an agent alone. <Link href="/admin/modules" className="inline-flex min-h-11 items-center font-medium text-action-dark underline">Change this</Link></PageTitle>
            {!ready && <div className="mb-4"><Notice tone="warn">Add the Anthropic key in Integrations. Until then, people get a simple draft without AI.</Notice></div>}
            <KpiGrid items={[
                { label: 'AI tools', value: ready ? audience : 'Not ready', note: 'Who can use them', tone: ready ? 'plain' : 'warn' },
                { label: 'Texts written', value: formatNumber(done), note: 'This month', tone: 'plain', trend: days.map((day) => day.total) },
                { label: 'Credits used', value: formatNumber(credits), note: 'This month', tone: 'plain' },
                { label: 'Did not work', value: `${failed}%`, note: 'Credits were given back', tone: failed > 5 ? 'warn' : 'good' },
                { label: 'AI tokens', value: formatNumber(tokens), note: 'What Anthropic charges for', tone: 'plain' },
            ]} />
            <div className="grid gap-4 lg:grid-cols-[1.6fr_1fr] lg:items-start lg:gap-5">
                <Card title="Who has credits"><DataTable caption="Credits by member" rows={purses} rowKey={(one) => one.id} empty={<Empty title="Nobody has used AI yet">Members appear here after their first use.</Empty>} columns={[
                    { key: 'name', label: 'Name', cell: (one) => <>{one.name}{one.asked && <span className="ml-2"><Badge tone="info">Asked for more</Badge></span>}<span className="block font-normal text-ink-soft">{one.agency ? 'Agency' : 'Agent alone'}</span></> },
                    { key: 'used', label: 'Used', right: true, cell: (one) => formatNumber(one.used) }, { key: 'free', label: 'Free left', right: true, cell: (one) => formatNumber(one.free) }, { key: 'extra', label: 'Extra', right: true, cell: (one) => formatNumber(one.extra) },
                    { key: 'do', label: 'Change', cell: (one) => <Button look="line" className="px-3.5" aria-label={`Add credits for ${one.name}`} onClick={() => setGiving(one)}>Add</Button> },
                ]} /></Card>
                <div className="grid min-w-0 gap-4 lg:gap-5">
                    <Card title="Texts written" note="last 14 days"><ColumnChart title="Texts written each day" name="Texts" labels={days.map((day) => formatDay(day.at))} values={days.map((day) => day.total)} /></Card>
                    <Card title="By task" note="this month"><RankBars items={tasks} /></Card>
                </div>
            </div>
            <Dialog title={giving ? `Add credits for ${giving.name}` : ''} open={giving !== null} onClose={() => setGiving(null)}>{giving && <Give key={giving.id} purse={giving} done={() => setGiving(null)} />}</Dialog>
        </>
    );
}

function Give({ purse, done }: { purse: Purse; done: () => void }) {
    const form = useForm({ credits: '100', reason: '' });
    return <form className="space-y-4" onSubmit={(event) => { event.preventDefault(); form.post(`/admin/ai/${purse.id}`, { preserveScroll: true, onSuccess: done }); }}><TextField label="Credits" inputMode="numeric" required value={form.data.credits} onChange={(event) => form.setData('credits', event.target.value.replace(/\D/g, ''))} error={form.errors.credits} /><TextField label="Why?" help="Kept in the history." required value={form.data.reason} onChange={(event) => form.setData('reason', event.target.value)} error={form.errors.reason} /><Button type="submit" busy={form.processing} className="w-full">Add credits</Button></form>;
}

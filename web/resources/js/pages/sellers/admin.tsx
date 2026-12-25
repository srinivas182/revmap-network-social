import { Head, Link, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { formatDate, formatDateTime, formatNumber } from '@/lib/format';
import { Button } from '@/ui/button';
import { Badge, Card, Empty, PageTitle } from '@/ui/card';
import { DataTable } from '@/ui/data-table';
import { Dialog } from '@/ui/dialog';
import { TextField, Toggle } from '@/ui/field';
import { KpiGrid } from '@/ui/kpi';
import { TextArea } from '@/ui/text-area';

type Proof = { id: number; address: string; name: string; status: string; at: string };
type State = { state: string; isOpen: boolean; before: string[]; later: string[]; link: string | null; lawyer: string | null; lawyerOn: string | null; version: number };
type Props = { proofs: Proof[]; numbers: Record<'waiting' | 'cards' | 'alone' | 'agent' | 'follow' | 'reports', number>; steps: Record<string, number>; states: State[] };

export default function AdminSellers({ proofs, numbers, steps, states }: Props) {
    const [open, setOpen] = useState<State | null>(null);
    const way: [string, number][] = [['Cards', steps.cards ?? 0], ['Papers checked', steps.proved ?? 0], ['Asked agents', steps.asked ?? 0], ['Got an answer', steps.answered ?? 0], ['Chose a way', steps.chosen ?? 0]];
    const most = Math.max(1, ...way.map(([, value]) => value));
    return (
        <>
            <Head title="Sellers" />
            <PageTitle title="Sellers">Papers of owners, and where people may sell without an agent.</PageTitle>
            <KpiGrid items={[{ label: 'Papers to check', value: formatNumber(numbers.waiting), note: numbers.waiting > 0 ? 'The oldest first' : 'Nothing waits', tone: numbers.waiting > 0 ? 'warn' : 'good' }, { label: 'With an agent', value: formatNumber(numbers.agent), note: 'Chosen here', tone: 'plain' }, { label: 'By themselves', value: formatNumber(numbers.alone), note: 'Without an agent', tone: 'plain' }, { label: 'Follow a home', value: formatNumber(numbers.follow), note: `${formatNumber(numbers.reports)} ${numbers.reports === 1 ? 'report' : 'reports'} last week`, tone: 'plain' }]} />
            <div className="grid gap-4 lg:grid-cols-[1.6fr_1fr] lg:items-start lg:gap-5">
                <Card title="Papers"><DataTable caption="Papers of owners" rows={proofs} rowKey={(one) => one.id} empty={<Empty title="No papers yet">They come here when an owner sends them.</Empty>} columns={[{ key: 'home', label: 'Home', cell: (one) => <Link href={`/admin/sellers/proofs/${one.id}`} className="inline-flex min-h-11 items-center font-semibold text-action-dark hover:underline">{one.address}</Link> }, { key: 'name', label: 'Owner', cell: (one) => one.name }, { key: 'state', label: 'Now', cell: (one) => <Badge tone={one.status === 'waiting' ? 'warn' : one.status === 'ok' ? 'good' : 'plain'}>{one.status === 'waiting' ? 'Check it' : one.status === 'ok' ? 'Checked' : 'Asked again'}</Badge> }, { key: 'at', label: 'Sent', cell: (one) => formatDateTime(one.at) }]} /></Card>
                <div className="grid min-w-0 gap-4 lg:gap-5">
                    <Card title="From card to sale"><ol className="grid gap-2.5">{way.map(([label, value]) => <li key={label} className="grid grid-cols-[8.5rem_1fr_2.5rem] items-center gap-3"><span>{label}</span><span aria-hidden className="h-5 rounded-pill bg-canvas"><span className="block h-full rounded-pill bg-action" style={{ width: value === 0 ? 0 : `${Math.max(5, (value / most) * 100)}%` }} /></span><strong className="text-right">{formatNumber(value)}</strong></li>)}</ol></Card>
                    <Card title="Selling without an agent"><ul>{states.map((one) => <li key={one.state}><button type="button" onClick={() => setOpen(one)} className="flex min-h-13 w-full items-center gap-3 border-t border-line py-2 text-left hover:text-action-dark"><strong className="w-12 font-semibold">{one.state}</strong><span className="min-w-0 flex-1 truncate text-ink-soft">{one.lawyer ? `${one.lawyer}, ${one.lawyerOn ? formatDate(one.lawyerOn) : ''}` : 'No lawyer has read it'}</span><Badge tone={one.isOpen ? 'good' : 'plain'}>{one.isOpen ? 'Open' : 'Closed'}</Badge></button></li>)}</ul></Card>
                </div>
            </div>
            <Dialog title={open ? `Steps for ${open.state}` : ''} open={open !== null} onClose={() => setOpen(null)}>{open && <Rule key={open.state} rule={open} done={() => setOpen(null)} />}</Dialog>
        </>
    );
}

function Rule({ rule, done }: { rule: State; done: () => void }) {
    const form = useForm({ is_open: rule.isOpen, before: rule.before.join('\n'), later: rule.later.join('\n'), link: rule.link ?? '', lawyer: rule.lawyer ?? '', lawyer_on: rule.lawyerOn ?? '' });
    const { data } = form;
    const errors = form.errors as Record<string, string>;
    const lines = (words: string) => words.split('\n').map((one) => one.trim()).filter(Boolean);
    return (
        <form className="grid max-h-[75dvh] grid-cols-1 gap-4 overflow-y-auto px-1" onSubmit={(event) => { event.preventDefault(); form.transform((now) => ({ ...now, before: lines(now.before), later: lines(now.later), link: now.link || null, lawyer: now.lawyer || null, lawyer_on: now.lawyer_on || null }) as never); form.put(`/admin/sellers/states/${rule.state}`, { preserveScroll: true, onSuccess: done }); }}>
            <TextArea label="Before people see the home" rows={5} help="One step on each line. The owner ticks each one." value={data.before} onChange={(event) => form.setData('before', event.target.value)} error={errors.before ?? errors['before.0']} />
            <TextArea label="Later" rows={4} help="One on each line." value={data.later} onChange={(event) => form.setData('later', event.target.value)} error={errors.later} />
            <TextField label="Page of the state" type="url" placeholder="https://" value={data.link} onChange={(event) => form.setData('link', event.target.value)} error={errors.link} />
            <div className="grid gap-4 sm:grid-cols-2"><TextField label="Lawyer who read it" value={data.lawyer} onChange={(event) => form.setData('lawyer', event.target.value)} error={errors.lawyer} /><TextField label="On" type="date" value={data.lawyer_on} onChange={(event) => form.setData('lawyer_on', event.target.value)} error={errors.lawyer_on} /></div>
            <div className="flex min-h-11 items-center justify-between gap-3"><span className="font-medium">Open in {rule.state}</span><Toggle on={data.is_open} label={`Open in ${rule.state}`} onChange={(on) => form.setData('is_open', on)} /></div>
            <Button type="submit" busy={form.processing}>Save</Button>
            <p className="text-sm text-ink-soft">New steps ask every owner in {rule.state} to read and tick again before they go live.</p>
        </form>
    );
}

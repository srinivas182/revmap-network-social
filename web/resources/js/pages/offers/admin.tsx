import { Head, router, useForm } from '@inertiajs/react';
import { FileDown } from '@/ui/icons';
import { useState } from 'react';
import { formatDay, formatMoney, formatNumber } from '@/lib/format';
import { Button, ButtonLink } from '@/ui/button';
import { Badge, Card, Empty, Notice, PageTitle } from '@/ui/card';
import { ColumnChart } from '@/ui/charts';
import { DataTable } from '@/ui/data-table';
import { Dialog } from '@/ui/dialog';
import { TextField, Toggle } from '@/ui/field';
import { KpiGrid } from '@/ui/kpi';
import { stages, when, type Stage } from './parts';

type Flagged = { id: number; round: number; address: string; name: string; price: number; flag: string; at: string };
type Props = { ready: boolean; flagged: Flagged[]; numbers: { open: number; offers: number; agreed: number; signed: number }; rounds: { id: number; address: string; stage: Stage; endsAt: string; count: number; best: number | null }[]; weeks: { at: string; total: number }[]; states: State[] };
type State = { state: string; open: boolean; best: boolean; note: string | null };

export default function AdminOffers({ ready, flagged, numbers, rounds, weeks, states }: Props) {
    const change = (one: State, with_: Partial<State>) => router.put(`/admin/offers/states/${one.state}`, { ...one, ...with_ }, { preserveScroll: true });
    const [looking, setLooking] = useState<Flagged | null>(null);
    return (
        <>
            <Head title="Offers" />
            <PageTitle title="Offers" actions={<ButtonLink href="/admin/modules?find=make%20an%20offer" look="line">Settings</ButtonLink>}>SRE does not take part in a sale. A person looks only when an offer may not be real, or for a dispute.</PageTitle>
            {!ready && <div className="mb-4"><Notice tone="warn">Nobody can offer yet. Turn on Make an offer, and type the name of the lawyer in Settings.</Notice></div>}
            <KpiGrid items={[{ label: 'Homes with offers open', value: formatNumber(numbers.open), note: 'Now', tone: 'plain' }, { label: 'Offers', value: formatNumber(numbers.offers), note: 'In 30 days', tone: 'plain' }, { label: 'Seller said yes', value: formatNumber(numbers.agreed), note: 'In 30 days', tone: 'good' }, { label: 'To look at', value: formatNumber(flagged.length), note: flagged.length > 0 ? 'May not be real' : 'Nothing waits', tone: flagged.length > 0 ? 'warn' : 'good' }]} />
            <div className="grid gap-4 lg:grid-cols-[1.7fr_1fr] lg:items-start lg:gap-5">
                <div className="grid min-w-0 gap-4 lg:gap-5">
                    {flagged.length > 0 && <Card title="Is it real?"><ul>{flagged.map((one) => <li key={one.id} className="flex flex-wrap items-center gap-3 border-t border-line py-3 first:border-0 first:pt-0 last:pb-0"><div className="min-w-0 flex-1 basis-56"><p className="font-semibold">{formatMoney(one.price)} from {one.name}</p><p className="text-ink-soft">{one.address}. {one.flag}</p></div><Button className="max-sm:w-full sm:w-28" onClick={() => setLooking(one)}>Look</Button></li>)}</ul></Card>}
                    <Card><DataTable caption="Homes" rows={rounds} rowKey={(one) => one.id} empty={<Empty title="No offers yet">Agents open a home for offers from their Offers page.</Empty>} columns={[{ key: 'home', label: 'Home', cell: (one) => <span className="font-semibold">{one.address}</span> }, { key: 'now', label: 'Now', cell: (one) => <Badge tone={stages[one.stage].tone}>{stages[one.stage].label}</Badge> }, { key: 'end', label: 'Closes', cell: (one) => when(one.endsAt, 'Australia/Melbourne') }, { key: 'count', label: 'Offers', right: true, cell: (one) => formatNumber(one.count) }, { key: 'best', label: 'Highest', right: true, cell: (one) => (one.best === null ? 'None' : formatMoney(one.best)) }, { key: 'record', label: 'Record', right: true, cell: (one) => <a href={`/admin/offers/${one.id}/record`} aria-label={`Record of ${one.address}`} className="inline-flex min-h-11 items-center gap-2 font-medium text-action-dark hover:underline"><FileDown size={18} aria-hidden />PDF</a> }]} /></Card>
                </div>
                <div className="grid min-w-0 gap-4 lg:gap-5">
                <Card title="Offers each week"><ColumnChart title="Offers each week" name="Offers" height={190} labels={weeks.map((one) => formatDay(one.at))} values={weeks.map((one) => one.total)} /></Card>
                <Card title="Rules by state"><p className="mb-3 text-ink-soft">For homes that open from now on.</p><div className="grid grid-cols-[1fr_auto_auto] items-center gap-x-4 border-b border-line pb-1.5 text-sm text-ink-soft"><span>State</span><span>Open</span><span>Highest price</span></div><ul>{states.map((one) => <li key={one.state} className="grid grid-cols-[1fr_auto_auto] items-center gap-x-4 border-b border-line py-1 last:border-0"><span className="font-semibold">{one.state}</span><Toggle on={one.open} label={`Offers in ${one.state}`} onChange={(on) => change(one, { open: on })} /><span className="w-22 text-center"><Toggle on={one.best} label={`Buyers in ${one.state} may see the highest price`} onChange={(on) => change(one, { best: on })} /></span></li>)}</ul></Card>
                </div>
            </div>
            <Dialog title="Is this offer real?" open={looking !== null} onClose={() => setLooking(null)}>{looking && <Look key={looking.id} one={looking} done={() => setLooking(null)} />}</Dialog>
        </>
    );
}

function Look({ one, done }: { one: Flagged; done: () => void }) {
    const form = useForm({ reason: '' });
    const send = (ok: boolean) => { form.transform((all) => ({ ...all, ok })); form.post(`/admin/offers/check/${one.id}`, { preserveScroll: true, onSuccess: done }); };
    return <div className="grid gap-4"><p>{formatMoney(one.price)} from {one.name} for {one.address}. {one.flag} Families share a computer too, so call before you decide.</p><TextField required label="What did you find?" help="Kept in the record." maxLength={300} value={form.data.reason} onChange={(event) => form.setData('reason', event.target.value)} error={form.errors.reason} /><div className="grid grid-cols-2 gap-2.5"><Button look="danger" busy={form.processing} onClick={() => send(false)}>Take it out</Button><Button busy={form.processing} onClick={() => send(true)}>It is real</Button></div></div>;
}

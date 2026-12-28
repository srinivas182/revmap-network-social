import { Head, Link, router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { formatDate, formatDateTime, formatMoney } from '@/lib/format';
import { Button } from '@/ui/button';
import { Badge, Card, Empty, Notice, PageTitle } from '@/ui/card';
import { Dialog } from '@/ui/dialog';
import { Check, RefreshCw } from '@/ui/icons';

type One = { plan: { name: string; summary: string | null; points: string[] }; status: 'trial' | 'active' | 'late' | 'over'; label: string; cycle: 'month' | 'year'; stops: boolean; until: string; left: number; trial: number; month: number; year: number; next: number | null; later: { after: number; month: number; year: number } | null; payments: { id: number; number: string | null; total: number; at: string }[] };
type Props = { isOpen: boolean; isCovered: boolean; agency: string | null; grace: number; one: One | null };
const tone = { trial: 'info', active: 'good', late: 'warn', over: 'bad' } as const;

/** What it costs, until when it runs, and how to stop. */
export default function MySubscription({ isOpen, isCovered, agency, grace, one }: Props) {
    const [cycle, setCycle] = useState<'month' | 'year'>(one?.cycle ?? 'month');
    const [stopping, setStopping] = useState(false);
    const form = useForm({ cycle });
    const errors = form.errors as Record<string, string | undefined>;
    if (one === null) return <><Head title="Subscription" /><PageTitle title="Subscription" /><Card><Empty title={isCovered ? 'Your agency pays' : 'Nothing to pay'} icon={RefreshCw}>{isCovered ? `${agency ?? 'Your agency'} has the subscription, so you pay nothing.` : 'Your role needs no subscription now.'}</Empty></Card></>;
    const save = Math.round(100 - (one.year * 100) / (one.month * 12));
    const share = one.status === 'trial' && one.trial > 0 ? Math.min(100, Math.round((one.left * 100) / one.trial)) : null;
    const pay = () => { form.transform(() => ({ cycle })); form.post('/subscription'); };
    return (
        <>
            <Head title="Subscription" />
            <PageTitle title="Subscription">{one.plan.name}. {one.plan.summary}</PageTitle>
            {one.status === 'late' && <div className="mb-4"><Notice tone="warn"><strong className="block">Your card did not work</strong>Please pay within {grace} days. Until then everything works as before.</Notice></div>}
            {one.status === 'over' && <div className="mb-4"><Notice tone="warn"><strong className="block">Nothing is paid now</strong>Your homes stay on the site. To publish a new home, choose monthly or yearly.</Notice></div>}
            <div className="grid gap-4 *:min-w-0 lg:grid-cols-[1fr_1.4fr] lg:items-start lg:gap-5">
                <Card title="Now">
                    <div className="flex items-center justify-between gap-3"><p className="text-3xl font-bold">{one.left} {one.left === 1 ? 'day' : 'days'}</p><Badge tone={tone[one.status]}>{one.stops ? 'Stops' : one.label}</Badge></div>
                    <p className="mt-1 text-ink-soft">{one.status === 'trial' ? 'free, until' : one.status === 'over' ? 'It ended on' : one.stops ? 'It stops after' : 'paid until'} {formatDate(one.until)}</p>
                    {share !== null && <span aria-hidden className="mt-4 block h-2.5 overflow-hidden rounded-pill bg-line"><span className="block h-full rounded-pill bg-action" style={{ width: `${share}%` }} /></span>}
                    {one.next !== null && <p className="mt-4 border-t border-line pt-3">Next payment: <strong>{formatMoney(one.next)}</strong>, from the same card</p>}
                    {(one.status === 'active' || one.status === 'late') && <Button look="line" className="mt-4 w-full" onClick={() => (one.stops ? router.put('/subscription', { stops: false }, { preserveScroll: true }) : setStopping(true))}>{one.stops ? 'Go on after all' : 'Stop my subscription'}</Button>}
                    <ul className="mt-5 grid gap-2 border-t border-line pt-4">{one.plan.points.map((point) => <li key={point} className="flex gap-2.5"><Check size={20} aria-hidden className="shrink-0 text-good" />{point}</li>)}</ul>
                </Card>
                <Card title={one.status === 'active' ? 'Pay ahead, or change' : 'Choose how you pay'}>
                    <div role="radiogroup" aria-label="How you pay" className="grid gap-3 sm:grid-cols-2">{([['month', 'Monthly', one.month, 'each month'], ['year', 'Yearly', one.year, 'each year']] as const).map(([key, label, cents, words]) => (
                        <button key={key} type="button" role="radio" aria-checked={cycle === key} onClick={() => setCycle(key)} className="rounded-card border-2 border-line p-4 text-left aria-checked:border-action aria-checked:bg-action-soft">
                            <span className="flex min-h-7 items-center justify-between gap-2 font-semibold">{label}{key === 'year' && save > 0 && <Badge tone="good">Save {save}%</Badge>}</span>
                            <span className="mt-2 block text-3xl font-bold tabular-nums">{formatMoney(cents)}</span><span className="text-ink-soft">{words}, GST included</span>
                        </button>
                    ))}</div>
                    {one.later && <p className="mt-3 text-ink-soft">{one.later.after} days after your first payment it is {formatMoney(one.later.month)} each month, or {formatMoney(one.later.year)} each year.</p>}
                    <p className="mt-4">{one.left > 0 ? `You keep the ${one.left} days you have. The new ${cycle} starts after ${formatDate(one.until)}.` : `Your ${cycle} starts today.`} Then we take the next payment from the same card, until you stop it.</p>
                    {!isOpen && <div className="mt-4"><Notice tone="info">Paying online is not open yet. Nothing changes for you until it is.</Notice></div>}
                    {(errors.order ?? errors.cycle) && <p role="alert" className="mt-3 font-medium text-bad">{errors.order ?? errors.cycle}</p>}
                    <Button className="mt-4 min-h-13 w-full" disabled={!isOpen} busy={form.processing} busyText="Opening the payment page" onClick={pay}>Pay {formatMoney(cycle === 'year' ? one.year : one.month)}</Button>
                </Card>
            </div>
            <Card title="Payments" className="mt-4 lg:mt-5">{one.payments.length === 0 ? <p className="text-ink-soft">None yet.</p> : <ul>{one.payments.map((row) => <li key={row.id} className="flex flex-wrap items-center justify-between gap-3 border-t border-line py-3 first:border-0"><span><strong className="font-semibold">{formatMoney(row.total)}</strong><span className="block text-sm text-ink-soft">{formatDateTime(row.at)}</span></span><Link href={`/billing/${row.id}`} className="inline-flex min-h-11 items-center font-semibold text-action-dark hover:underline">Invoice {row.number}</Link></li>)}</ul>}</Card>
            <Dialog title="Stop your subscription?" open={stopping} onClose={() => setStopping(false)}><p>Everything works until {formatDate(one.until)}. After that you can publish no new homes. The homes that are on the site stay.</p><div className="mt-5 grid grid-cols-2 gap-2.5"><Button look="line" onClick={() => setStopping(false)}>Keep it</Button><Button look="danger" onClick={() => router.put('/subscription', { stops: true }, { preserveScroll: true, onSuccess: () => setStopping(false) })}>Stop it</Button></div></Dialog>
        </>
    );
}

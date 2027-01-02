import { Head, Link, router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { formatDate, formatDateTime, formatMoney } from '@/lib/format';
import { Button } from '@/ui/button';
import { Badge, Card, Empty, Notice, PageTitle } from '@/ui/card';
import { Dialog } from '@/ui/dialog';
import { Check, RefreshCw } from '@/ui/icons';

type One = { plan: { name: string; summary: string | null; points: string[] }; status: 'trial' | 'active' | 'late' | 'over'; label: string; cycle: 'month' | 'year'; stops: boolean; renews: boolean; until: string; left: number; trial: number; month: number; year: number; next: number | null; nextCycle: 'month' | 'year' | null; more: { pay: number; credit: number; from: string } | null; later: { after: number; month: number; year: number } | null; payments: { id: number; number: string | null; total: number; at: string }[] };
type Props = { isOpen: boolean; isCovered: boolean; isLocked: boolean; agency: string | null; grace: number; one: One | null };
const tone = { trial: 'info', active: 'good', late: 'warn', over: 'bad' } as const;

/** What it costs, until when it runs, and how to stop. */
export default function MySubscription({ isOpen, isCovered, isLocked, agency, grace, one }: Props) {
    const [cycle, setCycle] = useState<'month' | 'year'>(one?.more ? 'year' : (one?.cycle ?? 'month'));
    const [stopping, setStopping] = useState(false);
    const form = useForm({ cycle });
    const errors = form.errors as Record<string, string | undefined>;
    if (one === null) return <><Head title="Subscription" /><PageTitle title="Subscription" /><Card><Empty title={isLocked ? 'The subscription of your agency has ended' : isCovered ? 'Your agency pays' : 'Nothing to pay'} icon={RefreshCw}>{isLocked ? `Ask the owner of ${agency ?? 'your agency'} to start it again. Until then you can answer enquiries and messages, and look after visits and homes.` : isCovered ? `${agency ?? 'Your agency'} has the subscription, so you pay nothing.` : 'Your role needs no subscription now.'}</Empty></Card></>;
    const save = Math.round(100 - (one.year * 100) / (one.month * 12));
    const share = one.status === 'trial' && one.trial > 0 ? Math.min(100, Math.round((one.left * 100) / one.trial)) : null;
    const isNew = one.status === 'over' && one.payments.length === 0 && one.trial === 0;
    const pay = () => { form.transform(() => ({ cycle })); form.post('/subscription'); };
    return (
        <>
            <Head title="Subscription" />
            <PageTitle title="Subscription">{one.plan.name}. {one.plan.summary}</PageTitle>
            {one.status === 'late' && <div className="mb-4"><Notice tone="warn"><strong className="block">Your card did not work</strong>Please pay within {grace} days. Until then everything works as before.</Notice></div>}
            {one.status === 'over' && <div className="mb-4"><Notice tone="warn"><strong className="block">{isNew ? 'Choose how you pay to start' : 'Nothing is paid now'}</strong>{isNew ? 'You can answer enquiries and messages already.' : 'Your homes stay on the site, and you can answer enquiries and messages.'} {isLocked ? `Your dashboard and the other work pages open${isNew ? '' : ' again'}` : `New homes can go live${isNew ? '' : ' again'}`} when you choose monthly or yearly.</Notice></div>}
            <div className="grid gap-4 *:min-w-0 lg:grid-cols-[1fr_1.4fr] lg:items-start lg:gap-5">
                <Card title="Now">
                    <div className="flex items-center justify-between gap-3"><p className="text-3xl font-bold">{one.left} {one.left === 1 ? 'day' : 'days'}</p><Badge tone={tone[one.status]}>{one.stops ? 'Stops' : one.label}</Badge></div>
                    <p className="mt-1 text-ink-soft">{one.status === 'trial' ? `free, until ${formatDate(one.until)}` : isNew ? 'It starts on the day you pay.' : one.status === 'over' ? `It ended on ${formatDate(one.until)}` : `${one.stops ? 'It stops after' : 'paid until'} ${formatDate(one.until)}`}</p>
                    {one.status === 'trial' && <p className="mt-3"><strong>You can list homes in these days.</strong> After {formatDate(one.until)} a new home goes live only with a paid subscription. Homes that are on the site stay.</p>}
                    {share !== null && <span aria-hidden className="mt-4 block h-2.5 overflow-hidden rounded-pill bg-line"><span className="block h-full rounded-pill bg-action" style={{ width: `${share}%` }} /></span>}
                    {one.next !== null && <p className="mt-4 border-t border-line pt-3">Next payment: <strong>{formatMoney(one.next)}</strong>, from the same card{one.nextCycle === 'month' && ', and then each month'}</p>}
                    {one.status === 'active' && one.cycle === 'year' && !one.stops && <Button look="line" className="mt-4 w-full" onClick={() => router.put('/subscription/next', { cycle: one.nextCycle === 'month' ? 'year' : 'month' }, { preserveScroll: true })}>{one.nextCycle === 'month' ? 'Stay with yearly' : 'Change to monthly after this year'}</Button>}
                    {(one.status === 'active' || one.status === 'late') && <Button look="line" className="mt-4 w-full" onClick={() => (one.stops ? router.put('/subscription', { stops: false }, { preserveScroll: true }) : setStopping(true))}>{one.stops ? 'Go on after all' : 'Stop my subscription'}</Button>}
                    <ul className="mt-5 grid gap-2 border-t border-line pt-4">{one.plan.points.map((point) => <li key={point} className="flex gap-2.5"><Check size={20} aria-hidden className="shrink-0 text-good" />{point}</li>)}</ul>
                </Card>
                {one.renews && !one.more ? <Card title="It goes on by itself"><p>{one.next === null ? 'Nothing to pay now.' : <>On {formatDate(one.until)} we take <strong>{formatMoney(one.next)}</strong> from the same card. You need not do anything.</>}</p><p className="mt-3 text-ink-soft">You can change or stop it until that day. Every payment has an invoice below.</p></Card> : <Card title={one.more ? 'Change to yearly' : one.status === 'active' ? 'Go on after this' : 'Choose how you pay'}>
                    <div role="radiogroup" aria-label="How you pay" className="grid gap-3 sm:grid-cols-2">{([['month', 'Monthly', one.month, 'each month'], ['year', 'Yearly', one.year, 'each year']] as const).filter(([key]) => !(key === 'month' && one.status === 'active' && (one.cycle === 'year' || one.renews))).map(([key, label, cents, words]) => (
                        <button key={key} type="button" role="radio" aria-checked={cycle === key} onClick={() => setCycle(key)} className="rounded-card border-2 border-line p-4 text-left aria-checked:border-action aria-checked:bg-action-soft">
                            <span className="flex min-h-7 items-center justify-between gap-2 font-semibold">{label}{key === 'year' && save > 0 && <Badge tone="good">Save {save}%</Badge>}</span>
                            <span className="mt-2 block text-3xl font-bold tabular-nums">{formatMoney(cents)}</span><span className="text-ink-soft">{words}, GST included</span>
                        </button>
                    ))}</div>
                    {one.later && <p className="mt-3 text-ink-soft">{one.later.after} days after your first payment it is {formatMoney(one.later.month)} each month, or {formatMoney(one.later.year)} each year.</p>}
                    {one.more && cycle === 'year' ? <div className="mt-4"><dl className="rounded-control bg-canvas p-4">{([['One year', one.year], ['Days that you paid already', -one.more.credit], ['You pay now', one.more.pay]] as const).map(([label, cents], at) => <div key={label} className={`flex justify-between gap-4 ${at === 2 ? 'mt-2 border-t border-line pt-2 text-lg font-bold' : 'py-0.5'}`}><dt>{label}</dt><dd className="whitespace-nowrap tabular-nums">{cents < 0 ? `-${formatMoney(-cents)}` : formatMoney(cents)}</dd></div>)}</dl><p className="mt-3">Your year starts on {formatDate(one.more.from)}. Then we take one payment a year from the same card, until you stop it.</p></div> : <p className="mt-4">{one.left > 0 ? `You keep the ${one.left} days you have. The new ${cycle} starts after ${formatDate(one.until)}.` : `Your ${cycle} starts today.`} Then we take the next payment from the same card, until you stop it.</p>}
                    {!isOpen && <div className="mt-4"><Notice tone="info">Paying online is not open yet. Nothing changes for you until it is.</Notice></div>}
                    {(errors.order ?? errors.cycle) && <p role="alert" className="mt-3 font-medium text-bad">{errors.order ?? errors.cycle}</p>}
                    <Button className="mt-4 min-h-13 w-full" disabled={!isOpen} busy={form.processing} busyText="Opening the payment page" onClick={pay}>Pay {formatMoney(cycle === 'year' ? (one.more?.pay ?? one.year) : one.month)}</Button>
                </Card>}
            </div>
            <Card title="Payments" className="mt-4 lg:mt-5">{one.payments.length === 0 ? <p className="text-ink-soft">None yet.</p> : <ul>{one.payments.map((row) => <li key={row.id} className="flex flex-wrap items-center justify-between gap-3 border-t border-line py-3 first:border-0"><span><strong className="font-semibold">{formatMoney(row.total)}</strong><span className="block text-sm text-ink-soft">{formatDateTime(row.at)}</span></span><Link href={`/billing/${row.id}`} className="inline-flex min-h-11 items-center font-semibold text-action-dark hover:underline">Invoice {row.number}</Link></li>)}</ul>}</Card>
            <Dialog title="Stop your subscription?" open={stopping} onClose={() => setStopping(false)}><p>Everything works until {formatDate(one.until)}. After that your work pages close, and you can publish no new homes. The homes that are on the site stay, and you can answer enquiries.</p><div className="mt-5 grid grid-cols-2 gap-2.5"><Button look="line" onClick={() => setStopping(false)}>Keep it</Button><Button look="danger" onClick={() => router.put('/subscription', { stops: true }, { preserveScroll: true, onSuccess: () => setStopping(false) })}>Stop it</Button></div></Dialog>
        </>
    );
}

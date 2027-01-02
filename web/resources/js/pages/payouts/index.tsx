import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { ArrowLeft, Check, CreditCard, Download, Landmark } from '@/ui/icons';
import { useEffect, useState } from 'react';
import { formatDateTime, formatMoney, formatWholeDay } from '@/lib/format';
import { Button, ButtonLink } from '@/ui/button';
import { Badge, Card, Empty, Notice, PageTitle } from '@/ui/card';
import { TextField } from '@/ui/field';
import { KpiGrid } from '@/ui/kpi';
import { stateTone, Purpose, SumLines, type Part, type Sum } from './parts';

type Payment = Omit<Sum, 'why'> & { id: number; way: string; number: string; status: string; label: string; parts: Part[]; bankEnd: string; at: string; from: string | null; paidAt: string | null; reason: string | null; papers: { id: number; number: string; label: string }[] };
type Stripe = { isReady: boolean; isStarted: boolean; note: string | null };
type Props = { way: string; stripe: Stripe | null; available: number; leaving: number; least: number; most: number; days: number; year: { net: number; held: number; gst: number }; details: { status: string; reason: string | null; name: string; kind: string; abn: string | null; gst: boolean; bankEnd: string; from: string | null } | null; payments: Payment[] };

export default function Payout({ way, stripe, available, leaving, least, most, days, year, details, payments }: Props) {
    return (
        <>
            <Head title="Move money to my bank" />
            <Link href="/wallet" className="mb-2 inline-flex min-h-11 items-center gap-2 font-medium text-action-dark hover:underline"><ArrowLeft size={18} aria-hidden />My wallet</Link>
            <PageTitle title="Move money to my bank">You see what the bank gets before you say yes.</PageTitle>
            <KpiGrid items={[
                { label: 'Available', value: formatMoney(available), note: 'In your wallet', tone: available > 0 ? 'good' : 'plain' }, { label: 'On its way', value: formatMoney(leaving), note: leaving > 0 ? 'To your bank' : 'Nothing now', tone: 'plain' },
                { label: 'Paid this tax year', value: formatMoney(year.net), note: 'Since 1 July', tone: 'plain' }, { label: 'Held back for tax', value: formatMoney(year.held), note: year.held > 0 ? 'Since 1 July' : 'Nothing', tone: year.held > 0 ? 'warn' : 'plain' },
            ]} />
            <div className="grid gap-4 lg:grid-cols-[1.35fr_1fr] lg:items-start lg:gap-5">
                <div className="grid min-w-0 gap-4 lg:gap-5">
                    {details !== null && details.status !== 'refused' ? <Ask {...{ way, available, least, most, days, details }} /> : <Card title={details === null ? 'First, a few details' : 'Please look at your details'}>
                        <p>{details === null ? 'We need to know who earns the money and which bank account is yours. It takes about three minutes, and you do it once.' : details.reason}</p>
                        <ButtonLink href="/payout/details" look="action" className="mt-4 w-full">{details === null ? 'Start' : 'Change my details'}</ButtonLink>
                    </Card>}
                    <Card title="My payments">{payments.length === 0 ? <Empty title="No payments yet">Each one shows here, with its paper for the tax office.</Empty> : <ul>{payments.map((one) => <PaymentRow key={one.id} one={one} />)}</ul>}</Card>
                </div>
                <div className="grid min-w-0 gap-4 lg:gap-5">
                    {details && <Card title="My details"><div className="flex gap-3"><Landmark size={22} aria-hidden className="mt-0.5 shrink-0 text-ink-soft" /><p><strong className="block font-semibold">Account ending in {details.bankEnd}</strong><span className="block">{details.name}</span><span className="block text-ink-soft">{details.kind}</span><span className="block text-ink-soft">{details.abn ? `ABN ${details.abn}${details.gst ? ', registered for GST' : ''}` : 'No ABN'}</span></p></div>{details.status !== 'refused' && <ButtonLink href="/payout/details" look="line" className="mt-4 w-full">Change</ButtonLink>}</Card>}
                    {stripe && details !== null && details.status !== 'refused' && <HowPaid way={way} stripe={stripe} waits={details.status === 'waiting'} />}
                    <Card title="How it works"><ol className="list-decimal space-y-2 pl-5"><li>You choose an amount.</li><li>One person at SRE prepares the payment, and another agrees.</li><li>It goes to your bank, and you get an email.</li></ol><p className="mt-3 text-sm text-ink-soft">This is not tax advice. An accountant can tell you what is right for you.</p></Card>
                </div>
            </div>
        </>
    );
}

function Ask({ way, available, least, most, days, details }: Pick<Props, 'way' | 'available' | 'least' | 'most' | 'days'> & { details: NonNullable<Props['details']> }) {
    const top = Math.max(0, Math.min(available, most));
    const [text, setText] = useState(top >= least ? (top / 100).toFixed(2) : '');
    const [sum, setSum] = useState<Sum | null>(null);
    const form = useForm({});
    const cents = Math.round(Number(text.replace(/[$,\s]/g, '')) * 100);
    const fine = Number.isFinite(cents) && cents >= least && cents <= available;
    useEffect(() => {
        if (!fine) return;
        const stop = new AbortController();
        const timer = setTimeout(() => { fetch(`/payout/sum?cents=${cents}`, { headers: { Accept: 'application/json' }, signal: stop.signal }).then(async (answer) => { if (answer.ok) setSum((await answer.json()) as Sum); }).catch(() => undefined); }, 250);
        return () => { clearTimeout(timer); stop.abort(); };
    }, [cents, fine]);
    const errors = form.errors as Record<string, string>;
    if (available < least) return <Card title="How much?"><p>You can move money from {formatMoney(least)}. You have {formatMoney(available)} now.</p></Card>;
    const known = fine && sum?.gross === cents;
    return (
        <Card title="How much?">
            <form className="grid grid-cols-1 gap-4" onSubmit={(event) => { event.preventDefault(); form.transform(() => ({ amount: cents })); form.post('/payout', { preserveScroll: true, onSuccess: () => setText('') }); }}>
                <TextField required label="Amount in dollars" inputMode="decimal" autoComplete="off" value={text} onChange={(event) => setText(event.target.value)} error={errors.amount ?? (text !== '' && !fine ? (cents > available ? `You have ${formatMoney(available)}.` : `Type ${formatMoney(least)} or more.`) : undefined)} className="text-xl font-semibold" />
                <div role="group" aria-label="Choose an amount" className="grid grid-cols-3 gap-2.5">{([['25%', 0.25], ['50%', 0.5], ['All', 1]] as const).map(([label, part]) => { const value = Math.floor(top * part); return <Button key={label} look="line" className="px-2" disabled={value < least} onClick={() => setText((value / 100).toFixed(2))}>{label}</Button>; })}</div>
                {known && sum && <div className="rounded-control bg-canvas p-4"><SumLines sum={sum} /><p className="mt-3 text-ink-soft">{sum.why}</p></div>}
                {details.status === 'waiting' && <Notice>A person at SRE still checks your details. You can ask for your money now. It goes to your bank after the check, and you get an email.</Notice>}
                {details.from && <Notice tone="warn">{`${way === 'stripe' ? 'Your Stripe account' : 'Your bank account'} is new, so the first payment can go from ${formatDateTime(details.from)}. This wait of ${days} days keeps thieves away.`}</Notice>}
                <Button type="submit" busy={form.processing} disabled={!known} className="w-full">{known && sum ? `Send ${formatMoney(sum.net)} to my bank` : 'Send to my bank'}</Button>
            </form>
        </Card>
    );
}

function PaymentRow({ one }: { one: Payment }) {
    return (
        <li className="border-t border-line py-4 first:border-0 first:pt-0">
            <div className="flex items-start justify-between gap-3"><div className="min-w-0"><strong className="block text-lg">{formatMoney(one.net)}</strong><span className="block text-ink-soft">{one.paidAt ? `In your bank since ${formatWholeDay(one.paidAt)}` : `Asked on ${formatWholeDay(one.at)}`}{one.way === 'stripe' ? ', through Stripe' : `, account ending in ${one.bankEnd}`}</span></div><Badge tone={stateTone[one.status]}>{one.label}</Badge></div>
            {(one.held > 0 || one.gst > 0) && <p className="mt-1 text-ink-soft">{formatMoney(one.gross)} from your wallet{one.held > 0 ? `, ${formatMoney(one.held)} held back for tax` : ''}{one.gst > 0 ? `, ${formatMoney(one.gst)} GST on top` : ''}</p>}
            {one.from && <p className="mt-1">Goes from {formatDateTime(one.from)}, because your {one.way === 'stripe' ? 'Stripe' : 'bank'} account is new.</p>}
            {(one.status === 'asked' || one.status === 'prepared') && <p className="mt-1 text-ink-soft">{one.status === 'asked' ? 'SRE has your request. One person prepares it, another agrees, and then it goes to your bank.' : 'One person at SRE prepared it. Another one must agree, and then it goes to your bank.'}</p>}
            {one.reason && <p className="mt-1">{one.reason}</p>}
            <Purpose parts={one.parts} />
            {(one.papers.length > 0 || one.status === 'asked') && <div className="mt-3 grid gap-2.5 sm:grid-cols-2">{one.papers.map((paper) => <a key={paper.id} href={`/payout/papers/${paper.id}`} className="inline-flex min-h-11 items-center justify-center gap-2 rounded-control border border-line-strong px-4 font-semibold hover:bg-canvas"><Download size={18} aria-hidden />{paper.label}</a>)}{one.status === 'asked' && <Button look="line" onClick={() => router.post(`/payout/${one.id}/cancel`, {}, { preserveScroll: true })}>Cancel</Button>}</div>}
        </li>
    );
}

/** Bank transfer works for everyone. Stripe is faster for those who want it. */
function HowPaid({ way, stripe, waits }: { way: string; stripe: Stripe; waits: boolean }) {
    const [busy, setBusy] = useState(false);
    const wrong = (usePage().props.errors as Record<string, string>).way;
    const send = (path: string, data: Record<string, string> = {}) => router.post(path, data, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) });
    const row = (on: boolean) => `flex min-h-16 w-full items-center gap-3 rounded-control border p-3.5 text-left ${on ? 'border-action bg-action-soft outline-2 -outline-offset-2 outline-action' : 'border-line-strong hover:bg-canvas'}`;
    return (
        <Card title="How do you want your money?">
            <div role="radiogroup" aria-label="How do you want your money?" className="grid gap-2.5">
                <button type="button" role="radio" aria-checked={way === 'bank'} disabled={busy} onClick={() => way !== 'bank' && send('/payout/way', { way: 'bank' })} className={row(way === 'bank')}><Landmark size={22} aria-hidden className="shrink-0" /><span className="flex-1"><strong className="block font-semibold">Bank transfer</strong><span className="block text-sm text-ink-soft">SRE pays your account. Nothing more to do.</span></span>{way === 'bank' && <Check size={20} aria-hidden />}</button>
                <button type="button" role="radio" aria-checked={way === 'stripe'} disabled={busy || waits} onClick={() => stripe.isReady ? way !== 'stripe' && send('/payout/way', { way: 'stripe' }) : send('/payout/stripe')} className={`${row(way === 'stripe')} disabled:opacity-60`}><CreditCard size={22} aria-hidden className="shrink-0" /><span className="flex-1"><strong className="block font-semibold">Stripe</strong><span className="block text-sm text-ink-soft">{waits ? 'Opens as soon as SRE has checked your details. You get an email.' : stripe.isReady ? 'Stripe knows you, and pays the account you gave there.' : stripe.isStarted ? `${stripe.note ?? 'You are not finished at Stripe.'} Press to go on.` : 'You show your ID at Stripe once. We give Stripe your name, address and email, so you type less. Then it pays by itself.'}</span></span>{way === 'stripe' && <Check size={20} aria-hidden />}</button>
            </div>
            {stripe.isReady && !waits && <button type="button" disabled={busy} onClick={() => send('/payout/stripe')} className="mt-2 min-h-11 font-medium text-action-dark hover:underline">Change my bank account at Stripe</button>}
            {wrong && <p role="alert" className="mt-2 font-medium text-bad">{wrong}</p>}
        </Card>
    );
}

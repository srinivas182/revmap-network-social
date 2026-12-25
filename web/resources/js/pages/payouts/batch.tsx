import { Head, Link, router } from '@inertiajs/react';
import { ArrowLeft, CircleCheck } from 'lucide-react';
import { useState } from 'react';
import { formatDateTime, formatMoney } from '@/lib/format';
import { Button } from '@/ui/button';
import { Badge, Card, Notice, PageTitle } from '@/ui/card';
import { ReasonDialog } from '@/ui/reason-dialog';
import { PersonLine, type BatchLine, type Told } from './admin';
import { Pair, stateTone } from './parts';

type Props = { batch: BatchLine & { needs: number; problem: string | null; reason: string | null; outside: string | null; hands: { name: string; did: string }[] }; payments: Told[]; missing: string[]; why: string | null };

export default function BatchPage({ batch, payments, missing, why }: Props) {
    const [ask, setAsk] = useState<'back' | 'stop' | null>(null);
    const [busy, setBusy] = useState(false);
    const [wrong, setWrong] = useState<string | null>(null);
    const send = (what: string) => router.post(`/admin/payouts/batches/${batch.id}/${what}`, {}, { preserveScroll: true, onStart: () => { setBusy(true); setWrong(null); }, onError: (errors) => setWrong(Object.values(errors)[0] ?? null), onFinish: () => setBusy(false) });
    const held = payments.reduce((all, one) => all + one.held, 0);
    const yes = batch.hands.length - 1;
    return (
        <>
            <Head title={`Payment ${batch.number}`} />
            <Link href="/admin/payouts" className="mb-2 inline-flex min-h-11 items-center gap-2 font-medium text-action-dark hover:underline"><ArrowLeft size={18} aria-hidden />Payments</Link>
            <PageTitle title={`${formatMoney(batch.cents)} to ${batch.people} ${batch.people === 1 ? 'member' : 'members'}`}>{batch.number}, {formatDateTime(batch.at)}</PageTitle>
            <div className="grid gap-4 lg:grid-cols-[1.6fr_1fr] lg:items-start lg:gap-5">
                <div className="grid min-w-0 gap-4 lg:order-2 lg:gap-5">
                    <Card title={batch.status === 'prepared' ? 'Do you agree?' : 'Now'}>
                        {batch.status !== 'prepared' && <div className="mb-3"><Badge tone={stateTone[batch.status]}>{batch.label}</Badge></div>}
                        {batch.problem && <div className="mb-3"><Notice tone="bad">{batch.problem}</Notice></div>}
                        {batch.reason && <p className="mb-3">{batch.reason}</p>}
                        <ul className="grid gap-2">{batch.hands.map((one, at) => <li key={at} className="flex items-center gap-2.5"><CircleCheck size={20} aria-hidden className="shrink-0 text-good" /><span><strong className="font-semibold">{one.name}</strong> <span className="text-ink-soft">{one.did.toLowerCase()}</span></span></li>)}</ul>
                        {batch.status === 'prepared' && <>
                            <p className="mt-3">{batch.needs > 1 ? `This is a large payment. ${batch.needs - yes} more ${batch.needs - yes === 1 ? 'person' : 'people'} must agree.` : 'One more person must agree. Look at each name, amount and account first.'}</p>
                            {missing.length > 0 && <div className="mt-3"><Notice tone="warn">{`Still needed: ${missing.join(' ')}`}</Notice></div>}
                            {why && <div className="mt-3"><Notice>{why}</Notice></div>}
                            {wrong && <div className="mt-3"><Notice tone="bad">{wrong}</Notice></div>}
                            <div className="mt-4 grid grid-cols-2 gap-2.5"><Button look="line" className="px-3" onClick={() => setAsk('back')}>Send back</Button><Button className="px-3" busy={busy} disabled={why !== null || missing.length > 0} onClick={() => send('agree')}>Agree and pay</Button></div>
                        </>}
                        {batch.status === 'stuck' && <><p className="mt-3">Trying again is safe. The bank gets the same numbers, so nobody is paid twice.</p><div className="mt-4 grid grid-cols-2 gap-2.5"><Button look="line" className="px-3" onClick={() => setAsk('stop')}>Take it back</Button><Button className="px-3" busy={busy} onClick={() => send('again')}>Try again</Button></div></>}
                    </Card>
                    <Card title="Together"><dl className="grid gap-2"><Pair name="From wallets">{formatMoney(payments.reduce((all, one) => all + one.gross, 0))}</Pair>{held > 0 && <Pair name="Held back for tax">{formatMoney(held)}</Pair>}<Pair name="To banks">{formatMoney(batch.cents)}</Pair>{batch.outside && <Pair name="At Airwallex">{batch.outside}</Pair>}</dl></Card>
                </div>
                <Card title="Each payment"><ul>{payments.map((one) => <li key={one.id} className="flex items-start gap-3 border-t border-line py-3.5 first:border-0 first:pt-0"><div className="min-w-0 flex-1"><PersonLine one={one} /><span className="block text-sm text-ink-soft">{one.number}{one.email ? `, ${one.email}` : ''}</span>{one.reason && <span className="block">{one.reason}</span>}</div><div className="grid justify-items-end gap-1.5"><strong className="text-lg">{formatMoney(one.net)}</strong>{batch.status !== 'prepared' && <Badge tone={stateTone[one.status]}>{one.status === 'paid' ? 'In the bank' : one.status === 'failed' ? 'Came back' : 'On its way'}</Badge>}</div></li>)}</ul>{payments.length === 0 && <p className="text-ink-soft">These payments are back in the list.</p>}</Card>
            </div>
            <ReasonDialog title={ask === 'back' ? 'Send back' : ask === 'stop' ? 'Take it back' : null} text="The payments go back to the list, and nothing is paid." action={`/admin/payouts/batches/${batch.id}/${ask}`} onClose={() => setAsk(null)} />
        </>
    );
}

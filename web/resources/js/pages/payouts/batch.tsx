import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { ArrowLeft, CircleCheck, Download } from '@/ui/icons';
import { useState, type ReactNode } from 'react';
import { formatDateTime, formatMoney } from '@/lib/format';
import { Button } from '@/ui/button';
import { Badge, Card, Notice, PageTitle } from '@/ui/card';
import { TextField } from '@/ui/field';
import { ReasonDialog } from '@/ui/reason-dialog';
import { PersonLine, type BatchLine, type Told } from './admin';
import { Pair, stateTone } from './parts';

type Props = { batch: BatchLine & { needs: number; problem: string | null; reason: string | null; atDesk: boolean; files: number; fileAt: string | null; fileBy: string | null; receipt: string | null; mayReturn: boolean; hands: { name: string; did: string }[] }; payments: Told[]; missing: string[]; why: string | null };

export default function BatchPage({ batch, payments, missing, why }: Props) {
    const [ask, setAsk] = useState<'back' | 'stop' | null>(null);
    const [came, setCame] = useState<Told | null>(null);
    const [busy, setBusy] = useState(false);
    const [wrong, setWrong] = useState<string | null>(null);
    const send = (what: string) => router.post(`/admin/payouts/batches/${batch.id}/${what}`, {}, { preserveScroll: true, onStart: () => { setBusy(true); setWrong(null); }, onError: (errors) => setWrong(Object.values(errors)[0] ?? null), onFinish: () => setBusy(false) });
    const held = payments.reduce((all, one) => all + one.held, 0);
    const cameBack = payments.filter((one) => one.status === 'failed').reduce((all, one) => all + one.net, 0);
    const yes = batch.hands.length - 1;
    return (
        <>
            <Head title={`Payment ${batch.number}`} />
            <Link href="/admin/payouts" className="mb-2 inline-flex min-h-11 items-center gap-2 font-medium text-action-dark hover:underline"><ArrowLeft size={18} aria-hidden />Payments</Link>
            <PageTitle title={`${formatMoney(batch.cents)} in ${batch.people} ${batch.people === 1 ? 'payment' : 'payments'}`}>{batch.number}, {formatDateTime(batch.at)}</PageTitle>
            <div className="grid gap-4 lg:grid-cols-[1.6fr_1fr] lg:items-start lg:gap-5">
                <div className="grid min-w-0 gap-4 lg:order-2 lg:gap-5">
                    <Card title={batch.status === 'prepared' ? 'Do you agree?' : 'Now'}>
                        {batch.status !== 'prepared' && <div className="mb-3"><Badge tone={batch.atDesk ? 'warn' : stateTone[batch.status]}>{batch.label}</Badge></div>}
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
                        {batch.status === 'prepared' && batch.way !== 'stripe' && <div className="mt-4 border-t border-line pt-4"><h3 className="mb-2 font-semibold">What comes next</h3><ol className="list-decimal space-y-1.5 pl-5"><li>Another person of HQ signs in, opens this page and presses Agree and pay.</li><li>Then the bank file is here, to download.</li><li>SRE pays it at its bank, and types the receipt number here.</li></ol></div>}
                        {batch.atDesk && <AtDesk batch={batch} onStop={() => setAsk('stop')} />}
                        {batch.status === 'stuck' && <><p className="mt-3">Trying again is safe. Nobody is paid twice.</p><div className="mt-4 grid grid-cols-2 gap-2.5"><Button look="line" className="px-3" onClick={() => setAsk('stop')}>Take it back</Button><Button className="px-3" busy={busy} onClick={() => send('again')}>Try again</Button></div></>}
                    </Card>
                    <Card title="Together"><dl className="grid gap-2"><Pair name="From wallets">{formatMoney(payments.reduce((all, one) => all + one.gross, 0))}</Pair>{held > 0 && <Pair name="Held back for tax">{formatMoney(held)}</Pair>}<Pair name="To banks">{formatMoney(batch.cents)}</Pair>{cameBack > 0 && <Pair name="Came back">-{formatMoney(cameBack)}</Pair>}<Pair name="Paid by">{batch.way === 'stripe' ? 'Stripe' : 'Bank transfer'}</Pair>{batch.receipt && <Pair name="Receipt of the bank">{batch.receipt}</Pair>}</dl></Card>
                </div>
                <Card title="Each payment"><ul>{payments.map((one) => <li key={one.id} className="flex items-start gap-3 border-t border-line py-3.5 first:border-0 first:pt-0"><div className="min-w-0 flex-1"><PersonLine one={one} /><span className="block text-sm text-ink-soft">{one.number}{one.email ? `, ${one.email}` : ''}</span>{one.reason && <span className="block">{one.reason}</span>}</div><div className="grid justify-items-end gap-1.5"><strong className="text-lg">{formatMoney(one.net)}</strong>{batch.status !== 'prepared' && <Badge tone={stateTone[one.status]}>{one.status === 'paid' ? 'In the bank' : one.status === 'failed' ? 'Came back' : batch.atDesk ? 'To pay' : 'On its way'}</Badge>}{batch.mayReturn && ['sent', 'paid'].includes(one.status) && <button type="button" onClick={() => setCame(one)} className="min-h-11 font-medium text-action-dark hover:underline">It came back</button>}</div></li>)}</ul>{payments.length === 0 && <p className="text-ink-soft">These payments are back in the list.</p>}</Card>
            </div>
            <ReasonDialog title={came ? 'It came back' : null} text={came ? `The bank could not pay ${formatMoney(came.net)} to ${came.name}. The money goes back to the wallet, and the member reads your reason.` : ''} action={`/admin/payouts/${came?.id}/returned`} onClose={() => setCame(null)} />
            <ReasonDialog title={ask === 'back' ? 'Send back' : ask === 'stop' ? 'Take it back' : null} text={batch.atDesk ? 'Do this only when the bank did not pay the file. Everybody goes back to the list, and could be paid a second time.' : 'The payments go back to the list, and nothing is paid.'} action={`/admin/payouts/batches/${batch.id}/${ask}`} onClose={() => setAsk(null)} />
        </>
    );
}

/** SRE pays the file at its own bank. Then a person says here that it is done. */
function AtDesk({ batch, onStop }: { batch: Props['batch']; onStop: () => void }) {
    const form = useForm({ receipt: '' });
    const wrong = (usePage().props.errors as Record<string, string>).file;
    const link = 'inline-flex min-h-11 w-full items-center justify-center gap-2 rounded-control border border-line-strong px-4 font-semibold hover:bg-canvas';
    return (
        <ol className="mt-4 grid gap-5">
            <Step no={1} title="Download the file">
                <a href={`/admin/payouts/batches/${batch.id}/file`} className={link}><Download size={18} aria-hidden />Bank file</a>
                <a href={`/admin/payouts/batches/${batch.id}/file?as=table`} className={`${link} mt-2`}><Download size={18} aria-hidden />Table, to type by hand</a>
                {wrong && <p role="alert" className="mt-2 font-medium text-bad">{wrong}</p>}
                {batch.files > 0 && batch.fileAt && <div className="mt-2"><Notice tone="warn">{`${batch.fileBy ?? 'Someone'} downloaded it on ${formatDateTime(batch.fileAt)}${batch.files > 1 ? `, ${batch.files} times together` : ''}. Upload it at the bank only once.`}</Notice></div>}
            </Step>
            <Step no={2} title="Pay it at your bank"><p>Upload the file in the business banking of SRE. The bank must show {formatMoney(batch.cents)}.</p></Step>
            <Step no={3} title="Say that it is paid">
                <form noValidate className="grid gap-3" onSubmit={(event) => { event.preventDefault(); form.post(`/admin/payouts/batches/${batch.id}/paid`, { preserveScroll: true }); }}>
                    <TextField required label="Receipt number of the bank" help="It stands on the page of the bank." autoComplete="off" maxLength={60} value={form.data.receipt} onChange={(event) => form.setData('receipt', event.target.value)} error={form.errors.receipt} />
                    <Button type="submit" busy={form.processing} className="w-full">Paid</Button>
                </form>
                <button type="button" onClick={onStop} className="mt-1 min-h-11 font-medium text-action-dark hover:underline">The bank did not pay it, take it back</button>
            </Step>
        </ol>
    );
}

const Step = ({ no, title, children }: { no: number; title: string; children: ReactNode }) => <li className="flex gap-3"><span aria-hidden className="grid size-8 shrink-0 place-items-center rounded-full bg-action-soft font-semibold text-action-dark">{no}</span><div className="min-w-0 flex-1"><h3 className="mb-2 pt-1 font-semibold">{title}</h3>{children}</div></li>;

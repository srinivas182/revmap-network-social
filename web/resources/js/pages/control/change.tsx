import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft, UsersRound } from 'lucide-react';
import { formatDateTime } from '@/lib/format';
import { Button } from '@/ui/button';
import { Card, Notice, PageTitle } from '@/ui/card';
import { TextField } from '@/ui/field';

type Change = { id: number; title: string; detail: string; reason: string; asker: string; isMine: boolean; at: string; endsAt: string; status: string; answer: string | null; decider: string | null };
const done: Record<string, string> = { done: 'agreed', refused: 'did not agree', 'taken-back': 'took it back', ended: '' };

export default function ChangePage({ change }: { change: Change }) {
    const form = useForm({ ok: false, answer: '' });
    const send = (ok: boolean) => { form.transform((now) => ({ ...now, ok })); form.post(`/admin/changes/${change.id}`); };
    return (
        <>
            <Head title="Second person" />
            <Link href="/admin/work" className="mb-2 inline-flex min-h-11 items-center gap-2 font-medium text-action-dark hover:underline"><ArrowLeft size={18} aria-hidden />To decide</Link>
            <div className="mx-auto max-w-2xl">
                <PageTitle title={change.title}>{change.asker} asked on {formatDateTime(change.at)}</PageTitle>
                <Card>
                    <p className="text-lg whitespace-pre-line wrap-anywhere">{change.detail}</p>
                    <dl className="mt-4 border-t border-line pt-4"><dt className="text-ink-soft">Why</dt><dd className="text-lg wrap-anywhere">{change.reason}</dd></dl>
                    {change.status !== 'waiting' ? <div className="mt-5"><Notice tone={change.status === 'done' ? 'good' : 'plain'}>{change.status === 'ended' ? 'Nobody answered in 7 days, so this ended.' : `${change.decider ?? 'Someone who left'} ${done[change.status] ?? ''}.`} {change.answer}</Notice></div> : (
                        <div className="mt-5 space-y-4">
                            <Notice><span className="flex gap-3"><UsersRound size={22} aria-hidden className="mt-0.5 shrink-0" />{change.isMine ? 'You asked for this, so another person must agree.' : 'It happens as soon as you agree.'} It ends by itself on {formatDateTime(change.endsAt)}.</span></Notice>
                            <TextField label={change.isMine ? 'Why do you take it back?' : 'Your answer'} help={change.isMine ? undefined : 'Needed when you say no.'} maxLength={300} value={form.data.answer} onChange={(event) => form.setData('answer', event.target.value)} error={form.errors.answer} />
                            <div className={`grid gap-2.5 ${change.isMine ? '' : 'grid-cols-2'}`}><Button look="line" busy={form.processing} onClick={() => send(false)}>{change.isMine ? 'Take it back' : 'Say no'}</Button>{!change.isMine && <Button busy={form.processing} onClick={() => send(true)}>Agree</Button>}</div>
                        </div>
                    )}
                </Card>
            </div>
        </>
    );
}

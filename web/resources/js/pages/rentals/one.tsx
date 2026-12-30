import { Head, Link, router, useForm } from '@inertiajs/react';
import { ArrowLeft, Circle } from '@/ui/icons';
import { useState } from 'react';
import { formatDateTime, formatDay } from '@/lib/format';
import { Button } from '@/ui/button';
import { Badge, Card, Notice, PageTitle } from '@/ui/card';
import { Dialog } from '@/ui/dialog';
import { SelectField } from '@/ui/field';
import { FileLink, managerWords, Read, tones } from './parts';

type Row = { id: number; name: string; status: string; isOpen: boolean; moveOn: string; months: number; people: number; at: string; wiped: boolean };
type Props = {
    application: Row & { form: Parameters<typeof Read>[0]['form'] | null; papers: { kind: string; label: string }[]; reason: string | null; mayKeep: boolean }; home: { id: number; address: string; price: string }; together: Row[]; reasons: string[]; deleteDays: number;
    references: { id: number; kind: string; name: string; email: string; askedAt: string; answeredAt: string | null; answers: { ask: string; answer: string }[] | null }[]; steps: { step: string; words: string | null; at: string }[];
};
const steps: Record<string, string> = { sent: 'Sent', reading: 'Opened by you', references: 'Referees asked', short: 'On the short list', offered: 'Offered', accepted: 'They said yes', declined: 'You said no', withdrawn: 'They took it back', gone: 'The home was let' };

export default function One({ application: one, home, together, reasons, deleteDays, references, steps: past }: Props) {
    const [open, setOpen] = useState<'no' | 'offer' | 'ask' | null>(null);
    const close = () => setOpen(null);
    const move = (to: string) => router.post(`/applications/${one.id}`, { to }, { preserveScroll: true, onSuccess: close });
    const others = together.filter((some) => some.isOpen);
    const all = others.length > 0 ? ` This goes for all ${others.length + 1} people who apply together.` : '';
    const askable = [...(one.form?.homes ?? []).map((some, at) => ({ key: `homes.${at}`, name: some.name, email: some.email, what: 'Rented to them' })), ...(one.form?.people ?? []).map((some, at) => ({ key: `people.${at}`, name: some.name, email: some.email, what: 'Knows them' }))].filter((some) => some.name && some.email && !references.some((old) => old.email === some.email));
    return (
        <>
            <Head title={one.name} />
            <Link href="/applications" className="mb-2 inline-flex min-h-11 items-center gap-2 font-medium text-action-dark hover:underline"><ArrowLeft size={18} aria-hidden />Applications</Link>
            <PageTitle title={one.name} actions={one.isOpen && <>{one.status === 'reading' && <Button look="line" className="sm:w-36" onClick={() => move('short')}>Short list</Button>}{one.status !== 'offered' && <Button className="sm:w-36" onClick={() => setOpen('offer')}>Offer the home</Button>}<Button look="line" className="sm:w-36" onClick={() => setOpen('no')}>Say no</Button></>}>{home.address}, {home.price}</PageTitle>
            <p className="mb-4 flex flex-wrap items-center gap-x-3 gap-y-1"><Badge tone={tones[one.status]}>{managerWords[one.status]}</Badge><span>Move in {formatDay(one.moveOn)}, for {one.months} months, {one.people} {one.people === 1 ? 'person' : 'people'}</span></p>
            {one.status === 'accepted' && <div className="mb-4"><Notice tone="good">{one.name} said yes. Send the rental agreement of your state, and set the home to Let when it is signed. Then everyone else gets an answer by itself.</Notice></div>}
            {one.reason && <div className="mb-4"><Notice>You said: {one.reason}</Notice></div>}
            {one.form === null ? <Card><p className="font-semibold">The form and papers are deleted.</p><p className="text-ink-soft">Only the steps below stay.</p></Card> : <div className="grid gap-4 xl:grid-cols-[1.5fr_1fr] xl:items-start xl:gap-5">
                <div className="grid min-w-0 gap-4 xl:gap-5">
                    <Card title="The form"><Read form={one.form} /></Card>
                    <Card title="People who know them">
                        {references.length === 0 ? <p className="text-ink-soft">Nobody is asked yet. They get three questions with fixed answers.</p> : <ul>{references.map((some) => <li key={some.id} className="border-t border-line py-3 first:border-0 first:pt-0"><p className="flex flex-wrap items-center justify-between gap-2"><strong>{some.name}</strong><Badge tone={some.answers ? 'good' : 'warn'}>{some.answers ? 'Answered' : 'Asked'}</Badge></p><p className="text-ink-soft">{some.kind === 'home' ? 'Rented to them' : 'Knows them'}, asked {formatDateTime(some.askedAt)}</p>{some.answers && <dl className="mt-2 grid gap-1.5">{some.answers.map((line) => <div key={line.ask} className="flex justify-between gap-4"><dt>{line.ask}</dt><dd className="text-right font-semibold">{line.answer}</dd></div>)}</dl>}</li>)}</ul>}
                        {one.isOpen && askable.length > 0 && <Button look="line" className="mt-3 w-full" onClick={() => setOpen('ask')}>Ask them</Button>}
                    </Card>
                </div>
                <div className="grid gap-4 xl:gap-5">
                    <Card title="Papers" note="each look is kept in the history">{one.papers.length === 0 ? <p className="text-ink-soft">No papers were added.</p> : <div className="grid gap-2">{one.papers.map((paper, at) => <FileLink key={at} href={`/applications/${one.id}/papers/${at}`} label={paper.label} />)}</div>}</Card>
                    {together.length > 0 && <Card title="Applies with"><ul>{together.map((some) => <li key={some.id}><Link href={`/applications/${some.id}`} className="flex min-h-11 items-center justify-between gap-3 font-medium text-action-dark hover:underline">{some.name}<Badge tone={tones[some.status]}>{managerWords[some.status]}</Badge></Link></li>)}</ul></Card>}
                    <Card title="What happened"><ol>{past.map((step, at) => <li key={at} className="flex gap-3 pb-2"><Circle size={12} aria-hidden className={`mt-1.5 shrink-0 ${at === past.length - 1 ? 'fill-action text-action' : 'fill-line-strong text-line-strong'}`} /><span><span className="font-medium">{steps[step.step] ?? step.step}</span> <span className="text-ink-soft">{formatDateTime(step.at)}</span></span></li>)}</ol><p className="mt-2 text-ink-soft">{one.mayKeep ? 'They said you may keep the form for other homes.' : `After a no, the form and papers are deleted in ${deleteDays} days.`}</p></Card>
                </div>
            </div>}
            <Dialog title="Offer the home?" open={open === 'offer'} onClose={close}><p>{one.name} can say yes or no.{all} The rent stays as it is on the page.</p><Button className="mt-4 w-full" onClick={() => move('offered')}>Offer it</Button></Dialog>
            <Dialog title="Say no" open={open === 'no'} onClose={close}><No id={one.id} reasons={reasons} note={all} done={close} /></Dialog>
            <Dialog title="Ask people who know them" open={open === 'ask'} onClose={close}><Ask id={one.id} people={askable} done={close} /></Dialog>
        </>
    );
}

function No({ id, reasons, note, done }: { id: number; reasons: string[]; note: string; done: () => void }) {
    const form = useForm({ to: 'declined', reason: '' });
    return <form className="grid gap-4" onSubmit={(event) => { event.preventDefault(); form.post(`/applications/${id}`, { preserveScroll: true, onSuccess: done }); }}><SelectField label="Why?" required options={[{ value: '', label: 'Choose the real reason' }, ...reasons.map((one) => ({ value: one, label: one }))]} value={form.data.reason} onChange={(event) => form.setData('reason', event.target.value)} error={form.errors.reason} /><p className="text-ink-soft">They read this reason.{note}</p><Button type="submit" look="danger" busy={form.processing}>Say no</Button></form>;
}

function Ask({ id, people, done }: { id: number; people: { key: string; name?: string | null; email?: string | null; what: string }[]; done: () => void }) {
    const form = useForm<{ who: string[] }>({ who: people.map((one) => one.key) });
    return <form className="grid gap-4" onSubmit={(event) => { event.preventDefault(); form.post(`/applications/${id}/references`, { preserveScroll: true, onSuccess: done }); }}><ul>{people.map((one) => <li key={one.key}><label className="flex min-h-14 cursor-pointer items-center gap-3 border-t border-line py-2"><input type="checkbox" className="size-6 shrink-0 accent-[var(--color-action)]" checked={form.data.who.includes(one.key)} onChange={(event) => form.setData('who', event.target.checked ? [...form.data.who, one.key] : form.data.who.filter((key) => key !== one.key))} /><span className="min-w-0 wrap-anywhere">{one.name}<span className="block text-ink-soft">{one.what}, {one.email}</span></span></label></li>)}</ul><Button type="submit" busy={form.processing} disabled={form.data.who.length === 0}>Send the questions</Button></form>;
}

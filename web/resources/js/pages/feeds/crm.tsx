import { Head, Link, router, useForm, usePoll } from '@inertiajs/react';
import { Check, Copy, Mail, RefreshCw } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { formatDateTime, formatDay, formatNumber } from '@/lib/format';
import { Button } from '@/ui/button';
import { Badge, Card, Notice, PageTitle } from '@/ui/card';
import { ColumnChart } from '@/ui/charts';
import { Dialog } from '@/ui/dialog';
import { SelectField, TextField } from '@/ui/field';
import { KpiGrid } from '@/ui/kpi';

type Home = { id: string; address: string };
type Connection = {
    id: number; crm: string; code: string; on: boolean; steps: string[]; link: string | null; message: string | null; startedAt: string; firstAt: string | null; lastAt: string | null;
    asked: boolean; ready: boolean; quiet: boolean; fixing: number; waiting: number; compared: { at: string; missing: Home[]; extra: Home[] } | null;
};
type Question = { id: number; words: string; answer: string | null; homes: number; choices: { value: string; label: string }[] };
type Props = {
    crms: { key: string; label: string; open: boolean }[]; wishes: string[]; connections: Connection[]; questions: Question[]; live: number;
    needing: { id: number; address: string; missing: string[] }[]; days: { at: string; total: number }[]; mayManage: boolean; mayConnect: boolean; canEmail: boolean;
};
const homes = (count: number) => `${formatNumber(count)} ${count === 1 ? 'home' : 'homes'}`;

export default function Crm(props: Props) {
    const { connections } = props;
    const waiting = connections.find((one) => one.firstAt === null);
    const joined = connections.filter((one) => one.firstAt !== null);
    // While waiting for the first listing, the page looks often and moves on by itself.
    usePoll(waiting ? 4000 : 20000, waiting ? {} : { only: ['connections', 'live', 'questions'] });
    const wasWaiting = useRef(joined.length === 0);
    useEffect(() => {
        if (wasWaiting.current && joined.length > 0) window.scrollTo({ top: 0 });
        wasWaiting.current = joined.length === 0;
    }, [joined.length]);
    return (
        <>
            <Head title="Your CRM" />
            {joined.length > 0 ? <Joined {...props} joined={joined} /> : <PageTitle title={waiting ? `Connect ${waiting.crm}` : 'Connect your CRM'}>Your listings then come by themselves, and every change follows.</PageTitle>}
            {joined.length === 0 && <Progress at={waiting ? 2 : 1} />}
            {waiting && <Waiting one={waiting} {...props} />}
            {connections.length === 0 && <Choose {...props} />}
        </>
    );
}

function Progress({ at }: { at: number }) {
    return (
        <ol className="mb-5 grid grid-cols-3 gap-2.5">
            {['Choose', 'Switch on', 'Connected'].map((label, index) => (
                <li key={label} aria-current={at === index + 1 ? 'step' : undefined} className={`border-t-4 pt-2 font-semibold ${at >= index + 1 ? 'border-action text-ink' : 'border-line text-ink-soft'}`}>{index + 1}. {label}</li>
            ))}
        </ol>
    );
}

function Choose({ crms, wishes, mayManage, mayConnect }: Props) {
    if (!mayManage) return <Notice>Ask your agency owner to connect your CRM. It takes a few minutes.</Notice>;
    return (
        <Card title="Which CRM do you use?">
            {!mayConnect && <div className="mb-4"><Notice tone="warn">You can connect once your agency is approved.</Notice></div>}
            <ul>
                {crms.map((one) => (
                    <li key={one.key} className="flex items-center justify-between gap-3 border-t border-line py-3 first:border-0 first:pt-0">
                        <span><span className="block text-lg font-semibold">{one.label}</span>{!one.open && <span className="text-ink-soft">Not open yet</span>}</span>
                        {one.open ? <Button aria-label={`Connect ${one.label}`} disabled={!mayConnect} onClick={() => router.post('/crm', { crm: one.key })}>Connect</Button>
                            : wishes.includes(one.key) ? <Badge tone="good"><Check size={16} aria-hidden />We will tell you</Badge>
                                : <Button look="line" aria-label={`Tell me when ${one.label} is ready`} onClick={() => router.post('/crm/wish', { crm: one.key }, { preserveScroll: true })}>Tell me</Button>}
                    </li>
                ))}
            </ul>
        </Card>
    );
}

function Waiting({ one, mayManage, canEmail }: { one: Connection } & Props) {
    const [emailing, setEmailing] = useState(false);
    const [leaving, setLeaving] = useState(false);
    return (
        <div className="mb-5 grid gap-4 lg:grid-cols-[1.4fr_1fr] lg:items-start lg:gap-5">
            <Card title="What to do">
                <ol className="space-y-4">
                    {one.steps.map((step, index) => <li key={step} className="flex gap-3"><span aria-hidden className="grid size-8 shrink-0 place-items-center rounded-pill bg-action font-semibold text-white">{index + 1}</span><span className="pt-0.5 text-lg wrap-anywhere">{step}</span></li>)}
                </ol>
                {one.message && <div className="mt-5"><pre className="rounded-control bg-canvas p-3.5 font-sans whitespace-pre-wrap wrap-anywhere">{one.message}</pre><div className="mt-2.5"><CopyButton text={one.message} label="Copy the message" /></div></div>}
            </Card>
            <div className="grid gap-4 lg:gap-5">
                <Card>
                    <div role="status" className="flex items-center gap-3">
                        <span aria-hidden className="size-3.5 shrink-0 animate-pulse rounded-pill bg-action" />
                        <span><strong className="block text-lg">{one.asked && !one.ready ? 'We are asking your CRM company' : 'Waiting for your first listing'}</strong><span className="text-ink-soft">{one.asked && !one.ready ? 'You do not need to do anything yet.' : 'This page moves on by itself.'}</span></span>
                    </div>
                </Card>
                <Card title="Your agency code"><p className="mb-3 text-3xl font-bold tracking-wider">{one.code}</p><CopyButton text={one.code} label="Copy the code" />{one.link && <><p className="mt-5 mb-1 font-medium">Your private link</p><code className="mb-3 block rounded-control bg-canvas p-3.5 text-sm wrap-anywhere">{one.link}</code><CopyButton text={one.link} label="Copy the link" /></>}</Card>
                {mayManage && <div className="grid gap-2.5">{canEmail && <Button look="line" onClick={() => setEmailing(true)}><Mail size={18} aria-hidden />Email these steps</Button>}<Button look="line" onClick={() => setLeaving(true)}>Choose another CRM</Button></div>}
            </div>
            <Dialog title="Email these steps" open={emailing} onClose={() => setEmailing(false)}><EmailSteps id={one.id} done={() => setEmailing(false)} /></Dialog>
            <Dialog title="Choose another CRM?" open={leaving} onClose={() => setLeaving(false)}><p className="mb-4">The code {one.code} stops working.</p><Button className="w-full" onClick={() => router.delete(`/crm/${one.id}`, { onSuccess: () => setLeaving(false) })}>Yes, choose another</Button></Dialog>
        </div>
    );
}

function Joined({ joined, questions, live, needing, days, connections }: Props & { joined: Connection[] }) {
    const open = questions.filter((one) => one.answer === null);
    const answered = questions.filter((one) => one.answer !== null);
    const last = joined.map((one) => one.lastAt).filter((at) => at !== null).sort().at(-1);
    const busy = joined.reduce((sum, one) => sum + one.waiting + one.fixing, 0);
    const quiet = joined.some((one) => one.quiet);
    const missing = joined.flatMap((one) => one.compared?.missing ?? []);
    const extra = joined.flatMap((one) => one.compared?.extra ?? []);
    return (
        <>
            <PageTitle title="Your CRM" actions={joined.map((one) => <Button key={one.id} look="line" onClick={() => router.post(`/crm/${one.id}/check`, {}, { preserveScroll: true })}><RefreshCw size={18} aria-hidden />Check now{joined.length > 1 ? `: ${one.crm}` : ''}</Button>)}>{joined.map((one) => one.crm).join(' and ')}. Change a listing there, and it changes here.</PageTitle>
            {joined.some((one) => !one.on) && <div className="mb-4"><Notice tone="warn">Your feed is paused. Please contact us.</Notice></div>}
            {quiet && <div className="mb-4"><Notice tone="warn">We have had no updates for a while. If you changed a listing, publish it again in your CRM. We are looking too.</Notice></div>}
            <KpiGrid items={[
                { label: 'On the market', value: formatNumber(live), note: 'From your CRM', tone: 'plain', href: '/listings' },
                { label: 'Last update', value: last ? formatDateTime(last) : 'Not yet', note: busy ? `${busy} on the way` : 'All here', tone: busy || quiet ? 'warn' : 'good' },
                { label: 'Questions', value: String(open.length), note: open.length ? 'Answer once' : 'Nothing to answer', tone: open.length ? 'warn' : 'good' },
                { label: 'Missing details', value: needing.length === 50 ? '50+' : String(needing.length), note: needing.length ? 'Homes to finish' : 'Every home is complete', tone: needing.length ? 'warn' : 'good' },
            ]} />
            <div className="mb-5 grid gap-4 lg:grid-cols-[1.4fr_1fr] lg:items-start lg:gap-5">
                <div className="grid min-w-0 gap-4 lg:gap-5">
                    {open.length > 0 && <Card title="Please answer" note="we remember it">{open.map((one) => <Ask key={one.id} one={one} />)}</Card>}
                    {(missing.length > 0 || extra.length > 0) && <Card title="Different from your CRM">
                        {missing.length > 0 && <><p className="font-medium">On the market in your CRM, but not here. Publish them once to Social Real Estate.</p><Homes list={missing} /></>}
                        {extra.length > 0 && <><p className="font-medium">On the market here, but not in your CRM. Update them there.</p><Homes list={extra} /></>}
                    </Card>}
                    {needing.length > 0 && <Card title="Finish these in your CRM" note="they update by themselves"><ul>{needing.map((one) => <li key={one.id} className="border-t border-line py-2.5 first:border-0 first:pt-0"><Link href={`/listings/${one.id}`} className="inline-flex min-h-11 items-center font-semibold text-action-dark hover:underline">{one.address}</Link><p className="text-ink-soft">{one.missing.join('. ')}.</p></li>)}</ul></Card>}
                    {open.length === 0 && needing.length === 0 && missing.length === 0 && extra.length === 0 && <Card><p className="text-lg font-semibold">Everything is in order.</p><p className="text-ink-soft">There is nothing to do here.</p></Card>}
                </div>
                <div className="grid min-w-0 gap-4 lg:gap-5">
                    <Card title="Homes updated" note="last 14 days"><ColumnChart title="Homes updated each day" name="Homes" labels={days.map((day) => formatDay(day.at))} values={days.map((day) => day.total)} /></Card>
                    {answered.length > 0 && <Card title="Your answers">{answered.map((one) => <Ask key={one.id} one={one} />)}</Card>}
                    <Card title="Connection"><dl className="grid grid-cols-[auto_1fr] gap-x-5 gap-y-2.5">{connections.map((one) => <div key={one.id} className="contents"><dt className="text-ink-soft">{one.crm}</dt><dd className="text-right font-medium">{one.code}<span className="block font-normal text-ink-soft">{one.firstAt ? `Since ${formatDateTime(one.firstAt)}` : 'Waiting'}</span></dd></div>)}</dl><p className="mt-3 text-ink-soft">Moving to another CRM? Ask us first, so no home is shown twice.</p></Card>
                </div>
            </div>
        </>
    );
}

function Homes({ list }: { list: Home[] }) {
    return <ul className="mt-2 mb-4 last:mb-0">{list.map((one) => <li key={one.id} className="border-t border-line py-2">{one.address || `Number ${one.id}`}</li>)}</ul>;
}

function Ask({ one }: { one: Question }) {
    const form = useForm({ answer: one.answer ?? '' });
    return (
        <form className="border-t border-line py-4 first:border-0 first:pt-0 last:pb-0" onSubmit={(event) => { event.preventDefault(); form.put(`/crm/questions/${one.id}`, { preserveScroll: true, onSuccess: () => form.setDefaults() }); }}>
            <SelectField label={one.words} help={`On ${homes(one.homes)}`} error={form.errors.answer} value={form.data.answer} options={[...(one.answer === null ? [{ value: '', label: 'Choose one' }] : []), ...one.choices]} onChange={(event) => form.setData('answer', event.target.value)} />
            {form.data.answer !== '' && form.data.answer !== one.answer && <Button type="submit" busy={form.processing} className="mt-3 w-full sm:w-auto">Save and remember</Button>}
        </form>
    );
}

function EmailSteps({ id, done }: { id: number; done: () => void }) {
    const form = useForm({ email: '' });
    return <form className="space-y-4" onSubmit={(event) => { event.preventDefault(); form.post(`/crm/${id}/email`, { preserveScroll: true, onSuccess: done }); }}><p>For the person in your office who looks after your CRM.</p><TextField label="Email" type="email" autoComplete="email" required value={form.data.email} onChange={(event) => form.setData('email', event.target.value)} error={form.errors.email} /><Button type="submit" busy={form.processing} className="w-full">Send</Button></form>;
}

function CopyButton({ text, label }: { text: string; label: string }) {
    const [copied, setCopied] = useState(false);
    return <Button look="line" onClick={() => navigator.clipboard.writeText(text).then(() => { setCopied(true); setTimeout(() => setCopied(false), 2500); })}>{copied ? <Check size={18} aria-hidden /> : <Copy size={18} aria-hidden />}<span aria-live="polite">{copied ? 'Copied' : label}</span></Button>;
}

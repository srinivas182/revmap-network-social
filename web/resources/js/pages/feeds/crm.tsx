import { copyText } from '@/lib/copy';
import { Head, Link, router, useForm, usePage, usePoll } from '@inertiajs/react';
import { Check, Copy, FolderSync, Link2, LogIn, Mail, Plus, RefreshCw, Unplug, Upload, ChevronLeft } from '@/ui/icons';
import { useEffect, useRef, useState } from 'react';
import { formatDateTime, formatDay, formatNumber } from '@/lib/format';
import { Button, ButtonLink } from '@/ui/button';
import { Badge, Card, Notice, PageTitle } from '@/ui/card';
import { ColumnChart } from '@/ui/charts';
import { Dialog } from '@/ui/dialog';
import { SecretField, SelectField, TextField } from '@/ui/field';
import { FileField } from '@/ui/file-field';
import { KpiGrid } from '@/ui/kpi';
import { CalendarCard, type CalendarLink } from '@/pages/inspections/calendar-card';

type Home = { id: string; address: string };
type Soldly = { state: 'ok' | 'trouble' | 'paused' | 'ended'; name: string | null; goodAt: string | null; nextAt: string | null; canReconnect: boolean };
type Connection = {
    id: number; crm: string; code: string; on: boolean; steps: string[]; link: string | null; message: string | null; startedAt: string; firstAt: string | null; lastAt: string | null;
    mine: boolean; person: string | null; open: boolean; pausedByUs: boolean; homes: number; givesAddress: boolean; collectsFrom: string | null; ftp: { way: string; host: string; port: number; user: string; folder: string } | null; takesFtp: boolean; box: { user: string; password: string | null; loginAt: string | null } | null; problem: string | null;
    asked: boolean; ready: boolean; quiet: boolean; soldly: Soldly | null; fixing: number; waiting: number; held: { address: string; what: string }[]; compared: { at: string; missing: Home[]; extra: Home[] } | null;
};
type Question = { id: number; words: string; answer: string | null; homes: number; choices: { value: string; label: string }[] };
type Props = {
    crms: { key: string; label: string; open: boolean; had: boolean; button: boolean }[]; files: { id: string; name: string; at: string; status: string; homes: number; error: string | null }[]; runsAgency: boolean; wishes: string[]; connections: Connection[]; questions: Question[]; live: number;
    needing: { id: number; address: string; missing: string[] }[]; days: { at: string; total: number }[]; mayManage: boolean; mayConnect: boolean; canEmail: boolean; server: string | null; ports: { ftp: number; sftp: number }; calendar: CalendarLink | null;
};
const connectSoldly = () => router.post('/crm/soldly');
const homes = (count: number) => `${formatNumber(count)} ${count === 1 ? 'home' : 'homes'}`;

export default function Crm(props: Props) {
    const { connections } = props;
    const joined = connections.filter((one) => one.firstAt !== null);
    const begun = connections.filter((one) => one.firstAt === null);
    // The menu always opens the list. The steps of one CRM have their own address, so Back works too.
    const step = Number(new URLSearchParams(usePage().url.split('?')[1] ?? '').get('step'));
    const waiting = begun.find((one) => one.id === step) ?? begun.find((one) => one.soldly);
    const isList = !waiting && joined.length === 0;
    const refused = (usePage().props.errors as Record<string, string>).soldly;
    // While waiting for the first listing, the page looks often and moves on by itself.
    const wasWaiting = useRef(joined.length === 0);
    useEffect(() => {
        if (wasWaiting.current && joined.length > 0) window.scrollTo({ top: 0 });
        wasWaiting.current = joined.length === 0;
    }, [joined.length]);
    return (
        <>
            <Head title="Integrations" />
            <LookAgain key={waiting ? 'often' : 'calm'} every={waiting ? 2500 : 20000} />
            {waiting && !waiting.soldly && <Link href="/crm" className="mb-1 inline-flex min-h-11 items-center gap-1.5 font-semibold text-action-dark hover:underline"><ChevronLeft size={18} aria-hidden />All integrations</Link>}
            {refused && <div className="mb-4"><Notice tone="bad">{refused}</Notice></div>}
            {joined.filter((one) => one.held.length > 0).map((one) => <div key={one.id} className="mb-4 lg:mb-5"><Held id={one.id} crm={one.crm} homes={one.held} /></div>)}
            {joined.length > 0 && (!waiting || waiting.soldly) ? <Joined {...props} joined={joined} /> : <PageTitle title={waiting ? `Connect ${waiting.crm}` : 'Integrations'}>{waiting ? 'Your listings then come by themselves, and every change follows.' : 'Connect your CRM and your calendar. Each takes a few minutes.'}</PageTitle>}
            {waiting && (joined.length === 0 || !waiting.soldly) && <Progress at={2} />}
            {waiting?.soldly ? <Coming one={waiting} /> : waiting && <Waiting one={waiting} {...props} />}
            {!waiting && begun.length > 0 && <div className="mb-4 lg:mb-5"><Begun all={begun} /></div>}
            {(isList || waiting?.soldly && joined.length === 0) && <div className={isList ? 'grid gap-4 lg:grid-cols-[1.4fr_1fr] lg:items-start lg:gap-5' : 'max-w-xl'}>
                {isList && <Card title="Which CRM do you use?"><Choose {...props} /></Card>}
                {props.calendar && <CalendarCard calendar={props.calendar} renew />}
            </div>}
        </>
    );
}

/** Chosen, and no home has come yet. Someone can go on, or take it away. */
function Begun({ all }: { all: Connection[] }) {
    const [leaving, setLeaving] = useState<Connection | null>(null);
    return (
        <Card title="Not finished yet"><ul>{all.map((one) => <li key={one.id} className="flex flex-wrap items-center gap-3 border-t border-line py-3 first:border-0 first:pt-0 last:pb-0"><span aria-hidden className="size-3 shrink-0 animate-pulse rounded-pill bg-action" /><span className="min-w-0 flex-1 basis-48"><strong className="block text-lg">{one.crm}</strong><span className="text-ink-soft">{one.on ? 'Waiting for the first listing' : 'Paused'}</span></span>{one.mine && <span className="grid grid-cols-2 gap-2 max-sm:w-full sm:w-64"><Button look="line" className="px-3" aria-label={`Remove ${one.crm}`} onClick={() => setLeaving(one)}>Remove</Button><ButtonLink href={`/crm?step=${one.id}`} className="px-3">Continue</ButtonLink></span>}</li>)}</ul>
            <Dialog title={`Remove ${leaving?.crm ?? ''}?`} open={leaving !== null} onClose={() => setLeaving(null)}><p className="mb-4">No home has come through it yet, so nothing is lost. You can choose it again.</p><div className="grid grid-cols-2 gap-2.5"><Button look="line" onClick={() => setLeaving(null)}>Keep it</Button><Button look="danger" onClick={() => leaving && router.delete(`/crm/${leaving.id}`, { onSuccess: () => setLeaving(null) })}>Remove</Button></div></Dialog>
        </Card>
    );
}

/** The poll keeps its first speed, so a new speed needs a new one. */
function LookAgain({ every }: { every: number }) {
    usePoll(every);
    return null;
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
    const [naming, setNaming] = useState(false);
    const other = useForm({ crm: 'other', name: '', by_file: !(crms.find((one) => one.key === 'other')?.open ?? true) });
    if (!mayManage) return <Notice>Ask your agency owner to connect your CRM. It takes a few minutes.</Notice>;
    return (
        <>
            {!mayConnect && <div className="mb-4"><Notice tone="warn">You can connect once you are approved.</Notice></div>}
            <ul>
                {crms.filter((one) => !one.had).map((one) => (
                    <li key={one.key} className="flex flex-wrap items-center justify-between gap-3 border-t border-line py-3 first:border-0 first:pt-0">
                        <span><span className="block text-lg font-semibold">{one.label}</span><span className="text-ink-soft">{one.button ? 'Sign in to Soldly and say yes. That is all' : one.open ? 'Homes come by themselves' : one.key === 'soldly' ? 'With a file for now' : 'By FTP, or with a file'}</span></span>
                        <span className="flex flex-wrap items-center gap-2 max-sm:grid max-sm:w-full max-sm:*:w-full">
                            {!one.open && one.key !== 'other' && (wishes.includes(one.key) ? <Badge tone="good"><Check size={16} aria-hidden />We will tell you</Badge> : <Button look="line" className="px-3.5" aria-label={`Tell me when ${one.label} is ready`} onClick={() => router.post('/crm/wish', { crm: one.key }, { preserveScroll: true })}>Tell me when it is direct</Button>)}
                            {one.button ? <><Button className="px-3.5" disabled={!mayConnect} onClick={connectSoldly}><LogIn size={18} aria-hidden />Connect Soldly</Button><Button look="line" className="px-3.5" disabled={!mayConnect} onClick={() => router.post('/crm', { crm: one.key, by_file: !one.open })}>By address</Button></> : <Button className="px-3.5" aria-label={`Connect ${one.label}`} disabled={!mayConnect} onClick={() => (one.key === 'other' ? setNaming(true) : router.post('/crm', { crm: one.key, by_file: !one.open }))}>Connect</Button>}
                        </span>
                        {one.key === 'other' && naming && <form className="flex w-full flex-wrap items-end gap-2.5" onSubmit={(event) => { event.preventDefault(); other.post('/crm'); }}><div className="min-w-0 flex-1 basis-56"><TextField label="Which CRM is it?" placeholder="Such as Box+Dice" required maxLength={60} value={other.data.name} onChange={(event) => other.setData('name', event.target.value)} error={other.errors.name} /></div><Button type="submit" busy={other.processing} className="min-h-12 max-sm:w-full">Continue</Button></form>}
                    </li>
                ))}
            </ul>
        </>
    );
}

function Coming({ one }: { one: Connection }) {
    const ended = one.soldly?.state === 'ended';
    return (
        <Card>
            <div role="status" className="flex flex-col items-center py-8 text-center">
                <span aria-hidden className={`size-5 rounded-pill ${one.problem ? 'bg-warn' : 'animate-pulse bg-action'}`} />
                <h2 className="mt-4 text-2xl font-bold">{one.problem ? 'Not yet' : 'Your homes are on the way'}</h2>
                <p className="mt-1 max-w-md text-ink-soft">{one.problem ?? `Connected${one.soldly?.name ? ` to ${one.soldly.name}` : ''}. They arrive as drafts, and this page moves on by itself.`}</p>
                <div className="mt-5 flex flex-wrap justify-center gap-2">{ended ? <Button onClick={connectSoldly}>Reconnect Soldly</Button> : one.problem && <Button onClick={() => router.post(`/crm/${one.id}/check`, {}, { preserveScroll: true })}>Retry now</Button>}</div>
            </div>
        </Card>
    );
}

function Waiting({ one, canEmail, files, server, ports }: { one: Connection } & Props) {
    const [emailing, setEmailing] = useState(false);
    const [leaving, setLeaving] = useState(false);
    return (
        <div className="mb-5 grid gap-4 lg:grid-cols-[1.4fr_1fr] lg:items-start lg:gap-5">
            <div className="grid min-w-0 gap-4 lg:gap-5">
            {one.open ? <Card title="What to do">
                <ol className="space-y-4">
                    {one.steps.map((step, index) => <li key={step} className="flex gap-3"><span aria-hidden className="grid size-8 shrink-0 place-items-center rounded-pill bg-action font-semibold text-white">{index + 1}</span><span className="pt-0.5 text-lg wrap-anywhere">{step}</span></li>)}
                </ol>
                {one.message && <div className="mt-5"><pre className="rounded-control bg-canvas p-3.5 font-sans whitespace-pre-wrap wrap-anywhere">{one.message}</pre><div className="mt-2.5"><CopyButton text={one.message} label="Copy the message" /></div></div>}
                {one.givesAddress && one.mine && <div className="mt-5 border-t border-line pt-5"><Address one={one} /></div>}
            </Card> : <Notice>{one.crm} works by FTP, or with a file. We email you when {one.crm} also connects directly.</Notice>}
            {one.mine && one.takesFtp && <Card title="By FTP"><FtpWays one={one} server={server} ports={ports} /></Card>}
            {one.mine && <Card title={one.open ? 'Have an XML file?' : 'Add your file'}><p className="mb-4 text-ink-soft">Bring in all your homes now, with their photos.</p><AddFile id={one.id} /><Files files={files} /></Card>}
            </div>
            <div className="grid gap-4 lg:gap-5">
                <Card>
                    <div role="status" className="flex items-center gap-3">
                        <span aria-hidden className="size-3.5 shrink-0 animate-pulse rounded-pill bg-action" />
                        <span><strong className="block text-lg">{!one.on ? 'This link is paused' : one.asked && !one.ready ? 'We are asking your CRM company' : 'Waiting for your first listing'}</strong><span className="text-ink-soft">{one.asked && !one.ready ? 'You do not need to do anything yet.' : 'This page moves on by itself.'}</span></span>
                    </div>
                </Card>
                {one.crm !== 'Soldly' && one.open && <Card title="Your agency code"><p className="mb-3 text-3xl font-bold tracking-wider">{one.code}</p><CopyButton text={one.code} label="Copy the code" />{one.link && <><p className="mt-5 mb-1 font-medium">Your private link</p><code className="mb-3 block rounded-control bg-canvas p-3.5 text-sm wrap-anywhere">{one.link}</code><CopyButton text={one.link} label="Copy the link" /></>}</Card>}
                {one.mine && <div className="grid gap-2.5">{canEmail && one.open && <Button look="line" onClick={() => setEmailing(true)}><Mail size={18} aria-hidden />Email these steps</Button>}<Button look="line" onClick={() => setLeaving(true)}>Choose another CRM</Button></div>}
            </div>
            <Dialog title="Email these steps" open={emailing} onClose={() => setEmailing(false)}><EmailSteps id={one.id} done={() => setEmailing(false)} /></Dialog>
            <Dialog title="Choose another CRM?" open={leaving} onClose={() => setLeaving(false)}><p className="mb-4">We remove {one.crm} from this page.</p><Button className="w-full" onClick={() => router.delete(`/crm/${one.id}`, { onSuccess: () => setLeaving(false) })}>Yes, choose another</Button></Dialog>
        </div>
    );
}

function Joined(props: Props & { joined: Connection[] }) {
    const { joined, questions, live, needing, days, connections, files } = props;
    const [adding, setAdding] = useState(false);
    const on = connections.filter((one) => one.on);
    const open = questions.filter((one) => one.answer === null);
    const answered = questions.filter((one) => one.answer !== null);
    const last = joined.map((one) => one.lastAt).filter((at) => at !== null).sort().at(-1);
    const busy = joined.reduce((sum, one) => sum + one.waiting + one.fixing, 0);
    const quiet = joined.some((one) => one.quiet);
    const missing = joined.flatMap((one) => one.compared?.missing ?? []);
    const extra = joined.flatMap((one) => one.compared?.extra ?? []);
    return (
        <>
            <PageTitle title="Integrations" actions={props.mayConnect && props.crms.some((one) => !one.had) ? <Button onClick={() => setAdding(true)}><Plus size={19} aria-hidden />Add a CRM</Button> : undefined}>Change a listing in your CRM, and it changes here.</PageTitle>
            {quiet && <div className="mb-4"><Notice tone="warn">We have had no updates for a while. If you changed a listing, publish it again in your CRM. We are looking too.</Notice></div>}
            <KpiGrid items={[
                { label: 'On the market', value: formatNumber(live), note: 'From your CRM', tone: 'plain', href: '/listings' },
                { label: 'Last contact', value: last ? formatDateTime(last) : 'Not yet', note: busy ? `${busy} on the way` : 'All here', tone: busy || quiet ? 'warn' : 'good' },
                { label: 'Questions', value: String(open.length), note: open.length ? 'Answer once' : 'Nothing to answer', tone: open.length ? 'warn' : 'good' },
                { label: 'Missing details', value: needing.length === 50 ? '50+' : String(needing.length), note: needing.length ? 'Homes to finish' : 'Every home is complete', tone: needing.length ? 'warn' : 'good' },
            ]} />
            {on.length > 1 && <div className="mb-4"><Notice>A home that is in two CRMs shows once. It follows the CRM it came from first. Moving to a new CRM? Pause the old one, and its homes follow the new one.</Notice></div>}
            <section aria-label="Your CRMs" className="mb-5 grid gap-4 md:grid-cols-2 lg:gap-5 xl:grid-cols-3">{connections.map((one) => one.soldly ? <SoldlyCard key={one.id} one={one} soldly={one.soldly} /> : <Connected key={one.id} one={one} server={props.server} ports={props.ports} />)}</section>
            <div className="mb-5 grid gap-4 lg:grid-cols-[1.4fr_1fr] lg:items-start lg:gap-5">
                <div className="grid min-w-0 gap-4 lg:gap-5">
                    {open.length > 0 && <Card title="Please answer" note="we remember it">{open.map((one) => <Ask key={one.id} one={one} />)}</Card>}
                    {(missing.length > 0 || extra.length > 0) && <Card title="Different from your CRM">
                        {missing.length > 0 && <><p className="font-medium">On the market in your CRM, but not here. Publish them once to Social Real Estate.</p><Homes list={missing} /></>}
                        {extra.length > 0 && <><p className="font-medium">On the market here, but not in your CRM. Update them there.</p><Homes list={extra} /></>}
                    </Card>}
                    {needing.length > 0 && <Card title="Finish these in your CRM" note="they update by themselves"><ul>{needing.map((one) => <li key={one.id} className="border-t border-line py-2.5 first:border-0 first:pt-0"><Link href={`/listings/${one.id}`} className="inline-flex min-h-11 items-center font-semibold text-action-dark hover:underline">{one.address}</Link><p className="text-ink-soft">{one.missing.join('. ')}.</p></li>)}</ul></Card>}
                    {open.length === 0 && needing.length === 0 && missing.length === 0 && extra.length === 0 && <Card><p className="text-lg font-semibold">Everything is in order.</p><p className="text-ink-soft">There is nothing to do here.</p></Card>}
                    {files.length > 0 && <Card title="Your files"><Files files={files} /></Card>}
                    {props.calendar && <CalendarCard calendar={props.calendar} renew />}
                </div>
                <div className="grid min-w-0 gap-4 lg:gap-5">
                    <Card title="Homes updated" note="last 14 days"><ColumnChart title="Homes updated each day" name="Homes" labels={days.map((day) => formatDay(day.at))} values={days.map((day) => day.total)} /></Card>
                    {answered.length > 0 && <Card title="Your answers">{answered.map((one) => <Ask key={one.id} one={one} />)}</Card>}
                </div>
            </div>
            <Dialog title="Add a CRM" open={adding} onClose={() => setAdding(false)}><Choose {...props} /></Dialog>
        </>
    );
}

const standing = { ok: ['good', 'Working'], trouble: ['warn', 'Retrying'], paused: ['warn', 'Paused by Soldly'], ended: ['bad', 'Ended'] } as const;

/** Soldly by one button. Every problem says what it is, and has its own next step. */
function SoldlyCard({ one, soldly }: { one: Connection; soldly: Soldly }) {
    const [leaving, setLeaving] = useState(false);
    const [tone, word] = one.on || soldly.state === 'ended' ? standing[soldly.state] : (['warn', 'Paused'] as const);
    const ended = soldly.state === 'ended';
    return (
        <Card>
            <div className="flex items-start justify-between gap-3"><h2 className="text-xl font-bold">Soldly<span className="block text-base font-normal text-ink-soft">{one.person ? `${one.person}’s own` : 'Whole agency'}</span></h2><Badge tone={tone}>{word}</Badge></div>
            <dl className="my-4 grid grid-cols-[auto_1fr] gap-x-5 gap-y-2">
                <dt className="text-ink-soft">Homes on the market</dt><dd className="text-right text-lg font-bold">{formatNumber(one.homes)}</dd>
                {soldly.name && <><dt className="text-ink-soft">Soldly account</dt><dd className="text-right font-medium wrap-anywhere">{soldly.name}</dd></>}
                <dt className="text-ink-soft">Last good look</dt><dd className="text-right font-medium">{soldly.goodAt ? formatDateTime(soldly.goodAt) : 'Not yet'}</dd>
            </dl>
            {one.problem && <div className="mb-4"><Notice tone={ended ? 'bad' : 'warn'}>{one.problem}{soldly.nextAt && ` Next try ${formatDateTime(soldly.nextAt)}.`}</Notice></div>}
            {!one.on && one.pausedByUs && <div className="mb-4"><Notice tone="warn">We paused this one. Please contact us.</Notice></div>}
            <div className="flex flex-wrap gap-2">
                {one.on && !ended && <Button look={soldly.state === 'ok' ? 'line' : 'action'} className="px-3.5" onClick={() => router.post(`/crm/${one.id}/${soldly.state === 'ok' ? 'sync' : 'check'}`, {}, { preserveScroll: true })}><RefreshCw size={18} aria-hidden />{soldly.state === 'ok' ? 'Sync now' : 'Retry now'}</Button>}
                {one.mine && soldly.canReconnect && (ended || soldly.state === 'trouble') && !(one.pausedByUs && !one.on) && <Button look={ended ? 'action' : 'line'} className="px-3.5" onClick={connectSoldly}><LogIn size={18} aria-hidden />Reconnect Soldly</Button>}
                {one.mine && !ended && <Button look="line" className="px-3.5" onClick={() => setLeaving(true)}><Unplug size={18} aria-hidden />Disconnect</Button>}
            </div>
            <Dialog title="Disconnect Soldly?" open={leaving} onClose={() => setLeaving(false)}><p className="mb-4">Its {homes(one.homes)} stay on Social Real Estate, but changes in Soldly do not come here any more. Homes that are also in another CRM you have here follow that one.</p><Button className="w-full" onClick={() => router.delete(`/crm/${one.id}/soldly`, { preserveScroll: true, onSuccess: () => setLeaving(false) })}>Yes, disconnect</Button></Dialog>
        </Card>
    );
}

function Connected({ one, server, ports }: { one: Connection; server: string | null; ports: Props['ports'] }) {
    const [open, setOpen] = useState<'file' | 'address' | 'ftp' | 'pause' | null>(null);
    const close = () => setOpen(null);
    const turn = (on: boolean) => router.put(`/crm/${one.id}`, { on }, { preserveScroll: true, onSuccess: close });
    return (
        <Card>
            <div className="flex items-start justify-between gap-3">
                <h2 className="text-xl font-bold">{one.crm}<span className="block text-base font-normal text-ink-soft">{one.person ? `${one.person}’s own` : 'Whole agency'}</span></h2>
                {!one.on ? <Badge tone="warn">Paused</Badge> : one.problem ? <Badge tone="bad">Look</Badge> : one.firstAt ? <Badge tone="good">Working</Badge> : <Badge tone="info">Waiting</Badge>}
            </div>
            <dl className="my-4 grid grid-cols-[auto_1fr] gap-x-5 gap-y-2">
                <dt className="text-ink-soft">Homes on the market</dt><dd className="text-right text-lg font-bold">{formatNumber(one.homes)}</dd>
                <dt className="text-ink-soft">{one.collectsFrom ? 'Last look' : 'Last update'}</dt><dd className="text-right font-medium">{one.lastAt ? formatDateTime(one.lastAt) : 'Not yet'}</dd>
                <dt className="text-ink-soft">{one.collectsFrom ? 'We collect from' : one.box ? 'It sends to' : 'Agency code'}</dt><dd className="text-right font-medium wrap-anywhere">{one.collectsFrom ?? (one.box ? server : null) ?? one.code}</dd>
            </dl>
            {one.problem && one.on && <div className="mb-4"><Notice tone="warn">{one.problem}</Notice></div>}
            {!one.on && <div className="mb-4"><Notice tone="warn">{one.pausedByUs ? 'We paused this one. Please contact us.' : 'Changes in this CRM do not come here.'}</Notice></div>}
            <div className="flex flex-wrap gap-2">
                {one.on && <Button look="line" className="px-3.5" aria-label={`Check ${one.crm} now`} onClick={() => router.post(`/crm/${one.id}/check`, {}, { preserveScroll: true })}><RefreshCw size={18} aria-hidden />Check now</Button>}
                {one.mine && one.on && <Button look="line" className="px-3.5" aria-label={`Add a file from ${one.crm}`} onClick={() => setOpen('file')}><Upload size={18} aria-hidden />Add a file</Button>}
                {one.mine && one.on && one.takesFtp && <Button look="line" className="px-3.5" aria-label={`FTP for ${one.crm}`} onClick={() => setOpen('ftp')}><FolderSync size={18} aria-hidden />FTP</Button>}
                {one.mine && one.on && one.givesAddress && <Button look="line" className="px-3.5" aria-label={`Address for ${one.crm}`} onClick={() => setOpen('address')}><Link2 size={18} aria-hidden />Address</Button>}
                {one.mine && !one.pausedByUs && <Button look="line" className="px-3.5" aria-label={one.on ? `Pause ${one.crm}` : `Start ${one.crm}`} onClick={() => one.on ? setOpen('pause') : turn(true)}>{one.on ? 'Pause' : 'Start again'}</Button>}
            </div>
            <Dialog title={`Add a file from ${one.crm}`} open={open === 'file'} onClose={close}><AddFile id={one.id} done={close} /></Dialog>
            <Dialog title={`Address for ${one.crm}`} open={open === 'address'} onClose={close}><Address one={one} done={close} /></Dialog>
            <Dialog title={`FTP for ${one.crm}`} open={open === 'ftp'} onClose={close}><FtpWays one={one} server={server} ports={ports} done={close} /></Dialog>
            <Dialog title={`Pause ${one.crm}?`} open={open === 'pause'} onClose={close}><p className="mb-4">Its {homes(one.homes)} stay on Social Real Estate. Homes that are also in another CRM you have here follow that one from now on.</p><Button className="w-full" onClick={() => turn(false)}>Yes, pause it</Button></Dialog>
        </Card>
    );
}

function AddFile({ id, done }: { id: number; done?: () => void }) {
    const form = useForm<{ files: File[] }>({ files: [] });
    const errors = form.errors as Record<string, string>;
    const most = 20;
    const isTooMany = form.data.files.length > most;
    const wrong = isTooMany ? `You chose ${form.data.files.length} files. Add ${most} at a time.` : errors.file ?? errors.files ?? Object.entries(errors).find(([key]) => key.startsWith('files.'))?.[1];
    return <form className="space-y-4" onSubmit={(event) => { event.preventDefault(); form.post(`/crm/${id}/upload`, { forceFormData: true, preserveScroll: true, onSuccess: () => { form.reset(); done?.(); } }); }}><FileField label="ReaXML files" help="One or many, up to 20. Each ends in .xml, up to 50 MB" accept=".xml,text/xml" file={form.data.files[0] ?? null} count={form.data.files.length} onMany={(files) => form.setData('files', files)} onChange={(file) => form.setData('files', file ? [file] : [])} error={wrong} /><Button type="submit" disabled={form.data.files.length === 0 || isTooMany} busy={form.processing} className="w-full">Bring in the homes</Button></form>;
}

function Address({ one, done }: { one: Connection; done?: () => void }) {
    const form = useForm({ address: '' });
    return <form className="space-y-4" onSubmit={(event) => { event.preventDefault(); form.put(`/crm/${one.id}/address`, { preserveScroll: true, onSuccess: () => { form.reset(); done?.(); } }); }}><TextField label={`Address from ${one.crm === 'Another CRM' ? 'your CRM' : one.crm}`} type="url" inputMode="url" autoComplete="off" required help={one.collectsFrom ? `We collect from ${one.collectsFrom} now. A new address takes its place.` : 'It starts with https:// and is kept secret'} value={form.data.address} onChange={(event) => form.setData('address', event.target.value)} error={form.errors.address} /><Button type="submit" busy={form.processing} busyText="Trying it" className="w-full">Try it and save</Button></form>;
}

/** Some CRMs leave files on their own server. Others send them to us. The agency says which one it has. */
function FtpWays({ one, server, ports, done }: { one: Connection; server: string | null; ports: Props['ports']; done?: () => void }) {
    const [way, setWay] = useState<'ours' | 'theirs'>(one.ftp ? 'theirs' : 'ours');
    const name = one.crm === 'Another CRM' ? 'your CRM' : one.crm;
    return (
        <>
            <fieldset className="mb-5"><legend className="sr-only">Which way</legend><div className="grid gap-2.5 sm:grid-cols-2">{([['ours', `Give ${name} your FTP details`, `We make a server login for you. ${name === 'your CRM' ? 'Your CRM' : name} sends your homes there.`], ['theirs', `Use the FTP server of ${name}`, 'You enter its details here, and we collect your homes.']] as const).map(([value, title, text]) => <label key={value} className="flex cursor-pointer flex-col rounded-card border-2 border-line p-3.5 has-checked:border-action has-focus-visible:outline-3 has-focus-visible:outline-offset-2 has-focus-visible:outline-action"><input type="radio" name={`way-${one.id}`} aria-label={title} className="sr-only" checked={way === value} onChange={() => setWay(value)} /><strong>{title}</strong><span className="text-sm text-ink-soft">{text}</span></label>)}</div></fieldset>
            {way === 'ours' ? server ? <Box one={one} server={server} ports={ports} /> : <Notice tone="warn"><strong className="block">Our FTP server is not switched on yet</strong>Social Real Estate switches it on. Your login then shows here. Until then use the other way, or add a file below.</Notice> : <Ftp one={one} done={done} />}
        </>
    );
}

function Box({ one, server, ports }: { one: Connection; server: string; ports: Props['ports'] }) {
    const [emailing, setEmailing] = useState(false);
    const [busy, setBusy] = useState(false);
    // The page looks for news by itself, and the password comes only once. So it is kept here until they leave.
    const [password, setPassword] = useState(one.box?.password ?? null);
    const make = () => router.post(`/crm/${one.id}/box`, {}, { preserveScroll: true, preserveState: true, onStart: () => setBusy(true), onSuccess: (page) => setPassword((page.props as unknown as Props).connections.find((now) => now.id === one.id)?.box?.password ?? null), onFinish: () => setBusy(false) });
    if (!one.box) return <><p className="mb-4 text-ink-soft">We make a folder that only your CRM can use.{one.ftp && ' It takes the place of the server we collect from now.'}</p><Button className="w-full" busy={busy} onClick={make}>Get my FTP details</Button></>;
    const rows = [['Server', server], ['Port', `${ports.ftp} for FTP, or ${ports.sftp} for SFTP`], ['User name', one.box.user], ['Password', password], ['Folder', '/']] as const;
    return (
        <>
            {password && <div className="mb-4"><Notice tone="warn">Copy the password now. We cannot show it again.</Notice></div>}
            <dl className="divide-y divide-line rounded-card border border-line">{rows.map(([label, value]) => <div key={label} className="grid min-h-14 grid-cols-[1fr_auto] items-center gap-x-3 px-4 py-1.5"><dt className="self-end text-sm text-ink-soft">{label}</dt><dd className="col-start-1 self-start font-semibold wrap-anywhere">{value ?? 'Only you have it'}</dd>{value && ['Server', 'User name', 'Password'].includes(label) && <dd className="col-start-2 row-span-2 row-start-1"><CopyButton text={value} label="Copy" name={label} /></dd>}</div>)}</dl>
            {password && <div className="mt-3"><CopyButton text={[...rows.map(([label, value]) => `${label}: ${value}`), 'Format: ReaXML'].join('\n')} label="Copy all, to send to your CRM" /></div>}
            <ol className="my-4 list-decimal space-y-1.5 pl-5"><li>In {one.crm === 'Another CRM' ? 'your CRM' : one.crm}, open the settings for sending listings, or ask its support team.</li><li>Enter these details, and choose ReaXML.</li><li>Send one listing. It shows here in a minute or two.</li></ol>
            <p role="status" className="mb-4 font-medium">{one.box.loginAt ? `Your CRM last signed in ${formatDateTime(one.box.loginAt)}.` : 'Your CRM has not signed in yet.'}</p>
            <Button look="line" className="mb-2.5 w-full" onClick={() => setEmailing(!emailing)}><Mail size={18} aria-hidden />Email these details</Button>
            {emailing && <div className="mb-4 rounded-card bg-canvas p-4"><p className="mb-3 text-sm text-ink-soft">We leave the password out, because others can read an email. Give it by phone.</p><EmailSteps id={one.id} done={() => setEmailing(false)} /></div>}
            {!password && <Button look="line" className="w-full" busy={busy} onClick={make}>Make a new password</Button>}
            {!password && <p className="mt-2 text-sm text-ink-soft">The old password stops at once, so enter the new one in your CRM.</p>}
        </>
    );
}

const ways = [{ value: 'ftp', label: 'FTP' }, { value: 'ftps', label: 'FTPS, encrypted' }, { value: 'sftp', label: 'SFTP, encrypted' }];
const usual: Record<string, string> = { ftp: '21', ftps: '21', sftp: '22' };

function Ftp({ one, done }: { one: Connection; done?: () => void }) {
    const [works, setWorks] = useState<string | null>(null);
    const form = useForm({ way: one.ftp?.way ?? 'ftp', host: one.ftp?.host ?? '', port: String(one.ftp?.port ?? 21), user: one.ftp?.user ?? '', password: '', folder: one.ftp?.folder ?? '' });
    const send = (save: boolean) => { setWorks(null); form.transform((now) => ({ ...now, save })); form.put(`/crm/${one.id}/ftp`, { preserveScroll: true, onSuccess: (page) => { const words = (page.props.flash as { message: string | null }).message; if (save) { form.setData('password', ''); done?.(); } else setWorks(words); } }); };
    const text = (key: 'host' | 'port' | 'user' | 'folder') => ({ value: form.data[key], error: form.errors[key], autoComplete: 'off', autoCapitalize: 'none', spellCheck: false, onChange: (event: { target: { value: string } }) => { setWorks(null); form.setData(key, event.target.value); } });
    return (
        <form className="space-y-4" onSubmit={(event) => { event.preventDefault(); send(true); }}>
            <SelectField label="Kind of connection" options={ways} value={form.data.way} error={form.errors.way} help={form.data.way === 'ftp' ? 'Plain FTP is not encrypted. Choose one of the others if your CRM offers it.' : undefined} onChange={(event) => { setWorks(null); form.setData((now) => ({ ...now, way: event.target.value, port: now.port === usual[now.way] ? usual[event.target.value] ?? now.port : now.port })); }} />
            <div className="grid grid-cols-[1fr_6rem] gap-3"><TextField label="Server" required placeholder="ftp.yourcrm.com.au" {...text('host')} /><TextField label="Port" required inputMode="numeric" maxLength={5} {...text('port')} /></div>
            <TextField label="User name" required {...text('user')} />
            <SecretField label="Password" required={!one.ftp} help={one.ftp ? 'Leave empty to keep the one we have' : 'Kept encrypted, and never shown again'} autoComplete="new-password" value={form.data.password} error={form.errors.password} onChange={(event) => { setWorks(null); form.setData('password', event.target.value); }} />
            <TextField label="Folder" help="Leave empty for the first folder" placeholder="/listings" {...text('folder')} />
            {works && <Notice tone="good">{works}</Notice>}
            <div className="grid gap-2.5 sm:grid-cols-2"><Button look="line" busy={form.processing} busyText="Trying it" onClick={() => send(false)}>Test connection</Button><Button type="submit" busy={form.processing} busyText="Trying it">Save</Button></div>
            <p className="text-sm text-ink-soft">We only read. We never change or remove a file on this server.</p>
        </form>
    );
}

function Files({ files }: { files: Props['files'] }) {
    if (files.length === 0) return null;
    return <ul className="mt-4 first:mt-0">{files.map((one) => <li key={one.id} className="flex items-start justify-between gap-3 border-t border-line py-2.5"><span className="min-w-0"><span className="block font-medium wrap-anywhere">{one.name}</span><span className="text-ink-soft">{one.status === 'failed' ? 'We could not read this file. Please save it again as ReaXML.' : formatDateTime(one.at)}</span></span>{one.status === 'done' ? <Badge tone="good">{homes(one.homes)}</Badge> : one.status === 'failed' ? <Badge tone="bad">Not read</Badge> : <Badge tone="info">Reading</Badge>}</li>)}</ul>;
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

function CopyButton({ text, label, name }: { text: string; label: string; name?: string }) {
    const [copied, setCopied] = useState(false);
    return <Button look="line" className={name ? 'shrink-0 px-3.5' : ''} aria-label={name ? `Copy ${name}` : undefined} onClick={() => copyText(text).then(() => { setCopied(true); setTimeout(() => setCopied(false), 2500); })}>{copied ? <Check size={18} aria-hidden /> : <Copy size={18} aria-hidden />}<span aria-live="polite">{copied ? 'Copied' : label}</span></Button>;
}

/** Many homes would leave the site at once. The agency says if that is right, because a stolen login could do it too. */
function Held({ id, crm, homes }: { id: number; crm: string; homes: { address: string; what: string }[] }) {
    const [busy, setBusy] = useState<boolean | null>(null);
    const answer = (right: boolean) => { setBusy(right); router.post(`/crm/${id}/held`, { right }, { preserveScroll: true, onFinish: () => setBusy(null) }); };
    return (
        <Card title={`Is this right? ${crm === 'Another CRM' ? 'Your CRM' : crm} wants to change ${homes.length} homes`}>
            <p className="text-ink-soft">That is more than on a normal day, so we ask first. Your homes stay as they are until you answer.</p>
            <ul className="mt-3 max-h-80 overflow-y-auto">{homes.map((one) => <li key={one.address} className="flex justify-between gap-3 border-t border-line py-2 first:border-0"><span className="min-w-0 truncate font-medium">{one.address}</span><span className="shrink-0 text-sm text-ink-soft">{one.what}</span></li>)}</ul>
            <div className="mt-5 grid gap-2.5 sm:grid-cols-2"><Button className="w-full" busy={busy === false} busyText="One moment" onClick={() => answer(false)}>No, keep my homes</Button><Button look="line" className="w-full" busy={busy === true} busyText="One moment" onClick={() => answer(true)}>Yes, we changed them</Button></div>
        </Card>
    );
}

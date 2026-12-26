import { Head, Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { formatDateTime, formatDay, formatNumber, formatShortDay } from '@/lib/format';
import { sendForm } from '@/lib/post-json';
import type { AiOffer } from '@/ui/ai-tools';
import { ButtonLink } from '@/ui/button';
import { Badge, Card, Empty, Notice, PageTitle } from '@/ui/card';
import { ColumnChart } from '@/ui/charts';
import { Toggle } from '@/ui/field';
import { ArrowRight, ChevronDown, Kanban, Plus, Sparkles } from '@/ui/icons';
import { KpiGrid } from '@/ui/kpi';
import { looks, readySigns, states, type Flow, type RunLine } from './parts';

type Ready = { key: string; name: string; about: string; sign: string; have: boolean };
type Props = { flows: (Flow & { month: number; last: string | null })[]; ready: Ready[]; counts: { on: number; all: number; runs: number; done: number; saved: number }; days: { at: string; total: number }[]; runs: RunLine[]; ai: AiOffer };

export default function Workflows({ flows, ready, counts, days, runs, ai }: Props) {
    const errors = usePage().props.errors as Record<string, string>;
    return (
        <>
            <Head title="Workflows" />
            <PageTitle title="Workflows" actions={<ButtonLink href="/workflows/new"><Plus size={19} aria-hidden />Build one</ButtonLink>}>When something happens, the website does the next thing for you.</PageTitle>
            {errors.on && <div className="mb-4"><Notice tone="bad">{errors.on}</Notice></div>}
            <Wish ai={ai} ready={ready} />
            <KpiGrid items={[
                { label: 'Switched on', value: `${counts.on} of ${counts.all}`, note: counts.all === 0 ? 'Pick one below' : 'Yours, in this role', tone: counts.on > 0 ? 'good' : 'plain' }, { label: 'Started in 30 days', value: formatNumber(counts.runs), note: 'By themselves', tone: 'plain', trend: days.map((one) => one.total) },
                { label: 'Things done for you', value: formatNumber(counts.done), note: 'Tasks, answers and reminders', tone: counts.done > 0 ? 'good' : 'plain' }, { label: 'Time saved', value: counts.saved < 60 ? `${counts.saved} min` : `${Math.round(counts.saved / 6) / 10} h`, note: 'About, in 30 days', tone: 'plain' },
            ]} />
            <div className="grid gap-4 xl:grid-cols-[1.7fr_1fr] xl:items-start xl:gap-5">
                <div className="grid min-w-0 gap-4 lg:gap-5">
                    <Card title="Your workflows">{flows.length === 0 ? <Empty title="None yet" icon={Kanban}>Say what you need in the box above, or start with a ready one.</Empty> : <ul>{flows.map((one) => <Line key={one.id} flow={one} />)}</ul>}</Card>
                    <Card title="Ready to use" note="read, change, switch on"><ul className="grid gap-3 sm:grid-cols-2">{ready.map((one) => <Start key={one.key} one={one} />)}</ul></Card>
                </div>
                <div className="grid min-w-0 gap-4 lg:gap-5">
                    {days.some((one) => one.total > 0) && <Card title="Started each day" note="last 14 days"><ColumnChart title="Workflows each day" name="Started" height={180} labels={days.map((one) => formatDay(one.at))} values={days.map((one) => one.total)} /></Card>}
                    <Card title="What happened">{runs.length === 0 ? <p className="text-ink-soft">Each time a workflow runs, you see here what it did and why.</p> : <ul>{runs.map((one) => <History key={one.id} run={one} />)}</ul>}</Card>
                </div>
            </div>
        </>
    );
}

/** Plain words first. The AI builds it; without AI, the ready ones that fit are shown. */
function Wish({ ai, ready }: { ai: AiOffer; ready: Ready[] }) {
    const [wish, setWish] = useState('');
    const [busy, setBusy] = useState(false);
    const [like, setLike] = useState<string[] | null>(null);
    const [problem, setProblem] = useState<string | null>(null);
    const cost = ai.costs['flow-draft'] ?? 0;
    const build = async () => {
        setBusy(true); setProblem(null); setLike(null);
        const sent = await sendForm<{ built: boolean; like: string[]; problem: string | null }>('/workflows/draft', { wish });
        setBusy(false);
        if (!sent.ok) { setProblem(Object.values(sent.errors)[0] ?? 'That did not work.'); return; }
        // The next page shows it as a draft. Nothing is saved or switched on here.
        if (sent.answer.built) { router.visit('/workflows/new?from=words'); return; }
        setLike(sent.answer.like);
        if (ai.on) setProblem(sent.answer.problem);
    };
    const found = like === null ? [] : like.map((key) => ready.find((one) => one.key === key)).filter((one) => one !== undefined);
    return (
        <section aria-label="Say what you need" className="mb-5 rounded-2xl bg-[linear-gradient(115deg,#141a26,#0d6efd)] p-4 text-white shadow-[0_10px_30px_#0b6cf026] sm:p-6">
            <label htmlFor="wish" className="flex items-center gap-2.5 text-lg font-bold sm:text-xl"><Sparkles size={23} aria-hidden className="text-[#ffcf5c]" />What should happen by itself?</label>
            <form className="mt-3 flex flex-col gap-2.5 md:flex-row" onSubmit={(event) => { event.preventDefault(); void build(); }}>
                <textarea id="wish" rows={2} maxLength={600} value={wish} onChange={(event) => setWish(event.target.value)} placeholder="When a new lead comes in after 6 pm, answer them and remind me at 8 in the morning" className="min-h-14 flex-1 rounded-control border-0 bg-white px-4 py-3 text-ink placeholder:text-ink-soft" />
                <button type="submit" disabled={busy || wish.trim().length < 8} aria-busy={busy} className="min-h-13 rounded-control bg-white px-6 font-semibold text-action-dark transition hover:bg-action-soft disabled:cursor-not-allowed disabled:opacity-70 md:w-44">{busy ? 'Building' : ai.on ? 'Build it' : 'Find one'}</button>
            </form>
            <p className="mt-2 text-sm text-white/80">{ai.on ? `Uses ${cost} AI ${cost === 1 ? 'credit' : 'credits'}. You check it before it is switched on.` : 'AI is not switched on yet, so we look in the ready ones.'}</p>
            {problem && <p role="alert" className="mt-3 rounded-control bg-white/15 px-4 py-3 font-medium">{problem}</p>}
            {like !== null && <div role="status" className="mt-3">{found.length === 0 ? <p className="rounded-control bg-white/15 px-4 py-3">No ready one fits. Press Build one, and put it together yourself.</p> : <><p className="mb-2 font-medium">These come close:</p><ul className="grid gap-2 sm:grid-cols-3">{found.map((one) => <li key={one.key}><Link href={`/workflows/new?ready=${one.key}`} className="flex h-full min-h-13 items-center gap-3 rounded-control bg-white px-4 py-3 font-semibold text-ink hover:text-action-dark">{one.name}<ArrowRight size={17} aria-hidden className="ml-auto" /></Link></li>)}</ul></>}</div>}
        </section>
    );
}

function Line({ flow }: { flow: Props['flows'][number] }) {
    return (
        <li className="flex items-center gap-3 border-t border-line py-3.5 first:border-0 first:pt-0 last:pb-0">
            <Link href={`/workflows/${flow.id}`} className="group min-w-0 flex-1">
                <span className="flex flex-wrap items-center gap-x-2.5 gap-y-1"><strong className="font-semibold group-hover:text-action-dark">{flow.name}</strong>{flow.is_team && <Badge tone="info">Team</Badge>}</span>
                <span className="block text-sm text-ink-soft">{flow.when}</span>
                <span className="mt-2 flex flex-wrap items-center gap-1.5">{flow.does.map((type, at) => { const { icon: Icon, colour, label } = looks[type]; return <span key={at} className="flex items-center gap-1.5">{at > 0 && <span aria-hidden className="h-0.5 w-2.5 bg-line-strong" />}<span title={label} className={`grid size-8 place-items-center rounded-lg ${colour}`}><Icon size={16} aria-hidden /><span className="sr-only">{label}</span></span></span>; })}</span>
                {flow.whyOff ? <span className="mt-2 block text-sm font-medium text-bad">{flow.whyOff}</span> : <span className="mt-2 block text-sm text-ink-soft">{flow.month === 0 ? 'Did not run in 30 days' : `Ran ${formatNumber(flow.month)} ${flow.month === 1 ? 'time' : 'times'} in 30 days`}{flow.last && `, last on ${formatShortDay(flow.last)}`}</span>}
            </Link>
            <Toggle on={flow.on} label={`${flow.name} is on`} onChange={(on) => router.put(`/workflows/${flow.id}/switch`, { on }, { preserveScroll: true })} />
        </li>
    );
}

function Start({ one }: { one: Ready }) {
    const Icon = readySigns[one.sign] ?? Kanban;
    return <li><Link href={`/workflows/new?ready=${one.key}`} className="group flex h-full gap-3.5 rounded-2xl border border-line p-4 transition hover:-translate-y-0.5 hover:border-action"><span aria-hidden className="grid size-11 shrink-0 place-items-center rounded-xl bg-action-soft text-action-dark"><Icon size={21} /></span><span className="min-w-0"><strong className="flex flex-wrap items-center gap-2 font-semibold group-hover:text-action-dark">{one.name}{one.have && <Badge tone="good">You have it</Badge>}</strong><span className="block text-sm text-ink-soft">{one.about}</span></span></Link></li>;
}

export function History({ run }: { run: RunLine }) {
    const [open, setOpen] = useState(false);
    const [tone, word, Icon] = states[run.status];
    return (
        <li className="border-t border-line first:border-0">
            <button type="button" aria-expanded={open} onClick={() => setOpen(!open)} className="flex min-h-15 w-full items-center gap-3 py-2.5 text-left"><span className="min-w-0 flex-1"><strong className="block truncate font-semibold">{run.title}</strong><span className="block truncate text-sm text-ink-soft">{run.name}, {formatDateTime(run.at)}</span></span><Badge tone={tone}><Icon size={14} aria-hidden />{word}</Badge><ChevronDown size={17} aria-hidden className={`shrink-0 text-ink-soft transition ${open ? 'rotate-180' : ''}`} /></button>
            {open && <ol className="mb-3.5 ml-1.5 grid gap-2.5 border-l-2 border-line pl-4">{run.log.map((line, at) => <li key={at} className="relative text-sm before:absolute before:top-1.5 before:-left-[1.32rem] before:size-2.5 before:rounded-pill before:bg-action"><span className={line.ok ? '' : 'text-warn'}>{line.words}</span><span className="block text-ink-soft">{formatDateTime(line.at)}</span></li>)}{run.status === 'waiting' && run.due && <li className="text-sm text-ink-soft">Goes on {formatDateTime(run.due)}</li>}{run.log.length === 0 && <li className="text-sm text-ink-soft">It just started.</li>}</ol>}
        </li>
    );
}

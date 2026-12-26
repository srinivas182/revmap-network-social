import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { formatDay, formatNumber } from '@/lib/format';
import type { AiOffer } from '@/ui/ai-tools';
import { Button } from '@/ui/button';
import { Badge, Card, Empty, PageTitle } from '@/ui/card';
import { ColumnChart } from '@/ui/charts';
import { Dialog } from '@/ui/dialog';
import { Face } from '@/ui/face';
import { CalendarDays, Check, ChevronLeft, ChevronRight, CircleHelp, ClipboardList, List, MessageCircle, Plus, RefreshCw } from '@/ui/icons';
import { KpiGrid } from '@/ui/kpi';
import { Chips } from '../sharing/tabs';
import { TaskForm } from './form';
import { clock, dayWords, plus, weekday, type Job, type Mate, type Ready, type Whole } from './parts';
import { TaskWhole } from './whole';

type Also = { title: string; detail: string; action: string; href: string; tone: 'bad' | 'warn' | 'info' | 'good' | 'plain' };
type Props = { who: 'mine' | 'given' | 'team'; hasTeam: boolean; mayGive: boolean; person: number | null; today: string; jobs: Job[]; done: Job[]; opened: Whole | null; counts: { late: number; today: number; open: number; week: number; asked: number }; days: { at: string; total: number }[]; team: Mate[]; lists: Ready[]; repeats: Record<string, string>; also: Also[]; ai: AiOffer };
const parts = [['late', 'Late', 'text-bad'], ['today', 'Today', 'text-ink'], ['soon', 'Coming', 'text-ink'], ['free', 'Without a day', 'text-ink']] as const;

/** One list for everything someone has to do: what they wrote themselves, what others gave them, and what the platform noticed. */
export default function Tasks(props: Props) {
    const { who, hasTeam, mayGive, person, today, jobs, done, opened, counts, days, team, lists, repeats, also, ai } = props;
    // The server knows the address too, so both draw the same page.
    const from = new URLSearchParams(usePage().url.split('?')[1] ?? '');
    const [open, setOpen] = useState<Whole | null>(opened);
    const [form, setForm] = useState<'new' | 'change' | null>(() => (from.get('new') ? 'new' : null));
    const [view, setView] = useState<'list' | 'week'>('list');
    const [seeDone, setSeeDone] = useState(false);
    const close = () => { setOpen(null); setForm(null); if (window.location.search.includes('open=') || window.location.search.includes('new=')) window.history.replaceState(window.history.state, '', who === 'mine' ? '/tasks' : `/tasks?who=${who}`); };
    const show = (job: Job) => void fetch(`/tasks/${job.id}`, { headers: { Accept: 'application/json' } }).then((one) => (one.ok ? (one.json() as Promise<Whole>) : null)).then((one) => one && setOpen(one)).catch(() => undefined);
    const tick = (job: Job) => router.put(`/tasks/${job.id}/done`, { done: job.doneAt === null }, { preserveScroll: true });
    return (
        <>
            <Head title="Tasks" />
            <PageTitle title={who === 'mine' ? 'My tasks' : who === 'given' ? 'Tasks I gave' : 'Tasks of the team'} actions={<Button onClick={() => setForm('new')}><Plus size={19} aria-hidden />New task</Button>}>{counts.late > 0 ? `${counts.late} late. Start with one of those.` : counts.today > 0 ? `${counts.today} for today.` : 'Nothing is late.'}</PageTitle>
            <div className="mb-5 flex flex-wrap items-center justify-between gap-3">
                <Chips label="Whose tasks" items={[{ key: 'mine', label: 'Mine' }, ...(mayGive || who === 'given' ? [{ key: 'given' as const, label: 'I gave', ...(counts.asked > 0 ? { total: counts.asked } : {}) }] : []), ...(hasTeam ? [{ key: 'team' as const, label: 'Team' }] : [])]} value={who} onChange={(key) => router.get('/tasks', key === 'mine' ? {} : { who: key }, { preserveState: false })} />
                <div role="group" aria-label="How it looks" className="flex rounded-control bg-surface p-1 shadow-[0_1px_2px_#1018260a,0_6px_20px_#1018260d]">{([['list', 'List', List], ['week', 'Week', CalendarDays]] as const).map(([key, label, Icon]) => <button key={key} type="button" aria-pressed={view === key} onClick={() => setView(key)} className={`flex min-h-10 items-center gap-2 rounded-lg px-4 font-medium ${view === key ? 'bg-action-soft text-action-dark' : 'text-ink-soft'}`}><Icon size={18} aria-hidden />{label}</button>)}</div>
            </div>
            {who === 'mine' && <Quick />}
            <KpiGrid items={[
                { label: 'Late', value: formatNumber(counts.late), note: counts.late === 0 ? 'Well done' : 'Do one now', tone: counts.late === 0 ? 'good' : 'bad' }, { label: 'For today', value: formatNumber(counts.today), note: 'By the clock', tone: counts.today > 0 ? 'warn' : 'plain' },
                { label: 'Open tasks', value: formatNumber(counts.open), note: 'In all', tone: 'plain' }, { label: 'Done this week', value: formatNumber(counts.week), note: 'Since Monday', tone: counts.week > 0 ? 'good' : 'plain', trend: days.map((one) => one.total) },
            ]} />
            {who === 'team' && team.length > 0 && <div className="mb-4 lg:mb-5"><Card title="Who has what">
                <ul className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">{team.map((one) => { const all = one.open + one.done; return <li key={one.id}><Link href={person === one.id ? '/tasks?who=team' : `/tasks?who=team&person=${one.id}`} aria-current={person === one.id ? 'true' : undefined} className="flex h-full items-center gap-4 rounded-2xl border border-line p-3.5 transition hover:border-action aria-[current]:border-action aria-[current]:bg-action-soft"><Face person={one} size={46} /><span className="min-w-0 flex-1"><strong className="block truncate font-semibold">{one.name}</strong><span className="block text-sm text-ink-soft">{one.open} open{one.late > 0 && <strong className="text-bad">, {one.late} late</strong>}</span><span aria-hidden className="mt-1.5 flex h-1.5 overflow-hidden rounded-pill bg-line"><span className="bg-bad" style={{ width: `${all ? (one.late / all) * 100 : 0}%` }} /><span className="bg-chart-1" style={{ width: `${all ? ((one.open - one.late) / all) * 100 : 0}%` }} /><span className="bg-chart-3" style={{ width: `${all ? (one.done / all) * 100 : 0}%` }} /></span></span></Link></li>; })}</ul>
                <p className="mt-3 flex flex-wrap gap-x-5 gap-y-1 text-sm text-ink-soft">{[['bg-bad', 'Late'], ['bg-chart-1', 'Open'], ['bg-chart-3', 'Done in 30 days']].map(([colour, label]) => <span key={label} className="flex items-center gap-2"><span aria-hidden className={`size-3 rounded-sm ${colour}`} />{label}</span>)}</p>
            </Card></div>}
            {view === 'week' ? <Week jobs={jobs} today={today} who={who} show={show} /> : (
                <div className={also.length > 0 || days.some((one) => one.total > 0) ? 'grid gap-4 xl:grid-cols-[1.7fr_1fr] xl:items-start xl:gap-5' : ''}>
                    <div className="grid min-w-0 gap-4 lg:gap-5">
                        {jobs.length === 0 ? <Card><Empty title={who === 'mine' ? 'Nothing to do' : 'No open tasks'} icon={ClipboardList}>{who === 'mine' ? 'Write one line above, such as: Call Mia tomorrow 3pm.' : 'Press New task and choose who does it.'}</Empty></Card> : parts.map(([key, label, colour]) => { const some = jobs.filter((one) => one.when === key); return some.length > 0 && <Card key={key}><h2 className={`mb-1 flex items-center gap-2.5 text-lg font-bold ${colour}`}>{label}<span className="rounded-pill bg-canvas px-2.5 py-0.5 text-sm font-semibold text-ink-soft">{some.length}</span></h2><ul>{some.map((one) => <Line key={one.id} job={one} today={today} who={who} show={() => show(one)} tick={() => tick(one)} />)}</ul></Card>; })}
                        {done.length > 0 && <Card><button type="button" aria-expanded={seeDone} onClick={() => setSeeDone(!seeDone)} className="flex min-h-11 w-full items-center gap-2.5 text-left text-lg font-bold">Done<span className="rounded-pill bg-canvas px-2.5 py-0.5 text-sm font-semibold text-ink-soft">{done.length}</span><ChevronRight size={19} aria-hidden className={`ml-auto transition ${seeDone ? 'rotate-90' : ''}`} /></button>{seeDone && <ul>{done.map((one) => <Line key={one.id} job={one} today={today} who={who} show={() => show(one)} tick={() => tick(one)} />)}</ul>}</Card>}
                    </div>
                    <div className="grid min-w-0 gap-4 lg:gap-5">
                        {also.length > 0 && <Card title="Also waiting for you"><ul>{also.map((one) => <li key={`${one.href}${one.title}`} className="border-t border-line first:border-0"><Link href={one.href} className="flex min-h-15 items-center gap-3 py-2.5 hover:text-action-dark"><span aria-hidden className={`size-2.5 shrink-0 rounded-pill ${one.tone === 'bad' ? 'bg-bad' : one.tone === 'warn' ? 'bg-chart-2' : 'bg-chart-1'}`} /><span className="min-w-0 flex-1"><strong className="block font-semibold">{one.title}</strong><span className="line-clamp-2 text-sm text-ink-soft">{one.detail}</span></span><span className="flex items-center gap-1 font-semibold whitespace-nowrap text-action-dark">{one.action}<ChevronRight size={16} aria-hidden /></span></Link></li>)}</ul></Card>}
                        {days.some((one) => one.total > 0) && <Card title="Done each day" note="last 14 days"><ColumnChart title="Done each day" name="Done" height={180} labels={days.map((one) => formatDay(one.at))} values={days.map((one) => one.total)} /></Card>}
                    </div>
                </div>
            )}
            <Dialog title={form === 'change' ? 'Change this task' : 'New task'} open={form !== null} onClose={close}>{form !== null && <TaskForm job={form === 'change' ? (open ?? undefined) : undefined} {...{ today, mayGive, lists, repeats, ai }} title={from.get('title') ?? undefined} about={from.get('about') ?? undefined} link={from.get('link') ?? undefined} done={close} />}</Dialog>
            <Dialog title="Task" open={open !== null && form === null} onClose={() => { if (form === null) close(); }}>{open && form === null && <TaskWhole key={open.id} job={open} today={today} change={() => setForm('change')} close={close} />}</Dialog>
        </>
    );
}

/** One line is enough. The day, the time and "urgent" are read from the words. */
function Quick() {
    const form = useForm({ words: '' });
    return (
        <form onSubmit={(event) => { event.preventDefault(); form.post('/tasks/quick', { preserveScroll: true, onSuccess: () => form.reset() }); }} className="mb-4 rounded-2xl border border-[#edf0f5] bg-surface p-3 shadow-[0_1px_2px_#1018260a,0_6px_20px_#1018260d] lg:mb-5">
            <div className="flex gap-2"><label htmlFor="quick" className="sr-only">Add a task in one line</label><input id="quick" value={form.data.words} maxLength={300} onChange={(event) => form.setData('words', event.target.value)} placeholder="Call Mia tomorrow 3pm" aria-describedby="quick-note" className="min-h-12 min-w-0 flex-1 rounded-control bg-canvas px-4 text-lg" /><Button type="submit" className="min-h-12" busy={form.processing} busyText="Adding"><Plus size={19} aria-hidden />Add</Button></div>
            <p id="quick-note" className={`mt-2 px-1 text-sm ${form.errors.words ? 'font-medium text-bad' : 'text-ink-soft'}`} role={form.errors.words ? 'alert' : undefined}>{form.errors.words ?? 'Write the day and the time in your own words. Also: urgent, every week, on Friday, 14 March.'}</p>
        </form>
    );
}

function Line({ job, today, who, show, tick }: { job: Job; today: string; who: string; show: () => void; tick: () => void }) {
    const person = who === 'mine' ? (job.by ? `From ${job.by}` : null) : job.for.name;
    return (
        <li className="flex items-start gap-1 border-t border-line first:border-0">
            <button type="button" onClick={tick} aria-label={job.doneAt ? `Open again: ${job.title}` : `Done: ${job.title}`} className="group grid size-12 shrink-0 place-items-center"><span className={`grid size-6 place-items-center rounded-pill border-2 transition ${job.doneAt ? 'border-chart-3 bg-chart-3 text-white' : job.when === 'late' ? 'border-bad group-hover:bg-bad-soft' : 'border-line-strong group-hover:border-action group-hover:bg-action-soft'}`}>{job.doneAt && <Check size={15} aria-hidden />}</span></button>
            <button type="button" onClick={show} className="min-w-0 flex-1 py-3 text-left hover:text-action-dark">
                <span className={`block font-semibold wrap-anywhere ${job.doneAt ? 'font-normal text-ink-soft line-through' : ''}`}>{job.title}</span>
                <span className="mt-1 flex flex-wrap items-center gap-x-3 gap-y-1 text-sm text-ink-soft">
                    <span className={job.when === 'late' && !job.doneAt ? 'font-semibold text-bad' : ''}>{dayWords(job.dueOn, today)}{job.dueAt && `, ${clock(job.dueAt)}`}</span>{person && <span>{person}</span>}{job.about && <span className="max-w-full truncate">{job.about}</span>}
                    {job.steps.all > 0 && <span className="flex items-center gap-1.5"><ClipboardList size={14} aria-hidden />{job.steps.done} of {job.steps.all}</span>}{job.notes > 0 && <span className="flex items-center gap-1.5"><MessageCircle size={14} aria-hidden />{job.notes}<span className="sr-only"> messages</span></span>}{job.repeats && <span className="flex items-center gap-1.5"><RefreshCw size={13} aria-hidden />{{ day: 'Every day', week: 'Every week', month: 'Every month' }[job.repeats]}</span>}
                </span>
            </button>
            {!job.doneAt && <span className="flex shrink-0 flex-col items-end gap-1 py-3">{job.isUrgent && <Badge tone="bad">Urgent</Badge>}{job.isAsked && <Badge tone="warn"><CircleHelp size={14} aria-hidden />Question</Badge>}</span>}
        </li>
    );
}

/** Seven days side by side. What is late stands before them. On a phone the days stand under each other. */
function Week({ jobs, today, who, show }: { jobs: Job[]; today: string; who: string; show: (job: Job) => void }) {
    const [start, setStart] = useState(today);
    const days = Array.from({ length: 7 }, (_, at) => plus(start, at));
    const late = start === today ? jobs.filter((one) => one.when === 'late') : [];
    const chip = (job: Job) => <li key={job.id}><button type="button" onClick={() => show(job)} className={`w-full rounded-xl border-l-4 bg-surface p-2.5 text-left shadow-sm transition hover:shadow-md ${job.when === 'late' ? 'border-bad' : job.isUrgent ? 'border-chart-2' : 'border-action'}`}>{job.dueAt && <span className="block text-sm font-semibold text-action-dark">{clock(job.dueAt)}</span>}<span className="line-clamp-3 font-medium">{job.title}</span>{who !== 'mine' && <span className="block truncate text-sm text-ink-soft">{job.for.name}</span>}</button></li>;
    return (
        <Card>
            <div className="mb-4 flex items-center justify-between gap-3"><Button look="line" className="size-11 px-0" aria-label="A week earlier" onClick={() => setStart(plus(start, -7))}><ChevronLeft size={18} aria-hidden /></Button><h2 className="text-center text-lg font-bold">{formatDay(start)} to {formatDay(plus(start, 6))}</h2><Button look="line" className="size-11 px-0" aria-label="A week later" onClick={() => setStart(plus(start, 7))}><ChevronRight size={18} aria-hidden /></Button></div>
            {late.length > 0 && <div className="mb-4 rounded-2xl bg-bad-soft p-3"><p className="mb-2 font-semibold text-bad">Late</p><ul className="grid gap-2 sm:grid-cols-2 lg:grid-cols-4">{late.map(chip)}</ul></div>}
            <ol className="grid gap-2.5 lg:grid-cols-7">{days.map((day) => { const some = jobs.filter((one) => one.dueOn === day && one.when !== 'late'); return <li key={day} className={`rounded-2xl p-2.5 lg:min-h-64 ${day === today ? 'bg-action-soft ring-1 ring-action' : 'bg-canvas'} ${some.length === 0 ? 'max-lg:flex max-lg:items-center max-lg:justify-between' : ''}`}><p className="mb-2 flex items-baseline justify-between gap-2 px-1 max-lg:mb-1"><strong className="font-semibold">{day === today ? 'Today' : weekday(day)}</strong><span className="text-sm text-ink-soft">{formatDay(day)}</span></p>{some.length > 0 ? <ul className="grid gap-2">{some.map(chip)}</ul> : <p className="px-1 text-sm text-ink-soft">Free</p>}</li>; })}</ol>
        </Card>
    );
}

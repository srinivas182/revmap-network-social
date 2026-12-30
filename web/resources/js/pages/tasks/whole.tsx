import { Link, router } from '@inertiajs/react';
import { useState } from 'react';
import { formatDateTime } from '@/lib/format';
import { postJson } from '@/lib/post-json';
import { Button, ButtonLink } from '@/ui/button';
import { Badge } from '@/ui/card';
import { ArrowRight, Check, CircleHelp, Pencil, Send, Trash2, Undo2 } from '@/ui/icons';
import { clock, dayWords, plus, type Whole } from './parts';

/** Everything about one task: the steps, what was said, and three buttons that do the usual things. */
export function TaskWhole({ job: first, today, change, close }: { job: Whole; today: string; change: () => void; close: () => void }) {
    const [job, setJob] = useState(first);
    const [words, setWords] = useState('');
    const [busy, setBusy] = useState(false);
    const [sure, setSure] = useState(false);
    const [failed, setFailed] = useState(false);
    const tick = async (step: number, done: boolean) => { setJob((now) => ({ ...now, list: now.list.map((one, at) => (at === step ? { ...one, done } : one)) })); const answer = await postJson<Whole>(`/tasks/${job.id}/step`, { step, done }); if (answer) setJob(answer); setFailed(answer === null); };
    const write = async (asks: boolean) => { setBusy(true); const answer = await postJson<Whole>(`/tasks/${job.id}/notes`, { words, asks }); setBusy(false); setFailed(answer === null); if (answer) { setJob(answer); setWords(''); } };
    const done = () => router.put(`/tasks/${job.id}/done`, { done: job.doneAt === null }, { preserveScroll: true, onSuccess: close });
    const move = (day: string) => router.put(`/tasks/${job.id}/move`, { due_on: day }, { preserveScroll: true, onSuccess: close });
    const finished = job.list.filter((one) => one.done).length;
    return (
        <div className="grid gap-5">
            <div>
                <h3 className="text-xl font-bold wrap-anywhere">{job.title}</h3>
                <div className="mt-2 flex flex-wrap gap-2"><Badge tone={job.doneAt ? 'good' : job.when === 'late' ? 'bad' : job.when === 'today' ? 'warn' : 'info'}>{job.doneAt ? 'Done' : `${dayWords(job.dueOn, today)}${job.dueAt ? `, ${clock(job.dueAt)}` : ''}`}</Badge>{job.isUrgent && !job.doneAt && <Badge tone="bad">Urgent</Badge>}{job.repeats && <Badge>{{ day: 'Every day', week: 'Every week', month: 'Every month' }[job.repeats]}</Badge>}{job.isAsked && <Badge tone="warn">Waits for an answer</Badge>}</div>
                <p className="mt-2 text-ink-soft">{job.by ? `From ${job.by}, for ${job.for.name}` : `For ${job.for.name}`}</p>
                {job.about && <p className="mt-1">{job.link ? <Link href={job.link} className="inline-flex min-h-11 items-center gap-1 font-semibold text-action-dark hover:underline">{job.about}<ArrowRight size={17} aria-hidden /></Link> : job.about}</p>}
                {job.details && <p className="mt-3 whitespace-pre-line wrap-anywhere">{job.details}</p>}
            </div>
            {job.list.length > 0 && <div><div className="mb-2 flex items-center justify-between"><strong className="font-semibold">Steps</strong><span className="text-ink-soft">{finished} of {job.list.length}</span></div><div aria-hidden className="mb-2 h-1.5 overflow-hidden rounded-pill bg-line"><div className="h-full rounded-pill bg-chart-3 transition-all" style={{ width: `${(finished / job.list.length) * 100}%` }} /></div><ul>{job.list.map((one, at) => <li key={at}><label className="flex min-h-11 cursor-pointer items-center gap-3 rounded-control px-1 hover:bg-canvas"><input type="checkbox" checked={one.done} onChange={(event) => void tick(at, event.target.checked)} className="size-5 shrink-0 accent-action" /><span className={one.done ? 'text-ink-soft line-through' : ''}>{one.text}</span></label></li>)}</ul></div>}
            {job.link && !job.about && !job.doneAt && <ButtonLink href={job.link} className="min-h-13 text-lg">Open it<ArrowRight size={19} aria-hidden /></ButtonLink>}
            {failed && <p role="alert" className="font-medium text-bad">That did not save. Please try again.</p>}
            <Button className="min-h-13 text-lg" look={job.doneAt || (job.link && !job.about) ? 'line' : 'action'} onClick={done}>{job.doneAt ? <Undo2 size={20} aria-hidden /> : <Check size={20} aria-hidden />}{job.doneAt ? 'Open it again' : 'Done'}</Button>
            {!job.doneAt && <div className="grid grid-cols-3 gap-2">{([['Today', today], ['Tomorrow', plus(today, 1)], ['In a week', plus(today, 7)]] as const).map(([label, day]) => <Button key={label} look="line" className="px-2" disabled={job.dueOn === day} onClick={() => move(day)}>{label}</Button>)}</div>}
            {(job.by !== null || job.kind !== 'own' || job.words.length > 0) && <div className="border-t border-line pt-4">
                {job.words.length > 0 && <ol className="mb-4 grid gap-2.5">{job.words.map((one) => <li key={one.id} className={`max-w-[88%] rounded-2xl px-4 py-2.5 ${one.isMine ? 'ml-auto bg-action text-white' : 'bg-canvas'}`}><p className="whitespace-pre-line wrap-anywhere">{one.words}</p><p className={`mt-0.5 text-sm ${one.isMine ? 'text-white/80' : 'text-ink-soft'}`}>{one.who}, {formatDateTime(one.at)}</p></li>)}</ol>}
                <label className="sr-only" htmlFor="say">Write about this task</label><textarea id="say" rows={2} maxLength={1000} value={words} onChange={(event) => setWords(event.target.value)} placeholder={job.mayAsk ? `Ask ${job.by?.split(' ')[0]} something` : 'Write something'} className="block w-full rounded-control border border-line-strong px-3.5 py-3" />
                <div className="mt-2 grid"><Button look="line" busy={busy} busyText="Sending" disabled={words.trim() === ''} onClick={() => write(job.mayAsk)}>{job.mayAsk ? <CircleHelp size={18} aria-hidden /> : <Send size={18} aria-hidden />}{job.mayAsk ? 'Ask' : 'Send'}</Button></div>
            </div>}
            {job.mayChange && <div className="grid grid-cols-2 gap-2.5 border-t border-line pt-4"><Button look="line" onClick={change}><Pencil size={17} aria-hidden />Change</Button><Button look="line" className="text-bad" onClick={() => (sure ? router.delete(`/tasks/${job.id}`, { onSuccess: close }) : setSure(true))}><Trash2 size={17} aria-hidden />{sure ? 'Really remove?' : 'Remove'}</Button></div>}
        </div>
    );
}

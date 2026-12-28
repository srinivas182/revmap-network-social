import { useForm } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { postJson } from '@/lib/post-json';
import type { AiOffer } from '@/ui/ai-tools';
import { Button } from '@/ui/button';
import { Notice } from '@/ui/card';
import { SelectField, TextField } from '@/ui/field';
import { Plus, Sparkles, X } from '@/ui/icons';
import { TextArea } from '@/ui/text-area';
import { plus, type Ready, type Whole } from './parts';

type People = { team: { id: number; name: string }[]; staff: { id: number; name: string }[]; clients: { id: number; name: string; about: string }[] };

/** One form for a new task and for changing one. Only the first line must be filled. */
export function TaskForm({ job, today, mayGive, lists, repeats, ai, about, link, title, done }: { job?: Whole; today: string; mayGive: boolean; lists: Ready[]; repeats: Record<string, string>; ai: AiOffer; about?: string; link?: string; title?: string; done: () => void }) {
    const form = useForm({ title: job?.title ?? title ?? '', details: job?.details ?? '', for: job ? String(job.for.id) : '', due_on: job ? (job.dueOn ?? '') : today, due_at: job?.dueAt ?? '', is_urgent: job?.isUrgent ?? false, repeats: job?.repeats ?? '', steps: job?.list.map((one) => one.text) ?? ([] as string[]), ...(job ? {} : { about: about ?? '', link: link ?? '' }) });
    const [people, setPeople] = useState<People | null>(null);
    const [busy, setBusy] = useState(false);
    const [left, setLeft] = useState(ai.left);
    const [note, setNote] = useState<string | null>(null);
    const cost = ai.costs['task-steps'] ?? 0;
    useEffect(() => { if (mayGive) void fetch('/tasks/people', { headers: { Accept: 'application/json' } }).then((one) => (one.ok ? (one.json() as Promise<People>) : null)).then(setPeople).catch(() => undefined); }, [mayGive]);
    const set = (at: number, text: string) => form.setData('steps', form.data.steps.map((one, index) => (index === at ? text : one)));
    const split = async () => {
        setBusy(true); setNote(null);
        const answer = await postJson<{ steps: string[]; left: number | null; problem: string | null }>('/tasks/steps', { title: form.data.title, details: form.data.details });
        setBusy(false);
        if (answer?.left != null) setLeft(answer.left);
        if (answer && answer.steps.length > 0) { form.setData('steps', [...form.data.steps.filter(Boolean), ...answer.steps]); setNote('Written by AI. Change what does not fit.'); } else setNote(answer?.problem ?? 'That did not work. Please try again.');
    };
    const send = (event: React.FormEvent) => { event.preventDefault(); if (job) form.put(`/tasks/${job.id}`, { preserveScroll: true, onSuccess: done }); else form.post('/tasks', { preserveScroll: true, onSuccess: done }); };
    const days: [string, string][] = [['Today', today], ['Tomorrow', plus(today, 1)], ['In a week', plus(today, 7)], ['No day', '']];
    const first = people?.clients.find((one) => String(one.id) === form.data.for);
    const errors = form.errors as Record<string, string>;
    return (
        <form onSubmit={send} className="space-y-5">
            {!job && lists.length > 0 && <div><p className="mb-2 font-medium">Start with a ready list</p><div className="flex flex-wrap gap-2">{lists.map((one) => <button key={one.key} type="button" onClick={() => form.setData((now) => ({ ...now, title: now.title || one.title, steps: one.steps }))} className="min-h-11 rounded-pill border border-line-strong px-4 font-medium hover:border-action hover:bg-action-soft">{one.title}</button>)}</div></div>}
            <TextField label="What must be done?" required maxLength={160} value={form.data.title} onChange={(event) => form.setData('title', event.target.value)} error={errors.title} />
            {mayGive && <SelectField label="Who does it?" value={form.data.for} onChange={(event) => form.setData('for', event.target.value)} error={errors.for} help={first ? `${first.about}. They get an email, and can press Done or ask you.` : undefined}>
                <option value="">Me</option>
                {job && String(job.for.id) === form.data.for && !people?.team.some((one) => one.id === job.for.id) && !people?.staff.some((one) => one.id === job.for.id) && !people?.clients.some((one) => one.id === job.for.id) && <option value={job.for.id}>{job.for.name}</option>}
                {(people?.team.length ?? 0) > 0 && <optgroup label="My team">{people?.team.map((one) => <option key={one.id} value={one.id}>{one.name}</option>)}</optgroup>}
                {(people?.staff.length ?? 0) > 0 && <optgroup label="SRE team">{people?.staff.map((one) => <option key={one.id} value={one.id}>{one.name}</option>)}</optgroup>}
                {(people?.clients.length ?? 0) > 0 && <optgroup label="My sellers and buyers">{people?.clients.map((one) => <option key={one.id} value={one.id}>{one.name}</option>)}</optgroup>}
            </SelectField>}
            <fieldset><legend className="mb-2 font-medium">When?</legend>
                <div className="mb-3 grid grid-cols-2 gap-2 sm:grid-cols-4">{days.map(([label, day]) => <button key={label} type="button" aria-pressed={form.data.due_on === day} onClick={() => form.setData('due_on', day)} className={`min-h-11 rounded-control border font-medium ${form.data.due_on === day ? 'border-action bg-action text-white' : 'border-line-strong hover:bg-canvas'}`}>{label}</button>)}</div>
                <div className="grid gap-3 sm:grid-cols-3"><TextField label="Day" type="date" min={job ? undefined : today} value={form.data.due_on} onChange={(event) => form.setData('due_on', event.target.value)} error={errors.due_on} /><TextField label="Time" type="time" value={form.data.due_at} onChange={(event) => form.setData('due_at', event.target.value)} error={errors.due_at} /><SelectField label="Again" value={form.data.repeats} onChange={(event) => form.setData('repeats', event.target.value)}><option value="">Once</option>{Object.entries(repeats).map(([key, label]) => <option key={key} value={key}>{label}</option>)}</SelectField></div>
            </fieldset>
            <label className="flex min-h-11 cursor-pointer items-center gap-3"><input type="checkbox" checked={form.data.is_urgent} onChange={(event) => form.setData('is_urgent', event.target.checked)} className="size-5 accent-action" /><span className="font-medium">This is urgent</span></label>
            <fieldset><legend className="mb-2 font-medium">Steps</legend>
                {form.data.steps.length > 0 && <ol className="mb-2 grid gap-2">{form.data.steps.map((one, at) => <li key={at} className="flex items-center gap-2"><span aria-hidden className="w-5 text-right text-ink-soft">{at + 1}</span><input aria-label={`Step ${at + 1}`} maxLength={160} value={one} onChange={(event) => set(at, event.target.value)} className="min-h-11 min-w-0 flex-1 rounded-control border border-line-strong px-3.5" /><button type="button" aria-label={`Remove step ${at + 1}`} onClick={() => form.setData('steps', form.data.steps.filter((_, index) => index !== at))} className="grid size-11 shrink-0 place-items-center rounded-control text-ink-soft hover:bg-canvas"><X size={18} aria-hidden /></button></li>)}</ol>}
                <div className="flex flex-wrap items-center gap-2"><Button look="line" disabled={form.data.steps.length >= 30} onClick={() => form.setData('steps', [...form.data.steps, ''])}><Plus size={18} aria-hidden />Add a step</Button>{ai.on && <Button look="line" busy={busy} busyText="Writing" disabled={left < cost || form.data.title.trim().length < 3} onClick={split}><Sparkles size={18} aria-hidden />Let AI write the steps ({cost} {cost === 1 ? 'credit' : 'credits'})</Button>}</div>
                {note && <div className="mt-2"><Notice>{note}</Notice></div>}
            </fieldset>
            <TextArea label="Anything to know?" rows={3} maxLength={3000} value={form.data.details} onChange={(event) => form.setData('details', event.target.value)} />
            <Button type="submit" className="w-full" busy={form.processing} busyText="Saving">{job ? 'Save' : form.data.for ? 'Give this task' : 'Add this task'}</Button>
        </form>
    );
}

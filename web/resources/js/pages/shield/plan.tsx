import { Head, useForm } from '@inertiajs/react';
import { Check, Printer } from 'lucide-react';
import { useState } from 'react';
import { formatDateTime } from '@/lib/format';
import { Button, ButtonLink } from '@/ui/button';
import { Badge, Card, Notice, PageTitle } from '@/ui/card';
import { Dialog } from '@/ui/dialog';
import { TextField } from '@/ui/field';
import { KpiGrid } from '@/ui/kpi';
import { ReasonDialog } from '@/ui/reason-dialog';
import { TextArea } from '@/ui/text-area';

type Step = { key: string; stage: string; who: string; title: string; help: string; hours: number; dueAt: string | null; done: { at: string; by: string; note: string | null } | null };
type Props = {
    people: { key: string; role: string; name: string }[]; steps: Step[]; days: number;
    case: { id: number; title: string; practice: boolean; knownAt: string; endsAt: string; daysLeft: number } | null;
    old: { id: number; title: string; practice: boolean; knownAt: string; closedAt: string | null; steps: number }[];
};

const within = (hours: number) => (hours < 48 ? `Within ${hours} ${hours === 1 ? 'hour' : 'hours'}` : `Within ${hours / 24} days`);

export default function Plan({ people, steps, days, case: open, old }: Props) {
    const [starting, setStarting] = useState(false);
    const [doing, setDoing] = useState<Step | null>(null);
    const [ending, setEnding] = useState(false);
    // The page is drawn once with the time of the server's answer, so both draw the same.
    const [now] = useState(() => Date.now());
    const done = steps.filter((one) => one.done).length;
    const next = steps.find((one) => !one.done);
    const stages = [...new Set(steps.map((one) => one.stage))];
    const roles = Object.fromEntries(people.map((one) => [one.key, one]));
    return (
        <>
            <Head title="Data breach plan" />
            <PageTitle title={open ? open.title : 'If personal details get out'} actions={<><Button look="line" className="sm:min-w-36" onClick={() => window.print()}><Printer size={18} aria-hidden />Print</Button>{open ? <Button look="line" className="sm:min-w-36" onClick={() => setEnding(true)}>Close it</Button> : <Button look="danger" className="sm:min-w-36" onClick={() => setStarting(true)}>Start now</Button>}</>}>{open ? `${open.practice ? 'Practice. ' : ''}We know since ${formatDateTime(open.knownAt)}.` : 'Who does what, in order. Print it: on that day this page may not open.'}</PageTitle>
            {open && <KpiGrid items={[
                { label: 'Steps done', value: `${done} of ${steps.length}`, note: next ? `Next: ${next.title}` : 'All done', tone: next ? 'warn' : 'good' },
                { label: 'Days to find out', value: String(open.daysLeft), note: `Until ${formatDateTime(open.endsAt)}`, tone: open.daysLeft < 7 ? 'bad' : 'plain' },
                { label: 'Late', value: String(steps.filter((one) => !one.done && one.dueAt && new Date(one.dueAt).getTime() < now).length), note: 'Steps over their time', tone: steps.some((one) => !one.done && one.dueAt && new Date(one.dueAt).getTime() < now) ? 'bad' : 'good' },
            ]} />}
            <div className="grid gap-4 lg:grid-cols-[1.6fr_1fr] lg:gap-5">
                <div className="grid min-w-0 content-start gap-4 lg:gap-5">{stages.map((stage, index) => (
                    <Card key={stage} title={`${index + 1}. ${stage}`}>
                        <ol>{steps.filter((one) => one.stage === stage).map((one) => (
                            <li key={one.key} className="flex flex-wrap items-start gap-3 border-t border-line py-4 first:border-0 first:pt-0 last:pb-0 sm:flex-nowrap">
                                <span className={`mt-0.5 grid size-7 shrink-0 place-items-center rounded-full border ${one.done ? 'border-good bg-good text-white' : 'border-line-strong'}`}>{one.done && <Check size={18} aria-label="Done" />}</span>
                                <div className="min-w-0 flex-1 basis-3/4 sm:basis-auto">
                                    <p className="font-semibold">{one.title}</p>
                                    <p className="text-ink-soft">{one.help}</p>
                                    <p className="mt-1 text-sm text-ink-soft">{roles[one.who]?.name || roles[one.who]?.role}. {one.dueAt ? `By ${formatDateTime(one.dueAt)}` : within(one.hours)}</p>
                                    {one.done && <p className="mt-2 rounded-control bg-good-soft px-3 py-2 whitespace-pre-line">{one.done.note}<span className="mt-1 block text-sm text-ink-soft">{one.done.by}, {formatDateTime(one.done.at)}</span></p>}
                                </div>
                                {open && <Button look={one.done ? 'line' : 'action'} className="ml-10 w-full sm:ml-0 sm:w-32 sm:shrink-0 sm:px-3 print:hidden" onClick={() => setDoing(one)}>{one.done ? 'Add note' : 'Done'}</Button>}
                            </li>
                        ))}</ol>
                    </Card>
                ))}</div>
                <div className="grid min-w-0 content-start gap-4 lg:gap-5">
                    <Card title="Four people">
                        <ul>{people.map((one) => <li key={one.key} className="flex items-center justify-between gap-3 border-t border-line py-3 first:border-0 first:pt-0"><div className="min-w-0"><p className="text-ink-soft">{one.role}</p><p className="font-semibold wrap-anywhere">{one.name || 'No name yet'}</p></div>{one.name === '' && <Badge tone="warn">Missing</Badge>}</li>)}</ul>
                        <ButtonLink look="line" className="mt-3 w-full print:hidden" href="/admin/modules">Change names</ButtonLink>
                    </Card>
                    <Card title="What the law asks">
                        <ul className="list-disc space-y-2 pl-5">
                            <li>We have {days} days to find out if a suspected breach can do serious harm. Sooner is better.</li>
                            <li>If it can, we tell the regulator (OAIC) and the people as soon as we can.</li>
                            <li>We write down our reasons, also when we decide not to tell.</li>
                        </ul>
                        <div className="mt-4"><Notice tone="warn">A lawyer reads this plan before launch.</Notice></div>
                    </Card>
                    {old.length > 0 && <Card title="Earlier"><ul>{old.map((one) => <li key={one.id} className="border-t border-line py-3 first:border-0 first:pt-0"><p className="font-semibold">{one.title}{one.practice && ' (practice)'}</p><p className="text-ink-soft">{formatDateTime(one.knownAt)}, {one.steps} steps done</p></li>)}</ul></Card>}
                </div>
            </div>
            <Dialog title="Start the plan" open={starting} onClose={() => setStarting(false)}><Start onDone={() => setStarting(false)} /></Dialog>
            <Dialog title={doing?.title ?? ''} open={doing !== null} onClose={() => setDoing(null)}>{doing && open && <Done id={open.id} step={doing} onDone={() => setDoing(null)} />}</Dialog>
            <ReasonDialog title={ending ? 'Close this case' : null} text="It stays here to read." action={`/admin/security/plan/${open?.id}/close`} onClose={() => setEnding(false)} />
        </>
    );
}

function Start({ onDone }: { onDone: () => void }) {
    const form = useForm({ title: '', practice: false });
    return (
        <form className="space-y-4" onSubmit={(event) => { event.preventDefault(); form.post('/admin/security/plan', { onSuccess: onDone }); }}>
            <TextField label="What happened, in one line?" required placeholder="A laptop with client files was stolen" value={form.data.title} onChange={(event) => form.setData('title', event.target.value)} error={form.errors.title} />
            <label className="flex min-h-11 items-center gap-3"><input type="checkbox" checked={form.data.practice} onChange={(event) => form.setData('practice', event.target.checked)} className="size-5 accent-action" />This is only practice</label>
            <Button type="submit" look="danger" busy={form.processing} className="w-full">Start the clock</Button>
        </form>
    );
}

function Done({ id, step, onDone }: { id: number; step: Step; onDone: () => void }) {
    const form = useForm({ step: step.key, note: '' });
    return (
        <form className="space-y-4" onSubmit={(event) => { event.preventDefault(); form.post(`/admin/security/plan/${id}/step`, { preserveScroll: true, onSuccess: onDone }); }}>
            <TextArea label="What was done, and by whom?" help="The regulator may ask for this." rows={4} required value={form.data.note} onChange={(event) => form.setData('note', event.target.value)} error={form.errors.note} />
            <Button type="submit" busy={form.processing} className="w-full">Save</Button>
        </form>
    );
}

import { Head, Link, router } from '@inertiajs/react';
import { useRef, useState, type ReactNode } from 'react';
import { formatDateTime, formatNumber } from '@/lib/format';
import { sendForm } from '@/lib/post-json';
import { Button } from '@/ui/button';
import { Card, Notice, PageTitle } from '@/ui/card';
import { Dialog } from '@/ui/dialog';
import { SelectField, TextField, Toggle } from '@/ui/field';
import { ArrowDown, ArrowLeft, ArrowUp, Funnel, Plus, Rocket, Search, Trash2, X } from '@/ui/icons';
import { TextArea } from '@/ui/text-area';
import { History } from './index';
import { checkWords, dayNames, groupSigns, looks, sentence, stepWords, type Check, type Clock, type Flow, type Plan, type RunLine, type Step, type StepType, type Trigger, type Unit } from './parts';

type Props = { flow: (Flow & Pick<Plan, 'checks' | 'steps' | 'clock'>) | null; start: (Partial<Plan> & { about?: string; fromWords?: boolean }) | null; triggers: Trigger[]; people: { id: string; name: string }[]; letters: Record<string, string>; runs: RunLine[] };
const bare: Plan = { name: '', trigger: '', is_team: false, checks: [], steps: [], clock: null };
const small = 'min-h-12 rounded-control border border-line-strong bg-surface px-3';

const shown: Record<string, string> = { news: 'what happened', who: 'whom it happened to', first: 'first name', home: 'what they ask about' };
const readable = (words: string) => words.replace(/\{(\w+)\}/g, (all, key: string) => (shown[key] ? `(${shown[key]})` : all));

export default function EditWorkflow({ flow, start, triggers, people, letters, runs }: Props) {
    const [plan, setPlan] = useState<Plan>(() => (flow ? { name: flow.name, trigger: flow.trigger, is_team: flow.is_team, checks: flow.checks, steps: flow.steps, clock: flow.clock } : { ...bare, ...(start ? { name: start.name ?? '', trigger: start.trigger ?? '', is_team: start.is_team ?? false, checks: start.checks ?? [], steps: start.steps ?? [], clock: start.clock ?? null } : {}) }));
    const [open, setOpen] = useState<number | null>(null);
    const [picking, setPicking] = useState<'trigger' | number | null>(null);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [busy, setBusy] = useState(false);
    const trigger = triggers.find((one) => one.id === plan.trigger);
    const names = Object.fromEntries(people.map((one) => [one.id, one.name]));
    const whom = [...people, ...(plan.is_team && trigger?.forTeam ? [{ id: 'them', name: 'The person it happened to' }] : [])];
    const set = (more: Partial<Plan>) => { setPlan((now) => ({ ...now, ...more })); setErrors({}); };
    const step = (at: number, more: Partial<Step>) => set({ steps: plan.steps.map((one, index) => (index === at ? ({ ...one, ...more } as Step) : one)) });
    const move = (at: number, to: number) => { const steps = [...plan.steps]; const [one] = steps.splice(at, 1); if (one) steps.splice(to, 0, one); set({ steps }); setOpen(to); };
    const choose = (id: string) => { const next = triggers.find((one) => one.id === id); set({ trigger: id, is_team: plan.is_team && (next?.forTeam ?? false), checks: next?.isClock ? [] : plan.checks, clock: next?.isClock ? (id === 'time.month' ? { at: plan.clock?.at ?? '09:00', day: plan.clock?.day ?? 1 } : { at: plan.clock?.at ?? '08:00', days: plan.clock?.days ?? [1] }) : null, ...(plan.name === '' && next ? { name: next.label } : {}) }); setPicking(null); };
    const save = (isOn: boolean) => {
        const what = { ...plan, is_on: isOn } as unknown as Record<string, never>;
        const ways = { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false), onError: (wrong: Record<string, string>) => { setErrors(wrong); const at = Object.keys(wrong).map((key) => /^steps\.(\d+)$/.exec(key)?.[1]).find((key) => key !== undefined); if (at !== undefined) setOpen(Number(at)); } };
        if (flow) router.put(`/workflows/${flow.id}`, what, ways); else router.post('/workflows', what, ways);
    };
    const left = plan.trigger !== '' && plan.steps.length > 0;
    return (
        <>
            <Head title={flow?.name ?? 'Build a workflow'} />
            <Link href="/workflows" className="mb-2 inline-flex min-h-11 items-center gap-2 font-medium text-action-dark hover:underline"><ArrowLeft size={18} aria-hidden />All workflows</Link>
            <PageTitle title={flow?.name ?? 'Build a workflow'} actions={<><Button look="line" className="sm:min-w-40" busy={busy} onClick={() => save(false)}>Save, but off</Button><Button className="sm:min-w-40" busy={busy} disabled={!left} onClick={() => save(true)}>{flow?.on ? 'Save' : 'Switch it on'}</Button></>}>{start?.about ?? 'Read it from top to bottom. Press any card to change it.'}</PageTitle>
            {start?.fromWords && <div className="mb-4"><Notice tone="info">AI built this from your words. Read each step, and change what does not fit. It is not on yet.</Notice></div>}
            {(errors.steps || errors.name || errors.trigger || errors.clock) && <div className="mb-4"><Notice tone="bad">{[errors.trigger, errors.clock, errors.name, errors.steps].filter(Boolean).join(' ')}</Notice></div>}
            <div className="grid gap-4 xl:grid-cols-[1.55fr_1fr] xl:items-start xl:gap-5">
                <div className="min-w-0 rounded-2xl bg-[radial-gradient(#d5dce8_1px,transparent_1px)] [background-size:22px_22px] sm:p-6">
                    <div className="mx-auto max-w-2xl">
                        <Tile sign={trigger ? (groupSigns[trigger.group] ?? Rocket) : Rocket} colour="bg-action text-white" kicker="When" title={trigger?.label ?? 'Choose what starts it'} error={errors.trigger} onPress={() => setPicking('trigger')} strong>
                            {trigger && (trigger.isClock || trigger.forTeam) && <div className="border-t border-line p-4">
                                {trigger.forTeam && <div className="flex items-center justify-between gap-3"><span><strong className="block font-semibold">For everyone in my team</strong><span className="text-sm text-ink-soft">Off: only when it happens to you</span></span><Toggle on={plan.is_team} label="For everyone in my team" onChange={(is_team) => set({ is_team, steps: is_team ? plan.steps : plan.steps.map((one) => ('to' in one && one.to === 'them' ? { ...one, to: 'me' } : one)) })} /></div>}
                                {trigger.isClock && plan.clock && <When clock={plan.clock} month={trigger.id === 'time.month'} set={(clock) => set({ clock })} />}
                            </div>}
                        </Tile>
                        {trigger && !trigger.isClock && <><Wire /><Checks checks={plan.checks} set={(checks) => set({ checks })} errors={errors} /></>}
                        {plan.steps.map((one, at) => {
                            const { icon, colour, label } = looks[one.type];
                            const isOpen = open === at;
                            return (
                                <div key={at}>
                                    <Wire onAdd={() => setPicking(at)} />
                                    <Tile sign={icon} colour={colour} kicker={label} title={stepWords(one, names, letters)} detail={'words' in one ? readable(one.words) : undefined} error={errors[`steps.${at}`]} open={isOpen} onPress={() => setOpen(isOpen ? null : at)}>
                                        {isOpen && <div className="border-t border-line p-4">
                                            <Fields step={one} set={(more) => step(at, more)} whom={whom} letters={letters} />
                                            <div className="mt-4 flex items-center gap-1 border-t border-line pt-3"><Tool label="Move up" disabled={at === 0} onPress={() => move(at, at - 1)}><ArrowUp size={19} aria-hidden /></Tool><Tool label="Move down" disabled={at === plan.steps.length - 1} onPress={() => move(at, at + 1)}><ArrowDown size={19} aria-hidden /></Tool><Tool label="Remove this step" onPress={() => { set({ steps: plan.steps.filter((_, index) => index !== at) }); setOpen(null); }}><Trash2 size={18} aria-hidden /></Tool><Button className="ml-auto" onClick={() => setOpen(null)}>Done</Button></div>
                                        </div>}
                                    </Tile>
                                </div>
                            );
                        })}
                        <Wire />
                        {trigger ? <button type="button" onClick={() => setPicking(plan.steps.length)} className="flex min-h-14 w-full items-center justify-center gap-2 rounded-2xl border-2 border-dashed border-action bg-surface font-semibold text-action-dark hover:bg-action-soft"><Plus size={19} aria-hidden />{plan.steps.length === 0 ? 'What should happen?' : 'Then also'}</button> : <p className="rounded-2xl border-2 border-dashed border-line-strong bg-surface p-4 text-center text-ink-soft">First choose what starts it.</p>}
                    </div>
                </div>
                <div className="grid min-w-0 gap-4 lg:gap-5 xl:sticky xl:top-22">
                    <Card title="In one sentence"><p className="text-lg leading-relaxed">{sentence(plan, trigger, names, letters)}</p><div className="mt-4"><TextField label="Name" maxLength={80} value={plan.name} onChange={(event) => set({ name: event.target.value })} error={errors.name} /></div></Card>
                    {trigger && !trigger.isClock && <TryIt plan={plan} />}
                    {runs.length > 0 && <Card title="What happened"><ul>{runs.map((one) => <History key={one.id} run={one} />)}</ul></Card>}
                    {flow && <Button look="line" className="w-full text-bad" onClick={() => window.confirm(`Remove ${flow.name}? What it did stays in your tasks and chats.`) && router.delete(`/workflows/${flow.id}`)}><Trash2 size={18} aria-hidden />Remove this workflow</Button>}
                </div>
            </div>
            <Dialog title="What starts it?" open={picking === 'trigger'} onClose={() => setPicking(null)}><PickTrigger triggers={triggers} now={plan.trigger} choose={choose} /></Dialog>
            <Dialog title="What happens then?" open={typeof picking === 'number'} onClose={() => setPicking(null)}>{typeof picking === 'number' && <PickStep trigger={trigger} hasLetters={Object.keys(letters).length > 0} choose={(type) => { set({ steps: [...plan.steps.slice(0, picking), looks[type].start, ...plan.steps.slice(picking)] }); setOpen(picking); setPicking(null); }} />}</Dialog>
        </>
    );
}

function Tile({ sign: Icon, colour, kicker, title, detail, error, open, strong = false, onPress, children }: { sign: typeof Plus; colour: string; kicker: string; title: string; detail?: string; error?: string; open?: boolean; strong?: boolean; onPress: () => void; children?: ReactNode }) {
    return (
        <section className={`rounded-2xl border-2 bg-surface shadow-[0_6px_20px_#10182612] transition ${error ? 'border-bad' : open || strong ? 'border-action' : 'border-transparent hover:border-line-strong'}`}>
            <button type="button" aria-expanded={open} onClick={onPress} className="flex min-h-18 w-full items-center gap-3.5 rounded-2xl p-3.5 text-left sm:p-4"><span aria-hidden className={`grid size-12 shrink-0 place-items-center rounded-xl ${colour}`}><Icon size={23} /></span><span className="min-w-0 flex-1"><span className="block text-sm font-medium text-ink-soft">{kicker}</span><strong className="block leading-snug font-semibold first-letter:uppercase">{title}</strong>{detail && !open && <span className="line-clamp-2 text-sm text-ink-soft">{detail}</span>}</span></button>
            {error && <p role="alert" className="px-4 pb-3 text-sm font-medium text-bad">{error}</p>}
            {children}
        </section>
    );
}

/** The line between two cards. The plus puts a step right there. */
const Wire = ({ onAdd }: { onAdd?: () => void }) => <div className="relative mx-auto h-9 w-0.5 bg-[#b9c8de]">{onAdd && <button type="button" onClick={onAdd} aria-label="Add a step here" className="absolute top-1/2 left-1/2 group grid size-11 -translate-x-1/2 -translate-y-1/2 place-items-center"><span className="grid size-8 place-items-center rounded-pill border-2 border-[#b9c8de] bg-surface text-action-dark group-hover:border-action"><Plus size={16} aria-hidden /></span></button>}</div>;
const Tool = ({ label, disabled = false, onPress, children }: { label: string; disabled?: boolean; onPress: () => void; children: ReactNode }) => <button type="button" aria-label={label} title={label} disabled={disabled} onClick={onPress} className="grid size-11 place-items-center rounded-control text-ink-soft hover:bg-canvas hover:text-ink disabled:opacity-30">{children}</button>;

function When({ clock, month, set }: { clock: Clock; month: boolean; set: (clock: Clock) => void }) {
    const days = clock.days ?? [];
    return (
        <div className="grid gap-4">
            {month ? <SelectField label="Day of the month" value={String(clock.day ?? 1)} onChange={(event) => set({ ...clock, day: Number(event.target.value) })} options={Array.from({ length: 28 }, (_, at) => ({ value: String(at + 1), label: String(at + 1) }))} />
                : <fieldset><legend className="mb-1.5 font-medium">Days</legend><div className="flex flex-wrap gap-2">{dayNames.map((name, at) => { const on = days.includes(at + 1); return <button key={name} type="button" aria-pressed={on} aria-label={name} onClick={() => set({ ...clock, days: on ? days.filter((day) => day !== at + 1) : [...days, at + 1].sort() })} className={`min-h-11 min-w-13 rounded-pill border px-3 font-medium ${on ? 'border-action bg-action text-white' : 'border-line-strong bg-surface hover:bg-canvas'}`}>{name.slice(0, 3)}</button>; })}</div></fieldset>}
            <TextField label="Time in Melbourne" type="time" value={clock.at} onChange={(event) => set({ ...clock, at: event.target.value })} />
        </div>
    );
}

function Checks({ checks, set, errors }: { checks: Check[]; set: (checks: Check[]) => void; errors: Record<string, string> }) {
    const change = (at: number, more: Partial<Check>) => set(checks.map((one, index) => (index === at ? ({ ...one, ...more } as Check) : one)));
    const add = 'min-h-11 rounded-pill border border-line-strong bg-surface px-4 font-medium hover:border-action hover:bg-action-soft';
    return (
        <section className="rounded-2xl border border-line bg-surface p-4">
            <p className="flex items-center gap-2 text-sm font-medium text-ink-soft"><Funnel size={17} aria-hidden />{checks.length === 0 ? 'Always. Or only when:' : 'Only when all of this is true:'}</p>
            {checks.length > 0 && <ul className="mt-3 grid gap-2.5">{checks.map((one, at) => (
                <li key={at} className={`flex flex-wrap items-center gap-2 rounded-xl bg-canvas p-2.5 ${errors[`checks.${at}`] ? 'ring-2 ring-bad' : ''}`} aria-label={checkWords(one)}>
                    {one.what === 'words' && <><select aria-label="Says or does not say" value={one.is} onChange={(event) => change(at, { is: event.target.value as 'has' | 'not' })} className={small}><option value="has">It says</option><option value="not">It does not say</option></select><input aria-label="Word" maxLength={80} value={one.value} placeholder="Geelong" onChange={(event) => change(at, { value: event.target.value })} className={`${small} min-w-0 flex-1 max-sm:order-last max-sm:basis-full`} /></>}
                    {one.what === 'hours' && <><select aria-label="Inside or outside" value={one.is} onChange={(event) => change(at, { is: event.target.value as 'in' | 'out' })} className={small}><option value="in">Between</option><option value="out">Not between</option></select><input aria-label="From" type="time" value={one.from} onChange={(event) => change(at, { from: event.target.value })} className={small} /><span>and</span><input aria-label="Until" type="time" value={one.to} onChange={(event) => change(at, { to: event.target.value })} className={small} /></>}
                    {one.what === 'days' && <select aria-label="Which days" value={one.is} onChange={(event) => change(at, { is: event.target.value as 'week' | 'weekend' })} className={`${small} flex-1`}><option value="week">From Monday to Friday</option><option value="weekend">At the weekend</option></select>}
                    <span className="ml-auto"><Tool label="Remove this condition" onPress={() => set(checks.filter((_, index) => index !== at))}><X size={18} aria-hidden /></Tool></span>
                    {errors[`checks.${at}`] && <p role="alert" className="w-full text-sm font-medium text-bad">{errors[`checks.${at}`]}</p>}
                </li>
            ))}</ul>}
            {checks.length < 5 && <div className="mt-3 flex flex-wrap gap-2"><button type="button" className={add} onClick={() => set([...checks, { what: 'words', is: 'has', value: '' }])}>+ A word</button><button type="button" className={add} onClick={() => set([...checks, { what: 'hours', is: 'out', from: '08:00', to: '18:00' }])}>+ A time</button><button type="button" className={add} onClick={() => set([...checks, { what: 'days', is: 'week' }])}>+ Days</button></div>}
        </section>
    );
}

function Fields({ step, set, whom, letters }: { step: Step; set: (more: Partial<Step>) => void; whom: Props['people']; letters: Record<string, string> }) {
    if (step.type === 'wait') return <div className="grid grid-cols-2 gap-3">{step.unit !== 'morning' && <TextField label="How long" type="number" min={1} max={60} value={step.n} onChange={(event) => set({ n: Number(event.target.value) })} />}<SelectField label={step.unit === 'morning' ? 'Until' : 'Of what'} value={step.unit} onChange={(event) => set({ unit: event.target.value as Unit })} options={[{ value: 'minutes', label: 'Minutes' }, { value: 'hours', label: 'Hours' }, { value: 'days', label: 'Days' }, { value: 'morning', label: 'Until 8 in the morning' }]} /></div>;
    if (step.type === 'check') return <SelectField label="Go on only if" value={step.is} onChange={(event) => set({ is: event.target.value as 'unread' | 'seen' })} options={[{ value: 'unread', label: 'Nobody looked at it yet' }, { value: 'seen', label: 'Someone looked at it' }]} help="Otherwise it stops here, and does nothing more." />;
    if (step.type === 'letter') return <SelectField label="Which email" value={step.key} onChange={(event) => set({ key: event.target.value })} options={[{ value: '', label: 'Choose' }, ...Object.entries(letters).map(([value, label]) => ({ value, label }))]} help="By email only when the person said yes to news. Under the bell for everyone." />;
    const marks: Record<string, string> = step.type === 'answer' ? { first: 'First name', home: 'What they ask about' } : { news: 'What happened', who: 'Whom it happened to' };
    return (
        <div className="grid gap-4">
            {'to' in step && whom.length > 1 && <SelectField label={step.type === 'task' ? 'Who does it' : 'Who hears it'} value={step.to} onChange={(event) => set({ to: event.target.value })} options={whom.map((one) => ({ value: one.id, label: one.name }))} />}
            <Words label={step.type === 'answer' ? 'Your answer' : step.type === 'task' ? 'What must be done' : 'What it says'} value={step.words} marks={marks} rows={step.type === 'answer' ? 4 : 2} most={step.type === 'task' ? 150 : 1000} set={(words) => set({ words })} />
            {step.type === 'task' && <div className="grid grid-cols-2 items-end gap-3"><SelectField label="By when" value={String(step.days)} onChange={(event) => set({ days: Number(event.target.value) })} options={[['0', 'Today'], ['1', 'Tomorrow'], ['2', 'In 2 days'], ['3', 'In 3 days'], ['7', 'In a week'], ['14', 'In 2 weeks'], ['30', 'In a month']].map(([value = '', label = '']) => ({ value, label }))} /><label className="flex min-h-12 cursor-pointer items-center gap-3 font-medium"><input type="checkbox" className="size-5 accent-action" checked={step.urgent} onChange={(event) => set({ urgent: event.target.checked })} />Urgent</label></div>}
            {step.type === 'answer' && <p className="text-sm text-ink-soft">It goes out in your name and says that it was sent automatically. Not when you answered already, and at most once a day in one chat. The person still waits for your own answer.</p>}
        </div>
    );
}

function Words({ label, value, marks, rows, most, set }: { label: string; value: string; marks: Record<string, string>; rows: number; most: number; set: (words: string) => void }) {
    const area = useRef<HTMLDivElement>(null);
    const put = (mark: string) => { const box = area.current?.querySelector('textarea'); const at = box?.selectionStart ?? value.length; set(`${value.slice(0, at)}{${mark}}${value.slice(at)}`); box?.focus(); };
    return <div ref={area}><TextArea label={label} rows={rows} maxLength={most} value={value} onChange={(event) => set(event.target.value)} /><div className="mt-2 flex flex-wrap gap-2">{Object.entries(marks).map(([key, name]) => <button key={key} type="button" onClick={() => put(key)} className="min-h-11 rounded-pill border border-line-strong bg-surface px-3.5 text-sm font-medium hover:bg-canvas">+ {name}</button>)}</div></div>;
}

function PickTrigger({ triggers, now, choose }: { triggers: Trigger[]; now: string; choose: (id: string) => void }) {
    const [words, setWords] = useState('');
    const seen = triggers.filter((one) => `${one.label} ${one.group}`.toLowerCase().includes(words.trim().toLowerCase()));
    return (
        <>
            <label className="relative mb-4 block"><span className="sr-only">Find</span><Search size={19} aria-hidden className="absolute top-3.5 left-3.5 text-ink-soft" /><input type="search" value={words} onChange={(event) => setWords(event.target.value)} placeholder="Find, such as visit or offer" className="block min-h-12 w-full rounded-control border border-line-strong bg-surface pr-3.5 pl-11 placeholder:text-ink-soft" /></label>
            {seen.length === 0 && <p className="text-ink-soft">Nothing found. Try another word.</p>}
            {[...new Set(seen.map((one) => one.group))].map((group) => { const Icon = groupSigns[group] ?? Rocket; return <section key={group} className="mb-4"><h3 className="mb-1.5 flex items-center gap-2 font-bold"><Icon size={19} aria-hidden className="text-action" />{group}</h3><ul className="grid gap-1.5">{seen.filter((one) => one.group === group).map((one) => <li key={one.id}><button type="button" aria-pressed={one.id === now} onClick={() => choose(one.id)} className={`min-h-12 w-full rounded-control border px-4 text-left font-medium ${one.id === now ? 'border-action bg-action-soft text-action-dark' : 'border-line hover:border-action hover:bg-action-soft'}`}>{one.label}</button></li>)}</ul></section>; })}
        </>
    );
}

function PickStep({ trigger, hasLetters, choose }: { trigger?: Trigger; hasLetters: boolean; choose: (type: StepType) => void }) {
    const fits = (type: StepType) => (type === 'answer' ? trigger?.canAnswer : type === 'letter' ? trigger?.canLetter && hasLetters : type === 'check' ? trigger?.isNews : true);
    return <ul className="grid gap-2.5">{(Object.keys(looks) as StepType[]).filter(fits).map((type) => { const { icon: Icon, label, about, colour } = looks[type]; return <li key={type}><button type="button" onClick={() => choose(type)} className="flex min-h-18 w-full items-center gap-3.5 rounded-2xl border border-line p-3.5 text-left transition hover:border-action hover:bg-action-soft"><span aria-hidden className={`grid size-11 shrink-0 place-items-center rounded-xl ${colour}`}><Icon size={21} /></span><span><strong className="block font-semibold">{label}</strong><span className="text-sm text-ink-soft">{about}</span></span></button></li>; })}</ul>;
}

/** Looks back 30 days, so nobody switches on something that runs a hundred times a day. */
function TryIt({ plan }: { plan: Plan }) {
    const [found, setFound] = useState<{ total: number | null; some: { title: string; at: string }[]; about?: boolean } | string | null>(null);
    const [busy, setBusy] = useState(false);
    const look = async () => { setBusy(true); const sent = await sendForm<{ total: number | null; some: { title: string; at: string }[] }>('/workflows/try', { ...plan }); setBusy(false); setFound(sent.ok ? sent.answer : (Object.values(sent.errors)[0] ?? 'That did not work.')); };
    return (
        <Card title="Try it" note="nothing is sent">
            {found === null ? <p className="text-ink-soft">See how often this would have started in the last 30 days.</p> : typeof found === 'string' ? <Notice tone="bad">{found}</Notice> : (
                <div role="status"><p className="text-lg"><strong className="text-3xl font-bold">{formatNumber(found.total ?? 0)}</strong> {found.total === 1 ? 'time' : 'times'} in 30 days{found.about && ', before your conditions'}</p>{(found.total ?? 0) > 100 && <p className="mt-1 font-medium text-warn">That is a lot. Add a condition.</p>}{found.total === 0 && <p className="mt-1 text-ink-soft">It has not happened yet. It starts when it does.</p>}{found.some.length > 0 && <ul className="mt-3">{found.some.map((one) => <li key={one.at} className="border-t border-line py-2.5"><strong className="block font-semibold">{one.title}</strong><span className="text-sm text-ink-soft">{formatDateTime(one.at)}</span></li>)}</ul>}</div>
            )}
            <Button look="line" className="mt-4 w-full" busy={busy} busyText="Looking" onClick={() => void look()}>Look back 30 days</Button>
        </Card>
    );
}

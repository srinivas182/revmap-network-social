import { Lock, Pencil, X } from '@/ui/icons';
import { useEffect, useState } from 'react';
import { clockShortDay, clockTime } from '@/lib/clock';
import { sendForm } from '@/lib/post-json';
import { Button } from '@/ui/button';
import { Badge, Card, Notice } from '@/ui/card';
import { SelectField, TextField, Toggle } from '@/ui/field';
import { StepsSlider, type Steps } from './steps-slider';

type Numbers = { opened: number; photos: number; asked: number; visits: number; started: number; offers: number; people: { code: string; level: string; did: string[] }[] };
type Step = { key: 'agents' | 'members' | 'public'; from: string; to: string | null; isNow: boolean; numbers: Numbers };
type State = { on: boolean; all: number; steps: Step[]; phase: { teased: boolean; step: 'agents' | 'members'; fixed: boolean; agents: string | null; started: string; early: string; soon: string } | null; guests: { id: number; email: string; opened: boolean }[]; members: number };
const length = (from: string, to: string) => Math.round((new Date(to).getTime() - new Date(from).getTime()) / 86_400_000);
const names = { agents: 'Step 1: agents first', members: 'Step 2: paid members too', public: 'Step 3: everyone' };
const rows: [keyof Omit<Numbers, 'people'>, string][] = [['opened', 'Opened the home'], ['photos', 'Saw all photos'], ['asked', 'Asked a question'], ['visits', 'Booked a visit'], ['started', 'Started an offer'], ['offers', 'Made an offer']];

/** On the page of a listing: the three steps of Early Access, what each one brought, and who may look before. */
export function EarlyCard({ home, zone, isEarly }: { home: number; zone: string; isEarly: boolean }) {
    const [state, setState] = useState<State | null>(null);
    const [email, setEmail] = useState('');
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [busy, setBusy] = useState(false);
    /** Null while it is locked. "Edit" opens it. */
    const [wish, setWish] = useState<(Steps & { soon: number }) | null>(null);
    useEffect(() => { const stop = new AbortController(); fetch(`/early/home/${home}`, { headers: { Accept: 'application/json' }, signal: stop.signal }).then((one) => (one.ok ? one.json() : null)).then((one: State | null) => one && setState(one)).catch(() => undefined); return () => stop.abort(); }, [home]);
    if (!state || (!state.phase && state.steps.length === 0)) return null;
    const { phase, guests, members, on, steps, all } = state;
    const send = async (path: string, body: Record<string, unknown>, method: 'POST' | 'PUT' | 'DELETE') => { setBusy(true); const answer = await sendForm<State>(`/early/home/${home}${path}`, body, method); setBusy(false); if (answer.ok) { setState(answer.answer); setErrors({}); if (path === '/guests') setEmail(''); if (path === '') setWish(null); } else setErrors(answer.errors); };
    const now = phase === null ? null : { agents: phase.agents ? length(phase.started, phase.agents) : 0, members: length(phase.agents ?? phase.started, phase.early), soon: length(phase.early, phase.soon) };
    const value = wish ?? now;
    const next = phase === null ? '' : phase.step === 'agents' && phase.agents ? phase.agents : phase.early;
    return (
        <Card title="Early Access">
            {isEarly && phase && now && value && <>
                <p>{phase.step === 'agents' ? <>Agents and buyers agents see it now. Paid members see it from <strong className="font-semibold">{clockShortDay(next, zone)}, {clockTime(next, zone)}</strong>.</> : <>{on ? `${members} paid ${members === 1 ? 'member' : 'members'} and all agents see it now. ` : ''}Everyone sees it from <strong className="font-semibold">{clockShortDay(next, zone)}, {clockTime(next, zone)}</strong>.</>}</p>
                <div className="mt-3"><StepsSlider all={Math.max(all, now.agents + now.members + 1)} value={value} onChange={(to) => setWish({ ...to, soon: value.soon })} start={phase.started} zone={zone} locked={wish === null} fixed={phase.step !== 'agents'} /></div>
                {now.soon > 0 && <p className="mt-3 text-ink-soft">Then {now.soon} {now.soon === 1 ? 'day' : 'days'} as Coming soon, before it is live.</p>}
                {wish !== null && now.soon > 0 && <div className="mt-3"><SelectField label="Coming soon, days" options={[...new Set([0, 2, 3, 5, 7, now.soon])].sort((a, b) => a - b).map((one) => ({ value: String(one), label: one === 0 ? 'None' : `${one} days` }))} value={String(wish.soon)} onChange={(event) => setWish({ ...wish, soon: Number(event.target.value) })} /></div>}
                {errors.days && <div className="mt-3"><Notice tone="bad">{errors.days}</Notice></div>}
                {phase.fixed ? <p className="mt-4 flex items-center gap-2 rounded-control bg-canvas px-4 py-3"><Lock size={18} aria-hidden className="shrink-0" />The next step starts in less than 24 hours, so nothing changes any more.</p>
                    : wish === null ? <><Button look="line" className="mt-4 w-full sm:w-auto" onClick={() => { setErrors({}); setWish(now); }}><Pencil size={18} aria-hidden />Edit the days</Button><p className="mt-2 flex items-center gap-2 text-sm text-ink-soft"><Lock size={15} aria-hidden className="shrink-0" />Saved and locked. Steps can get shorter, not longer.</p></>
                    : <div className="mt-4 grid grid-cols-2 gap-2.5"><Button look="line" onClick={() => { setErrors({}); setWish(null); }}>Leave it</Button><Button busy={busy} onClick={() => void send('', { agents: wish.agents, days: wish.members, soon: wish.soon }, 'PUT')}>Save</Button></div>}
            </>}
            {isEarly && phase && <div className="mt-4 border-t border-line pt-4"><div className="flex min-h-11 items-center justify-between gap-3"><span className="font-medium">Show it as Coming soon</span><Toggle on={phase.teased} label="Show it as Coming soon" onChange={(to) => void send('/soon', { on: to }, 'PUT')} /></div><p className="text-sm text-ink-soft">Everyone reads only the suburb, the bedrooms and the opening day.</p></div>}
            {steps.length > 0 && <section className={isEarly ? 'mt-5 border-t border-line pt-4' : ''}><h3 className="font-semibold">What each step brought</h3><p className="text-sm text-ink-soft">Different people. A person is a code until they write to you.</p>
                <div className="mt-3 grid gap-4">{steps.map((step) => <div key={step.key} className="rounded-card bg-canvas p-4"><div className="flex flex-wrap items-center justify-between gap-2"><strong className="font-semibold">{names[step.key]}</strong>{step.isNow ? <Badge tone="good">Now</Badge> : <span className="text-sm text-ink-soft">{clockShortDay(step.from, zone)} to {clockShortDay(step.to ?? step.from, zone)}</span>}</div>
                    <ul className="mt-2.5 grid gap-1.5">{rows.map(([key, label]) => { const count = step.numbers[key]; return <li key={key} className="grid grid-cols-[1fr_auto] gap-x-3 text-sm"><span>{label}</span><strong>{count}</strong><span aria-hidden className="col-span-2 h-1.5 overflow-hidden rounded-pill bg-line"><span style={{ width: `${Math.round((count / Math.max(1, step.numbers.opened, count)) * 100)}%` }} className="block h-full bg-action" /></span></li>; })}</ul>
                    {step.numbers.people.length > 0 && <details className="mt-2.5"><summary className="flex min-h-11 cursor-pointer items-center font-medium text-action-dark">See {step.numbers.people.length} {step.numbers.people.length === 1 ? 'person' : 'people'}</summary><ul>{step.numbers.people.map((one) => <li key={one.code} className="border-t border-line py-2 text-sm"><span className="flex items-center justify-between gap-2"><strong>{one.code}</strong><Badge tone={one.level === 'Hot' ? 'bad' : one.level === 'Warm' ? 'warn' : 'plain'}>{one.level}</Badge></span><span className="text-ink-soft">{one.did.join(', ')}</span></li>)}</ul></details>}
                </div>)}</div></section>}
            {isEarly && phase && <section className="mt-5 border-t border-line pt-4">
                {on && <form className="grid gap-3" onSubmit={(event) => { event.preventDefault(); void send('/guests', { email }, 'POST'); }}><TextField label="Show it to your own buyer" type="email" required placeholder="name@example.com" help="They see this home at once, in each step" value={email} onChange={(event) => setEmail(event.target.value)} error={errors.email} /><Button type="submit" look="line" busy={busy}>Send the invitation</Button></form>}
                {errors.form && <div className="mt-3"><Notice tone="bad">{errors.form}</Notice></div>}
                {guests.length > 0 && <ul className="mt-3">{guests.map((one) => <li key={one.id} className="flex items-center gap-3 border-t border-line py-1.5"><span className="min-w-0 flex-1 truncate">{one.email}<span className="block text-sm text-ink-soft">{one.opened ? 'Looked at it' : 'Not opened yet'}</span></span><button type="button" aria-label={`Take away ${one.email}`} onClick={() => void send(`/guests/${one.id}`, {}, 'DELETE')} className="grid size-11 place-items-center rounded-control hover:bg-canvas"><X size={18} aria-hidden /></button></li>)}</ul>}
            </section>}
        </Card>
    );
}

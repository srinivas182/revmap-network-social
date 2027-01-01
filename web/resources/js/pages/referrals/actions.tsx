import { router, useForm } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import { formatMoney } from '@/lib/format';
import { Button } from '@/ui/button';
import { ChooseField, homeChoice } from '@/ui/choose-field';
import { CodeField } from '@/ui/code-field';
import { TextField } from '@/ui/field';
import { X } from '@/ui/icons';
import { PlaceBox } from '@/ui/place-box';
import { agentNote, type Agent, type Costs, type Draft, type Mine, type Sent } from './types';

/** Seconds before a new code can be sent. */
const WAIT = 60;

/** The person reads the code from their own mobile. Only then somebody else hears of them. */
export function Code({ one, done }: { one: Draft; done: () => void }) {
    const form = useForm({ code: '' });
    const [left, setLeft] = useState(WAIT);
    useEffect(() => { if (left <= 0) return; const timer = setTimeout(() => setLeft(left - 1), 1000); return () => clearTimeout(timer); }, [left]);
    // The window takes the first place for the keyboard when it opens. The code comes right after, so typing can start at once.
    const box = useRef<HTMLFormElement>(null);
    useEffect(() => { const timer = setTimeout(() => box.current?.querySelector('input')?.focus(), 150); return () => clearTimeout(timer); }, []);
    const send = (code: string) => { form.transform(() => ({ code })); form.post(`/refer/${one.id}/code`, { preserveScroll: true, onSuccess: done, onError: () => form.setData('code', '') }); };
    return (
        <form ref={box} noValidate className="space-y-4" onSubmit={(event) => { event.preventDefault(); send(form.data.code); }}>
            <p>We sent a code to the mobile of {one.name}, <strong className="font-semibold">{one.phone}</strong>. Ask them for it. So the agent knows that they are real, and that they agree.</p>
            <CodeField value={form.data.code} onChange={(code) => form.setData('code', code)} onDone={send} error={form.errors.code} />
            <Button type="submit" busy={form.processing} disabled={form.data.code.length < 6} className="min-h-13 w-full">Submit the lead</Button>
            <Button look="line" className="w-full" disabled={left > 0} onClick={() => router.post(`/refer/${one.id}/again`, {}, { preserveScroll: true, onSuccess: () => setLeft(WAIT) })}>{left > 0 ? `Send again in ${left} s` : 'Send again'}</Button>
            <p className="text-sm text-ink-soft">They are not with you now? Close this. The lead waits in your list as “Not submitted”.</p>
        </form>
    );
}

/** Once for all sellers: the agent says what they pay. After this, Accept is one press. */
export function Take({ one, costs, done }: { one: Mine; costs: Costs; done: () => void }) {
    const [example, setExample] = useState('900000');
    const form = useForm({ yes: true, rate: String(Number.parseFloat(costs.rate ?? '') || costs.least) });
    const typed = Number(form.data.rate.replace(',', '.'));
    const cost = Number.isFinite(typed) ? Math.round(Number(example) * typed) : 0;
    const errors = form.errors as Record<string, string | undefined>;
    return (
        <form noValidate className="space-y-4" onSubmit={(event) => { event.preventDefault(); form.transform((data) => ({ ...data, rate: data.rate.replace(',', '.') })); form.put(`/refer/${one.id}/answer`, { preserveScroll: true, onSuccess: done }); }}>
            <p>Set this <strong>once</strong>. It counts for every seller lead that you accept, and we do not ask again. You find it in the menu under “Seller lead value”.</p>
            <TextField required label="You pay, percent of the sold price" help={`At least ${costs.least}%, set by SRE. At most ${costs.most}%.`} inputMode="decimal" value={form.data.rate} onChange={(event) => form.setData('rate', event.target.value)} error={errors.rate} />
            <TextField label="Example: sold for, $" inputMode="numeric" value={example === '' ? '' : Number(example).toLocaleString('en-AU')} onChange={(event) => setExample(event.target.value.replace(/\D/g, '').slice(0, 10))} />
            <p aria-live="polite" className="rounded-control bg-action-soft px-4 py-3">You would pay <strong>{formatMoney(cost)}</strong>, with GST. Only when the home is sold: then you get an invoice, to pay in 14 days.</p>
            {errors.yes && <p role="alert" className="font-medium text-bad">{errors.yes}</p>}
            <Button type="submit" className="w-full" busy={form.processing}>Agree, save and accept</Button>
        </form>
    );
}

/** Nobody has this lead now, so the member chooses who gets it next. SRE never does that for them. */
export function Choose({ one, done }: { one: Sent; done: () => void }) {
    const [find, setFind] = useState('');
    const [agent, setAgent] = useState<Agent | null>(null);
    const form = useForm({ agent: 0, agree: false, agreement: '' });
    return (
        <form noValidate className="space-y-4" onSubmit={(event) => { event.preventDefault(); form.transform((data) => ({ ...data, agent: agent?.id ?? null, agreement: agent?.agreement ?? '' })); form.put(`/refer/${one.id}/agent`, { preserveScroll: true, onSuccess: done }); }}>
            <p>Who can help {one.name}? {one.toSre ? 'SRE passes the lead on to this agent.' : 'The lead goes to this agent right away.'}</p>
            {agent ? <p className="flex items-center justify-between gap-3 rounded-control bg-action-soft px-4 py-1.5"><span><strong>{agent.name}</strong>{agent.agency && `, ${agent.agency}`}</span><button type="button" aria-label="Choose another agent" onClick={() => setAgent(null)} className="grid size-11 place-items-center"><X size={17} aria-hidden /></button></p> : <PlaceBox<Agent> label="Agent" placeholder="Name of the agent" none="Nobody found. Try part of the name." value={find} onChange={setFind} address="/refer/agents" words={(one) => one.name} note={agentNote} onPick={(found) => { setAgent(found); setFind(''); form.clearErrors(); }} />}
            {form.errors.agent && <p role="alert" className="text-sm font-medium text-bad">{form.errors.agent}</p>}
            {agent && !one.toSre && <div><label className="flex cursor-pointer items-start gap-3"><input type="checkbox" checked={form.data.agree} onChange={(event) => form.setData('agree', event.target.checked)} aria-invalid={!!form.errors.agree} className="mt-0.5 size-6 shrink-0 accent-action" /><span>{agent.agreement}</span></label>{(form.errors.agree ?? form.errors.agreement) && <p role="alert" className="mt-1.5 text-sm font-medium text-bad">{form.errors.agree ?? form.errors.agreement}</p>}</div>}
            <Button type="submit" className="w-full" busy={form.processing}>Submit to this agent</Button>
        </form>
    );
}

export function Listed({ one, homes, done }: { one: Mine; homes: Record<string, string>; done: () => void }) {
    const form = useForm({ home: '' });
    const all = Object.entries(homes);
    if (all.length === 0) return <div className="space-y-4"><p>You have no such home on SRE yet. Make the listing first, then come back and choose it here.</p><Button className="w-full" onClick={() => router.post(`/refer/${one.id}/listing`)}>Make the listing</Button></div>;
    return <form className="space-y-4" onSubmit={(event) => { event.preventDefault(); form.put(`/refer/${one.id}/home`, { onSuccess: done }); }}><p>Choose the home of {one.name}. Then the person who sent them can follow it.</p><ChooseField label="Home" required choices={all.map(([value, label]) => homeChoice(value, label))} value={form.data.home} onChange={(home) => form.setData('home', home)} error={form.errors.home} /><Button type="submit" busy={form.processing} className="w-full">Save</Button></form>;
}

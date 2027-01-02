import { useForm } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import { Button } from '@/ui/button';
import { ChooseField, homeChoice } from '@/ui/choose-field';
import { SelectField, TextField } from '@/ui/field';
import { UserPlus, X } from '@/ui/icons';
import { PlaceBox } from '@/ui/place-box';
import { PlaceFields } from '@/ui/place-fields';
import { TextArea } from '@/ui/text-area';
import { agentNote, type Agent, type Choices, type Draft, type Kind, type Said } from './types';

const menu = (some: Record<string, string>) => [{ value: '', label: 'Choose' }, ...Object.entries(some).map(([value, label]) => ({ value, label }))];
const cut = (name: string | null | undefined): [string, string] => { const [first = '', ...rest] = (name ?? '').split(' '); return [first, rest.join(' ')]; };

/** For the line above the buttons, which names each field that is wrong. */
const names: Record<string, string> = { first: 'First name', last: 'Surname', name: 'Name', phone: 'Mobile', email: 'Email', agent: 'Agent', home_id: 'Property', street: 'Property address', suburb: 'Suburb', state: 'State', postcode: 'Postcode', type: 'Property type', when: 'When', tenure: 'The property is now', value: 'Value', words: 'Notes' };

/** The form of the old site. A buyer and a tenant: the agent, the property and the person. A seller and an investor: also their home. It can be kept as a draft. */
type Found = { unit: string; street_number: string; street: string; suburb: string; state: string; postcode: string };

export function Send({ kind, toSre, asksCode, choices, draft, done }: { kind: Kind; toSre: string; asksCode: boolean; choices: Choices; draft: Draft | null; done: (name: string | null) => void }) {
    const [first, last] = cut(draft?.name);
    const [theirFirst, theirLast] = cut(draft?.invited?.name);
    const form = useForm({ id: draft?.id ?? null, kind: kind.key, first, last, phone: draft?.phone ?? '', email: draft?.email ?? '', street: draft?.street ?? '', suburb: draft?.suburb ?? '', state: draft?.state ?? '', postcode: draft?.postcode ?? '', words: draft?.words ?? '', agent: draft?.agent?.id ?? null, home_id: draft?.home_id ?? null, details: { ...draft?.details } as Said, invites: !!draft?.invited, invite: { first: theirFirst, last: theirLast, phone: draft?.invited?.phone ?? '', email: draft?.invited?.email ?? '' }, agree: false, agreement: kind.toSre ? toSre : (draft?.agent?.agreement ?? ''), draft: false });
    const errors = form.errors as Record<string, string | undefined>;
    const box = useRef<HTMLFormElement>(null);
    const [find, setFind] = useState('');
    const [agent, setAgent] = useState<Agent | null>(draft?.agent ?? null);
    const [place, setPlace] = useState('');
    const [homes, setHomes] = useState<{ id: number; address: string; price: string }[] | null>(null);
    const agentId = agent?.id ?? null;
    useEffect(() => {
        if (agentId === null || kind.toSre) return;
        const stop = new AbortController();
        fetch(`/refer/homes?agent=${agentId}&kind=${kind.key}`, { headers: { Accept: 'application/json' }, signal: stop.signal }).then(async (answer) => { if (answer.ok) setHomes(await answer.json()); }).catch(() => undefined);
        return () => stop.abort();
    }, [agentId, kind.key, kind.toSre]);
    const text = (key: 'first' | 'last' | 'phone' | 'email' | 'street') => ({ value: form.data[key], error: errors[key] ?? (key === 'first' ? errors.name : undefined), onChange: (event: { target: { value: string } }) => form.setData(key, event.target.value) });
    const theirs = (key: 'first' | 'last' | 'phone' | 'email') => ({ value: form.data.invite[key], error: errors[`invite.${key}`], onChange: (event: { target: { value: string } }) => form.setData('invite', { ...form.data.invite, [key]: event.target.value }) });
    const said = form.data.details;
    const say = (more: Said) => form.setData((now) => ({ ...now, details: { ...now.details, ...more } }));
    const pick = (key: 'type' | 'when' | 'tenure', label: string, some: Record<string, string>) => <SelectField label={label} required options={menu(some)} value={said[key] ?? ''} onChange={(event) => say({ [key]: event.target.value || null })} error={errors[`details.${key}`]} />;
    const choose = (one: Agent | null) => { setAgent(one); setHomes(null); setFind(''); form.setData((now) => ({ ...now, agent: one?.id ?? null, home_id: null, invites: false, ...(!kind.toSre && { agreement: one?.agreement ?? '', agree: false }) })); };
    const send = (isDraft: boolean) => { form.transform((data) => ({ ...data, draft: isDraft })); form.post('/refer', { preserveScroll: true, onError: () => setTimeout(() => { const wrong = box.current?.querySelector<HTMLElement>('[aria-invalid=true], [role=alert]'); wrong?.scrollIntoView({ block: 'center' }); wrong?.focus({ preventScroll: true }); }, 50), onSuccess: () => done(!isDraft && asksCode ? `${form.data.first} ${form.data.last}`.trim() : null) }); };
    const who = kind.label.toLowerCase();
    return (
        <form ref={box} noValidate className="space-y-4" onSubmit={(event) => { event.preventDefault(); send(false); }}>
            {agent ? <div className="flex items-center justify-between gap-3 rounded-control border border-action bg-action-soft px-4 py-2.5"><p><span className="block text-sm text-ink-soft">Agent</span><strong>{agent.name}</strong><span className="block text-sm text-ink-soft">{[agent.code && `Member code ${agent.code}`, agent.agency].filter(Boolean).join(', ')}</span></p><button type="button" aria-label="Choose another agent" onClick={() => choose(null)} className="grid size-11 shrink-0 place-items-center"><X size={18} aria-hidden /></button></div>
                : form.data.invites ? <fieldset className="space-y-4 rounded-card border border-line p-4"><legend className="px-1 font-semibold">The agent you invite</legend><div className="grid gap-4 sm:grid-cols-2"><TextField label="First name" required maxLength={40} {...theirs('first')} /><TextField label="Surname" required maxLength={40} {...theirs('last')} /><TextField label="Mobile" type="tel" required {...theirs('phone')} /><TextField label="Email" type="email" required {...theirs('email')} /></div><p className="text-sm text-ink-soft">The agent gets one email with your first name and a link to join. The name of the {who} is not in it.</p><Button look="line" onClick={() => form.setData('invites', false)}>Choose an agent on SRE</Button></fieldset>
                    : <div><PlaceBox<Agent> label="Agent" must placeholder="Name of the agent" none={kind.toSre ? 'Nobody found. Try part of the name, or invite the agent.' : 'Nobody found. Try part of the name.'} value={find} onChange={setFind} address="/refer/agents" words={(one) => one.name} note={agentNote} onPick={choose} />{errors.agent && <p role="alert" className="mt-1.5 text-sm font-medium text-bad">{errors.agent}</p>}{kind.toSre && <Button look="line" className="mt-2.5 py-2 whitespace-normal!" onClick={() => form.setData('invites', true)}><UserPlus size={18} aria-hidden />The agent is not on SRE? Invite them</Button>}</div>}
            {kind.toSre && <p className="text-sm text-ink-soft">By law this goes to SRE first. SRE then sends it to this agent.</p>}
            {!kind.toSre && <ChooseField label="Property" required={!!homes?.length} disabled={!agent || !homes?.length} help={!agent ? 'Choose the agent first. Then you see the homes of this agent.' : homes === null ? undefined : homes.length === 0 ? `${agent.name} has no home ${kind.key === 'buyer' ? 'for sale' : 'for rent'} now. You can send the person anyway.` : undefined} none={!agent ? 'Choose the agent first' : homes === null ? 'One moment' : homes.length === 0 ? 'None now' : 'Choose'} choices={(homes ?? []).map((one) => homeChoice(one.id, one.address, one.price))} value={String(form.data.home_id ?? '')} onChange={(home) => form.setData('home_id', Number(home) || null)} error={errors.home_id} />}
            {kind.toSre && <>{pick('type', 'Property type', choices.types)}<PlaceBox<Found> label="Find the address" placeholder="Start with the number, such as 12 Sample" none="Nothing found. Fill in the boxes below." value={place} onChange={setPlace} address="/places/addresses" words={(one) => `${one.unit ? `${one.unit}/` : ''}${one.street_number} ${one.street}, ${one.suburb} ${one.state} ${one.postcode}`} onPick={(one) => { setPlace(`${one.unit ? `${one.unit}/` : ''}${one.street_number} ${one.street}, ${one.suburb} ${one.state} ${one.postcode}`); form.setData((now) => ({ ...now, street: `${one.unit ? `${one.unit}/` : ''}${one.street_number} ${one.street}`, suburb: one.suburb, state: one.state, postcode: one.postcode })); }} /><TextField label="Property address" required maxLength={120} placeholder="Number and street" {...text('street')} /><PlaceFields label="Suburb" required value={form.data} errors={errors} onChange={(place) => form.setData((now) => ({ ...now, ...place }))} /></>}
            <h3 className="border-t border-line pt-4 text-lg font-semibold">The {who}</h3>
            <div className="grid gap-4 sm:grid-cols-2"><TextField label="First name" required maxLength={40} {...text('first')} /><TextField label="Surname" required maxLength={40} {...text('last')} /><TextField label="Mobile" type="tel" required help={asksCode ? 'A code goes there' : undefined} {...text('phone')} /><TextField label="Email" type="email" required {...text('email')} /></div>
            {kind.toSre && <div className="grid gap-4 sm:grid-cols-2"><TextField label={kind.key === 'seller' ? 'Estimated value ($)' : said.type === 'commercial' ? 'Estimated rent a year ($)' : 'Estimated rent a week ($)'} required inputMode="numeric" value={said.value ? Number(said.value).toLocaleString('en-AU') : ''} onChange={(event) => say({ value: Number(event.target.value.replace(/\D/g, '').slice(0, 10)) || null })} error={errors['details.value']} />{pick('when', kind.key === 'seller' ? 'When do they want to sell?' : 'When do they want to let?', choices.when)}<div className="sm:col-span-2">{pick('tenure', 'The property is now', choices.tenure)}</div></div>}
            <TextArea label="Notes" help="Such as when to call." rows={3} maxLength={600} value={form.data.words} onChange={(event) => form.setData('words', event.target.value)} error={errors.words} />
            {form.data.agreement !== '' && <div><label className="flex cursor-pointer items-start gap-3"><input type="checkbox" checked={form.data.agree} onChange={(event) => form.setData('agree', event.target.checked)} aria-invalid={!!errors.agree} className="mt-0.5 size-6 shrink-0 accent-action" /><span>{form.data.agreement}</span></label>{(errors.agree ?? errors.agreement) && <p role="alert" className="mt-1.5 text-sm font-medium text-bad">{errors.agree ?? errors.agreement}</p>}</div>}
            {Object.keys(errors).length > 0 && <p role="alert" className="rounded-control bg-bad-soft px-4 py-3 font-medium text-bad">Not sent yet. Please look at: {[...new Set(Object.keys(errors).filter((key) => key !== 'name' || !errors.first).map((key) => names[key.split('.').pop() ?? ''] ?? 'the box to tick'))].join(', ')}.</p>}
            <div className="grid grid-cols-3 gap-2.5"><Button look="line" className="min-h-13" onClick={() => done(null)}>Close</Button><Button look="line" className="min-h-13" disabled={form.processing} onClick={() => send(true)}>Save</Button><Button type="submit" className="min-h-13" busy={form.processing} busyText="Sending">Submit</Button></div>
        </form>
    );
}

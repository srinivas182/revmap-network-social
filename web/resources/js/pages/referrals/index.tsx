import { Head, Link, router, useForm } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { formatDateTime, formatMoney } from '@/lib/format';
import { Button, ButtonLink } from '@/ui/button';
import { Badge, Card, Empty, PageTitle } from '@/ui/card';
import { Dialog } from '@/ui/dialog';
import { SelectField, TextField } from '@/ui/field';
import { House, KeyRound, Plus, Search, TrendingUp, UserPlus, X, type LucideIcon } from '@/ui/icons';
import { KpiGrid } from '@/ui/kpi';
import { PlaceBox } from '@/ui/place-box';
import { PlaceFields } from '@/ui/place-fields';
import { TextArea } from '@/ui/text-area';
import { Lines, type Line } from './lines';
import { Track, type Steps } from './track';

type Said = { type?: string | null; value?: number | null; when?: string | null; tenure?: string | null; loan?: string | null; beds?: number | null; people?: number | null; pets?: string | null };
type Choices = Record<'types' | 'when' | 'tenure' | 'loan', Record<string, string>>;
type Draft = { id: number; step: 'draft' | 'code'; kind: string; name: string; phone: string | null; email: string | null; street: string | null; suburb: string | null; state: string | null; postcode: string | null; words: string | null; details: Said | null; home_id: number | null; home_words: string | null; agent: Agent | null };
type Kind = { key: string; label: string; help: string; toSre: boolean };
type Agent = { id: number; name: string; agency: string | null; agreement: string };
type Sent = { id: number; kind: string; name: string; place: string; step: string; toSre: boolean; agent: string | null; home: string | null; lines: Line[]; proved: boolean; why: string | null; at: string };
type Mine = { id: number; kind: string; step: string; name: string; place: string; lead: number | null; mayList: boolean; rate: string | null; fee?: number | null; toSre: boolean; at: string; home?: string | null; lines?: Line[]; proved?: boolean };
type Part = { id: number; level: number; share: string; cents: number; suburb: string | null; tenant: boolean; readyAt: string | null; paidAt: string | null };
type Props = { isMine: boolean; asksCode: boolean; choices: Choices; drafts: Draft[]; least: number | null; leastFee: number | null; bonuses: Part[]; kinds: Kind[]; steps: Steps; toSre: string; counts: { total: number; waiting: number; working: number; won: number }; homes: Record<string, string>; sent: Sent[]; mine: Mine[] };
const signs: Record<string, LucideIcon> = { buyer: Search, tenant: KeyRound, seller: House, investor: TrendingUp };

/** Somebody you know wants to buy, rent, sell or invest: send them here, and follow what happens. */
export default function Refer({ isMine, asksCode, choices, drafts, kinds, steps, toSre, counts, homes, sent, mine, least, leastFee, bonuses }: Props) {
    const [taking, setTaking] = useState<Mine | null>(null);
    const [open, setOpen] = useState<string | null>(null);
    const [listing, setListing] = useState<Mine | null>(null);
    const [draft, setDraft] = useState<Draft | null>(null);
    const [typing, setTyping] = useState<number | null>(null);
    const kind = kinds.find((one) => one.key === open);
    /** After sending, the box for the code opens by itself. */
    const [asked, setAsked] = useState<string | null>(null);
    const waits = drafts.find((one) => one.step === 'code' && (one.id === typing || (typing === null && asked !== null && one.name === asked)));
    return (
        <>
            <Head title={isMine ? 'Leads' : 'Refer someone'} />
            <PageTitle title={isMine ? 'Leads' : 'Refer someone'}>Somebody you know wants to buy, rent, sell or invest? Send them to people who help, and follow each step here.</PageTitle>
            <ul className="mb-4 grid grid-cols-2 gap-3 xl:grid-cols-4 xl:gap-5">{kinds.map((one) => { const Icon = signs[one.key] ?? UserPlus; return <li key={one.key}><button type="button" onClick={() => { setDraft(null); setOpen(one.key); }} className="flex h-full w-full flex-col items-start gap-2.5 rounded-2xl border border-line bg-surface p-4 text-left shadow-[0_1px_2px_#1018260a] hover:border-action sm:p-5"><span aria-hidden className="grid size-11 place-items-center rounded-control bg-action-soft text-action-dark"><Icon size={22} /></span><strong className="text-lg">{one.label}</strong><span className="text-ink-soft">{one.help}</span><span className="mt-auto flex items-center gap-1.5 pt-1 font-semibold text-action-dark"><Plus size={17} aria-hidden />Send one</span></button></li>; })}</ul>
            <KpiGrid items={[
                { label: 'People you sent', value: String(counts.total), note: 'All together', tone: 'plain' }, { label: 'Waiting', value: String(counts.waiting), note: 'For SRE or an agent', tone: counts.waiting > 0 ? 'warn' : 'plain' },
                { label: 'With an agent', value: String(counts.working), note: 'Someone helps them now', tone: 'good' }, { label: 'Done', value: String(counts.won), note: 'Thank you', tone: 'good' },
            ]} />
            <div className="grid gap-4 xl:gap-5">
                {mine.length > 0 && <Card title="People for you" note={String(mine.length)}><ul>{mine.map((one) => <li key={one.id} className="flex flex-wrap items-center gap-3 border-t border-line py-3.5 first:border-0 first:pt-0"><div className="min-w-0 flex-1 basis-56"><p className="font-semibold">{one.name} <Badge tone="info">{one.kind}</Badge></p><p className="text-ink-soft">{[one.place, formatDateTime(one.at)].filter(Boolean).join(', ')}</p>{one.rate && <p className="text-sm text-ink-soft">You agreed to {one.rate} of the sold price</p>}{one.fee && <p className="text-sm text-ink-soft">You agreed to pay {formatMoney(one.fee * 100)} when they move in</p>}{one.step === 'offered' && <><Lines home={one.home} lines={one.lines} proved={one.proved} /><p className="mt-1.5">Accept, and you see the whole name{one.toSre ? ', the number and the address' : ' and the number'}.</p></>}</div>
                    <div className="flex flex-wrap gap-2.5">{one.step === 'offered' ? <><Button onClick={() => ((least !== null && one.toSre) || (leastFee !== null && one.kind === 'Tenant') ? setTaking(one) : router.put(`/refer/${one.id}/answer`, { yes: true }))}>Accept</Button><Button look="line" onClick={() => router.put(`/refer/${one.id}/answer`, { yes: false }, { preserveScroll: true })}>Reject</Button></> : <>{one.lead && <ButtonLink look="line" href={`/leads/${one.lead}`}>Open the lead</ButtonLink>}{one.mayList && <><Button onClick={() => router.post(`/refer/${one.id}/listing`)}>Make the listing</Button><Button look="line" onClick={() => setListing(one)}>It is listed already</Button></>}{one.step === 'listed' && <Badge tone="good">{steps.listed}</Badge>}</>}</div></li>)}</ul></Card>}
                {drafts.length > 0 && <Card title="Not sent yet" note={String(drafts.length)}><ul>{drafts.map((one) => <li key={one.id} className="flex flex-wrap items-center gap-3 border-t border-line py-3.5 first:border-0 first:pt-0"><div className="min-w-0 flex-1 basis-56"><p className="font-semibold">{one.name} <Badge tone="info">{kinds.find(({ key }) => key === one.kind)?.label}</Badge></p><p className="text-ink-soft">{one.step === 'code' ? `Waits for the code on ${one.phone}` : 'Saved. Nobody was told yet'}</p></div><div className="flex flex-wrap gap-2.5">{one.step === 'code' && <Button onClick={() => setTyping(one.id)}>Type the code</Button>}<Button look="line" onClick={() => { setDraft(one); setOpen(one.kind); }}>{one.step === 'code' ? 'Change it' : 'Go on'}</Button><Button look="line" onClick={() => router.delete(`/refer/${one.id}`, { preserveScroll: true })}>Remove</Button></div></li>)}</ul></Card>}
                <Card title="People you sent" note={sent.length > 0 ? String(sent.length) : undefined}>{sent.length === 0 ? <Empty title="Nobody yet" icon={UserPlus}>Choose above what they want. It takes a minute, and you see here what happens.</Empty> : <ul>{sent.map((one) => <li key={one.id} className="grid gap-x-6 gap-y-3 border-t border-line py-4 first:border-0 first:pt-0 lg:grid-cols-[1fr_1.3fr] lg:items-center"><div className="min-w-0"><p className="font-semibold">{one.name} <Badge tone="info">{one.kind}</Badge></p><p className="text-ink-soft">{[one.place, one.agent && `with ${one.agent}`].filter(Boolean).join(', ')}</p><p className="text-sm text-ink-soft">Sent {formatDateTime(one.at)}{one.proved && '. The person gave the code'}</p><Lines home={one.home} lines={one.lines} />{one.why && <p className="mt-1">{one.why}</p>}</div><Track step={one.step} steps={steps} toSre={one.toSre} /></li>)}</ul>}</Card>
                {bonuses.length > 0 && <Card title="Your referral bonuses" note={formatMoney(bonuses.reduce((sum, one) => sum + one.cents, 0))}><p className="mb-1 text-ink-soft">This is a test. No real money is paid.</p><ul>{bonuses.map((one) => <li key={one.id} className="flex items-center justify-between gap-3 border-t border-line py-3 first:border-0"><span><strong className="font-semibold">{one.level === 1 ? `You sent the ${one.tenant ? 'tenant' : 'seller'}${one.suburb ? ` in ${one.suburb}` : ''}` : `Somebody in your network sent a ${one.tenant ? 'tenant' : 'seller'}`}</strong><span className="block text-sm text-ink-soft">{one.level === 1 ? 'Socialiser' : `Level ${one.level - 1}`}, {one.share}{one.readyAt && `. Ready ${formatDateTime(one.readyAt)}`}</span></span><strong className="tabular-nums">{formatMoney(one.cents)}</strong></li>)}</ul></Card>}
            </div>
            <Dialog title={taking?.toSre === false ? 'The fee when they move in' : 'The fee when it is sold'} open={taking !== null} onClose={() => setTaking(null)}>{taking && taking.kind === 'Tenant' && leastFee !== null && <TakeTenant key={taking.id} one={taking} least={leastFee} />}{taking && taking.toSre && least !== null && <Take key={taking.id} one={taking} least={least} />}</Dialog>
            <Dialog title={kind ? `New ${kind.label.toLowerCase()} lead` : ''} open={kind !== undefined} onClose={() => setOpen(null)}>{kind && <Send key={`${kind.key}${draft?.id ?? ''}`} {...{ kind, toSre, asksCode, choices, draft }} done={(name) => { setOpen(null); setAsked(name); }} />}</Dialog>
            <Dialog title="Type the code" open={waits !== undefined} onClose={() => { setTyping(null); setAsked(null); }}>{waits && <Code key={waits.id} one={waits} done={() => setTyping(null)} />}</Dialog>
            <Dialog title="Which home is it?" open={listing !== null} onClose={() => setListing(null)}>{listing && <Listed key={listing.id} one={listing} homes={homes} done={() => setListing(null)} />}</Dialog>
        </>
    );
}

const values: Record<string, string> = { buyer: 'Budget, up to ($)', tenant: 'Rent a week, up to ($)', seller: 'Value, about ($)', investor: 'Rent a week, about ($)' };
const menu = (some: Record<string, string>) => [{ value: '', label: 'Choose' }, ...Object.entries(some).map(([value, label]) => ({ value, label }))];

/** One form, with the questions of each kind of lead. It can be kept as a draft. */
function Send({ kind, toSre, asksCode, choices, draft, done }: { kind: Kind; toSre: string; asksCode: boolean; choices: Choices; draft: Draft | null; done: (name: string | null) => void }) {
    const form = useForm({ id: draft?.id ?? null, kind: kind.key, name: draft?.name ?? '', phone: draft?.phone ?? '', email: draft?.email ?? '', street: draft?.street ?? '', suburb: draft?.suburb ?? '', state: draft?.state ?? '', postcode: draft?.postcode ?? '', words: draft?.words ?? '', agent: draft?.agent?.id ?? null, home_id: draft?.home_id ?? null, details: { ...draft?.details } as Said, agree: false, agreement: kind.toSre ? toSre : (draft?.agent?.agreement ?? ''), draft: false });
    const errors = form.errors as Record<string, string | undefined>;
    const [find, setFind] = useState('');
    const [agent, setAgent] = useState<Agent | null>(draft?.agent ?? null);
    const [homes, setHomes] = useState<{ id: number; address: string; price: string }[] | null>(null);
    const agentId = agent?.id ?? null;
    useEffect(() => {
        if (agentId === null || kind.toSre) return;
        const stop = new AbortController();
        fetch(`/refer/homes?agent=${agentId}&kind=${kind.key}`, { headers: { Accept: 'application/json' }, signal: stop.signal }).then(async (answer) => { if (answer.ok) setHomes(await answer.json()); }).catch(() => undefined);
        return () => stop.abort();
    }, [agentId, kind.key, kind.toSre]);
    const text = (key: 'name' | 'phone' | 'email' | 'street') => ({ value: form.data[key], error: errors[key], onChange: (event: { target: { value: string } }) => form.setData(key, event.target.value) });
    const say = (more: Said) => form.setData((now) => ({ ...now, details: { ...now.details, ...more } }));
    const said = form.data.details;
    const number = (key: 'value' | 'beds' | 'people', label: string) => <TextField label={label} inputMode="numeric" value={said[key] ? Number(said[key]).toLocaleString('en-AU') : ''} onChange={(event) => say({ [key]: Number(event.target.value.replace(/\D/g, '').slice(0, 10)) || null })} error={errors[`details.${key}`]} />;
    const pick = (key: 'type' | 'when' | 'tenure' | 'loan', label: string, some: Record<string, string>, required = false) => <SelectField label={label} required={required} options={menu(some)} value={said[key] ?? ''} onChange={(event) => say({ [key]: event.target.value || null })} error={errors[`details.${key}`]} />;
    const choose = (one: Agent | null) => { setAgent(one); setHomes(null); setFind(''); form.setData((now) => ({ ...now, agent: one?.id ?? null, home_id: null, ...(!kind.toSre && { agreement: one?.agreement ?? '', agree: false }) })); };
    const send = (isDraft: boolean) => { form.transform((data) => ({ ...data, draft: isDraft })); form.post('/refer', { preserveScroll: true, onSuccess: () => done(!isDraft && asksCode ? form.data.name : null) }); };
    return (
        <form noValidate className="space-y-4" onSubmit={(event) => { event.preventDefault(); send(false); }}>
            {agent ? <div className="flex items-center justify-between gap-3 rounded-control border border-action bg-action-soft px-4 py-2.5"><p><span className="block text-sm text-ink-soft">{kind.toSre ? 'You would like' : 'Goes to'}</span><strong>{agent.name}</strong>{agent.agency && `, ${agent.agency}`}</p><button type="button" aria-label="Choose another agent" onClick={() => choose(null)} className="grid size-11 place-items-center"><X size={18} aria-hidden /></button></div>
                : <div><PlaceBox<Agent> label={kind.toSre ? 'Which agent would you like?' : 'Which agent?'} must={!kind.toSre} placeholder="Name of an agent or agency" none="Nobody found. Try part of the name." value={find} onChange={setFind} address="/refer/agents" words={(one) => (one.agency ? `${one.name}, ${one.agency}` : one.name)} onPick={choose} />{errors.agent && <p role="alert" className="mt-1.5 text-sm font-medium text-bad">{errors.agent}</p>}</div>}
            {kind.toSre && <p className="text-sm text-ink-soft">By law this goes to SRE first. SRE then asks the agent you would like, or finds one.</p>}
            {!kind.toSre && <SelectField label={kind.key === 'buyer' ? 'Which home do they want to buy?' : 'Which home do they want to rent?'} disabled={!agent || homes === null} help={!agent ? 'Choose the agent first. Then you see the homes of this agent.' : homes === null ? undefined : homes.length === 0 ? `${agent.name} has no home ${kind.key === 'buyer' ? 'for sale' : 'for rent'} now. You can send the person anyway.` : undefined} options={[{ value: '', label: !agent ? 'Choose the agent first' : homes === null ? 'One moment' : homes.length === 0 ? 'None now' : 'No special home' }, ...(homes ?? []).map((one) => ({ value: String(one.id), label: `${one.address}. ${one.price}` }))]} value={String(form.data.home_id ?? '')} onChange={(event) => form.setData('home_id', Number(event.target.value) || null)} />}
            <h3 className="border-t border-line pt-4 text-lg font-semibold">The {kind.label.toLowerCase()}</h3>
            <TextField label="Their name" required maxLength={80} {...text('name')} />
            <div className="grid gap-4 sm:grid-cols-2"><TextField label="Mobile" type="tel" required={asksCode} help={asksCode ? 'A code goes there' : undefined} {...text('phone')} /><TextField label="Email" type="email" {...text('email')} /></div>
            {kind.toSre ? <><h3 className="border-t border-line pt-4 text-lg font-semibold">Their home</h3>{pick('type', 'Kind of property', choices.types, true)}<TextField label="Number and street" required maxLength={120} {...text('street')} /></> : <h3 className="border-t border-line pt-4 text-lg font-semibold">What they look for</h3>}
            <PlaceFields label={kind.toSre ? 'Suburb' : 'Suburb they like'} required={kind.toSre} value={form.data} errors={errors} onChange={(place) => form.setData((now) => ({ ...now, ...place }))} />
            <div className="grid gap-4 sm:grid-cols-2">{number('value', values[kind.key] ?? 'Value ($)')}{pick('when', kind.toSre ? (kind.key === 'seller' ? 'When do they want to sell?' : 'When do they want to let?') : 'When do they want to move?', choices.when, true)}
                {kind.toSre && pick('tenure', 'The home is now', choices.tenure)}{kind.key === 'buyer' && <>{number('beds', 'Bedrooms, at least')}{pick('loan', 'Money', choices.loan)}</>}
                {kind.key === 'tenant' && <>{number('people', 'How many people move in?')}<TextField label="Pets" maxLength={60} placeholder="Such as one small dog" value={said.pets ?? ''} onChange={(event) => say({ pets: event.target.value || null })} error={errors['details.pets']} /></>}</div>
            <TextArea label="What else should we know?" help="Such as when to call." rows={3} maxLength={600} value={form.data.words} onChange={(event) => form.setData('words', event.target.value)} error={errors.words} />
            {form.data.agreement !== '' && <div><label className="flex cursor-pointer items-start gap-3"><input type="checkbox" checked={form.data.agree} onChange={(event) => form.setData('agree', event.target.checked)} aria-invalid={!!errors.agree} className="mt-0.5 size-6 shrink-0 accent-action" /><span>{form.data.agreement}</span></label>{(errors.agree ?? errors.agreement) && <p role="alert" className="mt-1.5 text-sm font-medium text-bad">{errors.agree ?? errors.agreement}</p>}</div>}
            <div className="grid grid-cols-2 gap-2.5"><Button look="line" className="min-h-13" disabled={form.processing} onClick={() => send(true)}>Save as draft</Button><Button type="submit" className="min-h-13" busy={form.processing} busyText="Sending">Submit</Button></div>
        </form>
    );
}

/** The person reads the code from their own mobile. Only then somebody else hears of them. */
function Code({ one, done }: { one: Draft; done: () => void }) {
    const form = useForm({ code: '' });
    return (
        <form noValidate className="space-y-4" onSubmit={(event) => { event.preventDefault(); form.post(`/refer/${one.id}/code`, { preserveScroll: true, onSuccess: done }); }}>
            <p>We sent a code to the mobile of {one.name}, <strong className="font-semibold">{one.phone}</strong>. Ask them for it. So the agent knows that they are real, and that they agree.</p>
            <TextField label="The code" required inputMode="numeric" autoComplete="one-time-code" maxLength={7} value={form.data.code} onChange={(event) => form.setData('code', event.target.value)} error={form.errors.code} />
            <Button type="submit" busy={form.processing} className="min-h-13 w-full">Send the lead</Button>
            <Button look="line" className="w-full" onClick={() => router.post(`/refer/${one.id}/again`, {}, { preserveScroll: true })}>Send a new code</Button>
            <p className="text-sm text-ink-soft">They are not with you now? Close this. The lead waits under “Not sent yet”.</p>
        </form>
    );
}

/** The agent sees what it costs before they say yes, with an example in dollars. */
function Take({ one, least }: { one: Mine; least: number }) {
    const [text, setText] = useState(String(least / 100));
    const [example, setExample] = useState('900000');
    const form = useForm({ yes: true, rate: least, agree: false });
    const rate = Math.round(Number(text.replace(',', '.')) * 100);
    const cost = Number.isFinite(rate) ? Math.round(Number(example.replace(/\D/g, '')) * rate / 100) : 0;
    return (
        <form noValidate className="space-y-4" onSubmit={(event) => { event.preventDefault(); form.transform((data) => ({ ...data, rate: Number.isFinite(rate) ? rate : 0 })); form.put(`/refer/${one.id}/answer`); }}>
            <p>You pay only when the home of {one.name} is sold. Then you get an invoice from SRE, to pay in 14 days.</p>
            <TextField required label="Your fee, % of the sold price" help={`At least ${least / 100}%. You may offer more.`} inputMode="decimal" value={text} onChange={(event) => setText(event.target.value)} error={form.errors.rate} />
            <TextField label="Example: sold for, $" inputMode="numeric" value={example} onChange={(event) => setExample(event.target.value)} />
            <p aria-live="polite" className="rounded-control bg-action-soft px-4 py-3">You would pay <strong>{formatMoney(cost)}</strong>, with GST.</p>
            <div><label className="flex cursor-pointer items-start gap-3"><input type="checkbox" checked={form.data.agree} onChange={(event) => form.setData('agree', event.target.checked)} aria-invalid={!!form.errors.agree} className="mt-0.5 size-6 shrink-0 accent-action" /><span>I agree to pay this part of the sold price when this home is sold.</span></label>{form.errors.agree && <p role="alert" className="mt-1.5 text-sm font-medium text-bad">{form.errors.agree}</p>}</div>
            <Button type="submit" className="w-full" busy={form.processing}>Accept</Button>
        </form>
    );
}

/** For a tenant it is one sum, not a part of a price. */
function TakeTenant({ one, least }: { one: Mine; least: number }) {
    const form = useForm({ yes: true, fee: String(least), agree: false });
    return (
        <form noValidate className="space-y-4" onSubmit={(event) => { event.preventDefault(); form.put(`/refer/${one.id}/answer`); }}>
            <p>You pay only when {one.name} moves into one of your homes. Then you get an invoice from SRE, to pay in 14 days.</p>
            <TextField required label="Your fee ($), with GST" help={`At least $${least}. You may offer more.`} inputMode="numeric" value={form.data.fee} onChange={(event) => form.setData('fee', event.target.value.replace(/\D/g, ''))} error={form.errors.fee} />
            <div><label className="flex cursor-pointer items-start gap-3"><input type="checkbox" checked={form.data.agree} onChange={(event) => form.setData('agree', event.target.checked)} aria-invalid={!!form.errors.agree} className="mt-0.5 size-6 shrink-0 accent-action" /><span>I agree to pay this when this tenant moves in.</span></label>{form.errors.agree && <p role="alert" className="mt-1.5 text-sm font-medium text-bad">{form.errors.agree}</p>}</div>
            <Button type="submit" className="w-full" busy={form.processing}>Accept</Button>
        </form>
    );
}

function Listed({ one, homes, done }: { one: Mine; homes: Record<string, string>; done: () => void }) {
    const form = useForm({ home: '' });
    const all = Object.entries(homes);
    if (all.length === 0) return <div className="space-y-4"><p>You have no home for sale yet. Make the listing first, then come back and choose it here.</p><Link href="/listings/new" className="flex min-h-12 items-center justify-center rounded-control bg-action font-semibold text-white">Make the listing</Link></div>;
    return <form className="space-y-4" onSubmit={(event) => { event.preventDefault(); form.put(`/refer/${one.id}/home`, { onSuccess: done }); }}><p>Choose the home of {one.name}. Then the person who sent them can follow it.</p><SelectField label="Home" options={[{ value: '', label: 'Choose one' }, ...all.map(([value, label]) => ({ value, label }))]} value={form.data.home} onChange={(event) => form.setData('home', event.target.value)} error={form.errors.home} /><Button type="submit" busy={form.processing} className="w-full">Save</Button></form>;
}

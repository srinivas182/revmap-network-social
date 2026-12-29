import { Head, Link, router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { formatDateTime, formatMoney } from '@/lib/format';
import { Button, ButtonLink } from '@/ui/button';
import { Badge, Card, Empty, PageTitle } from '@/ui/card';
import { Dialog } from '@/ui/dialog';
import { SelectField, TextField } from '@/ui/field';
import { House, KeyRound, Plus, Search, TrendingUp, UserPlus, X, type LucideIcon } from '@/ui/icons';
import { KpiGrid } from '@/ui/kpi';
import { PlaceBox } from '@/ui/place-box';
import { TextArea } from '@/ui/text-area';
import { Track, type Steps } from './track';

type Kind = { key: string; label: string; help: string; toSre: boolean };
type Agent = { id: number; name: string; agency: string | null; agreement: string };
type Sent = { id: number; kind: string; name: string; place: string; step: string; agent: string | null; why: string | null; at: string };
type Mine = { id: number; kind: string; step: string; name: string; place: string; lead: number | null; mayList: boolean; rate: string | null; toSre: boolean; at: string };
type Part = { id: number; level: number; share: string; cents: number; suburb: string | null; readyAt: string | null; paidAt: string | null };
type Props = { isMine: boolean; least: number | null; bonuses: Part[]; kinds: Kind[]; steps: Steps; toSre: string; counts: { total: number; waiting: number; working: number; won: number }; homes: Record<string, string>; sent: Sent[]; mine: Mine[] };
const signs: Record<string, LucideIcon> = { buyer: Search, tenant: KeyRound, seller: House, investor: TrendingUp };

/** Somebody you know wants to buy, rent, sell or invest: send them here, and follow what happens. */
export default function Refer({ isMine, kinds, steps, toSre, counts, homes, sent, mine, least, bonuses }: Props) {
    const [taking, setTaking] = useState<Mine | null>(null);
    const [open, setOpen] = useState<string | null>(null);
    const [listing, setListing] = useState<Mine | null>(null);
    const kind = kinds.find((one) => one.key === open);
    return (
        <>
            <Head title={isMine ? 'Leads' : 'Refer someone'} />
            <PageTitle title={isMine ? 'Leads' : 'Refer someone'}>Somebody you know wants to buy, rent, sell or invest? Send them to people who help, and follow each step here.</PageTitle>
            <ul className="mb-4 grid grid-cols-2 gap-3 xl:grid-cols-4 xl:gap-5">{kinds.map((one) => { const Icon = signs[one.key] ?? UserPlus; return <li key={one.key}><button type="button" onClick={() => setOpen(one.key)} className="flex h-full w-full flex-col items-start gap-2.5 rounded-2xl border border-line bg-surface p-4 text-left shadow-[0_1px_2px_#1018260a] hover:border-action sm:p-5"><span aria-hidden className="grid size-11 place-items-center rounded-control bg-action-soft text-action-dark"><Icon size={22} /></span><strong className="text-lg">{one.label}</strong><span className="text-ink-soft">{one.help}</span><span className="mt-auto flex items-center gap-1.5 pt-1 font-semibold text-action-dark"><Plus size={17} aria-hidden />Send one</span></button></li>; })}</ul>
            <KpiGrid items={[
                { label: 'People you sent', value: String(counts.total), note: 'All together', tone: 'plain' }, { label: 'With SRE', value: String(counts.waiting), note: 'We look for an agent', tone: counts.waiting > 0 ? 'warn' : 'plain' },
                { label: 'With an agent', value: String(counts.working), note: 'Someone helps them now', tone: 'good' }, { label: 'Done', value: String(counts.won), note: 'Thank you', tone: 'good' },
            ]} />
            <div className="grid gap-4 xl:gap-5">
                {mine.length > 0 && <Card title="People for you" note={String(mine.length)}><ul>{mine.map((one) => <li key={one.id} className="flex flex-wrap items-center gap-3 border-t border-line py-3.5 first:border-0 first:pt-0"><div className="min-w-0 flex-1 basis-56"><p className="font-semibold">{one.name} <Badge tone="info">{one.kind}</Badge></p><p className="text-ink-soft">{[one.place, formatDateTime(one.at)].filter(Boolean).join(', ')}</p>{one.rate && <p className="text-sm text-ink-soft">You agreed to {one.rate} of the sold price</p>}{one.step === 'offered' && <p className="mt-1">SRE thought of you. Say yes, and you see the whole name and how to reach them.</p>}</div>
                    <div className="flex flex-wrap gap-2.5">{one.step === 'offered' ? <><Button onClick={() => (least !== null && one.toSre ? setTaking(one) : router.put(`/refer/${one.id}/answer`, { yes: true }))}>Yes, I take it</Button><Button look="line" onClick={() => router.put(`/refer/${one.id}/answer`, { yes: false }, { preserveScroll: true })}>Not now</Button></> : <>{one.lead && <ButtonLink look="line" href={`/leads/${one.lead}`}>Open the lead</ButtonLink>}{one.mayList && <><Button onClick={() => router.post(`/refer/${one.id}/listing`)}>Make the listing</Button><Button look="line" onClick={() => setListing(one)}>It is listed already</Button></>}{one.step === 'listed' && <Badge tone="good">{steps.listed}</Badge>}</>}</div></li>)}</ul></Card>}
                <Card title="People you sent" note={sent.length > 0 ? String(sent.length) : undefined}>{sent.length === 0 ? <Empty title="Nobody yet" icon={UserPlus}>Choose above what they want. It takes a minute, and you see here what happens.</Empty> : <ul>{sent.map((one) => <li key={one.id} className="grid gap-x-6 gap-y-3 border-t border-line py-4 first:border-0 first:pt-0 lg:grid-cols-[1fr_1.3fr] lg:items-center"><div className="min-w-0"><p className="font-semibold">{one.name} <Badge tone="info">{one.kind}</Badge></p><p className="text-ink-soft">{[one.place, one.agent && `with ${one.agent}`].filter(Boolean).join(', ')}</p><p className="text-sm text-ink-soft">Sent {formatDateTime(one.at)}</p>{one.why && <p className="mt-1">{one.why}</p>}</div><Track step={one.step} steps={steps} /></li>)}</ul>}</Card>
                {bonuses.length > 0 && <Card title="Your seller bonuses" note={formatMoney(bonuses.reduce((sum, one) => sum + one.cents, 0))}><p className="mb-1 text-ink-soft">This is a test. No real money is paid.</p><ul>{bonuses.map((one) => <li key={one.id} className="flex items-center justify-between gap-3 border-t border-line py-3 first:border-0"><span><strong className="font-semibold">{one.level === 1 ? `You sent the seller${one.suburb ? ` in ${one.suburb}` : ''}` : 'Somebody in your network sent a seller'}</strong><span className="block text-sm text-ink-soft">Level {one.level}, {one.share}{one.readyAt && `. Ready ${formatDateTime(one.readyAt)}`}</span></span><strong className="tabular-nums">{formatMoney(one.cents)}</strong></li>)}</ul></Card>}
            </div>
            <Dialog title="The fee when it is sold" open={taking !== null} onClose={() => setTaking(null)}>{taking && least !== null && <Take key={taking.id} one={taking} least={least} />}</Dialog>
            <Dialog title={kind ? `Refer a ${kind.label.toLowerCase()}` : ''} open={kind !== undefined} onClose={() => setOpen(null)}>{kind && <Send key={kind.key} kind={kind} toSre={toSre} done={() => setOpen(null)} />}</Dialog>
            <Dialog title="Which home is it?" open={listing !== null} onClose={() => setListing(null)}>{listing && <Listed key={listing.id} one={listing} homes={homes} done={() => setListing(null)} />}</Dialog>
        </>
    );
}

function Send({ kind, toSre, done }: { kind: Kind; toSre: string; done: () => void }) {
    const form = useForm({ kind: kind.key, name: '', phone: '', email: '', street: '', suburb: '', state: 'VIC', postcode: '', words: '', agent: null as number | null, agree: false, agreement: kind.toSre ? toSre : '' });
    const [find, setFind] = useState('');
    const [agent, setAgent] = useState<Agent | null>(null);
    const text = (key: 'name' | 'phone' | 'email' | 'street' | 'suburb' | 'postcode') => ({ value: form.data[key], error: form.errors[key], onChange: (event: { target: { value: string } }) => form.setData(key, event.target.value) });
    const choose = (one: Agent | null) => { setAgent(one); setFind(''); form.setData((now) => ({ ...now, agent: one?.id ?? null, agreement: one?.agreement ?? '', agree: false })); };
    return (
        <form noValidate className="space-y-4" onSubmit={(event) => { event.preventDefault(); form.post('/refer', { preserveScroll: true, onSuccess: done }); }}>
            {!kind.toSre && (agent ? <div className="flex items-center justify-between gap-3 rounded-control border border-action bg-action-soft px-4 py-2.5"><p><span className="block text-sm text-ink-soft">Goes to</span><strong>{agent.name}</strong>{agent.agency && `, ${agent.agency}`}</p><button type="button" aria-label="Choose another agent" onClick={() => choose(null)} className="grid size-11 place-items-center"><X size={18} aria-hidden /></button></div>
                : <div><PlaceBox<Agent> label="Which agent?" placeholder="Name of an agent or agency" none="Nobody found. Try part of the name." value={find} onChange={setFind} address="/refer/agents" words={(one) => (one.agency ? `${one.name}, ${one.agency}` : one.name)} onPick={choose} />{form.errors.agent && <p role="alert" className="mt-1.5 text-sm font-medium text-bad">{form.errors.agent}</p>}</div>)}
            <TextField label="Their name" required maxLength={80} {...text('name')} />
            <div className="grid gap-4 sm:grid-cols-2"><TextField label="Phone" type="tel" {...text('phone')} /><TextField label="Email" type="email" {...text('email')} /></div>
            {kind.key === 'seller' && <TextField label="Number and street of the home" maxLength={120} {...text('street')} />}
            <div className="grid grid-cols-2 gap-4 sm:grid-cols-[1fr_7rem_7rem]"><div className="max-sm:col-span-2"><TextField label={kind.key === 'seller' ? 'Suburb' : 'Suburb they like'} required={kind.toSre} maxLength={100} {...text('suburb')} /></div><SelectField label="State" options={['VIC', 'NSW', 'QLD', 'WA', 'SA', 'TAS', 'ACT', 'NT'].map((one) => ({ value: one, label: one }))} value={form.data.state} onChange={(event) => form.setData('state', event.target.value)} /><TextField label="Postcode" inputMode="numeric" maxLength={4} {...text('postcode')} /></div>
            <TextArea label="What should we know?" help="Such as when to call, or what they look for." rows={3} maxLength={600} value={form.data.words} onChange={(event) => form.setData('words', event.target.value)} error={form.errors.words} />
            {form.data.agreement !== '' && <div><label className="flex cursor-pointer items-start gap-3"><input type="checkbox" checked={form.data.agree} onChange={(event) => form.setData('agree', event.target.checked)} aria-invalid={!!form.errors.agree} className="mt-0.5 size-6 shrink-0 accent-action" /><span>{form.data.agreement}</span></label>{(form.errors.agree ?? form.errors.agreement) && <p role="alert" className="mt-1.5 text-sm font-medium text-bad">{form.errors.agree ?? form.errors.agreement}</p>}</div>}
            <Button type="submit" className="min-h-13 w-full" busy={form.processing} busyText="Sending">Send</Button>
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
            <Button type="submit" className="w-full" busy={form.processing}>Yes, I take it</Button>
        </form>
    );
}

function Listed({ one, homes, done }: { one: Mine; homes: Record<string, string>; done: () => void }) {
    const form = useForm({ home: '' });
    const all = Object.entries(homes);
    if (all.length === 0) return <div className="space-y-4"><p>You have no home for sale yet. Make the listing first, then come back and choose it here.</p><Link href="/listings/new" className="flex min-h-12 items-center justify-center rounded-control bg-action font-semibold text-white">Make the listing</Link></div>;
    return <form className="space-y-4" onSubmit={(event) => { event.preventDefault(); form.put(`/refer/${one.id}/home`, { onSuccess: done }); }}><p>Choose the home of {one.name}. Then the person who sent them can follow it.</p><SelectField label="Home" options={[{ value: '', label: 'Choose one' }, ...all.map(([value, label]) => ({ value, label }))]} value={form.data.home} onChange={(event) => form.setData('home', event.target.value)} error={form.errors.home} /><Button type="submit" busy={form.processing} className="w-full">Save</Button></form>;
}

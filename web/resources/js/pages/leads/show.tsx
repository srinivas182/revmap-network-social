import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { ArrowLeft, Bell, House, ListUl, Mail, MessageCircle, Phone, PhoneCall, Sparkles, StickyNote, UserPlus } from '@/ui/icons';
import { useState, type ReactNode } from 'react';
import { formatDate, formatDateTime, formatNumber } from '@/lib/format';
import { postJson } from '@/lib/post-json';
import type { AiOffer } from '@/ui/ai-tools';
import { Button, ButtonLink } from '@/ui/button';
import { Badge, Card, Notice } from '@/ui/card';
import { Dialog } from '@/ui/dialog';
import { TextField } from '@/ui/field';
import { TextArea } from '@/ui/text-area';
import { Ago, DayDialog, dollars, BackDialog, EndDialog, Heat, needsDay, TypePicker, type LeadCard, type Stage } from './parts';

type Event = { id: number; kind: string; words: string | null; at: string; who: string | null };
type Full = LeadCard & { email: string | null; message: string | null; wants: string[]; reasons: string[]; agreed: string; remindOf: string | null; agentId: number | null; lostWhy: string | null; link: string | null; cleared: boolean; list: 'ask' | 'own'; mayList: number | null; home: number | null };
type House = { address: string; href: string; photo: string | null; price: string; status: string; category: string; beds: number | null; baths: number | null; cars: number | null; land: number | null; since: string };
type Person = { photo: string | null; role: string; since: string; others: { id: number; about: string; link: string; at: string }[] };
type Props = { broughtBy: string | null; house: House | null; person: Person | null; lead: Full; stages: Stage[]; team: Record<string, string>; ai: AiOffer; canEmail: boolean; talk: number | null; events: Event[] };
const said: Record<string, string> = { came: 'Asked', papers: 'Asked for the documents', added: 'Written down', turned: 'Became a lead:', again: 'Asked again', note: 'Note', call: 'Call', chat: 'Answered in messages', email: 'Email sent', moved: 'Moved to', given: 'Given to', reminder: 'Reminder set', booked: 'Booked a visit', offer: 'Made an offer', visited: 'Came to see it', feedback: 'Told us after the visit', cancelled: 'Cancelled the visit' };

export default function LeadPage({ broughtBy, house, person, lead, stages, team, ai, canEmail, talk, events }: Props) {
    const { props } = usePage<{ menu: { href: string }[] }>();
    const [open, setOpen] = useState<'email' | 'call' | 'note' | 'remind' | 'lead' | null>(null);
    const [type, setType] = useState('');
    const isOwn = lead.list === 'own';
    const [ending, setEnding] = useState<Stage | null>(null);
    const [back, setBack] = useState<Stage | null>(null);
    const now = stages.find((one) => one.id === lead.stage);
    const [coming, setComing] = useState<Stage | null>(null);
    const [left, setLeft] = useState(ai.left);
    const [sum, setSum] = useState<string | null>(null);
    const [busy, setBusy] = useState(false);
    const close = () => setOpen(null);
    const first = lead.name.split(' ')[0];
    const move = (stage: Stage) => { if (stage.kind !== 'open') setEnding(stage); else if (now && now.kind !== 'open') setBack(stage); else if (needsDay(stage)) setComing(stage); else router.put(`/leads/${lead.id}/stage`, { stage: stage.id }, { preserveScroll: true }); };
    const sumUp = async () => { setBusy(true); const answer = await postJson<{ text: string | null; left: number | null; problem: string | null }>(`/leads/${lead.id}/ai`, { how: 'summary' }); setBusy(false); if (answer?.left != null) setLeft(answer.left); setSum(answer?.text ?? answer?.problem ?? 'That did not work. Please try again.'); };
    return (
        <>
            <Head title={lead.name} />
            <Link href={isOwn ? '/leads' : '/enquiries'} className="mb-2 inline-flex min-h-11 items-center gap-2 font-medium text-action-dark hover:underline"><ArrowLeft size={18} aria-hidden />{isOwn ? 'Leads' : 'Enquiries'}</Link>
            <div className="mb-4 flex flex-wrap items-center gap-x-3 gap-y-1"><h1 className="text-2xl font-bold wrap-anywhere sm:text-3xl">{lead.name}</h1><Heat lead={lead} />{lead.waiting && <Badge tone={lead.late ? 'bad' : 'info'}>Waits <Ago at={lead.at} /></Badge>}{lead.value !== null && <Badge tone="good">{dollars(lead.value)}</Badge>}</div>
            <ol aria-label="Stage" className="mb-5 flex gap-2 overflow-x-auto pb-1 [scrollbar-width:none]">{stages.map((stage) => { const here = stage.id === lead.stage; return <li key={stage.id} className="min-w-28 flex-1"><button type="button" aria-current={here ? 'step' : undefined} onClick={() => !here && move(stage)} className={`min-h-11 w-full rounded-control px-3 font-medium whitespace-nowrap ${here ? (stage.kind === 'won' ? 'bg-good text-white' : stage.kind === 'lost' ? 'bg-ink-soft text-white' : 'bg-action text-white') : 'border border-line-strong bg-surface hover:bg-canvas'}`}>{stage.name}</button></li>; })}</ol>
            <div className="grid gap-4 lg:grid-cols-[1.5fr_1fr] lg:items-start lg:gap-5">
                <div className="grid min-w-0 gap-4 lg:gap-5">
                    <Card>
                        <p className="text-ink-soft">{lead.link ? <Link href={lead.link} className="inline-flex min-h-11 items-center font-semibold text-action-dark hover:underline">{lead.about}</Link> : lead.about}</p>
                        {lead.wants.length > 0 && <ul aria-label="Wants" className="mt-1 flex flex-wrap gap-2">{lead.wants.map((one) => <li key={one}><Badge tone="info">{one}</Badge></li>)}</ul>}
                        {lead.message && <blockquote className="mt-3 border-l-4 border-line-strong pl-4 text-lg whitespace-pre-line wrap-anywhere">{lead.message}</blockquote>}
                        {lead.cleared ? <p className="mt-4 text-ink-soft">This lead is old, so the personal details are removed.</p> : <div className="mt-5 grid gap-2.5 sm:grid-cols-2">
                            {lead.phone && <a href={`tel:${lead.phone.replace(/[^\d+]/g, '')}`} onClick={() => setTimeout(() => setOpen('call'), 800)} className="flex min-h-13 items-center justify-center gap-2 rounded-control bg-action px-5 font-semibold text-white hover:bg-action-dark"><Phone size={19} aria-hidden />Call {lead.phone}</a>}
                            {talk ? <ButtonLink href={`/messages/${talk}`} look={lead.phone ? 'line' : 'action'} className="min-h-13"><MessageCircle size={19} aria-hidden />Open the messages</ButtonLink> : lead.email && canEmail && <Button look={lead.phone ? 'line' : 'action'} className="min-h-13" onClick={() => setOpen('email')}><Mail size={19} aria-hidden />Write to {first}</Button>}
                        </div>}
                        <div className="mt-2.5 grid grid-cols-3 gap-2.5"><Button look="line" className="px-2" onClick={() => setOpen('note')}><StickyNote size={18} aria-hidden />Note</Button><Button look="line" className="px-2" onClick={() => setOpen('call')}><PhoneCall size={18} aria-hidden />I called</Button><Button look="line" className="px-2" onClick={() => setOpen('remind')}><Bell size={18} aria-hidden />Remind</Button></div>
                        {!isOwn && stages.find((one) => one.id === lead.stage)?.kind === 'open' && <Button look="line" className="mt-2.5 w-full" onClick={() => setOpen('lead')}><UserPlus size={18} aria-hidden />Make a lead of it</Button>}
                        {lead.mayList !== null && <Button className="mt-2.5 w-full" onClick={() => router.post(`/refer/${lead.mayList}/listing`)}><House size={18} aria-hidden />Make the listing</Button>}
                        {props.menu.some((one) => one.href === '/tasks') && <ButtonLink look="line" className="mt-2.5 w-full" href={`/tasks?new=1&title=${encodeURIComponent(`Talk to ${lead.name}`)}&about=${encodeURIComponent(`${lead.name}, ${lead.about}`.slice(0, 200))}&link=/leads/${lead.id}`}><ListUl size={18} aria-hidden />Make a task of it</ButtonLink>}
                        {lead.remindAt && <p className="mt-3 font-medium text-warn">Reminder: {formatDateTime(lead.remindAt)}{lead.remindOf && `, ${lead.remindOf}`}</p>}
                    </Card>
                    <Card title="What happened">
                        {ai.on && events.length > 2 && <div className="mb-4">{sum ? <Notice><span className="whitespace-pre-line">{sum}</span></Notice> : <Button look="line" className="px-4" busy={busy} busyText="Reading" disabled={left < (ai.costs['lead-summary'] ?? 0)} onClick={sumUp}><Sparkles size={18} aria-hidden />Sum it up ({ai.costs['lead-summary'] ?? 0} credit)</Button>}</div>}
                        <ol>{events.map((one) => <li key={one.id} className="border-t border-line py-3 first:border-0 first:pt-0 last:pb-0"><p className="font-medium">{said[one.kind] ?? one.kind}{['moved', 'given', 'turned'].includes(one.kind) && one.words && ` ${one.words}`}</p>{one.words && !['moved', 'given', 'turned'].includes(one.kind) && <p className="mt-0.5 whitespace-pre-line wrap-anywhere">{one.words}</p>}<p className="text-sm text-ink-soft">{one.who ?? lead.name}, {formatDateTime(one.at)}</p></li>)}</ol>
                    </Card>
                </div>
                <div className="grid min-w-0 gap-4 lg:gap-5">
                    {house && <HouseCard house={house} />}
                    {broughtBy && <Card title="Came through a shared link"><p>A member of SRE shared this home with them: <strong className="font-semibold">member {broughtBy}</strong>.</p><p className="mt-1 text-sm text-ink-soft">You see the member code, not the name. SRE knows who it is, and the code stays the same for all your homes.</p></Card>}
                    {!lead.cleared && <WhoCard lead={lead} person={person} />}
                    <Card title="Why this one" note={`${lead.score} of 100`}>
                        <div role="meter" aria-label="Lead score" aria-valuemin={0} aria-valuemax={100} aria-valuenow={lead.score} className="h-2.5 overflow-hidden rounded-pill bg-canvas"><div className={`h-full rounded-pill ${lead.heat === 'hot' ? 'bg-bad' : lead.heat === 'warm' ? 'bg-commercial' : 'bg-action'}`} style={{ width: `${lead.score}%` }} /></div>
                        {lead.reasons.length > 0 ? <ul className="mt-3 list-disc space-y-1 pl-5">{lead.reasons.map((one) => <li key={one}>{one}</li>)}</ul> : <p className="mt-3 text-ink-soft">We know little yet. A call tells you more.</p>}
                        <p className="mt-3 text-sm text-ink-soft">Counts only what they did here, never who they are.</p>
                    </Card>
                    {Object.keys(team).length > 0 && <Card title="Who looks after it"><select aria-label="Who looks after it" value={lead.agentId ?? ''} onChange={(event) => router.put(`/leads/${lead.id}/agent`, { agent: event.target.value }, { preserveScroll: true })} className="min-h-12 w-full rounded-control border border-line-strong bg-surface px-3.5">{lead.agentId === null && <option value="">Nobody yet</option>}{Object.entries(team).map(([id, name]) => <option key={id} value={id}>{name}</option>)}</select></Card>}
                    <Card title="What they agreed to"><p className="text-ink-soft">{lead.agreed}</p><p className="mt-1 text-sm text-ink-soft">{formatDateTime(lead.at)}</p></Card>
                </div>
            </div>
            <Dialog title={`Write to ${first}`} open={open === 'email'} onClose={close}><Write lead={lead} ai={ai} left={left} setLeft={setLeft} done={close} /></Dialog>
            <Dialog title={`Your call with ${first}`} open={open === 'call'} onClose={close}><Note id={lead.id} kind="call" label="How did it go?" done={close} /></Dialog>
            <Dialog title="Make a lead of it" open={open === 'lead'} onClose={close}><div className="space-y-4"><TypePicker value={type} onChange={setType} /><p className="text-ink-soft">It moves from Enquiries to Leads, with the messages and everything that happened.</p><Button className="w-full" disabled={type === ''} onClick={() => router.post(`/enquiries/${lead.id}/lead`, { type }, { onSuccess: close })}>Move it to Leads</Button></div></Dialog>
            <Dialog title="Add a note" open={open === 'note'} onClose={close}><Note id={lead.id} kind="note" label="Note" done={close} /></Dialog>
            <Dialog title="Remind me" open={open === 'remind'} onClose={close}><Remind lead={lead} done={close} /></Dialog>
            <EndDialog lead={lead} stage={ending} close={() => setEnding(null)} />
            <BackDialog lead={lead} from={now ?? null} to={back} close={() => setBack(null)} />
            <DayDialog lead={lead} stage={coming} close={() => setComing(null)} />
        </>
    );
}

/** The home they asked about, so nobody has to look it up during a call. */
function HouseCard({ house }: { house: House }) {
    const facts = [house.category, house.beds !== null && `${house.beds} bed`, house.baths !== null && `${house.baths} bath`, house.cars !== null && `${house.cars} car`, house.land !== null && `${formatNumber(house.land)} m²`].filter(Boolean);
    return <Card title="The home"><Link href={house.href} className="flex items-center gap-4 hover:text-action-dark">{house.photo ? <img src={house.photo} alt="" className="h-20 w-28 shrink-0 rounded-control object-cover" /> : <span aria-hidden className="grid h-20 w-28 shrink-0 place-items-center rounded-control bg-canvas text-ink-soft"><House size={26} /></span>}<span className="min-w-0"><strong className="block wrap-anywhere">{house.address}</strong><span className="block font-semibold">{house.price}</span><Badge tone="info">{house.status}</Badge></span></Link><p className="mt-3 text-ink-soft">{facts.join(', ')}</p></Card>;
}

/** Who asked, how to reach them, and what else they asked here. */
function WhoCard({ lead, person }: { lead: Full; person: Person | null }) {
    const rows: [string, ReactNode][] = [...(lead.phone ? [['Phone', <a key="p" href={`tel:${lead.phone.replace(/[^\d+]/g, '')}`} className="font-medium text-action-dark hover:underline">{lead.phone}</a>] as [string, ReactNode]] : []), ...(lead.email ? [['Email', <a key="e" href={`mailto:${lead.email}`} className="font-medium wrap-anywhere text-action-dark hover:underline">{lead.email}</a>] as [string, ReactNode]] : []), ...(person ? [['On SRE since', formatDate(person.since)] as [string, ReactNode]] : [])];
    return (
        <Card title="The person">
            <div className="flex items-center gap-3">{person?.photo ? <img src={person.photo} alt="" className="size-12 rounded-pill object-cover" /> : <span aria-hidden className="grid size-12 shrink-0 place-items-center rounded-pill bg-action-soft font-bold text-action-dark">{lead.name.split(' ').slice(0, 2).map((part) => part[0]).join('').toUpperCase()}</span>}<div className="min-w-0"><strong className="block wrap-anywhere">{lead.name}</strong><span className="text-ink-soft">{person ? person.role : 'Not a member of SRE'}</span></div></div>
            <dl className="mt-3">{rows.map(([label, value]) => <div key={label} className="flex min-h-11 items-center justify-between gap-4 border-t border-line py-1.5"><dt className="text-ink-soft">{label}</dt><dd className="min-w-0 text-right">{value}</dd></div>)}</dl>
            {person && person.others.length > 0 && <div className="border-t border-line pt-3"><p className="mb-1 font-semibold">Also here</p><ul>{person.others.map((one) => <li key={one.id}><Link href={one.link} className="flex min-h-11 items-center justify-between gap-3 text-action-dark hover:underline"><span className="truncate">{one.about}</span><span className="shrink-0 text-sm text-ink-soft">{formatDate(one.at)}</span></Link></li>)}</ul></div>}
        </Card>
    );
}

function Write({ lead, ai, left, setLeft, done }: { lead: Full; ai: AiOffer; left: number; setLeft: (left: number) => void; done: () => void }) {
    const form = useForm({ subject: `About ${lead.about}`.slice(0, 120), words: '' });
    const [busy, setBusy] = useState(false);
    const [note, setNote] = useState<string | null>(null);
    const cost = ai.costs['lead-reply'] ?? 0;
    const draft = async () => {
        setBusy(true);
        const answer = await postJson<{ text: string | null; left: number | null; problem: string | null }>(`/leads/${lead.id}/ai`, { how: 'reply' });
        setBusy(false);
        if (answer?.left != null) setLeft(answer.left);
        if (answer?.text) form.setData('words', answer.text);
        setNote(answer?.text ? 'Written by AI. Read it and change anything that is not right.' : (answer?.problem ?? 'That did not work. Please try again.'));
    };
    return (
        <form className="space-y-4" onSubmit={(event) => { event.preventDefault(); form.post(`/leads/${lead.id}/email`, { preserveScroll: true, onSuccess: done }); }}>
            {ai.on && <div><Button look="line" className="w-full border-action text-action-dark" busy={busy} busyText="Writing" disabled={left < cost} onClick={draft}><Sparkles size={18} aria-hidden />Draft it for me</Button><p className="mt-1.5 text-sm text-ink-soft">Uses {cost} {cost === 1 ? 'credit' : 'credits'}. {left} left.</p></div>}
            <TextField label="Subject" required maxLength={120} value={form.data.subject} onChange={(event) => form.setData('subject', event.target.value)} error={form.errors.subject} />
            <TextArea label="Message" required rows={7} maxLength={4000} help="We add a greeting and your name. The answer comes to your own email." value={form.data.words} onChange={(event) => form.setData('words', event.target.value)} error={form.errors.words} />
            {note && <Notice>{note}</Notice>}
            <Button type="submit" className="w-full" busy={form.processing} busyText="Sending">Send</Button>
        </form>
    );
}

function Note({ id, kind, label, done }: { id: number; kind: 'note' | 'call'; label: string; done: () => void }) {
    const form = useForm({ kind, words: '' });
    const send = (words?: string) => { if (words !== undefined) form.transform((now) => ({ ...now, words })); form.post(`/leads/${id}/note`, { preserveScroll: true, onSuccess: done }); };
    return <form className="space-y-4" onSubmit={(event) => { event.preventDefault(); send(); }}>{kind === 'call' && <div className="grid grid-cols-2 gap-2.5">{['No answer', 'Left a message'].map((one) => <Button key={one} look="line" onClick={() => send(one)}>{one}</Button>)}</div>}<TextArea label={label} rows={4} maxLength={2000} value={form.data.words} onChange={(event) => form.setData('words', event.target.value)} error={form.errors.words} /><Button type="submit" busy={form.processing} className="w-full">Save</Button></form>;
}

function Remind({ lead, done }: { lead: Full; done: () => void }) {
    const form = useForm({ at: '', of: lead.remindOf ?? '' });
    return <form className="space-y-4" onSubmit={(event) => { event.preventDefault(); form.put(`/leads/${lead.id}/reminder`, { preserveScroll: true, onSuccess: done }); }}><TextField future label="When" type="datetime-local" help="Melbourne time" required value={form.data.at} onChange={(event) => form.setData('at', event.target.value)} error={form.errors.at} /><TextField label="What about" placeholder="Such as: ask about the contract" maxLength={120} value={form.data.of} onChange={(event) => form.setData('of', event.target.value)} error={form.errors.of} /><Button type="submit" busy={form.processing} className="w-full">Set the reminder</Button>{lead.remindAt && <Button look="line" className="w-full" onClick={() => router.put(`/leads/${lead.id}/reminder`, { at: null }, { preserveScroll: true, onSuccess: done })}>Turn it off</Button>}</form>;
}

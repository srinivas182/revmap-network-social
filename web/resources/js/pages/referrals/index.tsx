import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';
import { formatDateTime, formatDay, formatMoney, formatNumber } from '@/lib/format';
import { Button, ButtonLink } from '@/ui/button';
import { Badge, Card, Empty, PageTitle } from '@/ui/card';
import { DataTable } from '@/ui/data-table';
import { Dialog } from '@/ui/dialog';
import { SelectField, TextField } from '@/ui/field';
import { Download, Plus, UserPlus } from '@/ui/icons';
import { KpiGrid } from '@/ui/kpi';
import { Code, Listed, Take, TakeTenant } from './actions';
import { Send } from './form';
import { Lines } from './lines';
import { Track, type Steps } from './track';
import type { Choices, Draft, Kind, Mine, Sent, State } from './types';

type Part = { id: number; level: number; share: string; cents: number; suburb: string | null; tenant: boolean; readyAt: string | null; paidAt: string | null };
type Props = { kind: string | null; isAgent: boolean; days: number; costs: { rate: string | null; fee: number | null } | null; mayAdd: boolean; kinds: Kind[]; steps: Steps; toSre: string; asksCode: boolean; choices: Choices; homes: Record<string, string>; sent: Sent[]; mine: Mine[]; drafts: Draft[]; bonuses: Part[] };
const states: Record<State, [string, 'plain' | 'good' | 'warn' | 'bad']> = { pending: ['Pending', 'warn'], accepted: ['Accepted', 'good'], rejected: ['Rejected', 'bad'], expired: ['Expired', 'bad'], closed: ['Closed', 'plain'] };

/** How far an accepted lead is, so nobody has to open it. */
const far = (one: Sent | Mine) => (one.step === 'listed' ? 'Home is listed' : one.step !== 'won' ? null : one.type === 'tenant' ? 'Moved in' : one.type === 'buyer' ? 'Bought a home' : 'Home is sold');

/** The leads of one kind, as a list: what came to an agent, and what this member sent. */
export default function Leads(props: Props) {
    const { kind, isAgent, days, costs, mayAdd, kinds, steps, toSre, asksCode, choices, homes, sent, mine, drafts, bonuses } = props;
    const [isMine, setIsMine] = useState(isAgent);
    const [state, setState] = useState<State | 'all'>('all');
    const [find, setFind] = useState('');
    const [adding, setAdding] = useState<string | null>(null);
    const [draft, setDraft] = useState<Draft | null>(null);
    const [typing, setTyping] = useState<number | null>(null);
    /** After sending, the box for the code opens by itself. */
    const [asked, setAsked] = useState<string | null>(null);
    const [openId, setOpenId] = useState<number | null>(null);
    const [taking, setTaking] = useState<Mine | null>(null);
    const [listing, setListing] = useState<Mine | null>(null);
    const waits = drafts.find((one) => one.step === 'code' && (one.id === typing || (typing === null && asked !== null && one.name === asked)));
    const form = kinds.find((one) => one.key === adding);
    const all: (Sent | Mine)[] = isMine ? mine : sent;
    const words = find.trim().toLowerCase();
    const inFind = all.filter((one) => words === '' || `${one.code} ${one.name} ${one.place} ${one.home ?? ''} ${one.phone ?? ''} ${one.email ?? ''}`.toLowerCase().includes(words));
    const count = (of: State) => inFind.filter((one) => one.state === of).length;
    const rows = inFind.filter((one) => state === 'all' || one.state === state);
    const open = all.find((one) => one.id === openId) ?? null;
    const chosen = kinds.find((one) => one.key === kind);
    const title = chosen ? `${chosen.label} leads` : isAgent ? 'Leads' : 'Refer someone';
    const accept = (one: Mine) => { setOpenId(null); if ((one.toSre && costs?.rate) || (one.type === 'tenant' && costs?.fee)) setTaking(one); else router.put(`/refer/${one.id}/answer`, { yes: true }, { preserveScroll: true }); };
    const finish = (id: number, done: boolean) => router.put(`/refer/${id}/done`, { done }, { preserveScroll: true, onSuccess: () => setOpenId(null) });
    const refuse = (one: Mine) => router.put(`/refer/${one.id}/answer`, { yes: false }, { preserveScroll: true, onSuccess: () => setOpenId(null) });
    const start = (key: string) => { setDraft(null); setAdding(key); };
    const goOn = (id: number) => { const one = drafts.find((each) => each.id === id); if (one) { setOpenId(null); setDraft(one); setAdding(one.kind); } };
    const asMine = (one: Sent | Mine) => one as Mine;
    const asSent = (one: Sent | Mine) => one as Sent;
    const file = `/refer/table?${new URLSearchParams({ ...(kind && { kind }), side: isMine ? 'mine' : 'sent' }).toString()}`;
    return (
        <>
            <Head title={title} />
            <PageTitle title={title} actions={mayAdd && chosen ? <Button onClick={() => start(chosen.key)}><Plus size={18} aria-hidden />New lead</Button> : undefined}>{chosen ? chosen.help : 'Somebody you know wants to buy, rent, sell or invest? Send them to people who help, and follow each step here.'}</PageTitle>
            <nav aria-label="Kind of lead" className="-mx-4 mb-4 flex gap-2 overflow-x-auto px-4 [scrollbar-width:none] lg:mx-0 lg:px-0">{[{ key: null, label: 'All' }, ...kinds].map((one) => <Link key={one.label} href={one.key ? `/refer?kind=${one.key}` : '/refer'} aria-current={one.key === kind ? 'page' : undefined} className={`flex min-h-11 shrink-0 items-center rounded-pill border px-5 font-semibold ${one.key === kind ? 'border-action bg-action text-white' : 'border-line bg-surface hover:border-action'}`}>{one.label}</Link>)}</nav>
            {mayAdd && !chosen && <div className="mb-4 grid grid-cols-2 gap-2.5 lg:grid-cols-4">{kinds.map((one) => <Button key={one.key} look="line" className="min-h-13" onClick={() => start(one.key)}><Plus size={18} aria-hidden />New {one.label.toLowerCase()}</Button>)}</div>}
            {isAgent && <div role="group" aria-label="Whose leads" className="mb-4 grid grid-cols-2 gap-1 rounded-control bg-surface p-1 sm:w-96">{([[true, 'Came to you', mine.length], [false, 'You sent', sent.length]] as const).map(([value, label, total]) => <button key={label} type="button" aria-pressed={isMine === value} onClick={() => { setIsMine(value); setState('all'); }} className={`min-h-11 rounded-control font-semibold ${isMine === value ? 'bg-action-soft text-action-dark' : 'text-ink-soft'}`}>{label} ({total})</button>)}</div>}
            <KpiGrid items={[
                { label: 'Total leads', value: formatNumber(inFind.length), note: 'All together', tone: 'plain' }, { label: 'Accepted', value: formatNumber(count('accepted')), note: 'An agent helps them', tone: 'good' },
                { label: 'Pending', value: formatNumber(count('pending')), note: isMine ? 'Wait for your answer' : 'Wait for an answer', tone: count('pending') > 0 ? 'warn' : 'plain' }, { label: 'Rejected', value: formatNumber(count('rejected') + count('expired')), note: 'With the expired ones', tone: 'plain' },
            ]} />
            <Card>
                <div className="mb-4 grid gap-2.5 sm:grid-cols-[1fr_13rem_auto] sm:items-end"><TextField label="Search" type="search" placeholder="Name, deal code, suburb or phone" value={find} onChange={(event) => setFind(event.target.value)} /><SelectField label="Status" value={state} onChange={(event) => setState(event.target.value as State | 'all')} options={[{ value: 'all', label: `All (${inFind.length})` }, ...(Object.keys(states) as State[]).map((one) => ({ value: one, label: `${states[one][0]} (${count(one)})` }))]} />{all.length > 0 && <a href={file} className="flex min-h-12 items-center justify-center gap-2 rounded-control border border-line-strong px-4 font-semibold hover:border-action"><Download size={18} aria-hidden />Excel</a>}</div>
                <DataTable caption={title} rows={rows} rowKey={(one) => one.id} empty={<Empty title={all.length === 0 ? 'No lead yet' : 'Nobody here'} icon={UserPlus}>{all.length > 0 ? 'Try another status or another word.' : isMine ? 'When somebody sends you a lead, it comes here.' : 'Press New lead. It takes a minute, and you see here what happens.'}</Empty>} columns={[
                    { key: 'code', label: 'Deal code', cell: (one) => <button type="button" onClick={() => setOpenId(one.id)} className="min-h-11 text-left font-semibold whitespace-nowrap text-action-dark hover:underline">{one.code}</button> },
                    { key: 'at', label: 'Date', cell: (one) => <span className="whitespace-nowrap">{formatDay(one.at)}</span> },
                    { key: 'name', label: 'Person', cell: (one) => <span>{one.name}{!chosen && <span className="block text-sm text-ink-soft">{one.kind}</span>}</span> },
                    { key: 'home', label: 'Property', cell: (one) => one.home ?? one.place },
                    ...(isMine ? [{ key: 'from', label: 'From', cell: (one: Sent | Mine) => asMine(one).from }] : [{ key: 'agent', label: 'Agent', cell: (one: Sent | Mine) => (asSent(one).agent ? <span>{asSent(one).agent}{asSent(one).invited && <span className="block text-sm text-ink-soft">Invited</span>}</span> : null) }]),
                    { key: 'state', label: 'Status', cell: (one) => <span><Badge tone={states[one.state][1]}>{states[one.state][0]}</Badge>{!isMine && !asSent(one).submitted && <span className="mt-1 block text-sm text-ink-soft">Not submitted</span>}{one.state === 'accepted' && far(one) && <span className="mt-1 block text-sm font-medium text-good">{far(one)}</span>}{isMine && asMine(one).until && <span className="mt-1 block text-sm text-ink-soft">Until {formatDateTime(asMine(one).until ?? '')}</span>}</span> },
                    { key: 'do', label: '', right: true, cell: (one) => isMine && one.step === 'offered' ? <span className="flex justify-end gap-2"><Button className="px-4" onClick={() => accept(asMine(one))}>Accept</Button><Button look="line" className="px-4" onClick={() => refuse(asMine(one))}>Reject</Button></span> : !isMine && !asSent(one).submitted ? <Button look="line" className="px-4" onClick={() => (one.step === 'code' ? setTyping(one.id) : goOn(one.id))}>{one.step === 'code' ? 'Type the code' : 'Go on'}</Button> : <Button look="line" className="px-4" onClick={() => setOpenId(one.id)}>Open</Button> },
                ]} />
            </Card>
            {bonuses.length > 0 && !isMine && <div className="mt-4 xl:mt-5"><Card title="Your referral bonuses" note={formatMoney(bonuses.reduce((sum, one) => sum + one.cents, 0))}><p className="mb-1 text-ink-soft">This is a test. No real money is paid.</p><ul>{bonuses.map((one) => <li key={one.id} className="flex items-center justify-between gap-3 border-t border-line py-3 first:border-0"><span><strong className="font-semibold">{one.level === 1 ? `You sent the ${one.tenant ? 'tenant' : 'seller'}${one.suburb ? ` in ${one.suburb}` : ''}` : `Somebody in your network sent a ${one.tenant ? 'tenant' : 'seller'}`}</strong><span className="block text-sm text-ink-soft">{one.level === 1 ? 'Socialiser' : `Level ${one.level - 1}`}, {one.share}{one.readyAt && `. Ready ${formatDateTime(one.readyAt)}`}</span></span><strong className="tabular-nums">{formatMoney(one.cents)}</strong></li>)}</ul></Card></div>}

            <Dialog title={open ? `${open.kind} lead ${open.code}` : ''} open={open !== null} onClose={() => setOpenId(null)}>{open && <div className="space-y-4">
                <p className="text-lg"><strong>{open.name}</strong> <Badge tone={states[open.state][1]}>{states[open.state][0]}</Badge>{open.place && <span className="block text-ink-soft">{open.place}</span>}</p>
                {isMine && open.step === 'offered' && <p className="rounded-control bg-action-soft px-4 py-3">Accept it by {formatDateTime(asMine(open).until ?? '')}, and you see the whole name{open.toSre ? ', the number and the address' : ' and the number'}. After {days} days it goes to somebody else.</p>}
                {isMine && open.state === 'expired' && <p className="rounded-control bg-canvas px-4 py-3">The {days} days are over, so this lead went to somebody else.</p>}
                {(open.phone ?? open.email) && <p className="grid gap-1">{open.phone && <a href={`tel:${open.phone.replace(/[^\d+]/g, '')}`} className="inline-flex min-h-11 items-center font-semibold text-action-dark underline">{open.phone}</a>}{open.email && <a href={`mailto:${open.email}`} className="inline-flex min-h-11 items-center font-semibold wrap-anywhere text-action-dark underline">{open.email}</a>}</p>}
                <Lines home={open.home} lines={open.lines} proved={open.proved} />
                {open.words && <blockquote className="border-l-4 border-line-strong pl-4 whitespace-pre-line">{open.words}</blockquote>}
                {!isMine && asSent(open).submitted && <Track step={open.step} steps={steps} toSre={open.toSre} />}
                {!isMine && asSent(open).agent && <p>Agent: <strong className="font-semibold">{asSent(open).agent}</strong>{asSent(open).invited && ', invited and not on SRE yet'}</p>}
                {!isMine && ['rejected', 'expired'].includes(open.state) && <p>SRE looks for another agent. You do not have to do anything.</p>}
                {!isMine && asSent(open).why && <p>{asSent(open).why}</p>}
                {isMine && asMine(open).rate && <p className="text-ink-soft">You agreed to {asMine(open).rate} of the sold price.</p>}
                {isMine && asMine(open).fee && <p className="text-ink-soft">You agreed to pay {formatMoney((asMine(open).fee ?? 0) * 100)} when they move in.</p>}
                {isMine && open.step === 'offered' && <div className="grid grid-cols-2 gap-2.5"><Button onClick={() => accept(asMine(open))}>Accept</Button><Button look="line" onClick={() => refuse(asMine(open))}>Reject</Button></div>}
                {isMine && open.step === 'working' && open.toSre && <div className="grid gap-2.5 sm:grid-cols-2"><Button onClick={() => router.post(`/refer/${open.id}/listing`)}>Make the listing</Button><Button look="line" onClick={() => { setOpenId(null); setListing(asMine(open)); }}>It is listed already</Button></div>}
                {isMine && open.step === 'working' && !open.toSre && <Button className="w-full" onClick={() => finish(open.id, true)}>{open.type === 'tenant' ? 'They moved in' : 'They bought a home'}</Button>}
                {isMine && open.step === 'won' && !open.toSre && <Button look="line" className="w-full" onClick={() => finish(open.id, false)}>That was wrong. Open it again</Button>}
                {isMine && open.step === 'listed' && open.listing && <ButtonLink look="line" href={`/listings/${open.listing}`} className="w-full">Open the listing</ButtonLink>}
                {!isMine && !asSent(open).submitted && <div className="grid grid-cols-2 gap-2.5"><Button onClick={() => goOn(open.id)}>{open.step === 'code' ? 'Change it' : 'Go on'}</Button><Button look="line" onClick={() => router.delete(`/refer/${open.id}`, { preserveScroll: true, onSuccess: () => setOpenId(null) })}>Remove</Button></div>}
            </div>}</Dialog>
            <Dialog title={taking?.toSre === false ? 'The fee when they move in' : 'The fee when it is sold'} open={taking !== null} onClose={() => setTaking(null)}>{taking && !taking.toSre && costs?.fee && <TakeTenant key={taking.id} one={taking} least={costs.fee} done={() => setTaking(null)} />}{taking?.toSre && costs?.rate && <Take key={taking.id} one={taking} rate={costs.rate} done={() => setTaking(null)} />}</Dialog>
            <Dialog title={form ? `${draft ? 'Change the' : 'New'} ${form.label.toLowerCase()} lead` : ''} open={form !== undefined} onClose={() => setAdding(null)}>{form && <Send key={`${form.key}${draft?.id ?? ''}`} {...{ toSre, asksCode, choices, draft }} kind={form} done={(name) => { setAdding(null); setAsked(name); setIsMine(false); }} />}</Dialog>
            <Dialog title="Type the code" open={waits !== undefined} onClose={() => { setTyping(null); setAsked(null); }}>{waits && <Code key={waits.id} one={waits} done={() => { setTyping(null); setAsked(null); }} />}</Dialog>
            <Dialog title="Which home is it?" open={listing !== null} onClose={() => setListing(null)}>{listing && <Listed key={listing.id} one={listing} homes={homes} done={() => setListing(null)} />}</Dialog>
        </>
    );
}

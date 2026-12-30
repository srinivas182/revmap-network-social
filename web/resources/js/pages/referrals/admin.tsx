import { Head, Link, router, useForm } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';
import { formatDateTime, formatNumber } from '@/lib/format';
import { Button } from '@/ui/button';
import { Badge, Card, Empty, PageTitle } from '@/ui/card';
import { RankBars } from '@/ui/charts';
import { DataTable } from '@/ui/data-table';
import { Dialog } from '@/ui/dialog';
import { SelectField, TextField } from '@/ui/field';
import { Download, Mail, Phone, UserPlus, X } from '@/ui/icons';
import { KpiGrid } from '@/ui/kpi';
import { PageNumbers } from '@/ui/page-numbers';
import { PlaceBox } from '@/ui/place-box';
import { Lines, type Line } from './lines';
import { Track, type Steps } from './track';
import { agentWords, type Agent } from './types';

type Row = { id: number; code: string; phone: string | null; email: string | null; kind: string; toSre: boolean; name: string; place: string; step: string; from: string; fromId: number | null; agent: string | null; agency: string | null; listing: number | null; at: string };
type Whole = Row & { home: string | null; lines: Line[]; proved: boolean; wish: { id: number; name: string } | null; invited: { name: string; email: string; phone: string | null } | null; answers: { name: string; answer: string }[]; words: string | null; agreed: string; why: string | null; history: { id: number; label: string; words: string | null; who: string | null; at: string }[] };
type Asked = { from?: string; to?: string; member?: string; agent?: string; state?: string; given?: string };
type Props = { asked: Asked; days: number; refused: number; step: string | null; kind: string | null; search: string; steps: Steps; kinds: { value: string; label: string }[]; rows: Row[]; page: number; pages: number; found: number; byStep: Record<string, number>; byKind: { label: string; value: number }[]; open: Whole | null };
const tone = (step: string) => ({ new: 'bad', offered: 'warn', working: 'info', listed: 'info', won: 'good' }[step] ?? 'plain') as 'bad' | 'warn' | 'info' | 'good' | 'plain';

/** Everyone whom a member sent: SRE finds the agent for a seller and an investor, and sees the rest go by itself. */
export default function AdminReferrals({ asked, days, refused, step, kind, search, steps, kinds, rows, page, pages, found, byStep, byKind, open }: Props) {
    const [text, setText] = useState({ search, from: '', to: '', member: '', agent: '', ...asked });
    const has = Object.keys(asked).length > 0;
    const [more, setMore] = useState(has);
    const go = (change: Record<string, string | number | null>) => router.get('/admin/referrals', Object.fromEntries(Object.entries({ search, step, kind, ...asked, ...change }).filter(([, value]) => value !== null && value !== '')) as Record<string, string>, { preserveState: true, preserveScroll: true });
    const type = (key: 'search' | 'from' | 'to' | 'member' | 'agent') => ({ value: text[key], onChange: (event: { target: { value: string } }) => setText({ ...text, [key]: event.target.value }) });
    const title = kind ? `${kinds.find((one) => one.value === kind)?.label ?? ''} leads` : 'Leads';
    const file = `/admin/referrals/table?${new URLSearchParams(Object.entries({ search, step: step ?? '', kind: kind ?? '', ...asked }).filter(([, value]) => value !== '')).toString()}`;
    const total = Object.values(byStep).reduce((sum, one) => sum + one, 0);
    return (
        <>
            <Head title={title} />
            <PageTitle title={title}>People whom members sent to us. A seller and an investor wait for you. A buyer and a tenant go to the agent that the member chose, and come to you when that agent says no.</PageTitle>
            <KpiGrid items={[
                { label: 'Total leads', value: formatNumber(total), note: 'All together', tone: 'plain' }, { label: 'Accepted', value: formatNumber((byStep.working ?? 0) + (byStep.listed ?? 0) + (byStep.won ?? 0)), note: `${byStep.won ?? 0} done`, tone: 'good' },
                { label: 'Pending', value: formatNumber((byStep.new ?? 0) + (byStep.offered ?? 0)), note: `${byStep.new ?? 0} need an agent`, tone: (byStep.new ?? 0) > 0 ? 'bad' : 'good' }, { label: 'Rejected', value: formatNumber(refused), note: `Said no, or no answer in ${days} days`, tone: 'plain' },
            ]} />
            <div className="grid gap-4 *:min-w-0 xl:grid-cols-[2.4fr_1fr] xl:items-start xl:gap-5">
                <Card>
                    <form onSubmit={(event: FormEvent) => { event.preventDefault(); go({ ...text, page: null }); }} className="mb-4 grid grid-cols-2 gap-2.5 lg:grid-cols-4 lg:items-end">
                        <div className="col-span-2"><TextField label="Name, deal code, phone, email or suburb" type="search" {...type('search')} /></div>
                        <SelectField label="Type" options={[{ value: '', label: 'All four' }, ...kinds]} value={kind ?? ''} onChange={(event) => go({ ...text, kind: event.target.value, page: null })} /><SelectField label="Status" options={[{ value: '', label: 'All' }, { value: 'pending', label: 'Pending' }, { value: 'accepted', label: 'Accepted' }, { value: 'rejected', label: 'Rejected, needs an agent' }, { value: 'closed', label: 'Closed' }]} value={asked.state ?? ''} onChange={(event) => go({ ...text, state: event.target.value, page: null })} />
                        {more && <><TextField label="From" type="date" {...type('from')} /><TextField label="To" type="date" {...type('to')} /><TextField label="Member" placeholder="Name or email" {...type('member')} /><TextField label="Agent" placeholder="Name" {...type('agent')} /><SelectField label="Submitted to an agent" options={[{ value: '', label: 'All' }, { value: 'yes', label: 'Yes' }, { value: 'no', label: 'No' }]} value={asked.given ?? ''} onChange={(event) => go({ ...text, given: event.target.value, page: null })} /><SelectField label="Step" options={[{ value: '', label: 'Every step' }, ...Object.entries(steps).map(([value, label]) => ({ value, label }))]} value={step ?? ''} onChange={(event) => go({ ...text, step: event.target.value, page: null })} /></>}
                        <div className="col-span-2 flex flex-wrap gap-2.5 lg:col-span-4"><Button type="submit" className="min-h-12 flex-1 sm:flex-none sm:px-10">Search</Button><Button look="line" onClick={() => setMore(!more)} aria-expanded={more}>{more ? 'Fewer filters' : 'More filters'}</Button>{(has || search || step) && <Button look="line" onClick={() => { setText({ search: '', from: '', to: '', member: '', agent: '' }); router.get('/admin/referrals', kind ? { kind } : {}, { preserveScroll: true }); }}>Clear</Button>}<a href={file} className="flex min-h-12 items-center justify-center gap-2 rounded-control border border-line-strong px-4 font-semibold hover:border-action sm:ml-auto"><Download size={18} aria-hidden />Excel</a></div>
                    </form>
                    <p role="status" className="mb-2 text-ink-soft">{formatNumber(found)} {found === 1 ? 'person' : 'people'}</p>
                    <DataTable caption="Leads" rows={rows} rowKey={(one) => one.id} empty={<Empty title="Nobody here" icon={UserPlus}>When a member sends somebody, they come here.</Empty>} columns={[
                        { key: 'code', label: 'Deal code', cell: (one) => <span className="font-medium whitespace-nowrap">{one.code}</span> },
                        { key: 'name', label: 'Person', cell: (one) => <button type="button" onClick={() => go({ open: one.id })} className="min-h-11 text-left font-semibold text-action-dark hover:underline">{one.name}<span className="block text-sm font-normal text-ink-soft">{one.place}</span></button> },
                        { key: 'kind', label: 'Type', cell: (one) => <span className="whitespace-nowrap">{one.kind}</span> }, { key: 'step', label: 'Step', cell: (one) => <Badge tone={tone(one.step)}>{steps[one.step]}</Badge> },
                        { key: 'agent', label: 'Agent', cell: (one) => (one.agent ? <span>{one.agent}<span className="block text-sm text-ink-soft">{one.agency}</span></span> : null) }, { key: 'from', label: 'Sent by', cell: (one) => (one.fromId ? <Link href={`/admin/people/${one.fromId}`} className="text-action-dark hover:underline">{one.from}</Link> : one.from) }, { key: 'at', label: 'Came', cell: (one) => formatDateTime(one.at) },
                    ]} />
                    <PageNumbers page={page} pages={pages} go={(to) => go({ page: to })} />
                </Card>
                <Card title="What they want"><RankBars items={byKind} /></Card>
            </div>
            <Dialog title={open ? `${open.name}, ${open.code}` : ''} open={open !== null} onClose={() => go({ open: null, page })}>{open && <One key={`${open.id}${open.step}`} one={open} steps={steps} days={days} />}</Dialog>
        </>
    );
}

function One({ one, steps, days }: { one: Whole; steps: Steps; days: number }) {
    const [find, setFind] = useState('');
    const [agent, setAgent] = useState<Agent | null>(null);
    const [closing, setClosing] = useState(false);
    const offer = useForm({ agent: null as number | null });
    const end = useForm({ won: false, why: '' });
    const isOpen = !['won', 'lost'].includes(one.step);
    return (
        <div className="space-y-5">
            <div className="flex flex-wrap items-center gap-2"><Badge tone="info">{one.kind}</Badge><Badge tone={tone(one.step)}>{steps[one.step]}</Badge>{one.place && <span className="text-ink-soft">{one.place}</span>}</div>
            <Track step={one.step} steps={steps} toSre={one.toSre} />
            <div className="grid gap-2 sm:grid-cols-2">{one.phone && <a href={`tel:${one.phone.replace(/[^\d+]/g, '')}`} className="flex min-h-12 items-center justify-center gap-2 rounded-control border border-line-strong font-semibold"><Phone size={18} aria-hidden />{one.phone}</a>}{one.email && <a href={`mailto:${one.email}`} className="flex min-h-12 min-w-0 items-center justify-center gap-2 rounded-control border border-line-strong px-3 font-semibold"><Mail size={18} aria-hidden className="shrink-0" /><span className="truncate">{one.email}</span></a>}</div>
            <Lines home={one.home} lines={one.lines} proved={one.proved} />
            {one.invited && !one.wish && ['new', 'offered'].includes(one.step) && <div className="rounded-control bg-warn-soft px-4 py-3"><p>{one.from} invited an agent who is not on SRE yet: <strong>{one.invited.name}</strong></p><p className="wrap-anywhere">{[one.invited.phone, one.invited.email].filter(Boolean).join(', ')}</p><p className="mt-1 text-sm text-ink-soft">When this agent has joined with the same email, open the lead again. Then you can submit it.</p></div>}
            {one.wish && ['new', 'offered'].includes(one.step) && <div className="rounded-control bg-action-soft px-4 py-3"><p>{one.from} chose <strong>{one.wish.name}</strong></p>{one.step === 'offered' && one.agent === one.wish.name ? <p className="mt-1 text-ink-soft">Submitted. The agent has {days} days to accept.</p> : one.answers.some(({ name }) => name === one.wish?.name) ? <p className="mt-1 text-ink-soft">This agent has it no more. Choose another one below.</p> : <Button className="mt-2.5 w-full" onClick={() => router.put(`/admin/referrals/${one.id}/offer`, { agent: one.wish?.id ?? 0 }, { preserveScroll: true })}>Submit to Agent</Button>}</div>}
            {one.answers.length > 0 && <ul className="text-ink-soft">{one.answers.map((said, index) => <li key={index}>{said.name}: {said.answer === 'expired' ? `no answer in ${days} days` : 'rejected'}</li>)}</ul>}
            {one.words && <blockquote className="border-l-4 border-line-strong pl-4 whitespace-pre-line">{one.words}</blockquote>}
            {['new', 'offered'].includes(one.step) && (one.wish === null || one.answers.length > 0 || one.step === 'offered') && <form className="rounded-card border border-line p-4" onSubmit={(event) => { event.preventDefault(); offer.put(`/admin/referrals/${one.id}/offer`, { preserveScroll: true }); }}><h3 className="mb-2 font-bold">{one.step === 'offered' ? `Waits for ${one.agent ?? 'the agent'}. Submit to somebody else?` : 'Choose an agent'}</h3>
                {agent ? <p className="mb-3 flex items-center justify-between gap-3 rounded-control bg-action-soft px-4 py-1.5"><span><strong>{agent.name}</strong>{agent.agency && `, ${agent.agency}`}</span><button type="button" aria-label="Choose another agent" onClick={() => { setAgent(null); offer.setData('agent', null); }} className="grid size-11 place-items-center"><X size={17} aria-hidden /></button></p> : <PlaceBox<Agent> label="Agent" placeholder="Name of the agent" none="Nobody found. Try part of the name." value={find} onChange={setFind} address="/refer/agents" words={agentWords} onPick={(found) => { setAgent(found); setFind(''); offer.setData('agent', found.id); }} />}
                {offer.errors.agent && <p role="alert" className="my-1.5 text-sm font-medium text-bad">{offer.errors.agent}</p>}<Button type="submit" busy={offer.processing} disabled={agent === null} className="mt-3 w-full">Submit to Agent</Button><p className="mt-2 text-sm text-ink-soft">The agent sees the suburb first, and the name and number after a yes.</p></form>}
            <div><h3 className="mb-1 font-bold">What happened</h3><ol>{one.history.map((line) => <li key={line.id} className="border-t border-line py-2 first:border-0"><span className="font-medium">{line.label}</span>{line.words && `: ${line.words}`}<span className="block text-sm text-ink-soft">{[line.who, formatDateTime(line.at)].filter(Boolean).join(', ')}</span></li>)}</ol></div>
            <p className="text-sm text-ink-soft">{one.from} ticked: “{one.agreed}”</p>
            {isOpen && (closing ? <form className="space-y-3 rounded-card border border-line p-4" onSubmit={(event) => { event.preventDefault(); end.put(`/admin/referrals/${one.id}/end`, { preserveScroll: true, onSuccess: () => setClosing(false) }); }}><SelectField label="How did it end?" options={[{ value: '0', label: 'Not going ahead' }, { value: '1', label: 'Done' }]} value={end.data.won ? '1' : '0'} onChange={(event) => end.setData('won', event.target.value === '1')} /><TextField label="Why" required maxLength={200} help="The person who sent them can read this." value={end.data.why} onChange={(event) => end.setData('why', event.target.value)} error={end.errors.why} /><Button type="submit" busy={end.processing} className="w-full">Close it</Button></form> : <Button look="line" className="w-full" onClick={() => setClosing(true)}>Close it</Button>)}
        </div>
    );
}

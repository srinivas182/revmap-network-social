/* Dragging is an extra for a mouse. Everyone can also move a lead with the list on its card. */
/* eslint-disable jsx-a11y/no-noninteractive-element-interactions */
import { Head, Link, router, useForm } from '@inertiajs/react';
import { ArrowDown, ArrowUp, BellRing, Clock3, Kanban, ListUl, MessageCircle, Phone, Plus, Search, Settings2, Trash2, UsersRound } from '@/ui/icons';
import { useState, type DragEvent } from 'react';
import { formatDateTime, formatNumber } from '@/lib/format';
import { Button, ButtonLink } from '@/ui/button';
import { Card, Empty, Notice, PageTitle } from '@/ui/card';
import { Dialog } from '@/ui/dialog';
import { TextField } from '@/ui/field';
import { KpiGrid, type KpiData } from '@/ui/kpi';
import { WaitingLeads } from '../referrals/waiting';
import { NewLead } from './new-lead';
import { Ago, DayDialog, dollars, EndDialog, Heat, needsDay, types, type LeadCard, type Stage } from './parts';

type Props = {
    list: 'ask' | 'own'; chats: boolean; stages: Stage[]; leads: LeadCard[]; team: Record<string, string>; mayChange: boolean; most: number; isAdvert: boolean; calls: boolean; show: 'all' | 'late'; lateHours: number;
    numbers: { late: number; waiting: number; came: number; wait: number | null; won: number; value: number }; weeks: { at: string; total: number }[];
};
const wait = (minutes: number) => (minutes < 60 ? `${minutes} min` : minutes < 2880 ? `${+(minutes / 60).toFixed(1)} h` : `${Math.round(minutes / 1440)} days`);

/** Two boards that work the same: what people asked on SRE, and the leads that somebody brought. */
export default function Leads({ list, chats, stages, leads, team, mayChange, most, isAdvert, calls, show, lateHours, numbers, weeks }: Props) {
    const [filter, setFilter] = useState<'all' | 'late' | 'hot'>(show);
    const isOwn = list === 'own';
    const title = isOwn ? 'Leads' : 'Enquiries';
    const [type, setType] = useState('');
    const [adding, setAdding] = useState(false);
    const [who, setWho] = useState('');
    const [all, setAll] = useState(false);
    const [words, setWords] = useState('');
    const [at, setAt] = useState(stages[0]?.id ?? 0);
    const [dragged, setDragged] = useState<number | null>(null);
    const [over, setOver] = useState<number | null>(null);
    const [ending, setEnding] = useState<{ lead: LeadCard; stage: Stage } | null>(null);
    const [back, setBack] = useState<{ lead: LeadCard; stage: Stage; was: Stage } | null>(null);
    const [coming, setComing] = useState<{ lead: LeadCard; stage: Stage } | null>(null);
    const [editing, setEditing] = useState(false);
    const find = words.trim().toLowerCase();
    const shown = leads.filter((one) => (filter === 'all' || (filter === 'late' ? one.late : one.heat === 'hot')) && (who === '' || one.agent === who) && (type === '' || one.type === type) && (find === '' || `${one.name} ${one.about} ${one.phone ?? ''}`.toLowerCase().includes(find))).sort((a, b) => Number(b.late) - Number(a.late));
    const move = (lead: LeadCard, id: number) => {
        const stage = stages.find((one) => one.id === id);
        if (!stage || lead.stage === id) return;
        const was = stages.find((one) => one.id === lead.stage);
        if (stage.kind !== 'open') setEnding({ lead, stage });
        else if (was && was.kind !== 'open') setBack({ lead, stage, was });
        else if (needsDay(stage)) setComing({ lead, stage });
        else router.put(`/leads/${lead.id}/stage`, { stage: id }, { preserveScroll: true, preserveState: true });
    };
    const drop = (id: number) => { const lead = leads.find((one) => one.id === dragged); setOver(null); setDragged(null); if (lead) move(lead, id); };
    const [open, setOpen] = useState<number[]>([]);
    const [look, setLook] = useState<'board' | 'list'>('board');
    const names = [...new Set(Object.values(team))];
    const kpis: KpiData[] = [
        { label: 'Late', value: formatNumber(numbers.late), note: numbers.late ? `Wait over ${lateHours} hours` : `Nobody waits over ${lateHours} hours`, tone: numbers.late ? 'bad' : 'good' },
        { label: isOwn ? 'New leads' : 'Enquiries that came', value: formatNumber(numbers.came), note: 'Last 30 days, all stages', tone: 'plain', trend: weeks.map((one) => one.total) },
        { label: 'Your usual answer', value: numbers.wait === null ? 'None yet' : wait(numbers.wait), note: 'Middle time, 30 days', tone: numbers.wait === null ? 'plain' : numbers.wait <= lateHours * 60 ? 'good' : 'warn' },
        { label: stages.find((one) => one.kind === 'won')?.name ?? 'Won', value: formatNumber(numbers.won), note: numbers.value ? `${dollars(numbers.value)} in 90 days` : 'Last 90 days', tone: numbers.won ? 'good' : 'plain' },
    ];
    return (
        <>
            <Head title={title} />
            <PageTitle title={title} actions={<>{mayChange && <Button look="line" className="max-lg:hidden" onClick={() => setEditing(true)}><Settings2 size={18} aria-hidden />Stages</Button>}{calls && <ButtonLink href="/leads/calls"><Phone size={18} aria-hidden />Start calling</ButtonLink>}{!isOwn && chats && <ButtonLink look="line" href="/enquiries/chats"><MessageCircle size={18} aria-hidden />Chats</ButtonLink>}{isOwn && <Button onClick={() => setAdding(true)}><Plus size={18} aria-hidden />New lead</Button>}</>}>{numbers.waiting > 0 ? `${numbers.waiting} ${numbers.waiting === 1 ? 'person waits' : 'people wait'} for you.` : isAdvert ? 'From your adverts. Only you get them.' : 'From your homes and your page. Nobody else gets them.'}</PageTitle>
            {isOwn && <WaitingLeads />}
            <div className="max-lg:hidden"><KpiGrid items={kpis} /></div>
            {leads.length === 0 ? <Card><Empty title={isOwn ? 'No leads yet' : 'No enquiries yet'} icon={UsersRound}>{isOwn ? 'Press New lead for somebody you met. People that members refer to you come here too.' : isAdvert ? 'When someone asks for a quote, they show here at once, and you get an email.' : 'When someone asks about a home, they show here at once, and you get an email.'}</Empty></Card> : <>
                <div className="mb-4 flex flex-wrap items-center gap-2.5 rounded-2xl border border-[#edf0f5] bg-surface p-2.5 shadow-[0_1px_2px_#1018260a,0_6px_20px_#1018260d]">
                    <div className="flex min-w-0 flex-1 items-center gap-2 rounded-control bg-canvas px-3 max-sm:basis-full"><Search size={17} aria-hidden className="shrink-0 text-ink-soft" /><input type="search" aria-label={isOwn ? 'Find a lead' : 'Find an enquiry'} placeholder="Find a name, home or number" value={words} onChange={(event) => setWords(event.target.value)} className="min-h-11 w-full min-w-0 bg-transparent placeholder:text-ink-soft lg:min-h-10" /></div>
                    <div role="group" aria-label="Show" className="flex rounded-control bg-canvas p-1">{([['all', 'All', leads.length], ['late', 'Late', leads.filter((one) => one.late).length], ['hot', 'Hot', leads.filter((one) => one.heat === 'hot').length]] as const).map(([key, label, total]) => <button key={key} type="button" aria-pressed={filter === key} onClick={() => setFilter(key)} className={`flex min-h-10 items-center gap-1.5 rounded-lg px-3 font-medium lg:min-h-8 ${filter === key ? 'bg-surface text-action-dark shadow-sm' : 'text-ink-soft hover:text-ink'}`}>{label}<span className={`rounded-pill px-1.5 text-sm ${key === 'late' && total > 0 ? 'bg-bad-soft font-semibold text-bad' : ''}`}>{total}</span></button>)}</div>
                    {isOwn && <select aria-label="What they want" value={type} onChange={(event) => setType(event.target.value)} className="min-h-11 rounded-control border border-line bg-surface px-3 max-sm:flex-1 lg:min-h-10"><option value="">Every type</option>{types.map(([key, label]) => <option key={key} value={key}>{label}</option>)}</select>}
                    {names.length > 1 && <select aria-label="Agent" value={who} onChange={(event) => setWho(event.target.value)} className="min-h-11 rounded-control border border-line bg-surface px-3 max-sm:flex-1 lg:min-h-10"><option value="">Every agent</option>{names.map((name) => <option key={name}>{name}</option>)}</select>}
                    <div role="group" aria-label="Look" className="flex rounded-control bg-canvas p-1 max-lg:hidden">{([['board', 'Board', Kanban], ['list', 'List', ListUl]] as const).map(([key, label, Icon]) => <button key={key} type="button" aria-pressed={look === key} onClick={() => setLook(key)} className={`flex min-h-8 items-center gap-2 rounded-lg px-3 font-medium ${look === key ? 'bg-surface text-action-dark shadow-sm' : 'text-ink-soft hover:text-ink'}`}><Icon size={17} aria-hidden />{label}</button>)}</div>
                </div>

                {/* A phone shows one stage at a time. */}
                <div className="lg:hidden">
                    <div role="group" aria-label="Stage" className="-mx-4 mb-3 flex gap-2 overflow-x-auto px-4 [scrollbar-width:none]">{stages.map((stage) => <button key={stage.id} type="button" aria-pressed={at === stage.id} onClick={() => setAt(stage.id)} className={`min-h-11 shrink-0 rounded-control px-3.5 font-medium ${at === stage.id ? 'bg-ink text-white' : 'border border-line bg-surface'}`}>{stage.name} {shown.filter((one) => one.stage === stage.id).length}</button>)}</div>
                    <ul className="grid gap-3">{shown.filter((one) => one.stage === at).slice(0, all ? undefined : 12).map((lead) => <li key={lead.id}><Lead lead={lead} stages={stages} move={move} /></li>)}</ul>
                    {!all && shown.filter((one) => one.stage === at).length > 12 && <Button look="line" className="mt-3 w-full" onClick={() => setAll(true)}>Show {shown.filter((one) => one.stage === at).length - 12} more</Button>}
                    {shown.every((one) => one.stage !== at) && <p className="rounded-card border border-line bg-surface py-8 text-center text-ink-soft">Nobody here.</p>}
                </div>
                {look === 'list' ? <List leads={shown} stages={stages} move={move} /> : (
                    <div className="-mx-1 grid items-stretch gap-3 overflow-x-auto overscroll-x-contain px-1 pb-3 max-lg:hidden" style={{ gridTemplateColumns: `repeat(${stages.length}, minmax(13.5rem, 1fr))` }}>{stages.map((stage, index) => { const here = shown.filter((one) => one.stage === stage.id); const worth = here.reduce((sum, one) => sum + (one.value ?? 0), 0); const most = open.includes(stage.id) ? here.length : 6; const colour = colourOf(stage, index); const dropHere = { onDragOver: (event: DragEvent) => { event.preventDefault(); setOver(stage.id); }, onDragLeave: () => setOver(null), onDrop: () => drop(stage.id) }; return (
                        <section key={stage.id} aria-label={stage.name} {...dropHere} className={`min-h-64 rounded-2xl p-2 transition-colors ${over === stage.id ? 'bg-action-soft ring-2 ring-action' : 'bg-[#eef2f8]'}`}>
                            <h2 className="mb-2 rounded-xl border-t-[3px] bg-surface px-3 py-2.5 shadow-sm" style={{ borderColor: colour }}><span className="flex items-center justify-between gap-2 font-bold">{stage.name}<span className="grid h-6 min-w-6 place-items-center rounded-pill px-1.5 text-sm text-white" style={{ background: colour }}>{here.length}</span></span><span className="block text-sm font-normal text-ink-soft">{worth ? dollars(worth) : here.some((one) => one.late) ? `${here.filter((one) => one.late).length} late` : ' '}</span></h2>
                            <ul className="grid grid-cols-1 content-start gap-2 *:min-w-0">{here.slice(0, most).map((lead) => <li key={lead.id} draggable onDragStart={() => setDragged(lead.id)} onDragEnd={() => { setDragged(null); setOver(null); }} className={`cursor-grab active:cursor-grabbing ${dragged === lead.id ? 'opacity-40' : ''}`}><Lead lead={lead} stages={stages} move={move} /></li>)}</ul>
                            {here.length === 0 && <p className="py-8 text-center text-sm text-ink-soft">Drop someone here</p>}
                            {here.length > most && <button type="button" onClick={() => setOpen([...open, stage.id])} className="mt-2 min-h-10 w-full rounded-xl font-semibold text-action-dark hover:bg-surface">Show {here.length - most} more</button>}
                        </section>
                    ); })}</div>
                )}
                <div className="mt-6 lg:hidden"><h2 className="mb-3 text-xl font-bold">Your numbers</h2><KpiGrid items={kpis} /></div>
                {mayChange && <Button look="line" className="mt-4 w-full lg:hidden" onClick={() => setEditing(true)}><Settings2 size={18} aria-hidden />Change your stages</Button>}
            </>}
            <Dialog title={back ? `Move ${back.lead.name} back?` : ''} open={back !== null} onClose={() => setBack(null)}>{back && <><p>This lead is under <strong>{back.was.name}</strong>{back.was.kind === 'won' ? ', so it is counted as sold. Moving it back takes it out of your sold numbers.' : '.'} The history of the lead keeps both steps.</p><div className="mt-5 grid grid-cols-2 gap-2.5"><Button look="line" onClick={() => setBack(null)}>Leave it</Button><Button onClick={() => router.put(`/leads/${back.lead.id}/stage`, { stage: back.stage.id }, { preserveScroll: true, preserveState: true, onSuccess: () => setBack(null) })}>Move to {back.stage.name}</Button></div></>}</Dialog>
            <Dialog title="New lead" open={adding} onClose={() => setAdding(false)}><NewLead team={team} done={() => setAdding(false)} /></Dialog>
            <DayDialog lead={coming?.lead ?? null} stage={coming?.stage ?? null} close={() => setComing(null)} />
            {ending && <EndDialog lead={ending.lead} stage={ending.stage} close={() => setEnding(null)} />}
            <Dialog title="Your stages" open={editing} onClose={() => setEditing(false)}><Stages list={list} stages={stages} most={most} done={() => setEditing(false)} /></Dialog>
        </>
    );
}

const TypeBadge = ({ type }: { type: string }) => <span className="rounded-pill bg-action-soft px-2 py-0.5 text-sm font-semibold text-action-dark">{types.find(([key]) => key === type)?.[1] ?? type}</span>;
const palette = ['#0d6efd', '#0284c7', '#e08a00', '#7c4ddb', '#c4408a'];
const colourOf = (stage: Stage, index: number) => (stage.kind === 'won' ? '#1c8c66' : stage.kind === 'lost' ? '#7a8699' : (palette[index % palette.length] as string));
const tints = ['bg-[#e6f0ff] text-[#0b5fe0]', 'bg-[#e3f5ec] text-[#12805c]', 'bg-[#fff3dc] text-[#a86400]', 'bg-[#fdeaec] text-[#c4283a]', 'bg-[#e2f4fd] text-[#0277a8]'];
const Who = ({ name }: { name: string }) => <span aria-hidden className={`grid size-9 shrink-0 place-items-center rounded-pill text-sm font-bold ${tints[[...name].reduce((sum, one) => sum + one.charCodeAt(0), 0) % tints.length]}`}>{name.split(' ').slice(0, 2).map((part) => part[0]).join('').toUpperCase()}</span>;

function Mover({ lead, stages, move }: { lead: LeadCard; stages: Stage[]; move: (lead: LeadCard, stage: number) => void }) {
    return <select aria-label={`Move ${lead.name} to`} value={lead.stage} onChange={(event) => move(lead, Number(event.target.value))} className="min-h-11 w-full min-w-0 rounded-control bg-canvas px-2 text-sm font-medium hover:bg-line lg:min-h-8.5">{stages.map((stage) => <option key={stage.id} value={stage.id}>{stage.id === lead.stage ? stage.name : `Move to ${stage.name}`}</option>)}</select>;
}

const Call = ({ lead }: { lead: LeadCard }) => (lead.phone ? <a href={`tel:${lead.phone.replace(/[^\d+]/g, '')}`} aria-label={`Call ${lead.name}`} className="grid size-11 shrink-0 place-items-center rounded-control bg-[#e3f5ec] text-[#12805c] hover:bg-[#cdebdd] lg:size-8.5"><Phone size={16} aria-hidden /></a> : null);
const Since = ({ lead }: { lead: LeadCard }) => <span className={`inline-flex items-center gap-1 rounded-pill px-2 py-0.5 text-sm font-medium ${lead.late ? 'bg-bad-soft text-bad' : lead.waiting ? 'bg-warn-soft text-warn' : 'bg-canvas text-ink-soft'}`}><Clock3 size={13} aria-hidden />{lead.waiting ? <>Waits <Ago at={lead.at} /></> : formatDateTime(lead.at)}</span>;

function Lead({ lead, stages, move }: { lead: LeadCard; stages: Stage[]; move: (lead: LeadCard, stage: number) => void }) {
    return (
        <article className="rounded-xl border border-[#e6ebf2] bg-surface p-3 shadow-[0_1px_2px_#10182612] transition hover:border-action hover:shadow-md">
            <div className="flex items-center gap-2.5"><Who name={lead.name} /><Link href={lead.link} draggable={false} className="flex min-h-11 min-w-0 flex-1 flex-col justify-center leading-tight lg:min-h-9"><strong className="line-clamp-2 font-semibold hover:text-action-dark">{lead.name}</strong>{lead.agent && <span className="truncate text-sm text-ink-soft">{lead.agent}</span>}</Link><Heat lead={lead} /></div>
            <p className="mt-2 line-clamp-2 flex gap-1.5 text-ink-soft wrap-anywhere">{lead.about}</p>
            <p className="mt-2 flex flex-wrap items-center gap-1.5">{lead.type && <TypeBadge type={lead.type} />}<Since lead={lead} />{lead.value ? <span className="rounded-pill bg-good-soft px-2 py-0.5 text-sm font-semibold text-good">{dollars(lead.value)}</span> : null}{lead.remindAt && <span className="inline-flex items-center gap-1 rounded-pill bg-warn-soft px-2 py-0.5 text-sm text-warn"><BellRing size={13} aria-hidden />{formatDateTime(lead.remindAt)}</span>}</p>
            <div className="mt-2.5 flex gap-1.5"><Call lead={lead} /><Mover lead={lead} stages={stages} move={move} /></div>
        </article>
    );
}

/** The same people as lines, for whoever likes a table. */
function List({ leads, stages, move }: { leads: LeadCard[]; stages: Stage[]; move: (lead: LeadCard, stage: number) => void }) {
    const [most, setMost] = useState(50);
    return (
        <Card className="max-lg:hidden">
            <table className="w-full"><caption className="sr-only">The people on this board</caption><thead><tr className="text-left text-sm text-ink-soft">{['Person', 'About', 'Since', 'Agent', 'Stage', ''].map((one) => <th key={one} scope="col" className="pb-2.5 font-medium">{one || <span className="sr-only">Call</span>}</th>)}</tr></thead>
                <tbody>{leads.slice(0, most).map((lead) => <tr key={lead.id} className="border-t border-line hover:bg-canvas *:py-2 *:pr-4"><td><span className="flex items-center gap-2.5"><Who name={lead.name} /><Link href={lead.link} className="font-semibold hover:text-action-dark">{lead.name}</Link>{lead.type && <TypeBadge type={lead.type} />}<Heat lead={lead} /></span></td><td className="max-w-80 truncate text-ink-soft">{lead.about}</td><td className="whitespace-nowrap"><Since lead={lead} /></td><td className="whitespace-nowrap text-ink-soft">{lead.agent}</td><td className="w-44"><Mover lead={lead} stages={stages} move={move} /></td><td className="w-10"><Call lead={lead} /></td></tr>)}</tbody></table>
            {leads.length === 0 && <p className="py-8 text-center text-ink-soft">Nobody here.</p>}
            {leads.length > most && <Button look="line" className="mt-3 w-full" onClick={() => setMost(most + 50)}>Show more</Button>}
        </Card>
    );
}

type Row = { key: string; id: number | null; name: string; kind: Stage['kind'] };

function Stages({ list, stages, most, done }: { list: 'ask' | 'own'; stages: Stage[]; most: number; done: () => void }) {
    const form = useForm<{ list: 'ask' | 'own'; stages: Row[] }>({ list, stages: stages.map((one) => ({ key: String(one.id), id: one.id, name: one.name, kind: one.kind })) });
    const rows = form.data.stages;
    const set = (next: Row[]) => form.setData('stages', next);
    const shift = (from: number, to: number) => { const next = [...rows]; const [one] = next.splice(from, 1); if (one) next.splice(to, 0, one); set(next); };
    const errors = form.errors as Record<string, string>;
    const problem = Object.values(errors)[0];
    const add = () => { const place = rows.findIndex((one) => one.kind !== 'open'); set([...rows.slice(0, place), { key: `new${Date.now()}`, id: null, name: '', kind: 'open' }, ...rows.slice(place)]); };
    return (
        <form onSubmit={(event) => { event.preventDefault(); form.put('/leads/stages', { preserveScroll: true, onSuccess: done }); }}>
            <ol className="grid gap-3">{rows.map((one, index) => <li key={one.key} className="flex items-end gap-1.5"><div className="min-w-0 flex-1"><TextField label={one.kind === 'won' ? 'Won' : one.kind === 'lost' ? 'Lost' : `Stage ${index + 1}`} maxLength={30} required value={one.name} onChange={(event) => set(rows.map((row) => (row.key === one.key ? { ...row, name: event.target.value } : row)))} /></div>
                <button type="button" aria-label={`Move ${one.name} up`} disabled={index === 0} onClick={() => shift(index, index - 1)} className="grid size-12 place-items-center rounded-control hover:bg-canvas disabled:opacity-30"><ArrowUp size={19} aria-hidden /></button>
                <button type="button" aria-label={`Move ${one.name} down`} disabled={index === rows.length - 1} onClick={() => shift(index, index + 1)} className="grid size-12 place-items-center rounded-control hover:bg-canvas disabled:opacity-30"><ArrowDown size={19} aria-hidden /></button>
                <button type="button" aria-label={`Remove ${one.name}`} disabled={one.kind !== 'open' || rows.length <= 3} onClick={() => set(rows.filter((row) => row.key !== one.key))} className="grid size-12 place-items-center rounded-control text-bad hover:bg-canvas disabled:opacity-30"><Trash2 size={18} aria-hidden /></button></li>)}</ol>
            {problem && <div className="mt-3"><Notice tone="bad">{problem}</Notice></div>}
            <p className="mt-3 text-sm text-ink-soft">People in a stage that you remove go back to the first one.</p>
            <div className="mt-4 grid gap-2.5 sm:grid-cols-2"><Button look="line" disabled={rows.length >= most} onClick={add}><Plus size={18} aria-hidden />Add a stage</Button><Button type="submit" busy={form.processing}>Save</Button></div>
        </form>
    );
}

/* Dragging is an extra for a mouse. Everyone can also move a lead with the list on its card. */
/* eslint-disable jsx-a11y/no-noninteractive-element-interactions */
import { Head, Link, router, useForm } from '@inertiajs/react';
import { ArrowDown, ArrowUp, BellRing, Phone, Plus, Settings2, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { formatDateTime, formatDay, formatNumber } from '@/lib/format';
import { Button, ButtonLink } from '@/ui/button';
import { Card, Notice, PageTitle } from '@/ui/card';
import { ColumnChart } from '@/ui/charts';
import { Dialog } from '@/ui/dialog';
import { TextField } from '@/ui/field';
import { KpiGrid, type KpiData } from '@/ui/kpi';
import { ago, dollars, EndDialog, Heat, type LeadCard, type Stage } from './parts';

type Props = {
    stages: Stage[]; leads: LeadCard[]; team: Record<string, string>; mayChange: boolean; most: number; isAdvert: boolean; calls: boolean; show: 'all' | 'late'; lateHours: number;
    numbers: { late: number; waiting: number; came: number; wait: number | null; won: number; value: number }; weeks: { at: string; total: number }[];
};
const wait = (minutes: number) => (minutes < 60 ? `${minutes} min` : minutes < 2880 ? `${+(minutes / 60).toFixed(1)} h` : `${Math.round(minutes / 1440)} days`);

export default function Leads({ stages, leads, team, mayChange, most, isAdvert, calls, show, lateHours, numbers, weeks }: Props) {
    const [filter, setFilter] = useState<'all' | 'late' | 'hot'>(show);
    const [who, setWho] = useState('');
    const [all, setAll] = useState(false);
    const [words, setWords] = useState('');
    const [at, setAt] = useState(stages[0]?.id ?? 0);
    const [dragged, setDragged] = useState<number | null>(null);
    const [over, setOver] = useState<number | null>(null);
    const [ending, setEnding] = useState<{ lead: LeadCard; stage: Stage } | null>(null);
    const [editing, setEditing] = useState(false);
    const find = words.trim().toLowerCase();
    const shown = leads.filter((one) => (filter === 'all' || (filter === 'late' ? one.late : one.heat === 'hot')) && (who === '' || one.agent === who) && (find === '' || `${one.name} ${one.about} ${one.phone ?? ''}`.toLowerCase().includes(find))).sort((a, b) => Number(b.late) - Number(a.late));
    const move = (lead: LeadCard, id: number) => {
        const stage = stages.find((one) => one.id === id);
        if (!stage || lead.stage === id) return;
        if (stage.kind !== 'open') setEnding({ lead, stage });
        else router.put(`/leads/${lead.id}/stage`, { stage: id }, { preserveScroll: true, preserveState: true });
    };
    const drop = (id: number) => { const lead = leads.find((one) => one.id === dragged); setOver(null); setDragged(null); if (lead) move(lead, id); };
    const names = [...new Set(Object.values(team))];
    const kpis: KpiData[] = [
        { label: 'Late', value: formatNumber(numbers.late), note: numbers.late ? `Over ${lateHours} hours` : 'Nobody waits too long', tone: numbers.late ? 'bad' : 'good' },
        { label: 'New leads', value: formatNumber(numbers.came), note: 'Last 30 days', tone: 'plain', trend: weeks.map((one) => one.total) },
        { label: 'Your usual answer', value: numbers.wait === null ? 'None yet' : wait(numbers.wait), note: 'Middle time, 30 days', tone: numbers.wait === null ? 'plain' : numbers.wait <= lateHours * 60 ? 'good' : 'warn' },
        { label: stages.find((one) => one.kind === 'won')?.name ?? 'Won', value: formatNumber(numbers.won), note: numbers.value ? `${dollars(numbers.value)} in 90 days` : 'Last 90 days', tone: numbers.won ? 'good' : 'plain' },
    ];
    return (
        <>
            <Head title="Leads" />
            <PageTitle title={numbers.waiting > 0 ? `${numbers.waiting} ${numbers.waiting === 1 ? 'person waits' : 'people wait'} for you` : 'Leads'} actions={mayChange || (calls && numbers.waiting > 0) ? <>{mayChange && <Button look="line" className="max-lg:hidden" onClick={() => setEditing(true)}><Settings2 size={18} aria-hidden />Stages</Button>}{calls && <ButtonLink href="/leads/calls"><Phone size={18} aria-hidden />Start calling</ButtonLink>}</> : undefined}>{isAdvert ? 'From your adverts. Only you get them.' : 'From your homes and your page. Nobody else gets them.'}</PageTitle>
            <div className="max-lg:hidden"><KpiGrid items={kpis} /></div>
            {leads.length === 0 ? <Card><div className="py-10 text-center"><p className="text-xl font-bold">No leads yet</p><p className="mx-auto mt-1 max-w-md text-ink-soft">{isAdvert ? 'When someone asks for a quote, they show here at once, and you get an email.' : 'When someone asks about a home, they show here at once, and you get an email.'}</p></div></Card> : <>
                <div className="mb-4 flex flex-wrap items-center gap-2.5">
                    <div role="group" aria-label="Show" className="flex gap-2">{([['all', 'All'], ['late', 'Late'], ['hot', 'Hot']] as const).map(([key, label]) => <button key={key} type="button" aria-pressed={filter === key} onClick={() => setFilter(key)} className={`min-h-11 rounded-pill border px-4 font-medium ${filter === key ? 'border-action bg-action text-white' : 'border-line-strong bg-surface hover:bg-canvas'}`}>{label}</button>)}</div>
                    <div className="flex flex-1 gap-2.5 max-sm:w-full max-sm:flex-none">{names.length > 1 && <select aria-label="Agent" value={who} onChange={(event) => setWho(event.target.value)} className="min-h-11 rounded-control border border-line-strong bg-surface px-3 max-sm:w-32"><option value="">Agent</option>{names.map((name) => <option key={name}>{name}</option>)}</select>}
                    <input type="search" aria-label="Find a lead" placeholder="Name or home" value={words} onChange={(event) => setWords(event.target.value)} className="min-h-11 min-w-0 flex-1 rounded-control border border-line-strong bg-surface px-3.5 placeholder:text-ink-soft sm:max-w-xs" /></div>
                </div>

                {/* A phone shows one stage at a time. */}
                <div className="lg:hidden">
                    <div role="group" aria-label="Stage" className="-mx-4 mb-3 flex gap-2 overflow-x-auto px-4 [scrollbar-width:none]">{stages.map((stage) => <button key={stage.id} type="button" aria-pressed={at === stage.id} onClick={() => setAt(stage.id)} className={`min-h-11 shrink-0 rounded-control px-3.5 font-medium ${at === stage.id ? 'bg-ink text-white' : 'border border-line bg-surface'}`}>{stage.name} {shown.filter((one) => one.stage === stage.id).length}</button>)}</div>
                    <ul className="grid gap-3">{shown.filter((one) => one.stage === at).slice(0, all ? undefined : 12).map((lead) => <li key={lead.id}><Lead lead={lead} stages={stages} move={move} /></li>)}</ul>
                    {!all && shown.filter((one) => one.stage === at).length > 12 && <Button look="line" className="mt-3 w-full" onClick={() => setAll(true)}>Show {shown.filter((one) => one.stage === at).length - 12} more</Button>}
                    {shown.every((one) => one.stage !== at) && <p className="rounded-card border border-line bg-surface py-8 text-center text-ink-soft">Nobody here.</p>}
                </div>
                <div className="flex items-start gap-3.5 overflow-x-auto pb-3 max-lg:hidden">{stages.map((stage) => { const here = shown.filter((one) => one.stage === stage.id); const worth = here.reduce((sum, one) => sum + (one.value ?? 0), 0); return (
                    <section key={stage.id} aria-label={stage.name} onDragOver={(event) => { event.preventDefault(); setOver(stage.id); }} onDragLeave={() => setOver(null)} onDrop={() => drop(stage.id)} className={`flex max-h-[72dvh] min-h-40 w-68 min-w-68 flex-1 flex-col rounded-card border p-2.5 ${over === stage.id ? 'border-action bg-action-soft' : 'border-line bg-[#e9eef6]'}`}>
                        <h2 className="flex items-center justify-between px-1.5 pb-2.5 font-semibold"><span className="flex items-center gap-2"><span aria-hidden className={`size-2.5 rounded-pill ${stage.kind === 'won' ? 'bg-good' : stage.kind === 'lost' ? 'bg-line-strong' : 'bg-action'}`} />{stage.name}</span><span className="text-ink-soft">{worth ? dollars(worth) : here.length}</span></h2>
                        <ul className="-mx-1 grid min-h-0 content-start gap-2.5 overflow-y-auto px-1">{here.slice(0, 40).map((lead) => <li key={lead.id} draggable onDragStart={() => setDragged(lead.id)} onDragEnd={() => { setDragged(null); setOver(null); }} className={`cursor-grab ${dragged === lead.id ? 'opacity-50' : ''}`}><Lead lead={lead} stages={stages} move={move} /></li>)}</ul>
                        {here.length > 40 && <p className="p-2 text-center text-sm text-ink-soft">And {here.length - 40} more. Use the search above.</p>}
                    </section>
                ); })}</div>
                <div className="mt-6 lg:hidden"><h2 className="mb-3 text-xl font-bold">Your numbers</h2><KpiGrid items={kpis} /></div>
                <div className="max-w-3xl lg:mt-5"><Card title="Leads by week" note="last 8 weeks"><ColumnChart title="Leads by week" name="Leads" height={190} labels={weeks.map((one) => formatDay(one.at))} values={weeks.map((one) => one.total)} /></Card></div>
                {mayChange && <Button look="line" className="mt-4 w-full lg:hidden" onClick={() => setEditing(true)}><Settings2 size={18} aria-hidden />Change your stages</Button>}
            </>}
            {ending && <EndDialog lead={ending.lead} stage={ending.stage} close={() => setEnding(null)} />}
            <Dialog title="Your stages" open={editing} onClose={() => setEditing(false)}><Stages stages={stages} most={most} done={() => setEditing(false)} /></Dialog>
        </>
    );
}

function Lead({ lead, stages, move }: { lead: LeadCard; stages: Stage[]; move: (lead: LeadCard, stage: number) => void }) {
    return (
        <article className={`rounded-control border bg-surface p-3.5 ${lead.late ? 'border-bad' : 'border-line'}`}>
            <div className="flex items-start justify-between gap-2"><Link href={`/leads/${lead.id}`} draggable={false} className="-my-1.5 inline-flex min-h-11 items-center text-lg font-semibold wrap-anywhere hover:underline">{lead.name}</Link><Heat lead={lead} /></div>
            <p className="text-ink-soft wrap-anywhere">{lead.about}</p>
            {lead.why && <p className="mt-1 text-sm">{lead.why}</p>}
            <p className={`mt-1.5 text-sm font-medium ${lead.late ? 'text-bad' : 'text-ink-soft'}`}>{lead.waiting ? `Waits ${ago(lead.at)}` : lead.value ? dollars(lead.value) : `Came ${formatDateTime(lead.at)}`}{lead.agent && <span className="text-ink-soft">, {lead.agent}</span>}</p>
            {lead.remindAt && <p className="mt-1 flex items-center gap-1.5 text-sm text-warn"><BellRing size={15} aria-hidden />{formatDateTime(lead.remindAt)}</p>}
            <div className="mt-2.5 flex gap-2">
                {lead.phone && <a href={`tel:${lead.phone.replace(/[^\d+]/g, '')}`} aria-label={`Call ${lead.name}`} className="grid size-11 shrink-0 place-items-center rounded-control border border-line-strong text-action-dark hover:bg-canvas"><Phone size={18} aria-hidden /></a>}
                <select aria-label={`Move ${lead.name} to`} value={lead.stage} onChange={(event) => move(lead, Number(event.target.value))} className="min-h-11 w-full min-w-0 rounded-control border border-line-strong bg-surface px-2.5 text-sm font-medium">{stages.map((stage) => <option key={stage.id} value={stage.id}>{stage.id === lead.stage ? stage.name : `Move to ${stage.name}`}</option>)}</select>
            </div>
        </article>
    );
}

type Row = { key: string; id: number | null; name: string; kind: Stage['kind'] };

function Stages({ stages, most, done }: { stages: Stage[]; most: number; done: () => void }) {
    const form = useForm<{ stages: Row[] }>({ stages: stages.map((one) => ({ key: String(one.id), id: one.id, name: one.name, kind: one.kind })) });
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

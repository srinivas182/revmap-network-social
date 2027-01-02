import { Link, router, useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { clockDate } from '@/lib/clock';
import { formatDay } from '@/lib/format';
import { Button } from '@/ui/button';
import { Card } from '@/ui/card';
import { SelectField, TextField } from '@/ui/field';
import { FileField, sending } from '@/ui/file-field';
import { ChevronDown, FileText, Pencil, QrCode, Trash2 } from '@/ui/icons';
import type { Listing } from './types';

export type SellersOf = { first: number | null; team: Record<string, string>; with: number[]; mayChoose: boolean };
const places = ['Second agent', 'Third agent', 'Fourth agent'];

/** Who sells this home, in order. Each stands on the page of the home with a photo and stars. */
export function Sellers({ id, sellers, isCard = false }: { id: number; sellers: SellersOf; isCard?: boolean }) {
    const [first, setFirst] = useState(sellers.first);
    const [others, setOthers] = useState(sellers.with);
    const [busy, setBusy] = useState(false);
    const [held, setHeld] = useState<number | null>(null);
    const team = Object.entries(sellers.team).sort((a, b) => a[1].localeCompare(b[1])).map(([key, name]) => ({ id: Number(key), name }));
    if (team.length < 2 && !(sellers.mayChoose && team.some((one) => one.id !== sellers.first))) return null;
    const isSame = first === sellers.first && others.join() === sellers.with.join();
    const all = first === null ? others : [first, ...others];
    // Someone who may not change the primary agent moves only the colleagues below.
    const low = sellers.mayChoose ? 0 : 1;
    const put = (next: number[]) => { setFirst(next[0] ?? null); setOthers(next.slice(1)); };
    const shift = (from: number, to: number) => { if (from < low || to < low || to >= all.length || from === to) return; const next = [...all]; const [one] = next.splice(from, 1); if (one !== undefined) next.splice(to, 0, one); put(next); };
    const free = team.filter((one) => !all.includes(one.id));
    const small = 'grid size-11 place-items-center rounded-control text-ink-soft hover:bg-canvas disabled:opacity-30';
    const body = (
        <>
            <p className="text-ink-soft">The primary agent gets the questions first, and the others see them too. Everyone stands on the page of the home, in this order. Drag a name, or use the arrows.</p>
            <ol className="mt-3 grid gap-2">{all.map((id, at) => { const name = sellers.team[id] ?? 'Not in the team any more'; const mayMove = at >= low && all.length - low > 1; return (
                // Dragging is an extra. The arrows do the same with the keyboard.
                // eslint-disable-next-line jsx-a11y/no-noninteractive-element-interactions
                <li key={id} draggable={mayMove} onDragStart={(event) => { setHeld(at); event.dataTransfer.effectAllowed = 'move'; }} onDragEnd={() => setHeld(null)} onDragOver={(event) => { if (held === null || at < low) return; event.preventDefault(); if (held !== at) { shift(held, at); setHeld(at); } }} onDrop={(event) => event.preventDefault()}
                    className={`flex items-center gap-2 rounded-control border bg-surface pl-3 ${held === at ? 'border-action opacity-60' : 'border-line'} ${mayMove ? 'cursor-grab' : ''}`}>
                    <span aria-hidden className={mayMove ? 'text-ink-soft' : 'invisible'}>⠿</span><span className="min-w-0 flex-1 py-2"><strong className="block truncate font-semibold">{name}</strong><span className="text-sm text-ink-soft">{at === 0 ? 'Primary agent' : places[at - 1]}</span></span>
                    <button type="button" className={small} disabled={!mayMove || at - 1 < low} aria-label={`Move ${name} up`} onClick={() => shift(at, at - 1)}><ChevronDown size={18} aria-hidden className="rotate-180" /></button><button type="button" className={small} disabled={!mayMove || at + 1 >= all.length} aria-label={`Move ${name} down`} onClick={() => shift(at, at + 1)}><ChevronDown size={18} aria-hidden /></button>
                    {(at > 0 || (sellers.mayChoose && all.length > 1)) && <button type="button" className={small} aria-label={`Take ${name} off`} onClick={() => put(all.filter((one) => one !== id))}><Trash2 size={17} aria-hidden /></button>}
                </li>); })}</ol>
            {free.length > 0 && all.length < 4 && <div className="mt-3"><SelectField label={first === null ? 'Primary agent' : 'Add an agent'} options={[{ value: '', label: 'Choose a colleague' }, ...free.map((one) => ({ value: String(one.id), label: one.name }))]} value="" onChange={(event) => event.target.value && put([...all, Number(event.target.value)])} /></div>}
            {!isSame && <Button busy={busy} disabled={first === null} onClick={() => router.put(`/listings/${id}/agents`, { agents: others, first }, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) })} className="mt-3 w-full">Save the agents</Button>}
        </>
    );
    return isCard ? <Card title="Agents of this home">{body}</Card> : <section aria-label="Agents of this home" className="rounded-card border border-line p-4"><h3 className="text-lg font-semibold">Agents of this home</h3>{body}</section>;
}

const minutes = [15, 20, 30, 45, 60].map((one) => ({ value: String(one), label: `${one} minutes` }));

/** Open homes, planned before the home is live. Private visits are asked for by buyers, inside the hours of the agent. */
export function OpenHomes({ listing, zone }: { listing: Listing; zone: string | null }) {
    const form = useForm({ home: listing.id, day: '', start: '10:00', minutes: '30', weeks: '1' });
    /** The open home that is being changed. The form below then changes it, and adds nothing. */
    const [change, setChange] = useState<number | null>(null);
    const clear = () => { setChange(null); form.reset('day', 'start', 'minutes'); form.clearErrors(); };
    const at = (iso: string, more: Intl.DateTimeFormatOptions) => new Intl.DateTimeFormat('en-AU', { ...(zone && { timeZone: zone }), ...more }).format(new Date(iso));
    return (
        <section aria-label="Visits" className="rounded-card border border-line p-4">
            <h3 className="text-lg font-semibold">Visits</h3>
            <p className="mt-1"><strong>Open home.</strong> Everyone sees the time on the page of the home, and can say that they come.</p>
            {listing.visits.length > 0 && <ul className="mt-2 grid gap-2">{listing.visits.map((one) => <li key={one.id} className="flex items-center justify-between gap-3 rounded-control bg-canvas pl-3.5"><span className="font-medium">{at(one.start, { weekday: 'short', day: 'numeric', month: 'short' })}, {at(one.start, { hour: 'numeric', minute: '2-digit' })} to {at(one.end, { hour: 'numeric', minute: '2-digit' })}</span><span className="flex shrink-0"><a href={`/inspections/open/${one.id}`} aria-label={`QR code for ${at(one.start, { weekday: 'long', day: 'numeric', month: 'long' })}`} title="QR code for visitors" className="grid size-11 place-items-center rounded-control text-ink-soft hover:text-action-dark"><QrCode size={18} aria-hidden /></a><button type="button" title="Change" aria-label={`Change ${at(one.start, { weekday: 'long', day: 'numeric', month: 'long' })}`} onClick={() => { setChange(one.id); form.setData((now) => ({ ...now, day: new Intl.DateTimeFormat('en-CA', { ...(zone && { timeZone: zone }) }).format(new Date(one.start)), start: new Intl.DateTimeFormat('en-GB', { ...(zone && { timeZone: zone }), hour: '2-digit', minute: '2-digit' }).format(new Date(one.start)), minutes: String((Date.parse(one.end) - Date.parse(one.start)) / 60000) })); }} className="grid size-11 place-items-center rounded-control text-ink-soft hover:text-action-dark"><Pencil size={17} aria-hidden /></button><button type="button" aria-label={`Take off ${at(one.start, { weekday: 'long', day: 'numeric', month: 'long' })}`} onClick={() => router.delete(`/inspections/times/${one.id}`, { preserveScroll: true })} className="grid size-11 place-items-center rounded-control text-ink-soft hover:text-bad"><Trash2 size={18} aria-hidden /></button></span></li>)}</ul>}
            {change !== null && <p role="status" className="mt-3 rounded-control bg-action-soft px-3.5 py-2 font-medium text-action-dark">You are changing one open home. Everyone who booked gets an email.</p>}
            <form className="mt-3 grid grid-cols-2 items-start gap-3 sm:grid-cols-4" onSubmit={(event) => { event.preventDefault(); if (change === null) form.post('/inspections/times', { preserveScroll: true, onSuccess: () => form.setData('day', '') }); else form.put(`/inspections/times/${change}`, { preserveScroll: true, onSuccess: clear }); }}>
                <TextField future label="Day" type="date" min={clockDate(new Date().toISOString(), zone ?? 'Australia/Melbourne')} value={form.data.day} onChange={(event) => form.setData('day', event.target.value)} error={form.errors.day} />
                <TextField label="Starts" type="time" value={form.data.start} onChange={(event) => form.setData('start', event.target.value)} error={form.errors.start} />
                <SelectField label="For" options={minutes} value={form.data.minutes} onChange={(event) => form.setData('minutes', event.target.value)} />
                {change === null && <SelectField label="Repeat" options={[{ value: '1', label: 'Once' }, ...[2, 3, 4, 6, 8].map((one) => ({ value: String(one), label: `${one} weeks` }))]} value={form.data.weeks} onChange={(event) => form.setData('weeks', event.target.value)} />}
                <Button type="submit" look="line" busy={form.processing} className="col-span-full">{change === null ? 'Add the open home' : 'Save the change'}</Button>{change !== null && <Button look="line" className="col-span-full" onClick={clear}>Leave it as it was</Button>}
            </form>
            <p className="mt-4 border-t border-line pt-3"><strong>Private visit.</strong> A buyer asks for a time that suits them, inside your hours. You say yes or offer another time. <Link href="/inspections" className="font-semibold text-action-dark underline">Set your hours</Link></p>
        </section>
    );
}

/** The price guide as a PDF, on the page of the home. */
export function PriceGuide({ id, guide, isNeeded }: { id: number; guide: { name: string; on: string; link: string } | null; isNeeded: boolean }) {
    const form = useForm<{ guide: File | null }>({ guide: null });
    const wrong = (usePage().props.errors as Record<string, string>).guide;
    return (
        <Card title="Price guide">
            {isNeeded && <p className="mb-3 rounded-control bg-warn-soft px-4 py-3">In Victoria a home for sale needs a Statement of Information before it goes online. Add the PDF here.</p>}
            {guide ? <div className="flex items-center gap-3 rounded-control border border-line px-3.5 py-2"><FileText size={20} aria-hidden className="text-bad" /><a href={guide.link} target="_blank" rel="noopener" className="flex min-h-11 min-w-0 flex-1 flex-col justify-center hover:underline"><span className="truncate font-medium">{guide.name}</span><span className="text-sm text-ink-soft">Since {formatDay(guide.on)}</span></a><button type="button" aria-label="Take the price guide off" onClick={() => router.delete(`/listings/${id}/guide`, { preserveScroll: true })} className="grid size-11 place-items-center rounded-control text-ink-soft hover:bg-canvas"><Trash2 size={18} aria-hidden /></button></div> : <p className="text-ink-soft">Buyers see it on the page of the home.</p>}
            <form className="mt-3 space-y-3" onSubmit={(event) => { event.preventDefault(); form.post(`/listings/${id}/guide`, { preserveScroll: true, forceFormData: true, onSuccess: () => form.reset() }); }}>
                <FileField label={guide ? 'Put a new one in its place' : 'Add the PDF'} help="Up to 10 MB." accept="application/pdf" file={form.data.guide} onChange={(file) => form.setData('guide', file)} error={form.errors.guide ?? wrong} />
                {form.data.guide && <Button type="submit" busy={form.processing} busyText={sending(form.progress)} className="w-full">Save</Button>}
            </form>
        </Card>
    );
}

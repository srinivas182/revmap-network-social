import { Link, router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { formatDay } from '@/lib/format';
import { Button } from '@/ui/button';
import { Card } from '@/ui/card';
import { SelectField, TextField } from '@/ui/field';
import { FileField } from '@/ui/file-field';
import { FileText, Trash2 } from '@/ui/icons';
import type { Listing } from './types';

export type SellersOf = { first: number | null; team: Record<string, string>; with: number[]; mayChoose: boolean };
const places = ['Second agent', 'Third agent', 'Fourth agent'];

/** Who sells this home, in order. Each stands on the page of the home with a photo and stars. */
export function Sellers({ id, sellers, isCard = false }: { id: number; sellers: SellersOf; isCard?: boolean }) {
    const [first, setFirst] = useState(sellers.first);
    const [others, setOthers] = useState(sellers.with);
    const [busy, setBusy] = useState(false);
    const team = Object.entries(sellers.team).sort((a, b) => a[1].localeCompare(b[1])).map(([key, name]) => ({ id: Number(key), name }));
    if (team.length < 2 && !(sellers.mayChoose && team.some((one) => one.id !== sellers.first))) return null;
    const isSame = first === sellers.first && others.join() === sellers.with.join();
    const put = (at: number, value: string) => setOthers((value === '' ? others.filter((_, index) => index !== at) : Object.assign([...others], { [at]: Number(value) })).filter((one) => one !== first));
    const free = (mine?: number) => team.filter((one) => one.id === mine || (one.id !== first && !others.includes(one.id))).map((one) => ({ value: String(one.id), label: one.name }));
    const body = (
        <>
            <p className="text-ink-soft">The main agent gets the questions. Everyone stands on the page of the home, in this order.</p>
            <div className="mt-3 grid gap-3">
                {sellers.mayChoose ? <SelectField label="Main agent" options={[...(first !== null && team.some((one) => one.id === first) ? [] : [{ value: '', label: 'Choose one' }]), ...team.map((one) => ({ value: String(one.id), label: one.name }))]} value={first === null ? '' : String(first)} onChange={(event) => { const now = Number(event.target.value); setFirst(now); setOthers(others.filter((one) => one !== now)); }} /> : <p><span className="font-medium">Main agent</span><strong className="block">{(first !== null && sellers.team[first]) || 'Not in the team any more'}</strong></p>}
                {[...others, undefined].slice(0, 3).map((one, at) => (one === undefined && free().length === 0 ? null : <SelectField key={one ?? 'new'} label={places[at] ?? ''} options={[{ value: '', label: one === undefined ? 'Nobody' : 'Take off' }, ...free(one)]} value={one === undefined ? '' : String(one)} onChange={(event) => put(at, event.target.value)} />))}
            </div>
            {!isSame && <Button busy={busy} disabled={first === null} onClick={() => router.put(`/listings/${id}/agents`, { agents: others, first }, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) })} className="mt-3 w-full">Save the agents</Button>}
        </>
    );
    return isCard ? <Card title="Agents of this home">{body}</Card> : <section aria-label="Agents of this home" className="rounded-card border border-line p-4"><h3 className="text-lg font-semibold">Agents of this home</h3>{body}</section>;
}

const minutes = [15, 20, 30, 45, 60].map((one) => ({ value: String(one), label: `${one} minutes` }));

/** Open homes, planned before the home is live. Private visits are asked for by buyers, inside the hours of the agent. */
export function OpenHomes({ listing, zone }: { listing: Listing; zone: string | null }) {
    const form = useForm({ home: listing.id, day: '', start: '10:00', minutes: '30', weeks: '1' });
    const at = (iso: string, more: Intl.DateTimeFormatOptions) => new Intl.DateTimeFormat('en-AU', { ...(zone && { timeZone: zone }), ...more }).format(new Date(iso));
    return (
        <section aria-label="Visits" className="rounded-card border border-line p-4">
            <h3 className="text-lg font-semibold">Visits</h3>
            <p className="mt-1"><strong>Open home.</strong> Everyone sees the time on the page of the home, and can say that they come.</p>
            {listing.visits.length > 0 && <ul className="mt-2 grid gap-2">{listing.visits.map((one) => <li key={one.id} className="flex items-center justify-between gap-3 rounded-control bg-canvas pl-3.5"><span className="font-medium">{at(one.start, { weekday: 'short', day: 'numeric', month: 'short' })}, {at(one.start, { hour: 'numeric', minute: '2-digit' })} to {at(one.end, { hour: 'numeric', minute: '2-digit' })}</span><button type="button" aria-label={`Take off ${at(one.start, { weekday: 'long', day: 'numeric', month: 'long' })}`} onClick={() => router.delete(`/inspections/times/${one.id}`, { preserveScroll: true })} className="grid size-11 place-items-center rounded-control text-ink-soft hover:text-bad"><Trash2 size={18} aria-hidden /></button></li>)}</ul>}
            <form className="mt-3 grid grid-cols-2 items-start gap-3 sm:grid-cols-4" onSubmit={(event) => { event.preventDefault(); form.post('/inspections/times', { preserveScroll: true, onSuccess: () => form.setData('day', '') }); }}>
                <TextField label="Day" type="date" required min={new Date().toLocaleDateString('en-CA')} value={form.data.day} onChange={(event) => form.setData('day', event.target.value)} error={form.errors.day} />
                <TextField label="Starts" type="time" required value={form.data.start} onChange={(event) => form.setData('start', event.target.value)} error={form.errors.start} />
                <SelectField label="For" options={minutes} value={form.data.minutes} onChange={(event) => form.setData('minutes', event.target.value)} />
                <SelectField label="Repeat" options={[{ value: '1', label: 'Once' }, ...[2, 3, 4, 6, 8].map((one) => ({ value: String(one), label: `${one} weeks` }))]} value={form.data.weeks} onChange={(event) => form.setData('weeks', event.target.value)} />
                <Button type="submit" look="line" busy={form.processing} className="col-span-full">Add the open home</Button>
            </form>
            <p className="mt-4 border-t border-line pt-3"><strong>Private visit.</strong> A buyer asks for a time that suits them, inside your hours. You say yes or offer another time. <Link href="/inspections" className="font-semibold text-action-dark underline">Set your hours</Link></p>
        </section>
    );
}

/** The price guide as a PDF, on the page of the home. */
export function PriceGuide({ id, guide, isNeeded }: { id: number; guide: { name: string; on: string; link: string } | null; isNeeded: boolean }) {
    const form = useForm<{ guide: File | null }>({ guide: null });
    return (
        <Card title="Price guide">
            {isNeeded && <p className="mb-3 rounded-control bg-warn-soft px-4 py-3">In Victoria a home for sale needs a Statement of Information, also online. Add the PDF here.</p>}
            {guide ? <div className="flex items-center gap-3 rounded-control border border-line px-3.5 py-2"><FileText size={20} aria-hidden className="text-bad" /><a href={guide.link} target="_blank" rel="noopener" className="flex min-h-11 min-w-0 flex-1 flex-col justify-center hover:underline"><span className="truncate font-medium">{guide.name}</span><span className="text-sm text-ink-soft">Since {formatDay(guide.on)}</span></a><button type="button" aria-label="Take the price guide off" onClick={() => router.delete(`/listings/${id}/guide`, { preserveScroll: true })} className="grid size-11 place-items-center rounded-control text-ink-soft hover:bg-canvas"><Trash2 size={18} aria-hidden /></button></div> : <p className="text-ink-soft">Buyers see it on the page of the home.</p>}
            <form className="mt-3 space-y-3" onSubmit={(event) => { event.preventDefault(); form.post(`/listings/${id}/guide`, { preserveScroll: true, forceFormData: true, onSuccess: () => form.reset() }); }}>
                <FileField label={guide ? 'Put a new one in its place' : 'Add the PDF'} help="Up to 10 MB." accept="application/pdf" file={form.data.guide} onChange={(file) => form.setData('guide', file)} error={form.errors.guide} />
                {form.data.guide && <Button type="submit" busy={form.processing} busyText="Sending" className="w-full">Save</Button>}
            </form>
        </Card>
    );
}

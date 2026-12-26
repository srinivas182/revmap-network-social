import { router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { formatDay } from '@/lib/format';
import { Button } from '@/ui/button';
import { Card } from '@/ui/card';
import { FileField } from '@/ui/file-field';
import { FileText, Trash2 } from '@/ui/icons';

/** Colleagues who sell this home too. Each stands on the page of the home with a photo and stars. */
export function WithAgents({ id, first, team, chosen }: { id: number; first: string | null; team: Record<string, string>; chosen: number[] }) {
    const [picked, setPicked] = useState(chosen);
    const [busy, setBusy] = useState(false);
    const people = Object.entries(team);
    if (people.length === 0) return null;
    const isSame = picked.length === chosen.length && picked.every((one) => chosen.includes(one));
    return (
        <Card title="Agents of this home">
            <p>{first ?? 'The first agent'} gets the questions. Who else sells it?</p>
            <ul className="mt-3 grid max-h-72 gap-2 overflow-y-auto">{people.map(([key, name]) => { const one = Number(key); const on = picked.includes(one); return <li key={key}><label className="flex min-h-11 cursor-pointer items-center gap-3 rounded-control border border-line px-3.5 has-checked:border-action has-checked:bg-action-soft"><input type="checkbox" checked={on} disabled={!on && picked.length >= 3} onChange={() => setPicked(on ? picked.filter((two) => two !== one) : [...picked, one])} className="size-5 accent-action" />{name}</label></li>; })}</ul>
            {!isSame && <Button busy={busy} onClick={() => router.put(`/listings/${id}/agents`, { agents: picked }, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) })} className="mt-3 w-full">Save</Button>}
        </Card>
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

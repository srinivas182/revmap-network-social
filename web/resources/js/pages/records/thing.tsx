import { router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { Button } from '@/ui/button';
import { TextField, Toggle } from '@/ui/field';
import { FileField } from '@/ui/file-field';
import { Camera, FileText, Sparkles } from '@/ui/icons';
import { TextButton } from '@/ui/text-button';
import { LabelReader } from './label';
import { addPhoto, type Choices } from './parts';
import type { Open } from './room';

export function ThingForm({ card, room, open, choices, done }: { card: number; room: number; open: Open; choices: Choices; done: () => void }) {
    const { thing } = open;
    const at = `/property-card/${card}/things`;
    const [label, setLabel] = useState<File | null>(null);
    const [receipt, setReceipt] = useState<File | null>(null);
    const [problem, setProblem] = useState<string>();
    const [busy, setBusy] = useState(false);
    const [read, setRead] = useState(false);
    const [keeps, setKeeps] = useState(false);
    const form = useForm({ name: thing?.name ?? '', brand: thing?.brand ?? '', model: thing?.model ?? '', power: thing?.power ?? '', serial: thing?.serial ?? '', paid: thing?.paid ?? '', bought_on: thing?.bought_on ?? '', warranty_until: thing?.warranty_until ?? '', stays: thing?.stays ?? true, notes: thing?.notes ?? '' });
    const { data } = form;
    const errors = form.errors as Record<string, string | undefined>;
    const keepLabel = async (file: File) => { const answer = await addPhoto(card, file, null, 'label'); if (typeof answer === 'string') setProblem(answer); return typeof answer === 'string' ? null : answer.id; };
    const send = async () => {
        setBusy(true); setProblem(undefined);
        let labelId = thing?.label_id ?? null;
        let receiptId = thing?.receipt_id ?? null;
        if (label && keeps) { const id = await keepLabel(label); if (id === null) { setBusy(false); return; } labelId = id; }
        if (receipt) { const answer = await addPhoto(card, receipt, null, 'receipt'); if (typeof answer === 'string') { setProblem(answer); setBusy(false); return; } receiptId = answer.id; }
        const all = { ...data, room_id: thing?.room ?? room, photo_id: open.photo, spot_x: open.x, spot_y: open.y, label_id: labelId, receipt_id: receiptId };
        const how = { preserveScroll: true, preserveState: true, onSuccess: done, onError: (wrong: Record<string, string>) => form.setError(wrong as never), onFinish: () => setBusy(false) };
        if (thing) router.put(`${at}/${thing.id}`, all, how); else router.post(at, all, how);
    };
    if (label && !read) return <LabelReader card={card} file={label} onBack={() => setLabel(null)} onSkip={() => setRead(true)} onRead={(found) => { form.setData((was) => ({ ...was, name: was.name || found.name, brand: found.brand || was.brand, model: found.model || was.model, power: found.power || was.power })); setRead(true); }} />;
    const text = (key: 'brand' | 'model' | 'serial' | 'notes', words: string, more = {}) => <TextField label={words} value={data[key]} onChange={(event) => form.setData(key, event.target.value)} error={errors[key]} maxLength={60} {...more} />;
    return (
        <form noValidate className="space-y-4" onSubmit={(event) => { event.preventDefault(); void send(); }}>
            {!label && <label className="flex min-h-18 cursor-pointer items-center gap-3.5 rounded-2xl bg-linear-to-r from-[#1b3f6e] to-[#0b6cf0] px-4 py-3 text-white focus-within:ring-4 focus-within:ring-action/40"><Camera size={30} aria-hidden className="shrink-0" /><span className="min-w-0 flex-1"><strong className="block text-lg">Photo of the label</strong><span className="block text-white/90">We can read brand and model for you</span></span><Sparkles size={22} aria-hidden /><input type="file" accept="image/*" className="sr-only" onChange={(event) => { const one = event.target.files?.[0]; if (one) { setRead(false); setLabel(one); } event.target.value = ''; }} /></label>}
            {label && <div role="status" className="rounded-2xl bg-good-soft px-4 py-3"><p>Please check the words below.</p><div className="mt-1 flex items-center justify-between gap-3"><span><strong>Keep the photo of the label</strong><span className="block text-sm">{keeps ? 'Encrypted, with the serial number on it. Only you see it.' : 'We do not keep it.'}</span></span><Toggle label="Keep the photo of the label" on={keeps} onChange={setKeeps} /></div></div>}
            <div><TextField label="What is it?" required maxLength={60} value={data.name} onChange={(event) => form.setData('name', event.target.value)} error={errors.name} placeholder="Such as Oven" />{data.name === '' && <div className="mt-2 flex flex-wrap gap-2">{choices.thing.slice(0, 9).map((one) => <button key={one} type="button" onClick={() => form.setData('name', one)} className="min-h-11 rounded-pill px-4 ring-1 ring-line-strong hover:bg-canvas">{one}</button>)}</div>}</div>
            <div className="grid grid-cols-2 gap-3">{text('brand', 'Brand')}{text('model', 'Model')}</div>
            <fieldset><legend className="font-medium">Runs on</legend><div className="mt-1.5 grid grid-cols-2 gap-2 sm:grid-cols-4">{choices.power.map((one) => <button key={one} type="button" aria-pressed={data.power === one} onClick={() => form.setData('power', data.power === one ? '' : one)} className={`min-h-11 rounded-control font-medium ${data.power === one ? 'bg-action text-white' : 'ring-1 ring-line-strong hover:bg-canvas'}`}>{one}</button>)}</div></fieldset>
            <div className="grid grid-cols-2 gap-3"><TextField label="Paid, $" inputMode="decimal" maxLength={10} value={data.paid} onChange={(event) => form.setData('paid', event.target.value.replace(/[^\d.]/g, ''))} error={errors.paid} /><TextField label="Bought in" type="month" value={data.bought_on} onChange={(event) => form.setData('bought_on', event.target.value)} error={errors.bought_on} /><TextField label="Warranty until" type="month" value={data.warranty_until} onChange={(event) => form.setData('warranty_until', event.target.value)} error={errors.warranty_until} />{text('serial', 'Serial number', { maxLength: 80, autoComplete: 'off' })}</div>
            <FileField label="Receipt" help={thing?.receipt_id ? 'There is one. Choose another to change it. Under 20 MB.' : 'A photo or a PDF, under 20 MB'} file={receipt} onChange={setReceipt} />
            {text('notes', 'Notes', { maxLength: 300 })}
            <div className="flex min-h-12 items-center justify-between gap-3 rounded-2xl bg-canvas px-4"><span><strong>Stays with the home</strong><span className="block text-sm text-ink-soft">If you sell one day</span></span><Toggle label="Stays with the home" on={data.stays} onChange={(on) => form.setData('stays', on)} /></div>
            {problem && <p role="alert" className="font-medium text-bad">{problem}</p>}
            <Button type="submit" busy={busy} className="min-h-13 w-full rounded-2xl">Save</Button>
            {thing && <div className="flex flex-wrap items-center justify-between gap-2"><TextButton className="text-bad" onClick={() => router.delete(`${at}/${thing.id}`, { preserveScroll: true, onSuccess: done })}>Remove it</TextButton></div>}
            <p className="flex items-center justify-center gap-2 text-center text-sm text-ink-soft"><FileText size={15} aria-hidden />Price, serial number and receipt are only for you.</p>
        </form>
    );
}

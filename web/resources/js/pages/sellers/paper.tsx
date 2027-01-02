import { useForm } from '@inertiajs/react';
import { BadgeCheck, Clock3, FileText, X } from '@/ui/icons';
import { Button } from '@/ui/button';
import { Card, Notice } from '@/ui/card';
import { SelectField, TextField } from '@/ui/field';
import { FileField, sending } from '@/ui/file-field';

/** Proof that the home is theirs, for a sale and for a rental. */
export function Paper({ card, proof, relations, signing, rental = false }: { card: number; proof: { status: string; reason: string | null } | null; relations: Record<string, string>; signing: string; rental?: boolean }) {
    const form = useForm<{ relation: string; files: File[]; signed: string; agree: boolean }>({ relation: 'owner', files: [], signed: '', agree: false });
    const errors = form.errors as Record<string, string>;
    if (proof?.status === 'ok') return <Card title="It is yours"><p className="flex items-center gap-2.5"><BadgeCheck size={24} aria-hidden className="shrink-0 text-good" />SRE checked your papers.</p></Card>;
    if (proof?.status === 'waiting') return <Card title="We look at your papers"><p className="flex items-center gap-2.5"><Clock3 size={24} aria-hidden className="shrink-0 text-action-dark" />Usually within one working day. You get an email. You can ask agents now.</p></Card>;
    return (
        <Card title="Show that it is yours">
            {proof?.reason ? <div className="mb-4"><Notice tone="warn">{proof.reason}</Notice></div> : <p className="mb-4">So nobody can {rental ? 'rent out' : 'sell'} a home that is not theirs.</p>}
            <form className="grid grid-cols-1 gap-4" onSubmit={(event) => { event.preventDefault(); form.post(`/sell/cards/${card}/proof`, { preserveScroll: true, forceFormData: true, onSuccess: () => form.reset() }); }}>
                <SelectField label="Who are you?" options={Object.entries(relations).map(([value, label]) => ({ value, label }))} value={form.data.relation} onChange={(event) => form.setData('relation', event.target.value)} error={errors.relation} />
                <FileField label="Add a paper" help="Rates notice, title or land tax notice" file={null} onChange={(file) => file && form.setData('files', [...form.data.files, file].slice(0, 4))} error={errors.files ?? errors['files.0']} />
                {form.data.files.length > 0 && <ul>{form.data.files.map((file, index) => <li key={`${file.name}${index}`} className="flex min-h-11 items-center gap-3"><FileText size={20} aria-hidden className="shrink-0 text-ink-soft" /><span className="min-w-0 flex-1 truncate">{file.name}</span><button type="button" aria-label={`Take away ${file.name}`} onClick={() => form.setData('files', form.data.files.filter((_, at) => at !== index))} className="grid size-11 place-items-center rounded-control hover:bg-canvas"><X size={19} aria-hidden /></button></li>)}</ul>}
                <TextField required label="Type your full name to sign" autoComplete="off" value={form.data.signed} onChange={(event) => form.setData('signed', event.target.value)} error={errors.signed} />
                <label className="flex min-h-11 cursor-pointer items-start gap-3 py-1"><input type="checkbox" checked={form.data.agree} onChange={(event) => form.setData('agree', event.target.checked)} className="mt-0.5 size-6 shrink-0 accent-action" /><span>{signing}</span></label>
                {errors.agree && <p role="alert" className="text-sm font-medium text-bad">{errors.agree}</p>}
                <Button type="submit" busy={form.processing} busyText={sending(form.progress)}>Send to SRE</Button>
                <p className="text-sm text-ink-soft">Locked, seen only by the person who checks, and gone after 30 days.</p>
            </form>
        </Card>
    );
}

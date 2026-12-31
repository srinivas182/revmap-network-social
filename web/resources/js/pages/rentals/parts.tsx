import { router, useForm } from '@inertiajs/react';
import { CircleCheck, FileText, Plus, Trash2 } from '@/ui/icons';
import { useState } from 'react';
import { Button, ButtonLink } from '@/ui/button';
import { Card, Notice } from '@/ui/card';
import { Dialog } from '@/ui/dialog';
import { SelectField, TextField } from '@/ui/field';
import { FileField, sending } from '@/ui/file-field';
import { TextArea } from '@/ui/text-area';
import type { Tone } from '@/ui/tone';

type Person = { name: string; email: string; phone: string };
export type Lived = Person & { address: string; from: string; to: string };
export type FormData = { name: string; born: string; phone: string; address: string; work: { employer: string; address: string; income: string }; other: string; homes: Lived[]; people: Person[] };
type Loose = { name?: string; born?: string; phone?: string; address?: string; email?: string; work?: { employer?: string | null; address?: string | null; income?: number | string | null } | null; other?: string | null; homes?: Partial<Record<keyof Lived, string | null>>[]; people?: Partial<Record<keyof Person, string | null>>[] };
export type PaperKind = 'identity' | 'income';
export type Mine = { form: Loose | null; savedAt: string | null; me: { name: string; email: string; phone: string | null }; papers: { id: number; kind: PaperKind; label: string; name: string }[]; paperKinds: Record<PaperKind, string[]>; most: number; missing: string[] };

export const tones: Record<string, Tone> = { sent: 'info', reading: 'info', short: 'good', offered: 'good', accepted: 'good', declined: 'plain', withdrawn: 'plain', gone: 'plain' };
export const managerWords: Record<string, string> = { sent: 'New', reading: 'Being read', short: 'Short list', offered: 'Offered', accepted: 'Said yes', declined: 'Said no', withdrawn: 'Taken back', gone: 'Home is let' };
export const stepWords: Record<string, string> = { sent: 'Application sent', reading: 'The agent opened it', references: 'The agent asked your referees', short: 'You are on the short list', offered: 'The home is offered to you', accepted: 'You said yes', declined: 'Not this time', withdrawn: 'You took it back', gone: 'The home was let' };
const month = new Intl.DateTimeFormat('en-AU', { month: 'long', year: 'numeric', timeZone: 'UTC' });
const birth = new Intl.DateTimeFormat('en-AU', { day: 'numeric', month: 'long', year: 'numeric', timeZone: 'UTC' });
const plainDate = (value: string) => birth.format(new Date(`${value}T00:00:00Z`));
export const monthWords = (value: string | null | undefined) => (value ? month.format(new Date(`${value}-01T00:00:00Z`)) : 'now');

const start = ({ form, me }: Mine): FormData => ({
    name: form?.name ?? me.name, born: form?.born ?? '', phone: form?.phone ?? me.phone ?? '', address: form?.address ?? '', work: { employer: form?.work?.employer ?? '', address: form?.work?.address ?? '', income: String(form?.work?.income ?? '') }, other: form?.other ?? '',
    homes: (form?.homes ?? []).map((one) => ({ address: one.address ?? '', from: one.from ?? '', to: one.to ?? '', name: one.name ?? '', email: one.email ?? '', phone: one.phone ?? '' })), people: (form?.people ?? []).map((one) => ({ name: one.name ?? '', email: one.email ?? '', phone: one.phone ?? '' })),
});

export function RenterForm({ mine, done }: { mine: Mine; done?: () => void }) {
    const form = useForm<FormData>(start(mine));
    const errors = form.errors as Record<string, string>;
    const set = (change: Partial<FormData>) => form.setData((now) => ({ ...now, ...change }));
    const text = (key: 'name' | 'born' | 'phone' | 'address') => ({ value: form.data[key], error: errors[key], onChange: (event: { target: { value: string } }) => set({ [key]: event.target.value }) });
    const work = (key: 'employer' | 'address' | 'income') => ({ value: form.data.work[key], error: errors[`work.${key}`], onChange: (event: { target: { value: string } }) => set({ work: { ...form.data.work, [key]: key === 'income' ? event.target.value.replace(/\D/g, '').slice(0, 6) : event.target.value } }) });
    const lived = (at: number, key: keyof Lived) => ({ value: form.data.homes[at]?.[key] ?? '', error: errors[`homes.${at}.${key}`], onChange: (event: { target: { value: string } }) => set({ homes: form.data.homes.map((one, index) => (index === at ? { ...one, [key]: event.target.value } : one)) }) });
    const knows = (at: number, key: keyof Person) => ({ value: form.data.people[at]?.[key] ?? '', error: errors[`people.${at}.${key}`], onChange: (event: { target: { value: string } }) => set({ people: form.data.people.map((one, index) => (index === at ? { ...one, [key]: event.target.value } : one)) }) });
    const off = (key: 'homes' | 'people', at: number, label: string) => <Button look="line" className="w-full" aria-label={`Take away ${label}`} onClick={() => set({ [key]: (form.data[key] as unknown[]).filter((_, index) => index !== at) } as Partial<FormData>)}><Trash2 size={17} aria-hidden />Take away</Button>;
    return (
        <form className="grid gap-6" onSubmit={(event) => { event.preventDefault(); form.transform((now) => ({ ...now, work: { employer: now.work.employer || null, address: now.work.address || null, income: now.work.income || null }, other: now.other || null, homes: now.homes.map((one) => ({ ...one, to: one.to || null, name: one.name || null, email: one.email || null, phone: one.phone || null })), people: now.people.map((one) => ({ ...one, email: one.email || null, phone: one.phone || null })) }) as unknown as typeof now); form.put('/renting/form', { preserveScroll: true, onSuccess: done }); }}>
            <fieldset className="grid gap-4"><legend className="mb-2 text-lg font-semibold">About you</legend>
                <div className="grid gap-4 sm:grid-cols-2"><TextField label="Full name" required maxLength={120} autoComplete="name" {...text('name')} /><TextField label="Date of birth" type="date" required autoComplete="bday" {...text('born')} /><TextField label="Phone" type="tel" required autoComplete="tel" {...text('phone')} /><TextField label="Where you live now" required maxLength={200} autoComplete="street-address" {...text('address')} /></div></fieldset>
            <fieldset className="grid gap-4 border-t border-line pt-5"><legend className="float-left mb-2 w-full text-lg font-semibold">How you pay the rent</legend>
                <div className="clear-both grid gap-4 sm:grid-cols-2"><TextField label="Where you work" maxLength={120} {...work('employer')} /><TextField label="What you get each week, after tax ($)" inputMode="numeric" {...work('income')} /></div>
                <TextArea label="Not working, or something else?" rows={2} maxLength={300} placeholder="Such as: a pension, study support, savings, or my own business" value={form.data.other} onChange={(event) => set({ other: event.target.value })} error={errors.other} /></fieldset>
            <fieldset className="grid gap-4 border-t border-line pt-5"><legend className="float-left mb-2 w-full text-lg font-semibold">Where you rented before</legend>
                <p className="clear-both text-ink-soft">The last one is enough. First home? Leave it empty.</p>
                {form.data.homes.map((_, at) => <div key={at} className="grid gap-4 rounded-card border border-line p-4"><TextField label="Address" required maxLength={200} {...lived(at, 'address')} /><div className="grid gap-4 sm:grid-cols-2"><TextField label="From" type="month" required {...lived(at, 'from')} /><TextField label="To" type="month" help="Leave empty if you live there now" {...lived(at, 'to')} /></div><div className="grid gap-4 sm:grid-cols-3"><TextField label="Agent or owner" maxLength={120} {...lived(at, 'name')} /><TextField label="Their email" type="email" {...lived(at, 'email')} /><TextField label="Their phone" type="tel" {...lived(at, 'phone')} /></div>{off('homes', at, `home ${at + 1}`)}</div>)}
                {form.data.homes.length < 4 && <Button look="line" onClick={() => set({ homes: [...form.data.homes, { address: '', from: '', to: '', name: '', email: '', phone: '' }] })}><Plus size={18} aria-hidden />Add a home</Button>}</fieldset>
            <fieldset className="grid gap-4 border-t border-line pt-5"><legend className="float-left mb-2 w-full text-lg font-semibold">People who know you</legend>
                <p className="clear-both text-ink-soft">Not family. Ask them first. The agent can send them three quick questions.</p>
                {form.data.people.map((_, at) => <div key={at} className="grid gap-4 rounded-card border border-line p-4"><div className="grid gap-4 sm:grid-cols-3"><TextField label="Name" required maxLength={120} {...knows(at, 'name')} /><TextField label="Email" type="email" {...knows(at, 'email')} /><TextField label="Phone" type="tel" {...knows(at, 'phone')} /></div>{off('people', at, `person ${at + 1}`)}</div>)}
                {form.data.people.length < 2 && <Button look="line" onClick={() => set({ people: [...form.data.people, { name: '', email: '', phone: '' }] })}><Plus size={18} aria-hidden />Add a person</Button>}</fieldset>
            <Button type="submit" busy={form.processing}>Save my form</Button>
        </form>
    );
}

export function Papers({ papers, paperKinds, most }: Pick<Mine, 'papers' | 'paperKinds' | 'most'>) {
    const [adding, setAdding] = useState<PaperKind | null>(null);
    return (
        <Card title="My papers">
            {(['identity', 'income'] as const).map((kind) => { const some = papers.filter((one) => one.kind === kind); return (
                <section key={kind} className="border-t border-line py-3 first-of-type:border-0 first-of-type:pt-0"><h3 className="font-semibold">{kind === 'identity' ? 'Who you are' : 'How you pay the rent'}</h3>
                    {some.length === 0 ? <p className="text-ink-soft">Nothing yet.</p> : <ul>{some.map((one) => <li key={one.id} className="flex items-center gap-3 py-1"><FileText size={20} aria-hidden className="shrink-0 text-ink-soft" /><a href={`/renting/papers/${one.id}`} className="flex min-h-11 min-w-0 flex-1 items-center wrap-anywhere text-action-dark underline">{one.label}</a><button type="button" aria-label={`Delete ${one.label}`} onClick={() => router.delete(`/renting/papers/${one.id}`, { preserveScroll: true, preserveState: true })} className="grid size-11 place-items-center rounded-control text-ink-soft hover:bg-canvas"><Trash2 size={19} aria-hidden /></button></li>)}</ul>}
                    {some.length < most ? <Button look="line" className="mt-2 w-full" onClick={() => setAdding(kind)}><Plus size={18} aria-hidden />Add a paper</Button> : <p className="mt-1 flex items-center gap-2 text-good"><CircleCheck size={18} aria-hidden />Two are enough. Nobody may ask for more.</p>}
                </section>); })}
            <Dialog title="Add a paper" open={adding !== null} onClose={() => setAdding(null)}>{adding && <AddPaper key={adding} kind={adding} labels={paperKinds[adding]} done={() => setAdding(null)} />}</Dialog>
        </Card>
    );
}

function AddPaper({ kind, labels, done }: { kind: PaperKind; labels: string[]; done: () => void }) {
    const form = useForm<{ kind: PaperKind; label: string; file: File | null }>({ kind, label: labels[0] ?? '', file: null });
    return (
        <form className="grid gap-4" onSubmit={(event) => { event.preventDefault(); form.post('/renting/papers', { forceFormData: true, preserveScroll: true, preserveState: true, onSuccess: done }); }}>
            <SelectField label="What is it?" options={labels.map((one) => ({ value: one, label: one }))} value={form.data.label} onChange={(event) => form.setData('label', event.target.value)} error={form.errors.label} />
            {kind === 'income' && <Notice>Cover what you spend. The agent only needs to see what comes in.</Notice>}
            <FileField label="File" help="PDF or photo, up to 10 MB" file={form.data.file} onChange={(file) => form.setData('file', file)} error={form.errors.file} />
            <Button type="submit" busy={form.processing} busyText={sending(form.progress)} disabled={!form.data.file}>Add</Button>
        </form>
    );
}

/** The form as the agent reads it. Only what the person gave. */
export function Read({ form }: { form: Loose }) {
    const work = form.work;
    const rows = ([['Name', form.name], ['Date of birth', form.born ? plainDate(form.born) : null], ['Phone', form.phone], ['Email', form.email], ['Lives at', form.address], ['Works at', work?.employer], ['Gets each week, after tax', work?.income ? `$${Number(work.income).toLocaleString('en-AU')}` : null], ['Other', form.other]] as const).filter(([, value]) => value);
    return (
        <dl className="grid gap-x-6 gap-y-3 sm:grid-cols-2">
            {rows.map(([label, value]) => <div key={label} className="min-w-0 wrap-anywhere"><dt className="text-ink-soft">{label}</dt><dd className="font-medium">{value}</dd></div>)}
            {(form.homes ?? []).map((one, at) => <div key={`home-${at}`} className="min-w-0 wrap-anywhere sm:col-span-2"><dt className="text-ink-soft">Rented, {monthWords(one.from)} to {monthWords(one.to)}</dt><dd className="font-medium">{one.address}<span className="block font-normal">{[one.name, one.email, one.phone].filter(Boolean).join(', ')}</span></dd></div>)}
            {(form.people ?? []).map((one, at) => <div key={`person-${at}`} className="min-w-0 wrap-anywhere"><dt className="text-ink-soft">Knows them</dt><dd className="font-medium">{one.name}<span className="block font-normal">{[one.email, one.phone].filter(Boolean).join(', ')}</span></dd></div>)}
        </dl>
    );
}

export const FileLink = ({ href, label }: { href: string; label: string }) => <ButtonLink look="line" plain href={href} className="w-full"><FileText size={18} aria-hidden />{label}</ButtonLink>;

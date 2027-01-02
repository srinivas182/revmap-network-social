import { usePage } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';
import { sendForm } from '@/lib/post-json';
import { Button } from '@/ui/button';
import { Dialog } from '@/ui/dialog';
import { TextField } from '@/ui/field';
import { Check } from '@/ui/icons';
import { TextArea } from '@/ui/text-area';
import { roleLine } from './sre-role';

export type OwnerOf = { id: number; name: string; host: string };

/** A question to the owner of a stay. It never goes to SRE, and nobody needs an account. */
export function OwnerForm({ stay, words = '', done }: { stay: OwnerOf; words?: string; done: () => void }) {
    const user = (usePage().props as unknown as { auth: { user: { email: string } | null } }).auth.user;
    const [form, setForm] = useState({ words: words.slice(0, 500), name: '', email: '', company_url: '' });
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [state, setState] = useState<'new' | 'busy' | 'sent'>('new');
    const send = async (event: FormEvent) => {
        event.preventDefault();
        setState('busy');
        const answer = await sendForm(`/stays/${stay.id}/ask`, user ? { words: form.words, company_url: form.company_url } : form);
        setErrors(answer.ok ? {} : answer.errors);
        setState(answer.ok ? 'sent' : 'new');
    };
    const text = (key: 'name' | 'email') => ({ value: form[key], error: errors[key], onChange: (event: { target: { value: string } }) => setForm({ ...form, [key]: event.target.value }) });
    if (state === 'sent') return <div role="status" className="py-4 text-center"><span aria-hidden className="mx-auto grid size-14 place-items-center rounded-pill bg-good-soft text-good"><Check size={30} /></span><p className="mt-3 text-xl font-bold">{stay.host} has your question</p><p className="mt-1 text-ink-soft">{user ? 'The answer comes under your bell, and by email.' : `The answer comes to ${form.email}.`}</p><Button className="mt-5 w-full" onClick={done}>Done</Button></div>;
    return (
        <form onSubmit={send} noValidate className="space-y-4">
            <p className="text-ink-soft">About {stay.name}. {roleLine}</p>
            <TextArea label="Your question" required rows={3} maxLength={500} value={form.words} onChange={(event) => setForm({ ...form, words: event.target.value })} error={errors.words} />
            {!user && <div className="grid gap-4 sm:grid-cols-2"><TextField label="Name" required autoComplete="name" maxLength={80} {...text('name')} /><TextField label="Email" type="email" required autoComplete="email" {...text('email')} /></div>}
            <div aria-hidden className="absolute -left-[9999px]"><label>Leave this empty<input tabIndex={-1} autoComplete="off" value={form.company_url} onChange={(event) => setForm({ ...form, company_url: event.target.value })} /></label></div>
            <p className="text-sm text-ink-soft">{stay.host} sees your first name and your question, not your email. The answer may stand on the page for others, without your name.</p>
            {errors.form && <p role="alert" className="font-medium text-bad">{errors.form}</p>}
            <Button type="submit" busy={state === 'busy'} busyText="Sending" className="min-h-13 w-full">Send to {stay.host}</Button>
        </form>
    );
}

export const OwnerDialog = ({ stay, words, open, onClose }: { stay: OwnerOf; words?: string; open: boolean; onClose: () => void }) => <Dialog title={`Ask ${stay.host}, the owner`} open={open} onClose={onClose}><OwnerForm stay={stay} words={words} done={onClose} /></Dialog>;

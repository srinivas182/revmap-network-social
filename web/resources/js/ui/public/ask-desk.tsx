import { Link, useForm, usePage } from '@inertiajs/react';
import { Check } from '@/ui/icons';
import { useEffect, useState } from 'react';
import { Button } from '@/ui/button';
import { SelectField, TextField } from '@/ui/field';
import { FileField } from '@/ui/file-field';
import { TextArea } from '@/ui/text-area';

type Topic = { key: string; label: string };
type Article = { slug: string; title: string };

/** One form to reach a person at SRE, from the help page and from the assistant. */
export function AskDesk({ topics: given, title: start = '', inStays = false, toOwner, done }: { topics?: Topic[]; title?: string; inStays?: boolean; /** On the page of a stay: the question goes to the owner, with these words. */ toOwner?: (words: string) => void; done: () => void }) {
    const [topics, setTopics] = useState(given ?? []);
    const user = (usePage().props as unknown as { auth: { user: { name: string } | null } }).auth.user;
    const form = useForm<{ name: string; email: string; topic: string; title: string; words: string; files: File[]; company_url: string }>({ name: '', email: '', topic: '', title: start.slice(0, 120), words: '', files: [], company_url: '' });
    const [found, setFound] = useState<Article[]>([]);
    const [sent, setSent] = useState(false);
    const title = form.data.title;
    useEffect(() => {
        if (given) return;
        void fetch('/help/find?q=', { headers: { Accept: 'application/json' } }).then(async (answer) => answer.ok && setTopics(((await answer.json()) as { topics: Topic[] }).topics)).catch(() => undefined);
    }, [given]);
    useEffect(() => {
        const stop = new AbortController();
        const timer = setTimeout(() => {
            if (title.trim().length < 5) { setFound([]); return; }
            fetch(`/help/find?q=${encodeURIComponent(title)}`, { headers: { Accept: 'application/json' }, signal: stop.signal }).then(async (answer) => answer.ok && setFound(((await answer.json()) as { articles: Article[] }).articles)).catch(() => undefined);
        }, 400);
        return () => { clearTimeout(timer); stop.abort(); };
    }, [title]);
    if (sent) return <div role="status" className="py-4 text-center"><span aria-hidden className="mx-auto grid size-14 place-items-center rounded-pill bg-good-soft text-good"><Check size={30} /></span><p className="mt-3 text-xl font-bold">Sent</p><p className="mt-1 text-ink-soft">We answer by email at {form.data.email}.</p><Button className="mt-5 w-full" onClick={done}>Done</Button></div>;
    return (
        <form noValidate className="space-y-4" onSubmit={(event) => { event.preventDefault(); form.post('/help/ask', { preserveScroll: true, onSuccess: () => setSent(true) }); }}>
            <SelectField label="What is it about?" required value={form.data.topic} onChange={(event) => { if (event.target.value === 'owner') toOwner?.(form.data.title); else form.setData('topic', event.target.value); }} error={form.errors.topic} options={[{ value: '', label: 'Choose one' }, ...(toOwner ? [{ value: 'owner', label: 'Question for the owner' }] : []), ...topics.filter((one) => !inStays || one.key !== 'agents').map((one) => ({ value: one.key, label: one.label }))]} />
            {inStays && <p className="rounded-control bg-stay-soft px-4 py-3">SRE only advertises properties. We cannot answer for a property or its owner, and we are not an insurer or the police.</p>}
            <TextField label="In a few words" required maxLength={120} value={title} onChange={(event) => form.setData('title', event.target.value)} error={form.errors.title} />
            {found.length > 0 && <div role="status" className="rounded-control bg-action-soft px-4 py-3"><p className="font-semibold">This may answer it now</p><ul>{found.map((one) => <li key={one.slug}><Link href={`/help/${one.slug}`} className="flex min-h-11 items-center font-medium text-action-dark underline">{one.title}</Link></li>)}</ul></div>}
            <TextArea label="What happened?" required rows={4} maxLength={4000} help="Never send a password, a code or a card number." value={form.data.words} onChange={(event) => form.setData('words', event.target.value)} error={form.errors.words} />
            {!user && <div className="grid gap-4 sm:grid-cols-2"><TextField label="Name" required autoComplete="name" value={form.data.name} onChange={(event) => form.setData('name', event.target.value)} error={form.errors.name} /><TextField label="Email" type="email" required autoComplete="email" value={form.data.email} onChange={(event) => form.setData('email', event.target.value)} error={form.errors.email} /></div>}
            <FileField label="Add a picture" help="A screenshot helps. Up to 10 MB." accept="image/jpeg,image/png,image/webp,.pdf" file={form.data.files[0] ?? null} onChange={(file) => form.setData('files', file ? [file] : [])} error={(form.errors as Record<string, string>)['files.0'] ?? form.errors.files} />
            <div aria-hidden className="absolute -left-[9999px]"><label>Leave this empty<input tabIndex={-1} autoComplete="off" value={form.data.company_url} onChange={(event) => form.setData('company_url', event.target.value)} /></label></div>
            <Button type="submit" busy={form.processing} busyText="Sending" className="min-h-13 w-full">Send</Button>
        </form>
    );
}

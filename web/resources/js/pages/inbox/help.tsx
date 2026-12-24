import { Link, router, useForm, usePage } from '@inertiajs/react';
import { Check, ChevronRight, LifeBuoy, Search } from 'lucide-react';
import { useEffect, useState } from 'react';
import { Button } from '@/ui/button';
import { Dialog } from '@/ui/dialog';
import { SelectField, TextField } from '@/ui/field';
import { FileField } from '@/ui/file-field';
import { SiteShell } from '@/ui/public/site-shell';
import { TextArea } from '@/ui/text-area';

export type Article = { slug: string; title: string; topic: string; start: string };
type Props = { search: string; articles: Article[]; topics: { key: string; label: string }[] };

export default function Help({ search, articles, topics }: Props) {
    const [asking, setAsking] = useState(false);
    const groups = search ? [] : topics.map((one) => ({ ...one, articles: articles.filter((article) => article.topic === one.key) })).filter((one) => one.articles.length > 0);
    return (
        <SiteShell title="Help">
            <section className="bg-action-soft px-4 py-9 md:py-14"><div className="mx-auto max-w-3xl text-center"><h1 className="text-3xl font-bold sm:text-4xl">How can we help?</h1>
                <form role="search" onSubmit={(event) => { event.preventDefault(); const words = String(new FormData(event.currentTarget).get('q') ?? '').trim(); router.get('/help', words ? { q: words } : {}); }} className="relative mt-5"><input name="q" type="search" aria-label="Search help" placeholder="Such as: I did not get my code" defaultValue={search} className="min-h-14 w-full rounded-pill border border-line-strong bg-surface pr-16 pl-6 text-lg" /><button type="submit" aria-label="Search" className="absolute inset-y-1 right-1 grid w-12 place-items-center rounded-pill bg-search text-white"><Search size={21} aria-hidden /></button></form>
            </div></section>
            <div className="mx-auto max-w-5xl px-4 py-8 md:py-12">
                {search && <><h2 className="text-xl font-bold">{articles.length === 0 ? `Nothing found for “${search}”` : `Answers for “${search}”`}</h2><Link href="/help" className="inline-flex min-h-11 items-center font-medium text-action-dark hover:underline">See all help</Link><ul className="mt-2 grid gap-3">{articles.map((one) => <Line key={one.slug} one={one} />)}</ul></>}
                <div className="grid gap-x-8 gap-y-8 md:grid-cols-2">{groups.map((group) => <section key={group.key}><h2 className="mb-2 text-xl font-bold">{group.label}</h2><ul>{group.articles.map((one) => <li key={one.slug} className="border-t border-line first:border-0"><Link href={`/help/${one.slug}`} className="flex min-h-13 items-center justify-between gap-3 py-2 text-lg hover:text-action-dark">{one.title}<ChevronRight size={20} aria-hidden className="shrink-0 text-ink-soft" /></Link></li>)}</ul></section>)}</div>
                <div className="mt-10 flex flex-col items-center gap-4 rounded-card border border-line bg-canvas px-5 py-7 text-center"><LifeBuoy size={34} aria-hidden className="text-action-dark" /><div><h2 className="text-xl font-bold">Did not find it?</h2><p className="text-ink-soft">A person at SRE reads it and answers you.</p></div><Button className="min-h-13 px-8" onClick={() => setAsking(true)}>Ask SRE</Button></div>
            </div>
            <Dialog title="Ask SRE" open={asking} onClose={() => setAsking(false)}><Ask topics={topics} done={() => setAsking(false)} /></Dialog>
        </SiteShell>
    );
}

const Line = ({ one }: { one: Article }) => <li><Link href={`/help/${one.slug}`} className="block rounded-card border border-line px-5 py-4 hover:border-action"><strong className="block text-lg font-semibold">{one.title}</strong><span className="mt-0.5 block text-ink-soft">{one.start}</span></Link></li>;

function Ask({ topics, done }: { topics: Props['topics']; done: () => void }) {
    const user = (usePage().props as unknown as { auth: { user: { name: string } | null } }).auth.user;
    const form = useForm<{ name: string; email: string; topic: string; title: string; words: string; files: File[]; company_url: string }>({ name: '', email: '', topic: '', title: '', words: '', files: [], company_url: '' });
    const [found, setFound] = useState<Article[]>([]);
    const [sent, setSent] = useState(false);
    const title = form.data.title;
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
        <form noValidate className="max-h-[74dvh] space-y-4 overflow-y-auto px-1 pb-1" onSubmit={(event) => { event.preventDefault(); form.post('/help/ask', { preserveScroll: true, onSuccess: () => setSent(true) }); }}>
            <SelectField label="What is it about?" required value={form.data.topic} onChange={(event) => form.setData('topic', event.target.value)} error={form.errors.topic} options={[{ value: '', label: 'Choose one' }, ...topics.map((one) => ({ value: one.key, label: one.label }))]} />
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

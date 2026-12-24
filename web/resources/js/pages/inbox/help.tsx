import { Link, router } from '@inertiajs/react';
import { ChevronRight, LifeBuoy, Search } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/ui/button';
import { Dialog } from '@/ui/dialog';
import { AskDesk } from '@/ui/public/ask-desk';
import { SiteShell } from '@/ui/public/site-shell';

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
            <Dialog title="Ask SRE" open={asking} onClose={() => setAsking(false)}><AskDesk topics={topics} done={() => setAsking(false)} /></Dialog>
        </SiteShell>
    );
}

const Line = ({ one }: { one: Article }) => <li><Link href={`/help/${one.slug}`} className="block rounded-card border border-line px-5 py-4 hover:border-action"><strong className="block text-lg font-semibold">{one.title}</strong><span className="mt-0.5 block text-ink-soft">{one.start}</span></Link></li>;

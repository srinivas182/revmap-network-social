import { Link } from '@inertiajs/react';
import { ArrowLeft, ThumbsDown, ThumbsUp } from '@/ui/icons';
import { useState } from 'react';
import { postJson } from '@/lib/post-json';
import { Button, ButtonLink } from '@/ui/button';
import { SiteShell } from '@/ui/public/site-shell';
import { Words } from '@/ui/public/words';
import type { Article } from './help';

export default function HelpArticle({ article, more }: { article: { slug: string; title: string; topic: string | null; html: string }; more: Article[] }) {
    const [voted, setVoted] = useState<boolean | null>(null);
    const vote = (good: boolean) => { setVoted(good); void postJson(`/help/${article.slug}/vote`, { good }); };
    return (
        <SiteShell title={article.title}>
            <div className="mx-auto max-w-3xl px-4 py-7 text-base md:py-12 lg:text-lg">
                <Link href="/help" className="inline-flex min-h-11 items-center gap-2 font-medium text-action-dark hover:underline"><ArrowLeft size={18} aria-hidden />All help</Link>
                <h1 className="mt-1 text-3xl font-bold sm:text-4xl">{article.title}</h1>
                <Words html={article.html} />
                <div role="status" className="mt-9 rounded-card border border-line bg-canvas p-5 text-center">{voted === null ? <><p className="mb-3 font-semibold">Did this help you?</p><div className="mx-auto grid max-w-xs grid-cols-2 gap-2.5"><Button look="line" onClick={() => vote(true)}><ThumbsUp size={19} aria-hidden />Yes</Button><Button look="line" onClick={() => vote(false)}><ThumbsDown size={19} aria-hidden />No</Button></div></> : voted ? <p className="font-semibold">Good to hear. Thank you.</p> : <><p className="mb-3 font-semibold">Sorry. Tell us what is missing.</p><ButtonLink href="/help">Ask SRE</ButtonLink></>}</div>
                {more.length > 0 && <section className="mt-9"><h2 className="mb-1 text-xl font-bold">More about {article.topic?.toLowerCase()}</h2><ul>{more.map((one) => <li key={one.slug}><Link href={`/help/${one.slug}`} className="flex min-h-11 items-center font-medium text-action-dark hover:underline">{one.title}</Link></li>)}</ul></section>}
            </div>
        </SiteShell>
    );
}

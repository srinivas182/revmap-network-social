import { useState } from 'react';
import { formatDateTime } from '@/lib/format';
import { AskDesk } from '@/ui/public/ask-desk';
import { SiteShell, wide } from '@/ui/public/site-shell';
import { Words } from '@/ui/public/words';

export default function Page({ title, html, changedAt, asks }: { title: string; html: string; changedAt: string | null; asks: boolean }) {
    const [round, setRound] = useState(0);
    return (
        <SiteShell title={title}><article className={`${wide} py-10 text-lg md:py-14`}><div className="mx-auto max-w-3xl">
            <h1 className="text-3xl font-bold sm:text-4xl">{title}</h1>{changedAt && <p className="mt-1 text-ink-soft">Last changed {formatDateTime(changedAt)}</p>}<Words html={html} />
            {asks && <section aria-label="Write to us" className="mt-8 rounded-card border border-line bg-surface p-5 text-base sm:p-7"><h2 className="mb-4 text-2xl font-bold">Write to us</h2><AskDesk key={round} done={() => setRound(round + 1)} /></section>}
        </div></article></SiteShell>
    );
}

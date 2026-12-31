import { useState } from 'react';
import { formatDateTime } from '@/lib/format';
import { AskDesk } from '@/ui/public/ask-desk';
import { SiteShell, wide } from '@/ui/public/site-shell';
import { ChevronDown } from '@/ui/icons';
import { Words } from '@/ui/public/words';

export default function Page({ title, html, changedAt, asks, folds = false }: { title: string; html: string; changedAt: string | null; asks: boolean; folds?: boolean }) {
    const [round, setRound] = useState(0);
    return (
        <SiteShell title={title}><article className={`${wide} py-10 text-base md:py-14 lg:text-lg`}><div className="mx-auto max-w-3xl">
            <h1 className="text-3xl font-bold sm:text-4xl">{title}</h1>{changedAt && <p className="mt-1 text-ink-soft">Last changed {formatDateTime(changedAt)}</p>}{folds ? <Questions html={html} /> : <Words html={html} />}
            {asks && <section aria-label="Write to us" className="mt-8 rounded-card border border-line bg-surface p-5 text-base sm:p-7"><h2 className="mb-4 text-2xl font-bold">Write to us</h2><AskDesk key={round} done={() => setRound(round + 1)} /></section>}
        </div></article></SiteShell>
    );
}

/** Each question opens with a press. The words still come from Admin: a second heading is a group, a third one is a question. */
function Questions({ html }: { html: string }) {
    const [start = '', ...groups] = html.split(/(?=<h2)/);
    const all = (start.includes('<h3') ? [start, ...groups] : groups).map((group) => {
        const [head = '', ...rest] = group.split(/(?=<h3)/);
        return { head, items: rest.map((one) => { const end = one.indexOf('</h3>'); return { question: one.slice(one.indexOf('>') + 1, end), answer: one.slice(end + 5) }; }) };
    });
    return (
        <div className="mt-6 grid gap-6 [&_h2]:mt-0!">
            {!start.includes('<h3') && start.trim() !== '' && <Words html={start} />}
            {all.map((group, at) => <section key={at}>
                <Words html={group.head} />
                {group.items.length > 0 && <div className="mt-3 divide-y divide-line overflow-hidden rounded-card border border-line bg-surface">{group.items.map((one) => (
                    <details key={one.question} className="group">
                        <summary className="flex min-h-14 cursor-pointer list-none items-center justify-between gap-4 px-4 py-3 font-semibold hover:bg-canvas sm:px-5 [&::-webkit-details-marker]:hidden"><Words html={one.question} /><ChevronDown size={20} aria-hidden className="shrink-0 text-action transition-transform group-open:rotate-180" /></summary>
                        <div className="px-4 pb-4 text-base sm:px-5 lg:text-lg [&_p:first-child]:mt-0"><Words html={one.answer} /></div>
                    </details>
                ))}</div>}
            </section>)}
        </div>
    );
}

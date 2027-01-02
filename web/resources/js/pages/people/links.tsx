import { ExternalLink, Search, Sparkles } from '@/ui/icons';
import { useState } from 'react';
import { postJson } from '@/lib/post-json';
import { Notice } from '@/ui/card';

export type AgentLink = { key: string; label: string; url: string | null; host: string | null };
type Found = { found: boolean; name: string | null; trading: string | null; status: string | null; state: string | null; kind: string | null; sources: { title: string; url: string }[] };

const spaced = (abn: string) => abn.replace(/^(\d{2})(\d{3})(\d{3})(\d{3})$/, '$1 $2 $3 $4');
const box = 'inline-flex min-h-11 items-center justify-center gap-2 rounded-control border border-line-strong px-4 font-semibold hover:bg-canvas disabled:opacity-60';

/** The pages that the agent gave. The website stands beside each one, so nobody opens a wrong site by mistake. */
export function LinkList({ links, keeper, needsPortal = true }: { links: AgentLink[]; keeper: [string, string] | null; needsPortal?: boolean }) {
    return (
        <ul>{links.map((one) => (
            <li key={one.key} className="border-t border-line py-3 first:border-0 first:pt-0 last:pb-0">
                <p className="text-ink-soft">{one.label}</p>
                {one.url ? <a href={one.url} target="_blank" rel="noopener noreferrer nofollow" className="inline-flex min-h-11 max-w-full items-center gap-2 font-semibold text-action-dark hover:underline"><ExternalLink size={17} aria-hidden className="shrink-0" /><span className="min-w-0 wrap-anywhere">{one.host}</span><span className="sr-only">, opens in a new tab</span></a>
                    : <p className="font-medium text-warn">{one.key === 'portal_link' && !needsPortal ? 'Not needed for this role' : 'Not given. Ask for it.'}</p>}
                {one.key === 'register_link' && keeper && one.url !== keeper[1] && <a href={keeper[1]} target="_blank" rel="noopener noreferrer" className="flex min-h-11 items-center gap-2 text-action-dark hover:underline"><Search size={16} aria-hidden className="shrink-0" />Search the register yourself: {keeper[0]}</a>}
            </li>
        ))}</ul>
    );
}

/** Ways to look up an ABN by hand. AI gets the number only, and its answer is a hint. */
export function AbnHelp({ abn, ai }: { abn: string; /** The address that asks AI, or null without AI. */ ai: string | null }) {
    const [found, setFound] = useState<Found | 'wrong' | null>(null);
    const [busy, setBusy] = useState(false);
    const ask = async () => { if (!ai) return; setBusy(true); setFound((await postJson<Found>(ai)) ?? 'wrong'); setBusy(false); };
    return (
        <div>
            <div className="grid gap-2.5 sm:flex sm:flex-wrap">
                <a href={`https://abr.business.gov.au/ABN/View?id=${abn}`} target="_blank" rel="noopener noreferrer" className={box}><ExternalLink size={17} aria-hidden />Open ABN Lookup</a>
                <a href={`https://www.google.com/search?q=${encodeURIComponent(`ABN "${spaced(abn)}"`)}`} target="_blank" rel="noopener noreferrer" className={box}><Search size={17} aria-hidden />Search Google</a>
                {ai && <button type="button" disabled={busy} onClick={() => void ask()} className={box}><Sparkles size={17} aria-hidden />{busy ? 'AI is searching' : 'Ask AI'}</button>}
            </div>
            <div aria-live="polite">{found !== null && <div className="mt-3">{found === 'wrong' ? <Notice tone="warn">AI did not answer. Use ABN Lookup or Google.</Notice> : !found.found ? <Notice tone="warn">AI found no page with this ABN. Open ABN Lookup to be sure.</Notice> : (
                <Notice><strong className="block">AI found: {found.name}</strong>{[found.trading && `Known as ${found.trading}`, found.status, found.kind, found.state].filter(Boolean).join('. ')}.
                    <span className="mt-2 block">Found on:</span><ul>{found.sources.map((one) => <li key={one.url}><a href={one.url} target="_blank" rel="noopener noreferrer nofollow" className="inline-flex min-h-11 items-center underline wrap-anywhere">{one.title}</a></li>)}</ul>
                    <span className="mt-1 block font-medium">AI can be wrong. Compare it with ABN Lookup before you approve.</span></Notice>
            )}</div>}</div>
        </div>
    );
}

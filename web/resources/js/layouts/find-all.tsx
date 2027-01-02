import { Link } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { ChevronRight, Search } from '@/ui/icons';
import { fits, type Item } from '@/lib/menu';
import { Dialog } from '@/ui/dialog';

type Part = { label: string; lines: { title: string; detail: string; href: string }[] };

/** For SRE: one search for pages, people, homes and everything else. */
export function FindAll({ menu }: { menu: Item[] }) {
    const [open, setOpen] = useState(false);
    return (
        <>
            <button type="button" aria-label="Search everything" onClick={() => setOpen(true)} className="flex min-h-11 min-w-11 shrink-0 items-center justify-center gap-2 rounded-control hover:bg-canvas xl:min-w-64 xl:justify-start xl:border xl:border-line-strong xl:px-3 xl:text-ink-soft"><Search size={21} aria-hidden /><span aria-hidden className="max-xl:hidden">Search everything</span></button>
            <Dialog title="Search everything" open={open} onClose={() => setOpen(false)}><Inside menu={menu} close={() => setOpen(false)} /></Dialog>
        </>
    );
}

/** A page with this in its name comes before one that is only called like it. */
const named = (item: Item, words: string) => item.label.toLowerCase().includes(words.toLowerCase());

/** The window opens first, and then the cursor stands in the field. */
const startHere = (field: HTMLInputElement | null) => { if (field) requestAnimationFrame(() => field.focus()); };

function Inside({ menu, close }: { menu: Item[]; close: () => void }) {
    const [words, setWords] = useState('');
    const [answer, setAnswer] = useState<{ words: string; parts: Part[] | null }>({ words: '', parts: [] });
    const asked = words.trim();
    useEffect(() => {
        if (asked.length < 2) return;
        const stop = new AbortController();
        const wait = window.setTimeout(async () => {
            const got = await fetch(`/admin/find?q=${encodeURIComponent(asked)}`, { headers: { Accept: 'application/json' }, signal: stop.signal }).catch(() => null);
            if (!stop.signal.aborted) setAnswer({ words: asked, parts: got?.ok ? ((await got.json()) as { parts: Part[] }).parts : null });
        }, 250);
        return () => { window.clearTimeout(wait); stop.abort(); };
    }, [asked]);
    const isReady = answer.words === asked;
    const pages: Part[] = asked === '' ? [] : [{ label: 'Pages', lines: menu.filter((item) => fits(item, asked)).sort((a, b) => Number(named(b, asked)) - Number(named(a, asked))).slice(0, 6).map((item) => ({ title: item.label, detail: '', href: item.href })) }].filter((part) => part.lines.length > 0);
    // The last answer stays until the next one is here, so the list does not jump.
    const parts = [...pages, ...(asked.length < 2 ? [] : (answer.parts ?? []))];
    return (
        <>
            <label className="relative block"><span className="sr-only">Search everything</span><Search size={19} aria-hidden className="pointer-events-none absolute top-1/2 left-3.5 -translate-y-1/2 text-ink-soft" /><input ref={startHere} type="search" autoComplete="off" data-lpignore="true" value={words} maxLength={80} onChange={(event) => setWords(event.target.value)} placeholder="Name, email, address or invoice" className="min-h-12 w-full rounded-control border border-line-strong bg-surface pr-3 pl-11" /></label>
            <div aria-live="polite" className="min-h-64 pt-3">
                {asked.length < 2 && parts.length === 0 && <p className="text-ink-soft">Type two letters or more. You find pages, people, agencies, homes, stays, groups, invoices and questions.</p>}
                {asked.length > 1 && isReady && answer.parts === null && <p role="alert" className="pb-2 font-medium text-bad">The search did not answer. Type one more letter to try again.</p>}
                {asked.length > 1 && isReady && answer.parts !== null && parts.length === 0 && <p>Nothing found. Try a part of the name.</p>}
                {asked.length > 1 && !isReady && parts.length === 0 && <p className="text-ink-soft">Searching…</p>}
                {parts.map((part) => <section key={part.label} className="pb-3"><h3 className="pb-1 text-sm font-semibold text-ink-soft">{part.label}</h3><ul>{part.lines.map((line, at) => <li key={`${line.href}-${at}`} className="border-t border-line"><Link href={line.href} onClick={close} className="flex min-h-13 items-center gap-3 py-2 hover:text-action-dark"><span className="min-w-0 flex-1"><strong className="block font-semibold wrap-anywhere">{line.title}</strong>{line.detail !== '' && <span className="block text-sm wrap-anywhere text-ink-soft">{line.detail}</span>}</span><ChevronRight size={19} aria-hidden className="shrink-0 text-ink-soft" /></Link></li>)}</ul></section>)}
            </div>
        </>
    );
}

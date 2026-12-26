import { Link } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import type { Card as Home } from '@/pages/search/types';
import { Badge, Card, Empty } from '@/ui/card';
import { ChevronRight, Search, X } from '@/ui/icons';
import { QuickShare } from './networks';

export type Page = { homes: Home[]; more: boolean };
const ask = (query: Record<string, string>): Promise<Page | null> => fetch(`/share/find?${new URLSearchParams(query).toString()}`, { headers: { Accept: 'application/json' } }).then((one) => (one.ok ? (one.json() as Promise<Page>) : null)).catch(() => null);

/** One look for a home on every part of the page: the picture, what it is, and one press to share it. */
export function HomeCard({ home, tag, note, body, onMore }: { home: Home; tag?: string; note?: string; body?: Record<string, string>; onMore: () => void }) {
    const label = tag ?? (home.status === 'active' ? null : home.statusLabel);
    return (
        <li className="flex flex-col overflow-hidden rounded-card border border-line bg-surface transition hover:border-action hover:shadow-lg">
            <Link href={`/property/${home.slug}`} className="relative block">{home.photos[0] ? <img src={home.photos[0]} alt="" loading="lazy" className="aspect-3/2 w-full bg-canvas object-cover" /> : <span className="grid aspect-3/2 place-items-center bg-canvas text-ink-soft">Photos coming soon</span>}{label && <span className="absolute top-2.5 left-2.5 rounded-control bg-action px-2.5 py-1 text-sm font-semibold text-white">{label}</span>}{home.bonus ? <span className="absolute right-2.5 bottom-2.5"><Badge tone="good">{`SNB: $${home.bonus.toLocaleString('en-AU')}`}</Badge></span> : null}</Link>
            <div className="flex flex-1 flex-col p-3"><p className="font-bold">{note ?? home.price}</p><p className="line-clamp-2 flex-1 text-ink-soft">{home.address}</p><p className="mt-0.5 text-sm text-ink-soft">Property No. {home.id}</p><div className="mt-2.5"><QuickShare src={`/share/${home.id}`} body={body} title={home.address} name={`home-${home.id}`} onMore={onMore} /></div></div>
        </li>
    );
}

export const grid = 'grid gap-3 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4';

/** Seven homes, and a place to see the next twelve. */
export function HomeList({ title, note, first, query, empty, onOpen }: { title: string; note?: string; first: Page; query: Record<string, string>; empty: string; onOpen: (id: number) => void }) {
    const [page, setPage] = useState(first);
    const [busy, setBusy] = useState(false);
    const more = async () => { setBusy(true); const next = await ask({ ...query, after: String(page.homes.length) }); setBusy(false); if (next) setPage((was) => ({ homes: [...was.homes, ...next.homes.filter((one) => !was.homes.some((old) => old.id === one.id))], more: next.more })); };
    return (
        <Card title={title} note={note}>{page.homes.length === 0 ? <Empty title={query.q ? 'No home fits these words' : 'No homes yet'}>{empty}</Empty> : <ul className={grid}>
            {page.homes.map((home) => <HomeCard key={home.id} home={home} onMore={() => onOpen(home.id)} />)}
            {page.more && <li className="grid"><button type="button" aria-busy={busy} onClick={() => void more()} className="grid min-h-24 place-content-center justify-items-center gap-2 rounded-card border-2 border-dashed border-line-strong font-semibold text-action-dark transition hover:border-action hover:bg-action-soft"><span aria-hidden className="grid size-11 place-items-center rounded-pill bg-action text-white"><ChevronRight size={20} /></span>{busy ? 'Opening' : 'Show more homes'}</button></li>}
        </ul>}</Card>
    );
}

/** Finds any home on the site while someone types. */
export function FindHome({ onOpen, onFind }: { onOpen: (id: number) => void; onFind: (isFinding: boolean) => void }) {
    const [text, setText] = useState('');
    const [found, setFound] = useState<{ words: string; page: Page | null } | null>(null);
    const last = useRef('');
    const words = text.trim();
    const isLong = words.length > 1 || /^\d$/.test(words);
    useEffect(() => {
        last.current = words;
        onFind(isLong);
        if (!isLong) return;
        const timer = setTimeout(() => void ask({ q: words }).then((page) => { if (last.current === words) setFound({ words, page }); }), 250);
        return () => clearTimeout(timer);
    }, [words, isLong, onFind]);
    const isReady = found?.words === words;
    return (
        <>
            <div className="relative mb-5"><Search size={20} aria-hidden className="pointer-events-none absolute top-1/2 left-4 -translate-y-1/2 text-ink-soft" /><input type="search" value={text} onChange={(event) => setText(event.target.value)} aria-label="Find a home to share" placeholder="Find any home: address, suburb, postcode or property number" className="min-h-13 w-full rounded-2xl border border-line-strong bg-surface pr-12 pl-12 text-lg shadow-[0_6px_20px_#1018260d] [&::-webkit-search-cancel-button]:hidden" />{text !== '' && <button type="button" onClick={() => setText('')} aria-label="Clear" className="absolute top-1/2 right-1.5 grid size-11 -translate-y-1/2 place-items-center rounded-control text-ink-soft hover:bg-canvas"><X size={20} aria-hidden /></button>}</div>
            <p role="status" className="sr-only">{isLong && isReady ? `${found.page?.homes.length ?? 0} homes found` : ''}</p>
            {isLong && (!isReady ? <p className="mb-5 py-6 text-center text-ink-soft">Looking</p> : found.page === null ? <p role="alert" className="mb-5 py-6 text-center text-bad">That did not work. Please try again.</p> : <div className="mb-5"><HomeList key={words} title="Homes that fit" first={found.page} query={{ q: words }} empty="Try only the street, the suburb or the property number." onOpen={onOpen} /></div>)}
        </>
    );
}

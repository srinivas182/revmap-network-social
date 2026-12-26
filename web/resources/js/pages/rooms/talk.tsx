import { Link } from '@inertiajs/react';
import { useCallback, useEffect, useLayoutEffect, useRef, useState, type FormEvent, type KeyboardEvent } from 'react';
import { formatClock, formatWholeDay } from '@/lib/format';
import { useNews } from '@/lib/live';
import { sendForm } from '@/lib/post-json';
import { Button } from '@/ui/button';
import { Dialog } from '@/ui/dialog';
import { Face } from '@/ui/face';
import { Ellipsis, Flag, Pin, Send, Trash2 } from '@/ui/icons';
import type { Card as HomeCard } from '../search/types';

export type Line = { id: number; key: string; isMine: boolean; userId: number | null; who: string; photo: string | null; role: string; words: string | null; state: 'gone' | 'apart' | 'looked-at' | null; at: string; reports: number; home: HomeCard | null };
export type Page = { lines: Line[]; hasOlder: boolean; pinned: Line | null };

const states = { gone: 'Removed', apart: 'You blocked this person', 'looked-at': 'Someone reported this. A manager looks at it.' };
const useBrowserLayout = typeof window === 'undefined' ? useEffect : useLayoutEffect;
const newKey = () => (typeof crypto.randomUUID === 'function' ? crypto.randomUUID() : `${Date.now()}-${Math.random().toString(36).slice(2, 12)}`);

/** The messages of a room, with who wrote them. One press on a message opens what can be done with it. */
export function Talk({ at, what, first, isManager, why, closed }: { at: string; what: string; first: Page; isManager: boolean; why: Record<string, string>; closed: string | null }) {
    const [page, setPage] = useState(first);
    const [words, setWords] = useState('');
    const [busy, setBusy] = useState(false);
    const [problem, setProblem] = useState<string | null>(null);
    const [chosen, setChosen] = useState<Line | null>(null);
    const [telling, setTelling] = useState(false);
    const box = useRef<HTMLDivElement>(null);
    const input = useRef<HTMLTextAreaElement>(null);
    const atEnd = useRef(true);
    const tryKey = useRef(newKey());
    // The newest page comes whole, so a message that was removed changes here too.
    const take = useCallback((next: Page) => setPage((now) => { const from = next.lines[0]?.id ?? 0; const old = now.lines.filter((one) => one.id < from); return { lines: [...old, ...next.lines], hasOlder: old.length > 0 ? now.hasOlder : next.hasOlder, pinned: next.pinned }; }), []);
    const look = useCallback(async () => { try { const answer = await fetch(`${at}/news?look=1`, { headers: { Accept: 'application/json' } }); if (answer.ok) take((await answer.json()) as Page); } catch { /* Offline: the next look brings it. */ } }, [at, take]);
    useNews(what, look, 6);
    useBrowserLayout(() => { const view = box.current; if (view && atEnd.current) view.scrollTop = view.scrollHeight; }, [page.lines]);
    useBrowserLayout(() => { const field = input.current; if (!field) return; field.style.height = 'auto'; field.style.height = `${Math.min(field.scrollHeight + 2, 160)}px`; }, [words]);
    const older = async () => {
        const view = box.current; const height = view?.scrollHeight ?? 0; atEnd.current = false;
        const answer = await fetch(`${at}/news?before=${page.lines[0]?.id ?? 0}`, { headers: { Accept: 'application/json' } }).catch(() => null);
        if (!answer?.ok) return;
        const next = (await answer.json()) as Page;
        setPage((now) => ({ ...now, lines: [...next.lines, ...now.lines], hasOlder: next.hasOlder }));
        requestAnimationFrame(() => { if (view) view.scrollTop += view.scrollHeight - height; });
    };
    const send = async (event?: FormEvent) => {
        event?.preventDefault();
        if (busy || !words.trim()) { input.current?.focus(); return; }
        setBusy(true); setProblem(null); atEnd.current = true;
        const sent = await sendForm<Page>(`${at}/lines`, { words, key: tryKey.current });
        setBusy(false);
        // The same key is used until it worked, so a second try never writes twice.
        if (sent.ok) { take(sent.answer); setWords(''); tryKey.current = newKey(); } else setProblem(Object.values(sent.errors)[0] ?? 'Not sent.');
        input.current?.focus();
    };
    const typed = (event: KeyboardEvent<HTMLTextAreaElement>) => { if (event.key === 'Enter' && !event.shiftKey && !event.nativeEvent.isComposing && window.matchMedia('(pointer: fine)').matches) void send(event); };
    const act = async (path: string, method: 'POST' | 'PUT' | 'DELETE', body: Record<string, unknown> = {}) => { if (!chosen) return; const sent = await sendForm<Page>(`${at}/lines/${chosen.id}${path}`, body, method); if (sent.ok) take(sent.answer); else setProblem(Object.values(sent.errors)[0] ?? 'That did not work.'); setChosen(null); setTelling(false); };
    return (
        <>
            {page.pinned?.words && <div className="flex items-start gap-2.5 border-b border-line bg-action-soft px-4 py-2.5 text-sm sm:px-5"><Pin size={16} aria-hidden className="mt-0.5 shrink-0 text-action-dark" /><p className="line-clamp-2 min-w-0 flex-1 wrap-anywhere"><strong className="font-semibold">{page.pinned.who}: </strong>{page.pinned.words}</p></div>}
            {/* eslint-disable-next-line jsx-a11y/no-noninteractive-tabindex -- without it, a keyboard cannot scroll the messages */}
            <div ref={box} tabIndex={0} role="log" aria-label="Messages" aria-live="polite" onScroll={(event) => { const view = event.currentTarget; atEnd.current = view.scrollHeight - view.scrollTop - view.clientHeight < 80; }} className="min-h-0 flex-1 overflow-y-auto bg-canvas px-3 py-4 sm:px-5">
                {page.hasOlder && <button type="button" onClick={() => void older()} className="mx-auto mb-3 flex min-h-11 items-center px-4 font-medium text-action-dark hover:underline">Earlier messages</button>}
                {page.lines.length === 0 && <p className="grid h-full place-items-center text-ink-soft">Nobody wrote yet. Say hello.</p>}
                <ol className="grid gap-1">{page.lines.map((one, index) => { const before = page.lines[index - 1]; const isNewDay = formatWholeDay(one.at) !== (before && formatWholeDay(before.at)); const isNext = !isNewDay && before?.userId === one.userId && before?.state === null; return (
                    <li key={one.id}>
                        {isNewDay && <p className="my-3 text-center text-sm text-ink-soft">{formatWholeDay(one.at)}</p>}
                        <div className={`flex items-end gap-2 ${one.isMine ? 'justify-end' : ''} ${isNext ? '' : 'mt-2'}`}>
                            {!one.isMine && <span className="w-9 shrink-0">{!isNext && <Face person={{ name: one.who, photo: one.photo, role: one.role }} size={36} />}</span>}
                            <div className={`max-w-[82%] rounded-2xl px-3.5 py-2 sm:max-w-[70%] ${one.state ? 'bg-transparent text-ink-soft italic ring-1 ring-line' : one.isMine ? 'bg-action text-white' : 'bg-surface shadow-sm'}`}>
                                {!one.isMine && !isNext && <strong className="block text-sm font-semibold text-action-dark not-italic">{one.who}</strong>}
                                <p className="whitespace-pre-line wrap-anywhere">{one.state ? states[one.state] : one.words}</p>
                                {one.home && <Link href={`/property/${one.home.slug}`} className="mt-2 block overflow-hidden rounded-xl bg-surface text-ink ring-1 ring-line">{one.home.photos[0] && <img src={one.home.photos[0]} alt="" loading="lazy" className="aspect-[2/1] w-full object-cover" />}<span className="block px-3 py-2 text-sm"><strong className="block">{one.home.price}</strong>{one.home.address}</span></Link>}
                                <span className={`mt-0.5 flex items-center justify-end gap-1.5 text-xs ${one.isMine && !one.state ? 'text-white/85' : 'text-ink-soft'}`}>{one.reports > 0 && <strong className="flex items-center gap-1 text-bad"><Flag size={12} aria-hidden />{one.reports}</strong>}{formatClock(one.at)}</span>
                            </div>
                            {!one.state && <button type="button" aria-label={`More for the message of ${one.isMine ? 'you' : one.who}`} onClick={() => setChosen(one)} className={`grid size-11 shrink-0 place-items-center rounded-pill text-ink-soft hover:bg-surface ${one.isMine ? '-order-1' : ''}`}><Ellipsis size={18} aria-hidden /></button>}
                        </div>
                    </li>); })}</ol>
            </div>
            <form onSubmit={(event) => void send(event)} className="border-t border-line p-3 sm:px-5">
                {closed ? <p className="py-2 text-center text-ink-soft">{closed}</p> : <div className="flex items-end gap-2"><textarea ref={input} rows={1} maxLength={2000} aria-label="Write to the group" placeholder="Write to the group" value={words} onChange={(event) => setWords(event.target.value)} onKeyDown={typed} className="max-h-40 min-h-12 min-w-0 flex-1 resize-none rounded-2xl border border-line-strong bg-surface px-4 py-2.5" /><button type="submit" aria-label="Send" disabled={busy} className="grid size-12 shrink-0 place-items-center rounded-pill bg-action text-white hover:bg-action-dark disabled:opacity-60"><Send size={20} aria-hidden /></button></div>}
                {problem && <p role="alert" className="mt-2 text-sm font-medium text-bad">{problem}</p>}
            </form>
            <Dialog title={telling ? 'What is wrong?' : 'This message'} open={chosen !== null} onClose={() => { setChosen(null); setTelling(false); }}>{chosen && (telling
                ? <div className="grid gap-2.5">{Object.entries(why).map(([key, label]) => <Button key={key} look="line" className="w-full" onClick={() => void act('/report', 'POST', { why: key })}>{label}</Button>)}<p className="text-sm text-ink-soft">The managers and SRE see it. We do not say who told us.</p></div>
                : <div className="grid gap-2.5"><p className="line-clamp-3 rounded-xl bg-canvas px-4 py-3 wrap-anywhere">{chosen.words}</p>{isManager && <Button look="line" className="w-full" onClick={() => void act('/pin', 'PUT')}><Pin size={18} aria-hidden />{page.pinned?.id === chosen.id ? 'Take it off the top' : 'Keep it on top'}</Button>}{!chosen.isMine && <Button look="line" className="w-full" onClick={() => setTelling(true)}><Flag size={18} aria-hidden />Report it</Button>}{(isManager || chosen.isMine) && <Button look="danger" className="w-full" onClick={() => void act('', 'DELETE')}><Trash2 size={18} aria-hidden />Remove for everyone</Button>}</div>)}</Dialog>
        </>
    );
}

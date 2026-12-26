import { FileText, Paperclip, RotateCcw, Send, TriangleAlert, X } from '@/ui/icons';
import { useCallback, useEffect, useLayoutEffect, useRef, useState, type FormEvent, type KeyboardEvent, type ReactNode } from 'react';
import { formatBytes, formatClock, formatWholeDay } from '@/lib/format';
import { useNews } from '@/lib/live';
import type { Card as HomeCard } from '../search/types';

export type Bubble = { id: number; key: string; side: string; isOurs: boolean; isMine: boolean; who: string | null; words: string | null; isGone: boolean; byEmail: boolean; isAuto: boolean; at: string; warn: boolean; home: HomeCard | null; files: { id: number; name: string; size: number; isPicture: boolean; link: string }[] };
export type Batch = { messages: Bubble[]; hasOlder: boolean; seenTo?: number; isClosed?: boolean; isBlocked?: boolean };
type Waiting = { key: string; words: string; files: File[]; note: boolean; problem: string | null };
export type Draft = { words: string; reply: number | null };

const xsrf = () => decodeURIComponent(document.cookie.match(/XSRF-TOKEN=([^;]+)/)?.[1] ?? '');
const useBrowserLayout = typeof window === 'undefined' ? useEffect : useLayoutEffect;
const newKey = () => (typeof crypto.randomUUID === 'function' ? crypto.randomUUID() : `${Date.now()}-${Math.random().toString(36).slice(2, 12)}`);
const joined = (old: Bubble[], fresh: Bubble[]) => [...new Map([...old, ...fresh].map((one) => [one.id, one])).values()].sort((a, b) => a.id - b.id);

/** The messages and the box to write in. Used by people, guests and SRE alike. */
export function Conversation({ address, about, first, seenTo: seenFirst = 0, closed, tools, canNote = false, change }: { address: string; about: string | null; first: Batch; seenTo?: number; closed: string | null; tools?: (set: (draft: Draft) => void, words: string) => ReactNode; canNote?: boolean; change?: (batch: Batch) => void }) {
    const [list, setList] = useState(first.messages);
    const [older, setOlder] = useState(first.hasOlder);
    const [seenTo, setSeenTo] = useState(seenFirst);
    const [draft, setDraft] = useState<Draft>({ words: '', reply: null });
    const [files, setFiles] = useState<File[]>([]);
    const [waiting, setWaiting] = useState<Waiting[]>([]);
    const [note, setNote] = useState(false);
    const [problem, setProblem] = useState<string | null>(null);
    const [focus, setFocus] = useState(0);
    const box = useRef<HTMLDivElement>(null);
    const input = useRef<HTMLTextAreaElement>(null);
    const picker = useRef<HTMLInputElement>(null);
    const atEnd = useRef(true);
    const last = list.at(-1)?.id ?? 0;

    // What someone typed is still there when they come back to this conversation.
    const place = `talk${address}`;
    useEffect(() => {
        const frame = requestAnimationFrame(() => { try { const kept = sessionStorage.getItem(place); if (kept) setDraft({ words: kept, reply: null }); } catch { /* Private windows may refuse this. */ } });
        return () => cancelAnimationFrame(frame);
    }, [place]);
    const write = (next: Draft) => {
        setDraft(next);
        try { if (next.words) sessionStorage.setItem(place, next.words); else sessionStorage.removeItem(place); } catch { /* As above. */ }
    };
    useEffect(() => { if (focus > 0) input.current?.focus(); }, [focus]);
    useBrowserLayout(() => { const view = box.current; if (view && atEnd.current) view.scrollTop = view.scrollHeight; }, [list, waiting]);
    useBrowserLayout(() => { const field = input.current; if (!field) return; field.style.height = 'auto'; field.style.height = `${Math.min(field.scrollHeight + 2, 180)}px`; const view = box.current; if (view && atEnd.current) view.scrollTop = view.scrollHeight; }, [draft.words]);

    const take = useCallback((batch: Batch, isOlder = false) => {
        setList((now) => joined(now, batch.messages));
        if (isOlder) setOlder(batch.hasOlder);
        if (batch.seenTo !== undefined) setSeenTo(batch.seenTo);
        setWaiting((now) => now.filter((one) => !batch.messages.some((bubble) => bubble.key === one.key)));
        change?.(batch);
    }, [change]);
    const look = useCallback(async () => {
        try {
            const answer = await fetch(`${address}/news?after=${last}&look=1`, { headers: { Accept: 'application/json' } });
            if (answer.ok) take((await answer.json()) as Batch);
        } catch { /* Offline: the next look brings it. */ }
    }, [address, last, take]);
    useNews(about ?? address, look, 5);

    const loadOlder = async () => {
        const view = box.current;
        const height = view?.scrollHeight ?? 0;
        atEnd.current = false;
        const answer = await fetch(`${address}/news?before=${list[0]?.id ?? 0}`, { headers: { Accept: 'application/json' } }).catch(() => null);
        if (!answer?.ok) return;
        take((await answer.json()) as Batch, true);
        requestAnimationFrame(() => { if (view) view.scrollTop += view.scrollHeight - height; });
    };
    const deliver = async (one: Waiting, reply: number | null) => {
        const body = new FormData();
        body.append('key', one.key);
        if (one.words) body.append('words', one.words);
        if (reply) body.append('reply', String(reply));
        if (one.note) body.append('note', '1');
        one.files.forEach((file) => body.append('files[]', file));
        const fail = (text: string) => setWaiting((now) => now.map((old) => (old.key === one.key ? { ...old, problem: text } : old)));
        try {
            const answer = await fetch(address, { method: 'POST', headers: { Accept: 'application/json', 'X-XSRF-TOKEN': xsrf() }, body });
            if (answer.ok) { take((await answer.json()) as Batch); return; }
            const told = answer.status === 422 ? ((await answer.json()) as { message?: string; errors?: Record<string, string[]> }) : null;
            fail(Object.values(told?.errors ?? {})[0]?.[0] ?? told?.message ?? (answer.status === 429 ? 'That was too fast. Try again in a minute.' : answer.status === 413 ? 'These files are too large.' : 'Not sent.'));
        } catch {
            fail('You are offline. Not sent yet.');
        }
    };
    const send = (event?: FormEvent) => {
        event?.preventDefault();
        const words = draft.words.trim();
        if (!words && files.length === 0) { input.current?.focus(); return; }
        const one = { key: newKey(), words, files, note, problem: null };
        atEnd.current = true;
        setWaiting((now) => [...now, one]);
        void deliver(one, draft.reply);
        write({ words: '', reply: null });
        setFiles([]);
        setNote(false);
        input.current?.focus();
    };
    const retry = (one: Waiting) => { setWaiting((now) => now.map((old) => (old.key === one.key ? { ...old, problem: null } : old))); void deliver({ ...one, problem: null }, null); };
    const typed = (event: KeyboardEvent<HTMLTextAreaElement>) => {
        // On a phone, Enter makes a new line, because there is no other key for it.
        if (event.key === 'Enter' && !event.shiftKey && !event.nativeEvent.isComposing && window.matchMedia('(pointer: fine)').matches) send(event);
    };
    const pick = (chosen: File[]) => {
        const good = chosen.filter((file) => file.size <= 10 * 1024 * 1024);
        setProblem(good.length < chosen.length ? 'Each file can be up to 10 MB.' : null);
        setFiles((now) => [...now, ...good].slice(0, 5));
    };
    const readBy = list.filter((one) => one.isMine && one.id <= seenTo).at(-1)?.id;

    return (
        <div className="flex min-h-0 flex-1 flex-col">
            {/* eslint-disable-next-line jsx-a11y/no-noninteractive-tabindex -- without it, a keyboard cannot scroll the messages */}
            <div ref={box} onLoadCapture={(event) => { if (atEnd.current) event.currentTarget.scrollTop = event.currentTarget.scrollHeight; }} onScroll={(event) => { const view = event.currentTarget; atEnd.current = view.scrollHeight - view.scrollTop - view.clientHeight < 80; }} className="min-h-0 flex-1 overflow-y-auto bg-canvas px-3.5 py-4 sm:px-5" tabIndex={0} role="log" aria-label="Messages" aria-live="polite">
                {older && <button type="button" onClick={loadOlder} className="mx-auto mb-3 flex min-h-11 items-center px-4 font-medium text-action-dark hover:underline">Earlier messages</button>}
                {list.map((one, at) => {
                    const before = list[at - 1];
                    const newDay = !before || formatWholeDay(before.at) !== formatWholeDay(one.at);
                    return <div key={one.id}>{newDay && <p className="my-3 text-center text-sm text-ink-soft">{formatWholeDay(one.at)}</p>}<Line one={one} named={newDay || before?.side !== one.side || before?.who !== one.who} />{one.id === readBy && <p className="mt-1 text-right text-sm text-ink-soft">Seen</p>}</div>;
                })}
                {waiting.map((one) => (
                    <div key={one.key} className="mt-2 flex flex-col items-end">
                        <div className={`max-w-[86%] rounded-2xl px-4 py-2.5 whitespace-pre-line wrap-anywhere sm:max-w-[72%] ${one.problem ? 'bg-bad-soft text-ink' : 'bg-action text-white opacity-70'}`}>{one.words}{one.files.map((file) => <span key={file.name} className="block font-medium">{file.name}</span>)}</div>
                        {one.problem ? <button type="button" onClick={() => retry(one)} className="flex min-h-11 items-center gap-2 text-sm font-semibold text-bad"><RotateCcw size={16} aria-hidden />{one.problem} Try again</button> : <p className="mt-1 text-sm text-ink-soft">Sending</p>}
                    </div>
                ))}
            </div>
            {closed ? <p className="border-t border-line bg-surface px-4 py-4 text-center text-ink-soft">{closed}</p> : (
                <form onSubmit={send} className={`border-t border-line p-2.5 sm:p-3.5 ${note ? 'bg-warn-soft' : 'bg-surface'}`}>
                    {tools?.((next) => { write(next); setFocus((now) => now + 1); }, draft.words)}
                    {files.length > 0 && <ul className="mb-2 flex flex-wrap gap-2">{files.map((file, at) => <li key={`${file.name}${at}`} className="flex max-w-full items-center rounded-control border border-line bg-canvas pl-3"><span className="truncate">{file.name}</span><button type="button" aria-label={`Leave out ${file.name}`} onClick={() => setFiles(files.filter((_, index) => index !== at))} className="grid size-11 shrink-0 place-items-center"><X size={18} aria-hidden /></button></li>)}</ul>}
                    {problem && <p role="alert" className="mb-2 text-sm font-medium text-bad">{problem}</p>}
                    <div className="flex items-end gap-2">
                        <button type="button" onClick={() => picker.current?.click()} aria-label="Add a photo or PDF" className="grid size-12 shrink-0 place-items-center rounded-control border border-line-strong hover:bg-canvas"><Paperclip size={20} aria-hidden /></button>
                        <input ref={picker} type="file" multiple accept="image/jpeg,image/png,image/webp,.pdf" className="hidden" onChange={(event) => { pick([...(event.target.files ?? [])]); event.target.value = ''; }} />
                        <textarea ref={input} rows={1} maxLength={4000} aria-label={note ? 'Note for SRE only' : 'Your message'} placeholder={note ? 'Only SRE sees this note' : 'Write a message'} value={draft.words} onChange={(event) => write({ ...draft, words: event.target.value })} onKeyDown={typed} className="min-h-12 min-w-0 flex-1 resize-none rounded-control border border-line-strong bg-surface px-3.5 py-2.5" />
                        <button type="submit" aria-label={note ? 'Save the note' : 'Send'} className="grid size-12 shrink-0 place-items-center rounded-control bg-action text-white hover:bg-action-dark"><Send size={20} aria-hidden /></button>
                    </div>
                    {canNote && <label className="mt-1.5 inline-flex min-h-11 cursor-pointer items-center gap-2.5 font-medium"><input type="checkbox" checked={note} onChange={(event) => setNote(event.target.checked)} className="size-5 accent-action" />A note that only SRE sees</label>}
                </form>
            )}
        </div>
    );
}

function Line({ one, named }: { one: Bubble; named: boolean }) {
    if (one.side === 'event') return <p className="my-3 text-center text-sm text-ink-soft">{one.words}</p>;
    const look = one.side === 'note' ? 'border border-commercial bg-warn-soft' : one.isOurs ? 'bg-action text-white' : 'border border-line bg-surface';
    return (
        <div className={`mt-2 flex flex-col ${one.isOurs || one.side === 'note' ? 'items-end' : 'items-start'}`}>
            {named && !one.isMine && (one.who || !one.isOurs) && <p className="mt-1.5 mb-1 text-sm font-semibold">{one.who ?? 'Visitor'}{one.side === 'note' && ', note for SRE'}{one.byEmail && ', by email'}</p>}
            {(one.words || one.isGone) && <div className={`max-w-[86%] rounded-2xl px-4 py-2.5 whitespace-pre-line wrap-anywhere sm:max-w-[72%] ${look}`}>{one.isGone ? <em>SRE removed this message</em> : <Linked words={one.words ?? ''} light={one.isOurs} />}</div>}
            {one.home && <a href={`/property/${one.home.slug}`} className="mt-1.5 flex w-full max-w-[86%] items-center gap-3 rounded-card border border-line bg-surface p-2.5 hover:border-action sm:max-w-[72%]">{one.home.photos[0] && <img src={one.home.photos[0]} alt="" width="96" height="72" className="h-18 w-24 shrink-0 rounded-control object-cover" />}<span className="min-w-0"><strong className="block">{one.home.price}</strong><span className="block text-ink-soft">{one.home.address}</span></span></a>}
            {one.files.map((file) => file.isPicture
                ? <a key={file.id} href={file.link} target="_blank" rel="noreferrer" className="mt-1.5 block max-w-[86%] overflow-hidden rounded-card border border-line sm:max-w-[60%]"><img src={file.link} alt={file.name.replace(/\.webp$/, '')} loading="lazy" className="max-h-72 w-auto" /></a>
                : <a key={file.id} href={file.link} className="mt-1.5 flex min-h-13 max-w-[86%] items-center gap-3 rounded-card border border-line bg-surface px-4 py-2 hover:border-action"><FileText size={22} aria-hidden className="shrink-0 text-action-dark" /><span className="min-w-0"><span className="block truncate font-medium">{file.name}</span><span className="text-sm text-ink-soft">{formatBytes(file.size)}</span></span></a>)}
            {one.warn && <p role="note" className="mt-1.5 flex max-w-[86%] gap-2.5 rounded-control bg-warn-soft px-3.5 py-2.5 text-warn sm:max-w-[72%]"><TriangleAlert size={20} aria-hidden className="mt-0.5 shrink-0" /><span><strong>Check before you pay.</strong> Call them on the number on their page, not one from a message.</span></p>}
            <p className="mt-1 text-sm text-ink-soft">{formatClock(one.at)}{one.isAuto && ', sent automatically'}</p>
        </div>
    );
}

/** Web addresses become links. Everything else stays plain text. */
function Linked({ words, light }: { words: string; light: boolean }) {
    return <>{words.split(/(https?:\/\/[^\s<>"]+[^\s<>".,!?)])/g).map((part, at) => (at % 2 === 1 ? <a key={at} href={part} target="_blank" rel="noreferrer nofollow" className={`underline ${light ? 'text-white' : 'text-action-dark'}`}>{part}</a> : part))}</>;
}

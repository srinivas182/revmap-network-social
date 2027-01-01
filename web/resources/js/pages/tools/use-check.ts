import { useCallback, useEffect, useRef, useState } from 'react';
import { keep, later as after, readKept, send, shots, type Kept, type One } from './keep';

export type Photo = { key: string; item: string | null; local?: string };
export type Check = Kept & { photos: Photo[]; sentAt: string | null };
export const photoOf = (one: Photo) => one.local ?? `/home-check/photos/${one.key}`;

/** Everything a person marks is safe on the phone first, and goes to the server when there is a signal. */
export function useCheck(at: string, check: Check) {
    const [now, setNow] = useState<Kept>(() => ({ version: check.version, items: Array.isArray(check.items) ? {} : check.items, stars: check.stars, verdict: check.verdict, price: check.price, words: check.words, is_shown: check.is_shown, counts: check.counts }));
    const [photos, setPhotos] = useState<Photo[]>(check.photos);
    const [state, setState] = useState<'saved' | 'saving' | 'phone'>('saved');
    const [problem, setProblem] = useState<string | null>(null);
    const latest = useRef(now);
    const busy = useRef(false);

    /** Sends what waits: the words first, then the photos. */
    const flush = useCallback(async () => {
        if (busy.current) return;
        busy.current = true;
        let isAll = true;
        const waiting = readKept(at);
        if (waiting) {
            setState('saving');
            const answer = await send(`/home-check/${at}`, 'PUT', waiting);
            if (answer === 200) { if (readKept(at)?.version === waiting.version) keep(at, null); else isAll = false; } else isAll = false;
        }
        for (const one of await shots.of(at)) {
            const form = new FormData();
            form.append('key', one.key); if (one.item) form.append('item', one.item); form.append('photo', one.file, 'photo.jpg');
            const answer = await send(`/home-check/${at}/photos`, 'POST', form);
            if (answer === 200) await shots.drop(one.key);
            else if (answer === 422 || answer === 413) { await shots.drop(one.key); setPhotos((all) => all.filter((two) => two.key !== one.key)); setProblem('One photo could not be kept.'); } else { isAll = false; break; }
        }
        busy.current = false;
        setState(isAll ? 'saved' : 'phone');
    }, [at]);

    useEffect(() => {
        // What a weak signal left on this phone comes back first.
        const waiting = readKept(at);
        const start = setTimeout(async () => {
            if (waiting && waiting.version > check.version) { latest.current = waiting; setNow(waiting); }
            const local = await shots.of(at);
            if (local.length > 0) setPhotos((all) => [...all, ...local.filter((one) => !all.some((two) => two.key === one.key)).map((one) => ({ key: one.key, item: one.item, local: URL.createObjectURL(one.file) }))]);
            void flush();
        }, 0);
        const again = () => void flush();
        window.addEventListener('online', again);
        const timer = setInterval(() => { if (readKept(at)) void flush(); else void shots.of(at).then((some) => { if (some.length > 0) void flush(); }); }, 15000);
        return () => { clearTimeout(start); clearInterval(timer); window.removeEventListener('online', again); };
    }, [at, check.version, flush]);

    const later = useRef<ReturnType<typeof setTimeout> | null>(null);
    const change = (next: Partial<Kept>) => {
        const all = { ...latest.current, ...next, version: after(latest.current.version) };
        latest.current = all;
        setNow(all);
        keep(at, all);
        setState('saving');
        if (later.current) clearTimeout(later.current);
        later.current = setTimeout(() => void flush(), 700);
    };
    const put = (some: Record<string, One>) => change({ items: { ...latest.current.items, ...Object.fromEntries(Object.entries(some).map(([key, one]) => [key, { ...latest.current.items[key], ...one }])) } });
    const takeOut = (key: string) => change({ items: Object.fromEntries(Object.entries(latest.current.items).filter(([one]) => one !== key)) });
    const took = async (files: FileList | null, item: string | null) => {
        for (const file of Array.from(files ?? []).slice(0, 10)) { const one = await shots.add(at, item, file); setPhotos((all) => [...all, { key: one.key, item: one.item, local: URL.createObjectURL(file) }]); }
        void flush();
    };
    const drop = async (one: Photo) => { setPhotos((all) => all.filter((two) => two.key !== one.key)); await shots.drop(one.key); void send(`/home-check/photos/${one.key}`, 'DELETE'); };
    return { now, photos, state, problem, change, put, takeOut, took, drop, flush };
}
export type Keeper = ReturnType<typeof useCheck>;

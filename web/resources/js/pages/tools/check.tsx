import { Head, Link } from '@inertiajs/react';
import { useCallback, useEffect, useRef, useState } from 'react';
import { postJson } from '@/lib/post-json';
import { Button, ButtonLink } from '@/ui/button';
import { Badge, Card } from '@/ui/card';
import { Dialog } from '@/ui/dialog';
import { Toggle } from '@/ui/field';
import { ArrowLeft, Camera, Check, CircleCheck, Send, SquarePen, Trash2, TriangleAlert } from '@/ui/icons';
import { PickStars } from '@/ui/public/stars';
import { TextArea } from '@/ui/text-area';
import type { Card as Home } from '@/pages/search/types';
import { keep, later as after, readKept, send, shots, type Kept, type Mark } from './keep';

type Part = { title: string; items: Record<string, { name: string; ask: string }> };
export type Brief = { score: number | null; stars: number | null; verdict: string | null; words: string | null; parts: Record<string, number | null>; bad: string[]; photos: string[] };
type Photo = { key: string; item: string | null; local?: string };
type Props = { home: Home; market: string; parts: Record<string, Part>; check: Kept & { photos: Photo[]; sentAt: string | null }; agreement: string; mayTell: boolean; others: (Brief & { name: string })[] };
const marks: [Mark, string, string][] = [['good', 'Good', 'border-[#198754] bg-[#198754] text-white'], ['okay', 'Okay', 'border-[#b87400] bg-[#b87400] text-white'], ['bad', 'Problem', 'border-[#dc3545] bg-[#dc3545] text-white']];
export const verdicts: Record<string, string> = { yes: 'I want it', maybe: 'Maybe', no: 'Not for us' };

const scoreOf = (items: Kept['items'], keys?: string[]) => {
    const some = Object.entries(items).filter(([key, one]) => one.mark && (!keys || keys.includes(key)));
    return some.length === 0 ? null : Math.round((some.reduce((sum, [, one]) => sum + (one.mark === 'good' ? 1 : one.mark === 'okay' ? 0.5 : 0), 0) / some.length) * 100);
};

export default function CheckHome({ home, parts, check, agreement, mayTell, others }: Props) {
    const [now, setNow] = useState<Kept>(() => ({ version: check.version, items: Array.isArray(check.items) ? {} : check.items, stars: check.stars, verdict: check.verdict, price: check.price, words: check.words, is_shown: check.is_shown }));
    const [photos, setPhotos] = useState<Photo[]>(check.photos);
    const [state, setState] = useState<'saved' | 'saving' | 'phone'>('saved');
    const [noting, setNoting] = useState<string | null>(null);
    const [telling, setTelling] = useState(false);
    const [sentAt, setSentAt] = useState(check.sentAt);
    const [problem, setProblem] = useState<string | null>(null);
    const latest = useRef(now);
    const busy = useRef(false);
    const camera = useRef<HTMLInputElement>(null);
    const target = useRef<string | null>(null);

    /** Sends what waits: the words first, then the photos. */
    const flush = useCallback(async () => {
        if (busy.current) return;
        busy.current = true;
        let isAll = true;
        const waiting = readKept(home.id);
        if (waiting) {
            setState('saving');
            const answer = await send(`/home-check/${home.id}`, 'PUT', waiting);
            if (answer === 200) { if (readKept(home.id)?.version === waiting.version) keep(home.id, null); else isAll = false; } else isAll = false;
        }
        for (const one of await shots.of(home.id)) {
            const form = new FormData();
            form.append('key', one.key); if (one.item) form.append('item', one.item); form.append('photo', one.file, 'photo.jpg');
            const answer = await send(`/home-check/${home.id}/photos`, 'POST', form);
            if (answer === 200) await shots.drop(one.key);
            else if (answer === 422 || answer === 413) { await shots.drop(one.key); setPhotos((all) => all.filter((two) => two.key !== one.key)); setProblem('One photo could not be kept.'); } else { isAll = false; break; }
        }
        busy.current = false;
        setState(isAll ? 'saved' : 'phone');
    }, [home.id]);

    useEffect(() => {
        // What a weak signal left on this phone comes back first.
        const waiting = readKept(home.id);
        const start = setTimeout(async () => {
            if (waiting && waiting.version > check.version) { latest.current = waiting; setNow(waiting); }
            const local = await shots.of(home.id);
            if (local.length > 0) setPhotos((all) => [...all, ...local.filter((one) => !all.some((two) => two.key === one.key)).map((one) => ({ key: one.key, item: one.item, local: URL.createObjectURL(one.file) }))]);
            void flush();
        }, 0);
        const again = () => void flush();
        window.addEventListener('online', again);
        const timer = setInterval(() => { if (readKept(home.id)) void flush(); else void shots.of(home.id).then((some) => { if (some.length > 0) void flush(); }); }, 15000);
        return () => { clearTimeout(start); clearInterval(timer); window.removeEventListener('online', again); };
    }, [home.id, check.version, flush]);

    const later = useRef<ReturnType<typeof setTimeout> | null>(null);
    const change = (next: Partial<Kept>) => {
        const all = { ...latest.current, ...next, version: after(latest.current.version) };
        latest.current = all;
        setNow(all);
        keep(home.id, all);
        setState('saving');
        if (later.current) clearTimeout(later.current);
        later.current = setTimeout(() => void flush(), 700);
    };
    const item = (key: string, next: { mark?: Mark | null; note?: string | null }) => change({ items: { ...latest.current.items, [key]: { ...latest.current.items[key], ...next } } });
    const shoot = (key: string | null) => { target.current = key; camera.current?.click(); };
    const took = async (files: FileList | null) => {
        for (const file of Array.from(files ?? []).slice(0, 10)) { const one = await shots.add(home.id, target.current, file); setPhotos((all) => [...all, { key: one.key, item: one.item, local: URL.createObjectURL(file) }]); }
        if (camera.current) camera.current.value = '';
        void flush();
    };
    const drop = async (one: Photo) => { setPhotos((all) => all.filter((two) => two.key !== one.key)); await shots.drop(one.key); void send(`/home-check/photos/${one.key}`, 'DELETE'); };

    const all = Object.values(parts).flatMap((part) => Object.entries(part.items));
    const done = all.filter(([key]) => now.items[key]?.mark).length;
    const score = scoreOf(now.items);
    const bad = all.filter(([key]) => now.items[key]?.mark === 'bad');
    return (
        <>
            <Head title={`My check: ${home.address}`} />
            <input ref={camera} type="file" accept="image/*" capture="environment" multiple className="hidden" aria-hidden tabIndex={-1} onChange={(event) => void took(event.target.files)} />
            <Link href="/my-visits" className="mb-2 inline-flex min-h-11 items-center gap-2 font-medium text-action-dark hover:underline"><ArrowLeft size={18} aria-hidden />My visits</Link>
            <div className="sticky top-0 z-20 -mx-4 mb-4 border-b border-line bg-surface px-4 py-3 sm:mx-0 sm:rounded-2xl sm:border">
                <div className="flex items-center gap-3">{home.photos[0] && <img src={home.photos[0]} alt="" className="size-14 rounded-control object-cover" />}<div className="min-w-0 flex-1"><h1 className="truncate text-lg font-bold">{home.address}</h1><p className="text-ink-soft">{home.price}</p></div><p className="text-right"><strong className="block text-2xl leading-none">{score === null ? '–' : `${score}%`}</strong><span className="text-sm text-ink-soft">{done} of {all.length}</span></p></div>
                <span aria-hidden className="mt-2.5 block h-1.5 overflow-hidden rounded-pill bg-line"><span className="block h-full rounded-pill bg-chart-3 transition-[width]" style={{ width: `${(done / all.length) * 100}%` }} /></span>
                <p role="status" className={`mt-1.5 flex items-center gap-1.5 text-sm font-medium ${state === 'phone' ? 'text-warn' : 'text-ink-soft'}`}>{state === 'saved' ? <><Check size={15} aria-hidden />Saved. Only you see it{now.is_shown && others.length > 0 ? ', and your folder' : ''}.</> : state === 'saving' ? 'Saving' : <><TriangleAlert size={15} aria-hidden />Weak signal. It is safe on this phone, and goes on by itself.</>}</p>
            </div>
            {problem && <p role="alert" className="mb-4 rounded-card bg-warn-soft px-4 py-3 font-medium">{problem}</p>}
            <div className="grid gap-4 lg:grid-cols-[1.6fr_1fr] lg:items-start lg:gap-5">
                <div className="grid min-w-0 gap-4">{Object.entries(parts).map(([part, { title, items }]) => { const mine = scoreOf(now.items, Object.keys(items)); return (
                    <Card key={part} title={title} note={mine === null ? undefined : `${mine}%`}><ul>{Object.entries(items).map(([key, { name }]) => { const one = now.items[key]; const own = photos.filter((two) => two.item === key); return (
                        <li key={key} className="border-t border-line py-3.5 first:border-0 first:pt-0 last:pb-0">
                            <div className="flex items-center justify-between gap-2"><p id={`item-${key}`} className="font-semibold">{name}</p><span className="flex"><button type="button" aria-label={`Write about ${name}`} aria-expanded={noting === key} onClick={() => setNoting(noting === key ? null : key)} className="grid size-11 place-items-center rounded-control text-ink-soft hover:bg-canvas"><SquarePen size={18} aria-hidden /></button><button type="button" aria-label={`Take a photo of ${name}`} onClick={() => shoot(key)} className="grid size-11 place-items-center rounded-control text-ink-soft hover:bg-canvas"><Camera size={19} aria-hidden /></button></span></div>
                            <div role="group" aria-labelledby={`item-${key}`} className="mt-1 grid grid-cols-3 gap-2">{marks.map(([mark, label, look]) => <button key={mark} type="button" aria-pressed={one?.mark === mark} onClick={() => item(key, { mark: one?.mark === mark ? null : mark })} className={`min-h-12 rounded-control border font-semibold ${one?.mark === mark ? look : 'border-line-strong bg-surface hover:bg-canvas'}`}>{label}</button>)}</div>
                            {(noting === key || one?.note) && <input aria-label={`Words about ${name}`} maxLength={300} placeholder="A few words" value={one?.note ?? ''} onChange={(event) => item(key, { note: event.target.value })} className="mt-2 min-h-11 w-full rounded-control border border-line-strong bg-surface px-3.5" />}
                            <Photos some={own} drop={drop} />
                        </li>); })}</ul></Card>); })}
                </div>
                <div className="grid min-w-0 gap-4">
                    <Card title="In all">
                        <PickStars value={now.stars ?? 0} onPick={(stars) => change({ stars })} />
                        <div role="group" aria-label="Do you want it?" className="mt-3 grid grid-cols-3 gap-2">{Object.entries(verdicts).map(([key, label]) => <button key={key} type="button" aria-pressed={now.verdict === key} onClick={() => change({ verdict: now.verdict === key ? null : key })} className={`min-h-12 rounded-control border px-1 font-semibold ${now.verdict === key ? 'border-action bg-action text-white' : 'border-line-strong hover:bg-canvas'}`}>{label}</button>)}</div>
                        <p className="mt-4 font-medium">The price is</p><div role="group" aria-label="The price is" className="mt-1.5 grid grid-cols-3 gap-2">{[['low', 'Low'], ['right', 'About right'], ['high', 'Too high']].map(([key, label]) => <button key={key} type="button" aria-pressed={now.price === key} onClick={() => change({ price: now.price === key ? null : (key ?? null) })} className={`min-h-12 rounded-control border px-1 leading-tight font-semibold ${now.price === key ? 'border-action bg-action text-white' : 'border-line-strong hover:bg-canvas'}`}>{label}</button>)}</div>
                        <div className="mt-4"><TextArea label="Your words" rows={3} maxLength={2000} value={now.words ?? ''} onChange={(event) => change({ words: event.target.value })} /></div>
                        <Photos some={photos.filter((one) => one.item === null)} drop={drop} /><Button look="line" className="mt-3 w-full" onClick={() => shoot(null)}><Camera size={19} aria-hidden />Add a photo</Button>
                    </Card>
                    {bad.length > 0 && <Card title="Ask about this"><ul className="space-y-3">{bad.map(([key, one]) => <li key={key} className="flex gap-3"><TriangleAlert size={19} aria-hidden className="mt-0.5 shrink-0 text-bad" /><span><strong className="block">{one.name}</strong>{one.ask}</span></li>)}</ul><p className="mt-4 text-ink-soft">For cracks, damp and wiring, let a building inspector look before you sign.</p></Card>}
                    {mayTell && <Card title="Tell the agent">{sentAt ? <p className="flex items-center gap-2 font-medium text-good"><CircleCheck size={19} aria-hidden />They have it, and can answer you.</p> : <p>Your check is private. You choose what the agent reads.</p>}<Button className="mt-3 w-full" look={sentAt ? 'line' : 'action'} onClick={() => setTelling(true)}><Send size={17} aria-hidden />{sentAt ? 'Send something more' : 'Choose what to send'}</Button></Card>}
                    {others.length > 0 && <Card title="In your folder">{others.map((one) => <div key={one.name} className="border-t border-line py-3 first:border-0 first:pt-0"><p className="flex flex-wrap items-center gap-2 font-semibold">{one.name}{one.score !== null && <Badge tone="info">{one.score}%</Badge>}{one.verdict && <Badge tone={one.verdict === 'yes' ? 'good' : one.verdict === 'no' ? 'bad' : 'warn'}>{verdicts[one.verdict]}</Badge>}</p>{one.words && <p>“{one.words}”</p>}{one.bad.length > 0 && <p className="text-ink-soft">Problems: {one.bad.join(', ')}</p>}</div>)}</Card>}
                    <Card><Toggle on={now.is_shown} label="People in the same folder may read my check" onChange={(is_shown) => change({ is_shown })} /><ButtonLink href={`/compare?homes=${home.id}`} look="line" className="mt-3 w-full">Compare homes</ButtonLink></Card>
                </div>
            </div>
            <Dialog title="What may the agent read?" open={telling} onClose={() => setTelling(false)}>{telling && <Tell home={home.id} agreement={agreement} questions={bad} verdict={now.verdict} price={now.price} flush={flush} done={(at) => { setSentAt(at); setTelling(false); }} />}</Dialog>
        </>
    );
}

function Photos({ some, drop }: { some: Photo[]; drop: (one: Photo) => void }) {
    return some.length === 0 ? null : <ul className="mt-2.5 flex flex-wrap gap-2.5">{some.map((one) => <li key={one.key} className="relative"><img src={one.local ?? `/home-check/photos/${one.key}`} alt="Taken by you" className="size-24 rounded-control object-cover" /><button type="button" aria-label="Remove this photo" onClick={() => drop(one)} className="absolute top-0 right-0 grid size-11 place-items-start justify-items-end p-1"><span className="grid size-7 place-items-center rounded-pill bg-white text-ink shadow"><Trash2 size={14} aria-hidden /></span></button></li>)}</ul>;
}

function Tell({ home, agreement, questions, verdict, price, flush, done }: { home: number; agreement: string; questions: [string, { name: string; ask: string }][]; verdict: string | null; price: string | null; flush: () => Promise<void>; done: (at: string) => void }) {
    const [asks, setAsks] = useState<string[]>(questions.slice(0, 8).map(([key]) => key));
    const [words, setWords] = useState('');
    const [agree, setAgree] = useState(false);
    const [busy, setBusy] = useState(false);
    const [wrong, setWrong] = useState<string | null>(null);
    const go = async () => {
        if (!agree) { setWrong('Tick the box first.'); return; }
        setBusy(true);
        await flush();
        const answer = await postJson<{ at: string }>(`/home-check/${home}/tell`, { agree, words, asks });
        setBusy(false);
        if (answer) done(answer.at); else setWrong('That did not work. Is there a signal? Please try again.');
    };
    return (
        <div className="space-y-4">
            {(verdict || price) && <p>They read: <strong>{[verdict && verdicts[verdict], price && { low: 'the price is low', right: 'the price is about right', high: 'the price is too high' }[price]].filter(Boolean).join(', ')}</strong>.</p>}
            {questions.length > 0 && <fieldset><legend className="font-medium">Questions from your check</legend><div className="mt-2 space-y-2">{questions.slice(0, 8).map(([key, one]) => <label key={key} className="flex min-h-11 cursor-pointer items-center gap-3 rounded-control border border-line px-3.5 py-2 has-checked:border-action has-checked:bg-action-soft"><input type="checkbox" checked={asks.includes(key)} onChange={() => setAsks(asks.includes(key) ? asks.filter((two) => two !== key) : [...asks, key])} className="size-5 shrink-0 accent-action" />{one.ask}</label>)}</div></fieldset>}
            <TextArea label="Anything else?" rows={3} maxLength={600} value={words} onChange={(event) => setWords(event.target.value)} />
            <label className="flex cursor-pointer items-start gap-3"><input type="checkbox" checked={agree} onChange={(event) => setAgree(event.target.checked)} className="mt-0.5 size-6 shrink-0 accent-action" />{agreement}</label>
            {wrong && <p role="alert" className="font-medium text-bad">{wrong}</p>}
            <Button className="w-full" busy={busy} busyText="Sending" onClick={() => void go()}>Send to the agent</Button>
        </div>
    );
}

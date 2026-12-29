import { router, usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { formatBytes } from '@/lib/format';
import { sendForm } from '@/lib/post-json';
import { Button, ButtonLink } from '@/ui/button';
import { Dialog } from '@/ui/dialog';
import { Check, FileText, Lock } from '@/ui/icons';
import { Qr } from '@/ui/qr';

export type HomeDocuments = { open: { id: number; label: string; name: string; size: number }[]; ask: string[]; asked: boolean; agreement: string; link: string; wanted: boolean };

/** Nothing until the page is there, and nothing at all when the agent added no document. */
export function useDocuments(home: number, isOn: boolean): HomeDocuments | null {
    const [now, setNow] = useState<HomeDocuments | null>(null);
    // Read before the page tidies its address. The QR code and the email lead here with the window open.
    const [wanted] = useState(() => typeof window !== 'undefined' && new URLSearchParams(window.location.search).has('papers'));
    useEffect(() => { if (!isOn) return; const stop = new AbortController(); fetch(`/papers/home/${home}`, { headers: { Accept: 'application/json' }, signal: stop.signal }).then(async (answer) => { if (answer.ok) setNow(await answer.json()); }).catch(() => undefined); return () => stop.abort(); }, [home, isOn]);
    return now === null || (now.open.length === 0 && now.ask.length === 0) ? null : { ...now, wanted };
}

export function Documents({ home, all }: { home: number; all: HomeDocuments }) {
    const signedIn = (usePage().props as unknown as { auth: { user: unknown } }).auth.user !== null;
    const [asking, setAsking] = useState(all.wanted && all.ask.length > 0);
    const [agree, setAgree] = useState(false);
    const [wrong, setWrong] = useState<string | null>(null);
    const [folder, setFolder] = useState<number | null>(null);
    const [busy, setBusy] = useState(false);
    const go = (way: 'login' | 'join') => router.post(`/papers/join/${home}`, { way, agreement: all.agreement });
    const ask = async () => {
        setBusy(true); setWrong(null);
        const sent = await sendForm<{ folder: number }>(`/papers/home/${home}`, { agree, agreement: all.agreement });
        setBusy(false);
        if (sent.ok) setFolder(sent.answer.folder); else setWrong(Object.values(sent.errors)[0] ?? null);
    };
    return (
        <>
            {all.open.length > 0 && <ul className="grid gap-2.5 sm:grid-cols-2">{all.open.map((one) => <li key={one.id}><a href={`/papers/${one.id}/file`} className="flex min-h-15 items-center gap-3 rounded-control border border-line-strong px-4 py-2 hover:bg-canvas"><FileText size={22} aria-hidden className="shrink-0 text-bad" /><span className="min-w-0"><strong className="block font-semibold">{one.label}</strong><span className="block truncate text-sm text-ink-soft">{one.name}, {formatBytes(one.size)}</span></span></a></li>)}</ul>}
            {all.ask.length > 0 && <div className={`rounded-card border border-line bg-canvas p-4 ${all.open.length > 0 ? 'mt-3' : ''}`}><p className="flex items-start gap-2.5"><Lock size={19} aria-hidden className="mt-0.5 shrink-0 text-action-dark" /><span><strong className="block font-semibold">Ask for the documents</strong><span className="text-ink-soft">{all.ask.join(', ')}. They come to your Saved section at once.</span></span></p><Button className="mt-3.5 w-full sm:w-auto" onClick={() => setAsking(true)}>{all.asked ? 'Open my documents' : 'Get the documents'}</Button></div>}
            <Dialog title="Get the documents" open={asking} onClose={() => { setAsking(false); setFolder(null); }}>
                {folder !== null ? <div role="status" className="py-3 text-center"><span aria-hidden className="mx-auto grid size-14 place-items-center rounded-pill bg-good-soft text-good"><Check size={30} /></span><p className="mt-3 text-xl font-bold">They are in your Saved section</p><p className="mt-1 text-ink-soft">The home has its own folder there, with these documents.</p><ButtonLink href={`/saved/folders/${folder}?tab=files`} className="mt-5 w-full">Open the folder</ButtonLink></div>
                    : signedIn ? <form noValidate className="space-y-4" onSubmit={(event) => { event.preventDefault(); void ask(); }}><p>You get: <strong className="font-semibold">{all.ask.join(', ')}</strong>.</p><div><label className="flex cursor-pointer items-start gap-3"><input type="checkbox" checked={agree} onChange={(event) => { setAgree(event.target.checked); setWrong(null); }} aria-invalid={wrong !== null} className="mt-0.5 size-6 shrink-0 accent-action" /><span>{all.agreement}</span></label>{wrong && <p role="alert" className="mt-1.5 text-sm font-medium text-bad">{wrong}</p>}</div><Button type="submit" busy={busy} busyText="One moment" className="min-h-13 w-full">Send them to me</Button></form>
                        : <div className="grid justify-items-center gap-3 text-center"><p>Join free, and the home and its documents wait in your Saved section.<span className="max-sm:hidden"> Point your phone camera at the code, or go on here.</span></p><Qr link={all.link} label="Code to join and get the documents" className="size-44 max-sm:hidden" /><p className="text-sm text-ink-soft">By going on you agree: {all.agreement}</p><div className="grid w-full grid-cols-2 gap-2.5"><Button look="line" onClick={() => go('login')}>Sign in</Button><Button onClick={() => go('join')}>Join free</Button></div></div>}
            </Dialog>
        </>
    );
}

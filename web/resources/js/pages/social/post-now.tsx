import { Link } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import { sendForm } from '@/lib/post-json';
import { Button } from '@/ui/button';
import { Check, CircleAlert, ExternalLink } from '@/ui/icons';
import { PlaceSign, signs, type Account, type Sent } from './parts';

const newKey = () => (typeof crypto.randomUUID === 'function' ? crypto.randomUUID() : `${Date.now()}-${Math.random().toString(36).slice(2, 12)}`);

/** The connected accounts under a post. One press, and it goes to every chosen one, without opening it. */
export function PostNow({ src, accounts, body }: { src: string; accounts: Account[]; body: Record<string, unknown> }) {
    const good = accounts.filter((one) => !one.isBroken);
    const [chosen, setChosen] = useState<number[]>(good.map((one) => one.id));
    const [sent, setSent] = useState<Sent[] | null>(null);
    const [ids, setIds] = useState<number[]>([]);
    const [busy, setBusy] = useState(false);
    const [problem, setProblem] = useState<string | null>(null);
    const key = useRef(newKey());
    const waits = ids.length > 0 && (sent === null || sent.some((one) => one.state === 'waiting' || one.state === 'sending'));
    useEffect(() => {
        if (!waits) return;
        const timer = setInterval(() => { void fetch(`/social/state?${ids.map((id) => `ids[]=${id}`).join('&')}`, { headers: { Accept: 'application/json' } }).then((one) => (one.ok ? (one.json() as Promise<Sent[]>) : null)).then((one) => one && setSent(one)).catch(() => undefined); }, 2500);
        return () => clearInterval(timer);
    }, [waits, ids]);
    const post = async () => {
        setBusy(true); setProblem(null);
        const answer = await sendForm<number[]>(`${src}/now`, { ...body, accounts: chosen, key: key.current });
        setBusy(false);
        // After a fault the same key is sent again, so nothing goes out twice.
        if (answer.ok) { setIds(answer.answer); setSent(null); key.current = newKey(); } else setProblem(Object.values(answer.errors)[0] ?? 'That did not work.');
    };
    if (accounts.length === 0) return <p className="rounded-2xl bg-canvas px-4 py-3"><Link href="/social" className="font-semibold text-action-dark hover:underline">Connect your Facebook Page, Instagram or LinkedIn</Link> once, and post from here with one press.</p>;
    return (
        <section aria-label="Post now" className="rounded-2xl border border-line p-3.5">
            <p className="mb-2 font-bold">Post now, without opening them</p>
            <div className="grid gap-1.5">{accounts.map((one) => { const on = chosen.includes(one.id); const state = sent?.find((line) => line.place === one.place && line.name === one.name); return (
                <label key={one.id} className={`flex min-h-13 items-center gap-3 rounded-control px-2.5 ${one.isBroken ? 'opacity-70' : 'cursor-pointer hover:bg-canvas'}`}><input type="checkbox" checked={on} disabled={one.isBroken || waits} onChange={() => setChosen(on ? chosen.filter((id) => id !== one.id) : [...chosen, one.id])} className="size-5 accent-action" /><PlaceSign place={one.place} size={34} /><span className="min-w-0 flex-1"><strong className="block truncate leading-tight font-semibold">{one.name}</strong><span className="text-sm text-ink-soft">{signs[one.place].label}</span></span>
                    {one.isBroken ? <Link href="/social" className="font-medium text-action-dark hover:underline">Connect again</Link> : state?.state === 'done' ? (state.address ? <a href={state.address} target="_blank" rel="noopener" className="flex min-h-11 items-center gap-1.5 font-semibold text-good">Posted<ExternalLink size={15} aria-hidden /></a> : <span className="flex items-center gap-1.5 font-semibold text-good"><Check size={16} aria-hidden />Posted</span>) : state?.state === 'failed' ? <CircleAlert size={19} aria-label="Not posted" className="text-bad" /> : waits && on ? <span className="text-sm text-ink-soft">Posting</span> : null}
                </label>); })}</div>
            <div aria-live="polite">{sent?.filter((one) => one.state === 'failed').map((one) => <p key={one.id} className="mt-2 text-sm font-medium text-bad">{one.name}: {one.why}</p>)}{problem && <p className="mt-2 text-sm font-medium text-bad">{problem}</p>}</div>
            <Button className="mt-3 w-full" busy={busy || waits} busyText="Posting" disabled={chosen.length === 0} onClick={() => void post()}>{chosen.length === 1 ? 'Post now' : `Post to ${chosen.length} places`}</Button>
        </section>
    );
}

import { Link, router } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { formatDate } from '@/lib/format';
import { Button, ButtonLink } from '@/ui/button';
import { Dialog } from '@/ui/dialog';
import { UserRound } from '@/ui/icons';
import { TextButton } from '@/ui/text-button';

export type Agent = { id: number; name: string; slug: string; photo: string | null; agency: string | null };
export type Gift = { name: string; email: string; sentAt: string | null; until: string };

const Face = ({ one, size }: { one: Agent; size: string }) => one.photo ? <img src={one.photo} alt="" className={`${size} shrink-0 rounded-pill object-cover`} /> : <span aria-hidden className={`${size} grid shrink-0 place-items-center rounded-pill bg-action-soft text-action-dark`}><UserRound size={26} /></span>;

/** Whom the owner calls their agent. It binds nobody, and they can change it with two presses. */
export function MyAgent({ at, agent }: { at: string; agent: Agent | null }) {
    const [open, setOpen] = useState(false);
    const [find, setFind] = useState('');
    const [found, setFound] = useState<Agent[]>([]);
    useEffect(() => {
        if (find.trim().length < 2) return;
        const stop = new AbortController();
        const timer = setTimeout(() => void fetch(`/property-card/agents?find=${encodeURIComponent(find.trim())}`, { headers: { Accept: 'application/json' }, signal: stop.signal }).then((answer) => answer.json()).then((answer: { agents: Agent[] }) => setFound(answer.agents)).catch(() => undefined), 300);
        return () => { clearTimeout(timer); stop.abort(); };
    }, [find]);
    const choose = (id: number | null) => router.put(`${at}/agent`, { agent: id }, { preserveScroll: true, onSuccess: () => setOpen(false) });
    return (
        <section className="mt-3 flex flex-wrap items-center gap-4 rounded-3xl bg-surface p-4.5 shadow-sm ring-1 ring-line">
            {agent ? <><Face one={agent} size="size-14" /><p className="min-w-0 flex-1 basis-40"><span className="text-ink-soft">Your agent</span><strong className="block truncate text-lg">{agent.name}</strong>{agent.agency && <span className="block truncate text-ink-soft">{agent.agency}</span>}</p><div className="flex gap-2.5 max-sm:w-full max-sm:*:flex-1"><ButtonLink look="line" href={`/agent/${agent.slug}`}>See page</ButtonLink><Button look="line" onClick={() => setOpen(true)}>Change</Button></div></>
                : <><span aria-hidden className="grid size-14 shrink-0 place-items-center rounded-pill bg-action-soft text-action-dark"><UserRound size={26} /></span><p className="min-w-0 flex-1 basis-40"><strong className="block text-lg">Do you have an agent?</strong><span className="text-ink-soft">Keep their name here. Only you see it.</span></p><Button look="line" className="max-sm:w-full" onClick={() => setOpen(true)}>Choose one</Button></>}
            <Dialog title="Your agent" open={open} onClose={() => setOpen(false)}>
                <label className="block"><span className="font-medium">Name of the agent or the agency</span><input type="search" value={find} onChange={(event) => setFind(event.target.value)} maxLength={60} className="mt-1.5 min-h-12 w-full rounded-control border border-line-strong bg-surface px-3.5" /></label>
                {find.trim().length >= 2 && <ul className="mt-3 max-h-80 overflow-y-auto">{found.length === 0 ? <li className="py-4 text-ink-soft">Nobody with this name.</li> : found.map((one) => <li key={one.id}><button type="button" onClick={() => choose(one.id)} className="flex min-h-16 w-full items-center gap-3 border-t border-line py-2 text-left hover:text-action-dark"><Face one={one} size="size-11" /><span className="min-w-0"><strong className="block truncate">{one.name}</strong><span className="block truncate text-ink-soft">{one.agency}</span></span></button></li>)}</ul>}
                <div className="mt-4 flex flex-wrap items-center justify-between gap-3"><Link href="/agents/compare" className="inline-flex min-h-11 items-center font-semibold text-action-dark underline">Compare agents</Link>{agent && <TextButton className="text-bad" onClick={() => choose(null)}>No agent</TextButton>}</div>
            </Dialog>
        </section>
    );
}

/** For the agent who started the card: who it is for, and the button that sends it. */
export function ForOwner({ at, gift, rooms, photos }: { at: string; gift: Gift; rooms: number; photos: number }) {
    const [problem, setProblem] = useState<string>();
    const [busy, setBusy] = useState(false);
    const send = () => { setBusy(true); setProblem(undefined); router.post(`${at}/send`, {}, { preserveScroll: true, onError: (wrong) => setProblem(wrong.send), onFinish: () => setBusy(false) }); };
    return (
        <section className="mt-4 flex flex-wrap items-center gap-4 rounded-3xl bg-action-soft p-4.5 sm:p-5"><p className="min-w-0 flex-1 basis-64"><strong className="block text-xl">For {gift.name}</strong>{gift.sentAt ? <>Sent to {gift.email} on {formatDate(gift.sentAt.slice(0, 10))}. We wait for their yes.</> : photos === 0 ? 'Take a photo of each room together. Then send it.' : `${rooms} rooms, ${photos} ${photos === 1 ? 'photo' : 'photos'}. With their yes it is theirs alone.`}<span className="block text-ink-soft">Without an answer we delete it on {formatDate(gift.until.slice(0, 10))}.</span>{problem && <span role="alert" className="block font-medium text-bad">{problem}</span>}</p><Button busy={busy} className="min-h-13 rounded-2xl max-sm:w-full" onClick={send}>{gift.sentAt ? 'Send it again' : 'Send it to the owner'}</Button></section>
    );
}

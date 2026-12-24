import { Link, usePage } from '@inertiajs/react';
import { ArrowRight, ArrowUp, Sparkles, ThumbsDown, ThumbsUp, X } from 'lucide-react';
import { useEffect, useRef, useState, type FormEvent } from 'react';
import { postJson, sendForm } from '@/lib/post-json';
import { Button, ButtonLink } from '@/ui/button';
import { Dialog } from '@/ui/dialog';
import { AskDialog } from './ask';
import { AskDesk } from './ask-desk';
import { BookDialog } from './book';

type Step = { kind: 'link' | 'book' | 'ask'; label: string; href?: string };
type Home = { id: number; slug: string; address: string; price: string; beds: number | null; baths: number | null; cars: number | null; photo: string | null };
type Answer = { id: number; state: 'found' | 'answered' | 'unknown' | 'refused'; text: string; ai: boolean; sources: { title: string; href: string }[]; points: string[]; items: { title: string; detail: string; action: string; href: string }[]; homes: Home[]; steps: Step[]; search: Record<string, unknown> };
type Turn = { question: string; answer: Answer | null; problem?: string; vote?: boolean; home: number | null };
type Shared = { assistant: boolean; help: boolean; auth: { user: { email: string } | null }; role: { key: string } | null; home?: { id: number; address: string }; market?: string };

const KEEP = 'ask-sre';
const works = ['agent', 'agency', 'staff', 'property-manager', 'advertiser'];

/** The talk stays while someone moves through the site, in this tab only, and never passes to the next person who signs in. */
function read(who: string): Turn[] {
    try {
        const kept = JSON.parse(sessionStorage.getItem(KEEP) ?? 'null') as { who: string; turns: Turn[] } | null;
        return kept?.who === who ? kept.turns : [];
    } catch { return []; }
}

export function AskSre({ dark = false }: { dark?: boolean }) {
    const { component, props } = usePage<Shared & Record<string, unknown>>();
    const [open, setOpen] = useState(false);
    if (!props.assistant) return null;
    const home = component === 'site/property' && props.home ? props.home : null;
    return (
        <>
            <button type="button" onClick={() => setOpen(true)} className={`flex min-h-11 min-w-11 shrink-0 items-center justify-center gap-2 rounded-pill font-semibold ${dark ? 'border border-line-strong px-3 text-action-dark hover:bg-canvas' : 'bg-action-soft px-3 text-action-dark hover:bg-[#d6e5fd] sm:px-4'}`}><Sparkles size={19} aria-hidden /><span className="max-sm:sr-only">Ask SRE</span></button>
            {open && <Panel home={home} rental={props.market === 'rent' || props.market === 'let'} close={() => setOpen(false)} />}
        </>
    );
}

function Panel({ home, rental, close }: { home: { id: number; address: string } | null; rental: boolean; close: () => void }) {
    const { auth, role, help } = usePage<Shared & Record<string, unknown>>().props;
    const who = auth.user?.email ?? '';
    const box = useRef<HTMLDialogElement>(null);
    const end = useRef<HTMLDivElement>(null);
    const [turns, setTurns] = useState<Turn[]>(() => read(who));
    const [typed, setTyped] = useState('');
    const [busy, setBusy] = useState(false);
    const [form, setForm] = useState<{ kind: 'book' | 'ask' | 'desk'; words: string } | null>(null);
    useEffect(() => { if (!box.current?.open) box.current?.showModal(); }, []);
    useEffect(() => {
        end.current?.scrollIntoView({ block: 'end' });
        try { sessionStorage.setItem(KEEP, JSON.stringify({ who, turns: turns.slice(-12) })); } catch { /* A private window may refuse. The talk still works. */ }
    }, [turns, who]);
    const ask = async (question: string) => {
        const words = question.trim();
        if (words.length < 2 || busy) return;
        const last = turns.at(-1);
        setTyped('');
        setBusy(true);
        setTurns((now) => [...now, { question: words, answer: null, home: home?.id ?? null }]);
        const answer = await sendForm<Answer>('/assistant/ask', { question: words, home: home?.id ?? null, before: last?.question ?? null, search: last?.answer?.search ?? {} });
        setBusy(false);
        setTurns((now) => now.map((one, index) => (index === now.length - 1 ? { ...one, answer: answer.ok ? answer.answer : null, problem: answer.ok ? undefined : Object.values(answer.errors)[0] } : one)));
    };
    const send = (event: FormEvent) => { event.preventDefault(); void ask(typed); };
    const vote = (id: number, helped: boolean) => { setTurns((now) => now.map((one) => (one.answer?.id === id ? { ...one, vote: helped } : one))); void postJson(`/assistant/answers/${id}`, { helped }); };
    const person = (turn: Turn, kind: 'book' | 'ask' | 'desk') => { if (turn.answer && kind !== 'book') void postJson(`/assistant/answers/${turn.answer.id}`, { handed: true }); setForm({ kind, words: turn.question }); };
    const ideas = home ? ['When can I see it?', 'What is the price?', 'How big is the land?'] : works.includes(role?.key ?? '') ? ['Who should I call first?', 'What do I do today?', 'How do I connect my CRM?'] : role?.key === 'admin' ? ['How do refunds work?', 'What does it cost to list a home?'] : ['3 bed homes under $800k', 'What does it cost to list a home?', 'How do I book a visit?'];
    return (
        <>
            <dialog ref={box} aria-label="Ask SRE" onClose={(event) => { if (event.target === box.current) close(); }} className="m-0 mt-auto flex h-[92dvh] max-h-none w-full max-w-none flex-col rounded-t-2xl bg-surface text-ink backdrop:bg-black/50 sm:mt-0 sm:ml-auto sm:h-dvh sm:w-[27rem] sm:rounded-none">
                <div className="flex items-center gap-3 border-b border-line px-5 py-3"><span aria-hidden className="grid size-10 shrink-0 place-items-center rounded-pill bg-action-soft text-action-dark"><Sparkles size={20} /></span><div className="min-w-0 flex-1"><h2 className="text-lg leading-tight font-bold">Ask SRE</h2><p className="truncate text-sm text-ink-soft">{home ? `About ${home.address}` : 'A person is one press away.'}</p></div><button type="button" onClick={() => box.current?.close()} aria-label="Close" className="-mr-2 grid size-11 place-items-center rounded-control text-ink-soft hover:bg-canvas"><X size={22} aria-hidden /></button></div>
                <div className="min-h-0 flex-1 overflow-y-auto px-5 py-4" role="log" aria-live="polite" aria-busy={busy}>
                    {turns.length === 0 && <p className="mb-4 text-xl font-bold">What do you want to know?</p>}
                    {turns.map((turn, index) => <Said key={index} turn={turn} here={home?.id ?? null} help={help} vote={vote} person={person} />)}
                    {(turns.length === 0 || (home !== null && !turns.some((one) => one.home === home.id))) && !busy && <ul className="grid gap-2">{ideas.map((one) => <li key={one}><button type="button" onClick={() => void ask(one)} className="flex min-h-12 w-full items-center justify-between gap-3 rounded-control border border-line-strong px-4 text-left font-medium hover:bg-canvas">{one}<ArrowRight size={18} aria-hidden className="shrink-0 text-ink-soft" /></button></li>)}</ul>}
                    <div ref={end} />
                </div>
                <form onSubmit={send} className="border-t border-line px-4 pt-3 pb-[max(0.75rem,env(safe-area-inset-bottom))]"><div className="relative"><input aria-label="Your question" maxLength={500} autoComplete="off" value={typed} onChange={(event) => setTyped(event.target.value)} placeholder="Type your question" className="min-h-13 w-full rounded-pill border border-line-strong bg-surface pr-14 pl-5 placeholder:text-ink-soft" /><button type="submit" disabled={busy || typed.trim().length < 2} aria-label="Send" className="absolute inset-y-1 right-1 grid w-11 place-items-center rounded-pill bg-action text-white disabled:opacity-40"><ArrowUp size={21} aria-hidden /></button></div><div className="mt-1.5 flex min-h-6 items-center justify-between gap-3 text-sm text-ink-soft"><p>Never type a password or a card number.</p>{turns.length > 0 && <button type="button" onClick={() => setTurns([])} className="-my-2.5 min-h-11 shrink-0 font-medium text-action-dark hover:underline">Start again</button>}</div></form>
            </dialog>
            {home && <><BookDialog home={home.id} address={home.address} first={null} open={form?.kind === 'book'} onClose={() => setForm(null)} /><AskDialog open={form?.kind === 'ask'} onClose={() => setForm(null)} title={home.address} kind="home" id={home.id} rental={rental} words={form?.words} /></>}
            <Dialog title="Ask a person at SRE" open={form?.kind === 'desk'} onClose={() => setForm(null)}><AskDesk title={form?.words} done={() => setForm(null)} /></Dialog>
        </>
    );
}

function Said({ turn, here, help, vote, person }: { turn: Turn; here: number | null; help: boolean; vote: (id: number, helped: boolean) => void; person: (turn: Turn, kind: 'book' | 'ask' | 'desk') => void }) {
    const { answer } = turn;
    // A button for another home would open the wrong form, so it goes when that page goes.
    const steps = answer?.steps.filter((one) => one.kind === 'link' || turn.home === here) ?? [];
    const sources = answer?.sources.filter((one) => here === null || !one.href.startsWith('/property/')) ?? [];
    const desk = help && answer?.state !== 'found' && !steps.some((one) => one.kind === 'ask');
    return (
        <div className="mb-6">
            <p className="ml-auto w-fit max-w-[85%] rounded-2xl rounded-br-sm bg-action px-4 py-2.5 text-white wrap-anywhere">{turn.question}</p>
            {!answer && <p className="mt-3 text-ink-soft">{turn.problem ?? 'One moment'}</p>}
            {answer && <div className="mt-3">
                <p className="text-lg wrap-anywhere">{answer.text}</p>
                {answer.points.length > 0 && <ul className="mt-2 grid gap-1.5">{answer.points.map((one) => <li key={one} className="rounded-control bg-canvas px-3.5 py-2">{one}</li>)}</ul>}
                {answer.homes.length > 0 && <ul className="mt-3 grid gap-2.5">{answer.homes.map((one) => <li key={one.id}><Link href={`/property/${one.slug}`} className="flex gap-3 rounded-card border border-line p-2 hover:border-action">{one.photo ? <img src={one.photo} alt="" loading="lazy" className="h-20 w-26 shrink-0 rounded-control object-cover" /> : <span aria-hidden className="h-20 w-26 shrink-0 rounded-control bg-canvas" />}<span className="min-w-0 self-center"><strong className="block">{one.price}</strong><span className="line-clamp-2 leading-snug">{one.address}</span><span className="block text-sm text-ink-soft">{[one.beds && `${one.beds} bed`, one.baths && `${one.baths} bath`, one.cars && `${one.cars} car`].filter(Boolean).join(', ')}</span></span></Link></li>)}</ul>}
                {answer.items.length > 0 && <ol className="mt-2">{answer.items.map((one) => <li key={one.href + one.title} className="flex items-center gap-3 border-t border-line py-2.5 first:border-0"><span className="min-w-0 flex-1"><strong className="block font-semibold wrap-anywhere">{one.title}</strong><span className="block text-ink-soft">{one.detail}</span></span><ButtonLink href={one.href} look="line" className="w-24 shrink-0 px-2">{one.action}</ButtonLink></li>)}</ol>}
                {(steps.length > 0 || desk) && <div className="mt-3 grid gap-2">{steps.map((one, index) => (one.kind !== 'link' ? <Button key={one.label} look={index === 0 ? 'action' : 'line'} onClick={() => person(turn, one.kind as 'book' | 'ask')}>{one.label}</Button> : one.href?.startsWith('http') ? <a key={one.label} href={one.href} target="_blank" rel="noopener" className="flex min-h-11 items-center justify-center rounded-control border border-line-strong px-5 font-semibold hover:bg-canvas">{one.label}</a> : <ButtonLink key={one.label} href={one.href ?? '/'} look={index === 0 ? 'action' : 'line'}>{one.label}</ButtonLink>))}{desk && <Button look="line" onClick={() => person(turn, 'desk')}>Ask a person</Button>}</div>}
                {sources.length > 0 && <p className="mt-1 flex flex-wrap items-center gap-x-3 text-ink-soft">From{sources.map((one) => <Link key={one.href + one.title} href={one.href} className="inline-flex min-h-11 items-center font-medium text-action-dark underline">{one.title}</Link>)}</p>}
                <div className="mt-1 flex min-h-11 items-center gap-1 text-sm text-ink-soft">{turn.vote === undefined ? <><span className="mr-1">Did this help?</span><button type="button" aria-label="Yes, it helped" onClick={() => vote(answer.id, true)} className="grid size-11 place-items-center rounded-control hover:bg-canvas"><ThumbsUp size={18} aria-hidden /></button><button type="button" aria-label="No, it did not help" onClick={() => vote(answer.id, false)} className="grid size-11 place-items-center rounded-control hover:bg-canvas"><ThumbsDown size={18} aria-hidden /></button></> : <span>Thank you.</span>}{answer.ai && <span className="ml-auto">Written by AI. Check the page.</span>}</div>
            </div>}
        </div>
    );
}

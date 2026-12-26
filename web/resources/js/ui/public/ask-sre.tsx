import { Link, usePage } from '@inertiajs/react';
import { ArrowRight, ArrowUp, ThumbsDown, ThumbsUp, X } from 'lucide-react';
import { useEffect, useRef, useState, type FormEvent, type ReactNode } from 'react';
import { postJson, sendForm } from '@/lib/post-json';
import { Button, ButtonLink } from '@/ui/button';
import { ChatMark } from '@/ui/chat-mark';
import { Dialog } from '@/ui/dialog';
import { AskDialog } from './ask';
import { AskDesk } from './ask-desk';
import { BookDialog } from './book';
import { CallDialog, Face, type CallTo } from './call-dialog';

type Step = { kind: 'link' | 'book' | 'ask'; label: string; href?: string };
type Home = { id: number; slug: string; address: string; price: string; beds: number | null; baths: number | null; cars: number | null; photo: string | null };
type Answer = { id: number; state: 'found' | 'answered' | 'unknown' | 'refused'; text: string; ai: boolean; sources: { title: string; href: string }[]; points: string[]; items: { title: string; detail: string; action: string; href: string }[]; homes: Home[]; steps: Step[]; search: Record<string, unknown>; note?: string | null; call?: (CallTo & { label: string }) | null; invite?: { text: string; label: string; href: string } | null };
type Person = CallTo & { name: string; photo: string | null };
type Turn = { question: string; answer: Answer | null; problem?: string; vote?: boolean; home: number | null };
type Shared = { assistant: boolean; assistantCalls: boolean; agent?: { id: number; name: string }; help: boolean; auth: { user: { email: string } | null }; role: { key: string } | null; home?: { id: number; address: string }; market?: string };

const KEEP = 'ask-sre';
const TIP = 'ask-sre-tip';
const works = ['agent', 'agency', 'staff', 'property-manager', 'advertiser'];

/** The talk stays while someone moves through the site, in this tab only, and never passes to the next person who signs in. */
type Kept = { who: string; chat: string; turns: Turn[] };
const fresh = (who: string): Kept => ({ who, chat: Math.random().toString(36).slice(2).padEnd(10, '0') + Date.now().toString(36), turns: [] });
function read(who: string): Kept {
    try {
        const kept = JSON.parse(sessionStorage.getItem(KEEP) ?? 'null') as Kept | null;
        return kept?.who === who && kept.chat ? kept : fresh(who);
    } catch { return fresh(who); }
}

/** One round button at the bottom right, on every page. It steps aside while someone scrolls down or types, and stands above a bar with buttons. */
export function AskSre({ menu = false }: { menu?: boolean }) {
    const { component, props } = usePage<Shared & Record<string, unknown>>();
    const [open, setOpen] = useState(false);
    const away = useStepAside();
    // A link to the assistant of an agent opens it at once.
    useEffect(() => {
        const timer = setTimeout(() => { if (new URLSearchParams(window.location.search).get('ask') === '1') setOpen(true); }, 0);
        return () => clearTimeout(timer);
    }, []);
    const [tip, hideTip] = useTip(props.assistant && !open);
    if (!props.assistant) return null;
    const home = component === 'site/property' && props.home ? props.home : null;
    const page = component === 'site/agent' && props.agent ? props.agent : null;
    const show = () => { hideTip(); setOpen(true); };
    const place = `ask-sre fixed z-20 transition duration-200 print:hidden ${away ? 'max-lg:translate-y-24 max-lg:opacity-0' : ''}`;
    return (
        <>
            <button type="button" onClick={show} data-ask={menu ? 'menu' : 'page'} className={`${place} group right-4 grid size-15 place-items-center rounded-pill bg-action text-white shadow-lg ring-2 ring-white hover:bg-action-dark focus-visible:translate-y-0 focus-visible:opacity-100 lg:right-6`}>
                <ChatMark size={32} /><span className="sr-only">Ask SRE</span>
                {!tip && <span aria-hidden className="pointer-events-none absolute right-18 rounded-control bg-ink px-3 py-1.5 text-sm font-semibold whitespace-nowrap opacity-0 transition group-hover:opacity-100 group-focus-visible:opacity-100 max-lg:hidden">Ask SRE</span>}
            </button>
            {tip && !open && <div data-ask={menu ? 'menu' : 'page'} className={`${place} right-21 mb-2 flex items-center rounded-2xl rounded-br-sm border border-line bg-surface text-ink shadow-lg lg:right-24`}>
                <button type="button" onClick={show} className="min-h-11 pl-4 text-left font-semibold">{home ? 'Questions about this home?' : page ? `Questions for ${page.name.split(' ')[0]}?` : 'Need help? Ask me.'}</button>
                <button type="button" onClick={hideTip} aria-label="Hide this tip" className="grid size-11 place-items-center text-ink-soft hover:text-ink"><X size={16} aria-hidden /></button>
            </div>}
            {open && <Panel home={home} page={page} rental={props.market === 'rent' || props.market === 'let'} close={() => setOpen(false)} />}
        </>
    );
}

/** A short invitation beside the button: after five seconds, for twelve seconds, once in a visit. */
function useTip(may: boolean): [boolean, () => void] {
    const [tip, setTip] = useState(false);
    const hide = () => { setTip(false); try { sessionStorage.setItem(TIP, '1'); } catch { /* A private window may refuse. */ } };
    useEffect(() => {
        if (!may) return;
        try { if (sessionStorage.getItem(TIP) !== null || sessionStorage.getItem(KEEP) !== null) return; } catch { return; }
        const show = setTimeout(() => setTip(true), 5000);
        const end = setTimeout(hide, 17000);
        return () => { clearTimeout(show); clearTimeout(end); };
    }, [may]);
    return [tip, hide];
}

/** True on a phone while the page moves down, or while someone types. */
function useStepAside(): boolean {
    const [away, setAway] = useState(false);
    useEffect(() => {
        let last = window.scrollY;
        const moved = () => {
            const now = window.scrollY;
            const atEnd = now + window.innerHeight >= document.documentElement.scrollHeight - 24;
            if (Math.abs(now - last) > 12 || atEnd) { setAway(now > last && now > 80 && !atEnd); last = now; }
        };
        const typing = () => setAway(document.activeElement instanceof HTMLElement && document.activeElement.matches('input:not([type=checkbox], [type=radio]), textarea, select'));
        window.addEventListener('scroll', moved, { passive: true });
        document.addEventListener('focusin', typing);
        document.addEventListener('focusout', typing);
        return () => { window.removeEventListener('scroll', moved); document.removeEventListener('focusin', typing); document.removeEventListener('focusout', typing); };
    }, []);
    return away;
}

function Panel({ home, page, rental, close }: { home: { id: number; address: string } | null; page: { id: number; name: string } | null; rental: boolean; close: () => void }) {
    const { auth, role, help, assistantCalls } = usePage<Shared & Record<string, unknown>>().props;
    const who = auth.user?.email ?? '';
    const box = useRef<HTMLDialogElement>(null);
    const last = useRef<HTMLDivElement>(null);
    const [{ chat, turns }, setKept] = useState<Kept>(() => read(who));
    const setTurns = (change: (now: Turn[]) => Turn[]) => setKept((now) => ({ ...now, turns: change(now.turns) }));
    const [person, setPerson] = useState<Person | null>(null);
    const [calling, setCalling] = useState<(CallTo & { words: string }) | null>(null);
    const [typed, setTyped] = useState('');
    const [busy, setBusy] = useState(false);
    const [form, setForm] = useState<{ kind: 'book' | 'ask' | 'desk'; words: string } | null>(null);
    const place = { home: home?.id ?? null, page: page?.id ?? null };
    const query = `${home ? `home=${home.id}` : ''}${page ? `page=${page.id}` : ''}`;
    useEffect(() => {
        if (!assistantCalls) return;
        void fetch(`/assistant/who?${query}`, { headers: { Accept: 'application/json' } }).then(async (answer) => { if (answer.ok) setPerson(((await answer.json()) as { person: Person | null }).person); }).catch(() => undefined);
    }, [assistantCalls, query]);
    useEffect(() => { if (!box.current?.open) box.current?.showModal(); }, []);
    useEffect(() => {
        // Show the last question at the top, so its answer reads from its first line.
        last.current?.querySelector(':scope > [data-turn]:last-of-type')?.scrollIntoView({ block: 'start' });
        try { sessionStorage.setItem(KEEP, JSON.stringify({ who, chat, turns: turns.slice(-12) })); } catch { /* A private window may refuse. The talk still works. */ }
    }, [turns, who, chat]);
    const ask = async (question: string) => {
        const words = question.trim();
        if (words.length < 2 || busy) return;
        const before = turns.at(-1);
        setTyped('');
        setBusy(true);
        setTurns((now) => [...now, { question: words, answer: null, home: home?.id ?? null }]);
        const answer = await sendForm<Answer>('/assistant/ask', { question: words, ...place, chat, before: before?.question ?? null, search: before?.answer?.search ?? {}, talk: turns.filter((one) => one.answer).slice(-6).map((one) => ({ q: one.question, a: (one.answer?.text ?? '').slice(0, 1400) })) });
        setBusy(false);
        setTurns((now) => now.map((one, index) => (index === now.length - 1 ? { ...one, answer: answer.ok ? answer.answer : null, problem: answer.ok ? undefined : Object.values(answer.errors)[0] } : one)));
    };
    const send = (event: FormEvent) => { event.preventDefault(); void ask(typed); };
    const vote = (id: number, helped: boolean) => { setTurns((now) => now.map((one) => (one.answer?.id === id ? { ...one, vote: helped } : one))); void postJson(`/assistant/answers/${id}`, { helped }); };
    const hand = (turn: Turn, kind: 'book' | 'ask' | 'desk') => { if (turn.answer) void postJson(`/assistant/answers/${turn.answer.id}`, kind === 'book' ? { visit: true } : { handed: true }); setForm({ kind, words: turn.question }); };
    const ideas = home ? ['When can I see it?', 'What is the price?', 'How big is the land?'] : page ? [`What homes does ${page.name.split(' ')[0]} have?`, 'I want to sell my home', 'Can someone call me?'] : works.includes(role?.key ?? '') ? ['Who should I call first?', 'What do I do today?', 'How do I connect my CRM?'] : role?.key === 'admin' ? ['How do refunds work?', 'What does it cost to list a home?'] : assistantCalls ? ['3 bed homes under $800k', 'I want to sell my home', 'How do I join?'] : ['3 bed homes under $800k', 'What does it cost to list a home?', 'How do I book a visit?'];
    return (
        <>
            <dialog ref={box} aria-label="Ask SRE" onClose={(event) => { if (event.target === box.current) close(); }} className="m-0 mt-auto flex h-[92dvh] max-h-none w-full max-w-none flex-col overflow-hidden rounded-t-2xl bg-surface text-ink shadow-2xl backdrop:bg-black/50 sm:mr-6 sm:mb-6 sm:ml-auto sm:h-[min(46rem,calc(100dvh-3rem))] sm:w-[27rem] sm:rounded-2xl sm:backdrop:bg-black/25">
                <div className="flex items-center gap-3 bg-action px-5 py-3.5 text-white"><span aria-hidden className="grid size-11 shrink-0 place-items-center rounded-pill bg-white text-action"><ChatMark size={26} /></span><div className="min-w-0 flex-1"><h2 className="text-lg leading-tight font-bold">Ask SRE</h2><p className="truncate text-sm">{home ? `About ${home.address}` : 'AI helper. People help too.'}</p></div><button type="button" onClick={() => box.current?.close()} aria-label="Close" className="-mr-2 grid size-11 place-items-center rounded-control hover:bg-white/15"><X size={22} aria-hidden /></button></div>
                <div ref={last} className="min-h-0 flex-1 scroll-py-4 overflow-y-auto px-5 py-4" role="log" aria-live="polite" aria-busy={busy}>
                    {turns.length === 0 && <div className="mb-5"><Bubble><p className="text-lg">{home ? 'Hi. Ask me anything about this home.' : page ? `Hi. Ask me about ${page.name} and the homes they sell.` : works.includes(role?.key ?? '') || role?.key === 'admin' ? 'Hi. Ask me about your work, or how something here works.' : 'Hi. Ask me about homes, prices, or how something here works.'}</p></Bubble></div>}
                    {turns.map((turn, index) => <Said key={index} turn={turn} here={home?.id ?? null} help={help} vote={vote} person={hand} call={(to) => setCalling({ ...to, words: turn.question })} />)}
                    {(turns.length === 0 || (home !== null && !turns.some((one) => one.home === home.id))) && !busy && <ul className="grid gap-2" aria-label="Questions to start with">{ideas.map((one) => <li key={one}><button type="button" onClick={() => void ask(one)} className="flex min-h-12 w-full items-center justify-between gap-3 rounded-pill border border-action bg-surface px-5 text-left font-medium text-action-dark hover:bg-action-soft">{one}<ArrowRight size={18} aria-hidden className="shrink-0" /></button></li>)}</ul>}
                </div>
                {person && <div className="flex items-center gap-3 border-t border-line bg-canvas px-4 py-2.5"><Face name={person.name} photo={person.photo} /><p className="min-w-0 flex-1 leading-tight"><strong className="block truncate">{person.name}</strong><span className="text-sm text-ink-soft">can call you</span></p><Button className="shrink-0 px-4" onClick={() => setCalling({ kind: person.kind, id: person.id, about: person.about, words: turns.at(-1)?.question ?? '' })}>Book a call</Button></div>}
                <form onSubmit={send} className="border-t border-line px-4 pt-3 pb-[max(0.75rem,env(safe-area-inset-bottom))]"><div className="relative"><input aria-label="Your question" maxLength={500} autoComplete="off" value={typed} onChange={(event) => setTyped(event.target.value)} placeholder="Type your question" className="min-h-13 w-full rounded-pill border border-line-strong bg-surface pr-14 pl-5 placeholder:text-ink-soft" /><button type="submit" disabled={busy || typed.trim().length < 2} aria-label="Send" className="absolute inset-y-1 right-1 grid w-11 place-items-center rounded-pill bg-action text-white disabled:opacity-40"><ArrowUp size={21} aria-hidden /></button></div><div className="mt-1.5 flex min-h-6 items-center justify-between gap-3 text-sm text-ink-soft"><p>{home || page ? 'The agent may see questions, without your name.' : 'Never type a password or a card number.'}</p>{turns.length > 0 && <button type="button" onClick={() => setKept(fresh(who))} className="-my-2.5 min-h-11 shrink-0 font-medium text-action-dark hover:underline">Start again</button>}</div></form>
            </dialog>
            {home && <><BookDialog home={home.id} address={home.address} first={null} open={form?.kind === 'book'} onClose={() => setForm(null)} /><AskDialog open={form?.kind === 'ask'} onClose={() => setForm(null)} title={home.address} kind="home" id={home.id} rental={rental} words={form?.words} /></>}
            <CallDialog to={calling} words={calling?.words} onClose={() => setCalling(null)} {...place} chat={chat} />
            <Dialog title="Ask a person at SRE" open={form?.kind === 'desk'} onClose={() => setForm(null)}><AskDesk title={form?.words} done={() => setForm(null)} /></Dialog>
        </>
    );
}

function Said({ turn, here, help, vote, person, call }: { turn: Turn; here: number | null; help: boolean; vote: (id: number, helped: boolean) => void; person: (turn: Turn, kind: 'book' | 'ask' | 'desk') => void; call: (to: CallTo) => void }) {
    const { answer } = turn;
    // A button for another home would open the wrong form, so it goes when that page goes.
    const steps = answer?.steps.filter((one) => one.kind === 'link' || turn.home === here) ?? [];
    const sources = answer?.sources.filter((one) => here === null || !one.href.startsWith('/property/')) ?? [];
    const wish = answer?.call ?? null;
    const desk = help && wish?.kind !== 'sre' && answer?.state !== 'found' && !answer?.note && !steps.some((one) => one.kind === 'ask');
    return (
        <div data-turn className="mb-6">
            <p className="ml-auto w-fit max-w-[85%] rounded-2xl rounded-br-sm bg-action px-4 py-2.5 text-white wrap-anywhere">{turn.question}</p>
            {!answer && <div className="mt-3"><Speaker /><Bubble>{turn.problem ?? <Typing />}</Bubble></div>}
            {answer && <div className="mt-3">
                <Speaker /><Bubble><Words text={answer.text} /></Bubble>
                {answer.note && <p className="mt-2 border-l-4 border-line-strong pl-3 text-ink-soft">{answer.note}</p>}
                {answer.points.length > 0 && <ul className="mt-2 grid gap-1.5">{answer.points.map((one) => <li key={one} className="rounded-control bg-canvas px-3.5 py-2">{one}</li>)}</ul>}
                {answer.homes.length > 0 && <ul className="mt-3 grid gap-2.5">{answer.homes.map((one) => <li key={one.id}><Link href={`/property/${one.slug}`} className="flex gap-3 rounded-card border border-line p-2 hover:border-action">{one.photo ? <img src={one.photo} alt="" loading="lazy" className="h-20 w-26 shrink-0 rounded-control object-cover" /> : <span aria-hidden className="h-20 w-26 shrink-0 rounded-control bg-canvas" />}<span className="min-w-0 self-center"><strong className="block">{one.price}</strong><span className="line-clamp-2 leading-snug">{one.address}</span><span className="block text-sm text-ink-soft">{[one.beds && `${one.beds} bed`, one.baths && `${one.baths} bath`, one.cars && `${one.cars} car`].filter(Boolean).join(', ')}</span></span></Link></li>)}</ul>}
                {answer.items.length > 0 && <ol className="mt-2">{answer.items.map((one) => <li key={one.href + one.title} className="flex items-center gap-3 border-t border-line py-2.5 first:border-0"><span className="min-w-0 flex-1"><strong className="block font-semibold wrap-anywhere">{one.title}</strong><span className="block text-ink-soft">{one.detail}</span></span><ButtonLink href={one.href} look="line" className="w-24 shrink-0 px-2">{one.action}</ButtonLink></li>)}</ol>}
                {(steps.length > 0 || desk || wish) && <div className="mt-3 grid gap-2">{wish && <Button onClick={() => call(wish)}>{wish.label}</Button>}{steps.map((one, index) => (one.kind !== 'link' ? <Button key={one.label} look={index === 0 && !wish ? 'action' : 'line'} onClick={() => person(turn, one.kind as 'book' | 'ask')}>{one.label}</Button> : one.href?.startsWith('http') ? <a key={one.label} href={one.href} target="_blank" rel="noopener" className="flex min-h-11 items-center justify-center rounded-control border border-line-strong px-5 font-semibold hover:bg-canvas">{one.label}</a> : <ButtonLink key={one.label} href={one.href ?? '/'} look={index === 0 && !wish ? 'action' : 'line'}>{one.label}</ButtonLink>))}{desk && <Button look="line" onClick={() => person(turn, 'desk')}>Ask a person</Button>}</div>}
                {sources.length > 0 && <p className="mt-1 flex flex-wrap items-center gap-x-3 text-ink-soft">From{sources.map((one) => <Link key={one.href + one.title} href={one.href} className="inline-flex min-h-11 items-center font-medium text-action-dark underline">{one.title}</Link>)}</p>}
                {answer.invite && <div className="mt-3 rounded-card bg-action-soft p-4"><p>{answer.invite.text}</p><ButtonLink href={answer.invite.href} look="line" className="mt-2.5 w-full bg-surface">{answer.invite.label}</ButtonLink></div>}
                <div className="mt-1 flex min-h-11 items-center gap-1 text-sm text-ink-soft">{turn.vote === undefined ? <><span className="mr-1">Did this help?</span><button type="button" aria-label="Yes, it helped" onClick={() => vote(answer.id, true)} className="grid size-11 place-items-center rounded-control hover:bg-canvas"><ThumbsUp size={18} aria-hidden /></button><button type="button" aria-label="No, it did not help" onClick={() => vote(answer.id, false)} className="grid size-11 place-items-center rounded-control hover:bg-canvas"><ThumbsDown size={18} aria-hidden /></button></> : <span>Thank you.</span>}{answer.ai && <span className="ml-auto">{answer.note ? 'Written by AI.' : 'Written by AI. Check the page.'}</span>}</div>
            </div>}
        </div>
    );
}

/** Lines that start with a dash are steps. */
function Words({ text }: { text: string }) {
    const lines = text.split('\n').map((one) => one.trim()).filter(Boolean);
    const steps = lines.filter((one) => one.startsWith('- '));
    return <div className="space-y-2 text-lg wrap-anywhere">{lines.filter((one) => !one.startsWith('- ')).map((one) => <p key={one}>{one}</p>)}{steps.length > 0 && <ul className="list-disc space-y-1.5 pl-5">{steps.map((one) => <li key={one}>{one.slice(2)}</li>)}</ul>}</div>;
}

const Speaker = () => <p className="mb-1.5 flex items-center gap-2 text-sm font-semibold"><span aria-hidden className="grid size-7 place-items-center rounded-pill bg-action text-white"><ChatMark size={16} /></span>Ask SRE</p>;

const Bubble = ({ children }: { children: ReactNode }) => <div className="w-fit max-w-full rounded-2xl rounded-tl-sm bg-canvas px-4 py-3">{children}</div>;

const Typing = () => <><span className="sr-only">One moment</span><span aria-hidden className="flex h-6 items-center gap-1.5">{[0, 150, 300].map((wait) => <span key={wait} style={{ animationDelay: `${wait}ms` }} className="size-2 animate-bounce rounded-pill bg-ink-soft" />)}</span></>;

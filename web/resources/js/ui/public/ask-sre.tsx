import { Link, router, usePage } from '@inertiajs/react';
import { ArrowUp, Check, RotateCcw, ThumbsDown, ThumbsUp, X } from '@/ui/icons';
import { useEffect, useRef, useState, type FormEvent, type ReactNode } from 'react';
import { postJson, sendForm } from '@/lib/post-json';
import { Button } from '@/ui/button';
import { ChatMark } from '@/ui/chat-mark';
import { Dialog } from '@/ui/dialog';
import { AskDialog } from './ask';
import { AskDesk } from './ask-desk';
import { OwnerDialog, type OwnerOf } from './ask-owner';
import { BookDialog } from './book';
import { useVoice, VoiceButton, VoiceOn } from './speak';
import { CallDialog, Face, type CallTo } from './call-dialog';

type Step = { kind: 'link' | 'book' | 'ask' | 'owner'; label: string; href?: string };
type Home = { id: number; slug: string; address: string; price: string; beds: number | null; baths: number | null; cars: number | null; photo: string | null };
type Answer = { id: number; state: 'found' | 'answered' | 'unknown' | 'refused'; text: string; ai: boolean; sources: { title: string; href: string }[]; points: string[]; items: { title: string; detail: string; action: string; href: string }[]; homes: Home[]; steps: Step[]; search: Record<string, unknown>; note?: string | null; call?: (CallTo & { label: string }) | null; invite?: { text: string; label: string; href: string } | null; next?: string[]; plans?: Plan[] };
/** What will happen, before it happens. */
type Plan = { token: string; title: string; lines: { label: string; value: string }[]; button: string };
type Done = { text: string; label: string | null; href: string | null };
type Person = CallTo & { name: string; photo: string | null };
type Turn = { question: string; answer: Answer | null; problem?: string; vote?: boolean; home: number | null; stay?: number | null; done?: Done | 'no' };
type Shared = { assistant: boolean; assistantCalls: boolean; assistantVoice: boolean; agent?: { id: number; name: string }; help: boolean; auth: { user: { email: string } | null }; myRole: { key: string } | null; home?: { id: number; address: string }; stay?: OwnerOf; market?: string; menu?: { href: string }[] };

const KEEP = 'ask-sre';
const TIP = 'ask-sre-tip';
/** What fits the menu of this person. The same words work without AI. */
const jobs: [string, string][] = [['/tasks', 'What tasks are due today?'], ['/admin/work', 'What waits for a decision?'], ['/leads', 'Which leads wait for me?'], ['/my-visits', 'When is my next visit?'], ['/tasks', 'Create a task'], ['/inspections', 'Which inspections do I have today?'], ['/wallet', 'How much did I earn?'], ['/messages', 'Do I have new messages?'], ['/tasks', 'What can you do?']];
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
    const stay = component === 'stays/show' && props.stay ? { id: props.stay.id, name: props.stay.name, host: String(props.host) } : null;
    const show = () => { hideTip(); setOpen(true); };
    const place = `ask-sre fixed z-20 transition duration-200 print:hidden ${away ? 'max-lg:pointer-events-none max-lg:scale-75 max-lg:opacity-0' : ''}`;
    return (
        <>
            <button type="button" onClick={show} data-ask={menu ? 'menu' : 'page'} className={`${place} group right-4 grid size-15 place-items-center rounded-pill bg-action text-white shadow-lg ring-2 ring-white hover:bg-action-dark focus-visible:scale-100 focus-visible:opacity-100 lg:right-6`}>
                <ChatMark size={32} /><span className="sr-only">Ask SRE</span>
                {!tip && <span aria-hidden className="pointer-events-none absolute right-18 rounded-control bg-ink px-3 py-1.5 text-sm font-semibold whitespace-nowrap opacity-0 transition group-hover:opacity-100 group-focus-visible:opacity-100 max-lg:hidden">Ask SRE</span>}
            </button>
            {tip && !open && <div data-ask={menu ? 'menu' : 'page'} className={`${place} right-21 mb-2 flex items-center rounded-2xl rounded-br-sm border border-line bg-surface text-ink shadow-lg lg:right-24`}>
                <button type="button" onClick={show} className="min-h-11 pl-4 text-left font-semibold">{home || stay ? 'Questions about this home?' : page ? `Questions for ${page.name.split(' ')[0]}?` : 'Need help? Ask me.'}</button>
                <button type="button" onClick={hideTip} aria-label="Hide this tip" className="grid size-11 place-items-center text-ink-soft hover:text-ink"><X size={16} aria-hidden /></button>
            </div>}
            {open && <Panel home={home} page={page} stay={stay} inStays={component.startsWith('stays/')} rental={props.market === 'rent' || props.market === 'let'} office={menu} close={() => setOpen(false)} />}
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

function Panel({ home, page, stay, inStays, rental, office, close }: { home: { id: number; address: string } | null; page: { id: number; name: string } | null; stay: OwnerOf | null; inStays: boolean; rental: boolean; office: boolean; close: () => void }) {
    const { auth, myRole: role, help, assistantCalls, assistantVoice, menu } = usePage<Shared & Record<string, unknown>>().props;
    const who = auth.user?.email ?? '';
    const box = useRef<HTMLDialogElement>(null);
    const last = useRef<HTMLDivElement>(null);
    const [{ chat, turns }, setKept] = useState<Kept>(() => read(who));
    const setTurns = (change: (now: Turn[]) => Turn[]) => setKept((now) => ({ ...now, turns: change(now.turns) }));
    const [person, setPerson] = useState<Person | null>(null);
    const [calling, setCalling] = useState<(CallTo & { words: string }) | null>(null);
    const [typed, setTyped] = useState('');
    const [busy, setBusy] = useState(false);
    const field = useRef<HTMLTextAreaElement>(null);
    // What someone typed before stays; what they said comes after it.
    const voice = useVoice((words) => { setTyped((now) => `${now} ${words}`.trim().slice(0, 500)); setTimeout(() => field.current?.focus(), 0); });
    const speaks = assistantVoice && voice.can;
    const [form, setForm] = useState<{ kind: 'book' | 'ask' | 'desk' | 'owner'; words: string } | null>(null);
    const place = { home: home?.id ?? null, page: page?.id ?? null, stay: stay?.id ?? null };
    const query = `${home ? `home=${home.id}` : ''}${page ? `page=${page.id}` : ''}`;
    useEffect(() => {
        if (!assistantCalls) return;
        void fetch(`/assistant/who?${query}`, { headers: { Accept: 'application/json' } }).then(async (answer) => { if (answer.ok) setPerson(((await answer.json()) as { person: Person | null }).person); }).catch(() => undefined);
    }, [assistantCalls, query]);
    useEffect(() => { if (!box.current?.open) box.current?.showModal(); }, []);
    useEffect(() => {
        // Show the last question at the top, so its answer reads from its first line.
        // Only the talk moves: scrollIntoView would also push the title of the window out of sight on a phone.
        const talk = last.current;
        const turn = talk?.querySelector(':scope > [data-turn]:last-of-type');
        if (talk && turn) talk.scrollTop += turn.getBoundingClientRect().top - talk.getBoundingClientRect().top - 16;
        try { sessionStorage.setItem(KEEP, JSON.stringify({ who, chat, turns: turns.slice(-12) })); } catch { /* A private window may refuse. The talk still works. */ }
    }, [turns, who, chat]);
    const ask = async (question: string) => {
        const words = question.trim();
        if (words.length < 2 || busy) return;
        const before = turns.at(-1);
        setTyped('');
        setBusy(true);
        setTurns((now) => [...now, { question: words, answer: null, home: home?.id ?? null, stay: stay?.id ?? null }]);
        const answer = await sendForm<Answer>('/assistant/ask', { question: words, ...place, chat, office, at: office ? window.location.pathname.slice(0, 200) : null, before: before?.question ?? null, search: before?.answer?.search ?? {}, talk: turns.filter((one) => one.answer).slice(-6).map((one) => ({ q: one.question, a: (one.answer?.text ?? '').slice(0, 1400) })) });
        setBusy(false);
        setTurns((now) => now.map((one, index) => (index === now.length - 1 ? { ...one, answer: answer.ok ? answer.answer : null, problem: answer.ok ? undefined : Object.values(answer.errors)[0] } : one)));
    };
    const send = (event: FormEvent) => { event.preventDefault(); void ask(typed); };
    const vote = (id: number, helped: boolean) => { setTurns((now) => now.map((one) => (one.answer?.id === id ? { ...one, vote: helped } : one))); void postJson(`/assistant/answers/${id}`, { helped }); };
    const act = async (at: number, plan: Plan | null): Promise<string | null> => {
        const end = (done: Done | 'no') => setTurns((now) => now.map((one, index) => (index === at ? { ...one, done } : one)));
        if (plan === null) { end('no'); return null; }
        const answer = await sendForm<Done>('/assistant/do', { token: plan.token });
        if (!answer.ok) return Object.values(answer.errors)[0] ?? 'This did not work. Please try again.';
        end(answer.answer);
        // The page behind the chat shows it at once.
        router.reload();
        return null;
    };
    const hand = (turn: Turn, kind: 'book' | 'ask' | 'desk' | 'owner') => { if (turn.answer) void postJson(`/assistant/answers/${turn.answer.id}`, kind === 'book' ? { visit: true } : { handed: true }); setForm({ kind, words: turn.question }); };
    const ideas = office ? jobs.filter(([href]) => menu?.some((one) => one.href === href)).map(([, words]) => words) : stay ? ['How far is the beach?', 'Is there parking?', 'Can I bring my dog?'] : home ? ['When can I see it?', 'What is the price?', 'How big is the land?'] : page ? [`What homes does ${page.name.split(' ')[0]} have?`, 'I want to sell my home', 'Can someone call me?'] : works.includes(role?.key ?? '') ? ['Who should I call first?', 'What do I do today?', 'How do I connect my CRM?'] : role?.key === 'admin' ? ['How do refunds work?', 'What does it cost to list a home?'] : assistantCalls ? ['3 bed homes under $800k', 'I want to sell my home', 'How do I join?'] : ['3 bed homes under $800k', 'What does it cost to list a home?', 'How do I book a visit?'];
    // What fits after the last answer; otherwise what they did not ask yet.
    // While a button waits for a yes or a no, nothing else asks for attention.
    const waits = (turns.at(-1)?.answer?.plans ?? []).length > 0 && !turns.at(-1)?.done;
    const asked = turns.map((one) => one.question.toLowerCase());
    const more = turns.at(-1)?.answer?.next ?? [];
    const next = (more.length > 0 ? more : ideas).filter((one) => !asked.includes(one.toLowerCase())).slice(0, office ? 4 : 3);
    return (
        <>
            <dialog ref={box} aria-label="Ask SRE" onClose={(event) => { if (event.target === box.current) close(); }} className="m-0 mt-auto flex h-[92dvh] max-h-none w-full max-w-none flex-col overflow-hidden rounded-t-2xl bg-surface text-ink shadow-2xl backdrop:bg-black/50 sm:mr-6 sm:mb-6 sm:ml-auto sm:h-[min(41rem,calc(100dvh-3rem))] sm:w-[24.5rem] sm:rounded-2xl sm:backdrop:bg-black/25">
                <div className="flex items-center gap-3 bg-[linear-gradient(115deg,#0b4fc4,#0d6efd)] px-4 py-3 text-white"><span aria-hidden className="relative grid size-10 shrink-0 place-items-center rounded-pill bg-white text-action"><ChatMark size={23} /><span className="absolute -right-0.5 -bottom-0.5 size-3 rounded-pill border-2 border-[#0b5bd6] bg-[#35c98a]" /></span><div className="min-w-0 flex-1"><h2 className="text-[1.0625rem] leading-tight font-bold">Ask SRE</h2><p className="truncate text-[0.8125rem] text-white/90">{stay ? `About ${stay.name}` : home ? `About ${home.address}` : office ? 'Answers, and does it for you' : 'AI assistant, with people behind it'}</p></div>{turns.length > 0 && <button type="button" onClick={() => setKept(fresh(who))} aria-label="Start again" title="Start again" className="grid size-11 place-items-center rounded-control hover:bg-white/15"><RotateCcw size={19} aria-hidden /></button>}<button type="button" onClick={() => box.current?.close()} aria-label="Close" className="-mr-2 grid size-11 place-items-center rounded-control hover:bg-white/15"><X size={22} aria-hidden /></button></div>
                <div ref={last} className="min-h-0 flex-1 scroll-py-4 overflow-y-auto overscroll-contain px-4 py-4 text-[0.9375rem] leading-normal [scrollbar-color:#cbd5e1_transparent] [scrollbar-width:thin]" role="log" aria-live="polite" aria-busy={busy}>
                    {turns.length === 0 && <div className="mb-4 flex items-end gap-2"><Speaker /><Bubble><p>{stay ? `Hi. Ask me anything about this home. What I do not know goes to ${stay.host}, the owner.` : home ? 'Hi. Ask me anything about this home.' : page ? `Hi. Ask me about ${page.name} and the homes they sell.` : office || works.includes(role?.key ?? '') || role?.key === 'admin' ? 'Hi. Ask me about your work, or tell me what to do.' : 'Hi. Ask me about homes, prices, or how something here works.'}</p></Bubble></div>}
                    {turns.map((turn, index) => <Said key={index} turn={turn} here={home?.id ?? null} stay={stay?.id ?? null} help={help} vote={vote} act={(plan) => act(index, plan)} person={hand} call={(to) => setCalling({ ...to, words: turn.question })} />)}
                    {!busy && !waits && (turns.length === 0 || next.length > 0) && <ul className="flex flex-wrap justify-end gap-2" aria-label={turns.length === 0 ? 'Questions to start with' : 'Ask next'}>{next.map((one) => <li key={one}><button type="button" onClick={() => void ask(one)} className="min-h-11 rounded-2xl border border-action bg-surface px-3.5 py-1.5 text-left text-sm font-medium text-action-dark transition hover:bg-action hover:text-white">{one}</button></li>)}</ul>}
                </div>
                {person && <div className="flex items-center gap-3 border-t border-line bg-canvas px-4 py-2.5"><Face name={person.name} photo={person.photo} /><p className="min-w-0 flex-1 leading-tight"><strong className="block truncate">{person.name}</strong><span className="text-sm text-ink-soft">can call you</span></p><Button className="shrink-0 px-4" onClick={() => setCalling({ kind: person.kind, id: person.id, about: person.about, words: turns.at(-1)?.question ?? '' })}>Book a call</Button></div>}
                <form onSubmit={send} className="border-t border-line px-3 pt-2.5 pb-[max(0.75rem,env(safe-area-inset-bottom))]">{voice.state === 'on' || voice.state === 'wait' ? <VoiceOn voice={voice} /> : <div className="relative"><textarea ref={field} rows={1} aria-label="Your question" maxLength={500} value={typed} onChange={(event) => { setTyped(event.target.value); voice.clear(); }} placeholder={office ? 'Ask, or tell me what to do' : 'Ask anything'} className="block max-h-36 min-h-12 w-full resize-none overflow-y-auto rounded-3xl py-3 leading-6 [field-sizing:content] border border-line-strong bg-canvas pr-14 [&:has(+[aria-label=Speak])]:pr-25 pl-4.5 text-base placeholder:text-ink-soft focus:bg-surface sm:text-[0.9375rem]" onKeyDown={(event) => { if (event.key === 'Enter' && !event.shiftKey && !event.nativeEvent.isComposing) { event.preventDefault(); void ask(typed); } }} />{speaks && <VoiceButton voice={voice} disabled={busy} />}<button type="submit" disabled={busy || typed.trim().length < 2} aria-label="Send" className="absolute right-1 bottom-1 grid size-10 place-items-center rounded-pill bg-action text-white disabled:opacity-40"><ArrowUp size={20} aria-hidden /></button></div>}{voice.problem && <p role="alert" className="mt-1.5 text-center text-sm font-medium text-bad">{voice.problem}</p>}<p className="mt-1.5 text-center text-xs text-ink-soft">{voice.state !== 'off' ? 'OpenAI turns your voice into words. We do not keep the sound.' : home || page ? 'AI can be wrong. The agent may see questions, without your name.' : 'AI can be wrong. Never type a password or a card number.'}{speaks && voice.state === 'off' && ' Speech goes to OpenAI.'}</p></form>
            </dialog>
            {home && <><BookDialog home={home.id} address={home.address} first={null} open={form?.kind === 'book'} onClose={() => setForm(null)} /><AskDialog open={form?.kind === 'ask'} onClose={() => setForm(null)} title={home.address} kind="home" id={home.id} rental={rental} words={form?.words} /></>}
            {stay && form?.kind === 'owner' && <OwnerDialog stay={stay} words={form.words} open onClose={() => setForm(null)} />}
            <CallDialog to={calling} words={calling?.words} onClose={() => setCalling(null)} {...place} chat={chat} />
            <Dialog title="Ask a person at SRE" open={form?.kind === 'desk'} onClose={() => setForm(null)}><AskDesk title={form?.words} inStays={inStays} toOwner={stay ? (words) => setForm({ kind: 'owner', words }) : undefined} done={() => setForm(null)} /></Dialog>
        </>
    );
}

function Said({ turn, here, stay, help, vote, act, person, call }: { turn: Turn; here: number | null; stay: number | null; help: boolean; vote: (id: number, helped: boolean) => void; act: (plan: Plan | null) => Promise<string | null>; person: (turn: Turn, kind: 'book' | 'ask' | 'desk' | 'owner') => void; call: (to: CallTo) => void }) {
    const { answer } = turn;
    // A button for another home would open the wrong form, so it goes when that page goes.
    const steps = answer?.steps.filter((one) => one.kind === 'link' || (one.kind === 'owner' ? turn.stay === stay : turn.home === here)) ?? [];
    // One page to read more, and only when it says more than the answer did. No list of links.
    const read = answer?.sources.find((one) => one.href.startsWith('/help/') || (answer.state === 'found' && answer.homes.length === 0 && one.href.startsWith('/faqs'))) ?? null;
    const wish = answer?.call ?? null;
    const desk = help && wish?.kind !== 'sre' && answer?.state !== 'found' && !answer?.note && !steps.some((one) => one.kind === 'ask' || one.kind === 'owner');
    return (
        <div data-turn className="mb-4">
            <p className="ml-auto w-fit max-w-[82%] rounded-2xl rounded-br-md bg-action px-3.5 py-2 text-white wrap-anywhere">{turn.question}</p>
            {!answer && <div className="mt-3 flex items-end gap-2"><Speaker /><Bubble>{turn.problem ?? <Typing />}</Bubble></div>}
            {answer && <div className="mt-3">
                <div className="flex items-end gap-2"><Speaker /><Bubble>
                    <Words text={answer.text} />
                    {answer.points.length > 0 && <ul className="mt-2 grid gap-1.5">{answer.points.map((one) => <li key={one} className="rounded-xl bg-surface px-3 py-1.5">{one}</li>)}</ul>}
                    {answer.note && <p className="mt-2 text-[0.8125rem] text-ink-soft">{answer.note}</p>}
                </Bubble></div>
                <div className="ml-9">
                    {(answer.plans ?? []).length > 0 && <Plans plans={answer.plans ?? []} done={turn.done} act={act} />}
                    {answer.homes.length > 0 && <ul className="mt-2.5 grid gap-2">{answer.homes.map((one) => <li key={one.id}><Link href={`/property/${one.slug}`} className="flex gap-3 rounded-2xl border border-line p-1.5 transition hover:border-action">{one.photo ? <img src={one.photo} alt="" loading="lazy" className="h-17 w-22 shrink-0 rounded-xl object-cover" /> : <span aria-hidden className="h-17 w-22 shrink-0 rounded-xl bg-canvas" />}<span className="min-w-0 self-center"><strong className="block">{one.price}</strong><span className="line-clamp-1 text-sm leading-snug">{one.address}</span><span className="block text-[0.8125rem] text-ink-soft">{[one.beds && `${one.beds} bed`, one.baths && `${one.baths} bath`, one.cars && `${one.cars} car`].filter(Boolean).join(', ')}</span></span></Link></li>)}</ul>}
                    {answer.items.length > 0 && <ol className="mt-2">{answer.items.map((one) => <li key={one.href + one.title}><Link href={one.href} className="flex min-h-12 items-center gap-3 border-t border-line py-2 first:border-0 hover:text-action-dark"><span className="min-w-0 flex-1"><strong className="block font-semibold wrap-anywhere">{one.title}</strong><span className="block text-sm text-ink-soft">{one.detail}</span></span><span className="shrink-0 text-sm font-semibold text-action-dark">{one.action}</span></Link></li>)}</ol>}
                    {(steps.length > 0 || desk || wish || read) && <div className="mt-2.5 flex flex-wrap gap-2">
                        {wish && <button type="button" onClick={() => call(wish)} className={`${pill} border-action bg-action text-white hover:bg-action-dark`}>{wish.label}</button>}
                        {steps.map((one, index) => { const look = `${pill} ${index === 0 && !wish ? 'border-action bg-action text-white hover:bg-action-dark' : quiet}`; return one.kind !== 'link' ? <button key={one.label} type="button" onClick={() => person(turn, one.kind as 'book' | 'ask' | 'owner')} className={look}>{one.label}</button> : one.href?.startsWith('http') ? <a key={one.label} href={one.href} target="_blank" rel="noopener" className={look}>{one.label}</a> : <Link key={one.label} href={one.href ?? '/'} className={look}>{one.label}</Link>; })}
                        {read && <Link href={read.href} className={`${pill} ${quiet}`}>Read more</Link>}
                        {desk && <button type="button" onClick={() => person(turn, 'desk')} className={`${pill} ${quiet}`}>Ask a person</button>}
                    </div>}
                    {answer.invite && <div className="mt-2.5 rounded-2xl bg-action-soft p-3.5"><p>{answer.invite.text}</p><Link href={answer.invite.href} className={`${pill} mt-2 border-action bg-surface text-action-dark hover:bg-canvas`}>{answer.invite.label}</Link></div>}
                    <div className="mt-0.5 flex min-h-9 items-center text-[0.8125rem] text-ink-soft">{turn.vote === undefined ? <span className="-ml-2.5 flex"><button type="button" aria-label="Yes, it helped" title="This helped" onClick={() => vote(answer.id, true)} className="grid size-11 place-items-center rounded-control hover:text-good"><ThumbsUp size={16} aria-hidden /></button><button type="button" aria-label="No, it did not help" title="This did not help" onClick={() => vote(answer.id, false)} className="-ml-1 grid size-11 place-items-center rounded-control hover:text-bad"><ThumbsDown size={16} aria-hidden /></button></span> : <span>{turn.vote ? 'Good to know, thank you.' : 'Thank you. We look at it.'}</span>}</div>
                </div>
            </div>}
        </div>
    );
}

/** What will happen, line by line, with one button. After it, the result and where to see it. */
function Plans({ plans, done, act }: { plans: Plan[]; done?: Done | 'no'; act: (plan: Plan | null) => Promise<string | null> }) {
    const [busy, setBusy] = useState<string | null>(null);
    const [problem, setProblem] = useState<string | null>(null);
    if (done === 'no') return <p className="mt-2.5 text-ink-soft">Fine, I did nothing.</p>;
    if (done) return <div className="mt-2.5 rounded-2xl border border-good/40 bg-good-soft p-3.5" role="status"><p className="flex gap-2 font-semibold"><Check size={20} className="mt-0.5 shrink-0 text-good" aria-hidden />{done.text}</p>{done.href && <Link href={done.href} className={`${pill} mt-2.5 ${quiet}`}>{done.label}</Link>}</div>;
    const press = async (plan: Plan) => { setBusy(plan.token); setProblem(await act(plan)); setBusy(null); };
    return (
        <div className="mt-2.5 grid gap-2.5">
            {plans.map((plan) => <section key={plan.token} aria-label={plan.title} className="rounded-2xl border border-line-strong bg-surface p-3.5 shadow-sm">
                <h3 className="font-bold">{plan.title}</h3>
                <dl className="mt-1.5 grid gap-1.5">{plan.lines.map((one) => <div key={one.label} className="grid grid-cols-[4.75rem_1fr] gap-2"><dt className="text-sm leading-6 text-ink-soft">{one.label}</dt><dd className="min-w-0 wrap-anywhere whitespace-pre-line">{one.value}</dd></div>)}</dl>
                <button type="button" disabled={busy !== null} onClick={() => void press(plan)} className={`${pill} mt-3 w-full justify-center border-action bg-action text-white hover:bg-action-dark disabled:opacity-50`}>{busy === plan.token ? 'One moment' : plan.button}</button>
            </section>)}
            {problem && <p role="alert" className="text-bad">{problem}</p>}
            <button type="button" disabled={busy !== null} onClick={() => void act(null)} className={`${pill} w-full justify-center ${quiet}`}>No, do nothing</button>
        </div>
    );
}

const pill = 'inline-flex min-h-11 items-center rounded-pill border px-4 text-sm font-semibold transition';
const quiet = 'border-line-strong bg-surface hover:border-action hover:text-action-dark';

/** Lines that start with a dash are steps. They stay where they stand, and have a number when there are more than one. */
function Words({ text }: { text: string }) {
    const parts: { steps: boolean; lines: string[] }[] = [];
    for (const line of text.split('\n').map((one) => one.trim()).filter(Boolean)) {
        const isStep = /^(?:-|\d+[.)])\s/.test(line);
        const words = isStep ? line.replace(/^(?:-|\d+[.)])\s+/, '') : line;
        const last = parts.at(-1);
        if (last && last.steps && isStep) last.lines.push(words); else parts.push({ steps: isStep, lines: [words] });
    }
    return <div className="space-y-2 wrap-anywhere">{parts.map((part, at) => (part.steps && part.lines.length > 1
        ? <ol key={at} className="grid gap-2">{part.lines.map((one, index) => <li key={index} className="flex gap-2.5"><span aria-hidden className="mt-px grid size-5.5 shrink-0 place-items-center rounded-pill bg-action text-xs font-semibold text-white">{index + 1}</span><span className="min-w-0">{one}</span></li>)}</ol>
        : part.lines.map((one) => <p key={`${at}${one}`}>{one}</p>)))}</div>;
}

const Speaker = () => <span aria-hidden className="grid size-7 shrink-0 place-items-center rounded-pill bg-action text-white"><ChatMark size={16} /></span>;

const Bubble = ({ children }: { children: ReactNode }) => <div className="w-fit max-w-[calc(100%-2.25rem)] min-w-0 rounded-2xl rounded-bl-md bg-canvas px-3.5 py-2.5"><span className="sr-only">Ask SRE: </span>{children}</div>;

const Typing = () => <><span className="sr-only">One moment</span><span aria-hidden className="flex h-6 items-center gap-1.5">{[0, 150, 300].map((wait) => <span key={wait} style={{ animationDelay: `${wait}ms` }} className="size-2 animate-bounce rounded-pill bg-ink-soft" />)}</span></>;

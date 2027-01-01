import { Head, Link, router, useForm } from '@inertiajs/react';
import { Kanban, ArrowLeft, Ban, Check, EllipsisVertical, Flag, House, Inbox, LifeBuoy, MessageSquareText, PencilLine, Plus, Search, Sparkles, ThumbsDown, ThumbsUp } from '@/ui/icons';
import { useCallback, useState } from 'react';
import { formatDateTime } from '@/lib/format';
import { useNews } from '@/lib/live';
import { postJson } from '@/lib/post-json';
import type { AiOffer } from '@/ui/ai-tools';
import { Button, ButtonLink } from '@/ui/button';
import { Badge, Empty, Notice } from '@/ui/card';
import { Dialog } from '@/ui/dialog';
import { TextArea } from '@/ui/text-area';
import { Ago, ago } from '../leads/parts';
import { Conversation, type Batch, type Draft } from './conversation';
import { NewMessage, type RoleName } from './new-message';

type Row = { id: number; kind: string; name: string; about: string; words: string | null; isOurs: boolean; at: string; isNew: boolean; waits: string | null; isGuest: boolean; with: string | null };
type Thread = Batch & { id: number; kind: string; side: string; name: string; about: string; isClosed: boolean; isBlocked: boolean; hasEnded: boolean; dueAt: string | null; helped: boolean | null; home: string | null; lead: string | null; guest: string | null; canBlock: boolean; isWork: boolean; waitsForAnswer: boolean; seenTo: number };
type Reply = { id: number; title: string; words: string };
type Props = { area: 'messages' | 'enquiries'; show: string; search: string; hasMore: boolean; threads: Row[]; thread: Thread | null; replies?: Reply[]; ai?: AiOffer | null; role?: { key: string } | null; help?: boolean; isOpen: boolean; to: number | null; roles: RoleName[] };
const tabs = [['open', 'Open'], ['waiting', 'Needs an answer'], ['done', 'Done']] as const;
const agents = ['agent', 'agency', 'staff', 'property-manager', 'buyers-agent', 'advertiser'];

export default function InboxPage({ area, show, search, hasMore, threads, thread, replies = [], ai = null, role, help, isOpen, to, roles }: Props) {
    const [writing, setWriting] = useState(to !== null);
    const isAsked = area === 'enquiries';
    const isAgent = agents.includes(role?.key ?? '');
    const base = isAsked ? '/enquiries/chats' : '/messages';
    const query = `${show === 'open' ? '' : `show=${show}`}${search ? `&search=${encodeURIComponent(search)}` : ''}`;
    useNews(thread ? null : 'alerts', () => router.reload({ only: ['threads', 'myNews'] }), 30);
    return (
        <>
            <Head title={thread ? thread.name : isAsked ? 'Enquiries' : 'Messages'} />
            <div className="relative lg:-mb-14 lg:grid lg:h-[calc(100dvh-8.25rem)] lg:grid-cols-[360px_1fr] lg:overflow-hidden lg:rounded-card lg:border lg:border-line lg:bg-surface">
                <section aria-label="Conversations" className={`min-h-0 flex-col lg:flex lg:border-r lg:border-line ${thread ? 'hidden' : 'flex'}`}>
                    <div className="lg:border-b lg:border-line lg:p-4">
                        <div className="mb-3 flex items-center justify-between gap-3"><h1 className="text-2xl font-bold">{isAsked ? 'Enquiries' : 'Messages'}</h1>{!isAsked && <Button className="px-4" onClick={() => setWriting(true)}><Plus size={18} aria-hidden />New</Button>}</div>
                        <div className="mb-3 flex flex-wrap gap-x-5 empty:hidden">{isAsked && isAgent && <Link href="/enquiries" className="inline-flex min-h-11 items-center gap-2 font-medium text-action-dark hover:underline"><Kanban size={18} aria-hidden />Board and list</Link>}{isAgent && <Link href="/messages/replies" className="inline-flex min-h-11 items-center gap-2 font-medium text-action-dark hover:underline"><PencilLine size={18} aria-hidden />Saved replies</Link>}</div>
                        <form role="search" onSubmit={(event) => { event.preventDefault(); const words = String(new FormData(event.currentTarget).get('search') ?? ''); router.get(base, { ...(show === 'open' ? {} : { show }), ...(words ? { search: words } : {}) }); }} className="relative"><input name="search" type="search" aria-label="Search messages" placeholder="Name, address or words" defaultValue={search} className="min-h-12 w-full rounded-control border border-line-strong bg-surface pr-12 pl-3.5" /><button type="submit" aria-label="Search" className="absolute inset-y-0 right-0 grid w-12 place-items-center"><Search size={20} aria-hidden /></button></form>
                        <div className="mt-3 flex gap-2" role="group" aria-label="Which ones">{tabs.filter(([key]) => isAgent || key !== 'waiting').map(([key, label]) => <Link key={key} href={key === 'open' ? base : `${base}?show=${key}`} aria-current={show === key ? 'true' : undefined} className={`flex min-h-11 flex-1 items-center justify-center rounded-pill px-3 text-center font-medium whitespace-nowrap ${show === key ? 'bg-action text-white' : 'border border-line-strong bg-surface hover:bg-canvas'}`}>{label}</Link>)}</div>
                    </div>
                    {threads.length === 0 ? <div className="px-4"><Empty title={search ? 'Nothing found' : show === 'waiting' ? 'Everyone has an answer' : 'No conversations here'}>{search ? 'Try a name or a street.' : isAsked && !isAgent ? 'Ask an agent about a home. Your question and the answer stay here.' : isAsked ? 'Questions about your homes come here by themselves.' : isAgent ? 'Chats with other members are here. Questions about your homes are under Enquiries.' : 'Chats with other members are here. What you asked about homes is under Enquiries.'}</Empty>{help && <ButtonLink href="/help" look="line" className="w-full">Ask SRE for help</ButtonLink>}</div> : (
                        <ul className="relative mt-3 min-h-0 flex-1 max-lg:rounded-card max-lg:border max-lg:border-line max-lg:bg-surface lg:mt-0 lg:overflow-y-auto">{threads.map((one) => <li key={one.id} className="border-b border-line last:border-0"><Link href={`/messages/${one.id}${query ? `?${query.replace(/^&/, '')}` : ''}`} aria-current={one.id === thread?.id ? 'true' : undefined} className={`flex gap-3 px-3.5 py-3 ${one.id === thread?.id ? 'bg-action-soft' : 'hover:bg-canvas'}`}>
                            <span aria-hidden className={`grid size-11 shrink-0 place-items-center rounded-pill font-semibold ${one.kind === 'support' ? 'bg-side text-white' : 'bg-action-soft text-action-dark'}`}>{one.kind === 'support' ? <LifeBuoy size={20} /> : one.name.split(' ').slice(0, 2).map((part) => part[0]).join('').toUpperCase()}</span>
                            <span className="min-w-0 flex-1"><span className="flex items-baseline justify-between gap-2"><span className={`truncate ${one.isNew ? 'font-bold' : 'font-semibold'}`}>{one.name}</span><span className="shrink-0 text-sm text-ink-soft">{formatDateTime(one.at)}</span></span><span className="block truncate text-sm text-ink-soft">{one.about}</span><span className={`mt-0.5 flex items-center gap-2 ${one.isNew ? 'font-semibold' : ''}`}><span className="min-w-0 flex-1 truncate">{one.isOurs && 'You: '}{one.words}</span>{one.isNew && <span className="size-3 shrink-0 rounded-pill bg-action"><span className="sr-only">New</span></span>}</span>{(one.waits || one.with) && <span className="mt-1.5 flex flex-wrap gap-1.5">{one.waits && <Badge tone="warn">Waits <Ago at={one.waits} /></Badge>}{one.with && <Badge>{one.with}</Badge>}</span>}</span>
                        </Link></li>)}{hasMore && <li className="px-4 py-3 text-ink-soft">These are the newest 60. Search to find an older one.</li>}</ul>
                    )}
                </section>
                <Dialog title="New message" open={writing} onClose={() => setWriting(false)}><NewMessage roles={roles} to={to} isOpen={isOpen} done={() => setWriting(false)} /></Dialog>
                {thread ? <Talk key={thread.id} thread={thread} replies={replies} ai={ai} back={`${base}${query ? `?${query.replace(/^&/, '')}` : ''}`} /> : <Nobody threads={threads} isAgent={isAgent} />}
            </div>
        </>
    );
}

/** No conversation is open: say what waits, and offer the longest one. */
function Nobody({ threads, isAgent }: { threads: Row[]; isAgent: boolean }) {
    const waiting = threads.filter((one) => one.waits !== null).sort((a, b) => String(a.waits).localeCompare(String(b.waits)));
    const fresh = threads.filter((one) => one.isNew);
    const next = (isAgent ? waiting[0] : undefined) ?? fresh[0] ?? threads[0];
    const numbers = [...(isAgent ? [['Need an answer', waiting.length]] : []), ['New', fresh.length], ['Here', threads.length]] as [string, number][];
    return (
        <div className="hidden place-content-center gap-6 p-6 text-center lg:grid">
            <div><Inbox size={44} aria-hidden className="mx-auto text-ink-soft" /><p className="mt-3 text-xl font-semibold">{waiting.length > 0 && isAgent ? `${waiting.length} ${waiting.length === 1 ? 'person waits' : 'people wait'} for you` : fresh.length > 0 ? `${fresh.length} new` : 'You are up to date'}</p></div>
            {threads.length > 0 && <dl className="flex justify-center gap-3">{numbers.map(([label, value]) => <div key={label} className="flex w-36 flex-col-reverse rounded-card border border-line px-3 py-3.5"><dt className="text-ink-soft">{label}</dt><dd className="text-2xl font-bold">{value}</dd></div>)}</dl>}
            {next && <div><ButtonLink href={`/messages/${next.id}`} className="mx-auto w-72">{next.waits && isAgent ? `Answer ${next.name.split(' ')[0]} first` : `Open ${next.name.split(' ')[0]}`}</ButtonLink>{next.waits && isAgent && <p className="mt-2 text-ink-soft">Waits {ago(next.waits)}</p>}</div>}
        </div>
    );
}

function Talk({ thread, replies, ai, back }: { thread: Thread; replies: Reply[]; ai: AiOffer | null; back: string }) {
    const [open, setOpen] = useState<'menu' | 'report' | 'block' | null>(null);
    // The menu closes after the next box has opened, so it may only close itself.
    const close = (which: 'menu' | 'report' | 'block') => () => setOpen((now) => (now === which ? null : now));
    const isSupport = thread.kind === 'support';
    const done = (isDone: boolean, helped?: boolean) => router.put(`/messages/${thread.id}/done`, { done: isDone, ...(helped === undefined ? {} : { helped }) }, { onSuccess: close('menu') });
    // The list beside it follows.
    const change = useCallback(() => router.reload({ only: ['threads', 'myNews'] }), []);
    const changed = useCallback((batch: Batch) => { if (batch.messages.length > 0 || batch.isBlocked !== thread.isBlocked) change(); }, [change, thread.isBlocked]);
    const row = 'flex min-h-13 w-full items-center gap-3.5 border-b border-line text-left text-lg last:border-0';
    return (
        <section aria-label={`With ${thread.name}`} data-dock="chat" className="flex min-h-0 flex-col max-lg:-mx-4 max-lg:-mt-5 max-lg:-mb-40 max-lg:h-[calc(100dvh-8.1rem-env(safe-area-inset-bottom))]">
            <header className="flex items-center gap-2 border-b border-line bg-surface px-2 py-2 lg:px-5">
                <Link href={back} aria-label="All conversations" className="grid size-11 shrink-0 place-items-center lg:hidden"><ArrowLeft size={22} aria-hidden /></Link>
                <div className="min-w-0 flex-1"><h2 className="truncate text-lg font-bold">{thread.name}</h2><p className="truncate text-ink-soft">{thread.about}</p></div>
                {thread.lead && <ButtonLink href={thread.lead} look="line" className="px-4 max-sm:hidden">Open the lead</ButtonLink>}
                <button type="button" onClick={() => setOpen('menu')} aria-label="More" className="grid size-11 shrink-0 place-items-center rounded-control hover:bg-canvas"><EllipsisVertical size={22} aria-hidden /></button>
            </header>
            {thread.dueAt && <p className="border-b border-line bg-action-soft px-4 py-2.5 text-center text-action-dark lg:px-5">We answer before {formatDateTime(thread.dueAt)}.</p>}
            {thread.guest && <p className="border-b border-line bg-canvas px-4 py-2.5 text-center text-ink-soft">{thread.name.split(' ')[0]} has no account, so your answer goes by email.</p>}
            <Conversation address={`/messages/${thread.id}`} about={`thread.${thread.id}`} first={thread} seenTo={thread.seenTo} closed={thread.hasEnded ? 'This chat is closed. You can still read it.' : thread.side === 'owner' ? 'You can read this chat. Your agent answers.' : thread.isBlocked ? 'This conversation is blocked.' : thread.waitsForAnswer ? `You wrote to ${thread.name.split(' ')[0]}. You can write more when they answer.` : null} change={changed} tools={thread.isWork ? (set, words) => <Helpers id={thread.id} replies={replies} ai={ai} set={set} words={words} /> : undefined} />
            {isSupport && thread.isClosed && thread.helped === null && <div className="border-t border-line bg-surface p-3.5"><p className="mb-2 text-center font-semibold">Did this help you?</p><div className="grid grid-cols-2 gap-2.5"><Button look="line" onClick={() => done(true, true)}><ThumbsUp size={19} aria-hidden />Yes</Button><Button look="line" onClick={() => done(false, false)}><ThumbsDown size={19} aria-hidden />Not yet</Button></div></div>}
            <Dialog title={thread.name} open={open === 'menu'} onClose={close('menu')}>
                <ul>
                    {thread.lead && <li><Link href={thread.lead} className={row}><Inbox size={21} aria-hidden />Open the lead</Link></li>}
                    {thread.home && <li><Link href={thread.home} className={row}><House size={21} aria-hidden />See the home</Link></li>}
                    {thread.side !== 'owner' && <li><button type="button" onClick={() => done(!thread.isClosed)} className={row}><Check size={21} aria-hidden />{thread.isClosed ? 'Open it again' : 'Move to Done'}</button></li>}
                    {!isSupport && thread.side !== 'owner' && thread.messages.some((one) => !one.isOurs) && <li><button type="button" onClick={() => setOpen('report')} className={row}><Flag size={21} aria-hidden />Report a message</button></li>}
                    {thread.canBlock && thread.side !== 'owner' && <li><button type="button" onClick={() => setOpen('block')} className={`${row} text-bad`}><Ban size={21} aria-hidden />{thread.isBlocked ? 'Stop blocking' : 'Block'}</button></li>}
                </ul>
            </Dialog>
            <Dialog title={thread.isBlocked ? `Hear from ${thread.name} again?` : `Block ${thread.name}?`} open={open === 'block'} onClose={close('block')}><p>{thread.isBlocked ? 'You can write to each other again.' : 'No messages can come or go here. We do not tell them.'}</p><div className="mt-5 grid grid-cols-2 gap-2.5"><Button look="line" onClick={close('block')}>Keep it</Button><Button look={thread.isBlocked ? 'action' : 'danger'} onClick={() => router.put(`/messages/${thread.id}/block`, { on: !thread.isBlocked }, { onSuccess: close('block') })}>{thread.isBlocked ? 'Stop blocking' : 'Block'}</Button></div></Dialog>
            <Dialog title="Report a message" open={open === 'report'} onClose={close('report')}><Report thread={thread} done={close('report')} /></Dialog>
        </section>
    );
}

const wrong = [['scam', 'A payment trick or a scam'], ['rude', 'Rude or threatening'], ['spam', 'Spam'], ['unfair', 'Treats people unfairly'], ['other', 'Something else']] as const;

function Report({ thread, done }: { thread: Thread; done: () => void }) {
    const theirs = thread.messages.filter((one) => !one.isOurs && one.side !== 'event' && !one.isGone).slice(-6);
    const form = useForm({ message: theirs.at(-1)?.id ?? 0, why: '', words: '' });
    const pick = 'flex min-h-11 cursor-pointer items-center gap-3 rounded-control border border-line px-3.5 py-2 has-checked:border-action has-checked:bg-action-soft';
    return (
        <form className="space-y-4" onSubmit={(event) => { event.preventDefault(); form.post(`/messages/${thread.id}/report`, { onSuccess: done }); }}>
            <fieldset><legend className="mb-2 font-medium">Which message?</legend><div className="space-y-2">{theirs.map((one) => <label key={one.id} className={pick}><input type="radio" name="message" checked={form.data.message === one.id} onChange={() => form.setData('message', one.id)} className="size-5 shrink-0 accent-action" /><span className="line-clamp-2">{one.words ?? one.files[0]?.name}</span></label>)}</div></fieldset>
            <fieldset><legend className="mb-2 font-medium">What is wrong?</legend><div className="space-y-2">{wrong.map(([key, label]) => <label key={key} className={pick}><input type="radio" name="why" checked={form.data.why === key} onChange={() => form.setData('why', key)} className="size-5 shrink-0 accent-action" />{label}</label>)}</div>{form.errors.why && <p role="alert" className="mt-1.5 text-sm font-medium text-bad">{form.errors.why}</p>}</fieldset>
            <TextArea label="Anything else?" rows={2} maxLength={500} value={form.data.words} onChange={(event) => form.setData('words', event.target.value)} />
            <p className="text-ink-soft">SRE sees this message and the two before it. In danger? Call 000.</p>
            <Button type="submit" look="danger" className="w-full" busy={form.processing}>Send to SRE</Button>
        </form>
    );
}

function Helpers({ id, replies, ai, set, words }: { id: number; replies: Reply[]; ai: AiOffer | null; set: (draft: Draft) => void; words: string }) {
    const [choosing, setChoosing] = useState(false);
    const [busy, setBusy] = useState(false);
    const [left, setLeft] = useState(ai?.left ?? 0);
    const [note, setNote] = useState<string | null>(null);
    const cost = ai?.costs['lead-reply'] ?? 0;
    const draft = async () => {
        setBusy(true);
        const answer = await postJson<{ text: string | null; left: number | null; problem: string | null }>(`/messages/${id}/draft`);
        setBusy(false);
        if (answer?.left != null) setLeft(answer.left);
        if (answer?.text) set({ words: answer.text, reply: null });
        setNote(answer?.text ? 'Written by AI. Read it before you send it.' : (answer?.problem ?? 'That did not work. Please try again.'));
    };
    return (
        <div className="mb-2">
            <div className="flex gap-2"><Button look="line" className="flex-1 px-3" onClick={() => setChoosing(true)}><MessageSquareText size={18} aria-hidden />Saved replies</Button>{ai?.on && <Button look="line" className="flex-1 border-action px-3 text-action-dark" busy={busy} busyText="Writing" disabled={left < cost || words !== ''} onClick={draft}><Sparkles size={18} aria-hidden />Draft ({cost} credit{cost === 1 ? '' : 's'})</Button>}</div>
            {note && <div className="mt-2"><Notice>{note}</Notice></div>}
            <Dialog title="Saved replies" open={choosing} onClose={() => setChoosing(false)}><ul className="space-y-2">{replies.map((one) => <li key={`${one.id}${one.title}`}><button type="button" onClick={() => { set({ words: one.words, reply: one.id || null }); setChoosing(false); }} className="w-full rounded-control border border-line px-4 py-3 text-left hover:border-action"><strong className="block font-semibold">{one.title}</strong><span className="mt-0.5 line-clamp-3 whitespace-pre-line text-ink-soft">{one.words}</span></button></li>)}</ul><Link href="/messages/replies" className="mt-3 inline-flex min-h-11 items-center font-medium text-action-dark hover:underline">Change saved replies</Link></Dialog>
        </div>
    );
}

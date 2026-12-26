import { Head, Link } from '@inertiajs/react';
import { useEffect, useRef, useState, type ReactNode } from 'react';
import { formatNumber, formatShortDay } from '@/lib/format';
import { Button, ButtonLink } from '@/ui/button';
import { Card, Empty, PageTitle } from '@/ui/card';
import { RankBars } from '@/ui/charts';
import { Face, roleColour, type Person } from '@/ui/face';
import { LocateFixed, Minus, Plus, UserPlus } from '@/ui/icons';
import { ShareTabs } from '../sharing/tabs';
import { MessageButton } from './message';

type Node = Person & { level: number; at: string; brought: number; thread: number | null };
type Branch = { people: Node[]; more: number };
type Props = { me: Person & { brought: number }; levels: number[]; first: Branch; mayWrite: boolean };
const steps = ['You brought', 'They brought', 'Third level', 'Fourth level', 'Fifth level'];

/** The network from top to bottom. A press on the plus opens the people under someone, and only then are they asked for. */
export default function Tree({ me, levels, first, mayWrite }: Props) {
    const [size, setSize] = useState(1);
    const [version, setVersion] = useState(0);
    const all = levels.reduce((sum, one) => sum + one, 0);
    const box = useRef<HTMLDivElement>(null);
    const middle = () => { const view = box.current; if (view) view.scrollTo({ left: (view.scrollWidth - view.clientWidth) / 2, behavior: 'smooth' }); };
    return (
        <>
            <Head title="Network tree" />
            <PageTitle title="Your network" actions={<><ButtonLink href="/network" look="line">Who joined</ButtonLink><ButtonLink href="/share/invite"><UserPlus size={18} aria-hidden />Invite people</ButtonLink></>}>{all === 0 ? 'It starts with the first person you invite.' : `${formatNumber(all)} ${all === 1 ? 'person' : 'people'}, in ${levels.filter((one) => one > 0).length} ${levels.filter((one) => one > 0).length === 1 ? 'level' : 'levels'}. Press + to see who someone brought.`}</PageTitle>
            <ShareTabs />
            {all === 0 ? <Card><Empty title="Your tree starts here" icon={UserPlus} action={{ label: 'Choose a post to share', href: '/share/invite' }}>Invite one person. When they join, they stand under you, and the people they bring stand under them.</Empty></Card> : (
                <div className="grid gap-4 xl:grid-cols-[1fr_18rem] xl:items-start xl:gap-5">
                    <Card title="Tree" className="overflow-hidden">
                        <div className="mb-3 flex flex-wrap items-center gap-2 max-md:hidden">
                            <Button look="line" className="size-11 px-0" aria-label="Smaller" disabled={size <= 0.6} onClick={() => setSize((now) => Math.max(0.6, now - 0.2))}><Minus size={18} aria-hidden /></Button>
                            <Button look="line" className="size-11 px-0" aria-label="Larger" disabled={size >= 1.2} onClick={() => setSize((now) => Math.min(1.2, now + 0.2))}><Plus size={18} aria-hidden /></Button>
                            <Button look="line" onClick={middle}><LocateFixed size={18} aria-hidden />Middle</Button>
                            <Button look="line" onClick={() => setVersion((now) => now + 1)}>Close all</Button>
                        </div>
                        <div ref={(view) => { if (view && box.current !== view) { box.current = view; view.scrollLeft = (view.scrollWidth - view.clientWidth) / 2; } }} className="-mx-4 overflow-x-auto overscroll-x-contain rounded-xl bg-[radial-gradient(#d5dce8_1px,transparent_1px)] [background-size:22px_22px] px-4 pt-6 pb-10 sm:-mx-5 sm:px-5 max-md:hidden" role="region" aria-label="Your network as a tree">
                            <ul key={version} className="net mx-auto w-max" style={{ zoom: size }}><li><Box person={me} isMe count={me.brought} isOpen /><Under branch={first} parent={me.id} mayWrite={mayWrite} /></li></ul>
                        </div>
                        <div className="md:hidden"><div className="mb-3 flex items-center gap-4 rounded-2xl bg-[linear-gradient(115deg,#141a26,#0d6efd)] p-4 text-white"><Face person={me} size={50} /><span><strong className="block text-lg">{me.name}</strong><span className="text-white/80">You, {formatNumber(all)} under you</span></span></div><Rows key={version} branch={first} parent={me.id} mayWrite={mayWrite} /></div>
                    </Card>
                    <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-1">
                        <Card title="Each level"><RankBars items={levels.map((value, at) => ({ label: steps[at] ?? '', value })).filter((one) => one.value > 0)} /></Card>
                        <Card title="Colours"><ul className="grid grid-cols-2 gap-2 xl:grid-cols-1">{([['socialiser', 'Socialiser'], ['buyer', 'Member or buyers agent'], ['seller', 'Seller or manager'], ['agent', 'Agent or agency'], ['community', 'Community group']] as const).map(([key, label]) => <li key={key} className="flex items-center gap-2.5"><span aria-hidden className="size-3.5 shrink-0 rounded-pill" style={{ background: roleColour[key] }} />{label}</li>)}</ul><p className="mt-3 text-sm text-ink-soft">You can write to the people you brought yourself. The others belong to the person above them.</p></Card>
                    </div>
                </div>
            )}
        </>
    );
}

/** Asks for the people under someone, once, and for more when there are more. */
function useBranch(first: Branch | null, parent: number) {
    const [branch, setBranch] = useState<Branch | null>(first);
    const [state, setState] = useState<'ready' | 'busy' | 'failed'>('ready');
    const load = async () => {
        setState('busy');
        const after = branch?.people.length ?? 0;
        const answer = await fetch(`/network/tree/${parent}?after=${after}`, { headers: { Accept: 'application/json' } }).then((one) => (one.ok ? (one.json() as Promise<Branch>) : null)).catch(() => null);
        if (answer === null) { setState('failed'); return; }
        setBranch((was) => ({ people: [...(was?.people ?? []), ...answer.people], more: answer.more }));
        setState('ready');
    };
    return { branch, state, load };
}

function Under({ branch: first, parent, mayWrite }: { branch: Branch | null; parent: number; mayWrite: boolean }) {
    const { branch, state, load } = useBranch(first, parent);
    if (branch === null || branch.people.length === 0) return null;
    return <ul>{branch.people.map((one) => <Leaf key={one.id} person={one} mayWrite={mayWrite} />)}{branch.more > 0 && <li><Button look="line" busy={state === 'busy'} busyText="Opening" onClick={load}>{formatNumber(branch.more)} more</Button></li>}</ul>;
}

function Leaf({ person, mayWrite }: { person: Node; mayWrite: boolean }) {
    const { branch, state, load } = useBranch(null, person.id);
    const [isOpen, setOpen] = useState(false);
    const place = useRef<HTMLLIElement>(null);
    // The tree grows wider, so the person who was opened comes back to the middle.
    useEffect(() => { if (isOpen && branch !== null) place.current?.firstElementChild?.scrollIntoView({ inline: 'center', block: 'nearest', behavior: 'smooth' }); }, [isOpen, branch]);
    const press = () => { setOpen(!isOpen); if (branch === null) void load(); };
    return (
        <li ref={place}>
            <Box person={person} count={person.brought} isOpen={isOpen} busy={state === 'busy'} onToggle={press} chat={mayWrite && person.level === 1 ? <MessageButton person={person} thread={person.thread} /> : null} at={person.at} />
            {isOpen && state === 'failed' && <p role="alert" className="mt-3 text-center text-sm text-bad">That did not open. Press + again.</p>}
            {isOpen && branch !== null && <Under branch={branch} parent={person.id} mayWrite={mayWrite} />}
        </li>
    );
}

/** One person in the tree. The name and the role stand under the photo; the rest comes when the mouse is on it, or with the Tab key. */
function Box({ person, count, isMe = false, isOpen, busy = false, onToggle, chat, at }: { person: Person; count: number; isMe?: boolean; isOpen: boolean; busy?: boolean; onToggle?: () => void; chat?: ReactNode; at?: string }) {
    return (
        <div className="group relative mx-auto w-40">
            <div className={`rounded-2xl border bg-surface px-3 pt-4 pb-3.5 text-center shadow-[0_6px_20px_#1018261a] transition group-focus-within:border-action group-hover:-translate-y-0.5 group-hover:border-action ${isMe ? 'border-action ring-2 ring-action/25' : 'border-line'}`}>
                <span className="flex justify-center"><Face person={person} size={isMe ? 64 : 52} /></span>
                <strong className="mt-3 block truncate font-semibold">{isMe ? 'You' : person.name}</strong>
                <span className="block truncate text-sm font-medium" style={{ color: roleColour[person.role] }}>{person.label}</span>
            </div>
            {onToggle && count > 0 && <button type="button" onClick={onToggle} aria-expanded={isOpen} aria-label={`${isOpen ? 'Close' : 'Open'} the ${count} ${count === 1 ? 'person' : 'people'} that ${person.name} brought`} className="absolute -bottom-4.5 left-1/2 z-10 flex h-9 -translate-x-1/2 items-center gap-1 rounded-pill border-2 border-white bg-action px-3 font-bold text-white shadow-md before:absolute before:-inset-1 hover:bg-action-dark">{isOpen ? <Minus size={15} aria-hidden /> : <Plus size={15} aria-hidden />}{busy ? '…' : formatNumber(count)}</button>}
            {!isMe && <div className="pointer-events-none absolute bottom-full left-1/2 z-30 w-56 -translate-x-1/2 pb-2 opacity-0 transition group-focus-within:pointer-events-auto group-focus-within:opacity-100 group-hover:pointer-events-auto group-hover:opacity-100"><div className="flex items-center gap-3 rounded-xl bg-ink p-3 text-left text-white shadow-xl"><span className="min-w-0 flex-1">{person.link ? <Link href={person.link} className="font-semibold underline">{person.name}</Link> : <strong className="block font-semibold">{person.name}</strong>}<span className="block text-sm text-white/80">{person.label}</span>{at && <span className="block text-sm text-white/80">Joined {formatShortDay(at)}{count > 0 ? `, brought ${count}` : ''}</span>}</span>{chat}</div></div>}
        </div>
    );
}

/** The same tree on a phone: rows that open under each other, so nobody has to scroll sideways. */
function Rows({ branch: first, parent, mayWrite }: { branch: Branch; parent: number; mayWrite: boolean }) {
    const { branch, state, load } = useBranch(first, parent);
    return <ul className="grid gap-2.5">{branch?.people.map((one) => <RowOf key={one.id} person={one} mayWrite={mayWrite} />)}{(branch?.more ?? 0) > 0 && <li><Button look="line" className="w-full" busy={state === 'busy'} busyText="Opening" onClick={load}>{formatNumber(branch?.more ?? 0)} more</Button></li>}</ul>;
}

function RowOf({ person, mayWrite }: { person: Node; mayWrite: boolean }) {
    const { branch, state, load } = useBranch(null, person.id);
    const [isOpen, setOpen] = useState(false);
    return (
        <li>
            <div className="flex items-center gap-3.5 rounded-2xl border border-line bg-surface p-3">
                <Face person={person} size={42} /><span className="min-w-0 flex-1"><strong className="block truncate font-semibold">{person.name}</strong><span className="block truncate text-sm" style={{ color: roleColour[person.role] }}>{person.label}</span></span>
                {mayWrite && person.level === 1 && <MessageButton person={person} thread={person.thread} />}
                {person.brought > 0 && <button type="button" aria-expanded={isOpen} aria-label={`${isOpen ? 'Close' : 'Open'} the people that ${person.name} brought`} onClick={() => { setOpen(!isOpen); if (branch === null) void load(); }} className="flex h-11 min-w-14 items-center justify-center gap-1 rounded-control bg-action px-2.5 font-bold text-white">{isOpen ? <Minus size={15} aria-hidden /> : <Plus size={15} aria-hidden />}{state === 'busy' ? '…' : person.brought}</button>}
            </div>
            {isOpen && state === 'failed' && <p role="alert" className="mt-2 text-sm text-bad">That did not open. Press + again.</p>}
            {isOpen && branch !== null && <div className="mt-2.5 ml-3 border-l-2 border-action/30 pl-3"><Rows branch={branch} parent={person.id} mayWrite={mayWrite} /></div>}
        </li>
    );
}

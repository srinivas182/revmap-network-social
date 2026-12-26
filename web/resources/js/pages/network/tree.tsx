import { Head, Link } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import { formatNumber, formatShortDay } from '@/lib/format';
import { Button, ButtonLink } from '@/ui/button';
import { Card, Empty, PageTitle } from '@/ui/card';
import { RankBars } from '@/ui/charts';
import { Face, roleColour, type Person } from '@/ui/face';
import { Minus, Plus, UserPlus } from '@/ui/icons';
import { ShareTabs } from '../sharing/tabs';
import { MessageButton } from './message';

type Node = Person & { level: number; at: string; brought: number; thread: number | null };
type Branch = { people: Node[]; more: number };
type Props = { me: Person & { brought: number }; levels: number[]; first: Branch; mayWrite: boolean };
const steps = ['You brought', 'They brought', 'Third level', 'Fourth level', 'Fifth level'];

/** With more people than this, opening all at once is slow and nobody reads it. */
const most = 150;

/** The network from top to bottom, one person on each row. The plus at the left opens the people under someone, and only then are they asked for. */
export default function Tree({ me, levels, first, mayWrite }: Props) {
    // A new number draws the tree again, all open or all closed.
    const [{ version, isAll }, setTree] = useState({ version: 0, isAll: false });
    const all = levels.reduce((sum, one) => sum + one, 0);
    return (
        <>
            <Head title="Network tree" />
            <PageTitle title="Your network" actions={<><ButtonLink href="/network" look="line">Who joined</ButtonLink><ButtonLink href="/share/invite"><UserPlus size={18} aria-hidden />Invite people</ButtonLink></>}>{all === 0 ? 'It starts with the first person you invite.' : `${formatNumber(all)} ${all === 1 ? 'person' : 'people'}, in ${levels.filter((one) => one > 0).length} ${levels.filter((one) => one > 0).length === 1 ? 'level' : 'levels'}. Press + to see who someone brought.`}</PageTitle>
            <ShareTabs />
            {all === 0 ? <Card><Empty title="Your tree starts here" icon={UserPlus} action={{ label: 'Choose a post to share', href: '/share/invite' }}>Invite one person. When they join, they stand under you, and the people they bring stand under them.</Empty></Card> : (
                <div className="grid gap-4 xl:grid-cols-[1fr_18rem] xl:items-start xl:gap-5">
                    <Card title="Tree">
                        <div className="mb-3 grid grid-cols-2 gap-2 sm:flex">
                            {all <= most && <Button look="line" className="sm:w-32" onClick={() => setTree({ version: version + 1, isAll: true })}>Open all</Button>}
                            <Button look="line" className="sm:w-32" onClick={() => setTree({ version: version + 1, isAll: false })}>Close all</Button>
                        </div>
                        <div className="flex items-center gap-4 rounded-2xl bg-[linear-gradient(115deg,#141a26,#0d6efd)] p-4 text-white"><Face person={me} size={54} /><span className="min-w-0"><strong className="block text-lg">You</strong><span className="block text-white/85">{formatNumber(me.brought)} {me.brought === 1 ? 'person' : 'people'} joined through you, {formatNumber(all)} in all</span></span></div>
                        <div key={version} className="net pl-2 [--net-in:1rem] sm:pl-5 sm:[--net-in:2.1rem]"><Under branch={first} parent={me.id} mayWrite={mayWrite} isAll={isAll} /></div>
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

function Under({ branch: first, parent, mayWrite, isAll }: { branch: Branch | null; parent: number; mayWrite: boolean; isAll: boolean }) {
    const { branch, state, load } = useBranch(first, parent);
    if (branch === null || branch.people.length === 0) return null;
    return <ul>{branch.people.map((one) => <Leaf key={one.id} person={one} mayWrite={mayWrite} isAll={isAll} />)}{branch.more > 0 && <li><Button look="line" className="w-full" busy={state === 'busy'} busyText="Opening" onClick={load}>{formatNumber(branch.more)} more</Button></li>}</ul>;
}

/** One person on a row, with the people they brought a step further in. */
function Leaf({ person, mayWrite, isAll }: { person: Node; mayWrite: boolean; isAll: boolean }) {
    const { branch, state, load } = useBranch(null, person.id);
    const has = person.brought > 0;
    const [isOpen, setOpen] = useState(isAll && has);
    const asked = useRef(false);
    useEffect(() => { if (isOpen && !asked.current) { asked.current = true; void load(); } });
    const press = () => { if (state === 'failed') void load(); else setOpen(!isOpen); };
    return (
        <li>
            <div className="flex min-h-17 items-center gap-2.5 rounded-2xl border border-line bg-surface p-2.5 transition hover:border-action sm:gap-4 sm:px-3.5">
                {has ? <button type="button" onClick={press} aria-expanded={isOpen} aria-label={`${isOpen ? 'Close' : 'Open'} the ${person.brought} ${person.brought === 1 ? 'person' : 'people'} that ${person.name} brought`} className={`grid size-11 shrink-0 place-items-center rounded-control transition ${isOpen ? 'bg-action-soft text-action-dark hover:bg-line' : 'bg-action text-white hover:bg-action-dark'}`}>{isOpen ? <Minus size={20} aria-hidden /> : <Plus size={20} aria-hidden />}</button> : <span aria-hidden className="w-11 shrink-0 max-sm:w-1" />}
                <Face person={person} size={42} />
                <span className="ml-0.5 min-w-0 flex-1">{person.link ? <Link href={person.link} className="block truncate font-semibold hover:text-action-dark hover:underline">{person.name}</Link> : <strong className="block truncate font-semibold">{person.name}</strong>}<span className="block truncate text-sm font-medium" style={{ color: roleColour[person.role] }}>{person.label}</span></span>
                <span className="text-sm whitespace-nowrap text-ink-soft max-md:hidden">Joined {formatShortDay(person.at)}</span>
                {has && <span className="rounded-pill bg-action-soft px-2.5 py-1 text-sm font-semibold whitespace-nowrap text-action-dark">{formatNumber(person.brought)}<span className="max-md:sr-only"> brought</span></span>}
                {mayWrite && person.level === 1 && <MessageButton person={person} thread={person.thread} named />}
            </div>
            {isOpen && state === 'failed' && <p role="alert" className="mt-2 text-sm font-medium text-bad">That did not open. Press the button again.</p>}
            {isOpen && branch === null && state === 'busy' && <p role="status" className="mt-2 text-sm text-ink-soft">Opening</p>}
            {isOpen && branch !== null && <div className="pl-3 sm:pl-9"><Under branch={branch} parent={person.id} mayWrite={mayWrite} isAll={isAll} /></div>}
        </li>
    );
}

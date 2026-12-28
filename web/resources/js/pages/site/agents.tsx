import { Hook } from '@/ui/public/hook';
import { Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { Button } from '@/ui/button';
import { Dialog } from '@/ui/dialog';
import { Search } from '@/ui/icons';
import { PlaceBox } from '@/ui/place-box';
import { AskDialog } from '@/ui/public/ask';
import { SiteShell } from '@/ui/public/site-shell';
import { AgentCards, Face, type AgentCardData } from './agent-card';

type Props = { months: number | null; words: string; kind: string; order: string; suburb: string | null; agents: AgentCardData[] };
const kinds = [['sales', 'Sales Agents'], ['buyers', 'Buyer Agents'], ['managers', 'PM Agents'], ['agencies', 'Agencies']] as const;
const orders = [['new', 'Joined (New - Old)'], ['old', 'Joined (Old - New)'], ['a-z', 'Name (A-Z)'], ['z-a', 'Name (Z-A)']] as const;
const most = 4;

export default function Agents({ months, words, kind, order, suburb, agents }: Props) {
    const [typed, setTyped] = useState(words);
    const [chosen, setChosen] = useState<number[]>([]);
    const [comparing, setComparing] = useState(false);
    const [asking, setAsking] = useState<AgentCardData | null>(null);
    const leads = (usePage().props as unknown as { leads: boolean }).leads;
    const isAgencies = kind === 'agencies' && !suburb;
    const path = isAgencies ? '/agency' : '/agent';
    const address = (change: Record<string, string>) => {
        const all = { show: kind, order, q: typed.trim(), ...change };
        const set = new URLSearchParams(Object.entries(all).filter(([key, value]) => value !== '' && value !== { show: 'sales', order: 'new' }[key]));
        return `/agents${set.size ? `?${set}` : ''}`;
    };
    const go = (change: Record<string, string> = {}) => router.visit(address(change));
    const compare = (id: number) => setChosen((now) => (now.includes(id) ? now.filter((one) => one !== id) : now.length < most ? [...now, id] : now));
    const picked = agents.filter((one) => chosen.includes(one.id));
    return (
        <SiteShell title={suburb ? `Agents in ${suburb}` : 'Compare agents'}>
            <div className="mx-auto w-full max-w-[1140px] px-4 py-8 md:py-10">
                <h1 className="text-2xl font-semibold sm:text-3xl">{suburb ? `Agents in ${suburb}` : 'Compare Listing Agents. See Their Community Impact.'}</h1>
                {suburb && <p className="mt-1 text-ink-soft">Those with the most homes here come first.</p>}
                <div className="mt-5 flex flex-wrap items-center justify-between gap-3">
                    <nav aria-label="Kind of agent" className="flex flex-wrap gap-2">{kinds.map(([key, label]) => <Link key={key} href={address({ show: key })} aria-current={!suburb && kind === key ? 'page' : undefined} className={`flex min-h-11 items-center rounded-control border border-action px-3.5 font-medium lg:min-h-9 ${!suburb && kind === key ? 'bg-action text-white' : 'text-action-dark hover:bg-action-soft'}`}>{label}</Link>)}</nav>
                    <div className="flex w-full items-center rounded-control border border-line-strong pl-3 focus-within:outline-3 focus-within:outline-offset-2 focus-within:outline-action md:w-112"><Search size={18} aria-hidden /><PlaceBox<{ slug: string; label: string }> label="Agent, agency, suburb or postcode" hideLabel small className="flex-1" value={typed} onChange={setTyped} placeholder="Search by Agent name, Suburb or Postcode" address="/places/suburbs" words={(one) => one.label} onEnter={() => go()} onPick={(one) => router.visit(`/agents?suburb=${one.slug}`)} /><Button look="search" onClick={() => go()} className="m-1 shrink-0 px-4">Search</Button></div>
                </div>
                {!suburb && <label className="mt-3 flex items-center justify-end gap-2"><span className="font-semibold">Sort by:</span><select value={order} onChange={(event) => go({ order: event.target.value })} className="min-h-11 rounded-control border border-line-strong bg-surface px-3 lg:min-h-10">{orders.map(([key, label]) => <option key={key} value={key}>{label}</option>)}</select></label>}
                <div className="mt-6">{agents.length > 0 ? <AgentCards agents={agents} path={path} acts={{ chosen, onCompare: compare, onAsk: leads && !isAgencies ? setAsking : undefined, hasChat: leads && !isAgencies }} /> : <p className="rounded-card border border-line p-6 text-center">Nobody found. Try part of the name, or a suburb nearby.</p>}</div>
                {months !== null && <Hook title="You may change your mind" className="mt-10">Pay for the package yourself, and it stays with your home. Choose another agent within {months} months, and you do not pay again until it is sold.</Hook>}
            </div>
            {picked.length > 0 && <div data-dock role="region" aria-label="Compare" className="fixed inset-x-3 bottom-3 z-30 mx-auto flex max-w-4xl flex-wrap items-center justify-between gap-3 rounded-2xl border border-line bg-surface p-3 shadow-xl"><p role="status" className="px-2 font-medium">{picked.length} selected{picked.length === most && `, ${most} at most`}</p><div className="flex gap-2"><button type="button" onClick={() => setChosen([])} className="min-h-11 rounded-control border border-[#dc3545] px-4 font-medium text-[#c82333] hover:bg-canvas">Clear All</button><Button disabled={picked.length < 2} onClick={() => setComparing(true)}>Compare</Button></div></div>}
            <Dialog title="Compare" open={comparing} onClose={() => setComparing(false)}><div className="overflow-x-auto"><table className="w-full text-center"><thead><tr><td />{picked.map((one) => <th key={one.id} scope="col" className="min-w-24 p-2 align-top font-semibold"><Face name={one.name} photo={one.photo} size="size-14 text-lg" /><Link href={`${path}/${one.slug}`} className="mt-1 inline-flex min-h-11 items-center text-action-dark hover:underline">{one.name}</Link></th>)}</tr></thead><tbody>{([['On the market', 'live'], ['In suburbs', 'liveIn'], ['Sold or let in a year', 'sold'], ['In suburbs', 'soldIn']] as const).map(([label, key]) => <tr key={key} className="border-t border-line"><th scope="row" className="p-2 text-left font-medium">{label}</th>{picked.map((one) => <td key={one.id} className={`p-2 text-lg ${one[key] > 0 && one[key] === Math.max(...picked.map((other) => other[key])) ? 'font-bold text-good' : ''}`}>{one[key]}</td>)}</tr>)}</tbody></table></div></Dialog>
            {asking && <AskDialog open onClose={() => setAsking(null)} title={`Ask ${asking.name}`} kind="agent" id={asking.id} />}
        </SiteShell>
    );
}

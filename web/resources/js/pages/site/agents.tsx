import { Hook } from '@/ui/public/hook';
import { Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { Button } from '@/ui/button';
import { Plus, Search, X } from '@/ui/icons';
import { PlaceBox } from '@/ui/place-box';
import { AskDialog } from '@/ui/public/ask';
import { SiteShell } from '@/ui/public/site-shell';
import { AgentCards, Face, type AgentCardData } from './agent-card';

type Props = { months: number | null; words: string; kind: string; order: string; field: string | null; place: string | null; suburb: string | null; agents: AgentCardData[] };
const kinds = [['sales', 'Sales Agents'], ['buyers', 'Buyer Agents'], ['managers', 'PM Agents'], ['agencies', 'Agencies']] as const;
const orders = [['new', 'Joined (New - Old)'], ['old', 'Joined (Old - New)'], ['a-z', 'Name (A-Z)'], ['z-a', 'Name (Z-A)']] as const;
const most = 4;

const fields = [['', 'All', ''], ['residential', 'Residential', 'bg-residential'], ['commercial', 'Commercial', 'bg-commercial'], ['rural', 'Rural', 'bg-rural']] as const;

export default function Agents({ months, words, kind, order, field, place, suburb, agents }: Props) {
    const [typed, setTyped] = useState(words);
    const [chosen, setChosen] = useState<number[]>([]);
    const [asking, setAsking] = useState<AgentCardData | null>(null);
    const leads = (usePage().props as unknown as { leads: boolean }).leads;
    const isAgencies = kind === 'agencies' && !suburb;
    const path = isAgencies ? '/agency' : '/agent';
    const address = (change: Record<string, string>) => {
        const all = { field: field ?? '', show: kind, order, q: typed.trim(), ...change };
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
                    <div className="flex w-full items-center rounded-control border border-line-strong pl-3 focus-within:outline-3 focus-within:outline-offset-2 focus-within:outline-action md:w-112"><Search size={18} aria-hidden /><PlaceBox<{ slug: string; label: string }> label="Agent, agency, suburb or postcode" hideLabel small className="flex-1" value={typed} onChange={setTyped} placeholder="Search by Agent name, Suburb or Postcode" address="/places/suburbs" words={(one) => one.label} onEnter={() => go()} onPick={(one) => router.visit(address({ suburb: one.slug, q: '' }))} /><Button look="search" onClick={() => go()} className="m-1 shrink-0 px-4">Search</Button></div>
                </div>
                <nav aria-label="What they work with" className="mt-3 flex flex-wrap gap-2">{fields.map(([key, label, colour]) => <Link key={label} href={address({ field: key, ...(place ? { suburb: place } : {}) })} aria-current={(field ?? '') === key ? 'page' : undefined} className={`flex min-h-11 items-center gap-2 rounded-pill border px-3.5 font-medium lg:min-h-9 ${(field ?? '') === key ? 'border-ink bg-canvas font-bold' : 'border-line-strong hover:bg-canvas'}`}>{colour && <span aria-hidden className={`size-3 rounded-pill ${colour}`} />}{label}</Link>)}</nav>
                {!suburb && <label className="mt-3 flex items-center justify-end gap-2"><span className="font-semibold">Sort by:</span><select value={order} onChange={(event) => go({ order: event.target.value })} className="min-h-11 rounded-control border border-line-strong bg-surface px-3 lg:min-h-10">{orders.map(([key, label]) => <option key={key} value={key}>{label}</option>)}</select></label>}
                <div className="mt-6">{agents.length > 0 ? <AgentCards agents={agents} path={path} acts={{ chosen, onCompare: compare, onAsk: leads && !isAgencies ? setAsking : undefined, hasChat: leads && !isAgencies }} /> : <p className="rounded-card border border-line p-6 text-center">{field && words === '' ? `No ${isAgencies ? 'agency' : 'agent'} for ${field} property here yet.` : 'Nobody found. Try part of the name, or a suburb nearby.'}{field && <Link href={address({ field: '', ...(place ? { suburb: place } : {}) })} className="mx-auto mt-2 flex min-h-11 w-fit items-center font-semibold text-action-dark underline">Show all</Link>}</p>}</div>
                {months !== null && <Hook title="You may change your mind" className="mt-10">Pay for the package yourself, and it stays with your home. Choose another agent within {months} months, and you do not pay again until it is sold.</Hook>}
            </div>
            {picked.length > 0 && <section data-dock="always" aria-label="Compare" className="fixed inset-x-0 bottom-0 z-30 rounded-t-2xl border-t-2 border-action bg-surface px-4 py-3 shadow-[0_-6px_20px_#0f1b2d29]"><div className="mx-auto flex max-w-[1140px] flex-wrap items-center gap-x-6 gap-y-2.5 pr-16"><ul className="flex gap-3">{Array.from({ length: most }, (_, at) => picked[at]).map((one, at) => <li key={one?.id ?? `empty-${at}`} className={one ? 'relative' : 'max-sm:hidden'}>{one ? <><Face name={one.name} photo={one.photo} size="size-14 text-lg" /><button type="button" aria-label={`Take ${one.name} off`} onClick={() => compare(one.id)} className="absolute -top-2.5 -right-2.5 grid size-8 place-items-center"><span className="grid size-5 place-items-center rounded-pill bg-[#dc3545] text-white"><X size={14} aria-hidden /></span></button></> : <span aria-hidden className="grid size-14 place-items-center rounded-pill border-2 border-dashed border-line-strong text-ink-soft"><Plus size={20} /></span>}</li>)}</ul><p role="status" className="font-medium">{picked.length} {isAgencies ? (picked.length === 1 ? 'agency' : 'agencies') : picked.length === 1 ? 'agent' : 'agents'} selected</p><div className="flex gap-2.5 sm:ml-auto"><button type="button" onClick={() => setChosen([])} className="min-h-11 rounded-control border border-[#dc3545] px-4 font-medium text-[#c82333] hover:bg-canvas">Clear All</button><Button disabled={picked.length < 2} onClick={() => router.visit(`/agents/compare?${isAgencies ? 'show=agencies&' : ''}ids=${picked.map((one) => one.id).join(',')}`)}>{picked.length < 2 ? 'Choose one more' : `Compare (${picked.length})`}</Button></div></div></section>}
            {asking && <AskDialog open onClose={() => setAsking(null)} title={`Ask ${asking.name}`} kind="agent" id={asking.id} />}
        </SiteShell>
    );
}

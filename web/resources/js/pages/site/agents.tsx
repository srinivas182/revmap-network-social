import { router } from '@inertiajs/react';
import { Search } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/ui/button';
import { PlaceBox } from '@/ui/place-box';
import { SiteShell, wide } from '@/ui/public/site-shell';
import { AgentCards, type AgentCardData } from './agent-card';

export default function Agents({ words, suburb, agents }: { words: string; suburb: string | null; agents: AgentCardData[] }) {
    const [typed, setTyped] = useState(words);
    const go = () => router.visit(`/agents${typed.trim() ? `?q=${encodeURIComponent(typed.trim())}` : ''}`);
    return (
        <SiteShell title={suburb ? `Agents in ${suburb}` : 'Find an agent'}>
            <div className={`${wide} py-8 md:py-12`}>
                <h1 className="text-3xl font-bold">{suburb ? `Agents in ${suburb}` : 'Find an agent'}</h1>
                <p className="mt-1 text-lg text-ink-soft">{suburb ? 'Those with the most homes here come first.' : 'Type a name, an agency or a suburb.'}</p>
                <div className="mt-5 flex max-w-3xl items-center rounded-pill border border-line-strong p-1.5 focus-within:outline-3 focus-within:outline-offset-2 focus-within:outline-action"><PlaceBox<{ slug: string; label: string }> label="Agent, agency or suburb" hideLabel className="flex-1" value={typed} onChange={setTyped} placeholder="Agent, agency or suburb" address="/places/suburbs" words={(one) => one.label} onEnter={go} onPick={(one) => router.visit(`/agents?suburb=${one.slug}`)} /><Button look="search" onClick={go} aria-label="Search" className="max-sm:px-3.5"><Search size={20} aria-hidden /><span className="max-sm:sr-only">Search</span></Button></div>
                <div className="mt-7">{agents.length > 0 ? <AgentCards agents={agents} /> : <p className="rounded-card border border-line p-6 text-center text-lg">No agent found. Try part of the name, or a suburb nearby.</p>}</div>
            </div>
        </SiteShell>
    );
}

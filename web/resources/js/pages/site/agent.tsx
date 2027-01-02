import { Link, usePage } from '@inertiajs/react';
import { House, Phone, Share2 } from '@/ui/icons';
import { useState } from 'react';
import { HomeGrid } from '@/pages/search/home-card';
import type { Card } from '@/pages/search/types';
import { Button } from '@/ui/button';
import { Empty } from '@/ui/card';
import { AskDialog } from '@/ui/public/ask';
import { CallDialog } from '@/ui/public/call-dialog';
import { ShareDialog } from '@/ui/public/share-dialog';
import { Section, SiteShell, wide } from '@/ui/public/site-shell';
import { ReviewsOnAgent } from '@/pages/reviews/on-agent';
import { Badges, type AgentReviews } from '@/pages/reviews/parts';
import { StarLine } from '@/ui/public/stars';
import { Face } from './agent-card';
import { countItems, Numbers, type Counts } from './numbers';

type Props = { agent: { worksIn: string[]; id: number; name: string; slug: string; photo: string | null; headline: string | null; about: string | null; phone: string | null; since: string }; agency: { name: string; slug: string; logo: string | null; colour: string | null } | null; counts: Counts; homes: Card[]; done: Card[]; saved: number[]; reviews: AgentReviews | null };

export default function Agent({ agent, agency, counts, homes, done, saved, reviews }: Props) {
    const [sharing, setSharing] = useState(false);
    const [asking, setAsking] = useState(false);
    const [calling, setCalling] = useState(false);
    const { leads, assistantCalls } = usePage().props as unknown as { leads: boolean; assistantCalls: boolean };
    const isNew = counts.buy + counts.rent + counts.sold + counts.let === 0;
    return (
        <SiteShell title={agent.name}>
            <div style={agency?.colour ? { backgroundColor: agency.colour } : undefined} className="grid h-18 place-items-center bg-strip px-4 text-lg font-semibold text-white">{agency ? <Link href={`/agency/${agency.slug}`} className="grid min-h-11 place-items-center hover:underline">{agency.logo ? <img src={agency.logo} alt={agency.name} className="h-11 w-auto" /> : agency.name}</Link> : 'Independent agent'}</div>
            <div className={`${wide} py-8`}>
                <div className="grid gap-6 md:grid-cols-[auto_1fr_auto] md:items-center">
                    <Face name={agent.name} photo={agent.photo} size="size-36 text-5xl" />
                    <div className="max-md:text-center"><h1 className="text-3xl font-bold sm:text-4xl">{agent.name}</h1><p className="mt-1 text-lg text-ink-soft">{agent.headline ?? (agency ? `Agent at ${agency.name}` : 'Agent')}</p>{agent.worksIn.length > 0 && <p className="text-ink-soft">Works with {agent.worksIn.join(', ')} property</p>}{reviews && <a href="#review" className="mt-1 inline-flex min-h-11 items-center hover:underline"><StarLine stars={reviews.average === null ? null : { average: reviews.average, count: reviews.count }} /></a>}{reviews && reviews.badges.length > 0 && <Badges badges={reviews.badges} />}{isNew && <p className="mt-1 font-semibold text-good">New on SRE</p>}</div>
                    <div className="grid gap-2.5 max-md:grid-cols-2">{leads && assistantCalls && <Button className="min-h-12 px-6 max-md:col-span-2" onClick={() => setCalling(true)}>Book a call</Button>}{leads && <Button look={assistantCalls ? 'line' : 'action'} className="min-h-12 px-6 max-md:col-span-2" onClick={() => setAsking(true)}>Ask {agent.name.split(' ')[0]}</Button>}{agent.phone && <a href={`tel:${agent.phone.replace(/[^\d+]/g, '')}`} className="flex min-h-12 items-center justify-center gap-2 rounded-control border border-line-strong px-6 font-semibold hover:bg-canvas"><Phone size={18} aria-hidden />Call</a>}<Button look="line" onClick={() => setSharing(true)} className={agent.phone ? '' : 'max-md:col-span-2'}><Share2 size={18} aria-hidden />Share</Button></div>
                </div>
                {!isNew && <div className="mt-7"><Numbers items={countItems(counts)} /></div>}
                {agent.about && <section className="mt-8 max-w-3xl"><h2 className="text-xl font-bold">About {agent.name.split(' ')[0]}</h2><p className="mt-2 text-lg whitespace-pre-line">{agent.about}</p></section>}
            </div>
            {homes.length + done.length === 0 && <Section grey title={`Homes with ${agent.name.split(' ')[0]}`}><div className="rounded-card border border-line bg-surface px-4"><Empty title="No homes on the site now" icon={House} action={agency ? { label: `Homes with ${agency.name}`, href: `/agency/${agency.slug}` } : { label: 'Search all homes', href: '/search' }}>{leads ? `Thinking of selling? Ask ${agent.name.split(' ')[0]} what your home is worth.` : 'New homes come here by themselves.'}</Empty></div></Section>}
            {homes.length > 0 && <Section grey title={`Homes with ${agent.name.split(' ')[0]}`}><HomeGrid homes={homes} saved={saved} /></Section>}
            {done.length > 0 && <Section title="Sold and let"><HomeGrid homes={done} saved={saved} /></Section>}
            {reviews && <div className={`${wide} pb-12`}><ReviewsOnAgent id={agent.id} name={agent.name} reviews={reviews} /></div>}
            <AskDialog open={asking} onClose={() => setAsking(false)} title={`Ask ${agent.name}`} kind="agent" id={agent.id} />
            <CallDialog to={calling ? { kind: 'agent', id: agent.id, about: 'other' } : null} onClose={() => setCalling(false)} page={agent.id} />
            <ShareDialog open={sharing} onClose={() => setSharing(false)} path={`/agent/${agent.slug}`} title={agent.name} />
        </SiteShell>
    );
}

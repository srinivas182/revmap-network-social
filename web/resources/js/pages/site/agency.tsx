import { Globe, MapPin, Phone, Share2 } from 'lucide-react';
import { useState } from 'react';
import { HomeGrid } from '@/pages/search/home-card';
import type { Card } from '@/pages/search/types';
import { Button } from '@/ui/button';
import { ShareDialog } from '@/ui/public/share-dialog';
import { Section, SiteShell, wide } from '@/ui/public/site-shell';
import { AgentCards, type AgentCardData } from './agent-card';
import { countItems, Numbers, type Counts } from './numbers';

type Props = { agency: { name: string; slug: string; logo: string | null; colour: string | null; about: string | null; phone: string | null; website: string | null; address: string | null }; team: AgentCardData[]; counts: Counts; homes: Card[]; done: Card[]; saved: number[] };
const line = 'flex min-h-11 items-center gap-2.5 font-medium';

export default function Agency({ agency, team, counts, homes, done, saved }: Props) {
    const [sharing, setSharing] = useState(false);
    return (
        <SiteShell title={agency.name}>
            <div style={agency.colour ? { backgroundColor: agency.colour } : undefined} className="bg-strip text-white"><div className={`${wide} grid min-h-44 place-items-center py-8 text-center`}><div>{agency.logo && <img src={agency.logo} alt="" className="mx-auto mb-3 h-20 w-auto" />}<h1 className="text-3xl font-bold sm:text-4xl">{agency.name}</h1></div></div></div>
            <div className={`${wide} py-8`}>
                <Numbers items={countItems(counts)} />
                <div className="mt-7 grid gap-6 md:grid-cols-[1.6fr_1fr]">
                    <section><h2 className="text-xl font-bold">About us</h2><p className="mt-2 text-lg whitespace-pre-line">{agency.about ?? `${agency.name} is on Social Real Estate.`}</p></section>
                    <section className="h-fit rounded-card border border-line p-5"><h2 className="mb-1 text-lg font-bold">Contact</h2>{agency.phone && <a href={`tel:${agency.phone.replace(/[^\d+]/g, '')}`} className={`${line} text-action-dark hover:underline`}><Phone size={19} aria-hidden />{agency.phone}</a>}{agency.website && <a href={agency.website} target="_blank" rel="noopener nofollow" className={`${line} text-action-dark hover:underline`}><Globe size={19} aria-hidden />Website</a>}{agency.address && <p className={line}><MapPin size={19} aria-hidden className="shrink-0" />{agency.address}</p>}<Button look="line" className="mt-2 w-full" onClick={() => setSharing(true)}><Share2 size={18} aria-hidden />Share</Button></section>
                </div>
            </div>
            {homes.length > 0 && <Section grey title="Our homes"><HomeGrid homes={homes} saved={saved} /></Section>}
            {team.length > 0 && <Section title="Our team"><AgentCards agents={team} /></Section>}
            {done.length > 0 && <Section grey title="Sold and let"><HomeGrid homes={done} saved={saved} /></Section>}
            <ShareDialog open={sharing} onClose={() => setSharing(false)} path={`/agency/${agency.slug}`} title={agency.name} />
        </SiteShell>
    );
}

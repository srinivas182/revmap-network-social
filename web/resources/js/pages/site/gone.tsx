import { Hook } from '@/ui/public/hook';
import { HomeGrid } from '@/pages/search/home-card';
import type { Card } from '@/pages/search/types';
import { ButtonLink } from '@/ui/button';
import { Section, SiteShell, wide } from '@/ui/public/site-shell';

export default function Gone({ name, homes, alerts }: { name: string; homes: Card[]; alerts: boolean }) {
    return <SiteShell title="No longer here"><div className={`${wide} py-14 text-center`}><h1 className="text-3xl font-bold">This home is no longer here</h1><p className="mt-2 text-lg text-ink-soft">{name || 'It'} was taken off the market.</p>{!alerts && <p className="mt-5"><ButtonLink href="/search">Search other homes</ButtonLink></p>}</div>{alerts && <div className="px-4 pb-12"><Hook title="Be the first to hear of the next one" href="/search" button="Search now">Search the way you like, press Alert me, and we email you when a home like it comes.</Hook></div>}{homes.length > 0 && <Section grey title="New on the market"><HomeGrid homes={homes} saved={[]} /></Section>}</SiteShell>;
}

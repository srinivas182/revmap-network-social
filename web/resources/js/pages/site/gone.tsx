import { HomeGrid } from '@/pages/search/home-card';
import type { Card } from '@/pages/search/types';
import { ButtonLink } from '@/ui/button';
import { Section, SiteShell, wide } from '@/ui/public/site-shell';

export default function Gone({ name, homes }: { name: string; homes: Card[] }) {
    return <SiteShell title="No longer here"><div className={`${wide} py-14 text-center`}><h1 className="text-3xl font-bold">This home is no longer here</h1><p className="mt-2 text-lg text-ink-soft">{name || 'It'} was taken off the market.</p><p className="mt-5"><ButtonLink href="/search">Search other homes</ButtonLink></p></div>{homes.length > 0 && <Section grey title="New on the market"><HomeGrid homes={homes} saved={[]} /></Section>}</SiteShell>;
}

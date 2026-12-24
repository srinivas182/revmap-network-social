import { HomeGrid } from '@/pages/search/home-card';
import type { Card } from '@/pages/search/types';
import { ButtonLink } from '@/ui/button';
import { Section, SiteShell, wide } from '@/ui/public/site-shell';
import { Numbers } from './numbers';
import { SchoolRows, schoolTypes, sectors, type NearSchool } from './schools';

type Props = { school: { slug: string; name: string; suburb: string; state: string; postcode: string; type: string; sector: string }; zoned: boolean; year: number | null; km: number; homes: Card[]; rentals: Card[]; sales: number; lets: number; near: NearSchool[]; saved: number[] };

export default function School({ school, zoned, year, km, homes, rentals, sales, lets, near, saved }: Props) {
    const all = (market: string) => `/search?market=${market}&school=${school.slug}`;
    const where = zoned ? 'In its zone' : `Within ${km} km`;
    return (
        <SiteShell title={`Homes near ${school.name}`}>
            <div className="bg-canvas"><div className={`${wide} py-9 md:py-12`}>
                <h1 className="text-3xl font-bold wrap-anywhere sm:text-5xl">{school.name}</h1><p className="mt-1 text-lg text-ink-soft">{school.suburb} {school.state} {school.postcode}</p>
                <div className="mt-6"><Numbers items={[['For sale', String(sales), where], ['For rent', String(lets), where], ['Years', schoolTypes[school.type] ?? '', 'Type of school'], ['Run by', sectors[school.sector] ?? '', 'Sector']]} /></div>
                <p className="mt-3 text-ink-soft">{zoned ? `These homes are in the ${year} zone of this school. Zones change, so check with the school before you decide.` : school.sector === 'government' ? `We do not have the zone of this school yet, so we show homes within ${km} km in a straight line.` : `This school has no zone. We show homes within ${km} km in a straight line.`}</p>
            </div></div>
            {homes.length + rentals.length === 0 && <Section title="No homes here today" text="We can tell you when one comes."><p className="text-center"><ButtonLink href={all('buy')}>Set an alert</ButtonLink></p></Section>}
            {homes.length > 0 && <Section title="For sale"><HomeGrid homes={homes} saved={saved} /><p className="mt-6 text-center"><ButtonLink look="line" href={all('buy')}>{sales > homes.length ? `See all ${sales}` : 'Filter or set an alert'}</ButtonLink></p></Section>}
            {rentals.length > 0 && <Section grey title="For rent"><HomeGrid homes={rentals} saved={saved} />{lets > rentals.length && <p className="mt-6 text-center"><ButtonLink look="line" href={all('rent')}>See all {lets}</ButtonLink></p>}</Section>}
            {near.length > 0 && <Section title="Schools nearby"><div className="mx-auto max-w-3xl"><SchoolRows schools={near} /></div></Section>}
            <p className={`${wide} pb-8 text-sm text-ink-soft`}>School details: ACARA.{zoned && ' Zones: State of Victoria (Department of Education), CC BY 4.0.'}</p>
        </SiteShell>
    );
}

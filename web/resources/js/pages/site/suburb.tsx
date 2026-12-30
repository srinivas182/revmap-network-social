import { Hook } from '@/ui/public/hook';
import { Link, usePage } from '@inertiajs/react';
import { formatNumber } from '@/lib/format';
import { HomeGrid } from '@/pages/search/home-card';
import type { Card } from '@/pages/search/types';
import { CostToBuy } from '@/pages/tools/cost-to-buy';
import { ButtonLink } from '@/ui/button';
import { AdvertBox, type Advert } from '@/ui/public/advert';
import { Section, SiteShell, wide } from '@/ui/public/site-shell';
import { AgentCards, type AgentCardData } from './agent-card';
import { Numbers } from './numbers';
import { SuburbPrices, type Prices } from './suburb-prices';

type Props = { months: number | null; suburb: { slug: string; name: string; state: string; postcode: string }; prices: Prices | null; mayAsk: boolean; numbers: { buy: number; rent: number; sold: number; asking: number | null; rentWeek: number | null; soldPrice: number | null }; homes: Card[]; rentals: Card[]; sold: Card[]; agents: AgentCardData[]; near: { slug: string; name: string }[]; local: Advert[]; saved: number[] };
const middle = (sum: number | null, unit = '') => (sum === null ? 'Too few to say' : `$${formatNumber(sum)}${unit}`);

export default function Suburb({ months, suburb, numbers, prices, mayAsk, homes, rentals, sold, agents, near, local, saved }: Props) {
    const waiting = (usePage().props as { waiting?: boolean }).waiting;
    const all = (market: string) => `/search?market=${market}&places=${suburb.slug}`;
    const { sums } = (usePage().props as unknown as { tools: { sums: boolean } }).tools;
    const price = numbers.asking ?? numbers.soldPrice;
    const empty = homes.length + rentals.length + sold.length === 0;
    return (
        <SiteShell title={`${suburb.name}, ${suburb.state} ${suburb.postcode}`}>
            <div className="bg-canvas"><div className={`${wide} py-9 md:py-12`}>
                <h1 className="text-3xl font-bold sm:text-5xl">{suburb.name}</h1><p className="mt-1 text-lg text-ink-soft">{suburb.state} {suburb.postcode}</p>
                <div className="mt-6"><Numbers items={[['For sale', String(numbers.buy), 'Now'], ['For rent', String(numbers.rent), 'Now'], ['Middle asking price', middle(numbers.asking), 'Homes for sale now'], numbers.soldPrice !== null ? ['Middle sold price', middle(numbers.soldPrice), 'Last 12 months'] : ['Middle rent', middle(numbers.rentWeek, ' a week'), 'Homes for rent now']]} /></div>
                <p className="mt-3 text-sm text-ink-soft">From homes on Social Real Estate only. We show a middle price when 5 or more homes give one.</p>
            </div></div>
            {(prices || mayAsk) && <Section title={`Prices in ${suburb.name}`}>{prices && <SuburbPrices prices={prices} />}{mayAsk && <div className="mx-auto mt-6 grid max-w-md gap-2 text-center"><p>Do you own a home here? See what homes like yours sold for.</p><ButtonLink href={`/price-range?suburb=${suburb.slug}`}>Show the range</ButtonLink></div>}</Section>}
            {sums && price !== null && <Section grey title={`Cost to buy in ${suburb.name}`} text={`With the middle ${numbers.asking !== null ? 'asking price' : 'sold price'} of ${middle(price)}.`}><div className="mx-auto max-w-2xl rounded-2xl bg-surface text-left"><CostToBuy state={suburb.state} price={price} /></div></Section>}
            {empty && <Section title="No homes here today" text="New homes come every day. Look at a suburb nearby, or let us tell you."><p className="text-center"><ButtonLink href={all('buy')}>Set an alert</ButtonLink></p>{waiting && <p className="mt-3 text-center text-ink-soft">We open area by area. <Link href={`/waiting?suburb=${suburb.slug}`} className="font-medium text-action-dark hover:underline">Tell me when you open here</Link></p>}</Section>}
            {homes.length > 0 && <Section title="For sale"><HomeGrid homes={homes} saved={saved} />{numbers.buy > homes.length && <p className="mt-6 text-center"><ButtonLink look="line" href={all('buy')}>See all {numbers.buy}</ButtonLink></p>}</Section>}
            {rentals.length > 0 && <Section grey title="For rent"><HomeGrid homes={rentals} saved={saved} />{numbers.rent > rentals.length && <p className="mt-6 text-center"><ButtonLink look="line" href={all('rent')}>See all {numbers.rent}</ButtonLink></p>}</Section>}
            {agents.length > 0 && <Section title={`Agents in ${suburb.name}`}><AgentCards agents={agents} /></Section>}
            {months !== null && <div className="px-4 pb-12 pt-4"><Hook title={`Thinking of selling in ${suburb.name}?`} href="/calculators?show=sell" button="See what you keep">See the whole cost first, before you talk to anyone.</Hook></div>}
            {sold.length > 0 && <Section grey title="Sold"><HomeGrid homes={sold} saved={saved} /></Section>}
            {local.length > 0 && <Section title="Local services"><ul className="grid gap-5 sm:grid-cols-2 lg:grid-cols-4">{local.map((one) => <li key={one.id}><AdvertBox advert={one} /></li>)}</ul></Section>}
            {near.length > 0 && <Section title="Suburbs nearby"><ul className="flex flex-wrap justify-center gap-2.5">{near.map((one) => <li key={one.slug}><Link href={`/suburb/${one.slug}`} className="flex min-h-11 items-center rounded-pill border border-line-strong px-4 font-medium hover:bg-canvas">{one.name}</Link></li>)}</ul></Section>}
        </SiteShell>
    );
}

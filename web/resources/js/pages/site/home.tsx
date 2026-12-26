import { Link, router } from '@inertiajs/react';
import { Building2, House, Megaphone, Search, Tractor, UsersRound, type LucideIcon } from 'lucide-react';
import { useState } from 'react';
import { HomeGrid } from '@/pages/search/home-card';
import type { Card } from '@/pages/search/types';
import { Button, ButtonLink } from '@/ui/button';
import { PlaceBox } from '@/ui/place-box';
import { Section, SiteShell } from '@/ui/public/site-shell';
import { audiences } from './audiences';

type Place = { slug: string; label: string; school?: boolean };
type Props = { homes: Card[]; saved: number[]; art: boolean; search: boolean; plain: boolean; suburbs: { slug: string; name: string; homes: number }[] };
const kinds: [string, string, LucideIcon, string][] = [['residential', 'Residential', House, 'bg-[#1f8f62]'], ['commercial', 'Commercial', Building2, 'bg-commercial'], ['rural', 'Rural', Tractor, 'bg-action']];
const markets = [['buy', 'Buy'], ['sold', 'Sold'], ['rent', 'Rent'], ['let', 'Let'], ['agents', 'Agents']] as const;
const apart: [LucideIcon, string, string, string][] = [
    [UsersRound, 'bg-[#1a8f60]', 'Why Not Try Something Different?', 'Property marketing in Australia has looked much the same for a long time, and it works for many people. We just think there’s room for another option: one that reaches buyers through local networks and real social connections, alongside the tools agents already know, with more value staying close to home.'],
    [Megaphone, 'bg-[#b45f00]', 'Digital Billboards Don’t Have Friends Who Are Looking to Buy', 'Digital billboards can’t recommend properties to your cousin who’s just got a promotion, but our socialisers can. We’ve tapped into the most powerful marketing force on earth: people who know people who need houses. So if you have internet access you too could profit from promoting property.'],
    [House, 'bg-[#d92d3a]', 'Houses Have Features, Homes Have Feeling: Search for Both', 'Let’s face it, any portal will return a 3 bed / 2 bath result if that’s what you search. But what if you want to be close to a golf course and walking distance to the beach or public transport? Our search puts your lifestyle priorities front and centre, because a home is more than just walls and a roof.'],
];

export default function Home({ homes, saved, art, search, plain, suburbs }: Props) {
    return (
        <SiteShell title="">
            <div className="relative grid min-h-[34rem] place-items-center overflow-hidden bg-[#252b30] bg-[url(/brand/hero.webp)] bg-cover bg-center px-4 py-12 max-md:bg-left md:min-h-[44rem]">
                <div aria-hidden className="absolute inset-0 bg-black/45 md:bg-black/15" />
                <div className="relative w-full max-w-4xl">
                    <h1 className="text-center text-4xl leading-tight font-bold text-white [text-shadow:0_2px_12px_#0009] sm:text-5xl">The future of real estate is <span className="bg-linear-to-r from-[#4cc3ff] to-[#ff7a6d] bg-clip-text text-transparent [text-shadow:none]">Social</span></h1>
                    {search && <SearchCard plain={plain} />}
                </div>
            </div>

            <Section title="How to get the most out of Social Real Estate" text="Whether you’re an agent, buyer, seller, socialiser, or community group, here’s how to make the platform work for you.">
                <ul className="grid gap-4 sm:grid-cols-2 lg:grid-cols-5">{audiences.map((one) => (
                    <li key={one.key} className="relative flex flex-col rounded-2xl border border-line p-4 text-center shadow-sm transition hover:border-action">
                        {art ? <img src={`/brand/home/${one.key}.webp`} alt="" loading="lazy" className="mx-auto aspect-3/2 w-full max-w-64 object-contain" /> : <span aria-hidden className={`mx-auto my-3 grid size-20 place-items-center rounded-pill text-white ${one.colour}`}><one.icon size={38} /></span>}
                        <h3 className="mt-2 text-lg font-bold">{one.name}</h3>
                        <p className="mt-1 mb-4 flex-1 text-ink-soft">{one.line}</p>
                        <p className="border-t border-line pt-3">Have questions?<Link href={`/for/${one.key}`} className="block min-h-11 pt-1 font-semibold text-search after:absolute after:inset-0">Get answers here.<span className="sr-only"> For {one.name}</span></Link></p>
                    </li>
                ))}</ul>
            </Section>

            {homes.length > 0 && <Section grey title="Featured Properties"><HomeGrid homes={homes.slice(0, homes.length >= 8 ? 8 : 4)} saved={saved} />{search && <p className="mt-7 text-center"><ButtonLink href="/search" look="line">See all homes</ButtonLink></p>}</Section>}

            {suburbs.length > 0 && <Section title="Look around a suburb"><ul className="flex flex-wrap justify-center gap-2.5">{suburbs.map((one) => <li key={one.slug}><Link href={`/suburb/${one.slug}`} className="flex min-h-11 items-center gap-2 rounded-pill border border-line-strong px-4 font-medium hover:bg-canvas">{one.name}<span className="text-ink-soft">{one.homes}<span className="sr-only"> homes</span></span></Link></li>)}</ul></Section>}

            <Section title="What sets Social Real Estate apart?" text="A smarter, more inclusive way to connect people and property."><ul className="mx-auto grid max-w-6xl gap-8 md:grid-cols-3">{apart.map(([Icon, colour, title, text]) => <li key={title}><span aria-hidden className={`mb-3 grid size-14 place-items-center rounded-pill text-white ${colour}`}><Icon size={27} /></span><h3 className="text-lg font-bold">{title}</h3><p className="mt-1 text-ink-soft">{text}</p></li>)}</ul></Section>
        </SiteShell>
    );
}

function SearchCard({ plain }: { plain: boolean }) {
    const [kind, setKind] = useState('residential');
    const [market, setMarket] = useState<(typeof markets)[number][0]>('buy');
    const [typed, setTyped] = useState('');
    const agents = market === 'agents';
    const go = (words = typed) => {
        const said = words.trim();
        if (agents) router.visit(`/agents${said ? `?q=${encodeURIComponent(said)}` : ''}`);
        else if (said && plain) router.post('/search/words', { words: `${market === 'rent' ? 'rent ' : ''}${said}` });
        else router.visit(`/search?market=${market}&kinds=${kind}`);
    };
    return (
        <div className="mx-auto mt-7 rounded-2xl bg-white/97 p-4 shadow-xl sm:p-6">
            <div role="group" aria-label="Kind of property" className={`flex justify-center gap-5 ${agents ? 'invisible' : ''}`}>{kinds.map(([key, label, Icon, colour]) => <button key={key} type="button" aria-pressed={kind === key} onClick={() => setKind(key)} className="grid justify-items-center gap-1.5"><span aria-hidden className={`grid size-12 place-items-center rounded-pill ${key === 'commercial' ? 'text-ink' : 'text-white'} ${colour}`}><Icon size={23} /></span><span className={`border-b-2 pb-1 ${kind === key ? 'border-ink font-bold' : 'border-transparent'}`}>{label}</span></button>)}</div>
            <div role="group" aria-label="What you want to do" className="mx-auto mt-4 flex w-fit max-w-full rounded-pill border border-line bg-[#ececec] p-0.5">{markets.map(([key, label]) => <button key={key} type="button" aria-pressed={market === key} onClick={() => setMarket(key)} className={`min-h-11 rounded-pill px-3 sm:px-6 ${market === key ? 'bg-white font-bold shadow' : ''}`}>{label}</button>)}</div>
            <div className="mt-4 flex items-center rounded-pill border border-line-strong bg-white p-1.5 focus-within:outline-3 focus-within:outline-offset-2 focus-within:outline-action">
                <PlaceBox<Place> label={agents ? 'Agent, agency or suburb' : 'Suburb, postcode or school'} hideLabel className="flex-1" value={typed} onChange={setTyped} placeholder={agents ? 'Agent, agency or suburb' : 'Suburb, Postcode or School'} address={agents ? '/places/suburbs' : '/places/suburbs?schools=1'} words={(one) => one.label} onEnter={() => go()}
                    onPick={(one) => router.visit(agents ? `/agents?suburb=${one.slug}` : `/search?market=${market}&kinds=${kind}&${one.school ? 'school' : 'places'}=${one.slug}`)} />
                <Button look="search" onClick={() => go()} aria-label="Search" className="shrink-0 max-sm:px-3.5"><Search size={20} aria-hidden /><span className="max-sm:sr-only">Search</span></Button>
            </div>
            {plain && !agents && <p className="mt-3 flex flex-wrap items-center justify-center gap-2 text-ink-soft">Or just say it:<button type="button" onClick={() => go('3 bed with a shed under $900k')} className="min-h-11 rounded-pill border border-line-strong bg-white px-4 text-ink hover:bg-canvas">3 bed with a shed under $900k</button></p>}
        </div>
    );
}

import { Link, router } from '@inertiajs/react';
import { Search } from 'lucide-react';
import { useState } from 'react';
import { formatNumber } from '@/lib/format';
import { Button, ButtonLink } from '@/ui/button';
import { SiteShell, wide } from '@/ui/public/site-shell';
import { Cover, Raised, type GroupCard } from './parts';

type Props = { find: string; groups: GroupCard[]; older: string | null; newer: string | null };

export default function Groups({ find, groups, older, newer }: Props) {
    const [words, setWords] = useState(find);
    return (
        <SiteShell title="Community groups">
            <div className="bg-strip px-4 py-12 text-center text-white md:py-16"><h1 className="text-3xl font-bold sm:text-5xl">Community groups</h1><p className="mx-auto mt-3 max-w-2xl text-lg">Clubs, schools and charities raise money when their members share homes.</p><form className="mx-auto mt-6 flex max-w-xl gap-2.5" onSubmit={(event) => { event.preventDefault(); router.get('/groups', words ? { find: words } : {}); }}><input aria-label="Name or suburb" placeholder="Name or suburb" value={words} onChange={(event) => setWords(event.target.value)} className="min-h-12 min-w-0 flex-1 rounded-pill bg-white px-5 text-ink placeholder:text-ink-soft" /><Button type="submit" look="search"><Search size={18} aria-hidden />Find</Button></form></div>
            <div className={`${wide} py-10`}>
                {groups.length === 0 ? <p className="py-8 text-center text-lg">{find ? 'We found no group with these words.' : 'The first group could be yours.'}</p> : <ul className="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">{groups.map((one) => <li key={one.id}><Link href={`/groups/${one.slug}`} className="flex h-full flex-col overflow-hidden rounded-card border border-line bg-surface hover:border-action"><Cover picture={one.picture} name="" /><span className="flex flex-1 flex-col p-5"><strong className="text-xl font-semibold">{one.name}</strong><span className="mb-3 text-ink-soft">{[one.suburb, `${formatNumber(one.supporters)} ${one.supporters === 1 ? 'person helps' : 'people help'}`].filter(Boolean).join(', ')}</span><span className="mt-auto block"><Raised raised={one.raised} goal={one.goal} aim={one.aim} /></span></span></Link></li>)}</ul>}
                {(older || newer) && <div className="mx-auto mt-6 grid max-w-md grid-cols-2 gap-2.5">{newer ? <ButtonLink href={newer} look="line">Back</ButtonLink> : <span />}{older && <ButtonLink href={older} look="line">Next</ButtonLink>}</div>}
                <div className="mt-10 rounded-card bg-[#1a7f56] p-7 text-center text-white"><h2 className="text-2xl font-bold">Is your club, school or charity not here?</h2><p className="mx-auto mt-2 max-w-xl">It is free. A person at SRE checks your group, and then you make its page.</p><Link href="/for/community" className="mt-5 inline-flex min-h-12 items-center rounded-control bg-white px-7 font-semibold text-ink hover:bg-canvas">How it works</Link></div>
            </div>
        </SiteShell>
    );
}

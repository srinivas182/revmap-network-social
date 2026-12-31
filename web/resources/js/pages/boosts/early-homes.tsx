import { clockShortDay } from '@/lib/clock';
import { formatNumber } from '@/lib/format';
import { HomeCard } from '@/pages/search/home-card';
import type { Card as Home } from '@/pages/search/types';
import { ButtonLink } from '@/ui/button';
import { CalendarClock, Pin } from '@/ui/icons';

export type EarlyHome = Home & { opens: string | null; step: 'agents' | 'members'; members: string | null };
const zone = 'Australia/Melbourne';

/** When a home in Early Access opens for everyone. It stands under its card, here and in the search. */
export function OpensOn({ opens, members }: { opens: string | null; members: string | null }) {
    return opens && <p className="mt-2 flex items-start gap-2 px-1 text-ink-soft"><CalendarClock size={18} aria-hidden className="mt-1 shrink-0" /><span>{members && <span className="block">Agents only until {clockShortDay(members, zone)}</span>}Opens for everyone {clockShortDay(opens, zone)}</span></p>;
}

/** The newest homes that this person may open. All of them are in the search, with the map and the filters. */
export function EarlyHomes({ homes, fits, total }: { homes: EarlyHome[]; fits: number; total: number }) {
    return (
        <section aria-label="Homes in Early Access" className="mt-7">
            <div className="mb-4 flex flex-wrap items-center justify-between gap-3"><div><h2 className="text-2xl font-bold">{formatNumber(total)} {total === 1 ? 'home is' : 'homes are'} open to you now</h2>{fits > 0 && fits < total && <p className="text-ink-soft">{formatNumber(fits)} {fits === 1 ? 'fits' : 'fit'} what you look for.</p>}</div><ButtonLink href="/search?early=1" className="max-sm:w-full"><Pin size={18} aria-hidden />See {total === 1 ? 'it' : 'them'} on the map</ButtonLink></div>
            <ul className="grid gap-5 *:min-w-0 sm:grid-cols-2 lg:grid-cols-3">{homes.map((home) => <li key={home.id} className="flex flex-col"><div className="flex-1"><HomeCard home={home} secret /></div><OpensOn opens={home.opens} members={home.step === 'agents' ? home.members : null} /></li>)}</ul>
        </section>
    );
}

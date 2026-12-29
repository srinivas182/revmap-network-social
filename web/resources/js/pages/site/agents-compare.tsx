import { Link, usePage } from '@inertiajs/react';
import { useState, type ReactNode } from 'react';
import { formatDay } from '@/lib/format';
import { Button } from '@/ui/button';
import { ArrowLeft, Mail, MessageCircle, Phone, Share2 } from '@/ui/icons';
import { AskDialog } from '@/ui/public/ask';
import { ShareDialog } from '@/ui/public/share-dialog';
import { SiteShell } from '@/ui/public/site-shell';
import { StarLine } from '@/ui/public/stars';
import { Face, type AgentCardData } from './agent-card';

type One = AgentCardData & { about: string | null; phone: string | null; since: string | null; homes: { id: number; slug: string; address: string; price: string; photos: string[] }[]; places: string[] };

/** Agents side by side. The best number of a row is bold, and nothing here is a score. */
export default function CompareAgents({ agencies, agents }: { agencies: boolean; agents: One[] }) {
    const [asking, setAsking] = useState<One | null>(null);
    const [sharing, setSharing] = useState(false);
    const { leads, mailNews } = usePage().props as unknown as { leads: boolean; mailNews?: number | null };
    const path = agencies ? '/agency' : '/agent';
    const without = (id: number) => `/agents/compare?${agencies ? 'show=agencies&' : ''}ids=${agents.filter((one) => one.id !== id).map((one) => one.id).join(',')}`;
    const best = (key: 'live' | 'sold' | 'suburbs') => Math.max(...agents.map((one) => one[key]));
    const top = Math.max(0, ...agents.map((one) => one.stars?.average ?? 0));
    const number = (key: 'live' | 'sold' | 'suburbs', one: One) => <strong className={`text-xl ${one[key] > 0 && one[key] === best(key) ? 'text-good' : 'font-medium'}`}>{one[key]}</strong>;
    const none = <span className="text-ink-soft">Not said</span>;
    const rows: [string, (one: One) => ReactNode][] = [
        ...(agents.some((one) => one.stars !== undefined) ? [['Reviews', (one: One) => <span className={one.stars && one.stars.average === top ? 'font-bold' : ''}><StarLine stars={one.stars ?? null} /></span>] as [string, (one: One) => ReactNode]] : []),
        ['On the market now', (one) => number('live', one)], ['Sold or let in a year', (one) => number('sold', one)], ['Suburbs they work in', (one) => number('suburbs', one)],
        ['Where', (one) => (one.places.length > 0 ? one.places.join(', ') : none)],
        ...(agencies ? [['Agents', (one: One) => <strong className="text-xl font-medium">{one.people ?? 0}</strong>] as [string, (one: One) => ReactNode]] : [['Agency', (one: One) => one.agency ?? 'Works alone'], ['On SRE since', (one: One) => (one.since ? formatDay(one.since.slice(0, 10)) : none)]] as [string, (one: One) => ReactNode][]),
        ['About', (one) => (one.about ?? one.headline ? <span className="line-clamp-6 text-left">{one.about ?? one.headline}</span> : none)],
        ['Their homes', (one) => (one.homes.length === 0 ? <span className="text-ink-soft">None on SRE yet</span> : <ul className="grid gap-2 text-left">{one.homes.map((home) => <li key={home.id}><Link href={`/property/${home.slug}`} className="flex min-h-11 items-center gap-2.5 hover:underline">{home.photos[0] ? <img src={home.photos[0]} alt="" loading="lazy" className="h-11 w-15 shrink-0 rounded-control object-cover" /> : <span aria-hidden className="h-11 w-15 shrink-0 rounded-control bg-canvas" />}<span className="min-w-0 leading-tight"><strong className="block text-sm font-semibold">{home.price}</strong><span className="line-clamp-2 text-sm text-ink-soft">{home.address}</span></span></Link></li>)}</ul>)],
    ];
    const act = 'flex min-h-11 w-full items-center justify-center gap-2 rounded-control border border-line-strong px-3 font-semibold hover:bg-canvas';
    return (
        <SiteShell title={agencies ? 'Compare agencies' : 'Compare agents'}>
            <div className="mx-auto w-full max-w-[1140px] px-4 py-6 md:py-8">
                <Link href={agencies ? '/agents?show=agencies' : '/agents'} className="inline-flex min-h-11 items-center gap-2 font-medium text-action-dark hover:underline"><ArrowLeft size={18} aria-hidden />All {agencies ? 'agencies' : 'agents'}</Link>
                <div className="mt-1 mb-5 flex flex-wrap items-center justify-between gap-3"><h1 className="text-2xl font-semibold sm:text-3xl">{agents.length} {agencies ? 'agencies' : 'agents'} side by side</h1><Button look="line" onClick={() => setSharing(true)}><Share2 size={18} aria-hidden />Share this page</Button></div>
                <div className="overflow-x-auto rounded-2xl border border-line">
                    <table className="w-full table-fixed text-center" style={{ minWidth: `${6.5 + agents.length * 12.5}rem` }}>
                        <thead><tr className="align-top"><td className="sticky left-0 z-10 w-26 bg-surface sm:w-40" />{agents.map((one) => <th key={one.id} scope="col" className="border-l border-line p-4 font-normal"><Face name={one.name} photo={one.photo} size="size-20 text-2xl" /><Link href={`${path}/${one.slug}`} className="mt-2 inline-flex min-h-11 items-center text-lg font-bold wrap-anywhere text-action-dark hover:underline">{one.name}</Link><div className="mt-2 grid gap-2">{leads && !agencies && <Button look="search" onClick={() => setAsking(one)}>Enquire</Button>}{leads && !agencies && <Link href={`/messages?to=${one.id}`} className={act}><MessageCircle size={17} aria-hidden />Chat</Link>}{typeof mailNews === 'number' && !agencies && <Link href={`/mail?to=${one.id}`} className={act}><Mail size={17} aria-hidden />Email</Link>}{one.phone && <a href={`tel:${one.phone.replace(/[^\d+]/g, '')}`} className={act}><Phone size={17} aria-hidden />Call</a>}{agents.length > 2 && <Link href={without(one.id)} className="min-h-11 content-center text-ink-soft hover:underline">Take off</Link>}</div></th>)}</tr></thead>
                        <tbody>{rows.map(([label, cell]) => <tr key={label} className="border-t border-line align-top"><th scope="row" className="sticky left-0 z-10 bg-surface p-3 text-left text-sm font-semibold sm:p-4 sm:text-base">{label}</th>{agents.map((one) => <td key={one.id} className="border-l border-line p-3 wrap-anywhere sm:p-4">{cell(one)}</td>)}</tr>)}</tbody>
                    </table>
                </div>
                <p className="mt-3 text-sm text-ink-soft">The highest number of a row is green. It is not advice whom to choose.</p>
            </div>
            <ShareDialog open={sharing} onClose={() => setSharing(false)} path={`${window.location.pathname}${window.location.search}`} title={agencies ? 'Agencies side by side' : 'Agents side by side'} />
            {asking && <AskDialog open onClose={() => setAsking(null)} title={`Ask ${asking.name}`} kind="agent" id={asking.id} />}
        </SiteShell>
    );
}

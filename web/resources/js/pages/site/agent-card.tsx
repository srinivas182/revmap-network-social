import { Link, usePage } from '@inertiajs/react';
import { ArrowLeftRight, Mail, MapPin, MessageCircle } from '@/ui/icons';
import { StarLine, type StarCount } from '@/ui/public/stars';

export type AgentCardData = { id: number; name: string; slug: string; photo: string | null; headline: string | null; agency: string | null; colour: string | null; logo: string | null; live: number; sold: number; liveIn: number; soldIn: number; suburbs: number; worksIn?: string[]; people?: number; stars?: StarCount };
type Acts = { chosen: number[]; onCompare: (id: number) => void; onAsk?: (one: AgentCardData) => void; hasChat?: boolean };
const initials = (name: string) => name.split(' ').slice(0, 2).map((part) => part[0]).join('');
export const count = (total: number, one: string) => `${total} ${one}${total === 1 ? '' : 's'}`;

export function Face({ name, photo, size = 'size-24 text-3xl' }: { name: string; photo: string | null; size?: string }) {
    return <span aria-hidden className={`mx-auto grid shrink-0 place-items-center overflow-hidden rounded-pill bg-action font-semibold text-white ${size}`}>{photo ? <img src={photo} alt="" className="size-full object-cover" /> : initials(name)}</span>;
}

export function AgentCards({ agents, path = '/agent', acts }: { agents: AgentCardData[]; path?: string; acts?: Acts }) {
    const hasMail = typeof usePage<{ mailNews?: number | null }>().props.mailNews === 'number';
    const act = 'relative z-10 flex min-h-11 flex-1 items-center justify-center gap-1.5 rounded-control border px-2 font-semibold lg:min-h-9';
    return (
        <ul className="grid gap-6 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">{agents.map((one) => (
            <li key={one.slug} className="relative flex flex-col overflow-hidden rounded-2xl border border-line bg-surface text-center shadow-sm hover:border-action">
                <div style={one.colour ? { backgroundColor: one.colour } : undefined} className="grid h-15 place-items-center bg-strip px-3 font-semibold text-white">{one.logo ? <img src={one.logo} alt={one.agency ?? ''} className="h-9 w-auto" /> : <span className="max-w-full truncate">{one.agency ?? 'Independent'}</span>}</div>
                <div className="flex flex-1 flex-col p-4">
                    <Face name={one.name} photo={one.photo} size="size-18 border-3 border-[#bfd4fb] text-2xl" />
                    <h3 className="mt-2 text-lg font-bold"><Link href={`${path}/${one.slug}`} className="after:absolute after:inset-0">{one.name}</Link></h3>
                    <p className="font-medium text-good">{one.live + one.sold === 0 ? 'New on SRE' : <span className="line-clamp-1 font-normal text-ink-soft">{one.headline}</span>}</p>
                    {(one.worksIn ?? []).length > 0 && <p className="text-sm text-ink-soft">{one.worksIn?.join(' · ')}</p>}
                    {one.stars !== undefined && <p className="mt-1"><StarLine stars={one.stars} /></p>}
                    <dl className="mt-3 grid grid-cols-2 rounded-control bg-canvas py-2.5">{([[one.live + one.sold, 'Listings'], [one.suburbs, 'Suburbs']] as const).map(([value, label]) => <div key={label} className="flex flex-col-reverse"><dt className="text-sm text-ink-soft">{label}</dt><dd className="text-lg font-bold text-action-dark">{value}</dd></div>)}</dl>
                    <dl className="mt-3 grid gap-1.5">{([['Active', one.live, one.liveIn], ['Sold', one.sold, one.soldIn]] as const).map(([label, homes, places]) => <div key={label} className="flex justify-center gap-3"><dt className="font-semibold">{label}</dt><dd className="text-ink-soft">{count(homes, 'Listing')} · {count(places, 'Suburb')}</dd></div>)}</dl>
                    {acts && <div className="mt-3 flex gap-2"><button type="button" aria-pressed={acts.chosen.includes(one.id)} aria-label={`Compare ${one.name}`} onClick={() => acts.onCompare(one.id)} className={`${act} border-action ${acts.chosen.includes(one.id) ? 'bg-action text-white' : 'text-action-dark hover:bg-action-soft'}`}><ArrowLeftRight size={16} aria-hidden />Compare</button>{acts.onAsk && <button type="button" aria-label={`Enquire with ${one.name}`} onClick={() => acts.onAsk?.(one)} className={`${act} border-[#dc3545] bg-[#dc3545] text-white hover:bg-[#c82333]`}>Enquire</button>}</div>}
                    {acts && (hasMail || acts.hasChat) && <div className="mt-2 flex gap-2">{hasMail && <Link href={`/mail?to=${one.id}`} aria-label={`Send SRE Mail to ${one.name}`} className={`${act} border-line-strong bg-surface text-ink hover:bg-canvas`}><Mail size={16} aria-hidden />Email</Link>}{acts.hasChat && <Link href={`/messages?to=${one.id}`} aria-label={`Chat with ${one.name}`} className={`${act} border-line-strong bg-surface text-ink hover:bg-canvas`}><MessageCircle size={16} aria-hidden />Chat</Link>}</div>}
                    <p className="mt-auto pt-3 font-semibold">{one.people === undefined ? (one.agency ?? 'Works alone') : count(one.people, 'agent')}</p>
                    {one.people !== undefined && one.headline && <p className="flex items-center justify-center gap-1 text-sm text-ink-soft"><MapPin size={14} aria-hidden />{one.headline}</p>}
                </div>
            </li>
        ))}</ul>
    );
}

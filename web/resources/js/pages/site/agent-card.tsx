import { Link } from '@inertiajs/react';

export type AgentCardData = { name: string; slug: string; photo: string | null; headline: string | null; agency: string | null; colour: string | null; logo: string | null; live: number; sold: number };
const initials = (name: string) => name.split(' ').slice(0, 2).map((part) => part[0]).join('');

export function Face({ name, photo, size = 'size-24 text-3xl' }: { name: string; photo: string | null; size?: string }) {
    return <span aria-hidden className={`mx-auto grid shrink-0 place-items-center overflow-hidden rounded-pill bg-action font-semibold text-white ${size}`}>{photo ? <img src={photo} alt="" className="size-full object-cover" /> : initials(name)}</span>;
}

export function AgentCards({ agents }: { agents: AgentCardData[] }) {
    return (
        <ul className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">{agents.map((one) => (
            <li key={one.slug} className="relative overflow-hidden rounded-2xl border border-line bg-surface text-center shadow-sm hover:border-action">
                <div style={one.colour ? { backgroundColor: one.colour } : undefined} className="grid h-13 place-items-center bg-strip px-3 font-semibold text-white">{one.logo ? <img src={one.logo} alt={one.agency ?? ''} className="h-8 w-auto" /> : <span className="truncate">{one.agency ?? 'Agent'}</span>}</div>
                <div className="p-4"><Face name={one.name} photo={one.photo} /><h3 className="mt-2.5 text-lg font-bold"><Link href={`/agent/${one.slug}`} className="after:absolute after:inset-0">{one.name}</Link></h3>{one.headline && <p className="line-clamp-2 text-ink-soft">{one.headline}</p>}<p className="mt-2 font-medium">{one.live + one.sold === 0 ? 'New on SRE' : `${one.live} now, ${one.sold} sold in a year`}</p></div>
            </li>
        ))}</ul>
    );
}

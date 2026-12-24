import { ArrowLeftRight, Bath, BedDouble, CarFront, Heart, Share2, SquareDashed, Sun, type LucideIcon } from 'lucide-react';
import { useState, type ReactNode } from 'react';

export type Property = {
    href: string;
    agency: { name: string; logo?: string };
    agent: { name: string; photo?: string };
    photo?: string;
    bonus: string | null;
    price: string;
    address: string;
    beds?: number;
    baths?: number;
    cars?: number;
    land?: string;
    kind?: string;
};

const initials = (name: string) => name.split(' ').slice(0, 2).map((part) => part[0]).join('');

export function PropertyCard({ property }: { property: Property }) {
    const [saved, setSaved] = useState(false);
    const facts = ([
        [BedDouble, property.beds, 'beds'], [Bath, property.baths, 'baths'], [CarFront, property.cars, 'car spaces'],
        [SquareDashed, property.land, 'land'], [Sun, property.kind, 'type'],
    ] as [LucideIcon, string | number | undefined, string][]).filter(([, value]) => value !== undefined && value !== 0);

    return (
        <article className="relative overflow-hidden rounded-2xl bg-surface shadow-[0_2px_12px_#0000002a]">
            <div className="relative flex h-13 items-center justify-between gap-3 bg-strip pr-20 pl-4 text-white">
                {property.agency.logo ? <img src={property.agency.logo} alt={property.agency.name} className="h-8 w-auto" /> : <strong className="truncate">{property.agency.name}</strong>}
                <span className="truncate">{property.agent.name}</span>
                <span aria-hidden className="absolute top-1 right-2 z-10 grid size-15 place-items-center overflow-hidden rounded-pill border-2 border-white bg-action font-semibold">
                    {property.agent.photo ? <img src={property.agent.photo} alt="" className="size-full object-cover" /> : initials(property.agent.name)}
                </span>
            </div>
            {property.photo
                ? <img src={property.photo} alt="" loading="lazy" className="aspect-3/2 w-full object-cover" />
                : <div className="grid aspect-3/2 place-items-center bg-linear-to-br from-[#cfe3f7] to-[#dff3e8] text-ink-soft">Photo coming soon</div>}
            <div className="px-4 pt-2 pb-4">
                <div className="relative z-10 flex items-center justify-end">
                    {property.bonus && <span className="mr-auto rounded-pill border border-[#a9dcc2] bg-good-soft px-3 py-0.5 text-sm font-semibold text-good"><abbr title="Socialiser Network Bonus" className="no-underline">SNB</abbr>: {property.bonus}</span>}
                    <IconButton label="Compare"><ArrowLeftRight size={20} aria-hidden /></IconButton>
                    <IconButton label="Share"><Share2 size={20} aria-hidden /></IconButton>
                    <IconButton label="Save" pressed={saved} onClick={() => setSaved(!saved)}><Heart size={21} aria-hidden className={saved ? 'fill-search text-search' : ''} /></IconButton>
                </div>
                <p className="text-xl font-bold">{property.price}</p>
                {/* The link covers the card, so the whole card opens the home. */}
                <h3 className="font-semibold"><a href={property.href} className="after:absolute after:inset-0">{property.address}</a></h3>
                <ul className="mt-2 flex flex-wrap gap-x-3.5 gap-y-1 text-ink-soft">
                    {facts.map(([Icon, value, label]) => <li key={label} className="flex items-center gap-1.5"><Icon size={18} aria-hidden /><span className="sr-only">{label}: </span>{value}</li>)}
                </ul>
            </div>
        </article>
    );
}

function IconButton({ label, pressed, onClick, children }: { label: string; pressed?: boolean; onClick?: () => void; children: ReactNode }) {
    return <button type="button" aria-label={label} aria-pressed={pressed} onClick={onClick} className="grid size-11 place-items-center rounded-pill hover:bg-canvas">{children}</button>;
}

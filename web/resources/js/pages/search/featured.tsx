import { Link } from '@inertiajs/react';
import { Bath, BedDouble, CarFront } from 'lucide-react';
import type { Card } from './types';

/** The paid place above the results. It always says Featured. */
export function FeaturedHome({ home }: { home: Card }) {
    const facts = ([[BedDouble, home.beds, 'beds'], [Bath, home.baths, 'baths'], [CarFront, home.cars, 'car spaces']] as const).filter(([, value]) => value);
    return (
        <Link href={`/property/${home.slug}`} className="grid overflow-hidden rounded-2xl border border-line bg-surface shadow-[0_2px_12px_#0000002a] sm:grid-cols-[1.25fr_1fr]">
            {home.photos[0] ? <img src={home.photos[0]} alt="" className="aspect-3/2 w-full object-cover sm:aspect-auto sm:h-full sm:max-h-72" /> : <span className="grid aspect-3/2 place-items-center bg-linear-to-br from-[#cfe3f7] to-[#dff3e8] text-ink-soft sm:aspect-auto sm:min-h-56">Photo coming soon</span>}
            <span className="flex flex-col justify-center gap-1.5 p-5 sm:p-7"><span className="mb-1 w-fit rounded-pill bg-ink px-3 py-0.5 text-sm font-semibold text-white">Featured</span><strong className="text-2xl font-bold">{home.price}</strong><span className="text-lg">{home.address}</span>{home.headline && <span className="line-clamp-2 text-ink-soft">{home.headline}</span>}<span className="mt-1.5 flex flex-wrap gap-x-5 gap-y-1.5 text-lg">{facts.map(([Icon, value, label]) => <span key={label} className="flex items-center gap-2"><Icon size={20} aria-hidden className="text-ink-soft" />{value}<span className="sr-only"> {label}</span></span>)}</span><span className="mt-1 text-ink-soft">{home.agency}</span></span>
        </Link>
    );
}

import { router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { postJson } from '@/lib/post-json';
import { PropertyCard } from '@/ui/public/property-card';
import { ShareDialog } from '@/ui/public/share-dialog';
import { landSize, type Card } from './types';

/** One home from a search, on the approved property card. */
export function HomeCard({ home, saved = false, onRemoved, compared, onCompare, secret = false }: { home: Card; secret?: boolean; saved?: boolean; onRemoved?: () => void; compared?: boolean; onCompare?: () => void }) {
    const { auth, offering } = usePage().props as unknown as { auth: { user: unknown }; offering?: Record<string, number> };
    const signedIn = auth.user !== null;
    const [sharing, setSharing] = useState(false);
    const save = async (on: boolean) => {
        if (!signedIn) { router.visit('/login'); return; }
        await postJson(`/saved/homes/${home.id}`, { on });
        if (!on) onRemoved?.();
    };
    return (
        <>
            <PropertyCard key={home.id} offer={offering?.[home.id] ? `/offers/${offering[home.id]}` : undefined} saved={saved} onSave={save} onShare={secret ? undefined : () => setSharing(true)} compared={compared} onCompare={onCompare} property={{
                href: `/property/${home.slug}`, agency: { name: home.agency, logo: home.agencyLogo ?? undefined, colour: home.colour ?? undefined }, agent: { name: home.agent ?? home.agency, photo: home.agentPhoto ?? undefined }, photos: home.photos, mark: home.mark ?? null, badge: home.status === 'active' ? null : home.statusLabel, bonus: home.bonus ? `$${home.bonus.toLocaleString('en-AU')}` : null, price: home.price, address: home.address,
                beds: home.beds ?? undefined, baths: home.baths ?? undefined, cars: home.cars ?? undefined, land: home.land ? landSize(home.land) : undefined, kind: home.kind ?? undefined,
            }} />
            <ShareDialog open={sharing} onClose={() => setSharing(false)} path={`/property/${home.slug}`} title={home.address} />
        </>
    );
}

/** Large shows two in a row, as on the home page. */
export function HomeGrid({ homes, saved, large = false }: { homes: Card[]; saved: number[]; large?: boolean }) {
    return <ul className={`grid gap-6 *:min-w-0 sm:grid-cols-2 ${large ? 'mx-auto max-w-[57rem]' : 'lg:grid-cols-3'}`}>{homes.map((home) => <li key={home.id}><HomeCard home={home} saved={saved.includes(home.id)} /></li>)}</ul>;
}

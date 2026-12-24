import { router, usePage } from '@inertiajs/react';
import { postJson } from '@/lib/post-json';
import { PropertyCard } from '@/ui/public/property-card';
import { landSize, type Card } from './types';

/** One home from a search, on the approved property card. */
export function HomeCard({ home, saved = false, onRemoved, compared, onCompare }: { home: Card; saved?: boolean; onRemoved?: () => void; compared?: boolean; onCompare?: () => void }) {
    const signedIn = (usePage().props as unknown as { auth: { user: unknown } }).auth.user !== null;
    const save = async (on: boolean) => {
        if (!signedIn) { router.visit('/login'); return; }
        await postJson(`/saved/homes/${home.id}`, { on });
        if (!on) onRemoved?.();
    };
    const share = async () => {
        const link = `${window.location.origin}/property/${home.id}`;
        if (navigator.share) await navigator.share({ title: home.address, url: link }).catch(() => undefined);
        else { await navigator.clipboard.writeText(link); window.alert('Link copied'); }
    };
    return <PropertyCard key={home.id} saved={saved} onSave={save} onShare={share} compared={compared} onCompare={onCompare} property={{
        href: `/property/${home.id}`, agency: { name: home.agency }, agent: { name: home.agent ?? home.agency }, photos: home.photos, badge: home.status === 'active' ? null : home.statusLabel, bonus: home.bonus ? `$${home.bonus.toLocaleString('en-AU')}` : null, price: home.price, address: home.address,
        beds: home.beds ?? undefined, baths: home.baths ?? undefined, cars: home.cars ?? undefined, land: home.land ? landSize(home.land) : undefined, kind: home.kind ?? undefined,
    }} />;
}

import { router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { postJson } from '@/lib/post-json';
import { Dialog } from '@/ui/dialog';
import { PropertyCard } from '@/ui/public/property-card';
import { ShareDialog } from '@/ui/public/share-dialog';
import { SaveHome } from './save-home';
import { landSize, type Card } from './types';

/** One home from a search, on the approved property card. */
export function HomeCard({ home, saved = false, onRemoved, compared, onCompare, secret = false, onPick, picked }: { onPick?: () => void; picked?: boolean; home: Card; secret?: boolean; saved?: boolean; onRemoved?: () => void; compared?: boolean; onCompare?: () => void }) {
    const { auth, offering } = usePage().props as unknown as { auth: { user: unknown }; offering?: Record<string, number> };
    const signedIn = auth.user !== null;
    const [sharing, setSharing] = useState(false);
    const [isSaved, setIsSaved] = useState(saved);
    const [asking, setAsking] = useState(false);
    const [told, setTold] = useState<string | null>(null);
    const save = (on: boolean): boolean => {
        if (!signedIn) { router.visit('/login'); return false; }
        if (on) { setAsking(true); return false; }
        setIsSaved(false);
        setTold(null);
        void postJson(`/saved/homes/${home.id}`, { on }).then(() => onRemoved?.());
        return true;
    };
    return (
        <div className="flex h-full flex-col">
            <div className="min-h-0 flex-1"><PropertyCard key={home.id} offer={offering?.[home.id] ? `/offers/${offering[home.id]}` : undefined} saved={isSaved} onSave={save} onPick={onPick} picked={picked} onShare={secret ? undefined : () => setSharing(true)} compared={compared} onCompare={onCompare} property={{
                href: `/property/${home.slug}`, agency: { name: home.agency, logo: home.agencyLogo ?? undefined, colour: home.colour ?? undefined }, agent: { name: home.agent ?? home.agency, photo: home.agentPhoto ?? undefined }, photos: home.photos, mark: home.mark ?? null, badge: home.status === 'active' ? null : home.statusLabel, bonus: home.bonus ? `$${home.bonus.toLocaleString('en-AU')}` : null, price: home.price, address: home.address,
                beds: home.beds ?? undefined, baths: home.baths ?? undefined, cars: home.cars ?? undefined, land: home.land ? landSize(home.land) : undefined, kind: home.kind ?? undefined,
            }} /></div>
            {told && <p role="status" className="mt-1.5 text-sm text-good">Saved in {told}</p>}
            <Dialog title="Save Property" open={asking} onClose={() => setAsking(false)}><SaveHome id={home.id} onClose={() => setAsking(false)} onDone={(folder) => { setAsking(false); setIsSaved(true); setTold(folder); }} /></Dialog>
            <ShareDialog open={sharing} onClose={() => setSharing(false)} path={`/property/${home.slug}`} title={home.address} />
        </div>
    );
}

/** Large shows two in a row, as on the home page. */
export function HomeGrid({ homes, saved, large = false }: { homes: Card[]; saved: number[]; large?: boolean }) {
    return <ul className={`grid gap-6 *:min-w-0 sm:grid-cols-2 ${large ? 'mx-auto max-w-[57rem]' : 'lg:grid-cols-3'}`}>{homes.map((home) => <li key={home.id}><HomeCard home={home} saved={saved.includes(home.id)} /></li>)}</ul>;
}

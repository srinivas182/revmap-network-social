import { router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { postJson } from '@/lib/post-json';
import { Dialog } from '@/ui/dialog';
import { say } from '@/ui/toast';
import { PropertyCard } from '@/ui/public/property-card';
import { ShareDialog } from '@/ui/public/share-dialog';
import { useCompare } from './compare-tray';
import { SaveHome } from './save-home';
import { FeatureWindow } from './feature-window';
import { landSize, type Card } from './types';

/** One home from a search, on the approved property card. */
export function HomeCard({ home, saved = false, onRemoved, secret = false, snb = false, onPick, picked, wide = false }: { /** Featured beside a map: the photos on the left, the facts on the right. */ wide?: boolean; /** The SNB switch of the search is on. The amount shows only then, as on the website before. */ snb?: boolean; onPick?: () => void; picked?: boolean; home: Card; secret?: boolean; saved?: boolean; onRemoved?: () => void; }) {
    const { auth, offering, clocks, stars } = usePage().props as unknown as { stars?: Record<string, { average: number; count: number }>; auth: { user: unknown }; offering?: Record<string, number>; clocks?: Record<string, string> };
    const signedIn = auth.user !== null;
    const compare = useCompare();
    const round = offering?.[home.id] ?? home.offer;
    const [sharing, setSharing] = useState(false);
    const [isSaved, setIsSaved] = useState(saved);
    const [asking, setAsking] = useState(false);
    const [features, setFeatures] = useState(false);
    const save = (on: boolean): boolean => {
        if (!signedIn) { router.visit('/login'); return false; }
        if (on) { setAsking(true); return false; }
        setIsSaved(false);
        void postJson(`/saved/homes/${home.id}`, { on }).then((answer) => { if (answer === null) { setIsSaved(true); say('That did not work. Please try again.', 'bad'); } else { say('Taken out of your saved homes.'); onRemoved?.(); } });
        return true;
    };
    return (
        <div className="flex h-full flex-col">
            <div className="min-h-0 flex-1"><PropertyCard key={home.id} offer={round ? `/offers/${round}` : undefined} offerEnds={clocks?.[home.id] ?? home.offerEnds} wide={wide} saved={isSaved} onSave={secret ? undefined : save} onPick={onPick} picked={picked} onShare={secret ? undefined : () => setSharing(true)} compared={compare.list.some((one) => one.id === home.id)} onCompare={secret ? undefined : () => compare.flip(home)} onFeatures={() => setFeatures(true)} property={{
                href: `/property/${home.slug}`, agency: { name: home.agency, logo: home.agencyLogo ?? undefined, colour: home.colour ?? undefined }, agent: { name: home.agent ?? home.agency, photo: home.agentPhoto ?? undefined, stars: stars?.[home.id] }, photos: home.photos, mark: home.mark ?? null, large: home.large, small: home.small, signs: home.signs, guide: home.guide, headline: home.headline, badge: home.status === 'active' ? null : home.statusLabel, bonus: snb && home.bonus ? `$${home.bonus.toLocaleString('en-AU')}` : null, price: home.price, address: home.address,
                beds: home.beds ?? undefined, baths: home.baths ?? undefined, cars: home.cars ?? undefined, land: home.land ? landSize(home.land) : undefined, kind: home.kind ?? undefined, wishes: home.wishes,
            }} /></div>
            <FeatureWindow early={secret} id={home.id} address={home.address} path={`/property/${home.slug}`} open={features} onClose={() => setFeatures(false)} />
            <Dialog title="Save Property" open={asking} onClose={() => setAsking(false)}><SaveHome id={home.id} onClose={() => setAsking(false)} onDone={(folder) => { setAsking(false); setIsSaved(true); say(`Saved in ${folder}.`, 'good', { text: 'See it', href: '/saved' }); }} /></Dialog>
            <ShareDialog open={sharing} onClose={() => setSharing(false)} path={`/property/${home.slug}`} title={home.address} card={{ photo: home.photos[0] ?? null, price: home.price, line: [home.beds && `${home.beds} beds`, home.baths && `${home.baths} baths`, home.cars && `${home.cars} cars`].filter(Boolean).join(', ') }} />
        </div>
    );
}

/** Large shows two in a row, as on the home page. */
export function HomeGrid({ homes, saved, large = false }: { homes: Card[]; saved: number[]; large?: boolean }) {
    return <ul className={`grid gap-6 *:min-w-0 sm:grid-cols-2 ${large ? 'lg:grid-cols-4' : 'lg:grid-cols-3'}`}>{homes.map((home) => <li key={home.id}><HomeCard home={home} saved={saved.includes(home.id)} /></li>)}</ul>;
}

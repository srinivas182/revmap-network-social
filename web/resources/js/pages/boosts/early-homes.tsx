import { useEffect, useRef, useState } from 'react';
import { clockShortDay } from '@/lib/clock';
import { formatNumber } from '@/lib/format';
import { openMap, type MapSpec } from '@/lib/map';
import { HomeCard } from '@/pages/search/home-card';
import type { Card as Home } from '@/pages/search/types';
import { Button } from '@/ui/button';
import { SelectField, TextField } from '@/ui/field';
import { CalendarClock } from '@/ui/icons';

export type EarlyHome = Home & { opens: string | null; step: 'agents' | 'members'; members: string | null; cost: number | null; postcode: string; place: { lat: number; lng: number; exact: boolean } | null };
type Choice = { where: string; most: string; beds: string; kind: string; order: string };
const zone = 'Australia/Melbourne';
const none: Choice = { where: '', most: '', beds: '', kind: '', order: 'new' };
const prices = [300_000, 400_000, 500_000, 600_000, 700_000, 800_000, 1_000_000, 1_250_000, 1_500_000, 2_000_000, 3_000_000];

/** The homes that members see first, as in the search: filters on top, the list on the left and the map on the right. */
export function EarlyHomes({ homes, fits, map }: { homes: EarlyHome[]; fits: number[]; map: MapSpec | null }) {
    const [now, setNow] = useState(none);
    const [mine, setMine] = useState(fits.length > 0 && fits.length < homes.length);
    const set = (key: keyof Choice) => (event: { target: { value: string } }) => setNow({ ...now, [key]: event.target.value });
    const words = now.where.trim().toLowerCase();
    const kinds = [...new Set(homes.map((one) => one.kind).filter((one): one is string => one !== null))].sort();
    const shown = homes.filter((one) => (!mine || fits.includes(one.id)) && (words === '' || `${one.suburb} ${one.postcode} ${one.address}`.toLowerCase().includes(words)) && (now.most === '' || (one.cost !== null && one.cost <= Number(now.most))) && (now.beds === '' || (one.beds ?? 0) >= Number(now.beds)) && (now.kind === '' || one.kind === now.kind));
    if (now.order !== 'new') shown.sort((a, b) => (now.order === 'soon' ? (a.opens ?? '').localeCompare(b.opens ?? '') : (now.order === 'low' ? 1 : -1) * ((a.cost ?? Infinity) - (b.cost ?? Infinity))));
    const isOpen = JSON.stringify(now) !== JSON.stringify(none);
    return (
        <section aria-label="Homes in Early Access" className="mt-7">
            <div className="grid grid-cols-2 gap-3 rounded-card border border-line p-4 sm:grid-cols-3 lg:grid-cols-5 lg:items-end">
                <div className="max-sm:col-span-2"><TextField label="Suburb or postcode" value={now.where} onChange={set('where')} autoComplete="off" /></div>
                <SelectField label="Up to" value={now.most} onChange={set('most')} options={[{ value: '', label: 'Any price' }, ...prices.map((one) => ({ value: String(one), label: `$${formatNumber(one)}` }))]} />
                <SelectField label="Beds" value={now.beds} onChange={set('beds')} options={[{ value: '', label: 'Any' }, ...[1, 2, 3, 4, 5].map((one) => ({ value: String(one), label: `${one} or more` }))]} />
                <SelectField label="Type" value={now.kind} onChange={set('kind')} options={[{ value: '', label: 'All types' }, ...kinds.map((one) => ({ value: one, label: one }))]} />
                <SelectField label="Order" value={now.order} onChange={set('order')} options={[{ value: 'new', label: 'Newest first' }, { value: 'soon', label: 'Opens for everyone first' }, { value: 'low', label: 'Price, low to high' }, { value: 'high', label: 'Price, high to low' }]} />
            </div>
            <div className="mt-5 mb-3 flex flex-wrap items-center justify-between gap-3"><h2 aria-live="polite" className="text-2xl font-bold">{formatNumber(shown.length)} {shown.length === 1 ? 'home' : 'homes'} in Early Access</h2><div className="flex flex-wrap gap-4">{fits.length > 0 && fits.length < homes.length && <button type="button" onClick={() => setMine(!mine)} className="min-h-11 font-medium text-action-dark underline">{mine ? `Show all ${formatNumber(homes.length)}` : 'Only what fits me'}</button>}{isOpen && <button type="button" onClick={() => setNow(none)} className="min-h-11 font-medium text-action-dark underline">Clear all</button>}</div></div>
            <div className={map ? 'grid gap-5 lg:grid-cols-[1.35fr_1fr] lg:items-start' : ''}>
                {shown.length === 0 ? <div className="rounded-card border border-line p-6 text-center"><p className="text-xl font-semibold">No home fits all of this today</p><Button look="line" className="mt-4" onClick={() => { setNow(none); setMine(false); }}>Show all homes</Button></div>
                    : <ul className={`grid gap-5 *:min-w-0 sm:grid-cols-2 ${map ? '' : 'lg:grid-cols-3'}`}>{shown.map((home) => <li key={home.id} className="flex flex-col"><div className="flex-1"><HomeCard home={home} secret /></div>{home.opens && <p className="mt-2 flex items-start gap-2 px-1 text-ink-soft"><CalendarClock size={18} aria-hidden className="mt-1 shrink-0" /><span>{home.step === 'agents' && home.members && <span className="block">Agents only until {clockShortDay(home.members, zone)}</span>}Opens for everyone {clockShortDay(home.opens, zone)}</span></p>}</li>)}</ul>}
                {map && <EarlyMap map={map} homes={shown} />}
            </div>
        </section>
    );
}

/** One pin for each home. A home without a street on its card stands in the middle of its suburb. */
function EarlyMap({ map: spec, homes }: { map: MapSpec; homes: EarlyHome[] }) {
    const box = useRef<HTMLDivElement>(null);
    const [failed, setFailed] = useState(false);
    const pins = homes.filter((one) => one.place !== null).map((one) => ({ id: one.id, price: one.price, slug: one.slug, lat: one.place?.lat ?? 0, lng: one.place?.lng ?? 0 }));
    const key = JSON.stringify(pins);
    useEffect(() => {
        const all = JSON.parse(key) as typeof pins;
        let gone = false;
        let end: (() => void) | undefined;
        if (!box.current) return;
        const [lngs, lats] = [all.map((one) => one.lng), all.map((one) => one.lat)];
        openMap(box.current, spec, all.length === 0 ? { center: [144.36, -38.15], zoom: 10 } : { bounds: [Math.min(...lngs), Math.min(...lats), Math.max(...lngs), Math.max(...lats)], fitBoundsOptions: { padding: 60, maxZoom: 13 } }).then(({ view, Pin }) => {
            if (gone) { view.remove(); return; }
            end = () => view.remove();
            all.forEach((one) => { const link = document.createElement('a'); link.href = `/property/${one.slug}`; link.className = 'grid min-h-11 place-items-center rounded-pill border-2 border-white bg-strip px-3 text-sm font-semibold text-white shadow-lg'; link.textContent = one.price; new Pin({ element: link }).setLngLat([one.lng, one.lat]).addTo(view); });
            view.on('error', () => { if (!view.isStyleLoaded()) setFailed(true); });
        }).catch(() => setFailed(true));
        return () => { gone = true; end?.(); };
    }, [spec, key]);
    return <div role="region" aria-label="Map of the homes" className="relative h-[60dvh] overflow-hidden rounded-card border border-line bg-canvas max-lg:order-first max-lg:h-72 lg:sticky lg:top-4 lg:h-[calc(100dvh-3rem)]"><div ref={box} className="size-full" />{failed && <p role="status" className="absolute inset-x-3 bottom-3 rounded-control bg-warn-soft px-4 py-3 text-warn">The map did not load. The list has the same homes.</p>}</div>;
}

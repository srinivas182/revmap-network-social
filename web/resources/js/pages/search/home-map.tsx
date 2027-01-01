import { Link } from '@inertiajs/react';
import type { Map as MapView, Marker } from 'maplibre-gl';
import { fetchMap, openMap, type MapSpec } from '@/lib/map';
import { Check, LocateFixed, PencilLine, X } from '@/ui/icons';
import { useEffect, useRef, useState, type PointerEvent } from 'react';
import { Button } from '@/ui/button';
import { HomeCard } from './home-card';
import { toQuery, type Card, type Filters } from './types';

type Pin = { lng: number; lat: number; count: number; id: number; price: string };
type Club = { name: string; slug: string; aim: string | null; picture: string | null; supporters: number };
type Sign = { lat: number; lng: number; suburb: string; groups: Club[] };
type Point = { x: number; y: number };
const json = <Answer,>(address: string) => fetch(address, { headers: { Accept: 'application/json' } }).then((answer) => (answer.ok ? (answer.json() as Promise<Answer>) : null)).catch(() => null);
const australia: [number, number, number, number] = [113, -44, 154, -10];

/** The server joins close homes into one circle, so an older phone never draws more than about a hundred. */
export default function HomeMap({ map: spec, filters, onArea, picked = null, onSight, edges: known = null }: { /** Where the homes are, when the page knows it already. */ edges?: number[] | null; picked?: { id: number; at: [number, number] } | null; onSight?: (box: string) => void; map: MapSpec; filters: Filters; onArea: (area: string | undefined) => void }) {
    const box = useRef<HTMLDivElement>(null);
    const map = useRef<MapView | null>(null);
    const markers = useRef<Marker[]>([]);
    const [near, setNear] = useState<Card[]>([]);
    const [line, setLine] = useState<Point[] | null>(null);
    const [problem, setProblem] = useState<string | null>(null);
    const query = toQuery({ ...filters, sort: undefined, box: undefined });
    const sight = useRef(onSight);
    useEffect(() => { sight.current = onSight; });
    // Only a move that the person made changes the list. The map also moves by itself, to show everything or one home.
    const own = useRef(false);
    const first = useRef(filters.box);
    const start0 = useRef(known);
    const [ready, setReady] = useState<{ view: MapView; Pin: typeof Marker } | null>(null);

    useEffect(() => {
        let gone = false;
        let asked = 0;
        const start = async () => {
            void fetchMap();
            const kept = first.current?.split(',').map(Number);
            const edges = kept ?? start0.current ?? (await json<number[]>(`/search/edges?${query}`));
            if (gone || !box.current) return;
            const { view, Pin: Pinned } = await openMap(box.current, spec, { bounds: Array.isArray(edges) && edges.length === 4 ? (edges as [number, number, number, number]) : australia, fitBoundsOptions: kept ? { padding: 0 } : { padding: { top: 110, bottom: 50, left: 45, right: 60 }, maxZoom: 15 } });
            if (gone) { view.remove(); return; }
            map.current = view;
            setReady({ view, Pin: Pinned });
            let wait: ReturnType<typeof setTimeout> | undefined;
            view.on('moveend', (event) => {
                if (!own.current && !(event as { originalEvent?: unknown }).originalEvent) return;
                own.current = false;
                clearTimeout(wait);
                wait = setTimeout(() => { if (gone) return; const edge = view.getBounds(); sight.current?.([edge.getWest(), edge.getSouth(), edge.getEast(), edge.getNorth()].map((one) => one.toFixed(5)).join(',')); }, 350);
            });
            view.on('error', () => { if (!view.isStyleLoaded()) setProblem('The map background did not load. The homes are still in the right places.'); });
            const draw = async () => {
                const edge = view.getBounds();
                const mine = ++asked;
                const pins = await json<Pin[]>(`/search/pins?${query}&box=${[edge.getWest(), edge.getSouth(), edge.getEast(), edge.getNorth()].map((one) => one.toFixed(5)).join(',')}`);
                // Only the newest answer counts when the map moved on.
                if (gone || pins === null || mine !== asked) return;
                markers.current.forEach((one) => one.remove());
                markers.current = apart(view, pins).map((pin) => {
                    const button = document.createElement('button');
                    button.type = 'button';
                    button.className = pin.count === 1 ? 'min-h-11 rounded-pill border-2 border-white bg-strip px-3 text-sm font-semibold text-white shadow-lg' : 'grid size-12 place-items-center rounded-pill border-2 border-white bg-action font-bold text-white shadow-lg';
                    button.textContent = pin.count === 1 ? short(pin.price) : pin.count > 999 ? `${Math.round(pin.count / 1000)}K` : String(pin.count);
                    button.setAttribute('aria-label', pin.count === 1 ? `Home, ${pin.price}` : `${pin.count} homes. Move closer`);
                    button.addEventListener('click', async (event) => {
                        // The map closes the card on its own press, so this one stops here.
                        event.stopPropagation();
                        if (pin.count > 1 && view.getZoom() < 16.5) { own.current = true; view.easeTo({ center: [pin.lng, pin.lat], zoom: Math.min(17.5, view.getZoom() + 2) }); return; }
                        const step = 0.0008;
                        const found = await json<Card[]>(pin.count === 1 ? `/search/near?id=${pin.id}&box=0,0,1,1${filters.early ? '&early=1' : ''}` : `/search/near?${query}&box=${[pin.lng - step, pin.lat - step, pin.lng + step, pin.lat + step].join(',')}`);
                        if (!gone) setNear(found ?? []);
                    });
                    return new Pinned({ element: button }).setLngLat([pin.lng, pin.lat]).addTo(view);
                });
            };
            view.on('moveend', draw);
            view.on('click', () => setNear([]));
            void draw();
            const area = filters.area?.split('~').map((corner) => corner.split(',').map(Number)) ?? [];
            if (area.length > 2) view.once('load', () => {
                const ring = [...area, area[0] ?? []];
                view.addSource('area', { type: 'geojson', data: { type: 'Feature', properties: {}, geometry: { type: 'Polygon', coordinates: [ring] } } });
                view.addLayer({ id: 'area-fill', type: 'fill', source: 'area', paint: { 'fill-color': '#0b6cf0', 'fill-opacity': 0.12 } });
                view.addLayer({ id: 'area-line', type: 'line', source: 'area', paint: { 'line-color': '#0b6cf0', 'line-width': 3 } });
            });
        };
        void start().catch(() => setProblem('This phone or browser cannot show the map. The list has the same homes.'));
        return () => { gone = true; markers.current = []; map.current?.remove(); map.current = null; setReady(null); setNear([]); };
    }, [spec, query, filters.area, filters.early]);

    // The home of the card that was pressed gets a red pin of its own.
    useEffect(() => {
        if (!ready || !picked) return;
        // A press on the red pin opens the home over the map, like every other pin.
        const sign = document.createElement('button');
        sign.type = 'button';
        sign.className = 'z-10';
        sign.setAttribute('aria-label', 'The home you chose. Open it');
        sign.addEventListener('click', async (event) => { event.stopPropagation(); setNear((await json<Card[]>(`/search/near?id=${picked.id}&box=0,0,1,1${filters.early ? '&early=1' : ''}`)) ?? []); });
        const picture = draw('svg', { width: '38', height: '48', viewBox: '0 0 38 48', 'aria-hidden': 'true' });
        picture.append(draw('path', { d: 'M19 1C9 1 1 9 1 19c0 13 18 28 18 28s18-15 18-28C37 9 29 1 19 1z', fill: '#dc3545', stroke: '#fff', 'stroke-width': '2' }), draw('circle', { cx: '19', cy: '18.5', r: '6.5', fill: '#fff' }));
        sign.append(picture);
        const pin = new ready.Pin({ element: sign, anchor: 'bottom' }).setLngLat(picked.at).addTo(ready.view);
        ready.view.easeTo({ center: picked.at, zoom: Math.max(ready.view.getZoom(), 14) });
        return () => { pin.remove(); };
    }, [ready, picked, filters.early]);

    // Community groups have a green sign of their own, over the middle of their suburb.
    const [clubs, setClubs] = useState<Sign | null>(null);
    useEffect(() => {
        if (!ready) return;
        let gone = false;
        let signs: Marker[] = [];
        void json<Sign[]>('/groups/places').then((all) => {
            if (gone) return;
            signs = (all ?? []).map((one) => {
                const sign = document.createElement('button');
                sign.type = 'button';
                sign.className = 'z-[5] grid h-14 w-11 justify-items-center';
                sign.setAttribute('aria-label', `Community, ${one.suburb}: ${one.groups.length === 1 ? one.groups[0]?.name : `${one.groups.length} groups`}`);
                const picture = draw('svg', { width: '44', height: '56', viewBox: '0 0 44 56', 'aria-hidden': 'true' });
                picture.append(draw('path', { d: 'M22 2C11 2 3 10 3 21c0 14 19 33 19 33s19-19 19-33C41 10 33 2 22 2z', fill: '#1a7f56', stroke: '#fff', 'stroke-width': '2.5' }), ...[['22', '15', '4'], ['13.5', '18', '3'], ['30.5', '18', '3']].map(([cx, cy, r]) => draw('circle', { cx: cx ?? '', cy: cy ?? '', r: r ?? '', fill: '#fff' })), draw('path', { d: 'M15.5 29v-2.5a6.5 6.5 0 0 1 13 0V29zM8.5 28v-1.5a5 5 0 0 1 6.3-4.8 9 9 0 0 0-1.8 5V28zM35.5 28v-1.5a5 5 0 0 0-6.3-4.8 9 9 0 0 1 1.8 5V28z', fill: '#fff' }));
                sign.append(picture);
                sign.addEventListener('click', (event) => { event.stopPropagation(); setNear([]); setClubs(one); });
                // A little higher, so the sign never covers the number of homes at the same place.
                return new ready.Pin({ element: sign, anchor: 'bottom', offset: [0, -20] }).setLngLat([one.lng, one.lat]).addTo(ready.view);
            });
            // From far away the signs of a whole state would lie over the homes.
            const show = () => signs.forEach((one) => { one.getElement().style.visibility = ready.view.getZoom() < 7.5 ? 'hidden' : 'visible'; });
            show();
            ready.view.on('zoomend', show);
        });
        const close = () => setClubs(null);
        ready.view.on('click', close);
        return () => { gone = true; signs.forEach((one) => one.remove()); setClubs(null); };
    }, [ready]);

    const point = (event: PointerEvent<HTMLElement>): Point => { const edge = event.currentTarget.getBoundingClientRect(); return { x: event.clientX - edge.left, y: event.clientY - edge.top }; };
    const finish = () => {
        const view = map.current;
        const all = line ?? [];
        setLine(null);
        if (!view || all.length < 8) return;
        const every = Math.ceil(all.length / 60);
        onArea(all.filter((_, index) => index % every === 0).map(({ x, y }) => view.unproject([x, y])).map(({ lng, lat }) => `${lng.toFixed(5)},${lat.toFixed(5)}`).join('~'));
    };
    const locate = () => navigator.geolocation.getCurrentPosition(({ coords }) => { own.current = true; map.current?.flyTo({ center: [coords.longitude, coords.latitude], zoom: 13 }); }, () => setProblem('We could not see where you are. Allow location in your browser, or type a suburb.'), { maximumAge: 60_000, timeout: 10_000 });

    return (
        <section aria-label="Map of homes" className="relative h-full overflow-hidden rounded-card border border-line bg-canvas">
            <div ref={box} className="size-full" />
            {line && (
                <div className="absolute inset-0 z-10 cursor-crosshair touch-none bg-black/10" onPointerDown={(event) => { event.currentTarget.setPointerCapture(event.pointerId); setLine([point(event)]); }} onPointerMove={(event) => { if (event.buttons > 0 && line.length > 0) setLine([...line, point(event)]); }} onPointerUp={finish}>
                    <svg aria-hidden className="size-full"><polygon points={line.map(({ x, y }) => `${x},${y}`).join(' ')} fill="#0b6cf0" fillOpacity="0.15" stroke="#0b6cf0" strokeWidth="4" strokeLinejoin="round" /></svg>
                </div>
            )}
            <div className="absolute top-3 left-3 z-20 flex flex-wrap gap-2 pr-16">
                {line ? <Button look="line" onClick={() => setLine(null)}><X size={18} aria-hidden />Stop drawing</Button>
                    : <><Button look="line" onClick={() => setLine([])}><PencilLine size={18} aria-hidden />{filters.area ? 'Draw again' : 'Draw an area'}</Button>{filters.area && <Button look="line" onClick={() => onArea(undefined)}><X size={18} aria-hidden />Clear area</Button>}<Button look="line" onClick={locate}><LocateFixed size={18} aria-hidden />Near me</Button></>}
            </div>
            {line && line.length === 0 && <p role="status" className="pointer-events-none absolute inset-x-4 bottom-6 z-20 mx-auto max-w-sm rounded-pill bg-strip px-4 py-2.5 text-center font-medium text-white">Draw around the streets you like with one finger</p>}
            {problem && <p role="status" className="absolute inset-x-3 bottom-3 z-20 rounded-control bg-warn-soft px-4 py-3 text-warn">{problem}</p>}
            {clubs && near.length === 0 && (
                <div role="region" aria-label={`Community in ${clubs.suburb}`} className="absolute inset-x-0 bottom-0 z-20 max-h-[80%] overflow-y-auto p-3 pb-24 sm:left-auto sm:w-96">
                    <div className="mb-2 flex justify-end"><Button look="line" onClick={() => setClubs(null)}><X size={18} aria-hidden />Close</Button></div>
                    <ul className="grid gap-3">{clubs.groups.map((one) => <li key={one.slug}><Link href={`/groups/${one.slug}`} className="flex gap-3 overflow-hidden rounded-card border border-line bg-surface p-3 shadow-lg hover:border-[#1a7f56]">{one.picture && <img src={one.picture} alt="" className="size-20 shrink-0 rounded-control object-cover" />}<span className="min-w-0"><span className="block text-sm font-semibold text-[#1a7f56]">Community, {clubs.suburb}</span><strong className="block text-lg leading-snug">{one.name}</strong>{one.aim && <span className="block text-ink-soft">{one.aim}</span>}<span className="block text-sm">{one.supporters} {one.supporters === 1 ? 'person helps' : 'people help'}</span></span></Link></li>)}</ul>
                </div>
            )}
            {near.length > 0 && (
                <div className="absolute inset-x-0 bottom-0 z-20 max-h-[80%] overflow-y-auto p-3 pb-24 sm:left-auto sm:w-96">
                    <div className="mb-2 flex justify-end"><Button look="line" onClick={() => setNear([])}><Check size={18} aria-hidden />Close</Button></div>
                    <div className="grid gap-3">{near.map((one) => <HomeCard secret={!!filters.early} key={one.id} home={one} />)}</div>
                </div>
            )}
        </section>
    );
}

/** A part of a small drawing. Never from text, so nothing in it can run. */
const draw = (name: string, all: Record<string, string>) => { const part = document.createElementNS('http://www.w3.org/2000/svg', name); Object.entries(all).forEach(([key, value]) => part.setAttribute(key, value)); return part; };

/** Joins markers that would touch on this screen, so a finger always hits the right one. */
function apart(view: MapView, pins: Pin[]): Pin[] {
    const kept: (Pin & Point)[] = [];
    for (const pin of [...pins].sort((a, b) => b.count - a.count)) {
        const { x, y } = view.project([pin.lng, pin.lat]);
        const near = kept.find((one) => Math.abs(one.x - x) < 66 && Math.abs(one.y - y) < 50);
        if (near) near.count += pin.count; else kept.push({ ...pin, x, y });
    }
    return kept;
}

/** A marker has room for "$865K", not for "$840,000 to $890,000". */
/** A rent says how often, so nobody reads $460 as the price of a home. */
function short(price: string): string {
    const often = / per week/i.test(price) ? ' pw' : / per month/i.test(price) ? ' pm' : / per year/i.test(price) ? ' pa' : '';
    const words = plainShort(price);
    return words === 'Home' ? words : words + often;
}

function plainShort(price: string): string {
    const sum = Number(/\$([\d,]+)/.exec(price)?.[1]?.replace(/,/g, '') ?? NaN);
    // A price of nothing is a price that nobody wrote.
    return Number.isNaN(sum) || sum === 0 ? 'Home' : sum >= 1_000_000 ? `$${+(sum / 1_000_000).toFixed(2)}M` : sum >= 10_000 ? `$${Math.round(sum / 1000)}K` : `$${sum.toLocaleString('en-AU')}`;
}

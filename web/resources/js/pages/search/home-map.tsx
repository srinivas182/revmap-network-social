import type { Map as MapView, Marker } from 'maplibre-gl';
import { Check, LocateFixed, PencilLine, X } from 'lucide-react';
import { useEffect, useRef, useState, type PointerEvent } from 'react';
import { Button } from '@/ui/button';
import { HomeCard } from './home-card';
import { toQuery, type Card, type Filters } from './types';

type Pin = { lng: number; lat: number; count: number; id: number; price: string };
type Point = { x: number; y: number };
const json = <Answer,>(address: string) => fetch(address, { headers: { Accept: 'application/json' } }).then((answer) => (answer.ok ? (answer.json() as Promise<Answer>) : null)).catch(() => null);
const australia: [number, number, number, number] = [113, -44, 154, -10];

/** The server joins close homes into one circle, so an older phone never draws more than about a hundred. */
export default function HomeMap({ style, filters, onArea }: { style: string; filters: Filters; onArea: (area: string | undefined) => void }) {
    const box = useRef<HTMLDivElement>(null);
    const map = useRef<MapView | null>(null);
    const markers = useRef<Marker[]>([]);
    const [near, setNear] = useState<Card[]>([]);
    const [line, setLine] = useState<Point[] | null>(null);
    const [problem, setProblem] = useState<string | null>(null);
    const query = toQuery({ ...filters, sort: undefined });

    useEffect(() => {
        let gone = false;
        let asked = 0;
        const start = async () => {
            const [{ Map: MapLibre, Marker: Pinned, NavigationControl, setWorkerUrl }, edges, worker] = await Promise.all([import('maplibre-gl'), json<[number, number, number, number]>(`/search/edges?${query}`), import('maplibre-gl/dist/maplibre-gl-worker.mjs?worker&url'), import('maplibre-gl/dist/maplibre-gl.css')]);
            if (gone || !box.current) return;
            setWorkerUrl(worker.default);
            const view = new MapLibre({ container: box.current, style, bounds: edges ?? australia, fitBoundsOptions: { padding: { top: 110, bottom: 50, left: 45, right: 60 }, maxZoom: 15 }, dragRotate: false, attributionControl: { compact: true }, fadeDuration: 0 });
            map.current = view;
            view.addControl(new NavigationControl({ showCompass: false }), 'top-right');
            view.touchZoomRotate.disableRotation();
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
                    button.textContent = pin.count === 1 ? short(pin.price) : pin.count > 999 ? `${Math.round(pin.count / 1000)}k` : String(pin.count);
                    button.setAttribute('aria-label', pin.count === 1 ? `Home, ${pin.price}` : `${pin.count} homes. Move closer`);
                    button.addEventListener('click', async () => {
                        if (pin.count > 1 && view.getZoom() < 16.5) { view.easeTo({ center: [pin.lng, pin.lat], zoom: Math.min(17.5, view.getZoom() + 2) }); return; }
                        const step = 0.0008;
                        const found = await json<Card[]>(pin.count === 1 ? `/search/near?id=${pin.id}&box=0,0,1,1` : `/search/near?${query}&box=${[pin.lng - step, pin.lat - step, pin.lng + step, pin.lat + step].join(',')}`);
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
        return () => { gone = true; markers.current = []; map.current?.remove(); map.current = null; setNear([]); };
    }, [style, query, filters.area]);

    const point = (event: PointerEvent<HTMLElement>): Point => { const edge = event.currentTarget.getBoundingClientRect(); return { x: event.clientX - edge.left, y: event.clientY - edge.top }; };
    const finish = () => {
        const view = map.current;
        const all = line ?? [];
        setLine(null);
        if (!view || all.length < 8) return;
        const every = Math.ceil(all.length / 60);
        onArea(all.filter((_, index) => index % every === 0).map(({ x, y }) => view.unproject([x, y])).map(({ lng, lat }) => `${lng.toFixed(5)},${lat.toFixed(5)}`).join('~'));
    };
    const locate = () => navigator.geolocation.getCurrentPosition(({ coords }) => map.current?.flyTo({ center: [coords.longitude, coords.latitude], zoom: 13 }), () => setProblem('We could not see where you are. Allow location in your browser, or type a suburb.'), { maximumAge: 60_000, timeout: 10_000 });

    return (
        <section aria-label="Map of homes" className="relative h-[70dvh] overflow-hidden rounded-2xl border border-line bg-canvas">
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
            {near.length > 0 && (
                <div className="absolute inset-x-0 bottom-0 z-20 max-h-[75%] overflow-y-auto p-3 sm:left-auto sm:w-96">
                    <div className="mb-2 flex justify-end"><Button look="line" onClick={() => setNear([])}><Check size={18} aria-hidden />Close</Button></div>
                    <div className="grid gap-3">{near.map((one) => <HomeCard key={one.id} home={one} />)}</div>
                </div>
            )}
        </section>
    );
}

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

/** A marker has room for "$865k", not for "$840,000 to $890,000". */
function short(price: string): string {
    const sum = Number(/\$([\d,]+)/.exec(price)?.[1]?.replace(/,/g, '') ?? NaN);
    return Number.isNaN(sum) ? 'Home' : sum >= 1_000_000 ? `$${+(sum / 1_000_000).toFixed(2)}m` : sum >= 10_000 ? `$${Math.round(sum / 1000)}k` : `$${sum}`;
}

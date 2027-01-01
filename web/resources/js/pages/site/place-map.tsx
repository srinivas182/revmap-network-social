import { useEffect, useRef, useState } from 'react';
import { MapPinned, RotateCw } from 'lucide-react';
import { openMap, type MapSpec } from '@/lib/map';

/** How often we try by ourselves before we say that the map does not open. */
const TRIES = 2;

/** A circle on the ground, so it keeps its size in metres when somebody zooms. */
function ring(lng: number, lat: number, metres: number) {
    const [up, side] = [metres / 110_574, metres / (111_320 * Math.cos((lat * Math.PI) / 180))];
    const line = Array.from({ length: 65 }, (_, at) => [lng + side * Math.cos((at * Math.PI) / 32), lat + up * Math.sin((at * Math.PI) / 32)]);
    return { type: 'Feature' as const, properties: {}, geometry: { type: 'Polygon' as const, coordinates: [line] } };
}

/** One home on a map. It loads only when someone comes near it on the page. */
export default function PlaceMap({ map, place, name, tall = 'h-80' }: { map: MapSpec; place: { lat: number; lng: number; exact?: boolean; /** Metres. The home stands somewhere in this circle, and nobody sees where. */ around?: number }; name: string; tall?: string }) {
    const box = useRef<HTMLDivElement>(null);
    const [failed, setFailed] = useState(false);
    const [round, setRound] = useState(0);
    const { lat, lng, exact = true, around } = place;
    // Inertia sends a new object with each answer. The map is opened again only when its content is another one.
    const spec = JSON.stringify(map);
    useEffect(() => {
        const target = box.current;
        if (!target) return;
        let gone = false;
        let end: (() => void) | undefined;
        let wait: number | undefined;
        let tries = 0;
        const again = () => {
            if (gone) return;
            end?.();
            end = undefined;
            target.replaceChildren();
            if (++tries < TRIES) wait = window.setTimeout(start, 1500);
            else setFailed(true);
        };
        const start = () => {
            openMap(target, JSON.parse(spec) as MapSpec, { center: [lng, lat], zoom: exact ? 15 : around ? 13.3 : 12.5, cooperativeGestures: true }).then(({ view, Pin }) => {
                if (gone) { view.remove(); return; }
                end = () => view.remove();
                let drawn = false;
                view.once('style.load', () => { drawn = true; });
                // One missing picture of a street is no reason to close the map.
                view.on('error', () => { if (!drawn) again(); });
                if (exact) new Pin({ color: '#eb0000' }).setLngLat([lng, lat]).addTo(view);
                if (around) {
                    const sign = document.createElement('span');
                    sign.className = 'grid size-11 place-items-center rounded-pill bg-stay text-white shadow-lg ring-3 ring-white';
                    const [house, path] = [document.createElementNS('http://www.w3.org/2000/svg', 'svg'), document.createElementNS('http://www.w3.org/2000/svg', 'path')];
                    Object.entries({ width: '22', height: '22', viewBox: '0 0 24 24', fill: 'none', stroke: 'currentColor', 'stroke-width': '2', 'stroke-linejoin': 'round', 'aria-hidden': 'true' }).forEach(([key, value]) => house.setAttribute(key, value));
                    path.setAttribute('d', 'M4 11 12 4l8 7v9h-5.500v-5.500h-5V20H4z');
                    house.append(path);
                    sign.append(house);
                    new Pin({ element: sign }).setLngLat([lng, lat]).addTo(view);
                    view.on('load', () => {
                        view.addSource('around', { type: 'geojson', data: ring(lng, lat, around) });
                        view.addLayer({ id: 'around', type: 'fill', source: 'around', paint: { 'fill-color': '#7c3aed', 'fill-opacity': 0.16 } });
                        view.addLayer({ id: 'around-line', type: 'line', source: 'around', paint: { 'line-color': '#7c3aed', 'line-width': 2 } });
                    });
                }
            }).catch(again);
        };
        const watch = new IntersectionObserver(([entry]) => {
            if (!entry?.isIntersecting) return;
            watch.disconnect();
            start();
        }, { rootMargin: '300px' });
        watch.observe(target);
        return () => { gone = true; window.clearTimeout(wait); watch.disconnect(); end?.(); };
    }, [spec, lat, lng, exact, around, round]);
    const outside = `https://www.openstreetmap.org/${exact ? `?mlat=${lat}&mlon=${lng}` : ''}#map=${exact ? 17 : 13}/${lat}/${lng}`;
    return (
        <div role="region" aria-label={`Map of ${name}`} className={`relative ${tall} overflow-hidden rounded-card border border-line bg-canvas`}>
            <div ref={box} className="size-full" />
            {failed && (
                <div role="status" className="absolute inset-0 grid content-center justify-items-center gap-3 p-5 text-center">
                    <span className={`grid size-14 place-items-center rounded-pill text-white ${around ? 'bg-stay' : 'bg-action'}`}><MapPinned size={26} aria-hidden /></span>
                    <strong className="text-lg">{name}</strong>
                    <p className="max-w-96 text-ink-soft">This browser did not open the map. Try again, or look at it in a new window.</p>
                    <div className="flex flex-wrap justify-center gap-2">
                        <button type="button" onClick={() => { setFailed(false); setRound(round + 1); }} className="flex min-h-11 items-center gap-2 rounded-control border border-line-strong bg-white px-4 font-semibold hover:bg-canvas"><RotateCw size={18} aria-hidden />Try again</button>
                        <a href={outside} target="_blank" rel="noopener noreferrer" className="flex min-h-11 items-center rounded-control border border-line-strong bg-white px-4 font-semibold hover:bg-canvas">Open the map</a>
                    </div>
                </div>
            )}
        </div>
    );
}

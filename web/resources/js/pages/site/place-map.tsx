import { useEffect, useRef, useState } from 'react';
import { openMap, type MapSpec } from '@/lib/map';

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
    const { lat, lng, exact = true, around } = place;
    useEffect(() => {
        const target = box.current;
        if (!target) return;
        let gone = false;
        let end: (() => void) | undefined;
        const watch = new IntersectionObserver(([entry]) => {
            if (!entry?.isIntersecting) return;
            watch.disconnect();
            openMap(target, map, { center: [lng, lat], zoom: exact ? 15 : around ? 13.3 : 12.5, cooperativeGestures: true }).then(({ view, Pin }) => {
                if (gone) { view.remove(); return; }
                end = () => view.remove();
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
                view.on('error', () => { if (!view.isStyleLoaded()) setFailed(true); });
            }).catch(() => setFailed(true));
        }, { rootMargin: '300px' });
        watch.observe(target);
        return () => { gone = true; watch.disconnect(); end?.(); };
    }, [map, lat, lng, exact, around]);
    return <div role="region" aria-label={`Map of ${name}`} className={`relative ${tall} overflow-hidden rounded-card border border-line bg-canvas`}><div ref={box} className="size-full" />{failed && <p role="status" className="absolute inset-x-3 bottom-3 rounded-control bg-warn-soft px-4 py-3 text-warn">The map did not load. Directions still works.</p>}</div>;
}

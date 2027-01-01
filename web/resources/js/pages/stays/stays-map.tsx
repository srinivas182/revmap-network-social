import type { Map as MapView, Marker } from 'maplibre-gl';
import { useEffect, useRef, useState } from 'react';
import { openMap, type MapSpec } from '@/lib/map';

export type Point = { id: number; number: number; name: string; near: [number, number] };

/** A small house with the number of the home in it. */
function house(pin: HTMLButtonElement, number: number) {
    const sign = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
    const shape = document.createElementNS('http://www.w3.org/2000/svg', 'path');
    Object.entries({ width: '42', height: '48', viewBox: '0 0 46 52', 'aria-hidden': 'true' }).forEach(([key, value]) => sign.setAttribute(key, value));
    Object.entries({ d: 'M23 2 43 18v20H30l-7 11-7-11H3V18z', fill: 'currentColor', stroke: '#fff', 'stroke-width': '3', 'stroke-linejoin': 'round' }).forEach(([key, value]) => shape.setAttribute(key, value));
    const words = document.createElement('b');
    words.className = 'absolute inset-x-0 top-[13px] text-center text-[15px] text-white';
    words.textContent = String(number);
    sign.append(shape);
    pin.append(sign, words);
}

/** The stays of this page as small houses. The place is rough, as everywhere before a booking. */
export default function StaysMap({ map, points, chosen, onChoose, tall }: { map: MapSpec; points: Point[]; chosen: number | null; onChoose: (id: number) => void; tall: string }) {
    const box = useRef<HTMLDivElement>(null);
    const pins = useRef(new Map<number, HTMLButtonElement>());
    const choose = useRef(onChoose);
    const [failed, setFailed] = useState(false);
    useEffect(() => { choose.current = onChoose; });
    const spec = JSON.stringify(map);
    const key = points.map((one) => one.id).join();
    useEffect(() => {
        const target = box.current;
        if (!target || points.length === 0) return;
        let gone = false;
        let end: (() => void) | undefined;
        const [lngs, lats] = [points.map((one) => one.near[0]), points.map((one) => one.near[1])];
        openMap(target, JSON.parse(spec) as MapSpec, { bounds: [Math.min(...lngs), Math.min(...lats), Math.max(...lngs), Math.max(...lats)], fitBoundsOptions: { padding: 55, maxZoom: 12.5 }, cooperativeGestures: true }).then(({ view, Pin }: { view: MapView; Pin: typeof Marker }) => {
            if (gone) { view.remove(); return; }
            end = () => view.remove();
            const all = pins.current;
            for (const one of points) {
                const pin = document.createElement('button');
                pin.type = 'button';
                pin.className = 'text-ink aria-pressed:z-10 aria-pressed:text-stay';
                pin.setAttribute('aria-label', `${one.number}. ${one.name}`);
                house(pin, one.number);
                pin.addEventListener('click', () => choose.current(one.id));
                new Pin({ element: pin, anchor: 'bottom' }).setLngLat(one.near).addTo(view);
                all.set(one.id, pin);
            }
            let drawn = false;
            view.once('style.load', () => { drawn = true; });
            view.on('error', () => { if (!drawn) setFailed(true); });
        }).catch(() => setFailed(true));
        const all = pins.current;
        return () => { gone = true; all.clear(); end?.(); };
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [spec, key]);
    useEffect(() => { pins.current.forEach((pin, id) => pin.setAttribute('aria-pressed', String(id === chosen))); }, [chosen, key]);
    return <div role="region" aria-label="Map of these stays" className={`relative ${tall} overflow-hidden rounded-3xl border border-line bg-canvas`}><div ref={box} className="size-full" />{failed && <p role="status" className="absolute inset-x-3 bottom-3 rounded-control bg-warn-soft px-4 py-3 text-warn">The map did not load. The list is complete.</p>}</div>;
}

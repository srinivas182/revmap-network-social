import { useEffect, useRef, useState } from 'react';
import { openMap, type MapSpec } from '@/lib/map';

/** One home on a map. It loads only when someone comes near it on the page. */
export default function PlaceMap({ map, place, name, tall = 'h-80' }: { map: MapSpec; place: { lat: number; lng: number; exact?: boolean }; name: string; tall?: string }) {
    const box = useRef<HTMLDivElement>(null);
    const [failed, setFailed] = useState(false);
    const { lat, lng, exact = true } = place;
    useEffect(() => {
        const target = box.current;
        if (!target) return;
        let gone = false;
        let end: (() => void) | undefined;
        const watch = new IntersectionObserver(([entry]) => {
            if (!entry?.isIntersecting) return;
            watch.disconnect();
            openMap(target, map, { center: [lng, lat], zoom: exact ? 15 : 12.5, cooperativeGestures: true }).then(({ view, Pin }) => {
                if (gone) { view.remove(); return; }
                end = () => view.remove();
                if (exact) new Pin({ color: '#eb0000' }).setLngLat([lng, lat]).addTo(view);
                view.on('error', () => { if (!view.isStyleLoaded()) setFailed(true); });
            }).catch(() => setFailed(true));
        }, { rootMargin: '300px' });
        watch.observe(target);
        return () => { gone = true; watch.disconnect(); end?.(); };
    }, [map, lat, lng, exact]);
    return <div role="region" aria-label={`Map of ${name}`} className={`relative ${tall} overflow-hidden rounded-card border border-line bg-canvas`}><div ref={box} className="size-full" />{failed && <p role="status" className="absolute inset-x-3 bottom-3 rounded-control bg-warn-soft px-4 py-3 text-warn">The map did not load. Directions still works.</p>}</div>;
}

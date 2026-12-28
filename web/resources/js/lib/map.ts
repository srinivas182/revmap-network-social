import type { LngLatBoundsLike, Map as MapView, MapOptions, Marker, StyleSpecification } from 'maplibre-gl';

/** The map that Admin switched on. "google" holds the pass that Google's credit line needs. */
export type MapSpec = { style: string | StyleSpecification; google: string | null };
export type OpenMap = { view: MapView; Pin: typeof Marker };

/** The map code is big, so a page asks for it as early as it can. */
export const fetchMap = () => Promise.all([import('maplibre-gl'), import('maplibre-gl/dist/maplibre-gl-worker.mjs?worker&url'), import('maplibre-gl/dist/maplibre-gl.css')]);

/** Every map on the site starts here, so a new map service is one change. */
export async function openMap(box: HTMLElement, spec: MapSpec, options: Partial<MapOptions> & { bounds?: LngLatBoundsLike } = {}): Promise<OpenMap> {
    const [{ Map: MapLibre, Marker: Pin, NavigationControl, AttributionControl, setWorkerUrl }, worker] = await fetchMap();
    setWorkerUrl(worker.default);
    const view = new MapLibre({ container: box, style: spec.style, dragRotate: false, attributionControl: false, fadeDuration: 0, ...options });
    view.addControl(new NavigationControl({ showCompass: false }), 'top-right');
    view.touchZoomRotate.disableRotation();
    if (spec.google) credit(view, box, spec.google);
    else view.addControl(new AttributionControl({ compact: true }));
    return { view, Pin };
}

/** Google asks for its name and the data owners of what is on the screen. */
function credit(view: MapView, box: HTMLElement, pass: string) {
    const line = document.createElement('p');
    line.className = 'pointer-events-none absolute inset-x-0 bottom-0 z-10 flex justify-between gap-3 bg-white/85 px-2 py-0.5 text-xs text-black';
    const [name, owners] = [document.createElement('strong'), document.createElement('span')];
    name.textContent = 'Google Maps';
    line.append(name, owners);
    box.append(line);
    const ask = async () => {
        const edge = view.getBounds();
        const place = new URLSearchParams({ zoom: String(Math.round(view.getZoom())), north: String(edge.getNorth()), south: String(edge.getSouth()), east: String(edge.getEast()), west: String(edge.getWest()) });
        const answer = await fetch(`https://tile.googleapis.com/tile/v1/viewport?${pass}&${place}`).then((one) => (one.ok ? (one.json() as Promise<{ copyright?: string }>) : null)).catch(() => null);
        if (answer?.copyright) owners.textContent = answer.copyright;
    };
    view.on('moveend', ask);
    void ask();
}

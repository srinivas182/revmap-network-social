import { usePage } from '@inertiajs/react';
import { useCallback, useEffect, useRef } from 'react';

/** One thing that happened on another page about this home. */
export function tellPulse(home: number, body: { kind: string; way?: string }) {
    const token = document.cookie.split('; ').find((one) => one.startsWith('XSRF-TOKEN='))?.slice(11) ?? '';
    void fetch(`/pulse/${home}`, { method: 'POST', keepalive: true, credentials: 'same-origin', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-XSRF-TOKEN': decodeURIComponent(token) }, body: JSON.stringify(body) }).catch(() => undefined);
}

/** Tells the people who sell a home what happens on its page. Nobody waits for it, and a problem with it changes nothing. */
export function usePulse(home: number) {
    const isOn = (usePage().props as unknown as { pulse?: boolean }).pulse === true;
    const seen = useRef(new Set<string>());
    // With once, the same thing counts one time until the page is opened again.
    const pulse = useCallback((kind: string, way?: string, once = way === undefined) => {
        const mark = `${kind}.${way ?? ''}`;
        if (!isOn || (once && seen.current.has(mark))) return;
        seen.current.add(mark);
        tellPulse(home, way ? { kind, way } : { kind });
    }, [home, isOn]);
    useEffect(() => {
        pulse('view');
        // A part counts when it stood on the screen for two seconds, so scrolling past it is not looking at it.
        const parts: Record<string, string> = { plan: 'plan', map: 'map', inspection: 'times', documents: 'papers', cost: 'cost' };
        const timers = new Map<string, number>();
        const watch = new IntersectionObserver((all) => all.forEach((one) => { const kind = parts[one.target.id]; if (!kind) return; if (one.isIntersecting) timers.set(kind, window.setTimeout(() => pulse(kind), 2000)); else window.clearTimeout(timers.get(kind)); }), { rootMargin: '-25% 0px -25% 0px' });
        Object.keys(parts).forEach((id) => { const part = document.getElementById(id); if (part) watch.observe(part); });
        return () => { watch.disconnect(); timers.forEach((one) => window.clearTimeout(one)); };
    }, [pulse]);
    return pulse;
}

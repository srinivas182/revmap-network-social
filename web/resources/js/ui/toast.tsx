import { router } from '@inertiajs/react';
import { useEffect, useState } from 'react';

/** The short message at the bottom, after something was done or could not be done. */
export function Toast({ message, visit }: { message: string | null; visit: string }) {
    const [text, setText] = useState<string | null>(null);
    // A page that opened from a link outside may say something too. Coming back to it later does not say it again.
    useEffect(() => {
        const isFresh = (performance.getEntriesByType('navigation')[0] as PerformanceNavigationTiming | undefined)?.type === 'navigate';
        const timer = message && isFresh ? setTimeout(() => setText(message), 100) : undefined;
        return () => clearTimeout(timer);
        // eslint-disable-next-line react-hooks/exhaustive-deps -- only for the first page
    }, []);
    useEffect(() => router.on('success', (event) => setText((event.detail.page.props as unknown as { flash: { message: string | null } }).flash.message)), []);
    useEffect(() => {
        if (!text) return;
        const timer = setTimeout(() => setText(null), 6000);
        return () => clearTimeout(timer);
    }, [text]);
    const shown = text ?? (visit ? null : message);
    return <div role="status" aria-live="polite" className="pointer-events-none fixed inset-x-4 bottom-22 z-30 flex justify-center lg:bottom-6">{shown && <p className="rounded-control bg-ink px-5 py-3.5 font-medium text-white shadow-xl">{shown}</p>}</div>;
}

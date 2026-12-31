import { Link, router } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import { CircleAlert, CircleCheck, X } from '@/ui/icons';

type Tone = 'good' | 'bad';
type Said = { text: string; tone: Tone; link?: { text: string; href: string } };

/** Shows a short message from any part of a page, such as a card that saved a home without leaving the page. */
export const say = (text: string, tone: Tone = 'good', link?: Said['link']) => window.dispatchEvent(new CustomEvent<Said>('say', { detail: { text, tone, link } }));

/** The short message after something was done or could not be done. It stands on top of the page, where people look. */
export function Toast({ message, tone = null, visit }: { message: string | null; tone?: Tone | null; visit: string }) {
    const [said, setSaid] = useState<Said | null>(null);
    const show = (text: string | null, how?: Tone | null) => setSaid(text ? { text, tone: how ?? 'good' } : null);
    // A page that opened from a link outside may say something too. Coming back to it later does not say it again.
    useEffect(() => {
        const isFresh = (performance.getEntriesByType('navigation')[0] as PerformanceNavigationTiming | undefined)?.type === 'navigate';
        const timer = message && isFresh ? setTimeout(() => show(message, tone), 100) : undefined;
        return () => clearTimeout(timer);
        // eslint-disable-next-line react-hooks/exhaustive-deps -- only for the first page
    }, []);
    useEffect(() => router.on('success', (event) => { const { flash } = event.detail.page.props as unknown as { flash: { message: string | null; tone: Tone | null } }; show(flash.message, flash.tone); }), []);
    useEffect(() => { const hear = (event: Event) => setSaid((event as CustomEvent<Said>).detail); window.addEventListener('say', hear); return () => window.removeEventListener('say', hear); }, []);
    useEffect(() => {
        if (!said) return;
        const timer = setTimeout(() => setSaid(null), 6000);
        return () => clearTimeout(timer);
    }, [said]);
    const shown: Said | null = said ?? (visit || !message ? null : { text: message, tone: tone ?? 'good' });
    const place = useRef<HTMLDivElement>(null);
    const text = shown?.text;
    // An open window lies above the whole page. The message then goes above the window.
    useEffect(() => {
        const box = place.current;
        if (!box?.showPopover || text === undefined || !document.querySelector('dialog[open]')) return;
        box.popover = 'manual';
        box.showPopover();
        return () => { box.hidePopover(); box.popover = null; };
    }, [text]);
    const Icon = shown?.tone === 'bad' ? CircleAlert : CircleCheck;
    return (
        <div ref={place} role="status" aria-live="polite" className="pointer-events-none fixed inset-x-4 top-4 bottom-auto z-60 m-0 flex w-auto justify-center overflow-visible border-0 bg-transparent p-0 sm:top-6">
            {shown && <div className={`pointer-events-auto flex max-w-lg items-center gap-3 rounded-card border-l-6 bg-surface py-2 pr-2 pl-4 font-medium text-ink shadow-[0_12px_40px_#0f1b2d40] ${shown.tone === 'bad' ? 'border-bad' : 'border-good'}`}><Icon size={24} aria-hidden className={shown.tone === 'bad' ? 'text-bad' : 'text-good'} /><span className="py-1.5">{shown.text}</span>{shown.link && <Link href={shown.link.href} className="flex min-h-11 items-center px-2 font-semibold text-action-dark hover:underline">{shown.link.text}</Link>}<button type="button" aria-label="Close this message" onClick={() => setSaid(null)} className="grid size-11 shrink-0 place-items-center rounded-control text-ink-soft hover:bg-canvas"><X size={18} aria-hidden /></button></div>}
        </div>
    );
}

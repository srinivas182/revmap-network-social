import { ChevronDown } from 'lucide-react';
import { useId, type ReactNode } from 'react';

/** One part of a long list that opens and closes. The page decides which part is open. */
export function Fold({ title, side, open, onToggle, children }: { title: ReactNode; side?: ReactNode; open: boolean; onToggle: () => void; children: ReactNode }) {
    const id = useId();
    return (
        <section className="min-w-0 rounded-card border border-line bg-surface">
            <h2><button type="button" aria-expanded={open} aria-controls={id} onClick={onToggle} className="flex min-h-16 w-full items-center gap-3 rounded-card px-4 text-left hover:bg-canvas sm:px-5"><span className="min-w-0 flex-1 text-lg font-semibold">{title}</span>{side}<ChevronDown size={21} aria-hidden className={`shrink-0 text-ink-soft transition ${open ? 'rotate-180' : ''}`} /></button></h2>
            <div id={id} hidden={!open} className="border-t border-line px-4 pb-2 sm:px-5">{children}</div>
        </section>
    );
}

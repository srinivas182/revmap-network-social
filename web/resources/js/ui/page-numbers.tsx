import { ChevronLeft, ChevronRight } from '@/ui/icons';

/** The first, the last and the pages near this one, such as 1 … 4 5 6 … 12. */
export function near(page: number, pages: number): (number | null)[] {
    const all = [...new Set([1, page - 1, page, page + 1, pages])].filter((one) => one >= 1 && one <= pages).sort((a, b) => a - b);
    return all.flatMap((one, at) => (at > 0 && one - (all[at - 1] ?? 0) > 1 ? [null, one] : [one]));
}

export function PageNumbers({ page, pages, go }: { page: number; pages: number; go: (page: number) => void }) {
    if (pages < 2) return null;
    const box = 'grid size-11 place-items-center rounded-control border font-semibold disabled:opacity-40';
    return (
        <nav aria-label="Pages" className="mt-4 flex flex-wrap items-center justify-center gap-2">
            <button type="button" disabled={page <= 1} onClick={() => go(page - 1)} aria-label="Page before" className={`${box} border-line-strong hover:bg-canvas`}><ChevronLeft size={18} aria-hidden /></button>
            {near(page, pages).map((one, at) => (one === null ? <span key={`gap-${at}`} aria-hidden>…</span> : <button key={one} type="button" onClick={() => go(one)} aria-label={`Page ${one}`} aria-current={one === page ? 'page' : undefined} className={`${box} ${one === page ? 'border-action bg-action text-white' : 'border-line-strong hover:bg-canvas'}`}>{one}</button>))}
            <button type="button" disabled={page >= pages} onClick={() => go(page + 1)} aria-label="Next page" className={`${box} border-line-strong hover:bg-canvas`}><ChevronRight size={18} aria-hidden /></button>
        </nav>
    );
}

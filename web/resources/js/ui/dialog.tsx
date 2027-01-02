import { X } from '@/ui/icons';
import { useEffect, useId, useRef, type ReactNode } from 'react';

/** Uses the browser's own dialog: focus stays inside, Escape closes, focus returns. A window can open another one: closing that leaves this one open. */
export function Dialog({ title, open, onClose, children, wide = false }: { title: string; open: boolean; onClose: () => void; children: ReactNode; wide?: boolean }) {
    const ref = useRef<HTMLDialogElement>(null);
    const id = useId();
    useEffect(() => {
        const dialog = ref.current;
        if (!dialog) return;
        if (open && !dialog.open) dialog.showModal();
        if (!open && dialog.open) dialog.close();
    }, [open]);
    return (
        <dialog ref={ref} aria-labelledby={id} onClose={(event) => { if (event.target === ref.current) onClose(); }} className={`mx-auto mt-auto mb-0 max-h-[92dvh] w-full max-w-none flex-col overflow-hidden rounded-t-2xl bg-surface p-0 text-ink shadow-2xl backdrop:bg-[#0b1220]/55 open:flex sm:my-auto sm:rounded-2xl ${wide ? 'sm:max-w-5xl' : 'sm:max-w-lg'}`}>
            {open && (
                <>
                    <div className="flex shrink-0 items-start justify-between gap-4 border-b border-line px-5 py-3.5 sm:px-6">
                        <h2 id={id} className="pt-1.5 text-xl font-bold">{title}</h2>
                        <button type="button" onClick={onClose} aria-label="Close" className="-mr-2 grid size-11 place-items-center rounded-control text-ink-soft hover:bg-canvas"><X size={22} aria-hidden /></button>
                    </div>
                    {/* The page of the window moves, and nothing inside it. So there is one bar, not two. */}
                    <div className="min-h-0 flex-1 overflow-y-auto overscroll-contain p-5 sm:p-6">{children}</div>
                </>
            )}
        </dialog>
    );
}

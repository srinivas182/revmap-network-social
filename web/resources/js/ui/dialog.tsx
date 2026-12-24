import { X } from 'lucide-react';
import { useEffect, useId, useRef, type ReactNode } from 'react';

/** Uses the browser's own dialog: focus stays inside, Escape closes, focus returns. */
export function Dialog({ title, open, onClose, children }: { title: string; open: boolean; onClose: () => void; children: ReactNode }) {
    const ref = useRef<HTMLDialogElement>(null);
    const id = useId();
    useEffect(() => {
        const dialog = ref.current;
        if (!dialog) return;
        if (open && !dialog.open) dialog.showModal();
        if (!open && dialog.open) dialog.close();
    }, [open]);
    return (
        <dialog ref={ref} aria-labelledby={id} onClose={onClose} className="mx-auto mt-auto mb-0 w-full max-w-none rounded-t-2xl bg-surface p-5 text-ink backdrop:bg-black/50 sm:my-auto sm:max-w-lg sm:rounded-2xl sm:p-6">
            {open && (
                <>
                    <div className="mb-4 flex items-start justify-between gap-4">
                        <h2 id={id} className="pt-1.5 text-xl font-bold">{title}</h2>
                        <button type="button" onClick={onClose} aria-label="Close" className="-mt-1 -mr-2 grid size-11 place-items-center rounded-control text-ink-soft hover:bg-canvas"><X size={22} aria-hidden /></button>
                    </div>
                    {children}
                </>
            )}
        </dialog>
    );
}

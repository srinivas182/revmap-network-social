import { Link } from '@inertiajs/react';
import { useEffect, useRef, useState, type ReactNode } from 'react';
import { LogOut, UserRound } from '@/ui/icons';

/** The picture at the top right: my profile, or sign out. */
export function MyMenu({ face, name, signOut }: { face: ReactNode; name: string; signOut: () => void }) {
    const [open, setOpen] = useState(false);
    const box = useRef<HTMLDivElement>(null);
    const button = useRef<HTMLButtonElement>(null);
    useEffect(() => {
        if (!open) return;
        const outside = (event: PointerEvent) => !box.current?.contains(event.target as Node) && setOpen(false);
        const escape = (event: KeyboardEvent) => {
            if (event.key !== 'Escape') return;
            setOpen(false);
            button.current?.focus();
        };
        document.addEventListener('pointerdown', outside);
        document.addEventListener('keydown', escape);
        return () => {
            document.removeEventListener('pointerdown', outside);
            document.removeEventListener('keydown', escape);
        };
    }, [open]);
    const line = 'flex min-h-12 w-full items-center gap-3 rounded-control px-3 font-medium hover:bg-canvas';
    return (
        <div ref={box} className="relative shrink-0">
            <button ref={button} type="button" aria-label="My profile and sign out" aria-expanded={open} onClick={() => setOpen(!open)} className="grid size-11 place-items-center overflow-hidden rounded-pill bg-action-soft font-semibold text-action-dark">{face}</button>
            {open && (
                <div className="absolute top-full right-0 z-30 mt-2 w-60 rounded-card border border-line bg-surface p-2 shadow-lg">
                    <p className="truncate px-3 pt-1 pb-2 text-ink-soft">{name}</p>
                    <Link href="/profile" onClick={() => setOpen(false)} className={line}><UserRound size={19} aria-hidden />My profile</Link>
                    <button type="button" onClick={signOut} className={line}><LogOut size={19} aria-hidden />Sign out</button>
                </div>
            )}
        </div>
    );
}

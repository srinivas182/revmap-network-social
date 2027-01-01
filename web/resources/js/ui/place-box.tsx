import { useEffect, useId, useRef, useState, type KeyboardEvent, type ReactNode } from 'react';
import { Must } from './field';

/** What was found before, for this visit. Addresses and suburbs do not change while someone types. */
const known = new Map<string, unknown[]>();

/** A text box that suggests while someone types. Arrow keys, Enter and Escape work as people expect. */
export function PlaceBox<Item>({ label, hideLabel = false, small = false, value, onChange, address, words, onPick, onEnter, placeholder, className = '', children, none, note, must = false, disabled = false, eager = false, onNone }: {
    must?: boolean; disabled?: boolean;
    /** Opens the list at once with the words that are in the box already. */
    eager?: boolean;
    /** Hears the words that nothing was found for. */
    onNone?: (words: string) => void;
    /** A second line, such as the agency of an agent. Without it the words stand alone. */
    note?: (item: Item) => ReactNode;
    /** What to say when nothing has that name. */
    none?: string;
    label: string; hideLabel?: boolean; small?: boolean; value: string; onChange: (value: string) => void; address: string; words: (item: Item) => string; onPick: (item: Item) => void; onEnter?: () => void; placeholder?: string; className?: string; children?: ReactNode;
}) {
    const id = useId();
    const [items, setItems] = useState<Item[]>([]);
    const [at, setAt] = useState(-1);
    const [open, setOpen] = useState(false);
    const [isEmpty, setEmpty] = useState(false);
    const typed = useRef(eager);
    const told = useRef('');
    // Kept in a box of its own, so a new function of the page does not start the search again.
    const missing = useRef(onNone);
    useEffect(() => { missing.current = onNone; });
    useEffect(() => {
        if (!typed.current || value.trim().length < 2) return;
        const stop = new AbortController();
        const path = `${address}${address.includes('?') ? '&' : '?'}q=${encodeURIComponent(value.trim().toLowerCase())}`;
        const kept = address.startsWith('/places/') ? (known.get(path) as Item[] | undefined) : undefined;
        const timer = setTimeout(() => {
            (kept ? Promise.resolve(kept) : fetch(path, { headers: { Accept: 'application/json' }, signal: stop.signal }).then((answer) => (answer.ok ? (answer.json() as Promise<Item[]>) : [])))
                .then((found) => {
                    if (!kept && address.startsWith('/places/')) { if (known.size > 300) known.clear(); known.set(path, found); }
                     setItems(found); setAt(-1); setOpen(found.length > 0); setEmpty(found.length === 0); if (found.length === 0 && told.current !== value) { told.current = value; missing.current?.(value.trim()); } })
                .catch(() => undefined);
        }, kept ? 0 : 160);
        return () => { clearTimeout(timer); stop.abort(); };
    }, [value, address]);
    const pick = (item: Item) => { typed.current = false; setOpen(false); setItems([]); onPick(item); };
    const key = (event: KeyboardEvent) => {
        if (event.key === 'ArrowDown' && open) { event.preventDefault(); setAt((at + 1) % items.length); }
        else if (event.key === 'ArrowUp' && open) { event.preventDefault(); setAt((at - 1 + items.length) % items.length); }
        else if (event.key === 'Escape') setOpen(false);
        else if (event.key === 'Enter') {
            const chosen = open && at >= 0 ? items[at] : undefined;
            if (chosen !== undefined) { event.preventDefault(); pick(chosen); } else if (onEnter) { event.preventDefault(); setOpen(false); onEnter(); }
        }
    };
    return (
        <div className={`relative ${className}`}>
            <label htmlFor={id} className={hideLabel ? 'sr-only' : 'font-medium'}>{label}{must && <Must />}</label>
            <input id={id} type="text" role="combobox" disabled={disabled} autoComplete="off" aria-autocomplete="list" aria-expanded={open} aria-controls={`${id}-list`} aria-activedescendant={open && at >= 0 ? `${id}-${at}` : undefined} value={value} placeholder={placeholder}
                onChange={(event) => { typed.current = true; setEmpty(false); onChange(event.target.value); if (event.target.value.trim().length < 2) setOpen(false); }} onKeyDown={key} onBlur={() => setOpen(false)}
                className={small ? 'block min-h-10 w-full bg-transparent px-2.5 text-ink outline-none placeholder:text-ink-soft lg:min-h-7.5 lg:text-[0.82rem]' : hideLabel ? 'block min-h-12 w-full bg-transparent px-4 max-[24rem]:px-3 text-ink outline-none placeholder:text-ink-soft' : 'mt-1.5 block min-h-12 w-full rounded-control border border-line-strong bg-surface px-3.5 text-ink placeholder:text-ink-soft disabled:bg-canvas'} />
            {children}
            {none && isEmpty && value.trim().length > 1 && <p role="status" className="mt-1.5 text-sm font-medium text-warn">{none}</p>}
            {/* The keyboard works from the box above, as the combobox pattern asks. */}
            <div id={`${id}-list`} role="listbox" aria-label={label} hidden={!open} className="absolute top-full right-0 left-0 z-40 min-w-64 mt-1.5 overflow-hidden rounded-card border border-line bg-surface py-1.5 shadow-lg">
                {items.map((item, index) => <div key={words(item)} id={`${id}-${index}`} role="option" tabIndex={-1} onKeyDown={key} aria-selected={index === at} onPointerDown={(event) => event.preventDefault()} onClick={() => pick(item)} className={`flex min-h-11 cursor-pointer items-center px-4 py-2 text-left ${index === at ? 'bg-action-soft' : 'hover:bg-canvas'}`}>{note ? <span className="min-w-0"><strong className="block font-semibold">{words(item)}</strong><span className="block text-ink-soft">{note(item)}</span></span> : words(item)}</div>)}
            </div>
        </div>
    );
}

import { useId, useRef, type ChangeEvent } from 'react';

/** Six boxes drawn over one real input, so paste, phone autofill and screen readers just work. */
export function CodeField({ value, onChange, onDone, error, label = 'Six-number code' }: { value: string; onChange: (code: string) => void; onDone?: (code: string) => void; error?: string; label?: string }) {
    const id = useId();
    const input = useRef<HTMLInputElement>(null);
    const change = (event: ChangeEvent<HTMLInputElement>) => {
        const code = event.target.value.replace(/\D/g, '').slice(0, 6);
        onChange(code);
        if (code.length === 6 && code !== value) onDone?.(code);
    };
    return (
        <div>
            <label htmlFor={id} className="font-medium">{label}</label>
            <div className="group relative mt-1.5">
                <input ref={input} id={id} value={value} onChange={change} inputMode="numeric" autoComplete="one-time-code" pattern="[0-9]*" aria-invalid={!!error} aria-describedby={error ? `${id}-note` : undefined}
                    // The page has one job, so typing can start at once.
                    // eslint-disable-next-line jsx-a11y/no-autofocus
                    autoFocus className="absolute inset-0 z-10 w-full cursor-text opacity-0" />
                <div aria-hidden className="grid grid-cols-6 gap-2 sm:gap-2.5">
                    {Array.from({ length: 6 }, (_, place) => (
                        <span key={place} className={`grid h-15 place-items-center rounded-control border text-2xl font-bold ${error ? 'border-bad' : 'border-line-strong'} ${place === Math.min(value.length, 5) ? 'group-focus-within:border-action group-focus-within:ring-3 group-focus-within:ring-action/30' : ''}`}>{value[place] ?? ''}</span>
                    ))}
                </div>
            </div>
            {error && <p id={`${id}-note`} role="alert" className="mt-2 font-medium text-bad">{error}</p>}
        </div>
    );
}

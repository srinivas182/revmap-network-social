import { Eye, EyeOff } from '@/ui/icons';
import { router } from '@inertiajs/react';
import { useEffect, useId, useState, type InputHTMLAttributes, type ReactNode, type SelectHTMLAttributes } from 'react';

const control = 'mt-1.5 block min-h-12 w-full rounded-control border bg-surface px-3.5 text-ink placeholder:text-ink-soft';
const edge = (error?: string) => (error ? 'border-bad' : 'border-line-strong');

type Shared = { label: string; help?: string | null; error?: string };

/** Shows that a field cannot stay empty. */
export const Must = () => <span aria-hidden title="Must be filled" className="ml-0.5 text-bad">*</span>;

/**
 * What is wrong with a phone number, while someone types it. The site checks it again with the same rule (PhoneNumber).
 * A number that is only not finished says nothing until the person leaves the field.
 */
export function phoneProblem(value: string, isDone: boolean): string | undefined {
    const typed = value.trim();
    if (typed === '') return undefined;
    if (/[^0-9() .+-]/.test(typed)) return 'Use numbers only, such as 0412 345 678.';
    const all = typed.replace(/[^\d+]/g, '');
    if (all.startsWith('+') && !all.startsWith('+61'.slice(0, all.length))) return all.length > 16 ? 'This number is too long.' : isDone && all.length < 9 ? 'This number is too short.' : undefined;
    const digits = all.startsWith('+') ? `0${all.slice(3).replace(/^0/, '')}` : all;
    if (all.startsWith('+') && all.length < 4) return isDone ? 'This number is too short.' : undefined;
    const most = digits.startsWith('13') && !digits.startsWith('1300') ? 6 : 10;
    if (!/^(0($|[23478])|1($|[38]))/.test(digits)) return 'An Australian number starts with 0, 13 or 1800, such as 0412 345 678. For another country, start with +.';
    if (digits.length > (digits.startsWith('130') ? 10 : most)) return `This number has ${digits.length} digits. It should have ${digits.startsWith('130') ? 10 : most}.`;
    return isDone && digits.length < most ? `This number has ${digits.length} digits. It should have ${most}.` : undefined;
}

/** One more digit after a whole Australian number. It is not taken over, so nobody saves 11 digits. */
const isTooLong = (next: string, now: string) => next.length > now.length && / digits\. It should have /.test(phoneProblem(next, false) ?? '');

function Field({ label, help, error, id, must, children }: Shared & { id: string; must?: boolean; children: ReactNode }) {
    return (
        <div>
            <label htmlFor={id} className="font-medium">{label}{must && <Must />}</label>
            {children}
            {error ? <p id={`${id}-note`} role="alert" className="mt-1.5 text-sm font-medium text-bad">{error}</p>
                : help ? <p id={`${id}-note`} className="mt-1.5 text-sm text-ink-soft">{help}</p> : null}
        </div>
    );
}

/** What was wrong goes away as soon as someone changes it. A new answer from the site shows what is still wrong. */
export function useShownError(error?: string): [string | undefined, () => void] {
    const [isEdited, setEdited] = useState(false);
    const hides = isEdited && !!error;
    useEffect(() => {
        if (!hides) return;
        const again = () => setEdited(false);
        const stop = router.on('finish', again);
        window.addEventListener('form-answer', again);
        return () => { stop(); window.removeEventListener('form-answer', again); };
    }, [hides]);
    return [hides ? undefined : error, () => { if (error) setEdited(true); }];
}

/** Today as this person's own calendar has it, for days that must not be over. */
export const today = () => new Date().toLocaleDateString('en-CA');

/** With `future`, a day that is over cannot be chosen. */
export function TextField({ label, help, error: said, className = '', onChange, future = false, ...rest }: Shared & { future?: boolean } & InputHTMLAttributes<HTMLInputElement>) {
    const id = useId();
    const [shown, edited] = useShownError(said);
    const [isLeft, setLeft] = useState(false);
    const [isFull, setFull] = useState(false);
    const error = shown ?? (isFull ? 'An Australian number has 10 digits. For another country, start with +.' : rest.type === 'tel' ? phoneProblem(String(rest.value ?? ''), isLeft) : undefined);
    return (
        <Field {...{ label, help, error, id }} must={rest.required || rest['aria-required'] === true}>
            <input id={id} aria-invalid={!!error} aria-describedby={error || help ? `${id}-note` : undefined} className={`${control} ${edge(error)} ${className}`} {...(future && { min: rest.type === 'date' ? today() : `${today()}T00:00`, suppressHydrationWarning: true })} {...rest} onBlur={(event) => { setLeft(true); rest.onBlur?.(event); }} onChange={(event) => { if (rest.type === 'tel') event.target.value = event.target.value.replace(/[^\d() .+-]/g, ''); if (rest.type === 'tel' && isTooLong(event.target.value, String(rest.value ?? ''))) { setLeft(true); setFull(true); return; } setFull(false); edited(); onChange?.(event); }} />
        </Field>
    );
}

/** Hides what is typed, with an eye button to show it. */
export function SecretField({ label, help, error, ...rest }: Shared & Omit<InputHTMLAttributes<HTMLInputElement>, 'type'>) {
    const id = useId();
    const [shown, setShown] = useState(false);
    const Icon = shown ? EyeOff : Eye;
    return (
        <Field {...{ label, help, error, id }} must={rest.required}>
            <div className="relative">
                <input id={id} type={shown ? 'text' : 'password'} aria-invalid={!!error} aria-describedby={error || help ? `${id}-note` : undefined} className={`${control} pr-13 ${edge(error)}`} {...rest} />
                <button type="button" onClick={() => setShown(!shown)} aria-label={shown ? 'Hide what you typed' : 'Show what you typed'} className="absolute inset-y-0 right-0 grid w-12 place-items-center text-ink-soft hover:text-ink">
                    <Icon size={20} aria-hidden />
                </button>
            </div>
        </Field>
    );
}

export function SelectField({ label, help, error: said, options = [], children, onChange, ...rest }: Shared & SelectHTMLAttributes<HTMLSelectElement> & { options?: { value: string; label: string }[]; children?: ReactNode }) {
    const id = useId();
    const [error, edited] = useShownError(said);
    return (
        <Field {...{ label, help, error, id }} must={rest.required || rest['aria-required'] === true}>
            <select id={id} aria-invalid={!!error} aria-describedby={error || help ? `${id}-note` : undefined} className={`${control} ${edge(error)}`} onChange={(event) => { edited(); onChange?.(event); }} {...rest}>
                {options.map((option) => <option key={option.value} value={option.value}>{option.label}</option>)}{children}
            </select>
        </Field>
    );
}

export function Toggle({ on, label, onChange, disabled }: { on: boolean; label: string; onChange: (on: boolean) => void; disabled?: boolean }) {
    return (
        <button type="button" role="switch" aria-checked={on} aria-label={label} disabled={disabled} onClick={() => onChange(!on)} className="grid min-h-11 min-w-13 place-items-center disabled:opacity-50">
            <span className={`flex h-7 w-12 items-center rounded-pill p-1 transition ${on ? 'justify-end bg-chart-3' : 'justify-start bg-line-strong'}`}>
                <span className="size-5 rounded-pill bg-white shadow" />
            </span>
        </button>
    );
}

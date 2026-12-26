import { Eye, EyeOff } from '@/ui/icons';
import { useId, useState, type InputHTMLAttributes, type ReactNode, type SelectHTMLAttributes } from 'react';

const control = 'mt-1.5 block min-h-12 w-full rounded-control border bg-surface px-3.5 text-ink placeholder:text-ink-soft';
const edge = (error?: string) => (error ? 'border-bad' : 'border-line-strong');

type Shared = { label: string; help?: string | null; error?: string };

function Field({ label, help, error, id, children }: Shared & { id: string; children: ReactNode }) {
    return (
        <div>
            <label htmlFor={id} className="font-medium">{label}</label>
            {children}
            {error ? <p id={`${id}-note`} role="alert" className="mt-1.5 text-sm font-medium text-bad">{error}</p>
                : help ? <p id={`${id}-note`} className="mt-1.5 text-sm text-ink-soft">{help}</p> : null}
        </div>
    );
}

export function TextField({ label, help, error, className = '', ...rest }: Shared & InputHTMLAttributes<HTMLInputElement>) {
    const id = useId();
    return (
        <Field {...{ label, help, error, id }}>
            <input id={id} aria-invalid={!!error} aria-describedby={error || help ? `${id}-note` : undefined} className={`${control} ${edge(error)} ${className}`} {...rest} />
        </Field>
    );
}

/** Hides what is typed, with an eye button to show it. */
export function SecretField({ label, help, error, ...rest }: Shared & Omit<InputHTMLAttributes<HTMLInputElement>, 'type'>) {
    const id = useId();
    const [shown, setShown] = useState(false);
    const Icon = shown ? EyeOff : Eye;
    return (
        <Field {...{ label, help, error, id }}>
            <div className="relative">
                <input id={id} type={shown ? 'text' : 'password'} aria-invalid={!!error} aria-describedby={error || help ? `${id}-note` : undefined} className={`${control} pr-13 ${edge(error)}`} {...rest} />
                <button type="button" onClick={() => setShown(!shown)} aria-label={shown ? 'Hide what you typed' : 'Show what you typed'} className="absolute inset-y-0 right-0 grid w-12 place-items-center text-ink-soft hover:text-ink">
                    <Icon size={20} aria-hidden />
                </button>
            </div>
        </Field>
    );
}

export function SelectField({ label, help, error, options = [], children, ...rest }: Shared & SelectHTMLAttributes<HTMLSelectElement> & { options?: { value: string; label: string }[]; children?: ReactNode }) {
    const id = useId();
    return (
        <Field {...{ label, help, error, id }}>
            <select id={id} aria-invalid={!!error} aria-describedby={error || help ? `${id}-note` : undefined} className={`${control} ${edge(error)}`} {...rest}>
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

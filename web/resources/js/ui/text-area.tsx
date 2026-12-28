import { useId, type TextareaHTMLAttributes } from 'react';
import { Must } from './field';

export function TextArea({ label, help, error, className = '', ...rest }: { label: string; help?: string; error?: string } & TextareaHTMLAttributes<HTMLTextAreaElement>) {
    const id = useId();
    return (
        <div>
            <label htmlFor={id} className="font-medium">{label}{rest.required && <Must />}</label>
            <textarea id={id} aria-invalid={!!error} aria-describedby={error || help ? `${id}-note` : undefined} className={`mt-1.5 block w-full rounded-control border bg-surface px-3.5 py-3 ${error ? 'border-bad' : 'border-line-strong'} ${className}`} {...rest} />
            {(error || help) && <p id={`${id}-note`} role={error ? 'alert' : undefined} className={`mt-1.5 text-sm ${error ? 'font-medium text-bad' : 'text-ink-soft'}`}>{error ?? help}</p>}
        </div>
    );
}

import { Link } from '@inertiajs/react';
import type { ButtonHTMLAttributes, ReactNode } from 'react';

type Look = 'action' | 'line' | 'search' | 'danger';

const looks: Record<Look, string> = {
    action: 'bg-action text-white hover:bg-action-dark',
    line: 'border border-line-strong bg-surface text-ink hover:bg-canvas',
    search: 'rounded-pill bg-search text-white hover:brightness-90',
    danger: 'bg-bad text-white hover:brightness-90',
};

const base = 'inline-flex min-h-11 items-center justify-center gap-2 px-5 font-semibold whitespace-nowrap transition disabled:cursor-not-allowed disabled:opacity-60';
const classes = (look: Look, extra = '') => `${base} ${look === 'search' ? '' : 'rounded-control'} ${looks[look]} ${extra}`;

type ButtonProps = ButtonHTMLAttributes<HTMLButtonElement> & { look?: Look; busy?: boolean; busyText?: string };

export function Button({ look = 'action', busy = false, busyText = 'Please wait', className, children, disabled, type = 'button', ...rest }: ButtonProps) {
    return (
        <button type={type} className={classes(look, className)} disabled={disabled || busy} aria-busy={busy} {...rest}>
            {busy ? busyText : children}
        </button>
    );
}

/** Plain is for a file, a phone number or another website: the browser follows the link itself. */
export function ButtonLink({ href, look = 'action', className, plain = false, children }: { href: string; look?: Look; className?: string; plain?: boolean; children: ReactNode }) {
    if (plain) return <a href={href} className={classes(look, className)}>{children}</a>;
    return <Link href={href} className={classes(look, className)}>{children}</Link>;
}

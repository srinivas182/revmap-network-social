import { Link } from '@inertiajs/react';
import type { ReactNode } from 'react';
import type { Tone } from './tone';
import { toneSoft } from './tone';

export function Card({ title, note, action, children, className = '' }: { title?: string; note?: string; action?: { label: string; href: string }; children: ReactNode; className?: string }) {
    return (
        <section className={`min-w-0 rounded-card border border-line bg-surface p-4 sm:p-5 ${className}`}>
            {title && (
                <div className="mb-3 flex items-center justify-between gap-3">
                    <h2 className="text-lg font-semibold">{title}{note && <span className="ml-2 text-sm font-normal text-ink-soft">{note}</span>}</h2>
                    {action && <Link href={action.href} className="inline-flex min-h-11 items-center font-medium whitespace-nowrap text-action-dark hover:underline">{action.label}</Link>}
                </div>
            )}
            {children}
        </section>
    );
}

export function Badge({ tone = 'plain', children }: { tone?: Tone; children: ReactNode }) {
    return <span className={`inline-flex items-center gap-1.5 rounded-pill px-2.5 py-1 text-sm font-semibold whitespace-nowrap ${toneSoft[tone]}`}>{children}</span>;
}

export function PageTitle({ title, children, actions }: { title: string; children?: ReactNode; actions?: ReactNode }) {
    return (
        <div className="mb-5 flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
            <div>
                <h1 className="text-2xl font-bold sm:text-3xl">{title}</h1>
                {children && <p className="mt-1 max-w-2xl text-ink-soft">{children}</p>}
            </div>
            {actions && <div className="flex flex-wrap gap-2.5 *:flex-1 sm:*:flex-none">{actions}</div>}
        </div>
    );
}

export function Notice({ tone = 'info', children }: { tone?: Tone; children: ReactNode }) {
    return <div role="status" className={`rounded-control px-4 py-3 ${toneSoft[tone]}`}>{children}</div>;
}

export function Empty({ title, children }: { title: string; children: ReactNode }) {
    return (
        <div className="py-8 text-center">
            <p className="text-lg font-semibold">{title}</p>
            <p className="mx-auto mt-1 max-w-md text-ink-soft">{children}</p>
        </div>
    );
}

import { Link } from '@inertiajs/react';
import { Sprout, type LucideIcon } from '@/ui/icons';
import type { ReactNode } from 'react';
import type { Tone } from './tone';
import { toneSoft } from './tone';

export function Card({ title, note, action, children, className = '' }: { title?: string; note?: string; action?: { label: string; href: string }; children: ReactNode; className?: string }) {
    return (
        <section className={`min-w-0 rounded-2xl border border-[#edf0f5] bg-surface p-4 shadow-[0_1px_2px_#1018260a,0_6px_20px_#1018260d] sm:p-5 [&:has([data-toggle])>div:first-child]:pr-24 ${className}`}>
            {title && (
                <div className="mb-4 flex items-center justify-between gap-3">
                    <h2 className="text-lg font-bold">{title}{note && <span className="text-sm font-normal text-ink-soft max-sm:inline-block sm:ml-2 max-sm:mr-2">{note}</span>}</h2>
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
            <div className="min-w-0">
                <h1 className="text-2xl font-bold sm:text-3xl">{title}</h1>
                {children && <p className="mt-1 max-w-2xl text-ink-soft">{children}</p>}
            </div>
            {actions && <div className="grid grid-cols-2 gap-2.5 max-sm:*:px-2.5 max-sm:[&>:last-child:nth-child(odd)]:col-span-2 sm:flex sm:shrink-0 sm:flex-wrap">{actions}</div>}
        </div>
    );
}

export function Notice({ tone = 'info', children }: { tone?: Tone; children: ReactNode }) {
    return <div role="status" className={`rounded-control px-4 py-3 ${toneSoft[tone]}`}>{children}</div>;
}

/** Nothing here yet: a sign, why, and what to do about it. */
export function Empty({ title, children, icon: Icon = Sprout, action }: { title: string; children: ReactNode; icon?: LucideIcon; action?: { label: string; href: string } }) {
    return (
        <div className="py-8 text-center">
            <span className="mx-auto mb-3 grid size-16 place-items-center rounded-pill bg-action-soft text-action"><Icon size={28} aria-hidden /></span>
            <p className="text-lg font-semibold">{title}</p>
            <p className="mx-auto mt-1 max-w-md text-ink-soft">{children}</p>
            {action && <Link href={action.href} className="mt-4 inline-flex min-h-11 items-center justify-center rounded-control bg-action px-5 font-semibold text-white hover:bg-action-dark">{action.label}</Link>}
        </div>
    );
}

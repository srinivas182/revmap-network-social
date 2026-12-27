import type { ReactNode } from 'react';
import { ButtonLink } from '@/ui/button';

/** One honest line at the moment somebody decides. At most one on a page, or none of them is read. */
export function Hook({ title, children, href, button, className = '' }: { title: string; children: ReactNode; href?: string; button?: string; className?: string }) {
    return (
        <aside className={`mx-auto max-w-3xl rounded-card bg-action-soft p-5 text-center sm:p-6 ${className}`}>
            <h2 className="text-xl font-bold sm:text-2xl">{title}</h2>
            <p className="mt-1.5 text-lg">{children}</p>
            {href && button && <ButtonLink href={href} look="line" className="mt-4 bg-surface">{button}</ButtonLink>}
        </aside>
    );
}

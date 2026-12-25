import { Head } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { AskSre } from './ask-sre';
import { SiteFooter } from './site-footer';
import { SiteHeader } from './site-header';

export const wide = 'mx-auto w-full max-w-[1500px] px-4 md:px-[4%]';

export function SiteShell({ title, children }: { title: string; children: ReactNode }) {
    return (
        <div className="min-h-dvh bg-surface">
            <a href="#main" className="sr-only z-50 rounded-control bg-surface p-3 focus:not-sr-only focus:fixed focus:top-2 focus:left-2">Skip to the page</a>
            <Head title={title} />
            <SiteHeader />
            <main id="main" tabIndex={-1} className="outline-none">{children}</main>
            <SiteFooter />
            <AskSre />
        </div>
    );
}

export function Section({ title, text, grey = false, children }: { title: string; text?: string; grey?: boolean; children: ReactNode }) {
    return (
        <section className={grey ? 'bg-[#ededed] py-10 md:py-14' : 'py-10 md:py-14'}>
            <div className={wide}>
                <h2 className="text-center text-2xl font-bold sm:text-3xl">{title}</h2>
                {text && <p className="mx-auto mt-2 max-w-3xl text-center text-lg text-ink-soft">{text}</p>}
                <div className="mt-7">{children}</div>
            </div>
        </section>
    );
}

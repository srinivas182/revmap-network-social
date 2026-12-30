import { Head, usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { CompareTray } from '@/pages/search/compare-tray';
import { Toast } from '@/ui/toast';
import { AskSre } from './ask-sre';
import { CookieChoice } from './cookie-choice';
import { SiteFooter } from './site-footer';
import { SiteHeader } from './site-header';

export const wide = 'mx-auto w-full max-w-[1500px] px-4 md:px-[4%]';

/** Large is for the home page, whose letters are larger than those of the other pages. */
export function SiteShell({ title, children, large = false }: { title: string; large?: boolean; children: ReactNode }) {
    const { url, props } = usePage<{ flash: { message: string | null; tone: 'good' | 'bad' | null } }>();
    return (
        <div className={`min-h-dvh bg-surface ${large ? 'look-large' : ''}`}>
            <a href="#main" className="sr-only z-50 rounded-control bg-surface p-3 focus:not-sr-only focus:fixed focus:top-2 focus:left-2">Skip to the page</a>
            <Head title={title} />
            <SiteHeader />
            <main id="main" tabIndex={-1} className="outline-none">{children}</main>
            <SiteFooter />
            <CompareTray />
            <AskSre />
            <CookieChoice />
            <Toast message={props.flash.message} tone={props.flash.tone} visit={url} />
        </div>
    );
}

export function Section({ title, text, grey = false, first = false, children }: { title: string; text?: string; grey?: boolean; /** The title of the whole page. */ first?: boolean; children: ReactNode }) {
    const Title = first ? 'h1' : 'h2';
    return (
        <section className={grey ? 'bg-[#ededed] py-10 md:py-14' : 'py-10 md:py-14'}>
            <div className={wide}>
                <Title className="text-center text-2xl font-bold sm:text-[1.9rem]">{title}</Title>
                {text && <p className="mx-auto mt-2 max-w-3xl text-center text-lg text-ink-soft">{text}</p>}
                <div className="mt-7">{children}</div>
            </div>
        </section>
    );
}

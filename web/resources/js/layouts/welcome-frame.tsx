import { Head, usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { Notice } from '@/ui/card';
import { AskSre } from '@/ui/public/ask-sre';

/** The branded split screen for joining and signing in. */
export function WelcomeFrame({ title, heading, text, children, wide = false }: { title: string; heading: string; text?: ReactNode; children: ReactNode; wide?: boolean }) {
    const message = (usePage().props as unknown as { flash: { message: string | null } }).flash.message;
    return (
        <div className={`min-h-dvh bg-surface lg:grid ${wide ? 'lg:grid-cols-[1fr_1.45fr]' : 'lg:grid-cols-[1.1fr_1fr]'}`}>
            <Head title={title} />
            <div className="relative hidden overflow-hidden bg-[#252b30] bg-[url(/brand/hero.webp)] bg-cover bg-left p-14 text-white lg:grid lg:content-end">
                <div className="absolute inset-0 bg-linear-to-t from-black/85 to-black/25" />
                <div className="relative"><p className="text-4xl leading-tight font-bold xl:text-5xl">The future of real estate is Social</p><p className="mt-3 max-w-md text-lg">Real estate, by word of mouth. Find a home, sell one, or help your community earn.</p></div>
            </div>
            <main className="grid content-start px-5 pt-7 pb-28 sm:px-10 lg:content-center">
                <div className={`mx-auto w-full ${wide ? 'max-w-3xl' : 'max-w-md'}`}>
                    <a href="/" className="mb-7 inline-block"><img src="/brand/logo.webp" alt="Social Real Estate home" width="480" height="133" className="h-12 w-auto" /></a>
                    <h1 className="text-3xl font-bold">{heading}</h1>
                    {text && <p className="mt-1.5 text-lg text-ink-soft">{text}</p>}
                    {message && <div className="mt-4"><Notice>{message}</Notice></div>}
                    <div className="mt-6">{children}</div>
                </div>
            </main>
            <AskSre />
        </div>
    );
}

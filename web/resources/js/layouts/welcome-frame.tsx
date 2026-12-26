import { Head, usePage } from '@inertiajs/react';
import { Activity, House, UsersRound, type LucideIcon } from 'lucide-react';
import type { CSSProperties, ReactNode } from 'react';
import { Notice } from '@/ui/card';
import { AskSre } from '@/ui/public/ask-sre';

const points: [LucideIcon, string, string][] = [
    [House, 'Manage Property Listings', 'Add, update and manage all your properties in one place.'],
    [UsersRound, 'Track Agents & Agencies', 'Organise your agents, agencies and their performance efficiently.'],
    [Activity, 'Monitor Sales & Leads', 'Track leads, sales and business performance in real time.'],
];

/** The blue of these pages on the website. The buttons and links in the card take it too. */
const blue = { '--color-action': '#1565c0', '--color-action-dark': '#0f4f9a' } as CSSProperties;
const sky = 'bg-[linear-gradient(160deg,#f0f5ff_0%,#dbeafe_40%,#c8dcf8_70%,#1565c0_100%)]';

/** The frame for joining and signing in: the picture on the left, the white card on the right. On a computer it fits the screen. */
export function WelcomeFrame({ title, heading, text, children, wide = false }: { title: string; heading: string; text?: ReactNode; children: ReactNode; wide?: boolean }) {
    const message = (usePage().props as unknown as { flash: { message: string | null } }).flash.message;
    return (
        <div className="min-h-dvh bg-[#e2e8f0] lg:grid lg:place-items-center lg:p-2">
            <Head title={title} />
            <div style={blue} className={`relative isolate flex min-h-dvh flex-col overflow-hidden ${sky} lg:grid lg:min-h-[min(42rem,calc(100dvh-1rem))] lg:w-full lg:items-center lg:rounded-2xl lg:shadow-2xl ${wide ? 'lg:max-w-[84rem] lg:grid-cols-[21rem_1fr] xl:grid-cols-[26rem_1fr]' : 'lg:max-w-[76rem] lg:grid-cols-[1fr_32rem]'}`}>
                <div aria-hidden className="absolute -inset-x-[5%] -bottom-px -z-10 h-28 rounded-t-[55%_5rem] bg-[#1565c0] max-lg:hidden" />
                <div className={`relative flex flex-col px-5 pt-5 pb-14 lg:h-full lg:p-9 ${wide ? 'lg:pr-4' : ''}`}>
                    <img src="/brand/login.webp" alt="" onError={(event) => { event.currentTarget.hidden = true; }} className={`absolute right-0 -z-10 w-[45%] max-w-64 max-lg:top-9 ${wide ? 'lg:hidden' : 'lg:top-[8.5rem] lg:w-[58%] lg:max-w-none'}`} />
                    <a href="/" className="flex w-fit items-center gap-2.5"><span className="grid size-11 place-items-center rounded-control bg-white shadow"><img src="/brand/mark.webp" alt="" width="36" height="32" className="h-7 w-auto" /></span><span><strong className="block leading-tight font-bold text-[#1a3a6e]">Social Real Estate</strong><span className="block text-sm text-[#3f5880]">Smart Solutions. Better Living.</span></span></a>
                    <p className={`mt-4 text-xl leading-tight font-bold text-[#1a2744] max-lg:max-w-[55%] lg:mt-8 lg:text-3xl`}>Manage Properties, Agents &amp; Listings <span className="text-[#1565c0]">Efficiently</span></p>
                    <div className={`max-lg:hidden ${wide ? '' : 'max-w-[50%]'}`}>
                        <p className="mt-2 text-[#3f5880]">A complete real estate management solution to grow your business with ease.</p>
                        <ul className="mt-5 grid gap-3.5 [@media(max-height:40rem)]:hidden">{points.map(([Icon, name, words]) => <li key={name} className="flex gap-3"><span aria-hidden className="grid size-9 shrink-0 place-items-center rounded-pill bg-[#1565c0] text-white shadow"><Icon size={18} /></span><span className="text-sm leading-snug"><strong className="block font-bold text-[#1a2744]">{name}</strong><span className="text-[#3f5880]">{words}</span></span></li>)}</ul>
                    </div>
                </div>
                <main className="relative -mt-7 grow rounded-t-3xl bg-surface px-5 pt-6 pb-28 shadow-xl lg:m-6 lg:ml-0 lg:grow-0 lg:rounded-2xl lg:px-8 lg:py-6 lg:[@media(max-height:44rem)]:my-2.5 lg:[@media(max-height:44rem)]:py-4">
                    <div className="mx-auto w-full max-w-md lg:max-w-none">
                        <div className={`text-center ${wide ? 'lg:flex lg:items-center lg:gap-4 lg:text-left' : ''}`}>
                            <span aria-hidden className="mx-auto mb-1.5 grid size-15 place-items-center rounded-pill border-2 border-[#e0e8ff] bg-white lg:size-13 lg:[@media(max-height:44rem)]:hidden"><img src="/brand/mark.webp" alt="" width="36" height="32" className="h-8 w-auto lg:h-7" /></span>
                            <div className={wide ? 'lg:flex-1' : ''}><h1 className="text-2xl font-bold text-action">{heading}</h1>{text && <p className="mt-0.5 text-ink-soft">{text}</p>}</div>
                        </div>
                        {message && <div className="mt-3"><Notice>{message}</Notice></div>}
                        <div className="mt-4 lg:[@media(max-height:44rem)]:mt-2.5">{children}</div>
                    </div>
                </main>
            </div>
            <AskSre />
        </div>
    );
}

import { Link, router, usePage } from '@inertiajs/react';
import { CircleAlert, CircleCheck, Lightbulb, TriangleAlert } from 'lucide-react';
import { Button, ButtonLink } from './button';
import { Card } from './card';
import { toneSoft, type Tone } from './tone';

export type Sign = { key: string; title: string; words: string; proof: [string, string][]; href: string; action: string; tone: Tone };
const icons = { bad: CircleAlert, warn: TriangleAlert, good: CircleCheck, info: Lightbulb, plain: Lightbulb };

/** What was noticed, why, and the page to check it. Never news without its numbers. */
export function SignLine({ sign }: { sign: Sign }) {
    const Icon = icons[sign.tone];
    return (
        <li className="border-t border-line py-4 first:border-0 first:pt-0 last:pb-0">
            <div className="flex gap-3.5"><span className={`grid size-11 shrink-0 place-items-center rounded-pill ${toneSoft[sign.tone]}`}><Icon size={21} aria-hidden /></span>
                <div className="min-w-0 flex-1 wrap-anywhere"><h3 className="text-lg font-semibold">{sign.title}</h3><p className="text-ink-soft">{sign.words}</p>
                    <dl className="mt-2.5 flex flex-wrap gap-2">{sign.proof.map(([label, value]) => <div key={label + value} className="rounded-control bg-canvas px-3.5 py-1.5"><dt className="text-sm text-ink-soft">{label}</dt><dd className="font-semibold">{value}</dd></div>)}</dl></div></div>
            <div className="mt-3 grid grid-cols-2 gap-2 sm:flex sm:pl-14.5"><ButtonLink href={sign.href} className="px-3 sm:w-44">{sign.action}</ButtonLink><Button look="line" className="px-3 sm:w-28" aria-label={`Not now: ${sign.title}`} onClick={() => router.post('/helper/hide', { key: sign.key }, { preserveScroll: true, preserveState: true })}>Not now</Button></div>
        </li>
    );
}

export function HelperSigns() {
    const { helperSigns } = usePage().props as unknown as { helperSigns?: Sign[] };
    if (!helperSigns || helperSigns.length === 0) return null;
    return <div className="mb-4 lg:mb-5"><Card title="Your helper noticed" action={{ label: 'My helper', href: '/helper' }}><ul>{helperSigns.map((one) => <SignLine key={one.key} sign={one} />)}</ul><Link href="/helper" className="sr-only">See everything</Link></Card></div>;
}

import type { ReactNode } from 'react';
import type { Tone } from '@/ui/tone';

export type Status = 'draft' | 'waiting' | 'more' | 'live' | 'unpaid' | 'off';
export const statusWords: Record<Status, [string, Tone]> = { draft: ['Draft', 'plain'], waiting: ['SRE looks at it', 'info'], more: ['Needs something', 'warn'], live: ['On the site', 'good'], unpaid: ['Hidden, not paid', 'bad'], off: ['Paused', 'plain'] };
export type Shot = { id: number; key: string; room: string; s: string; l: string; isSmall: boolean };
export type Terms = { version: number; points: string[] };
export const dollars = (sum: number) => `$${sum.toLocaleString('en-AU')}`;

/** The purple head of every page of Stays, so nobody mixes it up with homes for sale or rent. */
export function StayHead({ title, children, action }: { title: string; children?: ReactNode; action?: ReactNode }) {
    return (
        <div className="mb-5 flex flex-wrap items-center justify-between gap-4 rounded-2xl bg-[linear-gradient(100deg,#4c1d95,#7c3aed)] px-5 py-5 text-white sm:px-7 sm:py-6">
            <div className="min-w-0"><h1 className="text-2xl font-bold sm:text-3xl">{title}</h1>{children && <p className="mt-1 text-white/90">{children}</p>}</div>
            {action}
        </div>
    );
}

/** The red and purple buttons of Stays. */
export const stayButton = 'bg-stay! hover:bg-stay-dark! min-h-13 rounded-2xl!';

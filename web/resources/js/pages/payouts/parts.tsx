import type { ReactNode } from 'react';
import { formatMoney } from '@/lib/format';
import type { Tone } from '@/ui/tone';

export type Sum = { gross: number; gst: number; held: number; net: number; why: string };
export const stateTone: Record<string, Tone> = { asked: 'info', prepared: 'info', sending: 'info', sent: 'info', paid: 'good', failed: 'bad', cancelled: 'plain', back: 'plain', stuck: 'bad', done: 'good' };

export type Part = { cents: number; words: string; why: string[] };

/** What a payment is for: each invoice, with the type, the level and the percentage. */
export function Purpose({ parts }: { parts: Part[] }) {
    if (parts.length === 0) return null;
    return <details open={parts.length <= 3} className="mt-2 rounded-control border border-line"><summary className="flex min-h-11 cursor-pointer items-center px-3.5 font-medium text-action-dark">What it is for, {parts.length} {parts.length === 1 ? 'line' : 'lines'}</summary><ul className="px-3.5 pb-2">{parts.map((one, at) => <li key={at} className="flex items-start justify-between gap-3 border-t border-line py-2.5"><span className="min-w-0 wrap-anywhere">{one.why.map((why) => <strong key={why} className="block font-semibold">{why}</strong>)}<span className="block text-sm text-ink-soft">{one.words}</span></span><span className="shrink-0 font-semibold">{formatMoney(one.cents)}</span></li>)}</ul></details>;
}

/** What leaves the wallet, and what the bank gets. The end of the sum is the largest number. */
export function SumLines({ sum }: { sum: Omit<Sum, 'why'> }) {
    return <dl className="grid gap-2"><Pair name="From your wallet">{formatMoney(sum.gross)}</Pair>{sum.gst > 0 && <Pair name="GST on top">+{formatMoney(sum.gst)}</Pair>}{sum.held > 0 && <Pair name="Held back for tax">-{formatMoney(sum.held)}</Pair>}<div className="mt-1 flex items-baseline justify-between gap-3 border-t border-line pt-3"><dt className="font-semibold">Your bank gets</dt><dd className="text-2xl font-bold">{formatMoney(sum.net)}</dd></div></dl>;
}

export const Pair = ({ name, children }: { name: string; children: ReactNode }) => <div className="flex justify-between gap-4"><dt className="text-ink-soft">{name}</dt><dd className="text-right font-semibold wrap-anywhere">{children}</dd></div>;

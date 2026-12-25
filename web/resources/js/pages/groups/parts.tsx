import { HeartHandshake } from 'lucide-react';
import { formatMoney } from '@/lib/format';

export type GroupCard = { id: number; name: string; slug: string; suburb: string | null; aim: string | null; goal: number | null; raised: number; picture: string | null; supporters: number };

/** What was raised, and how far the goal is. */
export function Raised({ raised, goal, aim, big = false }: { raised: number; goal: number | null; aim: string | null; big?: boolean }) {
    const part = goal ? Math.min(100, Math.round((Math.max(0, raised) / goal) * 100)) : null;
    return <div><p className={big ? 'text-3xl font-bold sm:text-4xl' : 'text-xl font-bold'}>{formatMoney(raised)} <span className={`font-normal text-ink-soft ${big ? 'text-lg' : 'text-base'}`}>raised{goal ? ` of ${formatMoney(goal)}` : ''}</span></p>{part !== null && <div role="progressbar" aria-label="Part of the goal" aria-valuenow={part} aria-valuemin={0} aria-valuemax={100} className={`mt-2 overflow-hidden rounded-pill bg-line ${big ? 'h-4' : 'h-2.5'}`}><div className="h-full rounded-pill bg-chart-3" style={{ width: `${raised > 0 ? Math.max(2, part) : 0}%` }} /></div>}{aim && <p className="mt-1.5 text-ink-soft">For: {aim}</p>}</div>;
}

export const Cover = ({ picture, name, className = 'aspect-3/2' }: { picture: string | null; name: string; className?: string }) => picture ? <img src={picture} alt={name} loading="lazy" className={`w-full object-cover ${className}`} /> : <div className={`grid place-items-center bg-linear-to-br from-[#cfe3f7] to-[#dff3e8] text-ink-soft ${className}`}><HeartHandshake size={48} aria-hidden /></div>;

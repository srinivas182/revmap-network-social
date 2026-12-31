import { Link } from '@inertiajs/react';
import { Images, Sparkles, Undo2 } from '@/ui/icons';
import { useState } from 'react';
import { Button } from './button';

export type AiOffer = { on: boolean; left: number; costs: Record<string, number> };
const ways = [['tidy', 'Fix spelling'], ['shorter', 'Make shorter'], ['warmer', 'Make warmer'], ['clearer', 'Plain words']] as const;
export type AiWay = (typeof ways)[number][0];
const credits = (count: number) => `${count} ${count === 1 ? 'credit' : 'credits'}`;

/** One place for AI help on any text: draft it, or improve what a person wrote. Nothing is sent or published. */
export function AiTools({ offer, task, hasText, busy, left, draft, seen, improve, undo }: { /** Draft with the photos too. Null while there are none. */ seen?: (() => void) | null; offer: AiOffer; task: string; hasText: boolean; busy: boolean; left: number; draft: () => void; improve: (way: AiWay) => void; undo: (() => void) | null }) {
    const [choosing, setChoosing] = useState(false);
    const draftCost = offer.costs[`${task}-draft`] ?? 0;
    const improveCost = offer.costs[`${task}-improve`] ?? 0;
    if (!offer.on) return hasText ? null : <Button look="line" onClick={draft} busy={busy} busyText="Writing" className="min-h-13 w-full border-action text-action-dark">Start it for me</Button>;
    return (
        <div className="rounded-card border border-line bg-canvas p-3.5">
            <div className="grid gap-2.5 sm:grid-cols-2">
                {hasText && <Button onClick={() => setChoosing(!choosing)} aria-expanded={choosing} busy={busy} busyText="Writing" disabled={left < improveCost} className="min-h-13"><Sparkles size={20} aria-hidden />Improve with AI</Button>}
                {!(busy && hasText) && <Button look={hasText ? 'line' : 'action'} onClick={draft} busy={busy} busyText="Writing" disabled={left < draftCost} className={`min-h-13 ${hasText ? '' : 'sm:col-span-2'}`}>{!hasText && <Sparkles size={20} aria-hidden />}{seen ? (hasText ? 'New draft from details' : 'From details') : hasText ? 'Write a new draft' : 'Draft with AI'}{seen && <span className="font-normal">{credits(draftCost)}</span>}</Button>}
            </div>
            {seen && !busy && <Button look="line" onClick={seen} disabled={left < (offer.costs[`${task}-photos`] ?? 0)} className="mt-2.5 min-h-13 w-full"><Images size={20} aria-hidden />{hasText ? 'New draft from details and photos' : 'From details and photos'}<span className="font-normal">{credits(offer.costs[`${task}-photos`] ?? 0)}</span></Button>}
            {choosing && hasText && !busy && <div className="mt-2.5 flex flex-wrap gap-2">{ways.map(([way, label]) => <Button key={way} look="line" className="rounded-pill px-4" onClick={() => { setChoosing(false); improve(way); }}>{label}</Button>)}</div>}
            <div className="mt-2.5 flex flex-wrap items-center justify-between gap-x-4">
                <p className="text-sm text-ink-soft">{hasText ? `Improve uses ${credits(improveCost)}, a new draft ${draftCost}.` : `Uses ${credits(draftCost)}.`} <span className={left < improveCost ? 'font-semibold text-bad' : ''}>{left} left.</span></p>
                {undo ? <Button look="line" onClick={undo} className="px-3.5"><Undo2 size={18} aria-hidden />Put mine back</Button> : <Link href="/ai-credits" className="inline-flex min-h-11 items-center text-sm font-medium text-action-dark hover:underline">{left < improveCost ? 'Get more credits' : 'My credits'}</Link>}
            </div>
        </div>
    );
}

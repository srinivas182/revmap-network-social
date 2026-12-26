import { useForm } from '@inertiajs/react';
import { useState } from 'react';
import { formatDay } from '@/lib/format';
import { Button } from '@/ui/button';
import { Dialog } from '@/ui/dialog';
import { BadgeCheck, CircleCheck, Clock3, Flag, MessageCircle, Trophy, type LucideIcon } from '@/ui/icons';
import { reviewWords, StarRow } from '@/ui/public/stars';
import { TextArea } from '@/ui/text-area';

export type ReviewCard = { id: number; name: string; how: string; invited: boolean; suburb: string | null; stars: number; good: string[]; words: string | null; on: string; changed: string | null; reply: string | null; repliedOn: string | null };
export type StarNumbers = { average: number | null; count: number; spread: Record<string, number>; good: { label: string; total: number }[]; again: number | null };
export type AgentReviews = StarNumbers & { reviews: { list: ReviewCard[]; more: boolean }; write: { token: string; how: string; done: boolean } | null; mayComplain: boolean; badges: { key: string; label: string; why: string }[] };

const badgeSign: Record<string, LucideIcon> = { licence: BadgeCheck, fast: Clock3, loved: Trophy, listens: MessageCircle };

/** Badges that follow from numbers. A press says how someone gets one. */
export function Badges({ badges }: { badges: AgentReviews['badges'] }) {
    const [open, setOpen] = useState<string | null>(null);
    const why = badges.find((one) => one.key === open)?.why;
    return <div className="mt-2"><ul className="flex flex-wrap gap-2 max-md:justify-center">{badges.map((one) => { const Icon = badgeSign[one.key] ?? BadgeCheck; return <li key={one.key}><button type="button" aria-expanded={open === one.key} onClick={() => setOpen(open === one.key ? null : one.key)} className="inline-flex min-h-11 items-center gap-1.5 rounded-pill bg-good-soft px-3.5 font-medium text-[#0b5c3a] hover:bg-[#cdeedd]"><Icon size={17} aria-hidden />{one.label}</button></li>; })}</ul>{why && <p role="status" className="mt-2 text-ink-soft">{why} Nobody can buy it.</p>}</div>;
}

/** How many people gave each number of stars. */
export function Spread({ spread, count }: { spread: Record<string, number>; count: number }) {
    return <ul className="grid gap-1.5">{[5, 4, 3, 2, 1].map((at) => { const total = spread[at] ?? 0; return <li key={at} className="grid grid-cols-[3.6rem_1fr_2rem] items-center gap-2.5"><span>{at} {at === 1 ? 'star' : 'stars'}</span><span aria-hidden className="h-2.5 overflow-hidden rounded-pill bg-line"><span className="block h-full rounded-pill bg-[#ffc107]" style={{ width: `${count ? (total / count) * 100 : 0}%` }} /></span><span className="text-right font-semibold tabular-nums">{total}</span></li>; })}</ul>;
}

/** The big number, the stars and what they are based on. */
export function Average({ numbers }: { numbers: StarNumbers }) {
    return <div className="flex items-center gap-4"><p className="text-5xl leading-none font-bold tracking-tight">{(numbers.average ?? 0).toFixed(1)}</p><div><StarRow value={numbers.average ?? 0} size={22} /><p className="mt-0.5 text-ink-soft">Based on <strong className="text-ink">{reviewWords(numbers.count)}</strong></p></div></div>;
}

/** One review as everyone reads it. */
export function ReviewView({ one, agent, children }: { one: ReviewCard; agent?: string; children?: React.ReactNode }) {
    return (
        <article>
            <div className="flex flex-wrap items-center justify-between gap-x-4 gap-y-1"><h3 className="text-lg font-semibold">{one.name}</h3><StarRow value={one.stars} /></div>
            <p className="flex flex-wrap items-center gap-x-1.5 text-ink-soft"><CircleCheck size={16} aria-hidden className="text-good" /><span className="font-medium text-good">{one.how}{one.suburb ? ` in ${one.suburb}` : ''}</span><span>· {formatDay(one.on)}{one.changed ? `, changed ${formatDay(one.changed)}` : ''}{one.invited ? ' · The agent asked for it' : ''}</span></p>
            {one.words && <p className="mt-2 whitespace-pre-line wrap-anywhere">{one.words}</p>}
            {one.good.length > 0 && <ul className="mt-2.5 flex flex-wrap gap-2">{one.good.map((label) => <li key={label} className="rounded-pill bg-good-soft px-3 py-1 text-sm font-medium text-[#0b5c3a]">{label}</li>)}</ul>}
            {one.reply && <div className="mt-3 rounded-card border-l-4 border-action bg-canvas px-4 py-3"><p className="font-semibold">{agent ?? 'The agent'} answered</p><p className="mt-0.5 whitespace-pre-line wrap-anywhere">{one.reply}</p></div>}
            {children}
        </article>
    );
}

/** Says to SRE that something is wrong with a review. */
export function Complain({ id, reasons, label = 'Report' }: { id: number; reasons: Record<string, string>; label?: string }) {
    const [open, setOpen] = useState(false);
    const form = useForm({ reason: '', words: '' });
    return (
        <>
            <button type="button" onClick={() => setOpen(true)} className="inline-flex min-h-11 items-center gap-1.5 text-sm font-medium text-ink-soft hover:underline"><Flag size={15} aria-hidden />{label}</button>
            <Dialog title="What is wrong with this review?" open={open} onClose={() => setOpen(false)}>
                <form className="space-y-4" onSubmit={(event) => { event.preventDefault(); form.post(`/reviews/${id}/complain`, { preserveScroll: true, onSuccess: () => setOpen(false) }); }}>
                    <fieldset><legend className="sr-only">What is wrong?</legend><div className="space-y-2">{Object.entries(reasons).map(([key, text]) => <label key={key} className="flex min-h-11 cursor-pointer items-center gap-3 rounded-control border border-line px-3.5 py-2 has-checked:border-action has-checked:bg-action-soft"><input type="radio" name="reason" checked={form.data.reason === key} onChange={() => form.setData('reason', key)} className="size-5 accent-action" />{text}</label>)}</div>{form.errors.reason && <p role="alert" className="mt-1.5 font-medium text-bad">{form.errors.reason}</p>}</fieldset>
                    <TextArea label="Tell us more" rows={3} maxLength={600} value={form.data.words} onChange={(event) => form.setData('words', event.target.value)} error={form.errors.words} />
                    <p className="text-ink-soft">Few stars alone are no reason to take a review off.</p>
                    <Button type="submit" busy={form.processing} className="w-full">Send to SRE</Button>
                </form>
            </Dialog>
        </>
    );
}

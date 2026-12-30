import { Timer } from '@/ui/icons';
import { useEffect, useState, type ReactNode } from 'react';
import { clockShortDay, clockTime } from '@/lib/clock';
import { formatMoney } from '@/lib/format';
import { ButtonLink } from '@/ui/button';
import { Badge, Card } from '@/ui/card';
import type { Tone } from '@/ui/tone';

export type Version = { price: number; deposit: number; depositCents: number; isFixed?: boolean; days: number; conditions: string[]; words: string | null; at: string };
export type Waits = { offers: number; days: number; at?: string; who?: 'offers' | 'buyers' };
export type Activity = { at: string; code: string; price: number | null; isBest: boolean; isMine: boolean };
export type Stage = 'soon' | 'takes' | 'choosing' | 'agreed' | 'done' | 'stopped';
export type Round = { id: number; stage: Stage; startsAt: string | null; endsAt: string; method: string; methodLabel: string; type: 'interest' | 'intent' | 'serious'; typeLabel: string; clock: boolean; label: string | null; waits: Waits | null; takes: boolean; endless: boolean; paused?: number | null; watchOnly: boolean; firm: boolean; depositSum: number | null; isNew: boolean; late: number; early: boolean; mayLower: boolean; mayReturn: boolean; shows: 'none' | 'count' | 'best'; needsId: boolean; terms: { deposit: number; days: number; conditions: string[]; note: string | null } };
export type Home = { id: number; address: string; price: string; link: string; zone: string; host: string; phone: string | null; photo: string | null };
export type Legal = { firm?: string; name?: string; email?: string; phone?: string; address?: string; reference?: string; street?: string; suburb?: string; state?: string; postcode?: string };
/** The conveyancer of one side, in one block. */
export const LegalLines = ({ legal }: { legal: Legal }) => <p className="wrap-anywhere">{[legal.firm, legal.name, legal.phone, legal.email, legal.address, [legal.street, legal.suburb, legal.state, legal.postcode].filter(Boolean).join(', '), legal.reference && `Reference: ${legal.reference}`].filter(Boolean).map((line) => <span key={line} className="block">{line}</span>)}</p>;

export type Common = { round: Round; home: Home; now: string; rules: string[]; conditions: Record<string, string>; others: { count: number | null; best: number | null; firm: number | null; values: number[] | null; clock: boolean } };

export type Buyer = { for: string; first: string; middle: string; last: string; email: string; phone: string; address: string; suburb: string; state: string; postcode: string; company: string; abn: string; docType: string; docNumber: string };
/** The full form of a buyer. */
export type More = { buyers?: Buyer[]; loan?: { needs?: boolean | null; spoke?: boolean | null; sum?: number | null; lender?: string | null; days?: number | null; date?: string | null; broker?: string | null; brokerEmail?: string | null; brokerPhone?: string | null }; deposit?: { sum?: number | null; exchange?: number | null; days?: number | null }; settle?: { day?: string | null; possession?: string | null; flexible?: boolean | null }; texts?: { goods?: string | null; special?: string | null; comments?: string | null } };
export type Progress = 'received' | 'progressed' | 'incomplete' | 'declined';
export const progressTone: Record<Progress, Tone> = { received: 'info', progressed: 'good', incomplete: 'warn', declined: 'plain' };
/** "After 2 offers", "after 4 registered buyers". */
export const waitWords = (one: Waits) => `${one.offers} ${one.who === 'buyers' ? 'registered ' : ''}${one.who === 'buyers' ? (one.offers === 1 ? 'buyer' : 'buyers') : one.offers === 1 ? 'offer' : 'offers'}`;

export const stages: Record<Stage, { label: string; tone: Tone }> = { soon: { label: 'Opens later', tone: 'info' }, takes: { label: 'Takes offers', tone: 'good' }, choosing: { label: 'Seller chooses', tone: 'warn' }, agreed: { label: 'Offer chosen', tone: 'info' }, done: { label: 'Contract signed', tone: 'good' }, stopped: { label: 'Stopped', tone: 'plain' } };
export const when = (iso: string, zone: string) => `${clockShortDay(iso, zone)}, ${clockTime(iso, zone)}`;

/** Milliseconds until the end, by the clock of the server and not of this device. */
export function useLeft(end: string, now: string) {
    const [start] = useState(() => performance.now());
    const [past, setPast] = useState(0);
    useEffect(() => { const timer = setInterval(() => setPast(performance.now() - start), 1000); return () => clearInterval(timer); }, [start]);
    return Math.max(0, new Date(end).getTime() - new Date(now).getTime() - past);
}

export function leftWords(ms: number): string {
    const seconds = Math.floor(ms / 1000);
    const [days, hours, minutes] = [Math.floor(seconds / 86400), Math.floor((seconds % 86400) / 3600), Math.floor((seconds % 3600) / 60)];
    const some = (count: number, word: string) => `${count} ${word}${count === 1 ? '' : 's'}`;
    if (seconds <= 0) return 'Closed';
    // The seconds move, so everyone sees that the clock runs.
    const two = (value: number) => String(value).padStart(2, '0');
    const clock = `${hours > 0 || days > 0 ? `${two(hours)}:` : ''}${two(minutes)}:${two(seconds % 60)}`;
    return days > 0 ? `${some(days, 'day')} ${clock}` : clock;
}

/** The key makes it start again when the server gives a new time. */
export const Countdown = ({ clock = true, waits, label, endless = false, ...props }: { end: string; now: string; zone: string; clock?: boolean; endless?: boolean; waits?: Waits | null; label?: string | null }) => endless ? <div className="rounded-card border border-line bg-surface p-4"><p className="text-lg font-bold">No countdown</p><p className="text-ink-soft">It goes on until the seller has chosen</p></div> : waits ? <div className="flex items-center gap-3 rounded-card border border-line bg-surface p-4"><Timer size={28} aria-hidden className="text-action-dark" /><div><p className="text-lg leading-tight font-bold">The countdown starts after {waitWords(waits)}</p><p className="text-ink-soft">Then it runs for {waits.days} {waits.days === 1 ? 'day' : 'days'}</p></div></div> : !clock ? <div className="rounded-card border border-line bg-surface p-4"><p className="text-ink-soft">{label ?? 'Offers close'}</p><p className="text-xl font-bold">{when(props.end, props.zone)}</p></div> : <Running key={props.end + props.now} label={label} {...props} />;

function Running({ end, now, zone, label }: { end: string; now: string; zone: string; label?: string | null }) {
    const left = useLeft(end, now);
    const soon = left > 0 && left < 3_600_000;
    return <div className={`flex items-center gap-3 rounded-card border p-4 ${soon ? 'border-warn bg-warn-soft' : 'border-line bg-surface'}`}><Timer size={28} aria-hidden className={soon ? 'text-warn' : 'text-action-dark'} /><div><p role="timer" className="text-2xl leading-tight font-bold tabular-nums">{leftWords(left)}</p><p className="text-ink-soft">{left > 0 ? (label ?? 'Offers close') : 'Closed'} {when(end, zone)}</p></div></div>;
}

export const terms = (one: Version, names: Record<string, string>) => [one.isFixed ? `${formatMoney(one.depositCents)} deposit` : `${one.deposit}% deposit (${formatMoney(one.depositCents)})`, `Settles in ${one.days} days`, one.conditions.length === 0 ? 'No conditions' : `Only if: ${one.conditions.map((key) => (names[key] ?? key).toLowerCase()).join(', ')}`];

export const RuleList = ({ rules }: { rules: string[] }) => <ul className="grid gap-2.5">{rules.map((rule) => <li key={rule} className="flex gap-3"><span aria-hidden className="mt-2.5 size-1.5 shrink-0 rounded-pill bg-action" />{rule}</li>)}</ul>;

export type OnPage = { round: number; endsAt: string; now: string; takes: boolean; count: number | null; best: number | null } | null;

/** For the agent and the seller: one step from the home to its offers. */
export const OffersCard = ({ home, offers, zone }: { home: number; offers: OnPage; zone: string }) => <Card title="Offers">{offers === null ? <><p>Choose a day, and buyers offer online. Everyone gets the same rules and the same time.</p><ButtonLink href={`/offers/setup/${home}`} look="line" className="mt-4 w-full">Take offers</ButtonLink></> : <><p>{offers.takes ? 'Closes' : 'Closed'} {when(offers.endsAt, zone)}.</p><ButtonLink href={`/offers/${offers.round}`} className="mt-4 w-full">See the offers</ButtonLink></>}</Card>;

/** Days, hours, minutes and seconds in four boxes, as on the page of the property. */
export function TimeBoxes({ left, note, dark = false }: { left: number; note?: string; dark?: boolean }) {
    const seconds = Math.floor(left / 1000);
    const parts: [number, string][] = [[Math.floor(seconds / 86400), 'Days'], [Math.floor((seconds % 86400) / 3600), 'Hours'], [Math.floor((seconds % 3600) / 60), 'Minutes'], [seconds % 60, 'Seconds']];
    return <div className={`text-center ${dark ? '' : 'rounded-card bg-canvas p-4'}`}><p className={`mb-2 text-sm font-semibold tracking-wide uppercase ${dark ? 'text-white/80' : 'text-ink-soft'}`}>Time remaining</p><p role="timer" aria-label={leftWords(left)} className="flex justify-center gap-2">{parts.map(([value, word]) => <span key={word} aria-hidden className="grid justify-items-center gap-1"><span className={`grid h-13 min-w-13 place-items-center rounded-control px-1.5 text-2xl font-bold tabular-nums ${dark ? 'bg-white/12 text-white' : 'border border-line-strong bg-surface'}`}>{String(value).padStart(2, '0')}</span><span className={`text-xs ${dark ? 'text-white/80' : 'text-ink-soft'}`}>{word}</span></span>)}</p>{note && <p className={`mt-2.5 text-sm font-medium ${dark ? 'text-white/90' : 'text-ink-soft'}`}>{note}</p>}</div>;
}

export type Campaign = { paused?: number | null; /** The seller said yes to an offer. */ chosen?: boolean; isWinner?: boolean; endsAt: string; now: string; zone: string; startsAt: string | null; takes: boolean; endless: boolean; watchOnly: boolean; hasClock: boolean; waits: Waits | null; label: string | null; price?: string; count: number | null; best: number | null; firm: number | null };

/** The large sign of a campaign: the price now, how many buyers, and the time that is left. The same on the page of the property, for the buyer and for the agent. */
export function CampaignSign({ campaign, title = 'Property Offer', children }: { campaign: Campaign; title?: string; children?: ReactNode }) {
    const { endsAt, now, zone, startsAt, takes, endless, watchOnly, hasClock, waits, label, price, count, best, firm, paused = null, chosen = false, isWinner = false } = campaign;
    const left = useLeft(startsAt ?? endsAt, now);
    const facts: [string, string][] = [...(price ? [['Price indication', price] as [string, string]] : []), ...(best !== null || (count !== null && !watchOnly) ? [['Current offer', best !== null ? formatMoney(best) : 'Not shown'] as [string, string]] : []), ...(count !== null ? [['Number of buyers', String(count)] as [string, string]] : []), ...(firm !== null ? [['No conditions', String(firm)] as [string, string]] : [])];
    const isOver = !startsAt && !takes && !watchOnly;
    return (
        <div className="overflow-hidden rounded-card bg-side text-white">
            <p className="w-fit rounded-br-card bg-action px-4 py-2 font-semibold">{title}</p>
            <div className="grid gap-5 p-4 sm:p-5 lg:grid-cols-[1fr_auto] lg:items-center">
                <dl className="grid grid-cols-2 gap-x-4 gap-y-4 text-center sm:grid-cols-[repeat(auto-fit,minmax(8rem,1fr))]">{facts.map(([word, value]) => <div key={word} className="min-w-0"><dt className="text-sm text-white/80">{word}</dt><dd className="text-xl font-bold wrap-anywhere sm:text-2xl">{value}</dd></div>)}</dl>
                <div className="border-t border-white/20 pt-4 lg:border-t-0 lg:border-l lg:pt-0 lg:pl-6">{startsAt ? <TimeBoxes dark left={left} note={`Offers open ${when(startsAt, zone)}`} /> : chosen ? <div className="grid justify-items-center gap-1 text-center"><span className="rounded-pill bg-chart-3 px-3.5 py-1 font-bold">{isWinner ? 'You are the winner' : 'Under offer'}</span><p className="max-w-56 text-sm font-medium text-white/90">{isWinner ? 'The contract comes next' : 'The seller said yes to an offer'}</p></div> : isOver ? <p className="text-center text-lg font-bold">Offers are closed</p> : waits ? <p className="max-w-64 text-center font-semibold">The countdown starts after {waitWords(waits)}, and runs {waits.days} {waits.days === 1 ? 'day' : 'days'}</p> : paused !== null ? <div className="grid justify-items-center gap-2"><TimeBoxes dark left={paused * 1000} note="Paused. You can still offer" /></div> : endless ? <p className="max-w-64 text-center font-semibold">No countdown. It goes on until the seller has chosen</p> : hasClock ? <TimeBoxes dark left={left} note={`${label ?? 'Offers close'} ${when(endsAt, zone)}`} /> : <p className="text-center font-semibold">Takes offers now</p>}</div>
            </div>
            {children && <div className="border-t border-white/20 p-4 sm:px-5">{children}</div>}
        </div>
    );
}

/** What happened, the newest first. Codes in place of names. */
export function LiveSteps({ steps, zone, empty = 'No offer activity yet' }: { steps: Activity[]; zone: string; empty?: string }) {
    const [most, setMost] = useState(10);
    return (
        <div><div className="mb-2 flex items-center justify-between gap-3"><div><p className="font-semibold">Live rank activity</p><p className="text-sm text-ink-soft">Buyer codes only, with the time</p></div><span className="flex items-center gap-1.5 text-sm font-medium text-good"><span aria-hidden className="size-2 rounded-pill bg-chart-3" />Live</span></div>
            {steps.length === 0 ? <p className="border-t border-line py-3 text-ink-soft">{empty}</p> : <ol>{steps.slice(0, most).map((one) => <li key={one.code + one.at} className={`flex flex-wrap items-center gap-x-4 gap-y-1 border-t border-line py-2.5 ${one.isMine ? 'bg-action-soft px-3' : ''}`}><span className="w-36 shrink-0 text-sm text-ink-soft">{when(one.at, zone)}</span><span className="rounded-control bg-canvas px-2.5 py-1 font-semibold tabular-nums">{one.code}</span><strong className="ml-auto">{one.price === null ? 'Amount not shown' : formatMoney(one.price)}</strong>{one.isBest && <Badge tone="good">Highest</Badge>}{one.isMine && <Badge tone="info">My offer</Badge>}</li>)}</ol>}
            {steps.length > most && <button type="button" onClick={() => setMost(most + 20)} className="min-h-11 font-medium text-action-dark hover:underline">View more</button>}</div>
    );
}

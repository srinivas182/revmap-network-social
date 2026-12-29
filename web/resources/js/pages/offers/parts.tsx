import { Timer } from '@/ui/icons';
import { useEffect, useState } from 'react';
import { clockShortDay, clockTime } from '@/lib/clock';
import { formatMoney } from '@/lib/format';
import { ButtonLink } from '@/ui/button';
import { Card } from '@/ui/card';
import type { Tone } from '@/ui/tone';

export type Version = { price: number; deposit: number; depositCents: number; days: number; conditions: string[]; words: string | null; at: string };
export type Stage = 'soon' | 'takes' | 'choosing' | 'agreed' | 'done' | 'stopped';
export type Round = { id: number; stage: Stage; startsAt: string | null; endsAt: string; method: string; methodLabel: string; type: 'interest' | 'intent' | 'serious'; typeLabel: string; clock: boolean; late: number; early: boolean; mayLower: boolean; mayReturn: boolean; shows: 'none' | 'count' | 'best'; needsId: boolean; terms: { deposit: number; days: number; conditions: string[]; note: string | null } };
export type Home = { id: number; address: string; price: string; link: string; zone: string; host: string; phone: string | null; photo: string | null };
export type Legal = { firm?: string; name?: string; email?: string; phone?: string; address?: string; reference?: string };
/** The conveyancer of one side, in one block. */
export const LegalLines = ({ legal }: { legal: Legal }) => <p className="wrap-anywhere">{[legal.firm, legal.name, legal.phone, legal.email, legal.address, legal.reference && `Reference: ${legal.reference}`].filter(Boolean).map((line) => <span key={line} className="block">{line}</span>)}</p>;

export type Common = { round: Round; home: Home; now: string; rules: string[]; conditions: Record<string, string>; others: { count: number | null; best: number | null } };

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
export const Countdown = ({ clock = true, ...props }: { end: string; now: string; zone: string; clock?: boolean }) => !clock ? <div className="rounded-card border border-line bg-surface p-4"><p className="text-ink-soft">Closes</p><p className="text-xl font-bold">{when(props.end, props.zone)}</p></div> : <Running key={props.end + props.now} {...props} />;

function Running({ end, now, zone }: { end: string; now: string; zone: string }) {
    const left = useLeft(end, now);
    const soon = left > 0 && left < 3_600_000;
    return <div className={`flex items-center gap-3 rounded-card border p-4 ${soon ? 'border-warn bg-warn-soft' : 'border-line bg-surface'}`}><Timer size={28} aria-hidden className={soon ? 'text-warn' : 'text-action-dark'} /><div><p role="timer" className="text-2xl leading-tight font-bold tabular-nums">{leftWords(left)}</p><p className="text-ink-soft">{left > 0 ? 'Closes' : 'Closed'} {when(end, zone)}</p></div></div>;
}

export const terms = (one: Version, names: Record<string, string>) => [`${one.deposit}% deposit (${formatMoney(one.depositCents)})`, `Settles in ${one.days} days`, one.conditions.length === 0 ? 'No conditions' : `Only if: ${one.conditions.map((key) => (names[key] ?? key).toLowerCase()).join(', ')}`];

export const RuleList = ({ rules }: { rules: string[] }) => <ul className="grid gap-2.5">{rules.map((rule) => <li key={rule} className="flex gap-3"><span aria-hidden className="mt-2.5 size-1.5 shrink-0 rounded-pill bg-action" />{rule}</li>)}</ul>;

export type OnPage = { round: number; endsAt: string; now: string; takes: boolean; count: number | null; best: number | null } | null;

/** For the agent and the seller: one step from the home to its offers. */
export const OffersCard = ({ home, offers, zone }: { home: number; offers: OnPage; zone: string }) => <Card title="Offers">{offers === null ? <><p>Choose a day, and buyers offer online. Everyone gets the same rules and the same time.</p><ButtonLink href={`/offers/setup/${home}`} look="line" className="mt-4 w-full">Take offers</ButtonLink></> : <><p>{offers.takes ? 'Closes' : 'Closed'} {when(offers.endsAt, zone)}.</p><ButtonLink href={`/offers/${offers.round}`} className="mt-4 w-full">See the offers</ButtonLink></>}</Card>;

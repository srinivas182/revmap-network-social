import { Timer } from 'lucide-react-native';
import { useEffect, useState } from 'react';
import { View } from 'react-native';
import { color, radius } from '@/brand';
import { day, hour } from '@/lib/format';
import type { OfferStage, OfferVersion, Tone } from '@/lib/types';
import { whole } from './gift';
import { Text } from './text';

export const stages: Record<OfferStage, { label: string; tone: Tone }> = { takes: { label: 'Takes offers', tone: 'good' }, choosing: { label: 'Seller chooses', tone: 'warn' }, agreed: { label: 'Offer chosen', tone: 'info' }, done: { label: 'Contract signed', tone: 'good' }, stopped: { label: 'Stopped', tone: 'plain' } };
export const when = (iso: string, zone: string) => `${day(iso, zone)}, ${hour(iso, zone)}`;
export const terms = (one: OfferVersion, names: Record<string, string>) => [`${one.deposit}% deposit (${whole(one.depositCents)})`, `Settles in ${one.days} days`, one.conditions.length === 0 ? 'No conditions' : `Only if: ${one.conditions.map((key) => (names[key] ?? key).toLowerCase()).join(', ')}`];

/** Counts by the clock of the server, so a phone with a wrong time is never too late. */
export function useLeft(end: string, now: string) {
    const [start] = useState(() => Date.now());
    const [past, setPast] = useState(0);
    useEffect(() => { const timer = setInterval(() => setPast(Date.now() - start), 1000); return () => clearInterval(timer); }, [start]);
    return Math.max(0, new Date(end).getTime() - new Date(now).getTime() - past);
}

export function leftWords(ms: number): string {
    const seconds = Math.floor(ms / 1000);
    const [days, hours, minutes] = [Math.floor(seconds / 86400), Math.floor((seconds % 86400) / 3600), Math.floor((seconds % 3600) / 60)];
    const some = (count: number, word: string) => `${count} ${word}${count === 1 ? '' : 's'}`;
    if (seconds <= 0) return 'Closed';
    if (days > 0) return `${some(days, 'day')} ${some(hours, 'hour')}`;
    if (hours > 0) return `${some(hours, 'hour')} ${minutes} min`;
    return `${minutes}:${String(seconds % 60).padStart(2, '0')}`;
}

export const Countdown = (props: { end: string; now: string; zone: string }) => <Running key={props.end + props.now} {...props} />;

function Running({ end, now, zone }: { end: string; now: string; zone: string }) {
    const left = useLeft(end, now);
    const soon = left > 0 && left < 3_600_000;
    return <View style={{ flexDirection: 'row', alignItems: 'center', gap: 13, padding: 16, borderRadius: radius.card, borderWidth: 1, borderColor: soon ? color.warn : color.line, backgroundColor: soon ? color.warnSoft : color.surface }}><Timer size={27} color={soon ? color.warn : color.actionDark} /><View style={{ flex: 1 }}><Text kind="title">{leftWords(left)}</Text><Text tone="inkSoft">{left > 0 ? 'Closes' : 'Closed'} {when(end, zone)}</Text></View></View>;
}

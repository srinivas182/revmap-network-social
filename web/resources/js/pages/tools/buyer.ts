import { useEffect, useState, useSyncExternalStore } from 'react';

export type Who = 'live' | 'first' | 'let';
export type Buyer = { who: Who; part: number };
export type Duty = { sum: number; isMost: boolean; notes: string[]; source: string; checked: string; states: { state: string; sum: number; isMost: boolean }[] };
export const buyers: [Who, string][] = [['live', 'To live in'], ['first', 'My first home'], ['let', 'To rent out']];

const usual: Buyer = { who: 'live', part: 20 };
const place = 'sre-buyer';
let now: Buyer | null = null;
const listeners = new Set<() => void>();

function read(): Buyer {
    if (now) return now;
    try {
        const kept = JSON.parse(localStorage.getItem(place) ?? 'null') as Partial<Buyer> | null;
        now = { who: buyers.some(([key]) => key === kept?.who) ? (kept?.who as Who) : usual.who, part: typeof kept?.part === 'number' && kept.part >= 5 && kept.part <= 60 ? Math.round(kept.part) : usual.part };
    } catch { now = usual; }
    return now;
}

/** How someone buys. They say it once, and every home and every page counts with it. Only this browser knows. */
export function useBuyer(): [Buyer, (change: Partial<Buyer>) => void] {
    const buyer = useSyncExternalStore((tell) => { listeners.add(tell); return () => { listeners.delete(tell); }; }, read, () => usual);
    return [buyer, (change) => {
        now = { ...read(), ...change };
        try { localStorage.setItem(place, JSON.stringify(now)); } catch { /* A private window may not allow it. This page still has it. */ }
        listeners.forEach((tell) => tell());
    }];
}

/** Asks the server once someone stops moving. */
export function useAnswer<Got>(address: string | null): Got | null {
    const [answer, setAnswer] = useState<Got | null>(null);
    useEffect(() => {
        if (address === null) return;
        const stop = new AbortController();
        const timer = setTimeout(() => { fetch(address, { headers: { Accept: 'application/json' }, signal: stop.signal }).then(async (got) => { if (got.ok) setAnswer((await got.json()) as Got); }).catch(() => undefined); }, 180);
        return () => { clearTimeout(timer); stop.abort(); };
    }, [address]);
    return answer;
}

import type { Kept, Mark } from './keep';

export type Item = { question: string; name: string; weight: number; best: string; worst: string; ask: string };
export type Part = { title: string; items: Record<string, Item> };
export type Parts = Record<string, Part>;

export const isOwnRoom = (key: string) => /^room-\d{1,2}$/.test(key);
const roomWords: Omit<Item, 'name' | 'question'> = { weight: 1, best: 'Just what you need', worst: 'Not usable as it is', ask: 'Is this room in the plans, and does it have a permit?' };

/** The things of one part, and among the rooms the ones that this person added. */
export function thingsOf(part: string, parts: Parts, items: Kept['items']): [string, Item][] {
    const own = part === 'rooms' ? Object.entries(items).filter(([key]) => isOwnRoom(key)).map(([key, one]): [string, Item] => [key, { ...roomWords, name: one.name || 'Room', question: `How is the ${(one.name || 'room').toLowerCase()}?` }]) : [];
    return [...Object.entries(parts[part]?.items ?? {}), ...own];
}

const isNumber = (mark: Mark | null | undefined): mark is 1 | 2 | 3 | 4 | 5 => typeof mark === 'number';

/** From 1 to 5. What is hard and expensive to change counts up to three times, as on the server. */
export function scoreOf(things: [string, Item][], items: Kept['items']): number | null {
    let sum = 0;
    let all = 0;
    for (const [key, { weight }] of things) { const mark = items[key]?.mark; if (isNumber(mark)) { sum += mark * weight; all += weight; } }
    return all === 0 ? null : Math.round((sum / all) * 10) / 10;
}

/** What is poor or weak, the hardest to change first. */
export function badOf(things: [string, Item][], items: Kept['items']): [string, Item][] {
    const mark = (key: string) => Number(items[key]?.mark);
    return things.filter(([key]) => isNumber(items[key]?.mark) && mark(key) <= 2).sort(([a, one], [b, two]) => two.weight - one.weight || mark(a) - mark(b));
}

/** In one line what the score says. A serious problem is never hidden in a good number. */
export function inWords(score: number | null, serious: number): string {
    if (score === null) return 'Not looked at yet';
    if (serious > 0) return score >= 3 ? `Nice, but check ${serious === 1 ? 'one thing' : `${serious} things`}` : 'Think twice about this one';
    return ['', 'Not for you', 'A weak match', 'An okay home', 'A good home', 'A great home'][Math.min(5, Math.max(1, Math.round(score)))] ?? '';
}

/** Not every home has one of these. */
export const mayBeMissing = new Set(['trees', 'fences', 'dining', 'bedrooms', 'laundry', 'chimney', 'garden', 'deck', 'pergola', 'garage', 'shed', 'pool', 'parking']);

/** Where to look on a photo of the front: from the left and from the top in percent, and how near. */
const spots: Record<string, [number, number, number]> = {
    noise: [50, 60, 1], light: [45, 25, 1.35], land: [50, 90, 1.35], damp: [35, 78, 1.9], cracks: [45, 45, 1.8], trees: [90, 35, 1.5], parking: [85, 78, 1.6], privacy: [8, 50, 1.6], fences: [20, 72, 1.9], home: [50, 50, 1.1],
    roof: [48, 22, 1.8], gutters: [60, 34, 2], walls: [40, 55, 1.8], floors: [50, 70, 1.6], windows: [60, 50, 2], doors: [50, 62, 2], eaves: [30, 35, 2], chimney: [60, 14, 2], water: [50, 50, 1.2], power: [50, 50, 1.2], warm: [50, 40, 1.2],
    paths: [70, 88, 1.7], garden: [30, 85, 1.5], deck: [45, 66, 1.7], pergola: [65, 55, 1.7], garage: [85, 62, 1.7], shed: [92, 55, 1.6], pool: [50, 88, 1.5], drains: [40, 92, 1.8], next: [95, 45, 1.5], walk: [50, 60, 1],
};
export const spotOf = (key: string): [number, number, number] => spots[key] ?? [50, 50, 1.05];

/** Where two people see it differently: at least two steps apart, the widest first. */
export function apart(things: [string, Item][], items: Kept['items'], theirs: Record<string, number>): { name: string; mine: number; theirs: number }[] {
    return things.flatMap(([key, { name }]) => { const mine = items[key]?.mark; const other = theirs[key]; return isNumber(mine) && other !== undefined && Math.abs(mine - other) >= 2 ? [{ name, mine, theirs: other }] : []; }).sort((a, b) => Math.abs(b.mine - b.theirs) - Math.abs(a.mine - a.theirs));
}

/** What two or more people think together. What only one of them knows still counts. */
export function together(all: (Record<string, number | null> | undefined)[]): Record<string, number | null> {
    const keys = new Set(all.flatMap((one) => Object.keys(one ?? {})));
    return Object.fromEntries([...keys].map((key) => { const some = all.map((one) => one?.[key]).filter((one): one is number => typeof one === 'number'); return [key, some.length === 0 ? null : Math.round((some.reduce((sum, one) => sum + one, 0) / some.length) * 10) / 10]; }));
}

/** How well a home fits, from 0 to 100: what matters most counts four times. Null while nothing of it is known. */
export function fitOf(tastes: Record<string, number | null> | undefined, loved: string[]): number | null {
    let sum = 0;
    let all = 0;
    for (const [key, score] of Object.entries(tastes ?? {})) { if (score === null) continue; const weight = loved.includes(key) ? 4 : 1; sum += score * weight; all += 5 * weight; }
    return all === 0 ? null : Math.round((sum / all) * 100);
}

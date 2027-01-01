import { router } from '@inertiajs/react';
import { useSyncExternalStore } from 'react';
import { Button } from '@/ui/button';
import { say } from '@/ui/toast';
import { House, Plus, X } from '@/ui/icons';
import type { Card } from './types';

export const MOST = 4;
const KEY = 'sre-compare';
type Few = Pick<Card, 'id' | 'address' | 'price' | 'photos'>;
const read = (): Few[] => { try { const all: unknown = JSON.parse(sessionStorage.getItem(KEY) ?? '[]'); return Array.isArray(all) ? (all as Few[]).filter((one) => typeof one?.id === 'number' && Array.isArray(one.photos)).slice(0, MOST) : []; } catch { return []; } };

/** One list for all pages: a card, the tray and the page that compares read the same homes. */
let few: Few[] = [];
let isRead = false;
const ears = new Set<() => void>();
const nothing: Few[] = [];
const put = (next: Few[]) => { few = next; try { sessionStorage.setItem(KEY, JSON.stringify(next)); } catch { /* It then stays on this page only. */ } ears.forEach((one) => one()); };
const listen = (ear: () => void) => { ears.add(ear); return () => { ears.delete(ear); }; };
const now = () => { if (!isRead) { isRead = true; few = read(); } return few; };

/** The homes someone compares stay while they search on. */
export function useCompare() {
    const list = useSyncExternalStore(listen, now, () => nothing);
    return {
        list, clear: () => put([]), drop: (id: number) => put(now().filter((one) => one.id !== id)),
        flip: ({ id, address, price, photos }: Few) => {
            const isIn = now().some((one) => one.id === id);
            if (!isIn && now().length >= MOST) { say(`You compare ${MOST} homes already. Take one away first.`, 'bad'); return; }
            put(isIn ? now().filter((one) => one.id !== id) : [...now(), { id, address, price, photos: photos.slice(0, 1) }]);
        },
    };
}
export const keepCompared = (homes: Few[]) => { isRead = true; put(homes.map(({ id, address, price, photos }) => ({ id, address, price, photos: photos.slice(0, 1) }))); };

/** The tray at the bottom: small photos, how many, and one button. */
export function CompareTray() {
    const { list, drop: onDrop, clear: onClear } = useCompare();
    if (list.length === 0) return null;
    return (
        <section aria-label="Homes to compare" data-dock="always" className="fixed inset-x-0 bottom-0 z-30 rounded-t-2xl border-t-2 border-action bg-surface px-4 py-3 shadow-[0_-6px_20px_#0f1b2d29]">
            <div className="mx-auto flex max-w-[1600px] flex-wrap items-center gap-x-6 gap-y-2.5 pr-16 max-sm:pr-0">
                <ul className="flex gap-3.5 pt-1">{Array.from({ length: MOST }, (_, at) => list[at]).map((one, at) => <li key={one?.id ?? `empty-${at}`} className={one ? 'relative' : 'max-sm:hidden'}>{one ? <><span className="block h-14 w-18 overflow-hidden rounded-control border border-line bg-canvas sm:h-16 sm:w-24">{one.photos[0] ? <img src={one.photos[0]} alt={one.address} className="size-full object-cover" /> : <span className="grid size-full place-items-center text-ink-soft"><House size={20} aria-label={one.address} /></span>}</span><span className="absolute inset-x-0 bottom-0 truncate rounded-b-control bg-ink/75 px-1 text-center text-xs font-semibold text-white">{one.price}</span><button type="button" aria-label={`Take ${one.address} off`} onClick={() => onDrop(one.id)} className="absolute -top-4 -right-4 grid size-11 place-items-center"><span className="grid size-6 place-items-center rounded-pill bg-[#dc3545] text-white"><X size={14} aria-hidden /></span></button></> : <span aria-hidden className="grid h-16 w-24 place-items-center rounded-control border border-dashed border-line-strong text-ink-soft"><Plus size={18} /></span>}</li>)}</ul>
                <p role="status" className="font-medium">{list.length} {list.length === 1 ? 'property' : 'properties'} selected</p>
                <div className="flex gap-2.5 sm:ml-auto"><Button look="line" onClick={onClear}>Clear All</Button><Button disabled={list.length < 2} onClick={() => router.visit(`/search/compare?homes=${list.map((one) => one.id).join(',')}`)}>{list.length < 2 ? 'Choose one more' : `Compare (${list.length})`}</Button></div>
            </div>
        </section>
    );
}

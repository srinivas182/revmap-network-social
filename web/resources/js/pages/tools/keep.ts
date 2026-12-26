import { newKey } from '@/lib/waiting-list';

export type Mark = 'good' | 'okay' | 'bad';
export type Kept = { version: number; items: Record<string, { mark?: Mark | null; note?: string | null }>; stars: number | null; verdict: string | null; price: string | null; words: string | null; is_shown: boolean };
export type Shot = { key: string; home: number; item: string | null; file: Blob };

/** The clock of this phone, always later than the last change. */
export const later = (last: number) => Math.max(Date.now(), last + 1);

const place = (home: number) => `sre-check-${home}`;

/** What was typed and is not with the server yet. A home has thick walls and a weak signal. */
export function readKept(home: number): Kept | null {
    try { return JSON.parse(localStorage.getItem(place(home)) ?? 'null') as Kept | null; } catch { return null; }
}
export function keep(home: number, all: Kept | null) {
    try { if (all === null) localStorage.removeItem(place(home)); else localStorage.setItem(place(home), JSON.stringify(all)); } catch { /* A private window may not allow it. The page still has it. */ }
}

function store<Answer>(mode: IDBTransactionMode, work: (box: IDBObjectStore) => IDBRequest<Answer>): Promise<Answer | null> {
    return new Promise((done) => {
        try {
            const open = indexedDB.open('sre-checks', 1);
            open.onupgradeneeded = () => open.result.createObjectStore('shots', { keyPath: 'key' });
            open.onerror = () => done(null);
            open.onsuccess = () => { const ask = work(open.result.transaction('shots', mode).objectStore('shots')); ask.onsuccess = () => done(ask.result); ask.onerror = () => done(null); };
        } catch { done(null); }
    });
}

/** Photos wait on the phone too, until there is a signal. */
export const shots = {
    add: async (home: number, item: string | null, file: Blob): Promise<Shot> => { const one = { key: newKey(), home, item, file }; await store('readwrite', (box) => box.put(one)); return one; },
    of: async (home: number): Promise<Shot[]> => ((await store('readonly', (box) => box.getAll() as IDBRequest<Shot[]>)) ?? []).filter((one) => one.home === home),
    drop: async (key: string) => { await store('readwrite', (box) => box.delete(key)); },
};

export async function send(address: string, method: 'PUT' | 'POST' | 'DELETE', body?: FormData | object): Promise<number> {
    const token = decodeURIComponent(document.cookie.match(/XSRF-TOKEN=([^;]+)/)?.[1] ?? '');
    const isForm = body instanceof FormData;
    try { return (await fetch(address, { method, headers: { Accept: 'application/json', 'X-XSRF-TOKEN': token, ...(isForm ? {} : { 'Content-Type': 'application/json' }) }, body: body === undefined ? undefined : isForm ? body : JSON.stringify(body) })).status; } catch { return 0; }
}

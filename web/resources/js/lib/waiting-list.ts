/** Keeps what was typed on this phone until the server has it, for doors with a weak signal. */
export type Waiting = { key: string; name: string; phone: string; email: string; people: number; agreed: boolean; at: string };

const place = (visit: number) => `sre-door-${visit}`;

export function readWaiting(visit: number): Waiting[] {
    try { return JSON.parse(localStorage.getItem(place(visit)) ?? '[]') as Waiting[]; } catch { return []; }
}

export function keepWaiting(visit: number, all: Waiting[]) {
    try { if (all.length === 0) localStorage.removeItem(place(visit)); else localStorage.setItem(place(visit), JSON.stringify(all)); } catch { /* A private window may not allow it. The list on the screen still works. */ }
}

export function newKey(): string {
    if (typeof crypto.randomUUID === 'function') return crypto.randomUUID();
    const bytes = crypto.getRandomValues(new Uint8Array(16));
    bytes[6] = ((bytes[6] ?? 0) & 0x0f) | 0x40; bytes[8] = ((bytes[8] ?? 0) & 0x3f) | 0x80;
    const hex = [...bytes].map((one) => one.toString(16).padStart(2, '0')).join('');
    return `${hex.slice(0, 8)}-${hex.slice(8, 12)}-${hex.slice(12, 16)}-${hex.slice(16, 20)}-${hex.slice(20)}`;
}

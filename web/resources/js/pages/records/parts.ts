import { router } from '@inertiajs/react';
import { newKey } from '@/lib/waiting-list';

export type Photo = { id: number; key: string; room: number | null; kind: 'photo' | 'loose' | 'label' | 'receipt'; name: string | null; isPicture: boolean; by: string | null; isNew: boolean; byAi: boolean; at: string };
export type Thing = { id: number; by: string | null; isNew: boolean; room: number | null; name: string; brand: string | null; model: string | null; power: string | null; serial: string | null; paid: string | null; bought_on: string | null; warranty_until: string | null; stays: boolean; notes: string | null; photo_id: number | null; spot_x: number | null; spot_y: number | null; label_id: number | null; receipt_id: number | null };
export type Choices = Record<'floor' | 'walls' | 'ceiling' | 'bench' | 'window_type' | 'window_cover' | 'heating' | 'power' | 'hot_water' | 'thing', string[]>;

export const photoAt = (key: string, isSmall = false) => `/property-card/photos/${key}${isSmall ? '?small=1' : ''}`;

/** What the server answers, or words that say what went wrong. */
export async function ask<Answer>(address: string, method: 'POST' | 'DELETE', body?: FormData): Promise<Answer | string> {
    const token = decodeURIComponent(document.cookie.match(/XSRF-TOKEN=([^;]+)/)?.[1] ?? '');
    try {
        const answer = await fetch(address, { method, headers: { Accept: 'application/json', 'X-XSRF-TOKEN': token }, body });
        if (answer.ok) return (await answer.json()) as Answer;
        if (answer.status === 413) return 'This file is too big.';
        if (answer.status === 429) return 'That was fast. Please wait a minute.';
        return ((await answer.json().catch(() => null)) as { message?: string } | null)?.message || 'That did not work. Please try again.';
    } catch { return 'There is no signal. Please try again.'; }
}

export async function addPhoto(card: number, file: File, room: number | null, kind: Photo['kind'] = 'photo'): Promise<Photo | string> {
    const form = new FormData();
    form.append('key', newKey()); form.append('kind', kind); form.append('photo', file);
    if (room !== null) form.append('room', String(room));
    const answer = await ask<{ photo: Photo }>(`/property-card/${card}/photos`, 'POST', form);
    return typeof answer === 'string' ? answer : answer.photo;
}

export type Kinds = { label: string; items: string[] }[];

/** Sends many photos one by one, so a weak signal loses one and not all of them. Answers with the keys that arrived. */
export async function sendMany(address: string, files: File[], more: Record<string, string>, tell: (words: string) => void): Promise<{ keys: string[]; problem: string | null }> {
    const keys: string[] = [];
    for (const [index, file] of files.entries()) {
        tell(`Sending ${index + 1} of ${files.length}`);
        const key = newKey();
        const form = new FormData();
        form.append('key', key); form.append('photo', file);
        for (const [name, value] of Object.entries(more)) form.append(name, value);
        const answer = await ask(address, 'POST', form);
        if (typeof answer === 'string') return { keys, problem: answer };
        keys.push(key);
    }
    return { keys, problem: null };
}

/** AI finds the room of each photo, eight at a time. */
export async function sortMany(address: string, keys: string[], tell: (words: string) => void): Promise<number> {
    let placed = 0;
    for (let at = 0; at < keys.length; at += 8) {
        tell(`AI finds the rooms: ${Math.min(at + 8, keys.length)} of ${keys.length}`);
        const form = new FormData();
        for (const key of keys.slice(at, at + 8)) form.append('keys[]', key);
        const answer = await ask<{ placed: number }>(address, 'POST', form);
        if (typeof answer === 'string') break;
        placed += answer.placed;
    }
    return placed;
}

/** Saves one change at once, without a button and without moving the page. */
export const save = (address: string, data: Record<string, unknown>, onError?: (errors: Record<string, string>) => void) => router.put(address, data as never, { async: true, preserveScroll: true, preserveState: true, showProgress: false, onError });

/** The owner keeps what a helper added, or removes it. Sizes go back, so the boxes of a room are filled again. */
export const decide = (card: number, keep: boolean, what: 'all' | 'photo' | 'thing' | 'room', id?: number, done?: () => void) => router.post(`/property-card/${card}/news`, { keep, what, id }, { preserveScroll: true, preserveState: what !== 'room', onSuccess: done });

/** How a surface looks, drawn with colours only. */
const looks: [RegExp, string][] = [
    [/engineered stone/i, 'radial-gradient(circle at 25% 30%,#cfd3d8 0 2px,transparent 3px),radial-gradient(circle at 70% 60%,#bfc4cb 0 1.5px,transparent 2.5px),#eef0f2'],
    [/natural stone/i, 'linear-gradient(118deg,transparent 42%,#9aa3ad 43% 45%,transparent 47%),linear-gradient(70deg,transparent 60%,#b6bdc5 61% 62%,transparent 64%),#f1f0ee'],
    [/engineered timber/i, 'repeating-linear-gradient(0deg,#0000 0 13px,#7d5730 13px 14px),linear-gradient(90deg,#d3a56e,#c8965b 45%,#dab07c)'],
    [/stainless/i, 'linear-gradient(135deg,#d9dde1,#aab1b8 45%,#e6e9ec 60%,#b9c0c6)'],
    [/polished concrete|concrete/i, 'radial-gradient(circle at 30% 30%,#b9bcbf,#a3a7ab 60%,#b2b5b8)'],
    [/timber|floorboard|beams/i, 'repeating-linear-gradient(90deg,#0000 0 17px,#5d3c1c 17px 18px),linear-gradient(0deg,#9b6a3a,#b27f4a 55%,#8f5f32)'],
    [/vinyl/i, 'repeating-linear-gradient(0deg,#0000 0 10px,#8d8273 10px 11px),#b9ad9c'],
    [/carpet/i, 'radial-gradient(#a9a49c 1px,transparent 1.4px) 0 0/5px 5px,#c9c4bb'],
    [/half height tile/i, 'linear-gradient(#f3ede2 0 50%,#0000 50%),repeating-linear-gradient(0deg,#0000 0 11px,#aebac4 11px 12px),repeating-linear-gradient(90deg,#dfe7ec 0 17px,#aebac4 17px 18px)'],
    [/polished tile/i, 'linear-gradient(135deg,#fff9 0 30%,#0000 50%),repeating-linear-gradient(0deg,#0000 0 21px,#aab4bd 21px 22px),repeating-linear-gradient(90deg,#dfe5ea 0 21px,#aab4bd 21px 22px)'],
    [/tile/i, 'repeating-linear-gradient(0deg,#0000 0 17px,#98a0a6 17px 18px),repeating-linear-gradient(90deg,#cbd0d3 0 17px,#98a0a6 17px 18px)'],
    [/brick/i, 'repeating-linear-gradient(0deg,#0000 0 11px,#e5d8cc 11px 13px),repeating-linear-gradient(90deg,#a9553b 0 25px,#e5d8cc 25px 27px)'],
    [/panel/i, 'repeating-linear-gradient(90deg,#5f7365 0 10px,#4b5c50 10px 12px)'],
    [/laminate/i, 'linear-gradient(100deg,#d9cdbb,#e6dccd 50%,#d3c6b2)'],
    [/painted/i, 'linear-gradient(135deg,#f7f3ea,#ece6d8)'],
    [/plaster|decorative/i, 'linear-gradient(135deg,#e9e7e3,#d8d5cf)'],
];
export const lookOf = (name: string) => looks.find(([word]) => word.test(name))?.[1] ?? 'linear-gradient(135deg,#dbe6f5,#b9cfec)';

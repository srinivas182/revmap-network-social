import { expect, it } from 'vitest';
import phone from '../../../../mobile/src/lib/puzzle.ts?raw';
import { firstBits, solve } from './puzzle';
import website from './puzzle.ts?raw';

const real = async (text: string) => new DataView(await crypto.subtle.digest('SHA-256', new TextEncoder().encode(text))).getUint32(0);

it('makes the same start as SHA-256', async () => {
    for (const text of ['', 'abc', 'k3J9.0', `${'a'.repeat(32)}.1048576`, 'x'.repeat(55)]) expect(firstBits(text)).toBe(await real(text));
});

it('finds an answer that the server accepts, and does nothing without a sum', async () => {
    const found = await solve({ task: 'abcdefghijklmnopqrstuvwxyzABCDEF', bits: 12 });
    expect((await real(`${found?.task}.${found?.answer}`)) >>> 20).toBe(0);
    expect(await solve(null)).toBeUndefined();
});

it('is the same file in the phone app', () => {
    expect(phone).toBe(website);
});

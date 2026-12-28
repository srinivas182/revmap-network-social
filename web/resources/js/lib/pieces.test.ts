import { afterEach, expect, it, vi } from 'vitest';
import { sendPieces } from './pieces';

afterEach(() => vi.unstubAllGlobals());

it('goes on after a broken line, makes pieces smaller when it must, and trusts what the server has', async () => {
    vi.stubGlobal('document', { cookie: '' });
    const MB = 1024 * 1024;
    let has = MB;
    let broken = 2;
    const sizes: number[] = [];
    vi.stubGlobal('fetch', async (address: string, { body }: { body: Blob }) => {
        if (broken-- > 0) throw new Error('offline');
        if (body.size > 2 * MB) return new Response('', { status: 413 });
        const at = Number(new URL(address, 'http://x').searchParams.get('at'));
        if (at === has) { has += body.size; sizes.push(body.size); }
        return Response.json({ got: has, done: has === 6 * MB });
    });
    const seen: number[] = [];
    const answer = await sendPieces({ file: new Blob([new Uint8Array(6 * MB)]), address: '/x', got: 0, piece: 8 * MB, onGot: (one) => seen.push(one), isStopped: () => false, onWaiting: () => undefined, pause: async () => undefined });
    expect(answer).toBeNull();
    expect(has).toBe(6 * MB);
    expect(sizes.every((one) => one <= 2 * MB)).toBe(true);
    expect(seen.at(-1)).toBe(6 * MB);
});

it('stops when the sign-in has ended', async () => {
    vi.stubGlobal('document', { cookie: '' });
    vi.stubGlobal('fetch', async () => new Response('', { status: 419 }));
    expect(await sendPieces({ file: new Blob(['x']), address: '/x', got: 0, piece: 8, onGot: () => undefined, isStopped: () => false, onWaiting: () => undefined })).toContain('same file');
});

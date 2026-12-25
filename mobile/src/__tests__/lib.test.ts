import { note } from '@/lib/watch';
import { toFilters } from '@/lib/filters';
import { isOlder, Problem, call, toQuery, useToken, whenSignedOut } from '@/lib/api';
import { doorCode, fromOutside, toApp } from '@/lib/links';
import { merge } from '@/lib/chat';
import { phoneName, soon } from '@/lib/say';
import type { Message } from '@/lib/types';

describe('links', () => {
    it.each([
        ['https://socialrealestate.ai/property/12-hill-street-geelong-481', '/home/481'],
        ['/property/481', '/home/481'], ['sre://property/481', '/home/481'], ['sre:///property/481', '/home/481'], ['sre://messages', '/messages'], ['/messages/7', '/talk/7'], ['/leads/9', '/lead/9'],
        [`https://socialrealestate.ai/visit/${'a'.repeat(40)}`, `/visit/${'a'.repeat(40)}`],
        ['/in/abcde12345', '/in/abcde12345'], ['/dashboard', '/today'], ['/my-visits', '/visits'],
        ['/search?market=rent&beds=3', '/?market=rent&beds=3'], ['/wallet/2027-04', '/statement/2027-04'], [`/call/${'a'.repeat(40)}`, `/booked/${'a'.repeat(40)}`], ['/packages', null], ['/admin/roles', null],
        ['https://site.test/early', '/early'],
    ])('%s', (from, to) => expect(toApp(from)).toBe(to));

    it.each([
        ['/leads/9', '/open?to=%2Fleads%2F9'], ['https://socialrealestate.ai/sell/homes/4', '/open?to=%2Fsell%2Fhomes%2F4'], ['sre://offers/3', '/open?to=%2Foffers%2F3'],
        ['/offers', '/offers'], ['/property/481', '/home/481'], ['/packages', null],
    ])('%s asks for the right role first', (from, to) => expect(fromOutside(from)).toBe(to));

    it('reads only a door code of ours', () => {
        expect(doorCode('https://socialrealestate.ai/in/ABCDE12345')).toBe('abcde12345');
        expect(doorCode('https://example.com/menu')).toBeNull();
    });
});

describe('filters', () => {
    it('are the same from a link, a saved search and a screen', () => {
        const filters = toFilters({ market: 'rent', places: 'geelong-3220,belmont-3216', beds: '3', max: '650', visits: '1', junk: 'x' });
        expect(filters).toEqual({ market: 'rent', places: ['geelong-3220', 'belmont-3216'], beds: 3, max: 650, visits: true });
        expect(toFilters(Object.fromEntries(new URLSearchParams(toQuery(filters))))).toEqual(filters);
    });
    it('hold when one is added', () => {
        const priced = toFilters({ market: 'buy', max: 900000 });
        expect(toFilters({ ...priced, beds: 3 })).toEqual({ market: 'buy', max: 900000, beds: 3 });
    });
});

it('knows an app that is too old', () => {
    expect(isOlder('1.0.0', '1.0.1')).toBe(true);
    expect(isOlder('1.10.0', '1.9.9')).toBe(false);
    expect(isOlder('1.2.0', '1.2.0')).toBe(false);
});

it('shows a message once, in order, however often it comes', () => {
    const one = (id: number) => ({ id }) as Message;
    expect(merge([one(1), one(3)], [one(3), one(2)]).map((row) => row.id)).toEqual([1, 2, 3]);
});

it('names a phone in signs the server accepts, and never with nothing', () => {
    expect(phoneName('Sam’s iPhone 📱')).toBe('Sams iPhone');
    expect(phoneName('📱')).toBe('a phone');
    expect(phoneName(null)).toBe('a phone');
});

it('reminds at ten in the morning', () => expect(soon(1, new Date(2026, 11, 31, 18))).toBe('2027-01-01T10:00'));

describe('the server', () => {
    const answers = (status: number, body: unknown) => { global.fetch = jest.fn(async () => ({ ok: status < 400, status, headers: new Headers(), json: async () => body })) as never; };
    it('gives the first line for each field', async () => {
        answers(422, { message: 'No', errors: { email: ['Write your email.', 'x'] } });
        const problem = (await call('/ask/home/1', { method: 'POST', body: {} }).catch((one) => one)) as Problem;
        expect(problem.errors).toEqual({ email: 'Write your email.' });
    });
    it('closes the session when the server no longer knows it', async () => {
        const out = jest.fn(); whenSignedOut(out); useToken('abc'); answers(401, { code: 'signed-out' });
        await call('/me').catch(() => undefined);
        expect(out).toHaveBeenCalledTimes(1);
        useToken(null);
    });
    it('says so in plain words without a signal', async () => {
        global.fetch = jest.fn(async () => { throw new TypeError('Network request failed'); }) as never;
        await expect(call('/start')).rejects.toThrow('No signal now');
    });
    it('never shows the inside of the server', async () => {
        answers(500, { message: 'SQLSTATE[42P01] relation' });
        await expect(call('/homes')).rejects.toThrow('Something went wrong with us');
    });
});

it('notes a fault without the address, and leaves out no signal', () => {
    const error = new TypeError('x is null');
    error.stack = 'TypeError: x is null\n    at draw (https://sre.test/secret/index.bundle:12:9)';
    expect(note(error)).toEqual({ words: 'TypeError: x is null', trace: [expect.stringContaining('app '), 'at draw (index.bundle:12:9)'] });
    expect(note(new Error('No signal now. Check your internet and try again.'))).toBeNull();
});

import { expect, it } from 'vitest';
import { isOurs, lines } from './watch';

it('keeps the place in the code and leaves the address of the person out', () => {
    expect(lines('TypeError: x\n    at draw (https://sre.test/build/assets/map-a1.js:12:9)\n    at https://sre.test/call/abc?name=jo')).toEqual(['at draw (/build/assets/map-a1.js:12:9)']);
});

it('ignores what is not ours', () => {
    expect(isOurs('TypeError: x is null', 'at draw (/build/map.js:1:2)')).toBe(true);
    expect(isOurs('Script error.', undefined)).toBe(false);
    expect(isOurs('TypeError: x', 'at chrome-extension://abc/inject.js:1:2')).toBe(false);
    expect(isOurs('TypeError: Failed to fetch', undefined)).toBe(false);
});

import { describe, expect, it } from 'vitest';
import { niceMax, showLabel, partOf } from './scale';

describe('niceMax', () => {
    it.each([[0, 2], [1, 2], [7, 8], [14, 20], [27, 30], [100, 100], [1284, 1500]])('%d becomes %d', (value, top) => {
        expect(niceMax(value)).toBe(top);
    });
});

describe('showLabel', () => {
    it('keeps the last label and leaves room between the rest', () => {
        const shown = Array.from({ length: 8 }, (_, index) => showLabel(index, 8, 30));
        expect(shown).toEqual([false, true, false, true, false, true, false, true]);
    });
});

it.each([['7 of 13', 7 / 13], ['86%', 0.86], ['1,200 of 2,400', 0.5], ['0%', 0], ['120%', null], ['0 of 0', null], ['$86', null], ['26 Dec', null]])('reads %s as a part', (value, part) => {
    expect(partOf(value)).toBe(part);
});

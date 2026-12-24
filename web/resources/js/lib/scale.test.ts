import { describe, expect, it } from 'vitest';
import { niceMax, showLabel } from './scale';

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

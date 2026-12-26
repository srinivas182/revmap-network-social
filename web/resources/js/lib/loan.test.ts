import { describe, expect, it } from 'vitest';
import { loan } from './loan';

describe('loan', () => {
    it('knows a usual loan', () => {
        const one = loan(600_000, 6, 30);
        expect(Math.round(one.monthly)).toBe(3597);
        expect(Math.round(one.interest / 1000)).toBe(695);
        expect(one.months).toBe(360);
        expect(one.owed).toHaveLength(31);
        expect(one.owed.at(-1)).toBeLessThan(0.01);
    });
    it('ends sooner and costs less with something extra', () => {
        const one = loan(600_000, 6, 30, 500);
        expect(one.months).toBeLessThan(290);
        expect(one.interest).toBeLessThan(530_000);
    });
    it('works without interest, and without a loan', () => {
        expect(loan(120_000, 0, 10).monthly).toBe(1000);
        expect(loan(0, 6, 30)).toEqual({ monthly: 0, interest: 0, months: 0, owed: [0] });
    });
});

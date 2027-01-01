import { describe, expect, it } from 'vitest';
import { addDays, dayWords, firstTaken, hourWords, nextMonth, nightsBetween, spanWords, weeksOf } from './days';

describe('days of a stay', () => {
    it('counts nights over the end of a month and a change of the clock', () => {
        expect(nightsBetween('2027-01-29', '2027-02-02')).toBe(4);
        expect(nightsBetween('2027-04-03', '2027-04-05')).toBe(2);
        expect(addDays('2028-02-28', 1)).toBe('2028-02-29');
    });
    it('says days and hours in words', () => {
        expect(dayWords('2027-01-15')).toBe('Fri 15 Jan');
        expect([hourWords('15:00'), hourWords('10:30'), hourWords('00:00'), hourWords('12:00')]).toEqual(['3 pm', '10.30 am', '12 am', '12 pm']);
    });
    it('says two days together', () => expect([spanWords('2027-01-15', '2027-01-17'), spanWords('2027-01-30', '2027-02-02')]).toEqual(['15 to 17 Jan', '30 Jan to 2 Feb']));
    it('makes weeks that start on Monday', () => {
        const weeks = weeksOf('2027-01');
        expect(weeks[0]).toEqual([null, null, null, null, '2027-01-01', '2027-01-02', '2027-01-03']);
        expect(weeks.at(-1)?.at(-1)).toBe('2027-01-31');
        expect([nextMonth('2027-12'), nextMonth('2027-01', -1)]).toEqual(['2028-01', '2026-12']);
    });
    it('finds the first taken night', () => expect(firstTaken('2027-01-10', new Set(['2027-01-20', '2027-01-09', '2027-01-15']))).toBe('2027-01-15'));
});

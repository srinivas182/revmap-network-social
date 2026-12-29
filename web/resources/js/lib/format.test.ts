import { expect, it } from 'vitest';
import { formatDate, formatDay } from './format';

it('writes a day, and the day of a moment as Melbourne has it', () => {
    expect(formatDate('2027-02-06')).toBe('6 February 2027');
    expect(formatDate('2027-02-06T14:30:00+00:00')).toBe('7 February 2027');
    expect(formatDay('2027-02-06T03:00:00Z')).toBe('6 Feb');
});

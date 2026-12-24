import { expect, it } from 'vitest';
import { clockDate, clockSpan } from './clock';

it('shows a time by the clock of the home', () => {
    expect(clockSpan('2027-02-06T02:00:00Z', '2027-02-06T02:30:00Z', 'Australia/Perth')).toBe('10:00 am to 10:30 am');
    expect(clockSpan('2027-02-06T02:00:00Z', '2027-02-06T02:30:00Z', 'Australia/Melbourne')).toBe('1:00 pm to 1:30 pm');
    expect(clockDate('2027-02-05T14:30:00Z', 'Australia/Melbourne')).toBe('2027-02-06');
});

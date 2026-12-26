import { expect, it } from 'vitest';
import { priceOf, stateOf } from './price';

it('reads the number in the words of a price', () => {
    expect(priceOf('$613,000')).toEqual({ sum: 613000, isExact: true });
    expect(priceOf('$600,000 - $650,000')).toEqual({ sum: 650000, isExact: false });
    expect(priceOf('Offers over $1.25m')).toEqual({ sum: 1250000, isExact: false });
    expect(priceOf('From $750k')).toEqual({ sum: 750000, isExact: false });
    for (const words of ['Contact agent', '$550 per week', 'Auction', '$1 reserve', null]) expect(priceOf(words)).toBeNull();
});

it('finds the state at the end of an address only', () => {
    expect(stateOf('5 Example Road, Lara VIC 3212')).toBe('VIC');
    expect(stateOf('1 WA Street, Lara')).toBeNull();
});

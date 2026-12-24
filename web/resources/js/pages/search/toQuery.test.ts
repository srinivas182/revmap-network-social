import { expect, it } from 'vitest';
import { dollars, landSize, toQuery } from './types';

it('makes a short address and leaves out what was not chosen', () => {
    expect(toQuery({ market: 'buy', places: ['lara-vic-3212', '3220'], types: [], beds: 3, visits: true, unpriced: false }, { page: 2 })).toBe('market=buy&places=lara-vic-3212%2C3220&beds=3&visits=1&page=2');
});

it('writes money and land the short way', () => {
    expect([dollars(850000), dollars(1250000), dollars(650), landSize(612), landSize(80000)]).toEqual(['$850k', '$1.25m', '$650', '612 m²', '8 ha']);
});

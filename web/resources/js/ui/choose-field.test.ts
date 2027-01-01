import { describe, expect, it } from 'vitest';
import { homeChoice } from './choose-field';

describe('a home in a list', () => {
    it('has the street in bold, and the suburb and price below', () => {
        expect(homeChoice(7, '17 Sample Crescent, Highton VIC 3216', '$900,000', '/a.webp')).toEqual({ value: '7', title: '17 Sample Crescent', note: 'Highton VIC 3216 · $900,000', photo: '/a.webp' });
    });
    it('works without a suburb or a price', () => {
        expect(homeChoice('3', 'No address yet')).toMatchObject({ title: 'No address yet', note: '' });
    });
});

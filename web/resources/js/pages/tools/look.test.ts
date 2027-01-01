import { describe, expect, it } from 'vitest';
import { apart, badOf, fitOf, inWords, scoreOf, thingsOf, together, type Parts } from './look';

const thing = (weight: number) => ({ question: '', name: '', weight, best: '', worst: '', ask: '' });
const parts: Parts = { street: { title: 'Street', items: { damp: thing(3), home: thing(1), trees: thing(1) } }, rooms: { title: 'Rooms', items: { hall: thing(1) } } };

describe('looking at a home', () => {
    it('counts what is hard to change more, and leaves out what nobody knows', () => {
        const things = thingsOf('street', parts, {});
        expect(scoreOf(things, { damp: { mark: 1 }, home: { mark: 5 }, trees: { mark: 'none' } })).toBe(2);
        expect(scoreOf(things, { trees: { mark: 'unknown' } })).toBeNull();
    });
    it('puts the expensive problem first', () => {
        expect(badOf(thingsOf('street', parts, {}), { home: { mark: 1 }, damp: { mark: 2 }, trees: { mark: 4 } }).map(([key]) => key)).toEqual(['damp', 'home']);
    });
    it('counts a room that somebody added among the rooms', () => {
        expect(thingsOf('rooms', parts, { 'room-1': { name: 'Sun room', mark: 5 } }).map(([key, one]) => [key, one.question])).toEqual([['hall', ''], ['room-1', 'How is the sun room?']]);
    });
    it('never calls a home good while something serious is wrong', () => {
        expect(inWords(4.4, 1)).toBe('Nice, but check one thing');
        expect(inWords(4.4, 0)).toBe('A good home');
        expect(inWords(null, 0)).toBe('Not looked at yet');
    });
    it('shows where two people do not agree, and what they think together', () => {
        const things = thingsOf('street', parts, {});
        expect(apart(things, { damp: { mark: 5 }, home: { mark: 4 }, trees: { mark: 'unknown' } }, { damp: 2, home: 3, trees: 1 })).toEqual([{ name: '', mine: 5, theirs: 2 }]);
        expect(together([{ sun: 5, quiet: null }, { sun: 2, quiet: 4 }, undefined])).toEqual({ sun: 3.5, quiet: 4 });
    });
    it('lets what matters decide', () => {
        const sunny = { sun: 5, quiet: 2, garden: null };
        const calm = { sun: 2, quiet: 5, garden: null };
        expect(fitOf(sunny, ['sun'])).toBeGreaterThan(fitOf(calm, ['sun']) ?? 0);
        expect(fitOf(calm, ['quiet'])).toBeGreaterThan(fitOf(sunny, ['quiet']) ?? 0);
        expect(fitOf({ sun: null }, ['sun'])).toBeNull();
    });
});

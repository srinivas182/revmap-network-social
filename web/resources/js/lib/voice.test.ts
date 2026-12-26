import { expect, it } from 'vitest';
import { loudness } from './voice';

it('knows a voice from a quiet room', () => {
    expect(loudness([])).toBe(0);
    expect(loudness([0.001, -0.001, 0.002])).toBeLessThan(0.012);
    expect(loudness([0.2, -0.3, 0.25, -0.2])).toBeGreaterThan(0.2);
});

/** The next tidy number at or above the largest value. Its half is tidy too, for the middle line. */
export function niceMax(largest: number): number {
    if (largest <= 2) return 2;
    const power = 10 ** Math.floor(Math.log10(largest));
    const steps = power === 1 ? [2, 4, 6, 8, 10] : power === 10 ? [1, 2, 3, 4, 5, 6, 8, 10] : [1, 1.5, 2, 3, 4, 5, 6, 8, 10];
    return (steps.find((step) => step * power >= largest) ?? 10) * power;
}

/** Shows every nth label so they never touch. Always keeps the last one. */
export const showLabel = (index: number, count: number, slot: number, labelWidth = 58) =>
    (count - 1 - index) % Math.max(1, Math.ceil(labelWidth / slot)) === 0;

/** "7 of 13" and "86%" are parts of a whole, so they can show as a bar. Anything else is not. */
export function partOf(value: string): number | null {
    const of = /^([\d,]+) of ([\d,]+)$/.exec(value);
    const share = /^(\d+(?:\.\d+)?)%$/.exec(value);
    const number = (text: string | undefined) => Number((text ?? '').replaceAll(',', ''));
    const part = of ? number(of[1]) / number(of[2]) : share ? number(share[1]) / 100 : NaN;
    return part >= 0 && part <= 1 ? part : null;
}

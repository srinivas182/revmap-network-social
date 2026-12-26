/** The number in the words of a price. A range counts with its higher end, so nobody plans with too little. */
export function priceOf(words: string | null | undefined): { sum: number; isExact: boolean } | null {
    if (!words || /per week|\bpw\b|weekly|a week/i.test(words)) return null;
    const sums = [...words.matchAll(/\$\s?(\d[\d,]*(?:\.\d+)?)\s*(m(?:il(?:lion)?)?\b|k\b)?/gi)]
        .map(([, number = '', unit = '']) => Math.round(Number(number.replace(/,/g, '')) * (/^m/i.test(unit) ? 1_000_000 : /^k/i.test(unit) ? 1000 : 1)))
        .filter((sum) => sum >= 50_000 && sum <= 100_000_000);
    if (sums.length === 0) return null;
    return { sum: Math.max(...sums), isExact: sums.length === 1 && /^\$[\d,]+$/.test(words.trim()) };
}

export const stateOf = (address: string): string | null => /\b(VIC|NSW|QLD|WA|SA|TAS|ACT|NT)\b(?=\s*\d{4}\s*$)/.exec(address)?.[1] ?? null;

/* Solves the small sum that slows down machines. The same file is on the website and in the app: a test compares them. */
const K = [0x428a2f98, 0x71374491, 0xb5c0fbcf, 0xe9b5dba5, 0x3956c25b, 0x59f111f1, 0x923f82a4, 0xab1c5ed5, 0xd807aa98, 0x12835b01, 0x243185be, 0x550c7dc3, 0x72be5d74, 0x80deb1fe, 0x9bdc06a7, 0xc19bf174, 0xe49b69c1, 0xefbe4786, 0x0fc19dc6, 0x240ca1cc, 0x2de92c6f, 0x4a7484aa, 0x5cb0a9dc, 0x76f988da, 0x983e5152, 0xa831c66d, 0xb00327c8, 0xbf597fc7, 0xc6e00bf3, 0xd5a79147, 0x06ca6351, 0x14292967, 0x27b70a85, 0x2e1b2138, 0x4d2c6dfc, 0x53380d13, 0x650a7354, 0x766a0abb, 0x81c2c92e, 0x92722c85, 0xa2bfe8a1, 0xa81a664b, 0xc24b8b70, 0xc76c51a3, 0xd192e819, 0xd6990624, 0xf40e3585, 0x106aa070, 0x19a4c116, 0x1e376c08, 0x2748774c, 0x34b0bcb5, 0x391c0cb3, 0x4ed8aa4a, 0x5b9cca4f, 0x682e6ff3, 0x748f82ee, 0x78a5636f, 0x84c87814, 0x8cc70208, 0x90befffa, 0xa4506ceb, 0xbef9a3f7, 0xc67178f2];
const words = new Int32Array(64);
const word = (at: number) => words[at] ?? 0;

/** The first 32 bits of SHA-256, for a short text of plain letters. That is all this sum needs. */
export function firstBits(text: string): number {
    words.fill(0, 0, 16);
    for (let at = 0; at < text.length; at++) words[at >> 2] = word(at >> 2) | (text.charCodeAt(at) << (24 - (at % 4) * 8));
    words[text.length >> 2] = word(text.length >> 2) | (0x80 << (24 - (text.length % 4) * 8));
    words[15] = text.length * 8;
    const turn = (value: number, by: number) => (value >>> by) | (value << (32 - by));
    for (let at = 16; at < 64; at++) {
        const a = word(at - 15), b = word(at - 2);
        words[at] = (word(at - 16) + (turn(a, 7) ^ turn(a, 18) ^ (a >>> 3)) + word(at - 7) + (turn(b, 17) ^ turn(b, 19) ^ (b >>> 10))) | 0;
    }
    let a = 0x6a09e667, b = 0xbb67ae85 | 0, c = 0x3c6ef372, d = 0xa54ff53a | 0, e = 0x510e527f, f = 0x9b05688c | 0, g = 0x1f83d9ab, h = 0x5be0cd19;
    for (let at = 0; at < 64; at++) {
        const one = (h + (turn(e, 6) ^ turn(e, 11) ^ turn(e, 25)) + ((e & f) ^ (~e & g)) + (K[at] ?? 0) + word(at)) | 0;
        const two = ((turn(a, 2) ^ turn(a, 13) ^ turn(a, 22)) + ((a & b) ^ (a & c) ^ (b & c))) | 0;
        h = g; g = f; f = e; e = (d + one) | 0; d = c; c = b; b = a; a = (one + two) | 0;
    }
    return (a + 0x6a09e667) >>> 0;
}

export type Puzzle = { task: string; bits: number };

/** Works in small pieces, so the page keeps moving. */
export async function solve(puzzle: Puzzle | null | undefined): Promise<{ task: string; answer: number } | undefined> {
    if (!puzzle) return undefined;
    for (let answer = 0; ; answer++) {
        if (firstBits(`${puzzle.task}.${answer}`) >>> (32 - puzzle.bits) === 0) return { task: puzzle.task, answer };
        if (answer % 1000 === 999) await new Promise((go) => setTimeout(go, 0));
    }
}

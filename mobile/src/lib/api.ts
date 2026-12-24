import Constants from 'expo-constants';

export const site = String((Constants.expoConfig?.extra as { site?: string } | undefined)?.site ?? 'https://socialrealestate.ai');
export const version = Constants.expoConfig?.version ?? '1.0.0';

/** What went wrong, in words for a person. errors has one line for each field of a form. */
export class Problem extends Error {
    constructor(message: string, readonly status: number, readonly code: string | null = null, readonly errors: Record<string, string> = {}) { super(message); }
}

let token: string | null = null;
let onSignedOut: () => void = () => undefined;
export const useToken = (next: string | null) => { token = next; };
export const whenSignedOut = (act: () => void) => { onSignedOut = act; };
export const secret = (): Record<string, string> => (token ? { Authorization: `Bearer ${token}` } : {});

type Way = { method?: 'GET' | 'POST' | 'PUT' | 'DELETE'; body?: object | FormData; headers?: Record<string, string>; seen?: (headers: Headers) => void };
const WAIT = 20_000;

/** One way to the server. It never waits for ever, and always ends in an answer or a Problem. */
export async function call<Answer>(path: string, { method = 'GET', body, headers, seen }: Way = {}): Promise<Answer> {
    const stop = new AbortController();
    const timer = setTimeout(() => stop.abort(), body instanceof FormData ? 90_000 : WAIT);
    let answer: Response;
    try {
        answer = await fetch(`${site}/api/v1${path}`, {
            method, signal: stop.signal,
            headers: { Accept: 'application/json', ...(body && !(body instanceof FormData) ? { 'Content-Type': 'application/json' } : {}), ...secret(), ...headers },
            body: body instanceof FormData ? body : body ? JSON.stringify(body) : undefined,
        });
    } catch {
        throw new Problem('No signal now. Check your internet and try again.', 0);
    } finally {
        clearTimeout(timer);
    }
    seen?.(answer.headers);
    const words = (await answer.json().catch(() => null)) as (Answer & { message?: string; code?: string; errors?: Record<string, string[]> }) | null;
    if (answer.ok && words !== null) return words;
    if (answer.status === 401 && token) onSignedOut();
    throw new Problem(say(answer.status, words?.message), answer.status, words?.code ?? null, Object.fromEntries(Object.entries(words?.errors ?? {}).map(([key, all]) => [key, all[0] ?? ''])));
}

function say(status: number, message?: string): string {
    if (status === 429) return 'That was too fast. Please wait a minute.';
    if (status === 404) return 'This is no longer here.';
    if (status >= 500 || !message) return 'Something went wrong with us. Please try again.';
    return message;
}

/** The same filters always make the same address, as on the website. */
export function toQuery(filters: Record<string, unknown>): string {
    const parts: string[] = [];
    for (const [key, value] of Object.entries(filters)) {
        if (value === undefined || value === null || value === '' || value === false || (Array.isArray(value) && value.length === 0)) continue;
        parts.push(`${encodeURIComponent(key)}=${encodeURIComponent(Array.isArray(value) ? value.join(',') : value === true ? '1' : String(value as string | number))}`);
    }
    return parts.join('&');
}

/** True when this app is older than the oldest one we still allow. */
export function isOlder(mine: string, oldest: string): boolean {
    const [a, b] = [mine, oldest].map((one) => one.split('.').map(Number));
    for (let at = 0; at < 3; at++) { const gap = (a?.[at] ?? 0) - (b?.[at] ?? 0); if (gap !== 0) return gap < 0; }
    return false;
}

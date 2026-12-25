import { router } from '@inertiajs/react';

/** Tells our own monitor that something broke in this browser. No other company hears it, and no personal details are kept. */
const MOST = 5;
const told = new Set<string>();
// Not ours: programs people add to their browser, and a line that was cut.
const NOT_OURS = /extension:\/\/|ResizeObserver loop|Script error\.?$|Load failed|Failed to fetch|NetworkError|AbortError/i;

export function lines(stack: string | undefined): string[] {
    return (stack ?? '').split('\n').map((one) => one.trim().replace(/https?:\/\/[^/\s)]+/g, '')).filter((one) => /:\d+/.test(one)).slice(0, 12).map((one) => one.slice(0, 290));
}

export function isOurs(words: string, stack: string | undefined): boolean {
    return words.trim() !== '' && !NOT_OURS.test(words) && !NOT_OURS.test(stack ?? '');
}

function tell(problem: unknown): void {
    const error = problem instanceof Error ? problem : null;
    const words = String(error ? `${error.name}: ${error.message}` : problem ?? '').slice(0, 490);
    if (told.size >= MOST || told.has(words) || !isOurs(words, error?.stack)) return;
    told.add(words);
    const token = decodeURIComponent(/(?:^|; )XSRF-TOKEN=([^;]+)/.exec(document.cookie)?.[1] ?? '');
    void fetch('/watch', { method: 'POST', keepalive: true, headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-XSRF-TOKEN': token }, body: JSON.stringify({ words, page: window.location.pathname, trace: lines(error?.stack) }) }).catch(() => undefined);
}

export function watch(): void {
    let isOn = false;
    router.on('navigate', (event) => { isOn = event.detail.page.props['watch'] === true; });
    try { isOn = (JSON.parse(document.querySelector('script[data-page]')?.textContent ?? '{}') as { props?: { watch?: boolean } }).props?.watch === true; } catch { isOn = false; }
    window.addEventListener('error', (event) => { if (isOn) tell(event.error ?? event.message); });
    window.addEventListener('unhandledrejection', (event) => { if (isOn) tell(event.reason); });
}

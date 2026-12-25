import { Platform } from 'react-native';
import { call, version } from './api';

/** Tells our own monitor that something broke on this phone. No other company hears it, and no personal details are kept. */
type Handler = (error: unknown, fatal?: boolean) => void;
type Utils = { getGlobalHandler: () => Handler; setGlobalHandler: (next: Handler) => void };
const told = new Set<string>();

export function note(error: unknown): { words: string; trace: string[] } | null {
    const words = (error instanceof Error ? `${error.name}: ${error.message}` : String(error ?? '')).trim().slice(0, 440);
    // No signal is nobody's fault, and a Problem already told the person what to do.
    if (!words || /No signal now|Network request failed|AbortError/i.test(words)) return null;
    const trace = (error instanceof Error ? error.stack ?? '' : '').split('\n').map((one) => one.trim().replace(/(?:https?|file):\/\/\S*\//g, '')).filter((one) => /:\d+/.test(one)).slice(0, 11).map((one) => one.slice(0, 290));
    return { words, trace: [`${Platform.OS}, app ${version}`, ...trace] };
}

export function tell(error: unknown): void {
    const found = note(error);
    if (!found || told.size >= 5 || told.has(found.words)) return;
    told.add(found.words);
    call('/watch', { method: 'POST', body: found }).catch(() => undefined);
}

export function watch(): void {
    const utils = (globalThis as { ErrorUtils?: Utils }).ErrorUtils;
    if (!utils) return;
    const before = utils.getGlobalHandler();
    utils.setGlobalHandler((error, fatal) => { tell(error); before(error, fatal); });
}

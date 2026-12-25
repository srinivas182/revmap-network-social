import { fromOutside } from '@/lib/links';

/** A link to the website that opens the app lands on the right screen. */
export function redirectSystemPath({ path }: { path: string; initial: boolean }): string {
    try { return fromOutside(path) ?? '/'; } catch { return '/'; }
}

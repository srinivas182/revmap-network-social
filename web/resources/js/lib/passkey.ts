import { Passkeys, ServerError } from '@laravel/passkeys';
import { useSyncExternalStore } from 'react';

const never = () => () => undefined;

/** False on the server and on the first paint, then what this browser can do. */
export const usePasskeySupport = () => useSyncExternalStore(never, () => Passkeys.isSupported(), () => false);

/** A name the person will recognise later, such as "iPhone". */
export function deviceName(agent: string): string {
    const names = ['iPhone', 'iPad', 'Android', 'Windows', 'Macintosh', 'CrOS', 'Linux'];
    const found = names.find((name) => agent.includes(name));
    return found === 'Macintosh' ? 'Mac' : found === 'CrOS' ? 'Chromebook' : found ?? 'My device';
}

/** Returns null when it worked, or words to show. */
export async function addPasskey(): Promise<string | null> {
    try {
        await Passkeys.register({ name: deviceName(navigator.userAgent) });
        return null;
    } catch (error) {
        return error instanceof ServerError && error.status === 423 ? 'Please confirm it is you first.' : 'That did not work. Your device may not support it, or it was cancelled.';
    }
}

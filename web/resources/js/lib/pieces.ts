const token = () => decodeURIComponent(document.cookie.match(/XSRF-TOKEN=([^;]+)/)?.[1] ?? '');
const wait = (seconds: number) => new Promise((ready) => setTimeout(ready, seconds * 1000));

export type Piece = { file: Blob; address: string; got: number; piece: number; onGot: (got: number) => void; isStopped: () => boolean; onWaiting: (waits: boolean) => void; pause?: (seconds: number) => Promise<unknown> };

/**
 * Sends a big file in pieces. A line that breaks is tried again, also after a longer time, and each answer says how much
 * the server really has. Gives back null when all of it is there, or in words what is wrong.
 */
export async function sendPieces({ file, address, got, piece, onGot, isStopped, onWaiting, pause = wait }: Piece): Promise<string | null> {
    let at = got;
    let size = piece;
    let tries = 0;
    while (!isStopped()) {
        const answer = await fetch(`${address}?at=${at}`, { method: 'PUT', headers: { Accept: 'application/json', 'Content-Type': 'application/octet-stream', 'X-XSRF-TOKEN': token() }, body: file.slice(at, at + size) }).catch(() => null);
        if (answer?.ok) {
            const said = (await answer.json().catch(() => null)) as { got: number; done: boolean } | null;
            if (said) {
                tries = said.got > at ? 0 : tries + 1;
                at = said.got;
                onWaiting(false);
                onGot(at);
                if (said.done) return null;
                if (tries > 5) return 'The server does not take the next piece. Please try again later.';
                continue;
            }
        }
        // A door on the way may allow smaller pieces only.
        if (answer?.status === 413 && size > 512 * 1024) { size = Math.floor(size / 2); continue; }
        if (answer && [401, 403, 404, 419, 422].includes(answer.status)) return 'Your sign-in has ended, or this upload was stopped. Load the page again and choose the same file: it goes on where it stopped.';
        if (++tries > 40) return 'There is no connection. Choose the same file again later: it goes on where it stopped.';
        onWaiting(true);
        await pause(answer?.status === 429 ? 20 : Math.min(30, 2 * tries));
    }
    return null;
}

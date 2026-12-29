import { router } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { Button } from '@/ui/button';
import { Notice } from '@/ui/card';
import { Dialog } from '@/ui/dialog';
import { ProofWays, type Ways } from '@/ui/proof-ways';

/** Asks once more who it is, in a window over the page. What was typed stays where it is. */
export function IsItYou() {
    const [ways, setWays] = useState<Ways | null>(null);
    const [done, setDone] = useState(false);
    useEffect(() => router.on('before', (event) => { event.detail.visit.headers['X-Ask-Here'] = '1'; }), []);
    useEffect(() => router.on('error', (event) => {
        if (!event.detail.errors.is_it_you) return;
        void fetch('/account/confirm', { headers: { Accept: 'application/json' } }).then((answer) => (answer.ok ? (answer.json() as Promise<Ways>) : null)).catch(() => null).then((found) => {
            if (!found) { router.visit('/account/confirm'); return; }
            setDone(false);
            setWays(found);
        });
    }), []);
    const close = () => setWays(null);
    return (
        <Dialog title="Confirm it is you" open={ways !== null} onClose={close}>
            {ways && (done
                ? <div className="space-y-4"><Notice tone="good">Thank you, it is you. What you typed is still here. Now press the button on the page once more.</Notice><Button className="min-h-13 w-full" onClick={close}>Back to the page</Button></div>
                : <><p className="mb-4">We ask this before money, bank details and changes to your sign-in. What you typed stays on the page.</p><ProofWays {...ways} onDone={() => setDone(true)} /></>)}
        </Dialog>
    );
}

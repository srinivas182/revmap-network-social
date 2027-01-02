import { useEffect, useState } from 'react';
import { ButtonLink } from '@/ui/button';
import { Dialog } from '@/ui/dialog';
import { CircleCheck } from '@/ui/icons';

export type Live = { id: number; title: string; words: string; link: string };

/** Going back in the browser brings the old page with its message. This window opens once for each payment. */
function isNew(id: number): boolean {
    try {
        const seen = (window.sessionStorage.getItem('live') ?? '').split(',');
        if (seen.includes(String(id))) return false;
        window.sessionStorage.setItem('live', [...seen.slice(-20), id].join(','));
    } catch { /* No storage: then it can come twice. */ }
    return true;
}

/** Right after paying: the home is on the site, and the two things that somebody wants to see now (Wes, 31 December 2026). */
export function LiveDialog({ live }: { live: Live }) {
    const [open, setOpen] = useState(false);
    useEffect(() => { const timer = setTimeout(() => { if (isNew(live.id)) setOpen(true); }, 0); return () => clearTimeout(timer); }, [live.id]);
    // Chrome and Safari keep the whole page when you leave it, with the window still open. Back must not show it again.
    useEffect(() => {
        const shut = () => setOpen(false);
        const back = (event: PageTransitionEvent) => { if (event.persisted) shut(); };
        window.addEventListener('pagehide', shut);
        window.addEventListener('pageshow', back);
        return () => { window.removeEventListener('pagehide', shut); window.removeEventListener('pageshow', back); };
    }, []);
    return (
        <Dialog title={live.title} open={open} onClose={() => setOpen(false)}>
            <div className="text-center"><CircleCheck size={60} aria-hidden className="mx-auto text-good" /><p className="mt-3 text-lg">{live.words}</p></div>
            <div className="mt-6 grid gap-2.5 sm:grid-cols-2"><ButtonLink plain={live.link.startsWith('/property')} href={live.link}>View listing</ButtonLink><ButtonLink look="line" href={`/billing/${live.id}`}>View invoice</ButtonLink></div>
        </Dialog>
    );
}

import { useState } from 'react';
import { ButtonLink } from '@/ui/button';
import { Dialog } from '@/ui/dialog';
import { CircleCheck } from '@/ui/icons';

export type Live = { title: string; words: string; link: string };

/** Right after paying: the home is on the site, and the two things that somebody wants to see now (Wes, 31 December 2026). */
export function LiveDialog({ live }: { live: Live }) {
    const [open, setOpen] = useState(true);
    return (
        <Dialog title={live.title} open={open} onClose={() => setOpen(false)}>
            <div className="text-center"><CircleCheck size={60} aria-hidden className="mx-auto text-good" /><p className="mt-3 text-lg">{live.words}</p></div>
            <div className="mt-6 grid gap-2.5 sm:grid-cols-2"><ButtonLink plain={live.link.startsWith('/property')} href={live.link}>View listing</ButtonLink><ButtonLink look="line" href="/billing">View invoice</ButtonLink></div>
        </Dialog>
    );
}

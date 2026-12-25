import { router, usePage } from '@inertiajs/react';
import { Award } from 'lucide-react';
import { useState } from 'react';
import { formatDate } from '@/lib/format';
import { postJson } from '@/lib/post-json';
import { Button } from '@/ui/button';
import { Dialog } from '@/ui/dialog';
import { Ways } from '@/ui/public/share-dialog';

export type Thank = { id: number; token: string; credits: number; message: string; on: string; wall: 'ask' | 'yes' | 'no'; name: string | null; full: string; short: string };
export const creditWords = (credits: number) => `${credits} AI ${credits === 1 ? 'credit' : 'credits'}`;

/** The pop-up in the back office. It comes once, and the choice about the wall can wait. */
export function ThanksDialog({ fresh }: { fresh: Thank | null }) {
    // Once they answer, the server sends no thank-you any more. This one stays until they close it.
    const [kept, setKept] = useState<Thank | null>(fresh);
    if (fresh && fresh.id !== kept?.id) setKept(fresh);
    return kept && <Thanked key={kept.id} one={kept} />;
}

function Thanked({ one }: { one: Thank }) {
    const [open, setOpen] = useState(true);
    const [shown, setShown] = useState(false);
    const wall = (usePage().props as unknown as { wall: boolean }).wall;
    const close = () => { setOpen(false); void postJson(`/ideas/thanks/${one.id}/seen`); };
    return (
        <Dialog title={shown ? 'Share it' : `Congratulations, ${one.full.split(' ')[0]}`} open={open} onClose={close}>
            {shown ? <Ways path={`/thanks/${one.token}`} title={`${one.name ?? one.full} helped make Social Real Estate better`} /> : <>
                <Badge credits={one.credits} />
                <p className="mt-4 text-center text-xl font-semibold">{one.message}</p>
                <p className="mt-1 text-center text-ink-soft">What you told us is live since {formatDate(one.on)}.</p>
                {!wall ? <Button className="mt-5 w-full" onClick={close}>Close</Button> : <WallChoice one={one} later={close} done={(yes) => (yes ? setShown(true) : setOpen(false))} />}
            </>}
        </Dialog>
    );
}

export function Badge({ credits }: { credits: number }) {
    return <div className="text-center"><span aria-hidden className="mx-auto grid size-20 place-items-center rounded-pill bg-warn-soft text-warn"><Award size={42} /></span>{credits > 0 && <p className="mt-3 text-lg font-bold text-good">+{creditWords(credits)}</p>}</div>;
}

/** Nobody is on the wall before they say yes, and they choose how their name looks. */
export function WallChoice({ one, later, done }: { one: Thank; later?: () => void; done?: (yes: boolean) => void }) {
    const [full, setFull] = useState(true);
    const say = (yes: boolean) => router.post(`/ideas/thanks/${one.id}/wall`, { yes, full }, { preserveScroll: true, preserveState: true, onSuccess: () => done?.(yes) });
    return (
        <div className="mt-5 rounded-card bg-canvas p-4">
            <p className="font-semibold">May we put your name on our Recognition wall?</p>
            <p className="mt-0.5 text-ink-soft">Everyone can see it. We never say what your idea was.</p>
            {one.full !== one.short && <div role="group" aria-label="Your name" className="mt-3 grid grid-cols-2 gap-2">{([[true, one.full], [false, one.short]] as const).map(([key, name]) => <button key={name} type="button" aria-pressed={full === key} onClick={() => setFull(key)} className={`min-h-11 rounded-control border px-2 font-medium ${full === key ? 'border-action bg-action-soft text-action-dark' : 'border-line-strong bg-surface hover:bg-canvas'}`}>{name}</button>)}</div>}
            <div className="mt-3 grid grid-cols-2 gap-2"><Button look="line" className="bg-surface" onClick={() => say(false)}>No, thank you</Button><Button onClick={() => say(true)}>Yes, show it</Button></div>
            {later && <button type="button" onClick={later} className="mt-1 min-h-11 w-full font-medium text-action-dark hover:underline">I decide later</button>}
        </div>
    );
}

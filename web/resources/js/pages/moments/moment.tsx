import { router } from '@inertiajs/react';
import { useState } from 'react';
import { postJson } from '@/lib/post-json';
import { PostKit } from '@/pages/sharing/post-kit';
import { Button } from '@/ui/button';
import { Dialog } from '@/ui/dialog';

export type Moment = { id: number; kind: string; tag: string; title: string; words: string; path: string; address: { may: boolean | null; asks: string | null } | null; isShared: boolean; at: string; photo: string };

/** The pop-up in the back office. Each moment comes once, and nothing goes out by itself. */
export function MomentDialog({ fresh }: { fresh: Moment | null }) {
    const [kept, setKept] = useState<Moment | null>(fresh);
    // The same moment after an answer about the address, or a newer one.
    if (fresh && fresh !== kept && (fresh.id !== kept?.id || fresh.address?.may !== kept.address?.may)) setKept(fresh);
    return kept && <Told key={kept.id} one={kept} />;
}

function Told({ one }: { one: Moment }) {
    const [open, setOpen] = useState(true);
    const [sharing, setSharing] = useState(false);
    const close = () => { setOpen(false); void postJson(`/moments/${one.id}/seen`); };
    return (
        <Dialog title={sharing ? 'Share it' : one.title} open={open} onClose={close}>
            {sharing ? <MomentKit one={one} /> : (
                <div className="max-h-[78dvh] overflow-y-auto">
                    <img src={one.photo} alt="" className="mx-auto max-h-80 rounded-card border border-line bg-canvas" />
                    <p className="mt-4 text-center text-lg">{one.words}</p>
                    <AddressChoice one={one} />
                    <div className="mt-5 grid grid-cols-2 gap-2.5"><Button look="line" onClick={close}>Close</Button><Button onClick={() => setSharing(true)}>Share it</Button></div>
                </div>
            )}
        </Dialog>
    );
}

export const MomentKit = ({ one }: { one: Moment }) => <PostKit key={`${one.id}${one.address?.may}`} src={`/moments/${one.id}/kit`} reel={`/moments/${one.id}/reel`} name={`moment-${one.id}`} />;

/** Until the seller says yes, every card of this home says only the suburb. */
export function AddressChoice({ one }: { one: Moment }) {
    if (!one.address?.asks) return null;
    const say = (may: boolean) => router.post(`/moments/${one.id}/address`, { may }, { preserveScroll: true, preserveState: true });
    const may = one.address.may;
    return (
        <div className="mt-4 rounded-card bg-canvas p-4">
            <p className="font-semibold">{one.address.asks === 'seller' ? 'May the cards show your full address?' : 'Did the seller agree to show the full address?'}</p>
            <p className="mt-0.5 text-ink-soft">Without a yes they show only the suburb. This is for every card of this home.</p>
            <div role="group" aria-label="Full address" className="mt-3 grid grid-cols-2 gap-2">{([[false, 'Only the suburb'], [true, 'Full address']] as const).map(([key, label]) => <button key={label} type="button" aria-pressed={(may ?? false) === key} onClick={() => say(key)} className={`min-h-11 rounded-control border px-2 font-medium ${(may ?? false) === key ? 'border-action bg-action-soft text-action-dark' : 'border-line-strong bg-surface hover:bg-canvas'}`}>{label}</button>)}</div>
        </div>
    );
}

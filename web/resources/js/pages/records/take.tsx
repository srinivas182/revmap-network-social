import { Head, router } from '@inertiajs/react';
import { useState } from 'react';
import { Button } from '@/ui/button';
import { Dialog } from '@/ui/dialog';
import { Camera, House, Lock } from '@/ui/icons';
import { TextButton } from '@/ui/text-button';

type Props = { token: string; isMine: boolean; me: string; from: string; isAgent: boolean; rooms: number; photos: number; address: string | null };

/** The owner sees who made the card for them, and takes it or not. */
export default function TakeCard({ token, isMine, me, from, isAgent, rooms, photos, address }: Props) {
    const [going, setGoing] = useState(false);
    const [busy, setBusy] = useState(false);
    const say = (yes: boolean) => { setBusy(true); router.post(`/property-card/${isAgent ? 'take' : 'soldly'}/${token}`, { yes }, { onFinish: () => setBusy(false) }); };
    return (
        <div className="mx-auto max-w-xl">
            <Head title="Your Property Card" />
            <section className="overflow-hidden rounded-3xl bg-surface shadow-sm ring-1 ring-line">
                <div className="bg-linear-to-br from-[#1b3f6e] to-[#0b6cf0] px-6 py-9 text-center text-white"><House size={64} aria-hidden className="mx-auto opacity-85" /><h1 className="mt-3 text-3xl leading-tight font-bold">{address ?? 'A Property Card'}</h1><p className="mt-2 inline-flex items-center gap-2 text-lg"><Camera size={19} aria-hidden />{rooms} rooms, {photos} {photos === 1 ? 'photo' : 'photos'}</p></div>
                <div className="p-6">{isMine ? <>
                    <p className="text-lg">{isAgent ? <><strong>{from}</strong> started this card for you. With your yes it is yours alone: {from.split(' ')[0]} cannot open it any more.</> : <>You sent this card from <strong>Soldly</strong>. Take it, and it is here for you.</>}</p>
                    <ul className="mt-4 list-disc space-y-1.5 pl-5"><li>It is free, and only you see it.</li><li>Use it for your insurer, or when you sell one day.</li>{isAgent && <li>{from} stands there as your agent. You can change that at any time.</li>}</ul>
                    <Button busy={busy} className="mt-6 min-h-14 w-full rounded-2xl text-lg" onClick={() => say(true)}>Yes, this is my home</Button><p className="mt-3 text-center"><TextButton className="text-bad" onClick={() => setGoing(true)}>No, delete it</TextButton></p>
                </> : <><p className="text-lg font-semibold">This card is for another email.</p><p className="mt-2">You are signed in as {me}. Sign in with the email that got the link, and open it again.</p><Button look="line" className="mt-5 w-full" onClick={() => router.post('/logout')}>Sign out</Button></>}
                    <p className="mt-4 flex items-center justify-center gap-2 text-sm text-ink-soft"><Lock size={15} aria-hidden />Photos, prices and serial numbers are kept encrypted.</p></div>
            </section>
            <Dialog title="Delete this card?" open={going} onClose={() => setGoing(false)}><p>All photos and rooms in it are deleted here. {isAgent ? `${from} hears that you do not want it.` : 'Soldly still has its own.'}</p><div className="mt-5 grid grid-cols-2 gap-2.5"><Button look="line" onClick={() => setGoing(false)}>Go back</Button><Button look="danger" busy={busy} onClick={() => say(false)}>Delete it</Button></div></Dialog>
        </div>
    );
}

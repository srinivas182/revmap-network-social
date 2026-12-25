import { Head, Link, router } from '@inertiajs/react';
import { Share2 } from 'lucide-react';
import { useState } from 'react';
import { formatDay } from '@/lib/format';
import { Button, ButtonLink } from '@/ui/button';
import { Card, Empty, PageTitle } from '@/ui/card';
import { Dialog } from '@/ui/dialog';
import { AddressChoice, MomentKit, type Moment } from './moment';

type Kind = { key: string; label: string; on: boolean };

export default function Moments({ moments, kinds }: { moments: Moment[]; kinds: Kind[] }) {
    const [open, setOpen] = useState<number | null>(null);
    const [choosing, setChoosing] = useState(false);
    const one = moments.find((some) => some.id === open);
    return (
        <>
            <Head title="Moments" />
            <PageTitle title="Moments" actions={<Button look="line" className="bg-surface" onClick={() => setChoosing(true)}>Choose what I hear</Button>}>Good news worth sharing, with a picture, a reel and words. Nothing is posted by itself.</PageTitle>
            {moments.length === 0 ? <Card><Empty title="Nothing yet">When something good happens, such as a sale or a first open home, it comes here.</Empty><div className="flex justify-center pb-3"><ButtonLink href="/dashboard" look="line">Back to my dashboard</ButtonLink></div></Card> : (
                <ul className="grid gap-4 sm:grid-cols-2 lg:gap-5 xl:grid-cols-3">{moments.map((some) => (
                    <li key={some.id} className="flex flex-col overflow-hidden rounded-card border border-line bg-surface">
                        <Link href={some.path} aria-label={`See the page: ${some.title}`}><img src={some.photo} alt="" loading="lazy" className="aspect-square w-full border-b border-line bg-canvas object-cover" /></Link>
                        <div className="flex flex-1 flex-col p-4"><h2 className="text-lg leading-tight font-semibold">{some.title}</h2><p className="mt-1 text-ink-soft">{some.words}</p><p className="mt-1 flex-1 text-sm text-ink-soft">{formatDay(some.at.slice(0, 10))}</p><Button className="mt-3.5 w-full" aria-label={`Share: ${some.title}`} onClick={() => setOpen(some.id)}><Share2 size={18} aria-hidden />Share it</Button></div>
                    </li>
                ))}</ul>
            )}
            <Dialog title="Share it" open={one !== undefined} onClose={() => setOpen(null)}>{one && <div className="max-h-[80dvh] overflow-y-auto"><MomentKit one={one} /><AddressChoice one={one} /></div>}</Dialog>
            <Dialog title="Choose what I hear" open={choosing} onClose={() => setChoosing(false)}>{choosing && <Choose kinds={kinds} done={() => setChoosing(false)} />}</Dialog>
        </>
    );
}

function Choose({ kinds, done }: { kinds: Kind[]; done: () => void }) {
    const [off, setOff] = useState(() => kinds.filter((one) => !one.on).map((one) => one.key));
    const [busy, setBusy] = useState(false);
    return (
        <>
            <p className="text-ink-soft">What you switch off does not pop up and does not come here.</p>
            <ul className="mt-3 max-h-[55dvh] overflow-y-auto">{kinds.map((one) => <li key={one.key} className="border-t border-line first:border-0"><label className="flex min-h-13 cursor-pointer items-center gap-3"><input type="checkbox" className="size-5 accent-action" checked={!off.includes(one.key)} onChange={(event) => setOff((was) => (event.target.checked ? was.filter((key) => key !== one.key) : [...was, one.key]))} />{one.label}</label></li>)}</ul>
            <Button className="mt-4 w-full" busy={busy} onClick={() => router.put('/moments/choices', { off }, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false), onSuccess: done })}>Save</Button>
        </>
    );
}

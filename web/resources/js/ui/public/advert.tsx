import { ExternalLink, Phone } from '@/ui/icons';
import { useEffect, useRef, useState, type ReactNode } from 'react';
import { formatDay } from '@/lib/format';
import { postJson } from '@/lib/post-json';
import { Button } from '@/ui/button';
import { Dialog } from '@/ui/dialog';
import { AskForm } from './ask';

export type Advert = { id: number; business: string; title: string; words: string | null; category: string; phone: string | null; licence: string | null; website: boolean; quote: boolean; picture: string | null; offer: string | null; offerUntil: string | null };

/** Counted only when half of it was on the screen for a second. */
function useSeen(id: number) {
    const ref = useRef<HTMLDivElement>(null);
    useEffect(() => {
        const box = ref.current;
        if (!box) return;
        let timer: ReturnType<typeof setTimeout> | undefined;
        const watch = new IntersectionObserver(([entry]) => {
            clearTimeout(timer);
            if (entry?.isIntersecting) timer = setTimeout(() => { watch.disconnect(); void postJson('/adverts/seen', { ids: [id] }); }, 1000);
        }, { threshold: 0.5 });
        watch.observe(box);
        return () => { clearTimeout(timer); watch.disconnect(); };
    }, [id]);
    return ref;
}

function Opener({ advert, children, className }: { advert: Advert; children: ReactNode; className: string }) {
    const [open, setOpen] = useState(false);
    const [asking, setAsking] = useState(false);
    const ref = useSeen(advert.id);
    const press = () => { setAsking(false); setOpen(true); void postJson('/adverts/seen', { ids: [advert.id], clicked: true }); };
    return (
        <div ref={ref}>
            <button type="button" onClick={press} className={className}>{children}</button>
            <Dialog title={advert.business} open={open} onClose={() => setOpen(false)}>
                {asking ? <AskForm kind="advert" id={advert.id} done={() => setOpen(false)} /> : <><p className="text-sm text-ink-soft">Advertisement, {advert.category.toLowerCase()}</p>
                {advert.picture && <img src={advert.picture} alt="" className="mt-3 w-full rounded-control" />}
                <p className="mt-3 text-lg font-semibold">{advert.title}</p>
                {advert.words && <p className="mt-1">{advert.words}</p>}
                {advert.offer && <p className="mt-3 rounded-control bg-good-soft px-4 py-2.5"><strong className="text-good">{advert.offer}</strong>{advert.offerUntil && <span className="block text-sm">Until {formatDay(advert.offerUntil)}. Ask them for the terms.</span>}</p>}
                {advert.licence && <p className="mt-2 text-ink-soft">Licence {advert.licence}</p>}
                <div className="mt-5 grid gap-2.5">
                    {advert.quote && <Button className="min-h-12" onClick={() => setAsking(true)}>Get a quote</Button>}
                    {advert.phone && <a href={`tel:${advert.phone.replace(/[^\d+]/g, '')}`} className="flex min-h-12 items-center justify-center gap-2 rounded-control border border-line-strong px-5 font-semibold hover:bg-canvas"><Phone size={18} aria-hidden />Call {advert.phone}</a>}
                    {advert.website && <a href={`/adverts/${advert.id}/go`} target="_blank" rel="sponsored noopener" className="flex min-h-12 items-center justify-center gap-2 rounded-control border border-line-strong px-5 font-semibold hover:bg-canvas"><ExternalLink size={18} aria-hidden />Visit website</a>}
                    <Button look="line" onClick={() => setOpen(false)}>Close</Button>
                </div></>}
            </Dialog>
        </div>
    );
}

export function AdvertStrip({ advert, green = false }: { advert: Advert | undefined; green?: boolean }) {
    if (!advert) return null;
    return <Opener advert={advert} className={`flex min-h-16 w-full items-center justify-between gap-4 rounded-card px-4 py-2.5 text-left text-white ${green ? 'bg-[#1b7a50]' : 'bg-[#0b3567]'}`}><span className="min-w-0"><span className="block text-sm">Advertisement</span><strong className="block font-semibold sm:text-lg">{advert.business}: {advert.title}</strong></span><span className={`shrink-0 rounded-pill px-4 py-2 font-semibold text-ink ${green ? 'bg-white' : 'bg-commercial'}`}>See more</span></Opener>;
}

export function AdvertBox({ advert }: { advert: Advert | undefined }) {
    if (!advert) return null;
    return <div><p className="mb-1.5 text-center text-sm text-ink-soft">Advertisement</p><Opener advert={advert} className="block w-full overflow-hidden rounded-card border border-line bg-surface text-left hover:border-action">{advert.picture && <img src={advert.picture} alt="" loading="lazy" className="w-full" />}<span className="block p-4"><strong className="block text-lg">{advert.title}</strong><span className="block text-ink-soft">{advert.business}</span>{advert.offer && <span className="mt-1.5 block w-fit rounded-pill bg-good-soft px-3 py-0.5 font-semibold text-good">{advert.offer}</span>}{!advert.picture && advert.words && <span className="mt-1 block">{advert.words}</span>}<span className="mt-2 block font-semibold text-action-dark">See more</span></span></Opener></div>;
}

/** Beside the facts of a stay: the picture on the left, so the box stays low. */
export function AdvertWide({ advert }: { advert: Advert | undefined }) {
    if (!advert) return null;
    return <Opener advert={advert} className="grid w-full grid-cols-[7.5rem_1fr] overflow-hidden rounded-3xl border border-line bg-surface text-left hover:border-stay sm:grid-cols-[11rem_1fr]">{advert.picture ? <img src={advert.picture} alt="" loading="lazy" className="size-full object-cover" /> : <span className="bg-stay-soft" />}<span className="block min-w-0 p-4"><span className="block text-sm text-ink-soft">Advertisement</span><strong className="block text-lg leading-tight wrap-anywhere">{advert.title}</strong><span className="block text-ink-soft">{advert.business}</span>{advert.offer && <span className="mt-1.5 block w-fit rounded-pill bg-good-soft px-3 py-0.5 font-semibold text-good">{advert.offer}</span>}<span className="mt-1.5 block font-semibold text-stay-dark">See more</span></span></Opener>;
}

/** Between the homes of a search for stays. Lower than a home and with a line around it, so nobody takes it for one. */
export function AdvertRow({ advert }: { advert: Advert }) {
    return <Opener advert={advert} className="grid w-full grid-cols-[7.5rem_1fr] items-center gap-4 overflow-hidden rounded-3xl border border-line-strong bg-canvas pr-4 text-left hover:border-ink sm:grid-cols-[12rem_1fr_auto] sm:pr-6">{advert.picture ? <img src={advert.picture} alt="" loading="lazy" className="h-full min-h-28 w-full object-cover" /> : <span className="h-28 bg-line" />}<span className="block min-w-0 py-3"><span className="block text-sm text-ink-soft">Advertisement</span><strong className="block text-lg leading-tight wrap-anywhere">{advert.title}</strong><span className="block text-ink-soft">{advert.business}</span>{advert.words && <span className="mt-1 block max-sm:hidden">{advert.words}</span>}</span><span className="rounded-pill border border-line-strong bg-white px-5 py-2.5 font-semibold max-sm:hidden">See more</span></Opener>;
}

/** The last tile among the rooms of a stay. */
export function AdvertRoom({ advert }: { advert: Advert }) {
    return <Opener advert={advert} className="group block w-full text-center">{advert.picture ? <img src={advert.picture} alt="" loading="lazy" className="aspect-3/2 w-full rounded-xl object-cover ring-line-strong transition group-hover:ring-4" /> : <span className="block aspect-3/2 rounded-xl bg-line" />}<span className="mt-1.5 block leading-tight font-semibold">{advert.title}</span><span className="block text-sm text-ink-soft">Advertisement, {advert.business}</span></Opener>;
}

/** One of the small pictures in the photo view. It says what it is, so nobody takes it for a photo of the home. */
export function AdvertTile({ advert, className }: { advert: Advert; className: string }) {
    return <div className="size-full *:size-full"><Opener advert={advert} className={`${className} bg-[#0b3567] text-left text-white`}>{advert.picture && <img src={advert.picture} alt="" loading="lazy" className="size-full object-cover" />}<span className="absolute inset-x-0 bottom-0 bg-linear-to-t from-black/85 via-black/60 to-transparent px-1.5 pt-6 pb-1 leading-tight"><span className="line-clamp-2 text-sm font-semibold wrap-anywhere">{advert.title}</span><span className="block truncate text-xs">Advertisement, {advert.business}</span></span></Opener></div>;
}

/** After the last photo. */
export function AdvertSlide({ advert }: { advert: Advert }) {
    return <div className="w-full max-w-2xl px-4"><p className="mb-2 text-center text-white/75">Advertisement</p><Opener advert={advert} className="block w-full overflow-hidden rounded-card bg-surface text-left text-ink">{advert.picture && <img src={advert.picture} alt="" className="aspect-video max-h-[50dvh] w-full object-cover" />}<span className="flex flex-wrap items-center justify-between gap-3 p-4"><span className="min-w-0"><strong className="block text-xl">{advert.title}</strong><span className="block text-ink-soft">{advert.business}</span>{advert.offer && <span className="mt-1.5 block w-fit rounded-pill bg-good-soft px-3 py-0.5 font-semibold text-good">{advert.offer}</span>}</span><span className="rounded-pill bg-commercial px-4 py-2 font-semibold">See more</span></span></Opener></div>;
}

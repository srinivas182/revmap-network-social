import { Head, Link, router } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { Button, ButtonLink } from '@/ui/button';
import { ArrowLeft, Bath, BedDouble, CarFront, Check, House, Plus, Share2, SquareDashed, X } from '@/ui/icons';
import { AskSre } from '@/ui/public/ask-sre';
import { ShareDialog } from '@/ui/public/share-dialog';
import { SiteFooter } from '@/ui/public/site-footer';
import { SiteHeader } from '@/ui/public/site-header';
import { keepCompared, MOST } from './compare-tray';
import { landSize, type Card, type FeatureGroup } from './types';

type Home = Card & { floor: number | null; groups: FeatureGroup[] };

/** Homes side by side: what each one has, and what only one of them has. */
export default function ComparePage({ homes }: { homes: Home[] }) {
    const [sharing, setSharing] = useState(false);
    useEffect(() => keepCompared(homes), [homes]);
    const address = `/search/compare?homes=${homes.map((one) => one.id).join(',')}`;
    const has = (home: Home, feature: string) => home.groups.some((group) => group.items.includes(feature));
    const groups = [...new Set(homes.flatMap((one) => one.groups.map((group) => group.label)))].map((label) => ({ label, items: [...new Set(homes.flatMap((one) => one.groups.find((group) => group.label === label)?.items ?? []))].sort() }));
    const back = () => (window.history.length > 1 ? window.history.back() : router.visit('/search'));
    const facts: [string, (home: Home) => string][] = [['Type', (home) => home.kind ?? '–'], ['Land size', (home) => (home.land ? landSize(home.land) : '–')], ['Building size', (home) => (home.floor ? landSize(home.floor) : '–')], ['Status', (home) => home.statusLabel], ['Agency', (home) => home.agency], ['Agent', (home) => home.agent ?? '–']];
    return (
        <div className="min-h-dvh bg-surface">
            <Head title="Compare Properties"><meta name="robots" content="noindex" /></Head>
            <SiteHeader />
            <main className="mx-auto max-w-[1400px] px-4 py-6 md:px-6">
                <div className="flex flex-wrap items-center justify-between gap-3"><h1 className="text-2xl font-bold">Compare Properties</h1><div className="flex flex-wrap gap-2.5"><Button look="line" onClick={back}><ArrowLeft size={18} aria-hidden />Back</Button>{homes.length < MOST && <ButtonLink look="line" href="/search"><Plus size={18} aria-hidden />Add More</ButtonLink>}{homes.length > 0 && <Button onClick={() => setSharing(true)}><Share2 size={17} aria-hidden />Share</Button>}</div></div>
                {homes.length === 0 ? <div className="mt-6 rounded-card border border-line p-8 text-center"><p className="text-xl font-semibold">Nothing to compare yet</p><p className="mt-1 text-ink-soft">Press the two arrows on a home, then on a second one.</p><ButtonLink href="/search" className="mt-4">Search homes</ButtonLink></div> : <div className="-mx-4 mt-5 overflow-x-auto px-2 pb-6 sm:px-4">
                    <table className="w-full border-separate border-spacing-x-2 border-spacing-y-0 sm:border-spacing-x-4 text-left">
                        <caption className="sr-only">Homes side by side</caption>
                        <thead><tr className="align-top"><td className="hidden min-w-32 sm:table-cell" />{homes.map((home) => <th key={home.id} scope="col" className="min-w-38 pb-4 font-normal sm:w-1/4 sm:min-w-56">
                            <div className="overflow-hidden rounded-card border border-line shadow-[0_1px_4px_#00000029]"><div className="relative">{home.photos[0] ? <img src={home.photos[0]} alt="" className="aspect-[4/3] w-full object-cover" /> : <span className="grid aspect-[4/3] w-full place-items-center bg-canvas text-ink-soft"><House size={34} aria-hidden /></span>}
                                {home.bonus ? <span className="absolute bottom-2 left-2 rounded-pill bg-[#e8f8ee] px-2.5 py-0.5 text-sm font-semibold text-[#17683a]">SNB: ${home.bonus.toLocaleString('en-AU')}</span> : null}
                                <button type="button" aria-label={`Take ${home.address} off`} onClick={() => router.visit(`/search/compare?homes=${homes.filter((one) => one.id !== home.id).map((one) => one.id).join(',')}`, { replace: true })} className="absolute top-1 right-1 grid size-11 place-items-center"><span className="grid size-7 place-items-center rounded-pill bg-ink/70 text-white"><X size={16} aria-hidden /></span></button></div>
                                <div className="p-3 sm:p-3.5"><p className="text-xl font-bold text-[#1b66e0]">{home.price}</p><p className="mt-0.5 font-semibold">{home.address}</p><p className="mt-2 flex flex-wrap gap-x-3.5 gap-y-1 text-ink-soft">{([[BedDouble, home.beds, 'beds'], [Bath, home.baths, 'baths'], [CarFront, home.cars, 'car spaces'], [SquareDashed, home.land ? landSize(home.land) : null, 'land']] as const).filter(([, value]) => value !== null).map(([Icon, value, label]) => <span key={label} className="flex items-center gap-1.5"><Icon size={18} aria-hidden /><span className="sr-only">{label}: </span>{value}</span>)}</p><Link href={`/property/${home.slug}`} className="mt-3 flex min-h-11 items-center justify-center rounded-control bg-action font-semibold text-white hover:bg-action-dark">View Details</Link></div></div>
                        </th>)}</tr></thead>
                        <tbody>
                            {facts.map(([label, value]) => <tr key={label} className="*:border-t *:border-line *:py-2.5 *:align-top"><th scope="row" className="hidden font-medium text-ink-soft sm:table-cell">{label}</th>{homes.map((home) => <td key={home.id} className="wrap-anywhere"><span className="block text-sm text-ink-soft sm:hidden">{label}</span>{value(home)}</td>)}</tr>)}
                        </tbody>
                        {groups.map((group) => <tbody key={group.label}><tr><th scope="rowgroup" colSpan={homes.length + 1} className="pt-6 pb-2 text-lg font-bold"><span className="sticky left-2">{group.label}</span></th></tr>{group.items.map((item) => <tr key={item} className="*:border-t *:border-line *:py-2"><th scope="row" className="hidden font-medium text-ink-soft sm:table-cell">{item}</th>{homes.map((home) => <td key={home.id}><span className="block text-sm text-ink-soft sm:hidden">{item}</span>{has(home, item) ? <span className="flex items-center gap-1.5 font-medium text-good"><Check size={17} aria-hidden />Yes</span> : <span className="text-ink-soft">Not listed</span>}</td>)}</tr>)}</tbody>)}
                    </table>
                </div>}
            </main>
            <SiteFooter />
            <AskSre />
            <ShareDialog open={sharing} onClose={() => setSharing(false)} path={address} title="Homes side by side" />
        </div>
    );
}

import { router } from '@inertiajs/react';
import { Check } from '@/ui/icons';
import { useRef, useState } from 'react';
import { formatMoney, formatNumber } from '@/lib/format';
import { ButtonLink } from '@/ui/button';
import { TextField } from '@/ui/field';
import { Section, SiteShell, wide } from '@/ui/public/site-shell';

type Offer = { id: number; name: string; summary: string | null; points: string[]; words: string; rental: boolean; credits: number; now: number; full: number };
type Props = { months: number | null; price: number; rent: number; postcode: string; packages: Offer[]; spots: { name: string; days: number; price: number | null }[]; packs: { name: string; price: number | null }[] };

export default function Prices({ months, price, rent, postcode, packages, spots, packs }: Props) {
    const [rental, setRental] = useState(false);
    const [typed, setTyped] = useState({ price: String(price), rent: String(rent), postcode });
    const soon = useRef<ReturnType<typeof setTimeout>>(undefined);
    const change = (key: 'price' | 'rent' | 'postcode', value: string) => {
        const now = { ...typed, [key]: value.replace(/\D/g, '').slice(0, key === 'postcode' ? 4 : 9) };
        setTyped(now);
        clearTimeout(soon.current);
        if (key !== 'postcode' || now.postcode.length === 4) soon.current = setTimeout(() => router.get('/prices', now, { preserveState: true, preserveScroll: true, replace: true }), 450);
    };
    const shown = packages.filter((one) => one.rental === rental);
    const sides = [false, true].filter((one) => packages.some((some) => some.rental === one));
    return (
        <SiteShell title="Prices">
            <div className="bg-canvas"><div className={`${wide} py-10 text-center md:py-14`}>
                <h1 className="text-3xl font-bold sm:text-5xl">One price for everyone</h1>
                <p className="mx-auto mt-3 max-w-2xl text-lg text-ink-soft">Type the price of the home and see the whole fee, with GST. Connecting your CRM costs nothing.</p>
                {sides.length > 1 && <div role="group" aria-label="For" className="mt-6 flex justify-center gap-2">{sides.map((one) => <button key={String(one)} type="button" aria-pressed={rental === one} onClick={() => setRental(one)} className={`min-h-11 rounded-pill border px-6 font-medium ${rental === one ? 'border-action bg-action text-white' : 'border-line-strong bg-surface hover:bg-canvas'}`}>{one ? 'For rent' : 'For sale'}</button>)}</div>}
                <div className="mx-auto mt-5 max-w-xs text-left">{rental ? <TextField label="Weekly rent ($)" inputMode="numeric" value={typed.rent ? formatNumber(Number(typed.rent)) : ''} onChange={(event) => change('rent', event.target.value)} /> : <TextField label="Price of the home ($)" inputMode="numeric" value={typed.price ? formatNumber(Number(typed.price)) : ''} onChange={(event) => change('price', event.target.value)} />}</div>
            </div></div>
            <div className={`${wide} py-10`}>
                {shown.length === 0 ? <p className="text-center text-lg text-ink-soft">Prices come soon.</p> : <ul aria-live="polite" className={`mx-auto grid gap-4 md:gap-5 ${shown.length === 1 ? 'max-w-md' : 'md:grid-cols-2 lg:grid-cols-3'}`}>{shown.map((one) => (
                    <li key={one.id} className="flex flex-col rounded-card border border-line p-5 sm:p-6">
                        <h2 className="text-2xl font-bold">{one.name}</h2>{one.summary && <p className="text-ink-soft">{one.summary}</p>}
                        <p className="mt-4 text-4xl font-bold">{formatMoney(one.full)}</p><p className="text-ink-soft">{one.full > one.now ? `at most. ${formatMoney(one.now)} now, up to ${formatMoney(one.full - one.now)} later` : 'paid once'}</p>
                        <ul className="mt-4 grid gap-2">{[...one.points, ...(one.credits > 0 ? [`${one.credits} AI credits`] : [])].map((point) => <li key={point} className="flex gap-2.5"><Check size={20} aria-hidden className="mt-0.5 shrink-0 text-good" />{point}</li>)}</ul>
                        <p className="mt-4 rounded-control bg-canvas p-3.5">{one.words}</p>
                    </li>
                ))}</ul>}
                {shown.length > 0 && months !== null && <div className="mx-auto mt-6 max-w-3xl rounded-card bg-canvas p-5 text-center sm:p-6"><h2 className="text-xl font-bold">Agent Paid or Seller Paid. You choose</h2><div className="mt-4 grid gap-4 text-left sm:grid-cols-2"><div className="rounded-card border border-line bg-surface p-4"><h3 className="text-lg font-semibold">Seller Paid</h3><p className="mt-1">The package is yours for {months} months from the day your home is listed. Give it to an agent of your choice. Pause, list again on SRE or change your agent, and you do not pay again until it is sold.</p></div><div className="rounded-card border border-line bg-surface p-4"><h3 className="text-lg font-semibold">Agent Paid</h3><p className="mt-1">Your agent pays for this sale. The package ends when the agent takes the home off the market.</p></div></div></div>}
                <div className="mt-7 flex justify-center"><ButtonLink href="/join">Join free</ButtonLink></div>
            </div>
            {spots.length > 0 && <Section grey title="Local adverts" text="Your business on the pages of homes in one postcode. At most three share a spot.">
                <div className="mx-auto max-w-3xl"><div className="mx-auto mb-5 max-w-40"><TextField label="Postcode" inputMode="numeric" maxLength={4} value={typed.postcode} onChange={(event) => change('postcode', event.target.value)} /></div>
                    <ul className="overflow-hidden rounded-card border border-line bg-surface">{spots.map((one) => <li key={one.name} className="flex items-center justify-between gap-4 border-t border-line px-5 py-4 first:border-0"><span className="font-medium">{one.name}</span><span className="text-right"><strong className="text-xl">{one.price === null ? 'Soon' : formatMoney(one.price)}</strong><span className="block text-sm text-ink-soft">for {one.days} days</span></span></li>)}</ul></div>
            </Section>}
            {packs.length > 0 && <Section title="Extra AI credits" text="For writing faster. They never end."><ul className="mx-auto grid max-w-3xl gap-3 sm:grid-cols-3">{packs.map((one) => <li key={one.name} className="rounded-card border border-line p-5 text-center"><span className="block text-ink-soft">{one.name}</span><strong className="text-2xl">{one.price === null ? 'Soon' : formatMoney(one.price)}</strong></li>)}</ul></Section>}
        </SiteShell>
    );
}

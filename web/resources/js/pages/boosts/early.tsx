import { Link, router, useForm, usePage } from '@inertiajs/react';
import { BellRing, CalendarClock, Lock, X } from 'lucide-react';
import { useState } from 'react';
import { clockDay, clockShortDay } from '@/lib/clock';
import { formatMoney, formatNumber } from '@/lib/format';
import { HomeCard } from '@/pages/search/home-card';
import type { Card as Home } from '@/pages/search/types';
import { Button, ButtonLink } from '@/ui/button';
import { Notice } from '@/ui/card';
import { SelectField, TextField } from '@/ui/field';
import { PlaceBox } from '@/ui/place-box';
import { SiteShell, wide } from '@/ui/public/site-shell';

type Place = { slug: string; label: string };
type Props = {
    isMember: boolean; ends: string | null; signedIn: boolean; canPay: boolean; fits: number[]; homes: (Home & { opens: string | null })[]; total: number; suburbs: { name: string; count: number }[]; days: number;
    packs: { id: number; name: string; days: number; price: number | null }[]; wants: { places: Place[]; most: number | null; beds: number | null };
};
const zone = 'Australia/Melbourne';

export default function EarlyAccess(props: Props) {
    const { isMember, ends, signedIn, canPay, fits, homes, total, suburbs, days, packs } = props;
    const wrong = (usePage().props.errors as Record<string, string>).order;
    const [busy, setBusy] = useState<number | null>(null);
    const [all, setAll] = useState(false);
    const buy = (id: number) => router.post('/early', { product: id }, { onStart: () => setBusy(id), onFinish: () => setBusy(null) });
    const chosen = isMember && !all && fits.length > 0 && fits.length < homes.length ? homes.filter((one) => fits.includes(one.id)) : homes;
    return (
        <SiteShell title="Early Access">
            <div className={`${wide} py-6 lg:py-10`}>
                <h1 className="text-3xl font-bold sm:text-4xl">See homes before everyone else</h1>
                <p className="mt-2 max-w-2xl text-lg text-ink-soft">{isMember ? `You have Early Access until ${clockDay(ends ?? '', zone)}.` : `New homes are open to members first, usually for ${days} days. Then everyone sees them.`}</p>
                {wrong && <div className="mt-4"><Notice tone="bad">{wrong}</Notice></div>}
                {homes.length > 0 && <section className="mt-7"><div className="mb-3 flex flex-wrap items-center justify-between gap-3"><h2 className="text-2xl font-bold">{chosen === homes ? `${formatNumber(homes.length)} ${homes.length === 1 ? 'home' : 'homes'} now` : `${formatNumber(chosen.length)} fit you`}</h2>{isMember && fits.length > 0 && fits.length < homes.length && <button type="button" onClick={() => setAll(!all)} className="min-h-11 font-medium text-action-dark underline">{all ? 'Only what fits me' : `Show all ${formatNumber(homes.length)}`}</button>}</div>
                    <ul className="grid gap-5 *:min-w-0 sm:grid-cols-2 lg:grid-cols-3">{chosen.map((home) => <li key={home.id} className="flex flex-col"><div className="flex-1"><HomeCard home={home} secret /></div>{home.opens && <p className="mt-2 flex items-center gap-2 px-1 text-ink-soft"><CalendarClock size={18} aria-hidden />Opens for everyone {clockShortDay(home.opens, zone)}</p>}</li>)}</ul></section>}
                {isMember && homes.length === 0 && <div className="mt-7 rounded-card border border-line p-6 text-center"><p className="text-xl font-semibold">No home is in Early Access today</p><p className="mt-1 text-ink-soft">Tell us what you look for, and you hear it the moment one comes.</p></div>}
                <div className="mt-8 grid gap-5 lg:grid-cols-[1.3fr_1fr] lg:items-start lg:gap-8">
                    {isMember ? <Wants {...props.wants} /> : <section className="rounded-card border border-line p-5 sm:p-6"><div className="flex items-center gap-3"><Lock size={24} aria-hidden className="shrink-0 text-action-dark" /><h2 className="text-2xl font-bold">{total === 0 ? 'No home waits today' : `${formatNumber(total)} ${total === 1 ? 'home is' : 'homes are'} open to members now`}</h2></div>{suburbs.length > 0 && <ul className="mt-4 flex flex-wrap gap-2">{suburbs.map((one) => <li key={one.name} className="rounded-pill bg-canvas px-4 py-2">{one.name}{one.count > 1 && ` ${one.count}`}</li>)}</ul>}<ul className="mt-5 list-disc space-y-1.5 pl-5"><li>See the address, photos and price of each home.</li><li>Ask the agent, book a visit and make an offer.</li><li>Hear it at once when a home fits you.</li></ul><p className="mt-4 text-ink-soft">How many homes come differs each week. We show the number of today, so you can decide.</p></section>}
                    <section className="rounded-card border border-line p-5 sm:p-6"><h2 className="text-2xl font-bold">{isMember ? 'More time' : 'Join Early Access'}</h2>
                        {packs.length === 0 ? <p className="mt-3 text-ink-soft">Not on sale yet.</p> : <ul className="mt-4 grid gap-2.5">{packs.map((one) => <li key={one.id} className="flex flex-wrap items-center gap-3 rounded-card bg-canvas p-4"><div className="min-w-0 flex-1 basis-32"><p className="text-xl font-bold">{one.price === null ? 'Soon' : formatMoney(one.price)}</p><p className="text-ink-soft">{one.days} days</p></div>{signedIn ? <Button className="max-sm:w-full sm:w-28" busy={busy === one.id} disabled={!canPay || one.price === null} onClick={() => buy(one.id)}>Pay</Button> : <ButtonLink href="/join" className="max-sm:w-full sm:w-28">Join</ButtonLink>}</li>)}</ul>}
                        <p className="mt-4 text-ink-soft">You pay once. It ends by itself, and nothing is charged again.{!signedIn && <> Already a member? <Link href="/login" className="font-medium text-action-dark underline">Sign in</Link></>}</p>
                    </section>
                </div>
            </div>
        </SiteShell>
    );
}

function Wants({ places, most, beds }: Props['wants']) {
    const [chosen, setChosen] = useState(places);
    const [typed, setTyped] = useState('');
    const form = useForm({ most: most === null ? '' : String(most), beds: beds === null ? '' : String(beds) });
    return (
        <section className="rounded-card border border-line p-5 sm:p-6"><div className="flex items-center gap-3"><BellRing size={24} aria-hidden className="shrink-0 text-action-dark" /><h2 className="text-2xl font-bold">Tell me when one fits</h2></div>
            <form className="mt-4 grid gap-4" onSubmit={(event) => { event.preventDefault(); form.transform((now) => ({ places: chosen.map((one) => one.slug), most: now.most || null, beds: now.beds || null }) as unknown as typeof now); form.put('/early/wants', { preserveScroll: true }); }}>
                <PlaceBox<Place> label="Suburbs" value={typed} onChange={setTyped} address="/places/suburbs" words={(one) => one.label} onPick={(one) => { setTyped(''); if (!chosen.some((some) => some.slug === one.slug) && chosen.length < 10) setChosen([...chosen, one]); }} placeholder={chosen.length === 0 ? 'Everywhere' : 'Add another'} />
                {chosen.length > 0 && <ul className="flex flex-wrap gap-2">{chosen.map((one) => <li key={one.slug} className="flex items-center rounded-pill bg-action-soft pl-4 font-medium text-action-dark">{one.label}<button type="button" aria-label={`Take away ${one.label}`} onClick={() => setChosen(chosen.filter((some) => some.slug !== one.slug))} className="grid size-11 place-items-center"><X size={17} aria-hidden /></button></li>)}</ul>}
                <div className="grid grid-cols-2 gap-4"><TextField label="Up to ($)" inputMode="numeric" value={form.data.most === '' ? '' : formatNumber(Number(form.data.most))} onChange={(event) => form.setData('most', event.target.value.replace(/\D/g, '').slice(0, 9))} error={form.errors.most} /><SelectField label="Beds" options={[['', 'Any'], ['1', '1 or more'], ['2', '2 or more'], ['3', '3 or more'], ['4', '4 or more'], ['5', '5 or more']].map(([value, label]) => ({ value: value ?? '', label: label ?? '' }))} value={form.data.beds} onChange={(event) => form.setData('beds', event.target.value)} /></div>
                <Button type="submit" busy={form.processing}>Save</Button>
            </form>
        </section>
    );
}

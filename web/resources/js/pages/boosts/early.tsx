import { Link, router, useForm, usePage } from '@inertiajs/react';
import { BellRing, CalendarClock, ChevronDown, Lock, X } from '@/ui/icons';
import { useState } from 'react';
import { clockDay, clockShortDay } from '@/lib/clock';
import { formatDay, formatMoney, formatNumber } from '@/lib/format';
import { HomeCard } from '@/pages/search/home-card';
import type { Card as Home } from '@/pages/search/types';
import { Button, ButtonLink } from '@/ui/button';
import { Badge, Notice } from '@/ui/card';
import { SelectField, TextField } from '@/ui/field';
import { PlaceBox } from '@/ui/place-box';
import { SiteShell, wide } from '@/ui/public/site-shell';

type Place = { slug: string; label: string };
type Props = {
    isMember: boolean; ends: string | null; signedIn: boolean; canPay: boolean; fits: number[]; homes: (Home & { opens: string | null; step: 'agents' | 'members'; members: string | null })[]; soon: { suburb: string; state: string; beds: number | null; opens: string }[]; isPro: boolean; areas: Area[]; isFull: boolean; seen: number; mostHomes: number; invites: Invite[]; left: number; total: number; first: number; next: string | null; suburbs: { name: string; count: number }[]; days: number;
    packs: { id: number; name: string; days: number; price: number | null; later: { cents: number; on: string } | null }[]; wants: { places: Place[]; most: number | null; beds: number | null };
};
type Area = { suburb: string; state: string; postcode: string; agents: number; members: number; open: number; sold: number; days: number | null };
type Invite = { id: number; email: string; home: string; link: number; state: 'sent' | 'first' | 'second'; on: string };
const zone = 'Australia/Melbourne';

export default function EarlyAccess(props: Props) {
    const { soon, isPro, areas, isFull, seen, mostHomes, invites, left, isMember, ends, signedIn, canPay, fits, homes, total, first, next, suburbs, days, packs } = props;
    const wrong = (usePage().props.errors as Record<string, string>).order;
    const [busy, setBusy] = useState<number | null>(null);
    const [all, setAll] = useState(false);
    const [more, setMore] = useState(false);
    const buy = (id: number) => router.post('/early', { product: id }, { onStart: () => setBusy(id), onFinish: () => setBusy(null) });
    /** Homes that only agents see now, and the day when the next one opens to members. */
    const waiting = first > 0 && next ? `${formatNumber(first)} ${first === 1 ? 'home is' : 'homes are'} with agents first. The next one opens to members on ${clockDay(next, zone)}.` : null;
    const chosen = isMember && !all && fits.length > 0 && fits.length < homes.length ? homes.filter((one) => fits.includes(one.id)) : homes;
    return (
        <SiteShell title="Early Access">
            <div className={`${wide} py-6 lg:py-10`}>
                <h1 className="text-3xl font-bold sm:text-4xl">See homes before everyone else</h1>
                <p className="mt-2 max-w-2xl text-lg text-ink-soft">{isPro ? 'You see each home from its first day. It is part of your subscription.' : isMember ? `You have Early Access until ${clockDay(ends ?? '', zone)}.` : `Paid members see new homes usually ${days} days before everyone.`}</p>
                {isFull && <div className="mt-4"><Notice tone="warn">You have seen {mostHomes} homes as a guest. Join Early Access below, and you see all of them.</Notice></div>}
                {!isPro && !isMember && !isFull && seen > 0 && <div className="mt-4"><Notice>You are a guest of a member. You have seen {seen} of {mostHomes} homes.</Notice></div>}
                {!isMember && !isPro && <ol className="mt-6 grid gap-3 sm:grid-cols-3">{stepWords.map(([name, words, colour], index) => <li key={name} className="flex gap-3 rounded-card border border-line p-4"><span aria-hidden className={`grid size-9 shrink-0 place-items-center rounded-pill font-bold text-white ${colour}`}>{index + 1}</span><span><strong className="block font-semibold">{name}</strong><span className="text-ink-soft">{words}</span></span></li>)}</ol>}
                {wrong && <div className="mt-4"><Notice tone="bad">{wrong}</Notice></div>}
                {homes.length > 0 && <section className="mt-7"><div className="mb-3 flex flex-wrap items-center justify-between gap-3"><h2 className="text-2xl font-bold">{chosen === homes ? `${formatNumber(homes.length)} ${homes.length === 1 ? 'home' : 'homes'} now` : `${formatNumber(chosen.length)} fit you`}</h2>{isMember && fits.length > 0 && fits.length < homes.length && <button type="button" onClick={() => setAll(!all)} className="min-h-11 font-medium text-action-dark underline">{all ? 'Only what fits me' : `Show all ${formatNumber(homes.length)}`}</button>}</div>
                    <ul className="grid gap-5 *:min-w-0 sm:grid-cols-2 lg:grid-cols-3">{chosen.map((home) => <li key={home.id} className="flex flex-col"><div className="flex-1"><HomeCard home={home} secret /></div>{home.opens && <p className="mt-2 flex items-start gap-2 px-1 text-ink-soft"><CalendarClock size={18} aria-hidden className="mt-1 shrink-0" /><span>{home.step === 'agents' && home.members && <span className="block">Agents only until {clockShortDay(home.members, zone)}</span>}Opens for everyone {clockShortDay(home.opens, zone)}</span></p>}</li>)}</ul></section>}
                {(isMember || isPro) && homes.length === 0 && <div className="mt-7 rounded-card border border-line p-6 text-center"><p className="text-xl font-semibold">{first > 0 ? 'No home is open to members today' : 'No home is in Early Access today'}</p>{waiting && <p className="mt-1">{waiting}</p>}<p className="mt-1 text-ink-soft">Tell us what you look for, and you hear it the moment one comes.</p></div>}
                {soon.length > 0 && <section className="mt-8"><h2 className="text-2xl font-bold">Coming soon</h2><ul className="mt-3 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">{soon.slice(0, 24).map((one, index) => <li key={index} className="flex items-center gap-3 rounded-card border border-line p-4"><Lock size={22} aria-hidden className="shrink-0 text-action-dark" /><span><strong className="block font-semibold">{one.beds ? `${one.beds} bedrooms in ${one.suburb}` : `A home in ${one.suburb}`}</strong><span className="text-ink-soft">Opens for everyone {clockShortDay(one.opens, zone)}</span></span></li>)}</ul></section>}
                {!isPro && <div className="mt-8 grid gap-5 lg:grid-cols-[1.3fr_1fr] lg:items-start lg:gap-8">
                    {isMember ? <Wants {...props.wants} /> : <section className="rounded-card border border-line p-5 sm:p-6"><div className="flex items-center gap-3"><Lock size={24} aria-hidden className="shrink-0 text-action-dark" /><h2 className="text-2xl font-bold">{total === 0 ? 'No home is open to members today' : `${formatNumber(total)} ${total === 1 ? 'home is' : 'homes are'} open to members now`}</h2></div>{waiting && <p className="mt-2 font-medium">{waiting}</p>}{suburbs.length > 0 && <ul className="mt-4 flex flex-wrap gap-2">{suburbs.map((one) => <li key={one.name} className="rounded-pill bg-canvas px-4 py-2">{one.name}{one.count > 1 && ` ${one.count}`}</li>)}</ul>}<ul className="mt-5 list-disc space-y-1.5 pl-5"><li>See the address, photos and price of each home.</li><li>Ask the agent, book a visit and make an offer.</li><li>Hear it at once when a home fits you.</li></ul><p className="mt-4 text-ink-soft">How many homes come differs each week. We show the number of today, so you can decide.</p></section>}
                    <section className="rounded-card border border-line p-5 sm:p-6"><h2 className="text-2xl font-bold">{isMember ? 'Your membership' : 'Join Early Access'}</h2>
                        {isMember && <p className="mt-2">Paid until <strong className="font-semibold">{clockDay(ends ?? '', zone)}</strong>. It ends by itself. <Link href="/billing" className="inline-flex min-h-11 items-center font-medium text-action-dark underline">My invoices</Link></p>}
                        {isMember && !more && <Button look="line" className="mt-2 w-full" onClick={() => setMore(true)}>Add more time</Button>}
                        {(!isMember || more) && <>{packs.length === 0 ? <p className="mt-3 text-ink-soft">Not on sale yet.</p> : <ul className="mt-4 grid gap-2.5">{packs.map((one) => <li key={one.id} className="flex flex-wrap items-center gap-3 rounded-card bg-canvas p-4"><div className="min-w-0 flex-1 basis-32"><p className="text-xl font-bold">{one.price === null ? 'Soon' : formatMoney(one.price)}</p><p className="text-ink-soft">{one.days} days</p>{one.later && <p className="text-sm font-medium text-good">Founding price. {formatMoney(one.later.cents)} from {formatDay(one.later.on)}</p>}</div>{signedIn ? <Button className="max-sm:w-full sm:w-28" busy={busy === one.id} disabled={!canPay || one.price === null} onClick={() => buy(one.id)}>Pay</Button> : <ButtonLink href="/join" className="max-sm:w-full sm:w-28">Join</ButtonLink>}</li>)}</ul>}
                        <p className="mt-4 text-ink-soft">You pay once. It ends by itself, and nothing is charged again.{!signedIn && <> Already a member? <Link href="/login" className="font-medium text-action-dark underline">Sign in</Link></>}</p></>}
                    </section>
                </div>}
                {(isMember || isPro || invites.length > 0) && <Invites invites={invites} left={left} mostHomes={mostHomes} />}
                <Areas areas={areas} />
            </div>
        </SiteShell>
    );
}

const stepWords = [['Agents first', 'Agents and buyers agents. Part of their subscription', 'bg-[#0d6efd]'], ['Paid members too', 'And whom they invite', 'bg-[#f0a020]'], ['Everyone', 'Until it is sold or taken off', 'bg-[#29a77f]']] as const;

/** Where homes come first: how many, in which step, what sold and how fast. Never an address. */
function Areas({ areas }: { areas: Area[] }) {
    const [typed, setTyped] = useState('');
    const [all, setAll] = useState(false);
    if (areas.length === 0) return null;
    const find = typed.trim().toLowerCase();
    const found = areas.filter((one) => `${one.suburb} ${one.state} ${one.postcode}`.toLowerCase().includes(find));
    const shown = all || find !== '' ? found : found.slice(0, 10);
    const sum = (key: 'agents' | 'members' | 'open' | 'sold') => areas.reduce((total, one) => total + one[key], 0);
    return (
        <details className="group mt-8 rounded-card border border-line"><summary className="flex min-h-16 cursor-pointer list-none items-center justify-between gap-3 p-4 sm:px-6"><span><strong className="block text-xl font-bold">Homes by suburb</strong><span className="text-ink-soft">{formatNumber(sum('members'))} open to members, {formatNumber(sum('agents'))} with agents first, {formatNumber(sum('sold'))} sold in 12 months</span></span><ChevronDown size={22} aria-hidden className="shrink-0 group-open:rotate-180" /></summary>
            <div className="border-t border-line p-4 sm:p-6">
                {areas.length > 5 && <div className="mb-3 sm:w-80"><TextField label="Find a suburb" value={typed} onChange={(event) => setTyped(event.target.value)} /></div>}
                {shown.length === 0 ? <p>No home there yet.</p> : <ul className="grid gap-x-8 sm:grid-cols-2">{shown.map((one) => <li key={`${one.suburb}${one.postcode}`} className="flex items-center justify-between gap-3 border-b border-line py-3"><span><strong className="block font-semibold">{one.suburb}</strong><span className="text-sm text-ink-soft">{one.state} {one.postcode}</span></span><span className="text-right"><span className="block font-semibold">{one.members > 0 || one.agents === 0 ? `${one.members} now` : `${one.agents} with agents`}</span><span className="text-sm text-ink-soft">{one.sold === 0 ? 'None sold yet' : `${one.sold} sold${one.days === null ? '' : `, in ${one.days} ${one.days === 1 ? 'day' : 'days'}`}`}</span></span></li>)}</ul>}
                {!all && find === '' && found.length > 10 && <button type="button" onClick={() => setAll(true)} className="mt-2 min-h-11 font-medium text-action-dark underline">Show all {found.length} suburbs</button>}
                <p className="mt-3 text-sm text-ink-soft">The days to sell are an average, from the first day in Early Access.</p>
            </div>
        </details>
    );
}

const states = { sent: ['Not accepted yet', 'plain'], first: ['Accepted. You brought them', 'good'], second: ['Accepted another invitation first, or had access already', 'plain'] } as const;

function Invites({ invites, left, mostHomes }: { invites: Invite[]; left: number; mostHomes: number }) {
    return (
        <section className="mt-5 rounded-card border border-line p-4 sm:p-6"><h2 className="text-2xl font-bold">People you invited</h2><p className="mt-1 text-ink-soft">Open a home in step 2 and press “Invite someone to this home”. {left} {left === 1 ? 'invitation' : 'invitations'} left today. A guest sees {mostHomes} homes at most.</p>
            {invites.length > 0 && <ul className="mt-3">{invites.map((one) => <li key={one.id} className="flex flex-wrap items-center justify-between gap-x-4 gap-y-1 border-t border-line py-3"><span className="min-w-0"><strong className="block font-semibold wrap-anywhere">{one.email}</strong><Link href={`/property/${one.link}`} className="text-ink-soft underline">{one.home}</Link></span><Badge tone={states[one.state][1]}>{states[one.state][0]}</Badge></li>)}</ul>}
            <p className="mt-3 text-sm text-ink-soft">The first invitation that a person accepts counts. An invitation counts like any share of that home, under the reward rules. When the agent knew the buyer already, SRE looks at it and decides.</p>
        </section>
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

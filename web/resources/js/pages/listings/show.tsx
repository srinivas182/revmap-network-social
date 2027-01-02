import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { ArrowLeft, Pencil, Activity } from '@/ui/icons';
import { useState } from 'react';
import { formatDate, formatDateTime, formatDay, formatMoney, formatNumber } from '@/lib/format';
import { Button, ButtonLink } from '@/ui/button';
import { Card, Empty, Notice, PageTitle } from '@/ui/card';
import { DayRate, type Rate } from '@/ui/day-rate';
import { Dialog } from '@/ui/dialog';
import { SelectField, TextField, Toggle } from '@/ui/field';
import { KpiGrid } from '@/ui/kpi';
import { EarlyCard } from '@/pages/boosts/early-card';
import { OffersCard, type OnPage } from '@/pages/offers/parts';
import { BillStatus, type Bill } from '@/pages/billing/bill-status';
import { ListingStatus } from '@/ui/listing-status';
import { PriceGuide, Sellers, type SellersOf } from './extras';
import { Helper } from './helper';
import { HomePapers } from '../papers/host';
import { RatedCard, type Rated } from '../tools/rated-card';
import { Owner } from './owner';
import { Photos } from './photos';
import type { Listing } from './types';

type Event = { id: number; kind: string; at: string; who: string; changes: Record<string, [string | null, string | null]> };
const names: Record<string, string> = { price_text: 'Price words', rent_week: 'Rent a week', land_m2: 'Land size', building_m2: 'Building size', is_rental: 'For rent', street_number: 'Number', show_price: 'Show price', show_costs: 'Show the cost to buy', show_address: 'Show address', sold_price: 'Sold price', sold_on: 'Sold on', available_on: 'Free from' };
const name = (key: string) => names[key] ?? key.replace(/_/g, ' ').replace(/^./, (letter) => letter.toUpperCase());

export default function Show({ listing, moves, history, needsPackage, life, package: chosen, helper, offers, zone, sellers: people, guide, needsGuide, asked, buyer, winner, rated, bills }: { bills: Bill[]; rated: Rated; winner: Winner; asked: Record<string, string>; buyer: Buyer | null; life: Life | null; sellers: SellersOf | null; guide: { name: string; on: string; link: string } | null; needsGuide: boolean; offers: OnPage; zone: string; helper: boolean; needsPackage: boolean; package: string | null; listing: Listing; moves: { key: string; label: string }[]; history: Event[] }) {
    const [selling, setSelling] = useState(false);
    const errors = usePage().props.errors as Record<string, string>;
    const { pulse, papers, sellers, offering, boosting } = usePage().props as unknown as { pulse: boolean; papers?: boolean; sellers: boolean; offering: boolean; boosting: boolean };
    // Off the market it can be read. To change it, open it as a draft, or put it back.
    const isOff = ['off_market', 'withdrawn'].includes(listing.status);
    const isOver = ['sold', 'let'].includes(listing.status);
    const since = listing.soldOn ?? listing.publishedAt;
    const photos = listing.media.filter((one) => one.status === 'ready').length;
    const move = (key: string) => (key === 'sold' ? setSelling(true) : router.post(`/listings/${listing.id}/status`, { status: key }, { preserveScroll: true }));
    return (
        <>
            <Head title={listing.address} />
            <Link href={listing.byOwner ? '/sell' : '/listings'} className="mb-2 inline-flex min-h-11 items-center gap-2 font-medium text-action-dark hover:underline"><ArrowLeft size={18} aria-hidden />{listing.byOwner ? 'My home' : 'My listings'}</Link>
            <PageTitle title={listing.address || 'New listing'} actions={<>{pulse && listing.publishedAt !== null && <ButtonLink look="line" href={`/pulse/${listing.id}`}><Activity size={18} aria-hidden />Property pulse</ButtonLink>}{!listing.fromCrm && !isOff && !isOver && <ButtonLink look="line" href={`/listings/${listing.id}/edit?step=details`}><Pencil size={18} aria-hidden />Edit</ButtonLink>}</>}>{listing.headline}</PageTitle>
            {isOff && <div className="mb-4"><Notice><strong className="block">{listing.statusLabel}. You can read it, not change it.</strong>{listing.fromCrm ? 'Put it back on the market in your CRM, and it arrives here by itself.' : 'To change it, press Open as a draft under Next step.'}</Notice></div>}
            {listing.status === 'sold' && <div className="mb-4"><Notice><strong className="block">This home is sold.</strong>A sold home cannot be changed or put on the market again.</Notice></div>}
            {listing.fromCrm && !isOff && <div className="mb-4"><Notice>This listing comes from your CRM. Change it there, and it arrives here by itself.</Notice></div>}
            {listing.notes.length > 0 && <div className="mb-4"><Notice tone="warn"><strong className="block">Please look at this</strong>{listing.notes.map((note) => <p key={note}>{note}</p>)}</Notice></div>}
            {errors.status && <div className="mb-4"><Notice tone="bad">{errors.status}</Notice></div>}
            <KpiGrid items={[
                { label: 'Status', value: listing.statusLabel, note: since ? `Since ${formatDateTime(since).split(',')[0]}` : 'Not published', tone: listing.status === 'active' ? 'good' : 'plain' },
                { label: 'Price', value: listing.priceLabel, note: listing.sold_price ? `Sold for $${formatNumber(listing.sold_price)}` : listing.is_rental ? 'Rent' : 'Sale', tone: 'plain' },
                ...(listing.bonus ? [{ label: 'SNB', value: `$${formatNumber(listing.bonus)}`, note: 'Bonus for people who share it', tone: 'good' as const }] : []),
                { label: 'Package', value: chosen ?? 'None', note: chosen ? 'Chosen' : needsPackage && !isOver && !isOff ? 'Choose one to publish' : 'Not needed', tone: chosen ? 'good' as const : needsPackage && !isOver && !isOff ? 'warn' as const : 'plain' as const },
                { label: 'Photos', value: String(photos), note: photos === listing.media.length ? 'All ready' : `${listing.media.length - photos} not ready`, tone: photos === listing.media.length ? 'good' : 'warn' },
                { label: 'Last change', value: formatDateTime(listing.changedAt), note: listing.fromCrm ? 'From your CRM' : 'Here', tone: 'plain' },
            ]} />
            <div className="grid gap-4 lg:grid-cols-[1.7fr_1fr] lg:items-start lg:gap-5">
                <div className="grid min-w-0 gap-4 lg:gap-5">
                    {helper && <Helper key={`${listing.id}-${listing.status}`} id={listing.id} />}
                    <Card title="Photos">{listing.media.length === 0 && listing.fromCrm ? <Empty title="No photos yet">They arrive with the next update.</Empty> : <Photos listing={listing.id} media={listing.media} locked={listing.fromCrm || isOff || isOver} />}</Card>
                    {papers && <HomePapers home={listing.id} locked={isOver} />}
                    <Card title="Description"><p className="whitespace-pre-line">{listing.description ?? 'Nothing written yet.'}</p>{listing.features.length > 0 && <ul className="mt-4 flex flex-wrap gap-2">{listing.features.map((one) => <li key={one} className="rounded-pill bg-canvas px-3.5 py-1.5">{one}</li>)}</ul>}</Card>
                </div>
                <div className="grid gap-4 lg:gap-5">
                    {((needsPackage && !(isOff && listing.fromCrm)) || !listing.fromCrm || moves.length > 0) && <Card title="Next step"><div className="mb-3"><ListingStatus value={listing.status} label={listing.statusLabel} /></div>{listing.missing.length > 0 && listing.status === 'draft' && <div className="mb-3"><Notice tone="bad"><strong className="block">Still needed</strong><ul className="list-disc pl-5">{listing.missing.map((one) => { const gap = listing.gaps.find((some) => some.words === one); return <li key={one}>{gap ? <Link href={`/listings/${listing.id}/edit?step=${gap.step}&need=1`} className="inline-flex min-h-8 items-center underline">{one}</Link> : one}</li>; })}</ul></Notice></div>}<div className="grid gap-2.5">{needsPackage && <ButtonLink href={`/publish?homes=${listing.id}`}>{isOff ? 'Put it back on the market' : 'Choose a package'}</ButtonLink>}{moves.filter((one) => !needsPackage || !['active', 'coming_soon', 'early_access', 'under_offer'].includes(one.key)).map((one, index) => <Button key={one.key} look={index === 0 && !needsPackage ? 'action' : 'line'} onClick={() => move(one.key)}>{listing.status === 'draft' && one.key === 'active' ? 'Publish now' : isOff && one.key === 'draft' ? 'Open as a draft' : isOff && one.key === 'active' ? 'Put it back on the market' : one.label}</Button>)}{moves.length === 0 && !needsPackage && <p className="text-ink-soft">This listing is finished. Nothing on it changes any more.</p>}{listing.status === 'let' && !listing.fromCrm && <><p>Is the home free again later? It gets a new listing, with these words and photos, and its own package.</p><Button look="line" onClick={() => router.post(`/listings/${listing.id}/copy`)}>Make a new listing from it</Button></>}</div>{life && !['draft', 'sold', 'let'].includes(listing.status) && <LifeLine id={listing.id} life={life} isOff={isOff} />}</Card>}
                    {listing.publishedAt !== null && <EarlyCard key={listing.status} home={listing.id} zone={zone} isEarly={listing.status === 'early_access'} />}
                    <RatedCard rated={rated} />
                    {boosting && !listing.is_rental && ['active', 'coming_soon', 'under_offer'].includes(listing.status) && <Card title="Be seen first"><p>Show this home on top of search, and see each day what it did.</p><ButtonLink href={`/boosts?home=${listing.id}`} look="line" className="mt-4 w-full">Boost it</ButtonLink></Card>}
                    {bills.length > 0 && <Card title="Invoices of this home"><ul>{bills.map((one) => <li key={one.id} className="flex flex-wrap items-center gap-x-3 gap-y-1 border-t border-line py-2.5 first:border-0 first:pt-0"><Link href={`/billing/${one.id}`} className="inline-flex min-h-11 min-w-0 flex-1 flex-col justify-center text-action-dark hover:underline"><strong className="font-semibold">{one.number}, {formatMoney(one.total)}</strong><span className="text-sm text-ink-soft">{formatDay(one.on)}</span></Link><BillStatus bill={one} /><ButtonLink plain look="line" href={`/billing/${one.id}/pdf`} className="px-3">PDF<span className="sr-only"> of {one.number}</span></ButtonLink></li>)}</ul></Card>}
                    {offering && !listing.is_rental && listing.publishedAt !== null && !['sold', 'draft', 'withdrawn', 'off_market'].includes(listing.status) && <OffersCard home={listing.id} offers={offers} zone={zone} />}
                    {sellers && !listing.byOwner && !listing.is_rental && !isOff && !isOver && <Owner key={listing.id} id={listing.id} />}
                    {people && !isOff && !isOver && <Sellers key={`${people.first}-${people.with.join()}`} id={listing.id} sellers={people} isCard />}
                    {!listing.is_rental && !isOver && !isOff && <PriceGuide key={guide?.link} id={listing.id} guide={guide} isNeeded={needsGuide} />}
                    {listing.status === 'sold' && !listing.sold_price && !listing.fromCrm && <SoldPrice id={listing.id} />}
                    {listing.status === 'sold' && !buyer && !listing.is_rental && <LateBuyer id={listing.id} asked={asked} />}
                    {buyer && <Card title="Who bought it" note="only you see this"><p className="font-semibold">{buyer.lead ? <Link href={`/leads/${buyer.lead}`} className="text-action-dark hover:underline">{buyer.name}</Link> : buyer.name}</p>{(buyer.email ?? buyer.phone) && <p className="text-ink-soft wrap-anywhere">{[buyer.phone, buyer.email].filter(Boolean).join(', ')}</p>}</Card>}
                    {listing.visits.length > 0 && <Card title="Open times"><ul>{listing.visits.map((visit) => <li key={visit.start} className="border-t border-line py-2.5 font-medium first:border-0">{formatDateTime(visit.start)}</li>)}</ul></Card>}
                    <Card title="History"><ol>{history.map((event) => <li key={event.id} className="border-t border-line py-2.5 first:border-0 first:pt-0"><p className="font-semibold">{event.kind === 'created' ? 'Added' : event.kind === 'status' ? `Now ${(event.changes.status?.[1] ?? '').replace('_', ' ')}` : `Changed ${Object.keys(event.changes).map(name).join(', ').toLowerCase()}`}</p>{event.kind === 'changed' && Object.entries(event.changes).filter(([key]) => ['price', 'price_text', 'rent_week', 'headline'].includes(key)).map(([key, [before, after]]) => <p key={key} className="text-ink-soft wrap-anywhere">{before ?? 'Empty'} to {after ?? 'empty'}</p>)}<p className="text-sm text-ink-soft">{event.who}, {formatDateTime(event.at)}</p></li>)}</ol></Card>
                </div>
            </div>
            <Dialog title="Mark as sold" open={selling} onClose={() => setSelling(false)}><Sold id={listing.id} asked={asked} winner={winner} done={() => setSelling(false)} /></Dialog>
        </>
    );
}

type Buyer = { name: string; email: string | null; phone: string | null; lead: number | null };

type Winner = { lead: number; price: number } | null;

function Sold({ id, asked, winner, done }: { id: number; asked: Record<string, string>; winner: Winner; done: () => void }) {
    const people = Object.entries(asked).sort(([a], [b]) => Number(b) - Number(a));
    const won = winner !== null && asked[winner.lead] !== undefined;
    const [who, setWho] = useState(won ? String(winner.lead) : '');
    const form = useForm({ status: 'sold', sold_price: won ? String(Math.round(winner.price / 100)) : '', show_sold_price: true, name: '', email: '', phone: '' });
    const errors = form.errors as Record<string, string>;
    const send = () => {
        form.transform(({ name, email, phone, ...rest }) => ({ ...rest, buyer: who === 'other' ? { name, email: email || null, phone: phone || null } : who === 'later' ? null : { lead: Number(who) } }) as unknown as typeof form.data);
        form.post(`/listings/${id}/status`, { onSuccess: done });
    };
    return (
        <form className="space-y-4" onSubmit={(event) => { event.preventDefault(); send(); }}>
            <p>A sold home cannot go back on the market here. Check it is final.{won && ' The winner of your campaign is filled in.'}</p>
            <SelectField label="Who bought it?" required help="Only you and your agency see this" options={[{ value: '', label: 'Choose one' }, ...people.map(([value, label]) => ({ value, label: `${label}, asked about it here` })), { value: 'other', label: 'Someone else' }, { value: 'later', label: 'I do not know yet' }]} value={who} onChange={(event) => setWho(event.target.value)} error={errors['buyer.lead']} />
            {who === 'other' && <div className="grid gap-4 rounded-card bg-canvas p-4"><TextField label="Name of the buyer" required maxLength={120} value={form.data.name} onChange={(event) => form.setData('name', event.target.value)} error={errors['buyer.name']} /><div className="grid gap-4 sm:grid-cols-2"><TextField label="Email" type="email" value={form.data.email} onChange={(event) => form.setData('email', event.target.value)} error={errors['buyer.email']} /><TextField label="Phone" type="tel" value={form.data.phone} onChange={(event) => form.setData('phone', event.target.value)} error={errors['buyer.phone']} /></div></div>}
            <TextField label="Sold price ($)" inputMode="numeric" value={form.data.sold_price === '' ? '' : Number(form.data.sold_price).toLocaleString('en-AU')} onChange={(event) => form.setData('sold_price', event.target.value.replace(/\D/g, ''))} error={errors.sold_price} />
            <div className="flex items-center justify-between"><span className="font-medium">Show the sold price</span><Toggle on={form.data.show_sold_price} label="Show the sold price" onChange={(on) => form.setData('show_sold_price', on)} /></div>
            <Button type="submit" busy={form.processing} className="w-full">Mark as sold</Button>
        </form>
    );
}

type Life = { name: string; byOwner: boolean; basic: boolean; until: string | null; days: number; rest: number; rate: Rate | null };

/** Until when this home can come back without paying again. */
function LifeLine({ id, life, isOff }: { id: number; life: Life; isOff: boolean }) {
    const words = life.byOwner ? `The owner paid for ${life.name}. It is good until ${life.until ? formatDate(life.until) : 'the home is sold'}, also after a pause.`
        : isOff && life.until ? `Bring it back by ${formatDate(life.until)}, or it needs a new package.`
        : `If you take it off the market, ${life.days === 0 ? 'coming back needs a new package.' : `you have ${life.days} ${life.days === 1 ? 'day' : 'days'} to bring it back. After that it needs a new package.`}`;
    return <><p className="mt-3 rounded-control bg-canvas p-3 text-sm">{words}</p>{life.basic && <Link href={`/publish/${id}/upgrade`} className="mt-3 flex min-h-11 items-center justify-center rounded-control border border-action px-4 font-semibold text-action-dark hover:bg-action-soft">Upgrade: larger card, all photos</Link>}{life.rate && <DayRate rate={life.rate} mine={!life.byOwner} />}</>;
}

/** Sold first, and the buyer is known later. People who shared the home wait for this. */
function LateBuyer({ id, asked }: { id: number; asked: Record<string, string> }) {
    const people = Object.entries(asked).sort(([a], [b]) => Number(b) - Number(a));
    const [who, setWho] = useState('');
    const form = useForm({ status: 'sold', name: '', email: '', phone: '' });
    const errors = form.errors as Record<string, string>;
    const send = () => {
        form.transform(({ name, email, phone, ...rest }) => ({ ...rest, buyer: who === 'other' ? { name, email: email || null, phone: phone || null } : { lead: Number(who) } }) as unknown as typeof form.data);
        form.post(`/listings/${id}/status`, { preserveScroll: true });
    };
    return (
        <Card title="Who bought it?" note="only once">
            <form className="space-y-4" onSubmit={(event) => { event.preventDefault(); send(); }}>
                <p className="text-ink-soft">People who shared this home wait for your answer.</p>
                <SelectField label="The buyer" required help="Only you and your agency see this" options={[{ value: '', label: 'Choose one' }, ...people.map(([value, label]) => ({ value, label: `${label}, asked about it here` })), { value: 'other', label: 'Someone else' }]} value={who} onChange={(event) => setWho(event.target.value)} error={errors['buyer.lead']} />
                {who === 'other' && <><TextField label="Name of the buyer" required maxLength={120} value={form.data.name} onChange={(event) => form.setData('name', event.target.value)} error={errors['buyer.name']} /><TextField label="Email" type="email" value={form.data.email} onChange={(event) => form.setData('email', event.target.value)} error={errors['buyer.email']} /><TextField label="Phone" type="tel" value={form.data.phone} onChange={(event) => form.setData('phone', event.target.value)} error={errors['buyer.phone']} /></>}
                <Button type="submit" busy={form.processing} disabled={who === ''} className="w-full">Save the buyer</Button>
            </form>
        </Card>
    );
}

/** Some agents mark a home as sold first, and know the price later. */
function SoldPrice({ id }: { id: number }) {
    const form = useForm({ status: 'sold', sold_price: '', show_sold_price: false });
    return <Card title="What was it sold for?" note="only once"><form className="space-y-4" onSubmit={(event) => { event.preventDefault(); form.post(`/listings/${id}/status`, { preserveScroll: true }); }}><TextField label="Sold price ($)" required inputMode="numeric" value={form.data.sold_price === '' ? '' : Number(form.data.sold_price).toLocaleString('en-AU')} onChange={(event) => form.setData('sold_price', event.target.value.replace(/\D/g, ''))} error={form.errors.sold_price} /><label className="flex min-h-11 items-center gap-3"><input type="checkbox" checked={form.data.show_sold_price} onChange={(event) => form.setData('show_sold_price', event.target.checked)} className="size-6 accent-action" />Show it on the website</label><Button type="submit" busy={form.processing} disabled={form.data.sold_price === ''} className="w-full">Save</Button></form></Card>;
}

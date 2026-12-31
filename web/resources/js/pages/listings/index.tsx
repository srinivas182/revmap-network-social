import { Head, Link, router } from '@inertiajs/react';
import { Bath, BedDouble, CarFront, House, Plus, RefreshCw } from '@/ui/icons';
import { useState, type FormEvent } from 'react';
import { formatDateTime, formatDay, formatNumber } from '@/lib/format';
import { Button, ButtonLink } from '@/ui/button';
import { Card, Empty, Notice, PageTitle } from '@/ui/card';
import { ColumnChart, RankBars } from '@/ui/charts';
import { SelectField, TextField } from '@/ui/field';
import { KpiGrid } from '@/ui/kpi';
import { ListingStatus } from '@/ui/listing-status';
import type { StatusCount } from './types';

type Row = { id: number; address: string; price: string; status: string; statusLabel: string; kind: string; rental: boolean; agent: string | null; fromCrm: boolean; photos: number; photo: string | null; changedAt: string; beds: number | null; baths: number | null; cars: number | null; land: number | null };
type Props = { pills: Record<string, number>; kind: string | null; for: string | null; agent: number | null; agents: Record<string, string>; kinds: { value: string; label: string }[]; waits: { id: string; status: string } | null; search: string; show: string | null; listings: Row[]; older: string | null; newer: string | null; statuses: StatusCount[]; photosFailed: number; byWeek: { at: string; total: number }[]; mayAdd: boolean; forPackage: number };

export default function Listings({ search, show, listings, older, newer, statuses, photosFailed, byWeek, mayAdd, forPackage, kind, for: way, agent, agents, kinds, waits, pills }: Props) {
    const [text, setText] = useState(search);
    const count = (...keys: string[]) => statuses.filter((one) => keys.includes(one.key)).reduce((sum, one) => sum + one.value, 0);
    const total = statuses.reduce((sum, one) => sum + one.value, 0);
    const now = { ...(kind && { kind }), ...(way && { for: way }), ...(agent && { agent: String(agent) }) };
    const go = (find: string, which: string | null, more: Record<string, string> = now) => router.get('/listings', { ...(find && { search: find }), ...(which && { show: which }), ...more }, { preserveState: true, preserveScroll: true });
    const choose = (key: string, value: string) => go(text, show, Object.fromEntries(Object.entries({ ...now, [key]: value }).filter(([, one]) => one !== '')));
    return (
        <>
            <Head title="My listings" />
            <PageTitle title="My listings" actions={mayAdd ? <><ButtonLink look="line" href="/publish/cost">Package cost</ButtonLink><ButtonLink href="/listings/new"><Plus size={19} aria-hidden />Add a listing</ButtonLink></> : waits ? <ButtonLink href={`/checks/${waits.id}`}>{waits.status === 'waiting' ? 'See what I sent' : 'Get approved'}</ButtonLink> : undefined}>Homes from your CRM refresh by themselves. Add others here.</PageTitle>
            {waits && <div className="mb-4"><Notice><strong className="block">{waits.status === 'waiting' ? 'We are checking your details' : 'Get approved to add a listing'}</strong>{waits.status === 'waiting' ? 'You can add a listing as soon as SRE says yes. You get an email.' : 'Send your ABN and licence. It takes about two minutes. After SRE says yes, Add a listing stands here.'}</Notice></div>}
            <KpiGrid items={[
                { label: 'Live now', value: formatNumber(count('active', 'under_offer', 'coming_soon', 'early_access')), note: `${formatNumber(count('under_offer'))} under offer`, tone: 'good' },
                { label: 'New this week', value: formatNumber(byWeek.at(-1)?.total ?? 0), note: 'Published', tone: 'plain', trend: byWeek.map((week) => week.total) },
                { label: 'Drafts', value: formatNumber(count('draft')), note: count('draft') ? 'Finish and publish' : 'None waiting', tone: count('draft') ? 'warn' : 'good' },
                { label: 'Photos missing', value: formatNumber(photosFailed), note: photosFailed ? 'Did not arrive' : 'All arrived', tone: photosFailed ? 'bad' : 'good' },
            ]} />
            {forPackage > 0 && <div className="mb-5 flex flex-wrap items-center justify-between gap-3 rounded-card border border-action bg-action-soft p-4 sm:p-5"><p><strong className="block text-lg">{formatNumber(forPackage)} {forPackage === 1 ? 'home is' : 'homes are'} ready to publish</strong>Choose a package for one home or many.</p><ButtonLink href="/publish" className="max-sm:w-full">Choose a package</ButtonLink></div>}
            <div className="grid gap-4 xl:grid-cols-[2fr_1fr] xl:items-start xl:gap-5">
                <Card>
                    <form onSubmit={(event: FormEvent) => { event.preventDefault(); go(text, show); }} className="mb-3 flex items-end gap-2.5"><div className="flex-1"><TextField label="Address, suburb, state or postcode" type="search" value={text} onChange={(event) => setText(event.target.value)} /></div><Button type="submit" className="min-h-12">Search</Button></form>
                    <div className={`mb-3 grid grid-cols-2 gap-2.5 ${Object.keys(agents).length > 1 ? 'sm:grid-cols-3' : ''}`}><SelectField label="Type" options={[{ value: '', label: 'Every type' }, ...kinds]} value={kind ?? ''} onChange={(event) => choose('kind', event.target.value)} /><SelectField label="Sale or rent" options={[{ value: '', label: 'Sale and rent' }, { value: 'sale', label: 'For sale' }, { value: 'rent', label: 'For rent' }]} value={way ?? ''} onChange={(event) => choose('for', event.target.value)} />{Object.keys(agents).length > 1 && <div className="max-sm:col-span-2"><SelectField label="Agent" options={[{ value: '', label: 'Every agent' }, ...Object.entries(agents).map(([value, label]) => ({ value, label })).sort((a, b) => a.label.localeCompare(b.label))]} value={agent === null ? '' : String(agent)} onChange={(event) => choose('agent', event.target.value)} /></div>}</div>
                    <div className="-mx-4 mb-2 flex gap-2 overflow-x-auto px-4 pb-2 sm:-mx-5 sm:px-5" role="group" aria-label="Show">
                        {[{ key: '', label: 'All', value: Object.values(pills).reduce((sum, one) => sum + one, 0) }, ...statuses.map((one) => ({ ...one, value: pills[one.key] ?? 0 })).filter((one) => one.value > 0 || one.key === show)].map((one) => <button key={one.key} type="button" aria-pressed={(show ?? '') === one.key} onClick={() => go(text, one.key || null)} className={`min-h-11 rounded-pill border px-4 font-medium whitespace-nowrap ${(show ?? '') === one.key ? 'border-action bg-action text-white' : 'border-line-strong hover:bg-canvas'}`}>{one.label} {formatNumber(one.value)}</button>)}
                    </div>
                    {listings.length === 0 ? <Empty title={total === 0 ? 'No listings yet' : 'Nothing here'}>{total === 0 ? 'Add your first home, or connect your CRM.' : <>Try another word, type or status.<button type="button" onClick={() => { setText(''); go('', null, {}); }} className="mx-auto mt-1 block min-h-11 font-semibold text-action-dark hover:underline">Show all homes</button></>}</Empty> : (
                        <ul>{listings.map((home) => (
                            <li key={home.id} className="border-t border-line first:border-0"><Link href={`/listings/${home.id}`} prefetch className="flex gap-3.5 py-3.5 hover:bg-canvas sm:gap-5">
                                {home.photo ? <img src={home.photo} alt="" width="160" height="107" loading="lazy" className="h-20 w-28 shrink-0 rounded-control object-cover sm:h-27 sm:w-40" /> : <span className="grid h-20 w-28 shrink-0 place-items-center rounded-control bg-canvas text-ink-soft sm:h-27 sm:w-40"><House size={28} aria-hidden /></span>}
                                <span className="min-w-0 flex-1">
                                    <span className="flex flex-wrap items-center gap-2"><ListingStatus value={home.status} label={home.statusLabel} />{home.fromCrm && <span className="inline-flex items-center gap-1 text-sm text-ink-soft"><RefreshCw size={14} aria-hidden />From your CRM</span>}</span>
                                    <strong className="mt-1 block font-semibold">{home.address || 'No address yet'}</strong>
                                    <span className="block font-medium">{home.price}</span>
                                    <span className="mt-0.5 flex flex-wrap gap-x-3.5 text-ink-soft">{([[BedDouble, home.beds, 'beds'], [Bath, home.baths, 'baths'], [CarFront, home.cars, 'car spaces']] as const).map(([Icon, value, label]) => value !== null && <span key={label} className="inline-flex items-center gap-1"><Icon size={16} aria-hidden /><span className="sr-only">{label}</span>{value}</span>)}<span>{home.kind}</span><span className="max-sm:hidden">Changed {formatDateTime(home.changedAt)}</span></span>
                                </span>
                            </Link></li>
                        ))}</ul>
                    )}
                    {(older || newer) && <div className="mt-4 flex justify-between gap-3">{newer ? <ButtonLink look="line" href={newer}>Newer</ButtonLink> : <span />}{older && <ButtonLink look="line" href={older}>Older</ButtonLink>}</div>}
                </Card>
                <div className="grid gap-4 lg:grid-cols-2 xl:grid-cols-1 xl:gap-5">
                    <Card title="By status"><RankBars items={statuses.filter((one) => one.value > 0)} />{total === 0 && <p className="text-ink-soft">Nothing to show yet.</p>}</Card>
                    <Card title="Published" note="by week"><ColumnChart title="Homes published by week" name="Homes" height={180} labels={byWeek.map((week) => formatDay(week.at))} values={byWeek.map((week) => week.total)} /></Card>
                </div>
            </div>
        </>
    );
}

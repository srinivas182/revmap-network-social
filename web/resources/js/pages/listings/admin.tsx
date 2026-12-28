import { Head, router } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';
import { formatDateTime, formatNumber } from '@/lib/format';
import { Button, ButtonLink } from '@/ui/button';
import { Badge, Card, Empty, PageTitle } from '@/ui/card';
import { RankBars } from '@/ui/charts';
import { DataTable } from '@/ui/data-table';
import { SelectField, TextField } from '@/ui/field';
import { KpiGrid } from '@/ui/kpi';
import { PageNumbers } from '@/ui/page-numbers';
import { ListingStatus } from '@/ui/listing-status';
import type { StatusCount } from './types';

type Row = { id: number; address: string; agency: string | null; agent: string | null; status: string; statusLabel: string; price: string; photos: number; fromCrm: boolean; held: string | null; changedAt: string };
type Props = { search: string; show: string | null; listings: Row[]; page: number; pages: number; found: number; kind: string | null; for: string | null; agent: number | null; kinds: { value: string; label: string }[]; agents: { value: string; label: string }[]; statuses: StatusCount[]; reports: number; heldCount: number; fromCrm: number; photosFailed: number; photosWaiting: number };

export default function AdminListings({ search, show, listings, page, pages, found, kind, for: use, agent, kinds, agents, statuses, reports, heldCount, fromCrm, photosFailed, photosWaiting }: Props) {
    const [text, setText] = useState(search);
    const total = statuses.reduce((sum, one) => sum + one.value, 0);
    const live = statuses.filter((one) => ['active', 'under_offer', 'coming_soon', 'early_access'].includes(one.key)).reduce((sum, one) => sum + one.value, 0);
    const go = (change: Record<string, string | number | null>) => router.get('/admin/listings', Object.fromEntries(Object.entries({ search, show, kind, for: use, agent, ...change }).filter(([, value]) => value !== null && value !== '' && value !== undefined)) as Record<string, string>, { preserveState: true, preserveScroll: true });
    return (
        <>
            <Head title="All listings" />
            <PageTitle title="All listings" actions={<ButtonLink href="/admin/listings/reports" look={reports > 0 ? 'action' : 'line'}>Reported ({reports})</ButtonLink>}>Every home, from every agency.</PageTitle>
            <KpiGrid items={[
                { label: 'Live now', value: formatNumber(live), note: `${formatNumber(total)} in all`, tone: 'good' }, { label: 'From a CRM', value: total ? `${Math.round((fromCrm / total) * 100)}%` : '0%', note: `${formatNumber(fromCrm)} refresh by themselves`, tone: 'plain' },
                { label: 'Taken off by SRE', value: formatNumber(heldCount), note: 'After a report', tone: heldCount ? 'warn' : 'good', href: '/admin/listings/reports' }, { label: 'Photos on the way', value: formatNumber(photosWaiting), note: 'Being made ready', tone: 'plain' }, { label: 'Photos missing', value: formatNumber(photosFailed), note: photosFailed ? 'Did not arrive' : 'All arrived', tone: photosFailed ? 'warn' : 'good' },
            ]} />
            <div className="grid gap-4 xl:grid-cols-[2.2fr_1fr] xl:items-start xl:gap-5">
                <Card>
                    <form onSubmit={(event: FormEvent) => { event.preventDefault(); go({ search: text, page: null }); }} className="mb-3 grid gap-2.5 sm:grid-cols-[1fr_auto] sm:items-end"><TextField label="Address, suburb, state, postcode or CRM number" type="search" value={text} onChange={(event) => setText(event.target.value)} /><Button type="submit">Search</Button></form>
                    <div className="mb-4 grid grid-cols-2 gap-2.5 lg:grid-cols-4">
                        <SelectField label="Status" options={[{ value: '', label: 'Every status' }, ...statuses.map((one) => ({ value: one.key, label: one.label }))]} value={show ?? ''} onChange={(event) => go({ show: event.target.value, page: null })} />
                        <SelectField label="Type" options={[{ value: '', label: 'Every type' }, ...kinds]} value={kind ?? ''} onChange={(event) => go({ kind: event.target.value, page: null })} />
                        <SelectField label="Sale or rent" options={[{ value: '', label: 'Sale and rent' }, { value: 'sale', label: 'For sale' }, { value: 'rent', label: 'For rent' }]} value={use ?? ''} onChange={(event) => go({ for: event.target.value, page: null })} />
                        <SelectField label="Agent" options={[{ value: '', label: 'Every agent' }, ...agents]} value={agent ? String(agent) : ''} onChange={(event) => go({ agent: event.target.value, page: null })} />
                    </div>
                    <p role="status" className="mb-2 text-ink-soft">{formatNumber(found)} {found === 1 ? 'listing' : 'listings'}</p>
                    <DataTable caption="Listings" rows={listings} rowKey={(row) => row.id} empty={<Empty title="Nothing found">Try another word or status.</Empty>} columns={[
                        { key: 'address', label: 'Address', cell: (row) => <>{row.address || 'No address yet'}<span className="block font-normal text-ink-soft">{row.price}</span></> }, { key: 'agency', label: 'Agency', cell: (row) => <>{row.agency ?? 'On their own'}{row.agent && <span className="block text-ink-soft">{row.agent}</span>}</> },
                        { key: 'status', label: 'Status', cell: (row) => <span className="flex flex-wrap gap-1.5"><ListingStatus value={row.status} label={row.statusLabel} />{row.held && <Badge tone="bad">Taken off by SRE</Badge>}</span> }, { key: 'photos', label: 'Photos', right: true, cell: (row) => String(row.photos) }, { key: 'from', label: 'From', cell: (row) => (row.fromCrm ? 'CRM' : 'SRE') }, { key: 'changed', label: 'Changed', cell: (row) => formatDateTime(row.changedAt) },
                    ]} />
                    <PageNumbers page={page} pages={pages} go={(to) => go({ page: to })} />
                </Card>
                <Card title="By status"><RankBars items={statuses.filter((one) => one.value > 0)} /></Card>
            </div>
        </>
    );
}

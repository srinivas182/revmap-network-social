import { Head, Link, router } from '@inertiajs/react';
import { Download, SlidersHorizontal } from '@/ui/icons';
import { useState } from 'react';
import { formatDay, formatNumber } from '@/lib/format';
import { Button, ButtonLink } from '@/ui/button';
import { Badge, Card, Empty, PageTitle } from '@/ui/card';
import { DataTable, type Column } from '@/ui/data-table';
import { SelectField, TextField } from '@/ui/field';
import { KpiGrid } from '@/ui/kpi';
import { PageNumbers } from '@/ui/page-numbers';

type State = 'soon' | 'active' | 'ended' | 'shared';
type Row = { home: number; round: number | null; address: string; launch: string | null; ends: string | null; endless: boolean; state: State; isLive: boolean; shares: number; people: number; offers: number };
type Filters = { state: State | null; sort: string; q: string | null; from: string | null; to: string | null; with: string | null };
type Props = { now: { promoted: number; shares: number; live: number; offers: number }; rows: Row[]; found: number; all: number; page: number; each: number; filters: Filters; states: Record<State, string> };

const sorts = [['newest', 'Launch date, newest'], ['oldest', 'Launch date, oldest'], ['ending', 'Ends first'], ['shares', 'Most shares'], ['offers', 'Most offers']].map(([value, label]) => ({ value: value ?? '', label: label ?? '' }));
const many = (count: number, one: string) => `${formatNumber(count)} ${count === 1 ? one : `${one}s`}`;
const day = (at: string) => formatDay(at);

export default function Campaigns({ now, rows, found, all, page, each, filters, states }: Props) {
    const [more, setMore] = useState(Boolean(filters.q ?? filters.from ?? filters.to ?? filters.with));
    const [form, setForm] = useState({ q: filters.q ?? '', from: filters.from ?? '', to: filters.to ?? '', with: filters.with ?? '' });
    const [wrong, setWrong] = useState(false);
    const clean = (some: Record<string, string | number | null>) => Object.fromEntries(Object.entries(some).filter(([, value]) => value !== null && value !== '' && value !== 'newest')) as Record<string, string | number>;
    const go = (some: Record<string, string | number | null>) => router.get('/offers/campaigns', clean({ ...filters, ...some }), { preserveScroll: true, preserveState: true });
    const columns: Column<Row>[] = [
        { key: 'address', label: 'Address', cell: (one) => <Link href={one.round === null ? `/property/${one.home}` : `/offers/${one.round}`} className="font-medium text-action-dark underline-offset-4 hover:underline">{one.address}</Link> },
        { key: 'id', label: 'Property ID', cell: (one) => String(one.home) },
        { key: 'launch', label: 'Launch', cell: (one) => (one.launch === null ? null : day(one.launch)) },
        { key: 'ends', label: 'End date', cell: (one) => (one.endless ? 'No end' : one.ends === null ? null : day(one.ends)) },
        { key: 'state', label: 'Campaign status', cell: (one) => <Badge tone={one.state === 'active' ? 'good' : one.state === 'soon' ? 'info' : 'plain'}>{states[one.state]}</Badge> },
        { key: 'shares', label: 'Shares', right: true, cell: (one) => <>{many(one.shares, 'share')}{one.people > 0 && <span className="block text-sm text-ink-soft">{one.people === 1 ? '1 person came' : `${formatNumber(one.people)} people came`}</span>}</> },
        { key: 'offers', label: 'Offers', right: true, cell: (one) => (one.round === null ? null : many(one.offers, 'offer')) },
    ];
    const asked = new URLSearchParams(Object.entries(clean({ ...filters })).map(([key, value]) => [key, String(value)])).toString();
    return (
        <>
            <Head title="Campaign details" />
            <PageTitle title="Campaign details" actions={<ButtonLink plain look="line" href={`/offers/campaigns/download${asked ? `?${asked}` : ''}`}><Download size={18} aria-hidden />Export</ButtonLink>}>Every home that was shared or took offers, and what came of it.</PageTitle>
            <KpiGrid items={[
                { label: 'Properties promoted', value: formatNumber(now.promoted), note: 'Shared at least once', tone: 'plain' },
                { label: 'Share actions', value: formatNumber(now.shares), note: 'By you and by members', tone: 'plain' },
                { label: 'Active share listings', value: formatNumber(now.live), note: 'Shared, and on the site', tone: 'plain' },
                { label: 'Offers received', value: formatNumber(now.offers), note: 'Without the ones taken back', tone: 'plain' },
            ]} />
            <Card>
                <div className="mb-4 grid gap-3 sm:grid-cols-[1fr_1fr_auto] sm:items-end lg:max-w-3xl">
                    <SelectField label="Campaign status" options={[{ value: '', label: 'All campaigns' }, ...Object.entries(states).map(([value, label]) => ({ value, label }))]} value={filters.state ?? ''} onChange={(event) => go({ state: event.target.value })} />
                    <SelectField label="Sort by" options={sorts} value={filters.sort} onChange={(event) => go({ sort: event.target.value })} />
                    <Button look="line" aria-expanded={more} onClick={() => setMore(!more)}><SlidersHorizontal size={18} aria-hidden />More filters</Button>
                </div>
                {more && <form className="mb-5 grid gap-3 rounded-card bg-canvas p-4 sm:grid-cols-2 lg:grid-cols-4" noValidate onSubmit={(event) => { event.preventDefault(); const isWrong = form.from !== '' && form.to !== '' && form.to < form.from; setWrong(isWrong); if (!isWrong) go(form); }}>
                    <TextField label="Address or property ID" value={form.q} maxLength={80} onChange={(event) => setForm({ ...form, q: event.target.value })} />
                    <TextField label="Launched from" type="date" value={form.from} onChange={(event) => setForm({ ...form, from: event.target.value })} />
                    <TextField label="Launched until" type="date" error={wrong ? 'This day comes before the first day.' : undefined} value={form.to} onChange={(event) => setForm({ ...form, to: event.target.value })} />
                    <SelectField label="Only homes with" options={[{ value: '', label: 'Everything' }, { value: 'shares', label: 'Shares' }, { value: 'offers', label: 'Offers' }]} value={form.with} onChange={(event) => setForm({ ...form, with: event.target.value })} />
                    <div className="grid grid-cols-2 gap-2.5 sm:col-span-2 lg:col-span-4 lg:max-w-sm"><Button type="submit">Search</Button><Button look="line" onClick={() => { setWrong(false); setForm({ q: '', from: '', to: '', with: '' }); router.get('/offers/campaigns', {}, { preserveScroll: true }); }}>Clear</Button></div>
                </form>}
                {found > 0 && <p className="mb-2 text-sm text-ink-soft" aria-live="polite">{formatNumber((page - 1) * each + 1)} to {formatNumber(Math.min(page * each, found))} of {many(found, 'home')}</p>}
                <DataTable caption="Campaigns" columns={columns} rows={rows} rowKey={(one) => one.home} empty={<Empty title={all === 0 ? 'No campaign yet' : 'Nothing fits'}>{all === 0 ? 'Share a home, or take offers for it. Then you see here what came of it.' : 'Take a filter away.'}</Empty>} />
                <PageNumbers page={page} pages={Math.ceil(found / each)} go={(to) => go({ page: to })} />
            </Card>
        </>
    );
}

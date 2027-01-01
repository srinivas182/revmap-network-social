import { Head, Link, router, useForm } from '@inertiajs/react';
import { ArrowLeft } from '@/ui/icons';
import { useState } from 'react';
import { formatMoney, formatMonth, formatNumber } from '@/lib/format';
import { Button } from '@/ui/button';
import { Badge, Card, Empty, PageTitle } from '@/ui/card';
import { ColumnChart } from '@/ui/charts';
import { Dialog } from '@/ui/dialog';
import { SelectField, TextField } from '@/ui/field';
import { KpiGrid } from '@/ui/kpi';

type Place = { spot: number; taken: number; price: number | null; own: boolean };
type Row = { postcode: string; suburb: string | null; homes: number; taken: number; empty: number; income: number; waits: number; places: Place[] };
type SpotInfo = { value: number; label: string; price: number | null; isOn: boolean };
type Props = { for: 'homes' | 'stays'; mayStays: boolean; search: string; sort: string; spots: SpotInfo[]; rows: Row[]; total: number; share: number; mayPrice: boolean; numbers: { income: number; taken: number; places: number; none: number; waits: number }; months: { at: string; total: number }[] };
type Pricing = { spot: number; postcode: string | null; price: number | null; own: boolean };

export default function Places({ for: on, mayStays, search, sort, spots, rows, total, share, mayPrice, numbers, months }: Props) {
    const [text, setText] = useState(search);
    const [pricing, setPricing] = useState<Pricing | null>(null);
    const label = (spot: number) => spots.find((one) => one.value === spot)?.label ?? '';
    const go = (find: string, order: string) => router.get('/admin/adverts/places', { ...(on === 'stays' && { for: on }), ...(find && { search: find }), ...(order !== 'chance' && { sort: order }) }, { preserveState: true, preserveScroll: true });
    return (
        <>
            <Head title="Places and income" />
            <Link href="/admin/adverts" className="mb-2 inline-flex min-h-11 items-center gap-2 font-medium text-action-dark hover:underline"><ArrowLeft size={18} aria-hidden />Adverts</Link>
            <PageTitle title={numbers.none > 0 ? `${formatNumber(numbers.none)} ${numbers.none === 1 ? 'postcode has' : 'postcodes have'} homes and no adverts` : 'Places and income'}>First comes where most people look and most places are empty.</PageTitle>
            {mayStays && <div role="group" aria-label="Which pages" className="mb-4 flex gap-2">{([['homes', 'Properties'], ['stays', 'Stays']] as const).map(([key, label]) => <Link key={key} href={`/admin/adverts/places${key === 'stays' ? '?for=stays' : ''}`} aria-current={on === key ? 'page' : undefined} className="grid min-h-11 place-items-center rounded-pill border border-line-strong px-6 font-medium aria-[current=page]:border-action aria-[current=page]:bg-action aria-[current=page]:text-white">{label}</Link>)}</div>}
            <KpiGrid items={[
                { label: 'Income', value: formatMoney(numbers.income), note: 'Last 12 months', tone: 'good' }, { label: 'Places taken', value: `${numbers.places ? Math.round((numbers.taken * 100) / numbers.places) : 0}%`, note: `${formatNumber(numbers.taken)} of ${formatNumber(numbers.places)}`, tone: 'plain' },
                { label: 'No adverts yet', value: formatNumber(numbers.none), note: 'Postcodes with homes', tone: numbers.none ? 'warn' : 'good' }, { label: 'Waiting for a place', value: formatNumber(numbers.waits), note: 'Businesses in line', tone: 'plain' },
            ]} />
            <div className="mb-5 grid gap-4 lg:grid-cols-[1.4fr_1fr] lg:gap-5">
                <Card title="Income by month" note="dollars"><ColumnChart title="Advert income by month" name="Income" labels={months.map((one) => formatMonth(one.at))} values={months.map((one) => Math.round(one.total / 100))} /></Card>
                <Card title="Usual price" note="where a postcode has no own price"><ul>{spots.map((one) => <li key={one.value} className="flex items-center gap-3 border-t border-line py-2 first:border-0 first:pt-0"><span className="min-w-0 flex-1"><span className="block font-medium">{one.label}</span><span className="text-ink-soft">{one.price === null ? 'No price yet' : formatMoney(one.price)}{!one.isOn && ', not on sale'}</span></span>{mayPrice && <Button look="line" className="w-24 px-3" aria-label={`Change the price of ${one.label}`} onClick={() => setPricing({ spot: one.value, postcode: null, price: one.price, own: false })}>Change</Button>}</li>)}</ul></Card>
            </div>
            <Card title="Postcodes" note={formatNumber(total)}>
                <form onSubmit={(event) => { event.preventDefault(); go(text, sort); }} className="mb-3 grid gap-2.5 sm:grid-cols-[1fr_220px_auto] sm:items-end"><TextField label="Postcode or suburb" type="search" value={text} onChange={(event) => setText(event.target.value)} /><SelectField label="First" options={[{ value: 'chance', label: 'Best chance to sell' }, { value: 'income', label: 'Most income' }, { value: 'homes', label: 'Most homes' }]} value={sort} onChange={(event) => go(text, event.target.value)} /><Button type="submit" className="min-h-12">Search</Button></form>
                {rows.length === 0 ? <Empty title="Nothing found">Try another postcode.</Empty> : <ul>{rows.map((row) => (
                    <li key={row.postcode} className="grid gap-x-6 gap-y-3 border-t border-line py-4 xl:grid-cols-[15rem_1fr] xl:items-center">
                        <div><p className="text-lg font-semibold">{row.postcode}{row.suburb && ` ${row.suburb}`}</p><p className="text-ink-soft">{formatNumber(row.homes)} {on === 'stays' ? (row.homes === 1 ? 'stay' : 'stays') : row.homes === 1 ? 'home' : 'homes'}, {formatMoney(row.income)} in 12 months</p><p className="mt-1 flex flex-wrap gap-1.5"><Badge tone={row.empty === 0 ? 'good' : row.taken === 0 ? 'warn' : 'plain'}>{row.empty === 0 ? 'Full' : `${row.empty} empty`}</Badge>{row.waits > 0 && <Badge tone="info">{row.waits} in line</Badge>}</p></div>
                        <ul className="grid grid-cols-2 gap-2 md:grid-cols-3">{row.places.map((one) => {
                            const inside = <><span className="block text-sm text-ink-soft">{label(one.spot)}</span><span className="my-1.5 flex gap-1" aria-hidden>{Array.from({ length: share }, (_, at) => <span key={at} className={`h-2 flex-1 rounded-pill ${at < one.taken ? 'bg-action' : 'bg-line'}`} />)}</span><span className="block font-semibold">{one.price === null ? 'No price' : formatMoney(one.price)}{one.own && <span className="font-normal text-ink-soft"> own</span>}</span><span className="block text-sm text-ink-soft">{one.taken} of {share} taken</span></>;
                            const look = 'block h-full w-full rounded-control border border-line px-3 py-2 text-left';
                            return <li key={one.spot}>{mayPrice ? <button type="button" aria-label={`${label(one.spot)} in ${row.postcode}, ${one.taken} of ${share} taken, change the price`} onClick={() => setPricing({ spot: one.spot, postcode: row.postcode, price: one.price, own: one.own })} className={`${look} hover:border-action`}>{inside}</button> : <div className={look}>{inside}</div>}</li>;
                        })}</ul>
                    </li>
                ))}</ul>}
                {total > rows.length && <p className="mt-3 text-ink-soft">These are the first {rows.length}. Search to find another one.</p>}
            </Card>
            <Dialog title={pricing ? `${label(pricing.spot)}, ${pricing.postcode ?? 'all postcodes'}` : ''} open={pricing !== null} onClose={() => setPricing(null)}>{pricing && <PriceForm at={pricing} usual={spots.find((one) => one.value === pricing.spot)?.price ?? null} done={() => setPricing(null)} />}</Dialog>
        </>
    );
}

function PriceForm({ at, usual, done }: { at: Pricing; usual: number | null; done: () => void }) {
    const form = useForm<{ spot: number; postcode: string | null; price: string | null }>({ spot: at.spot, postcode: at.postcode, price: at.price === null ? '' : String(at.price / 100) });
    const send = (price: string | null) => { form.transform((now) => ({ ...now, price })); form.put('/admin/adverts/places', { preserveScroll: true, onSuccess: done }); };
    return (
        <form className="space-y-4" onSubmit={(event) => { event.preventDefault(); send(form.data.price); }}>
            <TextField label="Price for 30 days ($)" required inputMode="decimal" help="With GST. It counts from now. Adverts that are paid keep their price." value={form.data.price ?? ''} onChange={(event) => form.setData('price', event.target.value.replace(/[^\d.]/g, ''))} error={form.errors.price} />
            <div className={`grid gap-2.5 ${at.own && usual !== null ? 'sm:grid-cols-2' : ''}`}>{at.own && usual !== null && <Button look="line" busy={form.processing} onClick={() => send(null)}>Use the usual {formatMoney(usual)}</Button>}<Button type="submit" busy={form.processing}>Save</Button></div>
        </form>
    );
}

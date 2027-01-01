import { Head, Link, useForm } from '@inertiajs/react';
import { formatMoney, formatNumber } from '@/lib/format';
import { Button } from '@/ui/button';
import { Card, Notice, PageTitle } from '@/ui/card';
import { DataTable } from '@/ui/data-table';
import { TextField } from '@/ui/field';
import { KpiGrid } from '@/ui/kpi';
import { TextButton } from '@/ui/text-button';

type Key = 'one' | 'two' | 'six' | 'featured' | 'weeks' | 'free' | 'months' | 'hide';
type Props = { prices: Record<Key, number>; usual: Record<Key, number>; isOn: boolean; numbers: { live: number; paying: number; free: number; featured: number } };
const weekPrices: [Key, string, string][] = [['one', 'One home', 'An owner with one home'], ['two', '2 to 5 homes', 'For each home'], ['six', '6 homes or more', 'For each home'], ['featured', 'Featured home', 'All together, with the normal price in it']];
const rules: [Key, string, string][] = [['weeks', 'Weeks in one payment', 'With 4, the card is charged every 4 weeks. A featured place and a boost last as long.'], ['free', 'Free weeks for a new home', 'One address has them once.'], ['months', 'A whole year at once costs this many months', 'With 10, two months are free.'], ['hide', 'Days until a home that is not paid is hidden', 'It is back at once when it is paid.']];

/** For SRE: what an owner pays for a home a week. The table beside it counts while you type. */
export default function StayPrices({ prices, usual, isOn, numbers }: Props) {
    const form = useForm<Record<Key, string>>(Object.fromEntries(Object.entries(prices).map(([key, value]) => [key, String(value)])) as Record<Key, string>);
    const value = (key: Key) => Number(form.data[key]) || 0;
    const weeks = Math.max(1, value('weeks'));
    const field = ([key, label, help]: [Key, string, string], isMoney = false) => <TextField key={key} required inputMode="numeric" label={isMoney ? `${label}, $ a week` : label} help={help} value={form.data[key]} onChange={(event) => form.setData(key, event.target.value.replace(/\D/g, '').slice(0, 4))} error={form.errors[key]} />;
    const rows = weekPrices.map(([key, name]) => ({ key, name, week: value(key) * 100, once: value(key) * weeks * 100, year: key === 'featured' ? null : Math.round((value(key) * 52 * value('months')) / 12) * 100 }));
    return (
        <>
            <Head title="Stays prices" />
            <PageTitle title="Stays prices">What an owner pays SRE for a holiday home. A fixed price, with GST, and never a part of a booking.</PageTitle>
            {!isOn && <div className="mb-4"><Notice tone="info">The switch “Fee for stays” is Off, so nobody pays yet. <Link href="/admin/modules" className="font-semibold underline">Open switches</Link></Notice></div>}
            <KpiGrid items={[{ label: 'Homes on the site', value: formatNumber(numbers.live), note: 'Guests see them', tone: 'plain' }, { label: 'Pay now', value: formatNumber(numbers.paying), note: 'By card', tone: 'good' }, { label: 'In their free weeks', value: formatNumber(numbers.free), note: 'They pay after that', tone: 'info' }, { label: 'Featured', value: formatNumber(numbers.featured), note: 'On top of the list', tone: 'plain' }]} />
            <form noValidate className="grid gap-4 *:min-w-0 xl:grid-cols-[1.2fr_1fr] xl:items-start xl:gap-5" onSubmit={(event) => { event.preventDefault(); form.put('/admin/stays/prices', { preserveScroll: true }); }}>
                <div className="grid gap-4 xl:gap-5">
                    <Card title="Price a week"><div className="grid gap-4 sm:grid-cols-2">{weekPrices.map((one) => field(one, true))}</div></Card>
                    <Card title="Payments"><div className="grid gap-4 sm:grid-cols-2">{rules.map((one) => field(one))}</div></Card>
                </div>
                <Card title="What an owner pays" note="Counts while you type">
                    <DataTable caption="What an owner pays" rows={rows} rowKey={(one) => one.key} empty={null} columns={[{ key: 'name', label: 'Home', cell: (one) => one.name }, { key: 'week', label: 'A week', right: true, cell: (one) => formatMoney(one.week) }, { key: 'once', label: weeks === 1 ? 'Each payment' : `Every ${weeks} weeks`, right: true, cell: (one) => <strong>{formatMoney(one.once)}</strong> }, { key: 'year', label: 'A year at once', right: true, cell: (one) => (one.year === null ? 'Not possible' : formatMoney(one.year)) }]} />
                    <ul className="mt-4 list-disc space-y-1.5 pl-5 text-ink-soft"><li>A new price counts from the next payment. What is paid stays as it was.</li><li>When it goes up, each owner who pays by card gets an email first.</li><li>A boost has no fixed price. The owner chooses the amount.</li></ul>
                    <Button type="submit" className="mt-5 w-full" busy={form.processing}>Save</Button>
                    <p className="mt-2 text-center"><TextButton onClick={() => form.setData(Object.fromEntries(Object.entries(usual).map(([key, one]) => [key, String(one)])) as Record<Key, string>)}>Fill in the first prices again</TextButton></p>
                </Card>
            </form>
        </>
    );
}

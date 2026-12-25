import { Head, router, useForm, usePage } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useState } from 'react';
import { formatDay, formatMoney, formatNumber } from '@/lib/format';
import { Button } from '@/ui/button';
import { Badge, Card, Empty, Notice, PageTitle } from '@/ui/card';
import { DataTable } from '@/ui/data-table';
import { Dialog } from '@/ui/dialog';
import { SelectField, TextField, Toggle } from '@/ui/field';
import { TextArea } from '@/ui/text-area';

type PriceRow = { upto?: number | null; amount?: number; list?: number; social?: number; postcode?: string | null };
type Rule = { campaign: string | null; first: number; days: number; kinds: string[]; credits: number; endsFree: boolean; gift: number | null };
type Product = { id: number; kind: 'listing' | 'credits' | 'advert' | Seen; name: string; summary: string | null; points: string[]; rule: Rule; words: string; on: boolean; sold: number; now: number | null; prices: { id: number; from: string; rows: PriceRow[] }[] };
type Seen = 'boost' | 'featured' | 'early';
type Campaign = { value: string; label: string; rental: boolean; byDay: boolean };
type Code = { id: number; code: string; percent: number | null; amount: number | null; product: number | null; ends: string | null; most: number | null; used: number; on: boolean };
type Props = { campaigns: Campaign[]; kinds: { value: string; label: string }[]; products: Product[]; codesOn: boolean; codes: Code[] };
type Open = { what: 'edit' | 'price'; product: Product } | { what: 'add'; kind: 'listing' | 'credits' | Seen } | { what: 'code' } | null;

const seenNames: Record<Seen, string> = { boost: 'Boost', featured: 'Featured', early: 'Early Access' };
const isSeen = (kind: string): kind is Seen => kind in seenNames;
const line = (row: PriceRow, rental: boolean) => `${row.upto ? `Up to $${formatNumber(row.upto)}${rental ? ' a week' : ''}: ` : ''}${row.amount !== undefined ? formatMoney(row.amount) : `${row.list}% and ${row.social}%`}`;
const table = (rows: PriceRow[]) => rows.map((row) => [row.postcode ?? row.upto, ...(row.amount !== undefined ? [row.amount / 100] : [row.list, row.social])].filter((cell) => cell !== undefined && cell !== null).join('\t')).join('\n');

export default function Packages(props: Props) {
    const { campaigns, kinds, products, codesOn, codes } = props;
    const errors = usePage().props.errors as Record<string, string>;
    const [open, setOpen] = useState<Open>(null);
    const close = () => setOpen(null);
    const packages = products.filter((one) => one.kind === 'listing');
    const spots = products.filter((one) => one.kind === 'advert');
    const seen = products.filter((one) => isSeen(one.kind));
    const packs = products.filter((one) => one.kind === 'credits');
    return (
        <>
            <Head title="Packages" />
            <PageTitle title="Packages" actions={packages.length > 0 ? <Button onClick={() => setOpen({ what: 'add', kind: 'listing' })}><Plus size={19} aria-hidden />Add a package</Button> : undefined}>What people can buy, and for how much. Homes already sold keep the price and rules they had.</PageTitle>
            {errors.on && <div className="mb-4"><Notice tone="bad">{errors.on}</Notice></div>}
            {packages.length === 0 ? <Card><Empty title="Start with the four packages">Extended Sale, Accelerated, Phased Release and Extended Rent, with their usual rules. You set the prices.</Empty><div className="flex justify-center pb-4"><Button onClick={() => router.post('/admin/packages/starter')}>Add the four packages</Button></div></Card> : (
                <section aria-label="Listing packages" className="mb-5 grid gap-4 md:grid-cols-2 lg:gap-5 2xl:grid-cols-4">{packages.map((one) => <Box key={one.id} one={one} campaigns={campaigns} kinds={kinds} open={setOpen} />)}</section>
            )}
            {packages.length > 0 && <div className="grid gap-4 lg:grid-cols-2 lg:items-start lg:gap-5">
                <Card title="AI credit packs">
                    <DataTable caption="AI credit packs" rows={packs} rowKey={(one) => one.id} empty={<Empty title="No packs yet">Add one, so agencies can buy more credits.</Empty>} columns={[
                        { key: 'name', label: 'Pack', cell: (one) => <span className="font-semibold">{one.name}</span> }, { key: 'price', label: 'Price', right: true, cell: (one) => { const now = one.prices.find((price) => price.id === one.now)?.rows[0]?.amount; return now === undefined ? 'Not set' : formatMoney(now); } }, { key: 'sold', label: 'Sold, 30 days', right: true, cell: (one) => formatNumber(one.sold) },
                        { key: 'do', label: 'Change', cell: (one) => <span className="flex items-center gap-2"><Button look="line" className="px-3.5" aria-label={`Price of ${one.name}`} onClick={() => setOpen({ what: 'price', product: one })}>Price</Button><Toggle on={one.on} label={`${one.name} on sale`} onChange={(on) => turn(one.id, on)} /></span> },
                    ]} />
                    <Button look="line" className="mt-3" onClick={() => setOpen({ what: 'add', kind: 'credits' })}><Plus size={18} aria-hidden />Add a pack</Button>
                </Card>
                <Card title="Advert spots">
                    <DataTable caption="Advert spots" rows={spots} rowKey={(one) => one.id} empty={<Empty title="No spots on sale">Four places on each property page, priced by postcode.</Empty>} columns={[
                        { key: 'name', label: 'Spot', cell: (one) => <span className="font-semibold">{one.name}</span> }, { key: 'price', label: 'For 30 days', cell: (one) => { const rows = one.prices.find((price) => price.id === one.now)?.rows; const all = rows?.find((row) => !row.postcode)?.amount; return !rows ? 'Not set' : <>{all === undefined ? 'Only some postcodes' : formatMoney(all)}{rows.some((row) => row.postcode) && all !== undefined && <span className="block text-ink-soft">Own price in {rows.filter((row) => row.postcode).length} {rows.filter((row) => row.postcode).length === 1 ? 'postcode' : 'postcodes'}</span>}</>; } }, { key: 'sold', label: 'Sold, 30 days', right: true, cell: (one) => formatNumber(one.sold) },
                        { key: 'do', label: 'Change', cell: (one) => <span className="flex items-center gap-2"><Button look="line" className="px-3.5" aria-label={`Price of ${one.name}`} onClick={() => setOpen({ what: 'price', product: one })}>Price</Button><Toggle on={one.on} label={`${one.name} on sale`} onChange={(on) => turn(one.id, on)} /></span> },
                    ]} />
                    {spots.length === 0 && <Button look="line" className="mt-3" onClick={() => router.post('/admin/packages/spots', {}, { preserveScroll: true })}><Plus size={18} aria-hidden />Add the four spots</Button>}
                </Card>
                <Card title="Seen first">
                    <DataTable caption="Boost, Featured and Early Access" rows={seen} rowKey={(one) => one.id} empty={<Empty title="Nothing on sale yet">Boosts and featured homes for agents, and Early Access for buyers.</Empty>} columns={[
                        { key: 'name', label: 'What', cell: (one) => <span className="font-semibold">{one.name}<span className="block text-sm font-normal text-ink-soft">{one.rule.days} days</span></span> }, { key: 'price', label: 'Price', right: true, cell: (one) => { const now = one.prices.find((price) => price.id === one.now)?.rows.find((row) => !row.postcode)?.amount; return now === undefined ? 'Not set' : formatMoney(now); } }, { key: 'sold', label: 'Sold, 30 days', right: true, cell: (one) => formatNumber(one.sold) },
                        { key: 'do', label: 'Change', cell: (one) => <span className="flex items-center gap-2"><Button look="line" className="px-3.5" aria-label={`Price of ${one.name}`} onClick={() => setOpen({ what: 'price', product: one })}>Price</Button><Toggle on={one.on} label={`${one.name} on sale`} onChange={(on) => turn(one.id, on)} /></span> },
                    ]} />
                    {seen.length === 0 ? <Button look="line" className="mt-3" onClick={() => router.post('/admin/packages/seen', {}, { preserveScroll: true })}><Plus size={18} aria-hidden />Add the usual ones</Button> : <div className="mt-3 flex flex-wrap gap-2.5">{(Object.keys(seenNames) as Seen[]).map((kind) => <Button key={kind} look="line" onClick={() => setOpen({ what: 'add', kind })}><Plus size={18} aria-hidden />{seenNames[kind]}</Button>)}</div>}
                </Card>
                <Card title="Discount codes">
                    {!codesOn && <div className="mb-3"><Notice>The box for a code is Off. Turn it on in Switches and settings.</Notice></div>}
                    <DataTable caption="Discount codes" rows={codes} rowKey={(one) => one.id} empty={<Empty title="No codes yet">Good for a launch, or for an agency that moves to you.</Empty>} columns={[
                        { key: 'code', label: 'Code', cell: (one) => <span><strong>{one.code}</strong><span className="block font-normal text-ink-soft">{products.find((some) => some.id === one.product)?.name ?? 'Everything'}</span></span> }, { key: 'off', label: 'Off', cell: (one) => (one.percent !== null ? `${one.percent}%` : formatMoney(one.amount ?? 0)) },
                        { key: 'used', label: 'Used', right: true, cell: (one) => `${formatNumber(one.used)}${one.most ? ` of ${formatNumber(one.most)}` : ''}` }, { key: 'ends', label: 'Ends', cell: (one) => (one.on ? (one.ends ? formatDay(one.ends) : 'No end') : <Badge>Ended</Badge>) },
                        { key: 'do', label: 'Change', cell: (one) => (one.on ? <Button look="line" className="px-3.5" aria-label={`End ${one.code}`} onClick={() => router.delete(`/admin/packages/codes/${one.id}`, { preserveScroll: true })}>End</Button> : null) },
                    ]} />
                    <Button look="line" className="mt-3" onClick={() => setOpen({ what: 'code' })}><Plus size={18} aria-hidden />Add a code</Button>
                </Card>
            </div>}
            <Dialog title={open?.what === 'edit' ? open.product.name : open?.what === 'add' && open.kind !== 'listing' ? (isSeen(open.kind) ? `Add ${seenNames[open.kind]}` : 'Add a pack') : 'Add a package'} open={open?.what === 'edit' || open?.what === 'add'} onClose={close}>{(open?.what === 'edit' || open?.what === 'add') && <Edit {...props} product={'product' in open ? open.product : undefined} kind={'product' in open ? open.product.kind : open.kind} done={close} />}</Dialog>
            <Dialog title={open?.what === 'price' ? `Price of ${open.product.name}` : ''} open={open?.what === 'price'} onClose={close}>{open?.what === 'price' && <SetPrice product={open.product} campaign={campaigns.find((one) => one.value === open.product.rule.campaign)} done={close} />}</Dialog>
            <Dialog title="Add a code" open={open?.what === 'code'} onClose={close}><AddCode products={products} done={close} /></Dialog>
        </>
    );
}

const turn = (id: number, on: boolean) => router.put(`/admin/packages/${id}/switch`, { on }, { preserveScroll: true });

function Box({ one, campaigns, kinds, open }: { one: Product; campaigns: Campaign[]; kinds: Props['kinds']; open: (open: Open) => void }) {
    const campaign = campaigns.find((some) => some.value === one.rule.campaign);
    const now = one.prices.find((price) => price.id === one.now);
    const planned = one.prices.filter((price) => price.id !== one.now && (!now || price.from > now.from));
    return (
        <Card className="flex flex-col">
            <div className="flex items-start justify-between gap-3"><h2 className="text-xl font-bold">{one.name}{campaign && campaign.label !== one.name && <span className="block text-base font-normal text-ink-soft">{campaign.label}</span>}</h2><Toggle on={one.on} label={`${one.name} on sale`} onChange={(on) => turn(one.id, on)} /></div>
            <p className="mt-2">{one.words}</p>
            <dl className="my-4 grid grid-cols-[auto_1fr] gap-x-4 gap-y-2"><dt className="text-ink-soft">For</dt><dd className="text-right">{one.rule.kinds.length === 0 ? (campaign?.rental ? 'Every rental' : 'Every sale') : one.rule.kinds.map((kind) => kinds.find((some) => some.value === kind)?.label).join(', ')}</dd><dt className="text-ink-soft">AI credits with it</dt><dd className="text-right">{one.rule.credits || 'None'}</dd><dt className="text-ink-soft">Sold, 30 days</dt><dd className="text-right">{formatNumber(one.sold)}</dd></dl>
            <div className="mb-4 rounded-control bg-canvas p-3.5">{now ? <><p className="mb-1 font-semibold">Price since {formatDay(now.from)}</p>{now.rows.slice(0, 3).map((row, index) => <p key={index}>{line(row, campaign?.rental ?? false)}</p>)}{now.rows.length > 3 && <p className="text-ink-soft">And {now.rows.length - 3} more lines</p>}</> : <p className="font-semibold text-warn">No price yet</p>}{planned.map((price) => <p key={price.id} className="mt-1.5 text-action-dark">New price from {formatDay(price.from)}</p>)}</div>
            <div className="mt-auto flex gap-2 *:flex-1"><Button look="line" aria-label={`Price of ${one.name}`} onClick={() => open({ what: 'price', product: one })}>Price</Button><Button look="line" aria-label={`Rules of ${one.name}`} onClick={() => open({ what: 'edit', product: one })}>Rules</Button></div>
        </Card>
    );
}

function Edit({ campaigns, kinds, product, kind, done }: Props & { product?: Product; kind: Product['kind']; done: () => void }) {
    const form = useForm({ kind, name: product?.name ?? '', summary: product?.summary ?? '', points: product?.points.join('\n') ?? '', campaign: product?.rule.campaign ?? campaigns[0]?.value ?? '', first: String(product?.rule.first ?? 50), days: String(product?.rule.days || 20), kinds: product?.rule.kinds ?? [], credits: String(product?.rule.credits ?? 0), endsFree: product?.rule.endsFree ?? false, gift: product?.rule.gift == null ? '' : String(product.rule.gift / 100) });
    const campaign = campaigns.find((one) => one.value === form.data.campaign);
    const text = (key: 'name' | 'summary' | 'first' | 'days' | 'credits' | 'gift') => ({ value: form.data[key], error: form.errors[key], onChange: (event: { target: { value: string } }) => form.setData(key, event.target.value) });
    const send = () => { form.transform((now) => ({ ...now, campaign: kind === 'listing' ? now.campaign : null })); if (product) form.put(`/admin/packages/${product.id}`, { preserveScroll: true, onSuccess: done }); else form.post('/admin/packages', { preserveScroll: true, onSuccess: done }); };
    return (
        <form className="space-y-4" onSubmit={(event) => { event.preventDefault(); send(); }}>
            {kind === 'listing' && <SelectField label="Works like" options={campaigns.map((one) => ({ value: one.value, label: one.label }))} value={form.data.campaign} onChange={(event) => form.setData('campaign', event.target.value)} error={form.errors.campaign} />}
            <TextField label="Name" required maxLength={60} {...text('name')} />
            {kind === 'listing' && <>
                <TextField label="One line about it" maxLength={160} {...text('summary')} />
                <TextArea label="What you get" help="One on each line, up to 8" rows={3} value={form.data.points} onChange={(event) => form.setData('points', event.target.value)} error={form.errors.points} />
                <div className="grid grid-cols-2 gap-3"><TextField label="First payment (%)" required inputMode="numeric" {...text('first')} />{campaign?.byDay && <TextField label="Over how many days" required inputMode="numeric" {...text('days')} />}</div>
                <fieldset><legend className="mb-1.5 font-medium">For <span className="font-normal text-ink-soft">none ticked is every kind</span></legend><div className="flex flex-wrap gap-2">{kinds.map((one) => <label key={one.value} className={`flex min-h-11 cursor-pointer items-center gap-2 rounded-pill border px-4 ${form.data.kinds.includes(one.value) ? 'border-action bg-action-soft font-medium' : 'border-line-strong'}`}><input type="checkbox" className="size-4.5 accent-action" checked={form.data.kinds.includes(one.value)} onChange={(event) => form.setData('kinds', event.target.checked ? [...form.data.kinds, one.value] : form.data.kinds.filter((some) => some !== one.value))} />{one.label}</label>)}</div></fieldset>
                {!campaign?.rental && <SelectField label="If the home is taken off the market" options={[{ value: '0', label: 'The rest is due then' }, { value: '1', label: 'Nothing more is charged' }]} value={form.data.endsFree ? '1' : '0'} onChange={(event) => form.setData('endsFree', event.target.value === '1')} />}
            </>}
            {kind === 'listing' && <TextField label="Gift to a group when the home is sold ($)" help="Only when the seller picked a group. Empty: the sum in Settings." inputMode="numeric" {...text('gift')} />}
            {isSeen(kind) && <TextField label="How many days" required inputMode="numeric" {...text('days')} />}
            {!isSeen(kind) && <TextField label={kind === 'credits' ? 'How many credits' : 'AI credits that come with it'} required inputMode="numeric" {...text('credits')} />}
            <Button type="submit" busy={form.processing} className="w-full">{product ? 'Save' : 'Add'}</Button>
        </form>
    );
}

function SetPrice({ product, campaign, done }: { product: Product; campaign?: Campaign; done: () => void }) {
    const today = new Intl.DateTimeFormat('en-CA', { timeZone: 'Australia/Melbourne' }).format(new Date());
    const form = useForm({ starts_on: today, table: table(product.prices.find((one) => one.id === product.now)?.rows ?? []) });
    return (
        <form className="space-y-4" onSubmit={(event) => { event.preventDefault(); form.post(`/admin/packages/${product.id}/prices`, { preserveScroll: true, onSuccess: done }); }}>
            {product.kind === 'listing' ? <div className="space-y-2 rounded-control bg-canvas p-3.5"><p><strong>Copy it from Excel and paste it here.</strong> Each line: {campaign?.rental ? 'weekly rent' : 'property price'} up to, then the fee in dollars.</p><pre className="font-sans">300000   600{'\n'}350000   650</pre><p>Or two percentages: the listing fee and the marketing bonus{campaign?.byDay ? ', of the home’s own price' : ', of the amount on that line'}.</p><pre className="font-sans">500000   0.08   0.06</pre><p>Above the last line, the last line counts.</p></div> : product.kind === 'advert' || product.kind === 'featured' ? <div className="space-y-2 rounded-control bg-canvas p-3.5"><p>One amount for every postcode, then a line for each postcode with its own price. With GST, for {product.kind === 'advert' ? 30 : product.rule.days} days.</p><pre className="font-sans">90{'\n'}3220   120</pre></div> : <p>One amount in dollars, with GST.</p>}
            {['listing', 'advert', 'featured'].includes(product.kind) ? <TextArea label="Prices, with GST" required rows={8} value={form.data.table} onChange={(event) => form.setData('table', event.target.value)} error={form.errors.table} className="font-mono" /> : <TextField label="Price ($)" required inputMode="decimal" value={form.data.table} onChange={(event) => form.setData('table', event.target.value)} error={form.errors.table} />}
            <TextField label="Starts on" type="date" required min={today} value={form.data.starts_on} onChange={(event) => form.setData('starts_on', event.target.value)} error={form.errors.starts_on} />
            <Button type="submit" busy={form.processing} className="w-full">Set the price</Button>
        </form>
    );
}

function AddCode({ products, done }: { products: Product[]; done: () => void }) {
    const form = useForm({ code: '', way: 'percent', value: '', product: '', ends_on: '', most: '' });
    const text = (key: 'code' | 'value' | 'ends_on' | 'most') => ({ value: form.data[key], error: form.errors[key], onChange: (event: { target: { value: string } }) => form.setData(key, event.target.value) });
    return (
        <form className="space-y-4" onSubmit={(event) => { event.preventDefault(); form.transform((now) => Object.fromEntries(Object.entries(now).map(([key, value]) => [key, value || null])) as typeof now); form.post('/admin/packages/codes', { preserveScroll: true, onSuccess: done }); }}>
            <TextField label="Code" required maxLength={30} placeholder="GEELONG50" {...text('code')} />
            <div className="grid grid-cols-2 gap-3"><SelectField label="Takes off" options={[{ value: 'percent', label: 'Percent of the fee' }, { value: 'amount', label: 'Dollars now' }]} value={form.data.way} onChange={(event) => form.setData('way', event.target.value)} /><TextField label={form.data.way === 'percent' ? 'Percent' : 'Dollars'} required inputMode="numeric" {...text('value')} /></div>
            <SelectField label="For" options={[{ value: '', label: 'Everything' }, ...products.map((one) => ({ value: String(one.id), label: one.name }))]} value={form.data.product} onChange={(event) => form.setData('product', event.target.value)} />
            <div className="grid grid-cols-2 gap-3"><TextField label="Last day" type="date" {...text('ends_on')} /><TextField label="How many times" help="Empty is no limit" inputMode="numeric" {...text('most')} /></div>
            <Button type="submit" busy={form.processing} className="w-full">Add the code</Button>
        </form>
    );
}

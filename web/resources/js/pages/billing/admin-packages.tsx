import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { useState, type ReactNode } from 'react';
import { formatDay, formatMoney, formatNumber } from '@/lib/format';
import { Button, ButtonLink } from '@/ui/button';
import { Badge, Card, Empty, Notice, PageTitle } from '@/ui/card';
import { RankBars } from '@/ui/charts';
import { DataTable } from '@/ui/data-table';
import { Dialog } from '@/ui/dialog';
import { SelectField, TextField, Toggle } from '@/ui/field';
import { Lock, HandCoins, BadgeCheck, Check, CircleDollarSign, Eye, Gift, House, Megaphone, PencilLine, Plus, Rocket, Sparkles, X, type LucideIcon } from '@/ui/icons';
import { KpiGrid } from '@/ui/kpi';
import { TextArea } from '@/ui/text-area';
import { SettingRows, type SettingRow } from '@/ui/setting-rows';
import { Chips } from '../sharing/tabs';
import { AdvertGuide } from '../adverts/guide';
import { empty, fee, isSeen, pasted, seenNames, shape, toLines, toTable, type Campaign, type Line, type Product, type Seen } from './packages';

type Code = { id: number; code: string; percent: number | null; amount: number | null; product: number | null; ends: string | null; most: number | null; used: number; on: boolean };
type Props = { numbers: { homes: SettingRow[]; seen: SettingRow[] }; campaigns: Campaign[]; kinds: { value: string; label: string }[]; products: Product[]; codesOn: boolean; codes: Code[] };
type Open = { what: 'edit' | 'price' | 'see'; product: Product } | { what: 'add'; kind: 'listing' | 'credits' | 'offers' | Seen } | { what: 'code' } | null;
type Part = 'homes' | 'early' | 'seen' | 'offers' | 'credits' | 'adverts' | 'codes';

const part = (kind: Product['kind']): Part => (kind === 'listing' ? 'homes' : kind === 'early' ? 'early' : isSeen(kind) ? 'seen' : kind === 'credits' ? 'credits' : kind === 'offers' ? 'offers' : 'adverts');
const about: Record<Part, { label: string; words: string; icon: LucideIcon; colour: string }> = {
    homes: { label: 'Packages for homes', words: 'An agent or seller picks one of these for each home.', icon: House, colour: 'bg-[#e6f0ff] text-[#0b5fe0]' },
    early: { label: 'Early Access', words: 'What members pay to see homes before everyone. A founding price goes up by itself on the day you choose.', icon: Lock, colour: 'bg-[#e8ecff] text-[#3446b8]' },
    seen: { label: 'Boost and Featured', words: 'Extra for a home that is live already.', icon: Rocket, colour: 'bg-[#fff3dc] text-[#a86400]' },
    offers: { label: 'Taking offers', words: 'An agent or seller picks one before a home takes offers. A price of 0 is free. With none on sale, taking offers is free for everyone.', icon: HandCoins, colour: 'bg-[#ece9fd] text-[#5b46c9]' },
    credits: { label: 'AI credits', words: 'Everyone starts each month with free credits. These are for more.', icon: Sparkles, colour: 'bg-[#e3f5ec] text-[#12805c]' },
    adverts: { label: 'Advert spots', words: 'Six places on each property page, two of them in the photo view.', icon: Megaphone, colour: 'bg-[#fdeaec] text-[#c4283a]' },
    codes: { label: 'Discount codes', words: 'Good for a launch, or for an agency that moves to you.', icon: Gift, colour: 'bg-[#e2f4fd] text-[#0277a8]' },
};
const nowOf = (one: Product) => one.prices.find((price) => price.id === one.now);

/** The price in a few words, as on a price list. */
function priceWords(one: Product): string | null {
    const rows = nowOf(one)?.rows;
    if (rows?.[0]?.less) return `${rows[0].less}% less`;
    if (!rows || rows.length === 0) return null;
    const sums = rows.map((row) => row.amount).filter((sum) => sum !== undefined);
    if (sums.length === 0) return `${rows[0]?.list}% and ${rows[0]?.social}%`;
    const [low, high] = [Math.min(...sums), Math.max(...sums)];
    return low === high ? formatMoney(low) : `${formatMoney(low)} to ${formatMoney(high)}`;
}

export default function Packages(props: Props) {
    const { numbers, campaigns, kinds, products, codesOn, codes } = props;
    const errors = usePage().props.errors as Record<string, string>;
    const [open, setOpen] = useState<Open>(null);
    const { url } = usePage();
    const asked = new URLSearchParams(url.split('?')[1] ?? '').get('show');
    const seen: Part = asked !== null && asked in about ? (asked as Part) : 'homes';
    const setSeen = (key: Part) => router.get('/admin/packages', { show: key }, { preserveScroll: true, preserveState: true, only: ['nothing'] });
    const [guide, setGuide] = useState(false);
    const close = () => setOpen(null);
    /** Agents raise the SNB by a sum they type, so the products with a fixed price are not for sale and do not stand here. */
    const bySnb = numbers.seen.length > 0;
    const here = products.filter((one) => part(one.kind) === seen && !(bySnb && seen === 'seen'));
    const on = products.filter((one) => one.on);
    const bare = products.filter((one) => one.now === null);
    const sold = products.filter((one) => one.sold > 0).sort((one, two) => two.sold - one.sold);
    const taken = products.reduce((sum, one) => sum + one.taken, 0);
    const { words, icon, colour } = about[seen];
    const count = (key: Part) => (key === 'seen' && bySnb ? numbers.seen.length : products.filter((one) => part(one.kind) === key).length);
    const add: ReactNode = seen === 'homes' ? <ButtonLink href="/admin/packages/home/new"><Plus size={19} aria-hidden />Add a package</ButtonLink>
        : seen === 'credits' ? <Button onClick={() => setOpen({ what: 'add', kind: 'credits' })}><Plus size={19} aria-hidden />Add a pack</Button>
            : seen === 'offers' ? <ButtonLink href="/admin/packages/plan/offers/new"><Plus size={19} aria-hidden />Add a plan</ButtonLink>
                : seen === 'codes' ? <Button onClick={() => setOpen({ what: 'code' })}><Plus size={19} aria-hidden />Add a code</Button>
                : seen === 'seen' && bySnb ? undefined : seen === 'seen' ? <Button onClick={() => setOpen({ what: 'add', kind: 'boost' })}><Plus size={19} aria-hidden />Add one</Button>
                    : seen === 'early' ? <ButtonLink href="/admin/packages/plan/early/new"><Plus size={19} aria-hidden />Add a plan</ButtonLink>
                        : seen === 'adverts' ? <Button look="line" onClick={() => setGuide(true)}><Eye size={19} aria-hidden />Layout and sizes</Button> : undefined;
    return (
        <>
            <Head title={about[seen].label} />
            <PageTitle title={about[seen].label} actions={add}>What people can buy, and for how much. Homes already sold keep the price and rules they had.</PageTitle>
            <KpiGrid items={[
                { label: 'On sale', value: `${on.length} of ${products.length}`, note: products.length === 0 ? 'Start below' : 'Customers see only these', tone: on.length > 0 ? 'good' : 'warn' },
                { label: 'Money taken, 30 days', value: formatMoney(taken), note: 'With GST', tone: taken > 0 ? 'good' : 'plain' },
                { label: 'Sold in 30 days', value: formatNumber(products.reduce((sum, one) => sum + one.sold, 0)), note: sold[0] ? `Most: ${sold[0].name}` : 'Nothing yet', tone: 'plain' },
                { label: 'Without a price', value: formatNumber(bare.length), note: bare.length === 0 ? 'All have one' : 'They cannot be sold', tone: bare.length === 0 ? 'good' : 'warn' },
            ]} />
            {errors.on && <div className="mb-4"><Notice tone="bad">{errors.on}</Notice></div>}
            <div className="mb-4"><Chips label="What to see" items={(Object.keys(about) as Part[]).map((key) => ({ key, label: about[key].label, total: key === 'codes' ? codes.filter((one) => one.on).length : count(key) }))} value={seen} onChange={setSeen} /></div>
            <p className="mb-4 text-ink-soft">{words}</p>
            {seen === 'homes' && <div className="mb-4 lg:mb-5"><SettingRows title="Rules for all listing packages" rows={numbers.homes} /></div>}
            {seen === 'seen' && numbers.seen.length > 0 && <div className="mb-4 grid gap-4 lg:mb-5"><SettingRows title="Boost by raising the SNB" rows={numbers.seen} /><Notice>Agents type how much the SNB goes up, on the page Boost property ranking. Boosts with a fixed price and days are not sold any more. What was bought runs to its end.</Notice></div>}
            {seen !== 'codes' && !(bySnb && seen === 'seen') && (here.length === 0 ? <Card><Start part={seen} /></Card> : <ul className={`grid gap-4 md:grid-cols-2 lg:gap-5 ${here.length > 4 || here.length === 3 ? 'xl:grid-cols-3' : here.length === 4 ? '2xl:grid-cols-4' : ''}`}>{here.map((one) => <Box key={one.id} one={one} campaigns={campaigns} kinds={kinds} icon={icon} colour={colour} open={setOpen} />)}</ul>)}
            {seen === 'codes' && <Card>
                {!codesOn && <div className="mb-3"><Notice>The box for a code is Off. Turn it on in Switches and settings.</Notice></div>}
                <DataTable caption="Discount codes" rows={codes} rowKey={(one) => one.id} empty={<Empty title="No codes yet" icon={Gift}>Press Add a code. You choose how much, for what, and until when.</Empty>} columns={[
                    { key: 'code', label: 'Code', cell: (one) => <span><strong>{one.code}</strong><span className="block font-normal text-ink-soft">{products.find((some) => some.id === one.product)?.name ?? 'Everything'}</span></span> }, { key: 'off', label: 'Takes off', cell: (one) => (one.percent !== null ? `${one.percent}%` : formatMoney(one.amount ?? 0)) },
                    { key: 'used', label: 'Used', right: true, cell: (one) => `${formatNumber(one.used)}${one.most ? ` of ${formatNumber(one.most)}` : ''}` }, { key: 'ends', label: 'Ends', cell: (one) => (one.on ? (one.ends ? formatDay(one.ends) : 'No end') : <Badge>Ended</Badge>) },
                    { key: 'do', label: 'Change', cell: (one) => (one.on ? <Button look="line" className="px-3.5" aria-label={`End ${one.code}`} onClick={() => router.delete(`/admin/packages/codes/${one.id}`, { preserveScroll: true })}>End</Button> : null) },
                ]} />
            </Card>}
            {sold.length > 1 && <div className="mt-4 lg:mt-5"><Card title="Sold most" note="last 30 days"><RankBars items={sold.slice(0, 8).map((one) => ({ label: one.name, value: one.sold }))} /></Card></div>}
            <Dialog title={open?.what === 'edit' ? open.product.name : open?.what === 'add' && open.kind !== 'listing' ? (open.kind === 'offers' ? 'Add a plan' : isSeen(open.kind) ? 'Add one' : 'Add a pack') : 'Add a package'} open={open?.what === 'edit' || open?.what === 'add'} onClose={close} wide={open?.what === 'edit' ? open.product.kind === 'listing' : open?.what === 'add' && open.kind === 'listing'}>
                {open?.what === 'add' && isSeen(open.kind) && <div className="mb-4"><Chips label="What kind" items={(Object.keys(seenNames) as Seen[]).filter((key) => (key === 'early') === (open.kind === 'early')).map((key) => ({ key, label: seenNames[key] }))} value={open.kind} onChange={(kind) => setOpen({ what: 'add', kind })} /></div>}
                {(open?.what === 'edit' || open?.what === 'add') && <Edit key={'kind' in open ? open.kind : open.product.id} campaigns={campaigns} kinds={kinds} product={'product' in open ? open.product : undefined} kind={'product' in open ? open.product.kind : open.kind} done={close} />}
            </Dialog>
            <Dialog title={open?.what === 'price' ? `Price of ${open.product.name}` : ''} open={open?.what === 'price'} onClose={close}>{open?.what === 'price' && <SetPrice product={open.product} campaign={campaigns.find((one) => one.value === open.product.rule.campaign)} done={close} />}</Dialog>
            <Dialog title="Customers see this" open={open?.what === 'see'} onClose={close}>{open?.what === 'see' && <><Sold name={open.product.name} summary={open.product.summary} points={open.product.points} credits={open.product.rule.credits} price={priceWords(open.product)} rental={campaigns.find((one) => one.value === open.product.rule.campaign)?.rental ?? false} words={open.product.words} />{!open.product.on && <p className="mt-4 text-ink-soft">It is not on sale, so nobody sees it yet.</p>}</>}</Dialog>
            <Dialog title="Where adverts stand" open={guide} onClose={() => setGuide(false)} wide>{guide && <AdvertGuide />}</Dialog>
            <Dialog title="Add a code" open={open?.what === 'code'} onClose={close}><AddCode products={products} done={close} /></Dialog>
        </>
    );
}

const turn = (id: number, on: boolean) => router.put(`/admin/packages/${id}/switch`, { on }, { preserveScroll: true });

/** Nothing here yet: the usual ones come with one press. */
function Start({ part: here }: { part: Exclude<Part, 'codes'> }) {
    const [title, words, button, address] = ({
        homes: ['Start with the four packages', 'Extended Sale, Accelerated, Phased Release and Extended Rent, with their usual rules. You set the prices.', 'Add the four packages', 'starter'],
        early: ['No plan yet', 'Four plans: a month, three months, half a year and a year. You set the prices.', 'Add the usual ones', 'seen'],
        seen: ['Nothing on sale yet', 'Boost, Featured and Early Access, with the usual number of days. You set the prices.', 'Add the usual ones', 'seen'],
        offers: ['Taking offers is free now', 'Add the usual two plans: 30 days, and a year. You set the prices, and 0 is free.', 'Add the two plans', 'offers'],
        adverts: ['No spots on sale', 'Six places on each property page. Each can have its own price by postcode.', 'Add the six spots', 'spots'],
        credits: ['No packs yet', 'They come with the four packages, or press Add a pack.', null, ''],
    } as const)[here];
    return <><Empty title={title} icon={about[here].icon}>{words}</Empty>{button && <div className="flex justify-center pb-4"><Button onClick={() => router.post(`/admin/packages/${address}`, {}, { preserveScroll: true })}>{button}</Button></div>}</>;
}

/** Every product looks the same, so once you know one, you know all. */
function Box({ one, campaigns, kinds, icon: Icon, colour, open }: { one: Product; campaigns: Campaign[]; kinds: Props['kinds']; icon: LucideIcon; colour: string; open: (open: Open) => void }) {
    const campaign = campaigns.find((some) => some.value === one.rule.campaign);
    const now = nowOf(one);
    const next = one.prices.find((price) => price.id !== one.now && (!now || price.from > now.from));
    const price = priceWords(one);
    const own = now?.rows.filter((row) => row.postcode).length ?? 0;
    const facts: [string, string][] = one.kind === 'listing' ? [['Bought by', one.rule.for === 'agent' ? 'Agents' : one.rule.for === 'seller' ? 'Sellers' : 'Agents and sellers'], ['For', one.rule.kinds.length === 0 ? (campaign?.rental ? 'Every rental' : 'Every sale') : one.rule.kinds.map((kind) => kinds.find((some) => some.value === kind)?.label).join(', ')], ['AI credits with it', one.rule.credits ? formatNumber(one.rule.credits) : 'None']]
        : one.kind === 'offers' ? [['For', one.rule.kinds.length === 0 ? 'Every home for sale' : one.rule.kinds.map((kind) => kinds.find((some) => some.value === kind)?.label).join(', ')], ['Runs for', `${one.rule.days} days`]] : one.kind === 'credits' ? [['Credits', formatNumber(one.rule.credits)]] : [['Shows for', `${one.rule.days} days`], ...(shape(one.kind) === 'postcodes' ? [['Own price in', own === 0 ? 'No postcode' : `${own} ${own === 1 ? 'postcode' : 'postcodes'}`] as [string, string]] : [])];
    const base = 'flex min-h-11 items-center justify-center gap-1.5 rounded-control border px-2 font-semibold';
    return (
        <li className="flex"><Card className="flex w-full flex-col">
            <div className="flex items-start gap-3.5"><span aria-hidden className={`grid size-12 shrink-0 place-items-center rounded-xl ${colour}`}><Icon size={23} /></span><div className="min-w-0 flex-1"><h2 className="text-lg leading-tight font-bold">{one.name}</h2><p className="mt-1.5">{one.on ? <Badge tone="good"><BadgeCheck size={15} aria-hidden />On sale</Badge> : price === null ? <Badge tone="warn">Set a price first</Badge> : <Badge>Not on sale</Badge>}</p></div><Toggle on={one.on} label={`${one.name} on sale`} onChange={(on) => (price === null && on ? open({ what: 'price', product: one }) : turn(one.id, on))} /></div>
            <p className="mt-4 text-2xl font-bold tracking-tight">{price ?? '–'}</p>
            <p className="text-sm text-ink-soft">{price === null ? 'Set a price first. Then you can switch it on.' : one.kind === 'listing' ? campaign?.plain ? 'than the normal package, Extended Sale' : `By the ${campaign?.rental ? 'weekly rent' : 'price of the home'}, with GST` : 'With GST'}{next && <span className="block font-medium text-action-dark">New price from {formatDay(next.from)}</span>}</p>
            {one.kind === 'listing' && <p className="mt-3">{one.words}</p>}{one.kind === 'offers' && one.summary && <p className="mt-3">{one.summary}</p>}
            <dl className="mt-3 mb-4 grid grid-cols-[auto_1fr] gap-x-4 gap-y-1.5">{[...facts, ['Sold, 30 days', one.sold === 0 ? 'None' : `${formatNumber(one.sold)}, ${formatMoney(one.taken)}`]].map(([name, value]) => <div key={name} className="col-span-2 grid grid-cols-subgrid"><dt className="text-ink-soft">{name}</dt><dd className="text-right font-medium">{value}</dd></div>)}</dl>
            <div className="mt-auto grid grid-cols-3 gap-2">
                {campaign?.plain ? <Link href={`/admin/packages/home/${one.id}`} aria-label={`Price of ${one.name}`} className={`${base} border-line-strong hover:bg-canvas`}><CircleDollarSign size={17} aria-hidden />Price</Link> : <button type="button" aria-label={`Price of ${one.name}`} onClick={() => open({ what: 'price', product: one })} className={`${base} ${price === null ? 'border-action bg-action text-white hover:bg-action-dark' : 'border-line-strong hover:bg-canvas'}`}><CircleDollarSign size={17} aria-hidden />Price</button>}
                {one.kind === 'advert' ? <span /> : ['listing', 'early', 'offers'].includes(one.kind) ? <Link href={one.kind === 'listing' ? `/admin/packages/home/${one.id}` : `/admin/packages/plan/${one.id}`} aria-label={`Edit ${one.name}`} className={`${base} border-line-strong hover:bg-canvas`}><PencilLine size={17} aria-hidden />Edit</Link> : <button type="button" aria-label={`Edit ${one.name}`} onClick={() => open({ what: 'edit', product: one })} className={`${base} border-line-strong hover:bg-canvas`}><PencilLine size={17} aria-hidden />Edit</button>}
                <button type="button" aria-label={`View ${one.name}`} onClick={() => open({ what: 'see', product: one })} className={`${base} border-line-strong hover:bg-canvas`}><Eye size={17} aria-hidden />View</button>
            </div>
        </Card></li>
    );
}

/** The card as customers get it when they choose. */
function Sold({ name, summary, points, credits, price, rental, words }: { name: string; summary: string | null; points: string[]; credits: number; price: string | null; rental: boolean; words?: string }) {
    return (
        <div className="rounded-2xl border-2 border-action bg-surface p-5 shadow-[0_10px_30px_#0b6cf01f]">
            <strong className="block text-xl font-bold">{name}</strong>{summary && <p className="text-ink-soft">{summary}</p>}
            <p className="my-3 text-3xl font-bold tracking-tight">{price ?? 'Your price'}</p>
            {words && <p className="mb-3 text-sm text-ink-soft">{words}</p>}
            <ul className="grid gap-2">{[...points, ...(credits > 0 ? [`${formatNumber(credits)} AI credits`] : [])].map((one) => <li key={one} className="flex gap-2.5"><Check size={19} aria-hidden className="mt-0.5 shrink-0 text-good" />{one}</li>)}</ul>
            <span aria-hidden className="mt-4 grid min-h-12 place-items-center rounded-control bg-action font-semibold text-white">{rental ? 'List this rental' : 'Choose this'}</span>
            <p className="mt-2 text-center text-sm text-ink-soft">Only a picture of the button. It works on the page where people choose.</p>
        </div>
    );
}

function Edit({ campaigns, kinds, product, kind, done }: Pick<Props, 'campaigns' | 'kinds'> & { product?: Product; kind: Product['kind']; done: () => void }) {
    const form = useForm({ kind, name: product?.name ?? '', summary: product?.summary ?? '', points: product?.points.join('\n') ?? '', campaign: product?.rule.campaign ?? campaigns[0]?.value ?? '', first: String(product?.rule.first ?? 50), days: String(product?.rule.days || 20), kinds: product?.rule.kinds ?? [], credits: String(product?.rule.credits ?? 0), endsFree: product?.rule.endsFree ?? false, open: String(product?.rule.open ?? 50), gift: product?.rule.gift == null ? '' : String(product.rule.gift / 100) });
    const campaign = campaigns.find((one) => one.value === form.data.campaign);
    const text = (key: 'name' | 'summary' | 'first' | 'days' | 'credits' | 'gift' | 'open') => ({ value: form.data[key], error: form.errors[key], onChange: (event: { target: { value: string } }) => form.setData(key, event.target.value) });
    const send = () => { form.transform((now) => ({ ...now, campaign: kind === 'listing' ? now.campaign : null })); if (product) form.put(`/admin/packages/${product.id}`, { preserveScroll: true, onSuccess: done }); else form.post('/admin/packages', { preserveScroll: true, onSuccess: done }); };
    return (
        <div className={kind === 'listing' ? 'grid gap-6 md:grid-cols-[1.2fr_1fr] md:items-start' : ''}><form className="space-y-4" onSubmit={(event) => { event.preventDefault(); send(); }}>
            {kind === 'listing' && <SelectField label="Works like" options={campaigns.map((one) => ({ value: one.value, label: one.label }))} value={form.data.campaign} onChange={(event) => form.setData('campaign', event.target.value)} error={form.errors.campaign} />}
            <TextField label="Name" required maxLength={60} {...text('name')} />
            {kind === 'listing' && <>
                <TextField label="One line about it" maxLength={160} {...text('summary')} />
                <TextArea label="What you get" help="One on each line, up to 8" rows={3} value={form.data.points} onChange={(event) => form.setData('points', event.target.value)} error={form.errors.points} />
                <div className="grid grid-cols-2 gap-3"><TextField label="First payment (%)" required inputMode="numeric" {...text('first')} />{campaign?.byDay && <TextField label="Over how many days" required inputMode="numeric" {...text('days')} />}</div>
                {campaign?.byDay && Number(form.data.first) === 100 && <TextField label="For the listing itself (%)" required inputMode="numeric" help="The other part counts day by day. Unused days go back when the home sells." {...text('open')} />}
                <fieldset><legend className="mb-1.5 font-medium">For <span className="font-normal text-ink-soft">none ticked is every kind</span></legend><div className="flex flex-wrap gap-2">{kinds.map((one) => <label key={one.value} className={`flex min-h-11 cursor-pointer items-center gap-2 rounded-pill border px-4 ${form.data.kinds.includes(one.value) ? 'border-action bg-action-soft font-medium' : 'border-line-strong'}`}><input type="checkbox" className="size-4.5 accent-action" checked={form.data.kinds.includes(one.value)} onChange={(event) => form.setData('kinds', event.target.checked ? [...form.data.kinds, one.value] : form.data.kinds.filter((some) => some !== one.value))} />{one.label}</label>)}</div></fieldset>
                {!campaign?.rental && <SelectField label="If the home is taken off the market" options={[{ value: '0', label: campaign?.byDay && Number(form.data.first) === 100 ? 'For good: nothing goes back' : 'The rest is due then' }, { value: '1', label: campaign?.byDay && Number(form.data.first) === 100 ? 'For good: unused days go back' : 'Nothing more is charged' }]} value={form.data.endsFree ? '1' : '0'} onChange={(event) => form.setData('endsFree', event.target.value === '1')} />}
            </>}
            {kind === 'listing' && <TextField label="Gift to a group when the home is sold ($)" help="Only when the seller picked a group. Empty: the sum in Settings." inputMode="numeric" {...text('gift')} />}
            {kind === 'offers' && <>
                <TextField label="One line about it" maxLength={160} {...text('summary')} />
                <TextArea label="What you get" help="One on each line, up to 8" rows={3} value={form.data.points} onChange={(event) => form.setData('points', event.target.value)} error={form.errors.points} />
                <fieldset><legend className="mb-1.5 font-medium">For <span className="font-normal text-ink-soft">none ticked is every kind</span></legend><div className="flex flex-wrap gap-2">{kinds.map((one) => <label key={one.value} className={`flex min-h-11 cursor-pointer items-center gap-2 rounded-pill border px-4 ${form.data.kinds.includes(one.value) ? 'border-action bg-action-soft font-medium' : 'border-line-strong'}`}><input type="checkbox" className="size-4.5 accent-action" checked={form.data.kinds.includes(one.value)} onChange={(event) => form.setData('kinds', event.target.checked ? [...form.data.kinds, one.value] : form.data.kinds.filter((some) => some !== one.value))} />{one.label}</label>)}</div></fieldset>
            </>}
            {(isSeen(kind) || kind === 'offers') && <TextField label="How many days" required inputMode="numeric" {...text('days')} />}
            {!isSeen(kind) && kind !== 'offers' && <TextField label={kind === 'credits' ? 'How many credits' : 'AI credits that come with it'} required inputMode="numeric" {...text('credits')} />}
            <Button type="submit" busy={form.processing} className="w-full">{product ? 'Save' : 'Add'}</Button>
        </form>
        {kind === 'listing' && <div className="md:sticky md:top-0"><p className="mb-2 font-semibold">Customers see</p><Sold name={form.data.name || 'Name'} summary={form.data.summary} points={form.data.points.split('\n').filter((one) => one.trim())} credits={Number(form.data.credits) || 0} price={null} rental={campaign?.rental ?? false} /></div>}</div>
    );
}

/** Prices in a table, line by line. A sum at the end shows what a customer pays before anything is saved. */
function SetPrice({ product, campaign, done }: { product: Product; campaign?: Campaign; done: () => void }) {
    const today = new Intl.DateTimeFormat('en-CA', { timeZone: 'Australia/Melbourne' }).format(new Date());
    const how = shape(product.kind);
    const was = nowOf(product)?.rows ?? [];
    const [lines, setLines] = useState<Line[]>(() => (was.length > 0 ? toLines(was) : [empty]));
    const [percent, setPercent] = useState(() => was.some((row) => row.list !== undefined));
    const [paste, setPaste] = useState<string | null>(null);
    const [home, setHome] = useState(campaign?.rental ? '600' : '650000');
    const form = useForm({ starts_on: today, table: '', founding: '', until: '' });
    const isEarly = product.kind === 'early';
    const set = (at: number, more: Partial<Line>) => setLines(lines.map((one, index) => (index === at ? { ...one, ...more } : one)));
    const sum = how === 'homes' ? fee(lines, Number(home.replace(/[$,\s]/g, '')), percent, campaign?.byDay ?? false) : null;
    const box = 'min-h-12 w-full min-w-0 rounded-control border border-line-strong bg-surface px-3 text-right tabular-nums';
    const columns = how === 'one' ? 'grid-cols-1' : percent && how === 'homes' ? 'grid-cols-[1.3fr_1fr_1fr_2.75rem]' : 'grid-cols-[1.3fr_1fr_2.75rem]';
    const wrong = form.errors.table;
    const badLine = Number(/^Line (\d+):/.exec(wrong ?? '')?.[1] ?? 0) - 1;
    return (
        <form className="space-y-4" onSubmit={(event) => { event.preventDefault(); form.transform((now) => ({ ...now, founding: now.founding || null, until: now.until || null, table: toTable(lines, how, percent) }) as unknown as typeof now); form.post(`/admin/packages/${product.id}/prices`, { preserveScroll: true, onSuccess: done }); }}>
            {how === 'homes' && <Chips label="How you charge" items={[{ key: 'fee', label: 'A fee in dollars' }, { key: 'percent', label: 'Two percentages' }]} value={percent ? 'percent' : 'fee'} onChange={(key) => setPercent(key === 'percent')} />}
            {how === 'postcodes' && <p className="text-ink-soft">Leave the first postcode empty: that price is for all of Australia. Add a line for each postcode that costs more or less.</p>}
            {paste === null ? <div>
                {how !== 'one' && <div aria-hidden className={`mb-1.5 grid gap-2 text-sm font-medium text-ink-soft ${columns}`}><span>{how === 'postcodes' ? 'Postcode' : campaign?.rental ? 'Weekly rent up to ($)' : 'Home up to ($)'}</span><span>{percent && how === 'homes' ? 'Listing (%)' : 'Price ($)'}</span>{percent && how === 'homes' && <span>Bonus (%)</span>}</div>}
                <ul className="grid gap-2">{lines.map((one, at) => <li key={at} className={`grid gap-2 ${columns}`}>
                    {how !== 'one' && <input aria-label={`${how === 'postcodes' ? 'Postcode' : 'Up to'}, line ${at + 1}`} inputMode="numeric" value={one.mark} placeholder={how === 'postcodes' ? 'All' : '500000'} onChange={(event) => set(at, { mark: event.target.value })} className={`${box} ${badLine === at ? '!border-bad' : ''}`} />}
                    <input aria-label={how === 'one' ? 'Price in dollars, with GST' : `Price, line ${at + 1}`} inputMode="decimal" value={one.fee} placeholder={how === 'one' ? 'Price in dollars' : ''} onChange={(event) => set(at, { fee: event.target.value })} className={`${box} ${badLine === at ? '!border-bad' : ''}`} />
                    {percent && how === 'homes' && <input aria-label={`Bonus, line ${at + 1}`} inputMode="decimal" value={one.social} onChange={(event) => set(at, { social: event.target.value })} className={box} />}
                    {how !== 'one' && <button type="button" aria-label={`Remove line ${at + 1}`} disabled={lines.length === 1} onClick={() => setLines(lines.filter((_, index) => index !== at))} className="grid min-h-12 place-items-center rounded-control text-ink-soft hover:bg-canvas disabled:opacity-30"><X size={18} aria-hidden /></button>}
                </li>)}</ul>
                {how !== 'one' && <div className="mt-2.5 grid grid-cols-2 gap-2.5"><Button look="line" className="px-2" onClick={() => setLines([...lines, empty])}><Plus size={18} aria-hidden />Add a line</Button><Button look="line" className="px-2" onClick={() => setPaste('')}>Paste from Excel</Button></div>}
            </div> : <div><TextArea label="Copy the lines in Excel and paste them here" help="They take the place of the lines you have now" rows={7} className="font-mono" value={paste} onChange={(event) => setPaste(event.target.value)} /><div className="mt-2.5 grid grid-cols-2 gap-2.5"><Button look="line" className="px-2" onClick={() => setPaste(null)}>Back</Button><Button className="px-2" disabled={pasted(paste).length === 0} onClick={() => { const all = pasted(paste); setLines(all); if (how === 'homes') setPercent(all.some((one) => one.social !== '')); setPaste(null); }}>Use {pasted(paste).length} {pasted(paste).length === 1 ? 'line' : 'lines'}</Button></div></div>}
            {wrong && <p role="alert" className="font-medium text-bad">{wrong}</p>}
            {how === 'homes' && <div className="rounded-2xl bg-canvas p-4"><label className="flex flex-wrap items-center justify-between gap-2 font-medium">{campaign?.rental ? 'Try a weekly rent of $' : 'Try a home of $'}<input inputMode="numeric" value={home} onChange={(event) => setHome(event.target.value)} className="min-h-11 w-32 rounded-control border border-line-strong bg-surface px-3 text-right tabular-nums" /></label><p className="mt-2 flex items-baseline justify-between gap-3"><span className="text-ink-soft">The customer pays</span><strong className="text-2xl">{sum === null ? '–' : formatMoney(Math.round(sum * 100))}</strong></p>{sum !== null && !campaign?.rental && product.rule.first < 100 && <p className="flex justify-between gap-3 text-sm text-ink-soft"><span>Now {formatMoney(Math.round(sum * product.rule.first))}</span><span>Later {formatMoney(Math.round(sum * (100 - product.rule.first)))}{campaign?.byDay ? ' at most' : ''}</span></p>}</div>}
            {isEarly && <fieldset className="rounded-2xl bg-canvas p-4"><legend className="float-left mb-3 w-full font-semibold">Founding price, if you like</legend><div className="clear-both grid gap-4 sm:grid-cols-2"><TextField label="Founding price ($)" inputMode="decimal" value={form.data.founding} onChange={(event) => form.setData('founding', event.target.value)} error={form.errors.founding} /><TextField label="Until the end of" type="date" min={form.data.starts_on} value={form.data.until} onChange={(event) => form.setData('until', event.target.value)} error={form.errors.until} /></div><p className="mt-2 text-sm text-ink-soft">People pay the founding price until that day. The day after, the price above counts by itself. The page says both.</p></fieldset>}
            <TextField label="Starts on" type="date" required min={today} value={form.data.starts_on} onChange={(event) => form.setData('starts_on', event.target.value)} error={form.errors.starts_on} help="Prices are with GST. Homes already sold keep the old price." />
            <Button type="submit" busy={form.processing} disabled={paste !== null} className="w-full">Set the price</Button>
            {product.prices.length > 1 && <details className="text-ink-soft"><summary className="min-h-11 cursor-pointer py-2.5 font-medium text-action-dark">Older and planned prices</summary><ul>{product.prices.map((one) => <li key={one.id} className="flex justify-between gap-3 border-t border-line py-2"><span>From {formatDay(one.from)}</span><span>{one.id === product.now ? 'In use now' : `${one.rows.length} ${one.rows.length === 1 ? 'line' : 'lines'}`}</span></li>)}</ul></details>}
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
            <div className="grid grid-cols-2 gap-3"><TextField future label="Last day" type="date" {...text('ends_on')} /><TextField label="How many times" help="Empty is no limit" inputMode="numeric" {...text('most')} /></div>
            <Button type="submit" busy={form.processing} className="w-full">Add the code</Button>
        </form>
    );
}

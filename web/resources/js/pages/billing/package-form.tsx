import { Head, Link, useForm } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';
import { formatMoney, formatNumber } from '@/lib/format';
import { Button, ButtonLink } from '@/ui/button';
import { Card, Notice, PageTitle } from '@/ui/card';
import { SelectField, TextField, Toggle } from '@/ui/field';
import { ArrowLeft, Plus, Trash2 } from '@/ui/icons';
import { TextArea } from '@/ui/text-area';
import { Bar, levelNames as levels, Line, number, plain } from './levels';
import type { Campaign } from './packages';

type Saved = { upto?: number; amount?: number; list?: number; social?: number; less?: number; /** The rent for a year, as it was typed. */ year?: number };
type Tier = { upto: string; intro: string; social: string; fee: string };
type Props = {
    campaigns: Campaign[]; kinds: { value: string; label: string }[]; today: string; own: boolean; rentalBonus: boolean; rentalPayout: number;
    product: { id: number; name: string; summary: string | null; points: string; on: boolean; for: string | null; kinds: string[]; campaign: string; start: number; days: number; credits: number; gift: number | null; endsFree: boolean; from: string | null; rows: Saved[] } | null;
    /** What the normal package costs: Basic follows it. */ normal: { name: string; rows: { upto: number; cents: number }[] } | null;
    split: { admin: string; levels: string[]; social: string; raise: string };
};
const cents = (value: number) => formatMoney(Math.round(value * 100));
const empty: Tier = { upto: '', intro: '', social: '', fee: '' };

/** A row as it is saved: a fee in cents, or two percentages. The form shows both ways, so changing the way loses nothing. */
function toTier(row: Saved, isYearly: boolean): Tier {
    const upto = isYearly ? (row.year ?? (row.upto ?? 0) * 52) : (row.upto ?? 0);
    const fee = row.amount !== undefined ? row.amount / 100 : ((row.upto ?? 0) * ((row.list ?? 0) + (row.social ?? 0))) / 100;
    const half = upto === 0 ? 0 : (fee / upto) * 50;
    return { upto: upto ? formatNumber(upto) : '', intro: plain(row.list ?? half), social: plain(row.social ?? half), fee: plain(Math.round(fee * 100) / 100) };
}

/** A listing package on one page, with the fields of the old admin. */
export default function PackageForm({ campaigns, kinds, today, product, split, normal, own, rentalBonus, rentalPayout }: Props) {
    const rows = product?.rows ?? [];
    const form = useForm({
        name: product?.name ?? '', summary: product?.summary ?? '', points: product?.points ?? '', for: product?.for ?? '', kinds: (product?.kinds ?? []).join(','), campaign: product?.campaign ?? campaigns[0]?.value ?? '',
        start: String(product?.start ?? 50), days: String(product?.days || 25), credits: String(product?.credits ?? 0), gift: product?.gift == null ? '' : String(product.gift), endsFree: product?.endsFree ?? false,
        way: rows.some((row) => row.list !== undefined) || rows.length === 0 ? 'percent' : 'fee', starts_on: today, rows: rows.length > 0 && rows[0]?.less === undefined ? rows.map((row) => toTier(row, product?.campaign === 'extended_rent' && product.kinds.join(',') === 'commercial')) : [empty],
        less: String(rows[0]?.less ?? 60), admin: split.admin, levels: split.levels, social: split.social, raise: split.raise,
    });
    const { data } = form;
    const errors = form.errors as Record<string, string | undefined>;
    const campaign = campaigns.find((one) => one.value === data.campaign);
    const isBasicNow = campaign?.plain ?? false;
    /** A rental has one fee in dollars. Shops and offices say the rent by the year (Hitesh, 2 January 2027). */
    const isRent = campaign?.rental ?? false;
    const isYearly = isRent && data.kinds === 'commercial';
    const rentName = isYearly ? 'Yearly rent ($)' : 'Weekly rent ($)';
    const isPercent = data.way === 'percent' && !isBasicNow && !isRent;
    const text = (key: 'name' | 'summary' | 'start' | 'days' | 'credits' | 'gift' | 'admin' | 'social' | 'raise' | 'less') => ({ value: data[key], error: errors[key], onChange: (event: { target: { value: string } }) => form.setData(key, event.target.value) });
    const tier = (at: number, change: Partial<Tier>) => form.setData('rows', data.rows.map((row, index) => (index === at ? { ...row, ...change } : row)));
    const [tryAt, setTryAt] = useState(0);
    const sum = data.levels.reduce((all, one) => all + number(one), 0);
    const kindName = (value: string) => value.split(',').map((one) => kinds.find((some) => some.value === one)?.label ?? one).join(', ');
    /** What a home is and whether it is sold or let, in one choice. The first packages are for every type, and may stay so. */
    const rents = ['residential', 'commercial', 'holiday'];
    const isRental = campaign?.rental ?? false;
    const more = product && !kinds.some((one) => one.value === product.kinds.join(',')) ? [product.kinds.join(',')] : [];
    const wasRental = campaigns.find((one) => one.value === product?.campaign)?.rental ?? false;
    const types = [
        ...more.map((value) => ({ value: `${wasRental ? 'rent' : 'sale'}:${value}`, label: value === '' ? (wasRental ? 'Every rental, as it is now' : 'Every sale, as it is now') : `${kindName(value)} ${wasRental ? 'rent' : 'sale'}` })),
        ...kinds.filter((one) => one.value !== 'holiday').map((one) => ({ value: `sale:${one.value}`, label: `${one.label} sale` })),
        ...kinds.filter((one) => rents.includes(one.value)).map((one) => ({ value: `rent:${one.value}`, label: one.value === 'holiday' ? one.label : `${one.label} rent` })),
    ];
    const type = `${isRental ? 'rent' : 'sale'}:${data.kinds}`;
    /** The package types follow the listing type: three for a sale, one for a rental. */
    const pick = (value: string) => {
        const [way = 'sale', kind = ''] = value.split(':');
        const next = campaigns.filter((one) => one.rental === (way === 'rent'));
        const now = next.find((one) => one.value === data.campaign) ?? next[0];
        form.setData({ ...data, kinds: kind, campaign: now?.value ?? data.campaign, name: data.name === '' || campaigns.some((one) => one.label === data.name) ? (now?.label ?? data.name) : data.name });
    };
    /** Low to high, as soon as every row has its amount. */
    const inOrder = () => { if (data.rows.every((one) => one.upto !== '')) form.setData('rows', [...data.rows].sort((a, b) => number(a.upto) - number(b.upto))); };

    // The example: one row of the table, divided as it would be on the day the package is over.
    const less = Math.min(100, number(data.less));
    const normals = normal?.rows ?? [];
    const choices = isBasicNow ? normals.map((one) => ({ ...empty, upto: formatNumber(one.upto), fee: String(Math.round((one.cents * (100 - less)) / 10_000)) })) : data.rows;
    const row = choices[Math.min(tryAt, choices.length - 1)] ?? empty;
    const upto = number(row.upto);
    // A home for rent has no marketing part: a fixed part of the whole fee is paid out (Wes, 2 January 2027). Both settings stand under Rewards.
    const isBasic = isBasicNow;
    const noSharing = isRental && !rentalBonus && data.kinds !== 'commercial';
    const [half, other] = isPercent ? [(upto * number(row.intro)) / 100, (upto * number(row.social)) / 100] : [number(row.fee) / 2, number(row.fee) / 2];
    const [intro, social] = noSharing ? [half + other, 0] : [half, other];
    const sreFee = noSharing ? 100 - rentalPayout : number(data.admin);
    const forLine = (intro * (100 - sreFee)) / 100;
    const forSharers = noSharing ? 0 : (social * (100 - number(data.social))) / 100;
    const paid = levels.map((_, at) => (forLine * number(data.levels[at] ?? '')) / (noSharing ? sum || 100 : 100));
    const total = intro + social;
    const gst = total / 11;

    // Seller Paid is paid in full at the start (Wes). By the day it always was, for everybody.
    const isWhole = data.for === 'seller' && campaign?.byDay !== true;

    const send = (event: FormEvent) => {
        event.preventDefault();
        const clean = (value: string) => value.replace(/[,$%\s]/g, '');
        form.transform((now) => ({
            ...now, way: isBasic ? 'less' : isRent ? 'fee' : now.way, less: clean(now.less), for: now.for || null, kinds: now.kinds === '' ? [] : now.kinds.split(','), gift: clean(now.gift) || null, start: isWhole ? '100' : clean(now.start), days: clean(now.days) || null, credits: clean(now.credits), admin: clean(now.admin), social: clean(now.social), raise: clean(now.raise),
            levels: now.levels.map((one) => clean(one) || '0'), rows: isBasic ? [] : now.rows.map((one) => ({ upto: clean(one.upto), intro: clean(one.intro), social: clean(one.social), fee: clean(one.fee) })),
        }) as unknown as typeof now);
        const done = { preserveScroll: true, onError: () => setTimeout(() => document.querySelector('[aria-invalid="true"]')?.scrollIntoView({ block: 'center', behavior: 'smooth' }), 80) };
        if (product) form.put(`/admin/packages/home/${product.id}`, done); else form.post('/admin/packages/home', done);
    };

    return (
        <>
            <Head title={product ? `Update ${product.name}` : 'Add a listing package'} />
            <Link href="/admin/packages?show=homes" className="mb-2 inline-flex min-h-11 items-center gap-2 font-medium text-action-dark hover:underline"><ArrowLeft size={18} aria-hidden />Listing plan</Link>
            <PageTitle title={product ? 'Update listing package' : 'Add listing package'}>{product ? 'A change counts for homes that are paid from now on. Homes that are paid already keep what they had.' : 'It is not on sale until you switch it on.'}</PageTitle>
            {Object.keys(errors).some((key) => key !== 'is_it_you') && <div className="mb-4"><Notice tone="bad">Something is missing or not right. Look at the red fields.</Notice></div>}
            <form onSubmit={send} noValidate className="grid gap-4 xl:grid-cols-[1fr_19rem] xl:items-start xl:gap-5">
                <div className="grid min-w-0 gap-4 lg:gap-5">
                    <Card title="Package details"><div className="grid gap-4 sm:grid-cols-2">
                        <SelectField label="Package for" required options={[...(product && product.for === null ? [{ value: '', label: 'Agent and seller, as it is now' }] : product ? [] : [{ value: '', label: isBasic ? 'Agent and seller' : 'Choose' }]), { value: 'agent', label: 'Agent' }, { value: 'seller', label: 'Seller' }]} value={data.for} onChange={(event) => form.setData('for', event.target.value)} error={errors.for} help={product?.for === null && data.for !== '' ? `The ${data.for === 'agent' ? 'seller' : 'agent'} can no longer choose it. Add a package for them too` : 'Who may choose it and pays for it'} />
                        <SelectField label="Listing type" required options={[...(product ? [] : [{ value: 'sale:', label: 'Choose' }]), ...types]} value={type} onChange={(event) => pick(event.target.value)} error={errors.kinds} help={more.includes('') ? 'A package for one type wins over one for every type' : 'What kind of property, and whether it is for sale or for rent'} />
                        <SelectField label="Package type" required options={campaigns.filter((one) => one.rental === isRental).map((one) => ({ value: one.value, label: one.label }))} value={data.campaign} onChange={(event) => { const next = campaigns.find((one) => one.value === event.target.value); form.setData({ ...data, campaign: event.target.value, name: data.name === '' || campaigns.some((one) => one.label === data.name) ? (next?.label ?? data.name) : data.name }); }} error={errors.campaign} />
                        {isRental || isBasic || isWhole ? <div><p className="font-medium">Fair start fee</p><p className="mt-1.5 flex min-h-12 items-center rounded-control bg-canvas px-4 font-semibold">100%, all of it at the start</p><p className="mt-1.5 text-sm text-ink-soft">{isBasic ? 'Basic is' : isRental ? 'A rental is' : 'A seller pays the whole package at the start, so it is'} paid once</p></div> : <TextField label={campaign?.byDay ? 'Part for the listing (%)' : 'Fair start fee (%)'} required inputMode="numeric" {...text('start')} help={campaign?.byDay ? `All 100% is paid at the start. This part is for the listing and never goes back. The other ${Math.max(0, 100 - number(data.start))}% is counted by the day` : `Paid now. The rest after 30 days, or when it is ${campaign?.rental ? 'let' : 'sold'} or taken off`} />}
                        {campaign?.byDay && <TextField label="Days that the rest is counted over" required inputMode="numeric" {...text('days')} help="Sold sooner: the unused days go back" />}
                        {!isBasic && !isRental && <div className="sm:col-span-2"><TextField label="Increased Social Marketing Bonus distribution (%)" required inputMode="decimal" {...text('raise')} help="When an agent pays extra to raise the bonus: this part of the extra is for people who share" /></div>}
                        <TextField label="Name" required maxLength={60} {...text('name')} /><TextField label="Short text" maxLength={160} {...text('summary')} help="Under the name, where people choose" />
                    </div></Card>
                    {isBasic && <Card title="Price"><p className="text-ink-soft">Basic follows {normal?.name ?? 'the normal package, Extended Sale'}. When you change the price there, Basic changes with it.</p>
                        <div className="mt-4 max-w-sm"><TextField label="Less than the normal package (%)" required inputMode="numeric" {...text('less')} help="60 means: a package of $1,000 costs $400 as Basic" /></div>
                        {normals.length > 0 && <table className="mt-4 w-full max-w-lg text-left"><thead className="text-sm text-ink-soft"><tr><th className="py-2 font-medium">A home up to</th><th className="py-2 text-right font-medium">Normal</th><th className="py-2 text-right font-medium">Basic</th></tr></thead><tbody>{normals.slice(0, 6).map((one) => <tr key={one.upto} className="border-t border-line"><td className="py-2">${formatNumber(one.upto)}</td><td className="py-2 text-right">{formatMoney(one.cents)}</td><td className="py-2 text-right font-semibold">{formatMoney(Math.round((one.cents * (100 - less)) / 10_000) * 100)}</td></tr>)}</tbody></table>}
                        {normals.length === 0 && <p className="mt-4 rounded-control bg-canvas px-4 py-3">There is no normal package on sale now, so Basic has no price.</p>}
                        <p className="mt-3 text-sm text-ink-soft">A home that is paid keeps its own price, whatever you change here later.</p></Card>}
                    {!isBasic && <Card title="Commission tiers" note={`${data.rows.length} ${data.rows.length === 1 ? 'row' : 'rows'}`}>
                        {!isRental && <div className="mb-4 grid gap-4 sm:grid-cols-2"><SelectField label="Prices as" options={[{ value: 'percent', label: 'Percent of the listing amount' }, { value: 'fee', label: 'A fee in dollars' }]} value={data.way} onChange={(event) => form.setData('way', event.target.value)} help="Changing this keeps what you typed" /></div>}
                        {errors.rows && <p role="alert" className="mb-3 font-medium text-bad">{errors.rows}</p>}
                        <p className="mb-3 text-ink-soft">{isPercent ? 'Introduction is the agent’s introduction bonus, and marketing is the social marketing bonus. Together they are the price.' : noSharing ? 'The fee has GST in it. It is paid once.' : 'The fee has GST in it. Half of it is the introduction part, and half is the marketing part.'}</p>
                        <ol className="grid gap-3">{data.rows.map((one, at) => { const fee = isPercent ? (number(one.upto) * (number(one.intro) + number(one.social))) / 100 : number(one.fee); return (
                            <li key={at} className="grid grid-cols-2 items-start gap-3 rounded-card border border-line p-3 md:grid-cols-[1fr_1fr_1.15fr_4.5rem_2.75rem] md:border-0 md:p-0">
                                {isPercent ? <><TextField label="Introduction (%)" aria-label={`Agent’s introduction bonus in percent, row ${at + 1}`} required inputMode="decimal" value={one.intro} onChange={(event) => tier(at, { intro: event.target.value })} error={errors[`rows.${at}.intro`]} /><TextField label="Marketing (%)" aria-label={`Marketing bonus in percent, row ${at + 1}`} required inputMode="decimal" value={one.social} onChange={(event) => tier(at, { social: event.target.value })} error={errors[`rows.${at}.social`]} /></>
                                    : <div className="col-span-2"><TextField label="Fee ($)" aria-label={`Fee in dollars with GST, row ${at + 1}`} required inputMode="decimal" value={one.fee} onChange={(event) => tier(at, { fee: event.target.value })} error={errors[`rows.${at}.fee`]} /></div>}
                                <TextField label={campaign?.rental ? rentName : 'Listing amount ($)'} aria-label={`Up to this amount, row ${at + 1}`} required inputMode="numeric" value={one.upto} onChange={(event) => { const all = event.target.value.replace(/\D/g, '').slice(0, 10); tier(at, { upto: all === '' ? '' : formatNumber(Number(all)) }); }} onBlur={inOrder} error={errors[`rows.${at}.upto`]} />
                                <p className="text-right md:pt-8 max-md:self-end max-md:pb-1.5"><span className="block text-sm text-ink-soft">Price</span><strong>{cents(fee)}</strong></p>
                                <button type="button" aria-label={`Remove row ${at + 1}`} disabled={data.rows.length === 1} onClick={() => form.setData('rows', data.rows.filter((_, index) => index !== at))} className="grid size-11 place-items-center rounded-control text-bad hover:bg-bad-soft disabled:opacity-30 md:mt-7.5 max-md:col-span-2 max-md:w-full max-md:border max-md:border-line"><Trash2 size={18} aria-hidden /></button>
                            </li>); })}</ol>
                        <Button look="line" className="mt-3 w-full sm:w-auto" onClick={() => form.setData('rows', [...data.rows, empty])}><Plus size={18} aria-hidden />Add a row</Button>
                        <p className="mt-3 text-sm text-ink-soft">A new price counts from now, as soon as you save. The rows go from low to high. A home of exactly 450,000 uses the row of 450,000. A home of 450,001 uses the next row. Above the last row, the last one counts. A home that is paid keeps its own price and percentages, whatever you change here later.</p>
                    </Card>}
                    <Card title="Commission distribution">
                        {!own && product && <div className="mb-4"><Notice>This package uses the usual percentages now. After you save, it has its own, and you can change them for this package alone.</Notice></div>}
                        <h3 className="text-lg font-semibold">A. Agent’s introduction, network payouts</h3><p className="text-ink-soft">For whoever introduced the one who pays, and the people above them.</p>
                        {noSharing && <p className="mt-3 rounded-control bg-action-soft px-4 py-3">For a home for rent SRE pays out <strong className="font-semibold">{rentalPayout}%</strong> of the whole fee, divided by the levels below. HQ sets it in Settings, under Rewards.</p>}
                        {!noSharing && <div className="mt-3 max-w-sm"><TextField label="Agent’s network admin fee (%)" required inputMode="decimal" {...text('admin')} help="Stays with SRE" /></div>}
                        <Bar sum={sum} /><div className="mt-3 grid grid-cols-2 gap-3 sm:grid-cols-3">{levels.map((name, at) => <TextField key={name} label={`${name} (%)`} required={at === 0} inputMode="decimal" value={data.levels[at] ?? ''} onChange={(event) => form.setData('levels', data.levels.map((one, index) => (index === at ? event.target.value : one)))} error={errors[`levels.${at}`]} />)}</div>
                        {(errors.levels ?? (sum > 100 ? 'More than 100% cannot be divided.' : undefined)) && <p role="alert" className="mt-2 font-medium text-bad">{errors.levels ?? 'More than 100% cannot be divided.'}</p>}
                        {!noSharing && <><h3 className="mt-6 border-t border-line pt-5 text-lg font-semibold">B. Marketing bonus, network payouts</h3><p className="text-ink-soft">For the people who shared the home.</p>
                        <div className="mt-3 max-w-sm"><TextField label="Social Marketing Bonus admin fee (%)" required inputMode="decimal" {...text('social')} help="Stays with SRE" /></div>
                        <p className="mt-3 rounded-control bg-canvas px-4 py-3">The other <strong className="font-semibold">{plain(100 - number(data.social))}%</strong> goes to everyone who did real marketing for the home, each by their part of all points. One rule for all packages (Wes, 1 January). It takes the place of the levels of the old admin.</p></>}
                    </Card>
                    <Card title="More"><div className="grid gap-4 sm:grid-cols-2"><TextField label="AI credits with it" required inputMode="numeric" {...text('credits')} /><TextField label="Gift to a group when it is sold ($)" inputMode="decimal" {...text('gift')} help="Empty: the sum in Settings" /></div>
                        {!campaign?.rental && <div className="mt-4 flex min-h-11 items-center justify-between gap-3"><span><strong className="block font-medium">Taken off the market: nothing more to pay</strong><span className="text-sm text-ink-soft">{data.endsFree ? 'Unused days go back too' : 'The rest counts, and nothing goes back'}</span></span><Toggle on={data.endsFree} label="Taken off the market: nothing more to pay" onChange={(on) => form.setData('endsFree', on)} /></div>}
                        <div className="mt-4"><TextArea label="What they get, one on each line" rows={4} maxLength={1000} value={data.points} onChange={(event) => form.setData('points', event.target.value)} error={errors.points} /></div></Card>
                </div>
                <div className="grid gap-4 xl:sticky xl:top-4"><Card title="An example" note="it counts while you type">
                    <SelectField label="Which row" options={choices.map((one, at) => ({ value: String(at), label: one.upto === '' ? `Row ${at + 1}` : `Up to $${one.upto}` }))} value={String(Math.max(0, Math.min(tryAt, choices.length - 1)))} onChange={(event) => setTryAt(Number(event.target.value))} />
                    <dl className="mt-4 grid gap-2"><Line name="The package costs" value={cents(total)} strong /><Line name="GST in it" value={cents(gst)} /></dl>
                    <h3 className="mt-4 border-t border-line pt-3 font-semibold">A. Introduction, {cents(intro)}</h3>
                    <dl className="mt-2 grid gap-2"><Line name={`${noSharing ? 'SRE keeps' : 'Network admin fee,'} ${plain(sreFee)}%`} value={cents(intro - forLine)} /><Line name="To the network" value={cents(paid.reduce((all, one) => all + one, 0))} strong /></dl>
                    <dl className="mt-2 grid gap-1.5 border-l-2 border-line pl-3 text-sm">{levels.map((name, at) => <Line key={name} name={name} value={cents(paid[at] ?? 0)} />)}</dl>
                    {noSharing ? <p className="mt-4 border-t border-line pt-3 text-sm">{rentalPayout}% of the whole fee is paid out. {data.kinds === '' && 'A shop or an office has a marketing part too.'}</p> : <><h3 className="mt-4 border-t border-line pt-3 font-semibold">B. Marketing, {cents(social)}</h3>
                    <dl className="mt-2 grid gap-2"><Line name={`Marketing admin fee, ${plain(number(data.social))}%`} value={cents(social - forSharers)} /><Line name="To the people who shared (SNB)" value={cents(forSharers)} strong /></dl></>}
                    <dl className="mt-4 grid gap-2 border-t-2 border-ink pt-3"><Line name="All that is paid out" value={cents(paid.reduce((all, one) => all + one, 0) + forSharers)} /><Line name="SRE keeps, after GST" value={cents(total - gst - paid.reduce((all, one) => all + one, 0) - forSharers)} strong /></dl>
                    <p className="mt-3 text-sm text-ink-soft">When every day is used and every level has somebody. A level with nobody stays with SRE.</p>
                </Card>
                    <div className="grid grid-cols-2 gap-2.5"><ButtonLink href="/admin/packages?show=homes" look="line">Cancel</ButtonLink><Button type="submit" busy={form.processing}>{product ? 'Update' : 'Add'}</Button></div></div>
            </form>
        </>
    );
}

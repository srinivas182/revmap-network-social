import { Head, Link, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { formatMoney } from '@/lib/format';
import { Button, ButtonLink } from '@/ui/button';
import { Card, Notice, PageTitle } from '@/ui/card';
import { SelectField, TextField, Toggle } from '@/ui/field';
import { ArrowLeft } from '@/ui/icons';
import { TextArea } from '@/ui/text-area';
import { levelNames, LevelFields, Line, number, plain } from './levels';

type Kind = { value: string; label: string; types: string[] };
type Plan = { id: number; name: string; summary: string | null; points: string; on: boolean; days: number; kinds: string[]; types: string[]; until: string | null; price: number | null; founding: number | null; foundingUntil: string | null };
type Props = { kind: 'early' | 'offers'; kinds: Kind[]; today: string; plan: Plan | null; split: { payout: string; admin: string; levels: string[] } };
const durations = [['30', 'Monthly, 30 days'], ['91', 'Quarterly, 91 days'], ['182', 'Half-yearly, 182 days'], ['365', 'Annual, 365 days']] as const;
const cents = (value: number) => formatMoney(Math.round(value * 100));

/** An Early Access plan, or a plan for taking offers, on one page with the fields of the old admin. */
export default function PlanForm({ kind, kinds, today, plan, split }: Props) {
    const isOffers = kind === 'offers';
    const form = useForm({
        name: plan?.name ?? '', summary: plan?.summary ?? '', points: plan?.points ?? '', on: plan?.on ?? false, days: String(plan?.days ?? (isOffers ? 365 : 30)), price: plan?.price == null ? '' : String(plan.price), founding: plan?.founding == null ? '' : String(plan.founding), founding_until: plan?.foundingUntil ?? '',
        kinds: plan?.kinds ?? ([] as string[]), types: plan?.types ?? ([] as string[]), until: plan?.until ?? '', payout: split.payout, admin: split.admin, levels: split.levels,
    });
    const { data } = form;
    const errors = form.errors as Record<string, string | undefined>;
    const isUsual = durations.some(([days]) => days === data.days);
    const text = (key: 'name' | 'summary' | 'days' | 'price' | 'founding' | 'payout' | 'admin') => ({ value: data[key], error: errors[key], onChange: (event: { target: { value: string } }) => form.setData(key, event.target.value) });
    const flip = (key: 'kinds' | 'types', value: string) => form.setData(key, data[key].includes(value) ? data[key].filter((one) => one !== value) : [...data[key], value]);
    const price = number(data.price);
    const network = (price * number(data.payout)) / 100;
    const forLevels = (network * (100 - number(data.admin))) / 100;
    const paid = levelNames.map((_, at) => (forLevels * number(data.levels[at] ?? '')) / 100);
    const types = kinds.filter((one) => data.kinds.includes(one.value)).flatMap((one) => one.types).filter((one, at, all) => all.indexOf(one) === at);
    const back = `/admin/packages?show=${kind}`;
    const send = (event: FormEvent) => {
        event.preventDefault();
        const clean = (value: string) => value.replace(/[,$%\s]/g, '');
        form.transform((now) => ({ ...now, days: clean(now.days), price: clean(now.price), founding: clean(now.founding) || null, founding_until: now.founding_until || null, until: now.until || null, types: now.types.filter((one) => types.includes(one)), payout: clean(now.payout) || '0', admin: clean(now.admin) || '0', levels: now.levels.map((one) => clean(one) || '0') }) as unknown as typeof now);
        const done = { preserveScroll: true, onError: () => setTimeout(() => document.querySelector('[aria-invalid="true"]')?.scrollIntoView({ block: 'center', behavior: 'smooth' }), 80) };
        if (plan) form.put(`/admin/packages/plan/${plan.id}`, done); else form.post(`/admin/packages/plan/${kind}`, done);
    };
    const chip = 'min-h-11 rounded-pill border border-line-strong px-4 font-medium aria-pressed:border-action aria-pressed:bg-action-soft aria-pressed:text-action-dark';
    const title = `${plan ? 'Update' : 'Add'} ${isOffers ? 'an offer plan' : 'an Early Access plan'}`;
    return (
        <>
            <Head title={title} />
            <Link href={back} className="mb-2 inline-flex min-h-11 items-center gap-2 font-medium text-action-dark hover:underline"><ArrowLeft size={18} aria-hidden />{isOffers ? 'Offer plan' : 'Early Access plan'}</Link>
            <PageTitle title={title}>{plan ? 'A change counts for people who pay from now on. Who paid already keeps what they had.' : 'Switch it on at the end, when people may buy it.'}</PageTitle>
            {Object.keys(errors).some((key) => key !== 'is_it_you') && <div className="mb-4"><Notice tone="bad">Something is missing or not right. Look at the red fields.</Notice></div>}
            <form onSubmit={send} noValidate className={`grid gap-4 xl:items-start xl:gap-5 ${isOffers ? 'xl:grid-cols-[1fr_19rem]' : 'max-w-4xl'}`}>
                <div className="grid min-w-0 gap-4 lg:gap-5">
                    <Card title="Plan details"><div className="grid gap-4 sm:grid-cols-2">
                        <TextField label="Plan name" required maxLength={60} placeholder={isOffers ? 'Such as Make an Offer, Residential' : 'Such as Early Access, monthly'} {...text('name')} /><TextField label="Short text" maxLength={160} help="Under the name, where people choose" {...text('summary')} />
                        <SelectField label={isOffers ? 'Plan type: how long it runs' : 'Duration'} required options={[...durations.map(([value, label]) => ({ value, label })), { value: 'own', label: 'Another number of days' }]} value={isUsual ? data.days : 'own'} onChange={(event) => form.setData('days', event.target.value === 'own' ? '' : event.target.value)} error={isUsual ? errors.days : undefined} />
                        {!isUsual && <TextField label="Days" required inputMode="numeric" {...text('days')} />}
                        <TextField label={isOffers ? 'Price ($)' : 'Standard price ($)'} required inputMode="decimal" help={isOffers ? 'With GST. 0 means it is free' : 'With GST'} {...text('price')} />
                        {isOffers && <TextField label="Expiry date and time" type="datetime-local" min={`${today}T00:00`} help="Melbourne time. After it nobody can buy this plan. Empty: no end" value={data.until} onChange={(event) => form.setData('until', event.target.value)} error={errors.until} />}
                    </div></Card>
                    {!isOffers && <Card title="Founding price" note="if you want one"><div className="grid gap-4 sm:grid-cols-2"><TextField label="Founding price ($)" inputMode="decimal" help="Lower than the standard price" {...text('founding')} /><TextField label="Founding price available until" type="date" min={today} help="The day after, the standard price counts by itself" value={data.founding_until} onChange={(event) => form.setData('founding_until', event.target.value)} error={errors.founding_until} /></div></Card>}
                    {isOffers && <Card title="Listing eligibility">
                        <fieldset><legend className="mb-2 font-medium">Listing type</legend><div className="flex flex-wrap gap-2">{kinds.map((one) => <button key={one.value} type="button" aria-pressed={data.kinds.includes(one.value)} onClick={() => flip('kinds', one.value)} className={chip}>{one.label}</button>)}</div><p className="mt-1.5 text-sm text-ink-soft">{data.kinds.length === 0 ? 'None chosen: every home for sale.' : 'Only these.'}</p></fieldset>
                        {types.length > 0 && <fieldset className="mt-4"><legend className="mb-2 font-medium">Listing subtype</legend><div className="flex flex-wrap gap-2">{types.map((one) => <button key={one} type="button" aria-pressed={data.types.includes(one)} onClick={() => flip('types', one)} className={chip}>{one}</button>)}</div><p className="mt-1.5 text-sm text-ink-soft">{data.types.length === 0 ? 'None chosen: every subtype.' : 'Only these.'}</p></fieldset>}
                    </Card>}
                    {isOffers && <Card title="Commission distribution">
                        <p className="mb-3 text-ink-soft">For whoever introduced the one who pays, and the people above them. It is paid only while HQ has a live reward rule for offer plans, under Buyer distribution. Without one, all of it stays with SRE.</p>
                        <div className="grid gap-4 sm:grid-cols-2"><TextField label="Agent introduction network payout (%)" inputMode="decimal" help="This part of the price is for the network" {...text('payout')} /><TextField label="Agent networking admin fee (%)" inputMode="decimal" help="Of that part, this stays with SRE" {...text('admin')} /></div>
                        <LevelFields levels={data.levels} onChange={(levels) => form.setData('levels', levels)} errors={errors} />
                    </Card>}
                    <Card title="What people see"><TextArea label="What they get, one on each line" rows={4} maxLength={1000} value={data.points} onChange={(event) => form.setData('points', event.target.value)} error={errors.points} />
                        <div className="mt-4 flex min-h-11 items-center justify-between gap-3"><span><strong className="block font-medium">Plan availability</strong><span className="text-sm text-ink-soft">{data.on ? 'On sale. People can buy it' : 'Not on sale'}</span></span><Toggle on={data.on} label="Plan availability" onChange={(on) => form.setData('on', on)} /></div></Card>
                    <div className={`grid grid-cols-2 gap-2.5 ${isOffers ? 'xl:hidden' : ''}`}><ButtonLink href={back} look="line">Cancel</ButtonLink><Button type="submit" busy={form.processing}>{isOffers ? 'Save offer plan' : 'Save plan'}</Button></div>
                </div>
                {isOffers && <div className="grid gap-4 max-xl:-order-1 xl:sticky xl:top-4"><Card title="An example" note="it counts while you type" className="max-xl:hidden">
                    <dl className="grid gap-2"><Line name="The plan costs" value={cents(price)} strong /><Line name="For the network" value={cents(network)} /></dl>
                    <dl className="mt-3 grid gap-2 border-t border-line pt-3">{levelNames.map((name, at) => <Line key={name} name={name} value={cents(paid[at] ?? 0)} />)}</dl>
                    <dl className="mt-3 grid gap-2 border-t border-line pt-3"><Line name="GST, for the tax office" value={cents(price / 11)} /><Line name="SRE keeps" value={cents(price - price / 11 - paid.reduce((all, one) => all + one, 0))} strong /></dl>
                    <p className="mt-3 text-sm text-ink-soft">{number(data.payout) === 0 ? 'The payout is 0%, so nobody earns from this plan.' : `When every level has somebody. Together ${plain((number(data.payout) * (100 - number(data.admin))) / 100)}% of the price.`}</p>
                </Card><div className="grid grid-cols-2 gap-2.5 max-xl:hidden"><ButtonLink href={back} look="line">Cancel</ButtonLink><Button type="submit" busy={form.processing}>Save offer plan</Button></div></div>}
            </form>
        </>
    );
}

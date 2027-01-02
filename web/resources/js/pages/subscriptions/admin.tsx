import { Head, Link, router, useForm } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';
import { formatDate, formatMoney, formatMonth, formatNumber } from '@/lib/format';
import { Button, ButtonLink } from '@/ui/button';
import { Badge, Card, Empty, Notice, PageTitle } from '@/ui/card';
import { ColumnChart } from '@/ui/charts';
import { DataTable } from '@/ui/data-table';
import { Dialog } from '@/ui/dialog';
import { SelectField, TextField } from '@/ui/field';
import { Plus, RefreshCw } from '@/ui/icons';
import { KpiGrid } from '@/ui/kpi';
import { PageNumbers } from '@/ui/page-numbers';
import { TextArea } from '@/ui/text-area';
import { LevelFields } from '../billing/levels';

type Plan = { id: number; name: string; summary: string | null; points: string[]; roles: string[]; monthly: number; yearly: number; trial_days: number; later_after: number | null; later_monthly: number | null; later_yearly: number | null; is_on: boolean; split: { commission: number; levels: number[] } | null };
type Person = { id: number; user: number; name: string; email: string; plan: string; status: string; cycle: string; stops: boolean; until: string };
type Paid = { id: number; name: string; number: string | null; bill: number; divided: number; at: string; readyAt: string; isReady: boolean; kept: number; parts: { level: number; share: number; cents: number; name: string | null; user: number | null }[] };
type Name = { key: string; label: string };
type Props = { on: boolean; pays: boolean; isOpen: boolean; gst: boolean; plans: Plan[]; roles: Name[]; levels: number[]; rules: { needed: boolean; grace: number; wait: number }; counts: Record<string, number>; running: number; states: Record<string, string>; months: { at: string; total: number }[]; given: number; came: number; find: string; state: string; page: number; pages: number; found: number; people: Person[]; paid: Paid[] };
const tones: Record<string, 'info' | 'good' | 'warn' | 'plain'> = { trial: 'info', active: 'good', late: 'warn', over: 'plain' };
const isPercent = (text: string) => /^\d{1,3}([.,]\d{1,2})?$/.test(text.trim());
const toWhole = (text: string) => Math.round(Number(text.replace(',', '.')) * 100);
const dollars = (cents: number | null) => (cents === null ? '' : String(cents / 100));

/** Prices, free days, shares and people: all of it on one page. */
export default function Subscriptions({ on, pays, isOpen, gst, plans, roles, levels, rules, counts, running, states, months, given, came, find, state, page, pages, found, people, paid }: Props) {
    const [editing, setEditing] = useState<Plan | 'new' | null>(null);
    const [giving, setGiving] = useState<Person | null>(null);
    const [text, setText] = useState(find);
    const go = (more: Record<string, string | number>) => router.get('/admin/subscriptions', Object.fromEntries(Object.entries<string | number>({ find: text, state, ...more }).filter(([, value]) => value !== '' && value !== 1)), { preserveState: true, preserveScroll: true });
    const labels = Object.fromEntries(roles.map((one) => [one.key, one.label]));
    return (
        <>
            <Head title="Subscriptions" />
            <PageTitle title="Subscriptions" actions={<ButtonLink look="line" href="/admin/modules?find=subscription">Switches and rules</ButtonLink>}>What agents and agencies pay by the month or by the year, and who gets a part.</PageTitle>
            <div className="mb-4 grid gap-2.5 empty:hidden">
                {!on && <Notice tone="warn">The switch “Subscriptions” is Off, so nobody sees or pays one.</Notice>}
                {on && !isOpen && <Notice tone="info">SRE cannot take payments now, so nobody is held back. Open Billing first.</Notice>}
                {!pays && <Notice tone="info">The switch “Subscription shares in wallets” is Off: the parts are only shown here.</Notice>}
            </div>
            <KpiGrid items={[
                { label: 'Paid now', value: formatNumber(counts.active ?? 0), note: `${counts.late ?? 0} with a card problem`, tone: (counts.late ?? 0) > 0 ? 'warn' : 'good', href: '/admin/subscriptions?state=active' }, { label: 'In their free days', value: formatNumber(counts.trial ?? 0), note: 'They pay after that', tone: 'plain', href: '/admin/subscriptions?state=trial' },
                { label: 'Price of one month', value: formatMoney(running), note: 'Everyone who pays, a year in twelve parts', tone: 'plain', trend: months.map((one) => one.total) }, { label: 'Paid to SRE', value: formatMoney(came - given), note: `${formatMoney(given)} for members`, tone: 'good' },
            ]} />
            <section aria-label="Plans" className="mb-4 grid gap-4 md:grid-cols-2 xl:mb-5 xl:grid-cols-3 xl:gap-5">{plans.map((one) => (
                <Card key={one.id}>
                    <div className="flex items-start justify-between gap-3"><div><h2 className="text-lg font-semibold">{one.name}</h2><p className="text-ink-soft">{one.roles.map((role) => labels[role] ?? role).join(', ')}</p></div><Badge tone={one.is_on ? 'good' : 'plain'}>{one.is_on ? 'Default' : 'Not default'}</Badge></div>
                    <dl className="mt-4 grid grid-cols-3 gap-3">{[['Monthly', formatMoney(one.monthly)], ['Yearly', formatMoney(one.yearly)], ['Free days', String(one.trial_days)]].map(([label, value]) => <div key={label} className="flex flex-col-reverse"><dt className="text-sm text-ink-soft">{label}</dt><dd className="text-xl font-bold tabular-nums">{value}</dd></div>)}</dl>
                    <p className="mt-3 min-h-6 text-sm text-ink-soft">{one.later_after ? `After ${one.later_after} days: ${formatMoney(one.later_monthly ?? 0)} monthly, ${formatMoney(one.later_yearly ?? 0)} yearly` : 'The price stays the same.'}</p>
                    <Button look="line" className="mt-3 w-full" onClick={() => setEditing(one)}>Change</Button>
                </Card>
            ))}<button type="button" onClick={() => setEditing('new')} className="flex min-h-32 items-center justify-center gap-2 rounded-card border-2 border-dashed border-line-strong font-semibold text-action-dark hover:bg-surface"><Plus size={20} aria-hidden />Add a plan</button></section>
            <div className="grid gap-4 *:min-w-0 xl:grid-cols-[1.2fr_1fr] xl:items-start xl:gap-5">
                <Levels levels={levels} plans={plans} gst={gst} wait={rules.wait} />
                <div className="grid gap-4 xl:gap-5">
                    <Card title="What came in" note="last 6 months"><ColumnChart title="Subscriptions paid, by month" name={gst ? 'Dollars without GST' : 'Dollars'} height={200} labels={months.map((one) => formatMonth(one.at))} values={months.map((one) => Math.round(one.total / 100))} /></Card>
                    <Card title="How it goes"><ol className="list-decimal space-y-2 pl-5"><li>SRE approves an agent or agency. The free days begin when they come in.</li><li>7 days and 1 day before the end we remind them.</li><li>They choose monthly or yearly. Days that are left are never lost.</li><li>After that the same card pays by itself. If it fails, they have {rules.grace} days.</li><li>{rules.needed ? 'Without a payment they cannot publish a new home. Homes on the site stay.' : 'Without a payment nothing stops: the rule is off.'}</li></ol></Card>
                </div>
            </div>
            <Card title="Payments, and who gets what" note="the last 20" className="mt-4 xl:mt-5">{paid.length === 0 ? <p className="text-ink-soft">Nobody paid yet.</p> : <ul>{paid.map((one) => <li key={one.id} className="border-t border-line py-1 first:border-0"><details><summary className="flex min-h-12 cursor-pointer flex-wrap items-center justify-between gap-x-4 gap-y-1 py-2"><span className="min-w-0"><strong className="font-semibold">{one.name}</strong><span className="block text-sm text-ink-soft">{one.number ?? 'No invoice number'}, {formatDate(one.at)}</span></span><span className="flex items-center gap-3"><strong className="tabular-nums">{formatMoney(one.divided)}</strong><Badge tone={one.isReady ? 'good' : 'info'}>{one.isReady ? 'In the wallets' : `Ready on ${formatDate(one.readyAt)}`}</Badge></span></summary>
                <dl className="mb-3 rounded-control bg-canvas px-4 py-2">{one.parts.map((part) => <div key={part.level} className="flex justify-between gap-4 border-t border-line py-2 first:border-0"><dt className="min-w-0">Level {part.level}, {part.share / 100}%: {part.name === null ? <span className="text-ink-soft">nobody, so SRE keeps it</span> : <Link href={`/admin/people/${part.user}`} className="font-semibold text-action-dark hover:underline">{part.name}</Link>}</dt><dd className="tabular-nums">{part.name === null ? '–' : formatMoney(part.cents)}</dd></div>)}<div className="flex justify-between gap-4 border-t border-line py-2 font-bold"><dt>SRE keeps</dt><dd className="tabular-nums">{formatMoney(one.kept)}</dd></div></dl></details></li>)}</ul>}{!pays && <p className="mt-3 text-ink-soft">The switch “Subscription shares in wallets” is off, so nothing goes to wallets now.</p>}</Card>
            <Card title="People" note={formatNumber(found)} className="mt-4 xl:mt-5">
                <form onSubmit={(event: FormEvent) => { event.preventDefault(); go({ page: 1 }); }} className="mb-3 grid gap-2.5 sm:grid-cols-[1fr_200px_auto] sm:items-end"><TextField label="Name or email" type="search" value={text} onChange={(event) => setText(event.target.value)} /><SelectField label="State" options={[{ value: '', label: 'Everyone' }, ...Object.entries(states).map(([value, label]) => ({ value, label }))]} value={state} onChange={(event) => go({ state: event.target.value, page: 1 })} /><Button type="submit" className="min-h-12">Search</Button></form>
                <DataTable caption="Subscriptions" rows={people} rowKey={(one) => one.id} empty={<Empty title="Nobody yet" icon={RefreshCw}>An agent comes here when their free days begin.</Empty>} columns={[
                    { key: 'name', label: 'Name', cell: (one) => <Link href={`/admin/people/${one.user}`} className="inline-block min-h-11 font-semibold text-action-dark hover:underline">{one.name}<span className="block text-sm font-normal text-ink-soft">{one.email}</span></Link> }, { key: 'plan', label: 'Plan', cell: (one) => `${one.plan}, ${one.cycle === 'year' ? 'yearly' : 'monthly'}` },
                    { key: 'status', label: 'State', cell: (one) => <Badge tone={tones[one.status]}>{one.stops ? 'Stops' : states[one.status]}</Badge> }, { key: 'until', label: 'Until', cell: (one) => formatDate(one.until) }, { key: 'more', label: 'Free days', right: true, cell: (one) => <Button look="line" className="px-3" aria-label={`Give ${one.name} more days`} onClick={() => setGiving(one)}>Give days</Button> },
                ]} />
                <PageNumbers page={page} pages={pages} go={(to) => go({ page: to })} />
            </Card>
            <Dialog title={editing === 'new' ? 'A new plan' : (editing?.name ?? '')} open={editing !== null} onClose={() => setEditing(null)}>{editing !== null && <PlanForm key={editing === 'new' ? 0 : editing.id} plan={editing === 'new' ? null : editing} roles={roles} plans={plans} usual={levels} done={() => setEditing(null)} />}</Dialog>
            <Dialog title={giving ? `More days for ${giving.name}` : ''} open={giving !== null} onClose={() => setGiving(null)}>{giving && <Days key={giving.id} one={giving} done={() => setGiving(null)} />}</Dialog>
        </>
    );
}

function Levels({ levels, plans, gst, wait }: { levels: number[]; plans: Plan[]; gst: boolean; wait: number }) {
    const [shares, setShares] = useState(levels.map((one) => String(one / 100)));
    const [wrong, setWrong] = useState(false);
    const [price, setPrice] = useState(dollars(plans[0]?.monthly ?? 4900));
    const form = useForm<{ levels: number[] }>({ levels });
    const errors = form.errors as Record<string, string | undefined>;
    const cents = Math.round(Number(price.replace(/[^\d.]/g, '')) * 100) || 0;
    const net = gst ? cents - Math.round(cents / 11) : cents;
    const part = (text: string) => Math.floor((net * (isPercent(text) ? toWhole(text) : 0)) / 10000);
    const sum = shares.reduce((all, one) => all + (isPercent(one) ? toWhole(one) : 0), 0);
    const given = shares.reduce((all, one) => all + part(one), 0);
    const save = () => { const ready = shares.every(isPercent); setWrong(!ready); form.transform(() => ({ levels: shares.map(toWhole) })); if (ready) form.put('/admin/subscriptions/levels', { preserveScroll: true }); };
    return (
        <Card title="Who gets a part" note={`Together ${sum / 100}%`}>
            <p className="mb-3 text-ink-soft">The person who invited the agent, and five levels above. Only from money that is really paid, never from free days. Ready after {wait} days.</p>
            <TextField label="Try it: one payment, $" inputMode="decimal" value={price} onChange={(event) => setPrice(event.target.value)} />
            <ol className="mt-3 grid gap-2">{shares.map((one, at) => <li key={at} className="grid grid-cols-[1fr_6.5rem_5rem] items-center gap-3"><label htmlFor={`sub-${at}`} className="font-medium">{at === 0 ? 'Promoter' : `Level ${at}`}<span className="block text-sm font-normal text-ink-soft">{at === 0 ? 'Invited the agent' : `Invited ${at === 1 ? 'the promoter' : `level ${at - 1}`}`}</span></label>
                <span className="relative"><input id={`sub-${at}`} inputMode="decimal" value={one} aria-invalid={wrong && !isPercent(one)} onChange={(event) => setShares(shares.map((old, index) => (index === at ? event.target.value : old)))} className="min-h-11 w-full rounded-control border border-line bg-surface py-2 pr-8 pl-3 text-right aria-invalid:border-bad" /><span aria-hidden className="absolute top-1/2 right-3 -translate-y-1/2 text-ink-soft">%</span></span><span className="text-right font-semibold tabular-nums">{formatMoney(part(one))}</span></li>)}</ol>
            <dl className="mt-4 grid gap-1.5 border-t border-line pt-3">{([...(gst ? [['Without GST', net] as const] : []), ['For members', given], ['For SRE', net - given]] as const).map(([label, value]) => <div key={label} className="flex justify-between gap-3"><dt className="text-ink-soft">{label}</dt><dd className="font-semibold tabular-nums">{formatMoney(value)}</dd></div>)}</dl>
            {(errors.levels || sum > 10000 || wrong) && <p role="alert" className="mt-3 font-medium text-bad">{sum > 10000 ? `Together they are ${sum / 100}%. More than 100% cannot be divided.` : wrong ? 'Write numbers such as 12 or 0.25.' : errors.levels}</p>}
            <Button className="mt-4 w-full" busy={form.processing} onClick={save}>Save</Button>
        </Card>
    );
}

function PlanForm({ plan, plans, usual, roles, done }: { plan: Plan | null; plans: Plan[]; usual: number[]; roles: Name[]; done: () => void }) {
    const sum = usual.reduce((all, one) => all + one, 0);
    /** The usual levels as a commission and its parts, so a plan of its own starts with the same money. */
    const start = plan?.split ?? { commission: sum, levels: usual.map((one) => (sum === 0 ? 0 : Math.floor((one * 10_000) / sum))) };
    const form = useForm({ name: plan?.name ?? '', summary: plan?.summary ?? '', points: (plan?.points ?? []).join('\n'), roles: plan?.roles ?? ([] as string[]), monthly: dollars(plan?.monthly ?? null), yearly: dollars(plan?.yearly ?? null), trial_days: String(plan?.trial_days ?? 30), later_after: String(plan?.later_after ?? ''), later_monthly: dollars(plan?.later_monthly ?? null), later_yearly: dollars(plan?.later_yearly ?? null), is_on: plan?.is_on ?? false, own: plan === null || plan.split !== null, commission: String(start.commission / 100), levels: start.levels.map((one) => String(one / 100)) });
    const { data, setData } = form;
    const errors = form.errors as Record<string, string | undefined>;
    const cents = (text: string) => (text.trim() === '' ? null : Math.round(Number(text.replace(/[^\d.]/g, '')) * 100));
    const text = (key: 'name' | 'summary' | 'monthly' | 'yearly' | 'trial_days' | 'later_after' | 'later_monthly' | 'later_yearly' | 'commission') => ({ value: data[key], onChange: (event: { target: { value: string } }) => setData(key, event.target.value), error: errors[key] });
    const send = (event: FormEvent) => {
        event.preventDefault();
        form.transform((now) => ({ ...now, points: now.points.split('\n').map((one) => one.trim()).filter(Boolean), monthly: cents(now.monthly), yearly: cents(now.yearly), later_after: now.later_after.trim() === '' ? null : now.later_after, later_monthly: cents(now.later_monthly), later_yearly: cents(now.later_yearly), split: now.own ? { commission: toWhole(now.commission || '0'), levels: now.levels.map((one) => toWhole(one || '0')) } : null }) as never);
        if (plan) form.put(`/admin/subscriptions/plans/${plan.id}`, { preserveScroll: true, onSuccess: done }); else form.post('/admin/subscriptions/plans', { preserveScroll: true, onSuccess: done });
    };
    return (
        <form className="space-y-4" noValidate onSubmit={send}>
            <TextField label="Plan name" required maxLength={60} {...text('name')} />
            <div className="grid grid-cols-2 gap-3"><TextField label="Monthly price ($)" required inputMode="decimal" {...text('monthly')} /><TextField label="Yearly price ($)" required inputMode="decimal" {...text('yearly')} /></div>
            <fieldset className="rounded-card border border-line p-3.5"><legend className="px-1 font-medium">Price increment on days, if you want one</legend><div className="grid gap-3 sm:grid-cols-3 sm:items-end"><TextField label="After, days" inputMode="numeric" placeholder="Such as 365" {...text('later_after')} /><TextField label="Monthly, $" required={data.later_after !== ''} inputMode="decimal" {...text('later_monthly')} /><TextField label="Yearly, $" required={data.later_after !== ''} inputMode="decimal" {...text('later_yearly')} /></div></fieldset>
            {plan === null && plans.length > 0 && <SelectField label="Parent package" help="If you want one. It copies everything, then change what is different." options={[{ value: '', label: 'None' }, ...plans.map((one) => ({ value: String(one.id), label: one.name }))]} value="" onChange={(event) => { const from = plans.find((one) => String(one.id) === event.target.value); if (from) setData({ ...data, name: `${from.name} 2`, summary: from.summary ?? '', points: from.points.join('\n'), roles: from.roles, monthly: dollars(from.monthly), yearly: dollars(from.yearly), trial_days: String(from.trial_days), later_after: String(from.later_after ?? ''), later_monthly: dollars(from.later_monthly), later_yearly: dollars(from.later_yearly), is_on: false, own: true, ...(from.split && { commission: String(from.split.commission / 100), levels: from.split.levels.map((one) => String(one / 100)) }) }); }} />}
            <SelectField label="Is default" help="Yes: new members with these roles start on this plan. Each role has one default." options={[{ value: 'yes', label: 'Yes' }, { value: 'no', label: 'No' }]} value={data.is_on ? 'yes' : 'no'} onChange={(event) => setData('is_on', event.target.value === 'yes')} />
            <fieldset><legend className="mb-2 font-medium">Who needs it<span aria-hidden className="ml-0.5 text-bad">*</span></legend><div className="flex flex-wrap gap-2">{roles.map(({ key, label }) => { const isOn = data.roles.includes(key); return <button key={key} type="button" aria-pressed={isOn} onClick={() => setData('roles', isOn ? data.roles.filter((one) => one !== key) : [...data.roles, key])} className="min-h-11 rounded-pill border border-line-strong px-4 font-medium aria-pressed:border-action aria-pressed:bg-action-soft aria-pressed:text-action-dark">{label}</button>; })}</div>{errors.roles && <p role="alert" className="mt-1.5 text-sm font-medium text-bad">{errors.roles}</p>}</fieldset>
            <TextField label="Free days" required inputMode="numeric" help="New agents pay nothing in these days. 0: they pay before their first home goes live. A change counts for new agents only." {...text('trial_days')} />
            <fieldset className="rounded-card border border-line p-3.5"><legend className="px-1 font-medium">Commission configuration</legend>
                <SelectField label="Commission type" options={[{ value: 'own', label: 'Percentage (%)' }, { value: 'usual', label: `The usual levels, together ${sum / 100}%` }]} value={data.own ? 'own' : 'usual'} onChange={(event) => setData('own', event.target.value === 'own')} help={data.own ? 'Only this plan uses these percentages' : 'The levels under Who gets a part'} />
                {data.own && <div className="mt-3"><TextField label="Commission percentage" inputMode="decimal" help="This part of each payment is for the network. SRE keeps the rest" value={data.commission} onChange={(event) => setData('commission', event.target.value)} error={errors['split.commission']} /><LevelFields levels={data.levels} onChange={(levels) => setData('levels', levels)} errors={errors} prefix="split.levels" /></div>}</fieldset>
            <TextField label="One line about it" maxLength={200} {...text('summary')} />
            <TextArea label="What they get" help="One on each line." rows={4} value={data.points} onChange={(event) => setData('points', event.target.value)} error={errors.points} />
            <Button type="submit" busy={form.processing} className="w-full">Save</Button>
        </form>
    );
}

function Days({ one, done }: { one: Person; done: () => void }) {
    const form = useForm({ days: '30' });
    return <form className="space-y-4" onSubmit={(event) => { event.preventDefault(); form.post(`/admin/subscriptions/${one.id}/days`, { preserveScroll: true, onSuccess: done }); }}><p>They have days until {formatDate(one.until)}. The new days come after that.</p><TextField label="How many days?" required inputMode="numeric" value={form.data.days} onChange={(event) => form.setData('days', event.target.value)} error={form.errors.days} /><Button type="submit" busy={form.processing} className="w-full">Give the days</Button></form>;
}

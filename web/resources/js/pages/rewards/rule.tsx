import { Head, Link, router, useForm } from '@inertiajs/react';
import { ArrowLeft, BadgeCheck, CircleDollarSign, Clock, House, Wallet } from '@/ui/icons';
import { useEffect, useState, type ReactNode } from 'react';
import { formatDateTime, formatMoney, formatNumber } from '@/lib/format';
import { sendForm } from '@/lib/post-json';
import { Button } from '@/ui/button';
import { Card, Empty, Notice, PageTitle } from '@/ui/card';
import { DataTable } from '@/ui/data-table';
import { SelectField, TextField, Toggle } from '@/ui/field';
import { KpiGrid } from '@/ui/kpi';
import { ReasonDialog } from '@/ui/reason-dialog';
import { RuleBadge } from './rules';

type Version = { id: number; name: string; version: number; status: 'draft' | 'live' | 'ended'; note: string | null; triedAt: string | null; liveAt: string | null };
type Shape = { name: string; kind: string; part: string; shares: Record<string, number | string>; months: number | string | null; release: string; days: number | string; credit: string; points: Record<string, number | string>; both: string; agency: boolean; check: string; over: number | string; wait: number | string; states: string[]; top: number | string; least: number; fades: number | string; empty: string; raise: number | string | null };
type Part = { who: string; name: string | null; cents: number };
type Result = { days: number; payments: number; money: number; people: number; sre: number; unsold: number; rows: { at: string; about: string; number: string; money: number; parts: Part[] }[] };
type Example = { net: number; base: number; lines: { who: string; label: string; percent: string; cents: number }[]; sharers: { name: string; cents: number; why: string[] }[]; words: string[] };
type Props = { rule: Version | null; form: Shape; who: { key: string; label: string }[]; releases: Record<string, string>; states: string[]; result: Result | null; problem: string | null; social: number; gst: boolean; withGst: boolean; versions: Version[] };

const steps: Record<string, string> = { opened: 'Opened the link', asked: 'Asked the agent', booked: 'Booked a visit', came: 'Came to see it', offered: 'Made an offer', contract: 'Asked for the contract', bought: 'Bought the home' };
const colours: Record<string, string> = { sre: 'bg-chart-quiet', introducer: 'bg-chart-1', second: 'bg-chart-2', third: 'bg-chart-4', fourth: 'bg-chart-1/70', fifth: 'bg-chart-2/70', sixth: 'bg-chart-4/70', sharer: 'bg-chart-3' };
const short: Record<string, string> = { sre: 'SRE', introducer: 'Introducer', second: 'One step up', third: 'Two steps up', fourth: 'Three steps up', fifth: 'Four steps up', sixth: 'Five steps up', sharer: 'Shared' };

export default function RulePage({ rule, form: start, who, releases, states, result, problem, social, gst, withGst, versions }: Props) {
    const form = useForm<Shape>(start);
    const [paid, setPaid] = useState('800');
    const [starting, setStarting] = useState(false);
    const now = form.data;
    const set = (next: Partial<Shape>) => form.setData({ ...now, ...next });
    const isHome = now.kind === 'listing';
    const earners = who.filter((one) => one.key !== 'sharer' || isHome);
    const sum = Math.round(earners.reduce((all, one) => all + Number(now.shares[one.key] || 0), 0) * 100) / 100;
    const shares = (Number(now.shares.sharer) || 0) > 0 && isHome;
    const introduces = (Number(now.shares.introducer) || 0) > 0;
    const errors = form.errors as Record<string, string>;
    const kind = (next: string) => set({ kind: next, part: next === 'listing' ? 'social' : 'whole', release: next === 'listing' ? 'sold' : 'paid', shares: next === 'listing' ? now.shares : { ...now.shares, sharer: '' } });
    const save = () => { if (rule) form.put(`/admin/rewards/rules/${rule.id}`, { preserveScroll: true }); else form.post('/admin/rewards/rules'); };
    const isDraft = !rule || rule.status === 'draft';
    return (
        <>
            <Head title={rule?.name ?? 'New rule'} />
            <Link href="/admin/rewards/rules" className="mb-2 inline-flex min-h-11 items-center gap-2 font-medium text-action-dark hover:underline"><ArrowLeft size={18} aria-hidden />Reward rules</Link>
            <PageTitle title={rule?.name ?? 'New rule'}>{rule ? `Version ${rule.version}` : 'Fill it in, and watch the example change.'}</PageTitle>
            {rule && <div className="mb-4 grid gap-2.5">{rule.note && <Notice tone="warn">{rule.note}</Notice>}{!isDraft && <Notice><span className="flex flex-wrap items-center gap-2.5"><RuleBadge status={rule.status} />{rule.status === 'live' ? 'This version stays as it is. When you save a change, it becomes a new draft.' : 'This version has ended. Save it to start again as a new draft.'}</span></Notice>}</div>}
            <div className="grid gap-4 lg:grid-cols-[1.25fr_1fr] lg:items-start lg:gap-5">
                <form className="grid gap-4 lg:gap-5" onSubmit={(event) => { event.preventDefault(); save(); }}>
                    <Card title="1. Which money">
                        <div className="grid gap-4 sm:grid-cols-2">
                            <div className="sm:col-span-2"><TextField required label="Name" value={now.name} maxLength={60} onChange={(event) => set({ name: event.target.value })} error={errors.name} /></div>
                            <SelectField label="When someone pays for" value={now.kind} onChange={(event) => kind(event.target.value)} options={[{ value: 'listing', label: 'A listing package' }, { value: 'advert', label: 'A local advert' }, { value: 'credits', label: 'AI credits' }, { value: 'offers', label: 'An offer plan' }, { value: 'early', label: 'Early Access' }, { value: 'any', label: 'Everything else' }]} />
                            {isHome && <SelectField label="Divide" value={now.part} onChange={(event) => set({ part: event.target.value })} error={errors.part} options={[{ value: 'social', label: 'The social fee' }, { value: 'fee', label: 'The listing fee' }, { value: 'whole', label: 'The whole price' }]} />}
                        </div>
                        <p className="mt-3 text-sm text-ink-soft">{withGst ? 'The percentages count from the price with GST. The GST itself comes out of the part of SRE.' : 'Always without GST.'} Only money that really came in counts.{isHome && now.part !== 'whole' && ` A package with one price counts ${social}% as the social fee. You can change that in the settings.`}</p>
                        {isHome && <fieldset className="mt-4 border-t border-line pt-3"><legend className="sr-only">States</legend><p className="font-medium" aria-hidden>Only in these states</p><p className="text-sm text-ink-soft">None chosen means all. The law on paying people is not the same everywhere.</p><div className="mt-2 grid grid-cols-4 gap-2">{states.map((one) => { const on = now.states.includes(one); return <button key={one} type="button" aria-pressed={on} onClick={() => set({ states: on ? now.states.filter((state) => state !== one) : [...now.states, one] })} className={`min-h-11 rounded-control font-medium ${on ? 'bg-action text-white' : 'border border-line-strong bg-surface'}`}>{one}</button>; })}</div></fieldset>}
                    </Card>
                    <Card title="2. Who earns">
                        <div className="grid gap-3">{earners.map((one) => <PercentRow key={one.key} label={one.label} colour={colours[one.key] ?? ''} value={now.shares[one.key] ?? ''} onChange={(value) => set({ shares: { ...now.shares, [one.key]: value } })} />)}</div>
                        <p role="status" className={`mt-4 flex justify-between rounded-control px-4 py-3 font-semibold ${sum === 100 ? 'bg-good-soft text-good' : 'bg-bad-soft text-bad'}`}><span>Together</span><span>{formatNumber(sum)}%</span></p>
                        {errors.shares && <p role="alert" className="mt-1.5 text-sm font-medium text-bad">{errors.shares}</p>}
                        {(Number(now.shares.second) || 0) > 0 && <div className="mt-3"><Notice tone="warn">Paying more than one step up can be seen as a pyramid scheme. Ask your lawyer about this one by name.</Notice></div>}
                    </Card>
                    <Card title="3. When">
                        <div className="grid gap-4 sm:grid-cols-2">
                            {isHome && <div className="sm:col-span-2"><SelectField label="It is earned" value={now.release} onChange={(event) => set({ release: event.target.value })} error={errors.release} options={Object.entries(releases).map(([value, label]) => ({ value, label }))} /></div>}
                            <TextField required label="Then wait, days" type="number" min={0} max={180} inputMode="numeric" value={now.days} onChange={(event) => set({ days: event.target.value })} error={errors.days} help="Time for refunds and checks." />
                            {introduces && <TextField label="Introducers earn for, months" type="number" min={1} max={120} inputMode="numeric" value={now.months ?? ''} onChange={(event) => set({ months: event.target.value === '' ? null : event.target.value })} error={errors.months} help="After the first payment. Empty is always." />}
                            {isHome && now.release !== 'paid' && <TextField required label="Not sold after, days" type="number" min={30} max={1095} inputMode="numeric" value={now.wait} onChange={(event) => set({ wait: event.target.value })} error={errors.wait} help={now.release === 'closed' ? 'Then it is paid out, sold or not.' : 'Then nobody earns, and it stays with SRE.'} />}
                        </div>
                    </Card>
                    {shares && <Card title="4. If people shared the home">
                        <div className="grid gap-4 sm:grid-cols-2">
                            <SelectField label="It goes to" value={now.credit} onChange={(event) => set({ credit: event.target.value })} options={[{ value: 'buyer', label: 'Who brought the buyer' }, { value: 'top', label: 'By points, for every step of their people' }, { value: 'work', label: 'By points, only for the furthest step' }]} />
                            <SelectField label="Two people shared with one person" value={now.both} onChange={(event) => set({ both: event.target.value })} options={[{ value: 'first', label: 'The first one gets it' }, { value: 'last', label: 'The last one gets it' }, { value: 'even', label: 'They get the same' }]} />
                        </div>
                        {now.credit === 'top' && <div className="mt-4 grid gap-4 sm:grid-cols-2"><TextField label="How many people share it" help="50 means everyone who did real marketing" type="number" min={1} max={50} inputMode="numeric" value={now.top} onChange={(event) => set({ top: event.target.value })} error={errors.top} /><TextField label="Nothing under, % of all points" type="number" min={0} max={50} step="0.01" inputMode="decimal" value={now.least / 100} onChange={(event) => set({ least: Math.round(Number(event.target.value) * 100) })} error={errors.least} /><TextField label="A step counts less, and nothing after, days" type="number" min={0} max={1095} inputMode="numeric" value={now.fades} onChange={(event) => set({ fades: event.target.value })} error={errors.fades} help="0 is never." /><SelectField label="When nobody earned it" value={now.empty} onChange={(event) => set({ empty: event.target.value })} options={[{ value: 'hold', label: 'A person at SRE decides' }, { value: 'sre', label: 'SRE keeps it' }]} /></div>}
                        {now.credit !== 'buyer' && <fieldset className="mt-4"><legend className="font-medium">Points for each person they brought</legend><p className="text-sm text-ink-soft">{now.credit === 'top' ? 'Every step of a person counts once.' : 'Only the furthest step of a person counts.'}</p><div className="mt-2 grid grid-cols-2 gap-3 sm:grid-cols-3">{Object.entries(steps).map(([key, label]) => <TextField key={key} label={label} type="number" min={0} max={1000} inputMode="numeric" value={now.points[key] ?? 0} onChange={(event) => set({ points: { ...now.points, [key]: event.target.value } })} />)}</div>{errors.points && <p role="alert" className="mt-1.5 text-sm font-medium text-bad">{errors.points}</p>}</fieldset>}
                        <div className="mt-4 sm:w-1/2 sm:pr-2"><TextField label="When an agent pays extra to raise the bonus, % for sharers" type="number" min={0} max={100} step="0.01" inputMode="decimal" value={now.raise ?? ''} onChange={(event) => set({ raise: event.target.value === '' ? null : event.target.value })} error={errors.raise} help="The other part is for SRE. Empty is the same as always." /></div>
                        <div className="mt-4 flex items-center justify-between gap-4 border-t border-line pt-3"><div><p className="font-medium">People of the selling agency may earn too</p><p className="text-sm text-ink-soft">Off: only people from outside.</p></div><Toggle on={now.agency} label="People of the selling agency may earn too" onChange={(agency) => set({ agency })} /></div>
                    </Card>}
                    <Card title={`${shares ? 5 : 4}. Who checks it`}>
                        <div className="grid gap-4 sm:grid-cols-2">
                            <SelectField label="A person at SRE says yes to" value={now.check} onChange={(event) => set({ check: event.target.value })} options={[{ value: 'all', label: 'Every reward' }, { value: 'over', label: 'Rewards above an amount' }, { value: 'none', label: 'Only what looks wrong' }]} />
                            {now.check === 'over' && <TextField label="Above ($)" type="number" min={0} inputMode="numeric" value={now.over} onChange={(event) => set({ over: event.target.value })} error={errors.over} />}
                        </div>
                        <p className="mt-3 text-sm text-ink-soft">A reward that looks wrong is always held, whatever you choose here.</p>
                    </Card>
                    <Button type="submit" busy={form.processing} className="min-h-13 w-full">{!rule ? 'Save as a draft' : isDraft ? 'Save the draft' : 'Save as a new draft'}</Button>
                </form>
                <div className="grid gap-4 lg:sticky lg:top-5 lg:gap-5">
                    <Live data={now} paid={paid} setPaid={setPaid} gst={gst} sum={sum} />
                    {rule && isDraft && <Card title="Then">
                        <ol className="grid gap-4">
                            <li><p className="font-semibold">Try it on past payments</p><p className="text-ink-soft">{form.isDirty ? 'Save first. Then try what you saved.' : rule.triedAt ? `Tried on ${formatDateTime(rule.triedAt)}.` : 'See what it would have paid. Nothing changes.'}</p><div className="mt-2.5 grid grid-cols-3 gap-2">{[30, 90, 365].map((days) => <Button key={days} look="line" className="px-2" disabled={form.isDirty} onClick={() => router.get(`/admin/rewards/rules/${rule.id}`, { days }, { preserveScroll: true, onSuccess: () => document.getElementById('tried')?.scrollIntoView({ behavior: 'smooth' }) })}>{days === 365 ? '1 year' : `${days} days`}</Button>)}</div></li>
                            <li><p className="font-semibold">Start it</p><p className="text-ink-soft">{form.isDirty ? 'Save and try it first.' : (problem ?? 'It counts for payments from that moment.')}</p><Button className="mt-2.5 w-full" disabled={form.isDirty || problem !== null} onClick={() => setStarting(true)}>Start this rule</Button></li>
                        </ol>
                    </Card>}
                    {versions.length > 1 && <Card title="Versions"><ul>{versions.map((one) => <li key={one.id} className="border-t border-line first:border-0"><Link href={`/admin/rewards/rules/${one.id}`} aria-current={one.id === rule?.id ? 'page' : undefined} className="flex min-h-13 items-center justify-between gap-3 hover:text-action-dark"><span className={one.id === rule?.id ? 'font-semibold' : ''}>Version {one.version}</span><RuleBadge status={one.status} /></Link></li>)}</ul></Card>}
                </div>
            </div>
            {result && <div id="tried" className="mt-5 scroll-mt-20"><Tried result={result} /></div>}
            <ReasonDialog title={starting ? 'Start this rule' : null} text="From now on it counts for each payment. If you have a second person at SRE, they must agree first." action={`/admin/rewards/rules/${rule?.id ?? 0}/live`} onClose={() => setStarting(false)} />
        </>
    );
}

function PercentRow({ label, colour, value, onChange }: { label: string; colour: string; value: number | string; onChange: (value: string) => void }) {
    return <label className="flex min-h-12 items-center gap-3"><span aria-hidden className={`size-3.5 shrink-0 rounded-sm ${colour}`} /><span className="flex-1">{label}</span><span className="relative w-28 shrink-0"><input type="number" min={0} max={100} step="0.01" inputMode="decimal" value={value} placeholder="0" onChange={(event) => onChange(event.target.value)} className="block min-h-12 w-full rounded-control border border-line-strong bg-surface pr-9 pl-3.5 text-right" /><span aria-hidden className="pointer-events-none absolute inset-y-0 right-3.5 grid place-items-center text-ink-soft">%</span></span></label>;
}

/** Worked out by the same code that pays the rewards, a moment after each change. */
function Live({ data, paid, setPaid, gst, sum }: { data: Shape; paid: string; setPaid: (paid: string) => void; gst: boolean; sum: number }) {
    const [seen, setSeen] = useState<Example | null>(null);
    const [wrong, setWrong] = useState<string | null>(null);
    const key = JSON.stringify([data, paid]);
    useEffect(() => {
        let gone = false;
        const timer = setTimeout(() => {
            const [now, amount] = JSON.parse(key) as [Shape, string];
            void sendForm<Example>('/admin/rewards/rules/example', { ...now, name: now.name || 'Example', paid: amount }).then((sent) => { if (gone) return; if (sent.ok) { setSeen(sent.answer); setWrong(null); } else setWrong(Object.values(sent.errors)[0] ?? null); });
        }, 350);
        return () => { gone = true; clearTimeout(timer); };
    }, [key]);
    const all = seen?.lines.reduce((total, one) => total + one.cents, 0) ?? 0;
    const line: [typeof Clock, string][] = [[CircleDollarSign, 'The customer pays'], ...(data.release === 'paid' ? [] : [[House, data.release === 'closed' ? 'The package is over, sold or not' : data.release === 'sold' ? 'The home is sold or let' : 'The home is sold, let or taken off'] as [typeof Clock, string]]), ...(Number(data.days) > 0 ? [[Clock, `${data.days} days pass`] as [typeof Clock, string]] : []), [BadgeCheck, data.check === 'none' ? 'Checked for anything wrong' : 'A person at SRE says yes'], [Wallet, 'Ready, and they hear about it']];
    return (
        <Card title="Example">
            <TextField label={`The customer pays ($${gst ? ', with GST' : ''})`} type="number" min={1} inputMode="numeric" value={paid} onChange={(event) => setPaid(event.target.value)} />
            <div aria-live="polite">
                {wrong ? <div className="mt-4"><Notice tone="warn">{sum === 100 ? wrong : `The parts add up to ${formatNumber(sum)}%. The example comes back at 100%.`}</Notice></div> : seen && <>
                    <dl className="mt-4 grid grid-cols-2 gap-3"><Fact name="Without GST" value={formatMoney(seen.net)} /><Fact name="To divide" value={formatMoney(seen.base)} /></dl>
                    <div className="mt-4 flex h-9 gap-0.5 overflow-hidden rounded" aria-hidden>{seen.lines.map((one) => one.cents > 0 && <span key={one.who} className={colours[one.who]} style={{ flex: one.cents / Math.max(1, all) }} />)}</div>
                    <ul className="mt-3">{seen.lines.map((one) => <li key={one.who} className="flex items-center gap-3 border-t border-line py-2.5 first:border-0"><span aria-hidden className={`size-3.5 shrink-0 rounded-sm ${colours[one.who] ?? ''}`} /><span className="flex-1">{one.label}<span className="ml-2 text-ink-soft">{one.percent}</span></span><strong>{formatMoney(one.cents)}</strong></li>)}</ul>
                    {seen.sharers.length > 0 && <div className="mt-2 rounded-control bg-canvas p-4"><p className="font-semibold">Say Ana shared first and Ben later with the same buyer. Cara brought a visitor.</p><ul className="mt-2">{seen.sharers.map((one) => <li key={one.name} className="flex justify-between gap-3 py-1"><span>{one.name}</span><strong>{formatMoney(one.cents)}</strong></li>)}</ul></div>}
                </>}
            </div>
            <ol className="mt-5 grid gap-0">{line.map(([Icon, words], index) => <li key={words} className="relative flex min-h-11 items-start gap-3 pb-3">{index < line.length - 1 && <span aria-hidden className="absolute top-8 bottom-0 left-[15px] w-px bg-line-strong" />}<span className="grid size-8 shrink-0 place-items-center rounded-pill bg-action-soft text-action-dark"><Icon size={17} aria-hidden /></span><span className="pt-1">{words}</span></li>)}</ol>
        </Card>
    );
}

const Fact = ({ name, value }: { name: string; value: ReactNode }) => <div className="rounded-control bg-canvas px-3.5 py-2.5"><dt className="text-sm text-ink-soft">{name}</dt><dd className="text-lg font-semibold">{value}</dd></div>;

function Tried({ result }: { result: Result }) {
    return (
        <section aria-label="Tried on past payments">
            <KpiGrid items={[
                { label: 'Payments', value: formatNumber(result.payments), note: result.days === 365 ? 'Last year' : `Last ${result.days} days`, tone: 'plain' }, { label: 'People would earn', value: formatMoney(result.people), note: 'Introducers and sharers', tone: 'good' },
                { label: 'Not sold yet', value: formatMoney(result.unsold), note: 'Decided when the home sells', tone: result.unsold > 0 ? 'warn' : 'plain' }, { label: 'SRE would keep', value: formatMoney(result.sre), note: `Of ${formatMoney(result.money)}`, tone: 'plain' },
            ]} />
            <Card title="Payment by payment" note={result.payments > 40 ? 'the newest 40' : undefined}><DataTable caption="Payment by payment" rows={result.rows} rowKey={(one) => `${one.number}${one.about}${one.at}`} empty={<Empty title="No payments in this time">Try a longer time. The rule can still start.</Empty>} columns={[
                { key: 'about', label: 'Payment', cell: (one) => <span className="font-semibold">{one.about}<span className="block font-normal text-ink-soft">{one.number}, {formatDateTime(one.at)}</span></span> }, { key: 'money', label: 'To divide', right: true, cell: (one) => formatMoney(one.money) },
                { key: 'parts', label: 'Who would get it', cell: (one) => <ul>{one.parts.map((part, index) => <li key={index}>{short[part.who]}{part.who !== 'sre' && `: ${part.name ?? 'nobody, so SRE'}`} <strong>{formatMoney(part.cents)}</strong></li>)}</ul> },
            ]} /></Card>
        </section>
    );
}

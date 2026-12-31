import { copyText } from '@/lib/copy';
import { Head, Link, router } from '@inertiajs/react';
import { CircleCheck, Copy, House, Sparkles } from '@/ui/icons';
import { useState } from 'react';
import { formatMonth, formatNumber } from '@/lib/format';
import { postJson } from '@/lib/post-json';
import type { AiOffer } from '@/ui/ai-tools';
import { Button, ButtonLink } from '@/ui/button';
import { Badge, Card, Empty, PageTitle } from '@/ui/card';
import { Donut, LineChart, RankBars } from '@/ui/charts';
import { DataTable } from '@/ui/data-table';
import { KpiGrid } from '@/ui/kpi';

type Numbers = { market: number; added: number; sold: number; value: number; opens: number; leads: number; waiting: number; won: number; wait: number | null };
type Person = Numbers & { id: number; name: string; office: number | null; here: boolean };
type Props = { days: number; periods: number[]; offices: Record<string, string>; office: number | null; seesAll: boolean; now: Numbers; before: Numbers; people: Person[]; months: { at: string; sold: number; leads: number }[]; status: { key: string; label: string; value: number }[]; shared: number; types: Record<string, number>; quiet: { id: number; title: string }[]; ai: AiOffer };
type Look = { key: string; title: string; detail: string; href: string };

export const waitWords = (minutes: number | null) => (minutes === null ? '–' : minutes < 60 ? `${minutes} min` : minutes < 2880 ? `${+(minutes / 60).toFixed(1)} h` : `${Math.round(minutes / 1440)} days`);
const short = (value: number) => (value >= 1e6 ? `$${+(value / 1e6).toFixed(1)}m` : `$${formatNumber(Math.round(value / 1000))}k`);
const period = (days: number) => (days === 365 ? '12 months' : `${days} days`);

export default function Results({ days, periods, offices, office, seesAll, now, before, people, months, status, shared, types, quiet, ai }: Props) {
    const go = (next: { days?: number; office?: number | null }) => { const all = { days, office, ...next }; router.get('/results', { days: all.days, ...(all.office ? { office: all.office } : {}) }, { preserveScroll: true, preserveState: true }); };
    const open = (what: string, agent?: number) => `/results/records?${new URLSearchParams({ what, days: String(days), ...(office ? { office: String(office) } : {}), ...(agent ? { agent: String(agent) } : {}) })}`;
    const than = (key: 'sold' | 'leads' | 'opens' | 'added') => `${formatNumber(before[key])} before`;
    const tone = (key: 'sold' | 'leads') => (now[key] > before[key] ? 'good' as const : 'plain' as const);
    const slow = people.filter((one) => one.here && one.wait !== null && now.wait !== null && one.wait > 240 && one.wait > now.wait * 2).sort((a, b) => (b.wait ?? 0) - (a.wait ?? 0))[0];
    const looks: Look[] = [
        ...(now.waiting > 0 ? [{ key: 'waiting', title: `${now.waiting} ${now.waiting === 1 ? 'person waits' : 'people wait'} for an answer`, detail: 'A quick call wins more than a new advert.', href: open('waiting') }] : []),
        ...(seesAll && slow ? [{ key: 'slow', title: `${slow.name} answers in ${waitWords(slow.wait)}`, detail: `The team answers in ${waitWords(now.wait)}. Share a few leads, or help for a week.`, href: open('leads', slow.id) }] : []),
        ...(quiet.length > 0 ? [{ key: 'quiet', title: `${quiet.length} ${quiet.length === 1 ? 'home has' : 'homes have'} no question in 30 days`, detail: 'Look at the first photo, the words and the price guide.', href: open('quiet') }] : []),
    ];
    return (
        <>
            <Head title="Business report" />
            <PageTitle title={seesAll ? 'Business report' : 'Your business report'}>Real numbers only. Press one to see what is behind it.</PageTitle>
            <div className="mb-4 flex flex-wrap items-center gap-2.5">
                <div role="group" aria-label="Period" className="flex gap-2">{periods.map((one) => <button key={one} type="button" aria-pressed={days === one} onClick={() => go({ days: one })} className={`min-h-11 rounded-pill border px-4 font-medium ${days === one ? 'border-action bg-action text-white' : 'border-line-strong bg-surface hover:bg-canvas'}`}>{period(one)}</button>)}</div>
                {Object.keys(offices).length > 0 && <select aria-label="Office" value={office ?? ''} onChange={(event) => go({ office: event.target.value ? +event.target.value : null })} className="min-h-11 rounded-control border border-line-strong bg-surface px-3 max-sm:w-full"><option value="">Every office</option>{Object.entries(offices).map(([id, name]) => <option key={id} value={id}>{name}</option>)}</select>}
            </div>
            <KpiGrid items={[
                { label: 'Sold', value: formatNumber(now.sold), note: than('sold'), tone: tone('sold'), href: open('sold'), trend: months.map((one) => one.sold) },
                { label: 'Value of sales', value: now.value ? short(now.value) : '$0', note: before.value ? `${short(before.value)} before` : 'Where a price is given', tone: 'plain', href: open('sold') },
                { label: 'On the market', value: formatNumber(now.market), note: `${formatNumber(now.added)} new`, tone: 'plain', href: open('market') },
                { label: 'Leads', value: formatNumber(now.leads), note: than('leads'), tone: tone('leads'), href: open('leads'), trend: months.map((one) => one.leads) },
                { label: 'Usual answer', value: now.wait === null ? 'None yet' : waitWords(now.wait), note: now.waiting ? `${now.waiting} waiting now` : 'Nobody waits', tone: now.waiting ? 'warn' : 'good', href: open('waiting') },
            ]} />
            <div className="grid gap-4 lg:gap-5">
                <div className="grid gap-4 xl:grid-cols-[1fr_1.35fr] xl:items-start lg:gap-5">
                    <Card title="Worth a look">{looks.length === 0 ? <p className="flex items-center gap-2.5 text-good"><CircleCheck size={22} aria-hidden />Nothing needs you now.</p> : <ul>{looks.map((one) => <li key={one.key} className="flex items-center gap-3 border-t border-line py-3 first:border-0 first:pt-0 last:pb-0"><div className="min-w-0 flex-1"><p className="font-semibold">{one.title}</p><p className="text-ink-soft">{one.detail}</p></div><ButtonLink href={one.href} look="line" className="w-24 shrink-0 px-3">See</ButtonLink></li>)}</ul>}</Card>
                    <Card title="Sold and leads" note="last 12 months"><LineChart title="Sold and leads by month" labels={months.map((one) => formatMonth(one.at))} series={[{ name: 'Leads', values: months.map((one) => one.leads) }, { name: 'Sold', values: months.map((one) => one.sold) }]} /></Card>
                </div>
                <div className="grid gap-4 lg:grid-cols-2 lg:items-start lg:gap-5">
                    <Card title="Property status overview" note="now, all homes">{status.every((one) => one.value === 0) ? <Empty title="No homes yet" icon={House}>Add your first listing.</Empty> : <><Donut items={status} what="homes" />{shared > 0 && <p className="mt-3 text-sm text-ink-soft">{shared === 1 ? 'One of them is a home that another agent leads. It is' : `${shared} of them are homes that another agent leads. They are`} not in “On the market” and “Sold” above.</p>}<ButtonLink href="/listings" look="line" className="mt-4 w-full">Open the listings</ButtonLink></>}</Card>
                    <Card title="Leads by type" note={`last ${period(days)}`}>{Object.keys(types).length === 0 ? <p className="text-ink-soft">No leads in this time.</p> : <RankBars items={Object.entries(types).map(([type, value]) => ({ label: type === 'other' ? 'Type not chosen' : type.charAt(0).toUpperCase() + type.slice(1), value }))} />}
                        {seesAll && <><h3 className="mt-6 mb-3 border-t border-line pt-5 text-lg font-semibold">Top 5 agents, by homes on the market</h3>{people.every((one) => one.market === 0) ? <p className="text-ink-soft">No home is on the market.</p> : <RankBars items={[...people].filter((one) => one.id > 0 && one.market > 0).sort((a, b) => b.market - a.market).slice(0, 5).map((one) => ({ label: one.name, value: one.market }))} />}</>}</Card>
                </div>
                {seesAll && <Card title="By agent" note={`last ${period(days)}`}><DataTable caption="Results by agent" rows={people} rowKey={(one) => one.id} empty={<Empty title="No numbers yet">Add your team and your homes.</Empty>} columns={[
                    { key: 'name', label: 'Agent', cell: (one) => <>{one.name}{!one.here && <span className="ml-2"><Badge>Left</Badge></span>}{one.office !== null && offices[one.office] && <span className="block font-normal text-ink-soft">{offices[one.office]}</span>}</> },
                    { key: 'market', label: 'On the market', right: true, cell: (one) => <Count open={open} what="market" person={one}>{one.market}</Count> }, { key: 'opens', label: 'Open homes', right: true, cell: (one) => <Count open={open} what="opens" person={one}>{one.opens}</Count> },
                    { key: 'leads', label: 'Leads', right: true, cell: (one) => <Count open={open} what="leads" person={one}>{one.leads}</Count> }, { key: 'wait', label: 'Usual answer', right: true, cell: (one) => waitWords(one.wait) },
                    { key: 'waiting', label: 'Waiting', right: true, cell: (one) => <Count open={open} what="waiting" person={one}>{one.waiting}</Count> }, { key: 'sold', label: 'Sold', right: true, cell: (one) => <Count open={open} what="sold" person={one}>{one.sold}</Count> }, { key: 'value', label: 'Value', right: true, cell: (one) => (one.value ? short(one.value) : '–') },
                ]} /></Card>}
                {seesAll && <div className="grid gap-4 lg:grid-cols-2 lg:items-start lg:gap-5">
                    <Card title="Sold by agent" note={`last ${period(days)}`}>{now.sold === 0 ? <p className="text-ink-soft">No sales in this time.</p> : <RankBars items={people.filter((one) => one.sold > 0).slice(0, 8).map((one) => ({ label: one.name, value: one.sold }))} />}</Card>
                    {ai.on && <Notes days={days} office={office} ai={ai} />}
                </div>}
            </div>
        </>
    );
}

/** A number that opens the records behind it. */
function Count({ open, what, person, children }: { open: (what: string, agent?: number) => string; what: string; person: Person; children: number }) {
    if (children === 0 || person.id === 0) return <span className={children === 0 ? 'text-ink-soft' : ''}>{formatNumber(children)}</span>;
    return <Link href={open(what, person.id)} aria-label={`${person.name}: ${children}`} className="-my-2.5 inline-flex min-h-11 min-w-8 items-center justify-end font-semibold text-action-dark hover:underline">{formatNumber(children)}</Link>;
}

function Notes({ days, office, ai }: { days: number; office: number | null; ai: AiOffer }) {
    const [left, setLeft] = useState(ai.left);
    const [text, setText] = useState<string | null>(null);
    const [problem, setProblem] = useState<string | null>(null);
    const [busy, setBusy] = useState(false);
    const [copied, setCopied] = useState(false);
    const cost = ai.costs['team-notes'] ?? 0;
    const draft = async () => {
        setBusy(true); setProblem(null); setCopied(false);
        const answer = await postJson<{ text: string | null; left: number | null; problem: string | null }>('/results/notes', { days, office });
        setBusy(false);
        if (answer?.left != null) setLeft(answer.left);
        if (answer?.text) setText(answer.text); else setProblem(answer?.problem ?? 'That did not work. Please try again.');
    };
    return (
        <Card title="Team meeting">
            {text ? <><textarea aria-label="Meeting notes" rows={11} value={text} onChange={(event) => setText(event.target.value)} className="w-full rounded-control border border-line-strong p-3.5" /><p className="mt-1 text-sm text-ink-soft">Written by AI from these numbers. Read it before you use it.</p><Button className="mt-3 w-full" onClick={() => copyText(text).then(() => setCopied(true), () => setProblem('Copying did not work. Select the words and copy them.'))}><Copy size={18} aria-hidden />{copied ? 'Copied' : 'Copy'}</Button></>
                : <><p>Get short notes for your meeting: what goes well, what to talk about, and what to do this week.</p><Button look="line" className="mt-4 w-full border-action text-action-dark" busy={busy} busyText="Writing" disabled={left < cost} onClick={draft}><Sparkles size={18} aria-hidden />Draft the notes</Button><p className="mt-1.5 text-sm text-ink-soft">Uses {cost} credits. {left} left. The AI sees numbers, not names.</p></>}
            {problem && <p role="alert" className="mt-3 font-medium text-bad">{problem}</p>}
        </Card>
    );
}

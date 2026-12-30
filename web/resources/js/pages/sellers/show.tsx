import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { ArrowLeft, BadgeCheck, Clock3, ExternalLink, FileText, Pencil, UserRoundSearch, X } from '@/ui/icons';
import { useEffect, useRef, useState } from 'react';
import { formatDate, formatMoney } from '@/lib/format';
import { postJson } from '@/lib/post-json';
import { AtSettlement } from '@/ui/at-settlement';
import { Button, ButtonLink } from '@/ui/button';
import { Badge, Card, Notice, PageTitle } from '@/ui/card';
import { DayRate, type Rate } from '@/ui/day-rate';
import { Dialog } from '@/ui/dialog';
import { SelectField, TextField } from '@/ui/field';
import { FileField } from '@/ui/file-field';
import { StepsLine } from '@/ui/steps-line';
import { ReasonDialog } from '@/ui/reason-dialog';
import { WhoPays, type Payer } from '@/ui/who-pays';
import { Agents, Face } from './agents';
import { dollars, type SoldHome } from './parts';

type Costs = { lawyer?: number; photos?: number; other?: number };
type TheCard = { id: number; category: string; state: string; beds: number | null; baths: number | null; cars: number | null; land_m2: number | null; hope: number | null; way: string | null; costs: Costs; address: string; ticked: boolean };
type Package = { key: string; name: string; summary: string | null; words: string; now: number; full: number };
type Ask = { id: number; status: string; name: string; slug: string | null; photo: string | null; agency: string | null; percent: number | null; fixed: number | null; marketing: number | null; cost: number | null; answer: string | null; days: number | null; staysUntil: string | null; isBound: boolean; asksToLeave: boolean; leaveAnswer: string | null; at: string };
type Alone = { on: boolean; before: string[]; later: string[]; link: string | null; version: number };
type Props = { months: number | null; life: { name: string; until: string | null; rest: number; rate: Rate | null; home: number } | null; bought: { name: string; bill: number; on: string; paid: number; rest: number; back: number; lender: boolean } | null; mayBuy: boolean; lender: { name: string } | null; card: TheCard; proof: { status: string; reason: string | null; at: string } | null; relations: Record<string, string>; signing: string; home: SoldHome | null; packages: Package[]; alone: Alone; asks: Ask[]; most: number; me: { name: string; email: string; phone: string | null } };

export default function Sell(props: Props) {
    const { card, proof, home, asks, alone, packages, most, life } = props;
    const [finding, setFinding] = useState(false);
    const [leaving, setLeaving] = useState<Ask | null>(null);
    const errors = usePage().props.errors as Record<string, string>;
    const chosen = asks.find((one) => one.status === 'chosen');
    const open = asks.filter((one) => ['asked', 'answered'].includes(one.status)).sort((a, b) => Number(b.status === 'answered') - Number(a.status === 'answered') || (a.cost ?? 0) - (b.cost ?? 0));
    const past = asks.filter((one) => ['no', 'ended'].includes(one.status));
    const wrong = errors.ask ?? errors.alone;
    return (
        <>
            <Head title={card.address} />
            <Link href="/sell" className="mb-2 inline-flex min-h-11 items-center gap-2 font-medium text-action-dark hover:underline"><ArrowLeft size={18} aria-hidden />My home</Link>
            <PageTitle title={card.address} actions={<>{home && <ButtonLink href={`/sell/homes/${home.id}`}>{home.isLive ? 'See it live' : 'Open the sale'}</ButtonLink>}<ButtonLink href={`/sell/cards/${card.id}/edit`} look="line"><Pencil size={18} aria-hidden />Edit</ButtonLink></>}>{[card.category, card.beds && `${card.beds} bed`, card.baths && `${card.baths} bath`, card.cars && `${card.cars} car`, card.land_m2 && `${card.land_m2} m²`].filter(Boolean).join(', ')}</PageTitle>
            <StepsLine label="Your sale" steps={[{ label: 'Your home', done: true }, { label: 'It is yours', done: proof?.status === 'ok' }, { label: 'Your way', done: Boolean(chosen) || card.way === 'alone' || home !== null }, { label: 'On the site', done: Boolean(home?.isLive || home?.isEnded) }, { label: 'Sold', done: Boolean(home?.isEnded) }]} />
            {wrong && <div className="mb-4"><Notice tone="bad">{wrong}</Notice></div>}
            <div className="grid gap-4 lg:grid-cols-[1.6fr_1fr] lg:items-start lg:gap-5">
                <div className="grid min-w-0 gap-4 lg:gap-5">
                    {chosen ? <Chosen ask={chosen} leave={() => setLeaving(chosen)} /> : <Card title="Your agents" note={open.length > 0 ? `${open.length} of ${most}` : undefined}>
                        {open.length === 0 ? <p>Ask up to {most} agents what they charge. You compare the whole cost here, and choose. It is free.</p> : <ul className="grid gap-3">{open.map((one) => <Offer key={one.id} ask={one} hope={card.hope} best={bestOf(open) === one.id} proved={proof?.status === 'ok'} />)}</ul>}
                        {open.length < most && <Button look={open.length === 0 ? 'action' : 'line'} className="mt-4 w-full" onClick={() => setFinding(true)}><UserRoundSearch size={18} aria-hidden />{open.length === 0 ? 'Find agents' : 'Ask another agent'}</Button>}
                    </Card>}
                    <Pays {...props} />
                    {!chosen && <Compare card={card} packages={packages} asks={open} alone={alone.on} months={props.months} />}
                    {home && home.byOwner && !home.isLive && !home.isEnded && <Card title="Finish your home">{home.missing.length > 0 ? <><p>Still needed:</p><ul className="mt-1 list-disc pl-5">{home.missing.map((one) => <li key={one}>{one}</li>)}</ul></> : <p>Everything is ready.</p>}{!card.ticked && <Steps card={card} alone={alone} />}<div className="mt-4 grid gap-2.5 sm:grid-cols-2"><ButtonLink href={`/listings/${home.id}/edit?step=photos`} look={home.missing.length > 0 ? 'action' : 'line'}>Photos and words</ButtonLink><ButtonLink href={home.needsPackage ? `/publish?homes=${home.id}` : `/listings/${home.id}`} look={home.missing.length > 0 ? 'line' : 'action'}>{home.needsPackage ? 'Choose a package' : 'Go live'}</ButtonLink></div></Card>}
                </div>
                <div className="grid min-w-0 gap-4 lg:gap-5">
                    {life?.until && !home?.isEnded && <Card title="Your package"><p className="text-lg font-semibold">{life.name}</p><p>Paid, and good until <strong className="font-semibold">{formatDate(life.until)}</strong>.</p><p className="mt-2 text-ink-soft">You can pause, or change to another agent. You do not pay again until the home is sold{life.rest > 0 ? `. The part that is left, up to ${formatMoney(life.rest)}, goes on when it is back` : ''}.</p>{life.rate && <DayRate rate={life.rate} mine />}<StopSelling card={card.id} rate={life.rate} /></Card>}
                    <Paper {...props} />
                    {!chosen && card.way !== 'alone' && <ByMyself card={card} alone={alone} proved={proof?.status === 'ok'} />}
                    {past.length > 0 && <Card title="Before"><ul>{past.map((one) => <li key={one.id} className="border-t border-line py-3 first:border-0 first:pt-0"><div className="flex items-start justify-between gap-3"><strong className="font-semibold">{one.name}</strong><Badge tone="plain">{one.status === 'no' ? 'Cannot help' : 'Ended'}</Badge></div>{one.answer && one.status === 'no' && <p className="text-ink-soft">{one.answer}</p>}</li>)}</ul></Card>}
                </div>
            </div>
            <Dialog title="Find an agent" open={finding} onClose={() => setFinding(false)}><Agents card={card.id} me={props.me} asked={asks.filter((one) => ['asked', 'answered'].includes(one.status)).map((one) => one.name)} done={() => setFinding(false)} /></Dialog>
            <ReasonDialog title={leaving ? (leaving.isBound ? 'Ask to end' : 'End with this agent') : null} text={leaving?.isBound ? `You agreed to stay until ${leaving.staysUntil ? formatDate(leaving.staysUntil) : 'later'}. ${leaving.name} must say yes before that day. Your own agreement with them still counts, so read what it says about costs.` : 'The home comes off the site, and you can choose again. Your own agreement with the agent still counts, so read what it says about costs. A package that you paid stays yours. One that the agent paid ends.'} action={`/sell/asks/${leaving?.id}/leave`} danger onClose={() => setLeaving(null)} />
        </>
    );
}

/** The lowest whole cost, only when there are two or more to compare. */
const bestOf = (asks: Ask[]) => { const known = asks.filter((one) => one.cost !== null); return known.length < 2 ? null : known.reduce((low, one) => ((one.cost ?? 0) < (low.cost ?? 0) ? one : low)).id; };
const fee = (ask: Ask) => (ask.fixed !== null ? dollars(ask.fixed) : `${ask.percent}% of the price`);

function Offer({ ask, hope, best, proved }: { ask: Ask; hope: number | null; best: boolean; proved: boolean }) {
    const [sure, setSure] = useState(false);
    const [busy, setBusy] = useState(false);
    const send = (what: string) => router.post(`/sell/asks/${ask.id}/${what}`, {}, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => { setBusy(false); setSure(false); } });
    return (
        <li className={`rounded-card border p-4 ${best ? 'border-chart-3 ring-1 ring-chart-3' : 'border-line'}`}>
            <div className="flex items-start gap-3"><Face name={ask.name} photo={ask.photo} /><div className="min-w-0 flex-1"><p className="text-lg font-semibold">{ask.slug ? <a href={`/agent/${ask.slug}`} target="_blank" rel="noopener" className="inline-flex min-h-11 items-center hover:underline">{ask.name}</a> : ask.name}</p><p className="text-ink-soft">{ask.agency}</p></div>{best && <Badge tone="good">Lowest cost</Badge>}{ask.status === 'asked' && <Badge tone="info">Waiting</Badge>}</div>
            {ask.status === 'answered' && <><p className="mt-3 text-2xl font-bold">{ask.cost === null ? fee(ask) : dollars(ask.cost)}{ask.cost !== null && hope !== null && <span className="text-base font-normal text-ink-soft"> when it sells for {dollars(hope)}</span>}</p><p className="mt-1 text-ink-soft">{fee(ask)}{ask.marketing ? ` and ${dollars(ask.marketing)} for marketing` : ', no marketing cost'}. {ask.days ? `You stay ${ask.days} days.` : 'You can end any day.'}</p>{ask.answer && <p className="mt-2 rounded-control bg-canvas px-4 py-3">{ask.answer}</p>}</>}
            <div className="mt-3 grid grid-cols-2 gap-2.5"><Button look="line" busy={busy} onClick={() => send('drop')}>No, thank you</Button>{ask.status === 'answered' ? <Button onClick={() => setSure(true)}>Choose</Button> : <span className="grid place-items-center text-ink-soft">We email you</span>}</div>
            <Dialog title={`Choose ${ask.name}?`} open={sure} onClose={() => setSure(false)}><ul className="list-disc space-y-1.5 pl-5"><li>They get your home here, so you type nothing again.</li><li>The other agents you asked are told.</li><li>You sign an agency agreement with {ask.name} yourself. Read it first. SRE is not part of it.</li>{ask.days ? <li>For {ask.days} days you can end only when they agree.</li> : null}</ul>{!proved && <div className="mt-4"><Notice tone="warn">First, show SRE that the home is yours.</Notice></div>}<div className="mt-5 grid grid-cols-2 gap-2.5"><Button look="line" onClick={() => setSure(false)}>Not yet</Button><Button busy={busy} disabled={!proved} onClick={() => send('choose')}>Yes, choose</Button></div></Dialog>
        </li>
    );
}

function Chosen({ ask, leave }: { ask: Ask; leave: () => void }) {
    return <Card title="Your agent"><div className="flex items-center gap-3"><Face name={ask.name} photo={ask.photo} /><div><p className="text-lg font-semibold">{ask.name}</p><p className="text-ink-soft">{ask.agency}</p></div></div><p className="mt-3">{fee(ask)}{ask.marketing ? ` and ${dollars(ask.marketing)} for marketing` : ''}.{ask.staysUntil && ` You stay until ${formatDate(ask.staysUntil)}.`}</p>{ask.asksToLeave && <div className="mt-3"><Notice>You asked to end. {ask.name} answers soon, and you get an email.</Notice></div>}{ask.leaveAnswer && <div className="mt-3"><Notice tone="warn">{ask.name} said no: {ask.leaveAnswer}</Notice></div>}{!ask.asksToLeave && <Button look="line" className="mt-4 w-full" onClick={leave}>Change agent</Button>}</Card>;
}

/** Everything it costs, side by side, before anyone chooses. */
function Compare({ card, packages, asks, alone, months }: { card: TheCard; packages: Package[]; asks: Ask[]; alone: boolean; months: number | null }) {
    const [hope, setHope] = useState(card.hope === null ? '' : String(card.hope));
    const [costs, setCosts] = useState({ lawyer: String(card.costs.lawyer ?? ''), photos: String(card.costs.photos ?? ''), other: String(card.costs.other ?? '') });
    const [pack, setPack] = useState(packages[0]?.key ?? '');
    const [pays, setPays] = useState(false);
    const first = useRef(true);
    useEffect(() => {
        if (first.current) { first.current = false; return; }
        const timer = setTimeout(() => { void postJson(`/sell/cards/${card.id}/costs`, { hope: Number(hope) >= 1000 ? Number(hope) : null, ...Object.fromEntries(Object.entries(costs).map(([key, value]) => [key, value === '' ? null : Number(value)])) }).then((saved) => { if (saved && Number(hope) >= 1000 && Number(hope) !== card.hope) router.reload({ only: ['card', 'packages', 'asks'] }); }); }, 700);
        return () => clearTimeout(timer);
    }, [hope, costs, card.id, card.hope]);
    const one = packages.find((some) => some.key === pack) ?? packages[0];
    const fees = one ? one.full / 100 : 0;
    const number = (value: string) => Number(value || 0);
    const both = number(costs.lawyer);
    const mine = number(costs.photos) + number(costs.other);
    const answered = asks.filter((ask) => ask.cost !== null);
    const columns = [...(alone ? [{ key: 'alone', name: 'By yourself', lines: [['Agent', 0], ['Package at SRE', fees], ['Photos and other', mine], ['Conveyancer', both]] as [string, number][] }] : []), ...answered.map((ask) => ({ key: String(ask.id), name: ask.name, lines: [['Agent', (ask.cost ?? 0) - (ask.marketing ?? 0)], ['Marketing', ask.marketing ?? 0], ...(pays ? [['Package at SRE', fees] as [string, number]] : []), ['Conveyancer', both]] as [string, number][] }))];
    const sum = (lines: [string, number][]) => lines.reduce((total, [, value]) => total + value, 0);
    const most = Math.max(1, ...columns.map((some) => sum(some.lines)));
    const box = (key: keyof typeof costs, label: string) => <TextField label={label} inputMode="numeric" value={costs[key] === '' ? '' : Number(costs[key]).toLocaleString('en-AU')} onChange={(event) => setCosts({ ...costs, [key]: event.target.value.replace(/\D/g, '') })} />;
    return (
        <Card title="What it costs in all">
            <div className="grid grid-cols-2 gap-4 lg:grid-cols-4"><TextField label="Sells for ($)" inputMode="numeric" value={hope === '' ? '' : Number(hope).toLocaleString('en-AU')} onChange={(event) => setHope(event.target.value.replace(/\D/g, ''))} />{box('lawyer', 'Conveyancer ($)')}{box('photos', 'Photos ($)')}{box('other', 'Other ($)')}</div>
            {one && <div className="mt-4"><SelectField label="Package at SRE" options={packages.map((some) => ({ value: some.key, label: `${some.name}, ${formatMoney(some.full)}` }))} value={one.key} onChange={(event) => setPack(event.target.value)} /><p className="mt-1.5 text-sm text-ink-soft">{formatMoney(one.now)} first. {one.words}</p>{answered.length > 0 && <label className="mt-2 flex min-h-11 cursor-pointer items-center gap-3"><input type="checkbox" checked={pays} onChange={(event) => setPays(event.target.checked)} className="size-6 accent-action" />I pay for the package, also with an agent</label>}</div>}
            {columns.length === 0 ? <p className="mt-4 rounded-control bg-canvas px-4 py-3">Ask an agent, and their cost stands here beside the others.</p> : <ul className="mt-5 grid gap-4">{columns.map((some) => <li key={some.key}><div className="flex items-baseline justify-between gap-3"><strong className="font-semibold">{some.name}</strong><strong className="text-xl">{dollars(sum(some.lines))}</strong></div><div aria-hidden className="mt-1.5 h-4 overflow-hidden rounded-pill bg-canvas"><div className="h-full rounded-pill bg-action" style={{ width: `${Math.max(2, (sum(some.lines) / most) * 100)}%` }} /></div><p className="mt-1 text-sm text-ink-soft">{some.lines.filter(([, value]) => value > 0).map(([label, value]) => `${label} ${dollars(value)}`).join(', ') || 'Nothing typed yet'}</p></li>)}</ul>}
            {months !== null && one && <p className="mt-4 rounded-control bg-action-soft px-4 py-3"><strong>Not sold yet? You do not pay again.</strong> Choose Seller Paid, and the package is yours for {months} months from the day your home is listed, also with another agent.</p>}
            <p className="mt-4 text-sm text-ink-soft">A sum from what you and the agents typed. Not advice, and not what the home is worth.</p>
        </Card>
    );
}

/** Agent Paid or Seller Paid. A seller may buy the package first, and give it to an agent of their choice. */
function Pays({ card, proof, packages, months, life, bought, mayBuy, home, asks, lender }: Props) {
    const errors = usePage().props.errors as Record<string, string>;
    const [side, setSide] = useState<Payer | null>(null);
    const [sure, setSure] = useState(false);
    const [pack, setPack] = useState(packages[0]?.key ?? '');
    const [busy, setBusy] = useState(false);
    const agent = asks.find((one) => one.status === 'chosen')?.name;
    const term = months ?? 12;
    if (bought) return <Card title="Your package"><p className="flex items-center gap-2.5"><BadgeCheck size={24} aria-hidden className="shrink-0 text-good" /><span><strong className="font-semibold">Seller Paid: {bought.name}</strong>, {formatMoney(bought.paid)} on {formatDate(bought.on)}.</span></p><p className="mt-2">{agent ? `${agent} lists your home with it, and pays SRE nothing.` : card.way === 'alone' ? 'Finish your home, then put it on the site with this package.' : 'Now choose an agent. They list your home with it, and pay SRE nothing.'}</p><p className="mt-2 text-ink-soft">Your {term} months start on the day your home is listed.{bought.rest > 0 && ` The rest, up to ${formatMoney(bought.rest)}, is due after that day, never before.`}</p>{home?.byOwner && home.missing.length === 0 && <ButtonLink href={`/publish?homes=${home.id}`} className="mt-4 w-full">Put it on the site</ButtonLink>}<Link href={`/billing/${bought.bill}`} className="mt-2 inline-flex min-h-11 items-center font-medium text-action-dark hover:underline">See the invoice</Link><Button look="line" className="mt-2 w-full" onClick={() => setSure(true)}>I do not need it. Money back</Button>{errors.package && <div className="mt-3"><Notice tone="bad">{errors.package}</Notice></div>}<Dialog title="Take your money back?" open={sure} onClose={() => setSure(false)}><p>All of it, {formatMoney(bought.back)}, goes back to {bought.lender ? 'the lender that paid for you' : 'the card you paid with'}. Your home was never listed, so nothing is kept.</p><p className="mt-2 text-ink-soft">After your home is listed the package is used, and this is not possible any more.</p><div className="mt-5 grid grid-cols-2 gap-2.5"><Button look="line" onClick={() => setSure(false)}>Keep it</Button><Button busy={busy} onClick={() => router.post(`/sell/cards/${card.id}/package/back`, {}, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => { setBusy(false); setSure(false); } })}>Money back</Button></div></Dialog></Card>;
    if (!mayBuy || life?.until || home?.byOwner) return null;
    const one = packages.find((some) => some.key === pack) ?? packages[0];
    return (
        <Card>
            <WhoPays value={side} onChange={setSide} agent="Your agent pays SRE. The package ends if they take your home off." seller={`You pay SRE. It is yours for ${term} months from the day your home is listed.`} />
            {side === 'agent' && <p className="mt-4 rounded-control bg-canvas px-4 py-3">Nothing to do here. Choose your agent, and they pay for the package when they list your home. Ask them if it is part of their marketing cost.</p>}
            {side === 'seller' && (proof?.status !== 'ok' ? <div className="mt-4"><Notice>First, show SRE that the home is yours. Then you can buy.</Notice></div> : one === undefined ? <div className="mt-4"><Notice>Type what it sells for under “What it costs in all”, and the packages appear here.</Notice></div> : (
                <div className="mt-4 grid gap-4">
                    <SelectField label="Package" options={packages.map((some) => ({ value: some.key, label: `${some.name}, ${formatMoney(some.full)}` }))} value={one.key} onChange={(event) => setPack(event.target.value)} help={one.summary ?? undefined} />
                    <dl className="grid grid-cols-[1fr_auto] gap-x-4 gap-y-2">{one.full > one.now && <><dt className="text-ink-soft">Later, at most</dt><dd className="text-right">{formatMoney(one.full - one.now)}</dd></>}<dt className="text-lg font-bold">Now</dt><dd className="text-right text-lg font-bold">{formatMoney(one.now)}</dd></dl>
                    <p className="text-sm text-ink-soft">GST is included. {one.words} The price goes by what the home sells for. If your agent lists it for more, the difference is added.</p>
                    <ul className="list-disc space-y-1.5 pl-5"><li>Give it to any agent you choose.</li><li>Not happy? Change your agent and keep your package.</li><li>Off the market and on again is free in the {term} months, here on SRE.</li><li>Not listed yet? You can take all your money back.</li></ul>
                    {errors.package && <Notice tone="bad">{errors.package}</Notice>}{errors.order && <Notice tone="bad">{errors.order}</Notice>}
                    <Button className="min-h-13" busy={busy} busyText="Opening the payment page" onClick={() => router.post(`/sell/cards/${card.id}/package`, { campaign: one.key }, { preserveScroll: true, preserveState: true, onStart: () => setBusy(true), onError: () => setBusy(false) })}>Pay {formatMoney(one.now)}</Button>
                    {lender && <AtSettlement name={lender.name} total={one.full} busy={busy} onPress={() => router.post(`/sell/cards/${card.id}/package`, { campaign: one.key, settlement: true }, { preserveScroll: true, preserveState: true, onStart: () => setBusy(true), onError: () => setBusy(false) })} />}
                    <p className="text-sm text-ink-soft">You pay on Stripe’s secure page. We never see your card.</p>
                </div>
            ))}
        </Card>
    );
}

/** The end for good. Until then every pause is free. */
function StopSelling({ card, rate }: { card: number; rate: Rate | null }) {
    const errors = usePage().props.errors as Record<string, string>;
    const [sure, setSure] = useState(false);
    const [busy, setBusy] = useState(false);
    const back = rate !== null && rate.ends ? rate.back : 0;
    return (
        <>
            <button type="button" className="mt-2 inline-flex min-h-11 items-center font-medium text-bad hover:underline" onClick={() => setSure(true)}>I do not sell any more</button>
            {errors.package && <Notice tone="bad">{errors.package}</Notice>}
            <Dialog title="Stop for good?" open={sure} onClose={() => setSure(false)}>
                <p>Your home comes off the site, and this package ends. Do you only want a break? Then pause it, which is free.</p>
                <p className="mt-2">{back > 0 ? `${formatMoney(back)} for unused days goes back to you.` : 'No money goes back.'} The people who shared your home get their part now.</p>
                <div className="mt-5 grid grid-cols-2 gap-2.5"><Button look="line" onClick={() => setSure(false)}>Keep it</Button><Button look="danger" busy={busy} onClick={() => router.post(`/sell/cards/${card}/package/stop`, {}, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => { setBusy(false); setSure(false); } })}>Stop for good</Button></div>
            </Dialog>
        </>
    );
}

function ByMyself({ card, alone, proved }: { card: TheCard; alone: Alone; proved: boolean }) {
    return <Card title="Sell it yourself">{alone.on ? <><p>You show the home and answer buyers here. A conveyancer or lawyer makes the contract. SRE never holds the deposit.</p>{proved ? <Steps card={card} alone={alone} /> : <div className="mt-3"><Notice>First, show SRE that the home is yours.</Notice></div>}</> : <p>This is not open in {card.state} yet. We open a state only after a lawyer has read its rules.</p>}</Card>;
}

function Steps({ card, alone }: { card: TheCard; alone: Alone }) {
    const form = useForm<{ version: number; ticked: number[] }>({ version: alone.version, ticked: [] });
    const { ticked } = form.data;
    return (
        <form className="mt-4 grid grid-cols-1 gap-3" onSubmit={(event) => { event.preventDefault(); form.post(`/sell/cards/${card.id}/alone`, { preserveScroll: true }); }}>
            <h3 className="font-semibold">Before people see it, in {card.state}</h3>
            {alone.before.map((words, index) => <label key={words} className="flex min-h-11 cursor-pointer items-start gap-3 rounded-control border border-line p-3.5"><input type="checkbox" checked={ticked.includes(index)} onChange={(event) => form.setData('ticked', event.target.checked ? [...ticked, index] : ticked.filter((one) => one !== index))} className="mt-0.5 size-6 shrink-0 accent-action" /><span>{words}</span></label>)}
            {alone.later.length > 0 && <div><h3 className="font-semibold">Later</h3><ul className="mt-1 list-disc pl-5 text-ink-soft">{alone.later.map((words) => <li key={words}>{words}</li>)}</ul></div>}
            {alone.link && <a href={alone.link} target="_blank" rel="noopener" className="inline-flex min-h-11 items-center gap-2 font-medium text-action-dark hover:underline">Read it at your state <ExternalLink size={17} aria-hidden /></a>}
            <Button type="submit" busy={form.processing} disabled={ticked.length !== alone.before.length}>{card.way === 'alone' ? 'I read them again' : 'Sell it myself'}</Button>
            <p className="text-sm text-ink-soft">General information, not legal advice.</p>
        </form>
    );
}

function Paper({ card, proof, relations, signing }: Props) {
    const form = useForm<{ relation: string; files: File[]; signed: string; agree: boolean }>({ relation: 'owner', files: [], signed: '', agree: false });
    const errors = form.errors as Record<string, string>;
    if (proof?.status === 'ok') return <Card title="It is yours"><p className="flex items-center gap-2.5"><BadgeCheck size={24} aria-hidden className="shrink-0 text-good" />SRE checked your papers.</p></Card>;
    if (proof?.status === 'waiting') return <Card title="We look at your papers"><p className="flex items-center gap-2.5"><Clock3 size={24} aria-hidden className="shrink-0 text-action-dark" />Usually within one working day. You get an email. You can ask agents now.</p></Card>;
    return (
        <Card title="Show that it is yours">
            {proof?.reason ? <div className="mb-4"><Notice tone="warn">{proof.reason}</Notice></div> : <p className="mb-4">So nobody can sell a home that is not theirs.</p>}
            <form className="grid grid-cols-1 gap-4" onSubmit={(event) => { event.preventDefault(); form.post(`/sell/cards/${card.id}/proof`, { preserveScroll: true, forceFormData: true, onSuccess: () => form.reset() }); }}>
                <SelectField label="Who are you?" options={Object.entries(relations).map(([value, label]) => ({ value, label }))} value={form.data.relation} onChange={(event) => form.setData('relation', event.target.value)} error={errors.relation} />
                <FileField label="Add a paper" help="Rates notice, title or land tax notice" file={null} onChange={(file) => file && form.setData('files', [...form.data.files, file].slice(0, 4))} error={errors.files ?? errors['files.0']} />
                {form.data.files.length > 0 && <ul>{form.data.files.map((file, index) => <li key={`${file.name}${index}`} className="flex min-h-11 items-center gap-3"><FileText size={20} aria-hidden className="shrink-0 text-ink-soft" /><span className="min-w-0 flex-1 truncate">{file.name}</span><button type="button" aria-label={`Take away ${file.name}`} onClick={() => form.setData('files', form.data.files.filter((_, at) => at !== index))} className="grid size-11 place-items-center rounded-control hover:bg-canvas"><X size={19} aria-hidden /></button></li>)}</ul>}
                <TextField required label="Type your full name to sign" autoComplete="off" value={form.data.signed} onChange={(event) => form.setData('signed', event.target.value)} error={errors.signed} />
                <label className="flex min-h-11 cursor-pointer items-start gap-3 py-1"><input type="checkbox" checked={form.data.agree} onChange={(event) => form.setData('agree', event.target.checked)} className="mt-0.5 size-6 shrink-0 accent-action" /><span>{signing}</span></label>
                {errors.agree && <p role="alert" className="text-sm font-medium text-bad">{errors.agree}</p>}
                <Button type="submit" busy={form.processing}>Send to SRE</Button>
                <p className="text-sm text-ink-soft">Locked, seen only by the person who checks, and gone after 30 days.</p>
            </form>
        </Card>
    );
}

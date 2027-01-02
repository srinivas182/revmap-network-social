import { Head, Link, router, usePage } from '@inertiajs/react';
import { ArrowLeft, Pencil, UserRoundSearch } from '@/ui/icons';
import { useState } from 'react';
import { formatDate } from '@/lib/format';
import { Button, ButtonLink } from '@/ui/button';
import { Badge, Card, Notice, PageTitle } from '@/ui/card';
import { Dialog } from '@/ui/dialog';
import { ReasonDialog } from '@/ui/reason-dialog';
import { StepsLine } from '@/ui/steps-line';
import { Agents, Face } from './agents';
import { Paper } from './paper';
import { dollars, rentWords, weeksWords, type SoldHome } from './parts';

type TheCard = { id: number; category: string; beds: number | null; baths: number | null; cars: number | null; land_m2: number | null; rent: number | null; address: string; isYear: boolean; freeOn: string | null };
type Ask = { id: number; status: string; name: string; slug: string | null; photo: string | null; agency: string | null; weeks: number | null; percent: number | null; marketing: number | null; cost: number | null; answer: string | null; days: number | null; staysUntil: string | null; isBound: boolean; asksToLeave: boolean; leaveAnswer: string | null };
type Props = { card: TheCard; proof: { status: string; reason: string | null; at: string } | null; relations: Record<string, string>; signing: string; home: SoldHome | null; asks: Ask[]; most: number; me: { name: string; email: string; phone: string | null } };

/** An owner who rents out: ask up to three agents, compare the cost of a year, and choose one. The agent does the tenancy. */
export default function Let({ card, proof, relations, signing, home, asks, most, me }: Props) {
    const [finding, setFinding] = useState(false);
    const [leaving, setLeaving] = useState<Ask | null>(null);
    const wrong = (usePage().props.errors as Record<string, string>).ask;
    const chosen = asks.find((one) => one.status === 'chosen');
    const open = asks.filter((one) => ['asked', 'answered'].includes(one.status)).sort((a, b) => Number(b.status === 'answered') - Number(a.status === 'answered') || (a.cost ?? 0) - (b.cost ?? 0));
    const past = asks.filter((one) => ['no', 'ended'].includes(one.status));
    const known = open.filter((one) => one.cost !== null);
    const best = known.length < 2 ? null : known.reduce((low, one) => ((one.cost ?? 0) < (low.cost ?? 0) ? one : low)).id;
    const isProved = proof?.status === 'ok';
    return (
        <>
            <Head title={card.address} />
            <Link href="/sell" className="mb-2 inline-flex min-h-11 items-center gap-2 font-medium text-action-dark hover:underline"><ArrowLeft size={18} aria-hidden />Sell my home</Link>
            <PageTitle title={card.address} actions={<>{home && <ButtonLink href={`/sell/homes/${home.id}`}>{home.isLive ? 'See it live' : 'Open the home'}</ButtonLink>}<ButtonLink href={`/sell/cards/${card.id}/edit`} look="line"><Pencil size={18} aria-hidden />Edit</ButtonLink></>}>{[card.category, card.beds && `${card.beds} bed`, card.baths && `${card.baths} bath`, card.cars && `${card.cars} car`, card.land_m2 && `${card.land_m2} m²`].filter(Boolean).join(', ')}</PageTitle>
            <StepsLine label="Your rental" steps={[{ label: 'Your home', done: true }, { label: 'It is yours', done: isProved }, { label: 'Your agent', done: Boolean(chosen) }, { label: 'On the site', done: Boolean(home?.isLive || home?.isEnded) }, { label: 'Let', done: Boolean(home?.isEnded) }]} />
            {wrong && <div className="mb-4"><Notice tone="bad">{wrong}</Notice></div>}
            <div className="grid gap-4 lg:grid-cols-[1.6fr_1fr] lg:items-start lg:gap-5">
                <div className="grid min-w-0 gap-4 lg:gap-5">
                    {chosen ? <Card title="Your agent"><div className="flex items-center gap-3"><Face name={chosen.name} photo={chosen.photo} /><div><p className="text-lg font-semibold">{chosen.name}</p><p className="text-ink-soft">{chosen.agency}</p></div></div><p className="mt-3">{words(chosen)}{chosen.staysUntil && ` You stay until ${formatDate(chosen.staysUntil)}.`}</p>{chosen.asksToLeave && <div className="mt-3"><Notice>You asked to end. {chosen.name} answers soon, and you get an email.</Notice></div>}{chosen.leaveAnswer && <div className="mt-3"><Notice tone="warn">{chosen.name} said no: {chosen.leaveAnswer}</Notice></div>}{!chosen.asksToLeave && <Button look="line" className="mt-4 w-full" onClick={() => setLeaving(chosen)}>Change agent</Button>}</Card>
                        : <Card title="Your agents" note={open.length > 0 ? `${open.length} of ${most}` : undefined}>
                            {open.length === 0 ? <p>Ask up to {most} agents what they charge to find a tenant, and to look after the home. You compare the cost of a year here, and choose. It is free.</p> : <ul className="grid gap-3">{open.map((one) => <Offer key={one.id} ask={one} best={best === one.id} proved={isProved} />)}</ul>}
                            {open.length < most && <Button look={open.length === 0 ? 'action' : 'line'} className="mt-4 w-full" onClick={() => setFinding(true)}><UserRoundSearch size={18} aria-hidden />{open.length === 0 ? 'Find agents' : 'Ask another agent'}</Button>}
                        </Card>}
                    <Card title="What the agent does"><ul className="list-disc space-y-1.5 pl-5"><li>Takes photos, lists your home for rent, and pays SRE for it. You pay SRE nothing.</li><li>Shows the home, and checks the people who want it.</li><li>Writes the lease, and sends the bond to the office of your state.</li><li>Collects the rent and looks after repairs, if you choose that.</li></ul></Card>
                </div>
                <div className="grid min-w-0 gap-4 lg:gap-5">
                    <Card title="Your rental"><dl className="grid grid-cols-[1fr_auto] gap-x-4 gap-y-2"><dt className="text-ink-soft">Rent you hope for</dt><dd className="text-right font-semibold">{card.rent === null ? 'Not typed yet' : rentWords(card.rent, card.isYear)}</dd><dt className="text-ink-soft">Free from</dt><dd className="text-right font-semibold">{card.freeOn ? formatDate(card.freeOn) : 'Open'}</dd></dl><p className="mt-3 text-sm text-ink-soft">Private. Only you and the agents you ask see it.</p></Card>
                    <Paper card={card.id} proof={proof} relations={relations} signing={signing} rental />
                    {past.length > 0 && <Card title="Before"><ul>{past.map((one) => <li key={one.id} className="border-t border-line py-3 first:border-0 first:pt-0"><div className="flex items-start justify-between gap-3"><strong className="font-semibold">{one.name}</strong><Badge tone="plain">{one.status === 'no' ? 'Cannot help' : 'Ended'}</Badge></div>{one.answer && one.status === 'no' && <p className="text-ink-soft">{one.answer}</p>}</li>)}</ul></Card>}
                </div>
            </div>
            <Dialog title="Find an agent" open={finding} onClose={() => setFinding(false)}><Agents rental card={card.id} me={me} asked={open.map((one) => one.name)} done={() => setFinding(false)} /></Dialog>
            <ReasonDialog title={leaving ? (leaving.isBound ? 'Ask to end' : 'End with this agent') : null} text={leaving?.isBound ? `You agreed to stay until ${leaving.staysUntil ? formatDate(leaving.staysUntil) : 'later'}. ${leaving.name} must say yes before that day. Your own agreement with them still counts, so read what it says about costs.` : 'The home comes off the site, and you can choose again. Your own agreement with the agent still counts, so read what it says about costs.'} action={`/sell/asks/${leaving?.id}/leave`} danger onClose={() => setLeaving(null)} />
        </>
    );
}

const words = (ask: Ask) => (ask.weeks === null ? '' : `${weeksWords(ask.weeks)}${ask.percent ? `, and ${ask.percent}% of the rent to look after the home` : '. They do not look after the home'}${ask.marketing ? `, and ${dollars(ask.marketing)} for marketing` : ''}.`);

function Offer({ ask, best, proved }: { ask: Ask; best: boolean; proved: boolean }) {
    const [sure, setSure] = useState(false);
    const [busy, setBusy] = useState(false);
    const send = (what: string) => router.post(`/sell/asks/${ask.id}/${what}`, {}, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => { setBusy(false); setSure(false); } });
    return (
        <li className={`rounded-card border p-4 ${best ? 'border-chart-3 ring-1 ring-chart-3' : 'border-line'}`}>
            <div className="flex items-start gap-3"><Face name={ask.name} photo={ask.photo} /><div className="min-w-0 flex-1"><p className="text-lg font-semibold">{ask.slug ? <a href={`/agent/${ask.slug}`} target="_blank" rel="noopener" className="inline-flex min-h-11 items-center hover:underline">{ask.name}</a> : ask.name}</p><p className="text-ink-soft">{ask.agency}</p></div>{best && <Badge tone="good">Lowest cost</Badge>}{ask.status === 'asked' && <Badge tone="info">Waiting</Badge>}</div>
            {ask.status === 'answered' && <>{ask.cost !== null && <p className="mt-3 text-2xl font-bold">{dollars(ask.cost)}<span className="text-base font-normal text-ink-soft"> in the first year</span></p>}<p className="mt-1 text-ink-soft">{words(ask)} {ask.days ? `You stay ${ask.days} days.` : 'You can end any day.'}</p>{ask.answer && <p className="mt-2 rounded-control bg-canvas px-4 py-3">{ask.answer}</p>}</>}
            <div className="mt-3 grid grid-cols-2 gap-2.5"><Button look="line" busy={busy} onClick={() => send('drop')}>No, thank you</Button>{ask.status === 'answered' ? <Button onClick={() => setSure(true)}>Choose</Button> : <span className="grid place-items-center text-ink-soft">We email you</span>}</div>
            <Dialog title={`Choose ${ask.name}?`} open={sure} onClose={() => setSure(false)}><ul className="list-disc space-y-1.5 pl-5"><li>They get your home here as a rental, so you type nothing again.</li><li>The other agents you asked are told.</li><li>You sign an agreement with {ask.name} yourself. Read it first. SRE is not part of it.</li>{ask.days ? <li>For {ask.days} days you can end only when they agree.</li> : null}</ul>{!proved && <div className="mt-4"><Notice tone="warn">First, show SRE that the home is yours.</Notice></div>}<div className="mt-5 grid grid-cols-2 gap-2.5"><Button look="line" onClick={() => setSure(false)}>Not yet</Button><Button busy={busy} disabled={!proved} onClick={() => send('choose')}>Yes, choose</Button></div></Dialog>
        </li>
    );
}

import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { useRef, useState, type ReactNode } from 'react';
import { clockDate } from '@/lib/clock';
import { formatDay, formatMoney, formatNumber } from '@/lib/format';
import { useNews } from '@/lib/live';
import { Chips } from '@/pages/sharing/tabs';
import { Button, ButtonLink } from '@/ui/button';
import { Badge, Card, Empty, Notice } from '@/ui/card';
import { LineChart } from '@/ui/charts';
import { CodeField } from '@/ui/code-field';
import { Dialog } from '@/ui/dialog';
import { SelectField, TextField } from '@/ui/field';
import { Check, FileDown, FileText, Mail, Phone, UserRound } from '@/ui/icons';
import { ReasonDialog } from '@/ui/reason-dialog';
import type { Tone } from '@/ui/tone';
import { CampaignFrame, campaignSteps, SmallTitle, StepFoot } from './campaign-frame';
import { CampaignSign, RuleList, stages, terms, TimeBoxes, useLeft, waitWords, when, type Common, type Legal, type More, type Progress, type Version } from './parts';
import { LegalContacts, legalGaps, Notifications, OfferDetails, SaleMethod, SalesTeam, startData, Switch, TabRow, times, toSend, type Data, type DetailsTab, type Errors, type SetData } from './setup-steps';

type Offer = { id: number; code: string; member: string | null; number: number; name: string; email: string | null; phone: string | null; status: 'in' | 'back' | 'chosen' | 'out'; flag: string | null; held: boolean; papers: string[]; legal: Legal | null; lead: number | null; marks: string[]; details: More | null; progress: Progress; progressWords: string | null; versions: Version[] };
type Props = Common & { mayAct: boolean; agentDecides: boolean; buyerCount: number; watching: number; papers: Record<string, string>; setup: Partial<Record<keyof Data, unknown>>; labels: string[]; allSees: Record<string, string>; lateMinutes: number; mayShowBest: boolean; team: Record<string, string>; agents: string[]; sees: { buyers: string[]; public: string[] }; unsent: number; asksCode: boolean; progress: Record<Progress, string>; who: Record<string, string>; fullAddress: string; legal: Legal | null; helpers: string[]; isSeller: boolean; sellers: string[]; proposed: number | null; chosen: number | null; how: string | null; offers: Offer[]; steps: { id: number; who: string; kind: string; words: string; at: string }[] };

type State = 'pending' | 'resubmitted' | 'progressed' | 'incomplete' | 'hidden' | 'chosen' | 'declined' | 'back' | 'out';
const states: Record<State, { label: string; tone: Tone }> = { pending: { label: 'Pending', tone: 'info' }, resubmitted: { label: 'Resubmitted', tone: 'info' }, progressed: { label: 'Progressed', tone: 'good' }, incomplete: { label: 'Incomplete', tone: 'warn' }, hidden: { label: 'Hidden', tone: 'warn' }, chosen: { label: 'Winner', tone: 'good' }, declined: { label: 'Rejected', tone: 'plain' }, back: { label: 'Withdrawn', tone: 'plain' }, out: { label: 'Not progressed', tone: 'plain' } };
/** Where an offer stands, in one word. */
const stateOf = (one: Offer): State => (one.status === 'back' ? 'back' : one.status === 'chosen' ? 'chosen' : one.progress === 'declined' ? 'declined' : one.status === 'out' ? 'out' : one.held ? 'hidden' : one.progress === 'received' ? (one.versions.length > 1 ? 'resubmitted' : 'pending') : one.progress === 'progressed' ? 'progressed' : 'incomplete');

const leads = ['How the property is sold.', 'Who looks after the offers of this property.', 'The legal representatives for contracts and settlement.', 'What buyers read, see and must give.', 'Track, compare and answer the offers of buyers, and select the winner.', 'The key steps of offers and buyers in this campaign.', 'This is what buyers see on the page of the property.'];
const [TEAM, LEGAL, DETAILS, OFFERS, TIMELINE, VIEW] = [1, 2, 3, 4, 5, 6];

export default function OfferBoard(props: Props) {
    const { round, home, now, others, fullAddress, chosen, offers, mayAct, isSeller, how, watching, unsent, asksCode, agentDecides, conditions, who, progress, proposed, sellers } = props;
    const isLive = ['soon', 'takes', 'choosing'].includes(round.stage);
    const [step, setStep] = useState(() => (new URLSearchParams(typeof window === 'undefined' ? '' : window.location.search).get('step') === 'timeline' ? TIMELINE : OFFERS));
    const [reading, setReading] = useState<Offer | null>(null);
    const [telling, setTelling] = useState<{ one: Offer; to: Progress } | null>(null);
    const [saying, setSaying] = useState<Offer | null>(null);
    const [asking, setAsking] = useState<'fell' | 'stop' | null>(null);
    const [later, setLater] = useState(false);
    const [invite, setInvite] = useState(false);
    const [busy, setBusy] = useState(false);
    const top = useRef<HTMLHeadingElement>(null);
    const errors = usePage().props.errors as Errors;
    useNews('alerts', () => router.reload({ only: ['round', 'now', 'others', 'offers', 'unsent', 'steps', 'proposed', 'chosen', 'rules', 'buyerCount', 'watching'] }), 15);
    const go = (to: number) => { setStep(to); requestAnimationFrame(() => { top.current?.focus({ preventScroll: true }); window.scrollTo({ top: 0 }); }); };
    const post = (path: string) => router.post(`/offers/${round.id}/${path}`, {}, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) });
    const standing = offers.filter((one) => one.status === 'in' || one.status === 'chosen');
    const best = Math.max(0, ...standing.map((one) => one.versions[0]?.price ?? 0));
    const winner = offers.find((one) => one.id === chosen);
    const stage = round.watchOnly && round.stage === 'takes' ? { label: 'Buyers register', tone: 'good' as const } : stages[round.stage];
    const isOver = new Date(round.endsAt) <= new Date(now);
    const decides = isSeller || agentDecides || sellers.length === 0;
    const mayChoose = mayAct && isLive && round.stage !== 'soon' && (isOver || round.early);
    // Why the winner cannot be selected yet, so nobody looks for a button that is not there.
    const why = !mayAct || !isLive ? null : standing.length === 0 ? null : round.stage === 'soon' ? 'The campaign has not started yet.' : !mayChoose ? `The rules say that nobody is selected before ${when(round.endsAt, home.zone)}.` : null;
    const able = mayChoose ? standing.filter((one) => one.status === 'in' && !one.held) : [];
    const sign = { endsAt: round.endsAt, now, zone: home.zone, startsAt: round.stage === 'soon' ? round.startsAt : null, takes: round.takes, endless: round.endless, paused: round.paused, chosen: round.stage === 'agreed', watchOnly: round.watchOnly, hasClock: true, waits: round.waits, label: round.label, price: home.price, count: props.buyerCount, best: best > 0 ? best : null, firm: null };
    return (
        <>
            <Head title={`Offers for ${fullAddress}`} />
            <CampaignFrame title="Campaign" back={{ href: '/offers', label: 'Back to Offers' }} address={fullAddress} under={home.price} photo={home.photo} badge={stage} heading="Campaign" steps={campaignSteps} at={step} top={top} lead={leads[step] ?? ''} onStep={go} closed={() => null} done={(one) => one < OFFERS}
                actions={mayAct && isLive ? <Button look="line" onClick={() => setLater(true)}>{round.waits || (round.endless && round.paused === null) ? 'Set the end' : isOver ? 'Ask for best offers' : 'Give more time'}</Button> : undefined}>
                {!mayAct && <div className="mb-4"><Notice>SRE lets only the agent of this property and the seller answer offers. You can see everything here.</Notice></div>}
                {(errors.offer ?? errors.how) && <div className="mb-4"><Notice tone="bad">{errors.offer ?? errors.how}</Notice></div>}
                {step >= OFFERS && winner && round.stage === 'agreed' && <div className="mb-5 rounded-card border-2 border-chart-3 bg-good-soft p-4"><p className="text-lg font-bold">Winner: {winner.name}</p><p className="mt-1">{formatMoney(winner.versions[0]?.price ?? 0)}. {isSeller ? 'Your agent or conveyancer sends the contract now.' : 'Send the contract now.'} Nobody has to buy or sell until both have signed.{how && how !== 'the seller agrees' ? ` The seller said yes: ${how}.` : ''}</p>{mayAct && <div className="mt-4 flex flex-wrap gap-2.5"><Button busy={busy} onClick={() => post('finish')}>Both signed the contract</Button><Button look="line" onClick={() => setAsking('fell')}>It does not go ahead</Button></div>}</div>}
                {step === OFFERS && <BuyerOffers {...{ offers, best, conditions, zone: home.zone, round: round.id, isSeller, progress, proposed, able, why, busy }} wantsYes={decides} sellerNames={sellers} waits={round.waits ? `The countdown starts after ${waitWords(round.waits)}` : null} watching={watching} unsent={unsent} count={props.buyerCount} watchOnly={round.watchOnly} isLive={mayAct && isLive} pick={setSaying} read={setReading} tell={(one, to) => setTelling({ one, to })} suggest={(one) => (sellers.length === 0 ? setInvite(true) : post(`propose/${one.id}`))} />}
                {step === TIMELINE && <Timeline {...props} sign={sign} />}
                {step === VIEW && <div className="grid gap-4"><CampaignSign campaign={{ ...sign, hasClock: others.clock, count: null, best: null }}><span aria-hidden className="flex min-h-12 items-center justify-center rounded-control bg-action px-5 font-semibold">{round.watchOnly ? 'Register' : round.type === 'interest' ? 'I am interested' : 'Make an offer'}</span></CampaignSign><dl className="grid gap-3 sm:grid-cols-2">{([['Buyers see', props.sees.buyers], ['Everyone sees', props.sees.public]] as const).map(([word, list]) => <div key={word} className="rounded-card border border-line p-4"><dt className="text-ink-soft">{word}</dt><dd className="font-medium">{list.join(', ') || 'Nothing of the offers'}</dd></div>)}</dl><ButtonLink href={home.link} className="sm:w-fit">Open the page of the property</ButtonLink></div>}
                {step < OFFERS && <AfterLaunch key={step} {...props} step={step} isLive={mayAct && isLive} winner={winner?.legal ?? null} more={() => setLater(true)} />}
                {mayAct && isLive && step >= OFFERS && <div className="mt-6 border-t border-line pt-4"><Button look="line" onClick={() => setAsking('stop')}>End this campaign</Button></div>}
            </CampaignFrame>
            <Dialog title={saying ? `Select ${saying.name} as the winner?` : ''} open={saying !== null} onClose={() => setSaying(null)}>{saying && <SayYes key={saying.id} {...{ round: round.id, one: saying, isSeller, agentDecides, conditions, asksCode }} done={() => setSaying(null)} />}</Dialog>
            <Dialog title={reading ? `Offer of ${reading.name}` : ''} open={reading !== null} onClose={() => setReading(null)}>{reading && <Whole key={reading.id} one={reading} conditions={conditions} who={who} papers={props.papers} round={round.id} />}</Dialog>
            <Dialog title={telling ? `${telling.one.name}: ${progress[telling.to].toLowerCase()}` : ''} open={telling !== null} onClose={() => setTelling(null)}>{telling && <Tell key={telling.one.id + telling.to} round={round.id} one={telling.one} to={telling.to} done={() => setTelling(null)} />}</Dialog>
            <Dialog title={round.waits || round.endless ? 'Choose the day it closes' : !isOver ? 'Give more time' : 'Ask everyone for a last and best offer'} open={later} onClose={() => setLater(false)}><MoreTime round={round.id} waits={round.waits !== null || round.endless} end={round.waits || round.endless ? now : round.endsAt} now={now} zone={home.zone} done={() => setLater(false)} /></Dialog>
            <Dialog title="Suggest it to the seller" open={invite} onClose={() => setInvite(false)}><p>The seller of this property is not on SRE yet, so nobody can answer a suggestion here.</p><p className="mt-3">Invite the seller on the page of the listing. They join with one press and see the offers side by side. Or ask them by phone or email, and select the winner yourself.</p><div className="mt-5 grid grid-cols-2 gap-2.5"><Button look="line" onClick={() => setInvite(false)}>Not now</Button><ButtonLink href={`/listings/${home.id}`}>Invite the seller</ButtonLink></div></Dialog>
            <ReasonDialog title={asking === null ? null : asking === 'fell' ? 'It does not go ahead' : 'End this campaign'} text={asking === 'fell' ? 'This buyer reads your reason. The other offers still stand, and you can select again.' : 'Every buyer hears it now, and reads your reason.'} action={`/offers/${round.id}/${asking ?? 'stop'}`} danger onClose={() => setAsking(null)} />
        </>
    );
}

type List = { offers: Offer[]; best: number; conditions: Record<string, string>; zone: string; round: number; isSeller: boolean; progress: Record<Progress, string>; proposed: number | null; able: Offer[]; why: string | null; busy: boolean; wantsYes: boolean; sellerNames: string[]; waits: string | null; watching: number; unsent: number; count: number; watchOnly: boolean; isLive: boolean; pick: (one: Offer) => void; read: (one: Offer) => void; tell: (one: Offer, to: Progress) => void; suggest: (one: Offer) => void };

/** All offers in one table, with the winner on top. On a phone each offer is a card. */
function BuyerOffers(props: List) {
    const { offers, able, why, wantsYes, watching, unsent, count, watchOnly, waits, best } = props;
    const [show, setShow] = useState('all');
    const [choice, setChoice] = useState('');
    const groups = [{ key: 'all', label: 'All', total: offers.length }, ...(['progressed', 'back', 'declined', 'out', 'pending', 'incomplete', 'hidden', 'resubmitted', 'chosen'] as const).map((key) => ({ key, label: states[key].label, total: offers.filter((one) => stateOf(one) === key).length })).filter((one) => one.total > 0 || !['hidden', 'chosen'].includes(one.key))];
    const shown = show === 'all' ? offers : offers.filter((one) => stateOf(one) === show);
    const facts: [string, string, string][] = [['Registered buyers', formatNumber(count), watching > 0 ? `${watching} without an offer` : count === 0 ? 'Nobody yet' : 'All of them offered'], ['Offers', formatNumber(offers.length), unsent > 0 ? `${unsent} more started` : waits ?? 'Sent to you'], ['Highest offer', best > 0 ? formatMoney(best) : 'None yet', 'Now']];
    return (
        <div className="grid grid-cols-1 gap-5">
            <dl className="grid grid-cols-2 gap-2.5 sm:grid-cols-3">{facts.map(([word, value, note]) => <div key={word} className="rounded-card bg-canvas px-4 py-3 last:max-sm:col-span-2"><dt className="text-ink-soft">{word}</dt><dd className="text-2xl font-bold">{value}</dd><dd className="text-sm text-ink-soft">{note}</dd></div>)}</dl>
            {able.length > 0 && <section aria-label="Select the winner" className="rounded-card border-2 border-action bg-action-soft p-4"><h3 className="text-lg font-bold">Select the winner</h3><p className="mb-3 text-ink-soft">{wantsYes ? 'Any offer can win, also one that is not the highest.' : `${props.sellerNames.join(' and ')} selects the winner. You suggest one.`}</p><div className="grid gap-2.5 sm:grid-cols-[1fr_auto] sm:items-end"><SelectField label="Buyer" value={choice} onChange={(event) => setChoice(event.target.value)} options={[{ value: '', label: 'Choose a buyer' }, ...able.map((one) => ({ value: String(one.id), label: `${one.name}, ${formatMoney(one.versions[0]?.price ?? 0)}` }))]} /><Button className="min-h-12" disabled={choice === ''} onClick={() => { const one = able.find((some) => String(some.id) === choice); if (one) (wantsYes ? props.pick : props.suggest)(one); }}>{wantsYes ? 'Select winner' : 'Suggest it to the seller'}</Button></div></section>}
            {why && <Notice>{why}</Notice>}
            {watchOnly && <Notice>Make offers is off. Buyers register and hear the news. End this campaign and start a new one to take offers.</Notice>}
            {offers.length === 0 ? <Empty title="No offers found for this property">Buyers see the campaign on the page of the property. Share it, and tell the people who came to see it.</Empty> : <>
                <Chips label="Which offers" items={groups} value={show} onChange={setShow} />
                <ul className="grid gap-3">{shown.map((one) => <OfferCard key={one.id} one={one} {...props} />)}</ul>
                {shown.length === 0 && <p className="text-ink-soft">No offer has this status now.</p>}</>}
        </div>
    );
}

const link = 'inline-flex min-h-11 items-center gap-2 font-medium text-action-dark hover:underline';
const names = (one: Offer) => { const list = (one.details?.buyers ?? []).map((some) => (some.for === 'company' && some.company ? some.company : `${some.first} ${some.last}`)); return list.length > 0 ? list.join(', ') : one.name; };
const loanWords = (one: Offer) => (one.details?.loan?.needs === true || one.versions[0]?.conditions.includes('finance') ? (one.details?.loan?.sum ? formatMoney(one.details.loan.sum * 100) : 'Yes') : 'No');
const settles = (one: Offer) => (one.details?.settle?.day ? formatDay(one.details.settle.day) : `${one.versions[0]?.days ?? 0} days`);

function StatusPick({ one, progress, isLive, tell }: List & { one: Offer }) {
    const state = stateOf(one);
    if (!isLive || one.status !== 'in') return <Badge tone={states[state].tone}>{states[state].label}</Badge>;
    return <div className="min-w-40"><SelectField label="Status" aria-label={`Status of ${one.name}`} value="" onChange={(event) => event.target.value && tell(one, event.target.value as Progress)} options={[{ value: '', label: states[state].label }, ...(['received', 'progressed', 'incomplete', 'declined'] as const).filter((to) => to !== one.progress).map((to) => ({ value: to, label: to === 'declined' ? 'Reject it' : `Mark as ${progress[to].toLowerCase()}` }))]} /></div>;
}

const WinButton = ({ one, able, wantsYes, pick, suggest, proposed, sellerNames }: List & { one: Offer }) => (!able.includes(one) ? null : wantsYes ? <Button onClick={() => pick(one)}>Select winner</Button> : proposed === one.id ? <span className="font-medium text-action-dark">{sellerNames.join(' and ')} decides now</span> : <Button look="line" onClick={() => suggest(one)}>Suggest it</Button>);
const Marks = ({ one }: { one: Offer }) => <>{one.marks.map((mark) => <Badge key={mark} tone={mark === 'Highest' ? 'good' : 'info'}>{mark}</Badge>)}{one.flag && <Badge tone="warn">Same browser</Badge>}</>;

function OfferCard(props: List & { one: Offer }) {
    const { one, conditions, read, zone } = props;
    const last = one.versions[0];
    if (!last) return null;
    const facts: [string, ReactNode][] = [['Conditions', last.conditions.length === 0 ? 'None' : last.conditions.map((key) => conditions[key]).join(', ')], ['Loan', loanWords(one)], ['Deposit', <>{formatMoney(last.depositCents)}{!last.isFixed && <span className="font-normal text-ink-soft"> ({last.deposit}%)</span>}</>], ['Settlement', settles(one)]];
    return (
        <li className={`overflow-hidden rounded-card border ${one.status === 'chosen' ? 'border-2 border-chart-3' : 'border-line'} ${one.status === 'back' || one.status === 'out' ? 'bg-canvas' : 'bg-surface'}`}>
            <div className={`flex flex-wrap items-start justify-between gap-x-4 gap-y-2 px-4 pt-4 pb-3 ${one.status === 'chosen' ? 'bg-good-soft' : ''}`}><div className="min-w-0"><p className="text-lg font-semibold wrap-anywhere">{names(one)}</p><p className="text-sm text-ink-soft">{one.member ? `Member ${one.member}. ` : ''}Buyers see the code {one.code}</p><p className="text-sm text-ink-soft">Sent {when(last.at, zone)}</p></div><div className="grid gap-1.5 sm:justify-items-end"><p className="text-2xl leading-tight font-bold tabular-nums">{formatMoney(last.price)}</p><div className="flex flex-wrap gap-1.5 sm:justify-end"><Marks one={one} /></div></div></div>
            <dl className="grid grid-cols-2 border-y border-line sm:grid-cols-4">{facts.map(([word, value]) => <div key={word} className="border-line px-4 py-2.5 not-first:sm:border-l nth-[n+3]:max-sm:border-t nth-[2n]:max-sm:border-l"><dt className="text-sm text-ink-soft">{word}</dt><dd className="font-medium wrap-anywhere">{value}</dd></div>)}</dl>
            {one.flag && <p className="px-4 pt-2.5 text-sm text-ink-soft">{one.flag} Please look closely.</p>}
            <div className="flex flex-wrap gap-x-5 px-4 pt-1">{one.phone && <a href={`tel:${one.phone.replace(/[^\d+]/g, '')}`} className={link}><Phone size={16} aria-hidden />{one.phone}</a>}{one.email && <a href={`mailto:${one.email}`} className={`${link} wrap-anywhere`}><Mail size={16} aria-hidden />{one.email}</a>}{one.lead !== null && <Link href={`/leads/${one.lead}`} className={link}><UserRound size={16} aria-hidden />Lead</Link>}</div>
            <div className="flex flex-wrap items-end justify-between gap-3 px-4 pt-1 pb-4"><StatusPick {...props} /><div className="flex flex-wrap gap-2.5"><Button look="line" onClick={() => read(one)}><FileText size={18} aria-hidden />See all details</Button><WinButton {...props} /></div></div>
        </li>
    );
}

function Timeline({ offers, home, round, steps, sign }: Props & { sign: Parameters<typeof CampaignSign>[0]['campaign'] }) {
    const [every, setEvery] = useState(false);
    const rows = offers.flatMap((one) => one.versions.map((version) => ({ ...version, code: one.member ?? one.code, name: one.name, isTop: version === one.versions[0] }))).sort((a, b) => b.at.localeCompare(a.at));
    const best = Math.max(0, ...offers.filter((one) => one.status === 'in' || one.status === 'chosen').map((one) => one.versions[0]?.price ?? 0));
    const line = [...rows].reverse();
    const tops = line.map((_, at) => Math.max(...line.slice(0, at + 1).map((one) => one.price)) / 100);
    return (
        <div className="grid grid-cols-1 gap-6">
            <CampaignSign campaign={{ ...sign, best: sign.best ?? 0 }} title="Campaign timeline" />
            <section><div className="mb-3 flex flex-wrap items-center justify-between gap-3"><h3 className="text-lg font-semibold">Offers, the newest first</h3><a href={`/offers/${round.id}/record`} className="inline-flex min-h-11 items-center justify-center gap-2 rounded-control border border-line-strong bg-surface px-5 font-semibold hover:bg-canvas"><FileDown size={18} aria-hidden />Export PDF</a></div>
                {rows.length === 0 ? <p className="text-ink-soft">No offers have been submitted yet.</p> : <table className="w-full text-left"><thead><tr className="border-b border-line-strong text-sm text-ink-soft"><th scope="col" className="py-2.5 font-medium">Date / Time</th><th scope="col" className="py-2.5 font-medium">Member code</th><th scope="col" className="py-2.5 text-right font-medium">Offer amount</th></tr></thead><tbody>{(every ? rows : rows.slice(0, 10)).map((one) => <tr key={one.code + one.at + one.price} className="border-b border-line"><td className="py-2.5">{when(one.at, home.zone)}</td><td className="py-2.5"><span className="font-semibold tabular-nums">{one.code}</span><span className="block text-sm text-ink-soft">{one.name}</span></td><td className="py-2.5 text-right"><strong>{formatMoney(one.price)}</strong>{one.isTop && one.price === best && <span className="ml-2"><Badge tone="good">Highest</Badge></span>}</td></tr>)}</tbody></table>}</section>
            {line.length > 1 && <Card title="How the highest price went"><LineChart title="Highest price after each offer" labels={line.map((one) => when(one.at, home.zone))} series={[{ name: 'Highest', values: tops }]} unit="$" /></Card>}
            <section><h3 className="mb-2 text-lg font-semibold">Everything that happened</h3><ol>{(every ? steps : steps.slice(0, 8)).map((one) => <li key={one.id} className="border-t border-line py-2.5"><p className={`wrap-anywhere ${one.kind === 'opened' && !every ? 'line-clamp-2' : ''}`}>{one.words}</p><p className="text-sm text-ink-soft">{one.who}, {when(one.at, home.zone)}</p></li>)}</ol>{(steps.length > 8 || rows.length > 10) && <button type="button" onClick={() => setEvery(!every)} className="mt-2 min-h-11 font-medium text-action-dark hover:underline">{every ? 'Show less' : 'View more'}</button>}</section>
        </div>
    );
}

/** The first four steps after the launch. The team, the legal contacts and the messages can always change. The rules that buyers read can change until the first buyer registers. */
function AfterLaunch({ step, round, home, now, setup, labels, allSees, lateMinutes, mayShowBest, team, agents, conditions, rules, winner, isLive, more, fullAddress, buyerCount }: Props & { step: number; winner: Legal | null; isLive: boolean; more: () => void }) {
    const [data, setData] = useState<Data>(() => startData(setup, now, home.zone, Object.keys(team)));
    const [errors, setErrors] = useState<Errors>({});
    const [state, setState] = useState<'' | 'Saving' | 'Saved'>('');
    const [tab, setTab] = useState<DetailsTab>('Notifications');
    const [open, setOpen] = useState(false);
    const set: SetData = (key, value) => { setData((all) => ({ ...all, [key]: value })); setState(''); setOpen(true); };
    const shared = { data, set, errors };
    const isRule = step === 0 || (step === DETAILS && tab !== 'Notifications' && tab !== 'Countdown');
    const isFree = step === TEAM || step === LEGAL || (step === DETAILS && tab === 'Notifications') || (isRule && buyerCount === 0);
    const save = () => {
        const gaps = step === LEGAL ? legalGaps(data.legal) : {};
        if (Object.keys(gaps).length > 0) { setErrors(gaps); return; }
        const all = toSend(data);
        const some = isRule ? { method: data.method, type: data.type, id: data.id, deposit: all.deposit, days: all.days, note: all.note, options: { buyers: data.options.buyers, public: data.options.public, firm: data.options.firm, deposit: data.options.deposit } } : step === TEAM ? { helpers: all.helpers } : step === LEGAL ? { legal: all.legal } : { tells: all.tells, options: { near: data.options.near, hour: data.options.hour } };
        router.put(`/offers/${round.id}/settings`, some, { preserveScroll: true, preserveState: true, onStart: () => setState('Saving'), onSuccess: () => { setErrors({}); setState('Saved'); setOpen(false); }, onError: (wrong) => { setErrors(wrong as Errors); setState(''); } });
    };
    return (
        <>
            {step === DETAILS && <TabRow value={tab} onChange={setTab} />}
            {isRule && isLive && <div className="mb-5"><Notice>{isFree ? 'No buyer has registered yet, so you can still change this. From the first buyer on it stays the same for everyone.' : `${buyerCount === 1 ? '1 buyer has' : `${buyerCount} buyers have`} read these rules already, so they stay the same for all of them. The team, the legal contacts, the messages and more time can still change.`}</Notice></div>}
            {isRule && errors.method && <p role="alert" className="mb-4 font-medium text-bad">{errors.method}</p>}
            {step === DETAILS && tab === 'Countdown' ? <Clock round={round} zone={home.zone} now={now} isLive={isLive} more={more} rules={rules} toMessages={() => setTab('Notifications')} /> : <>
            <fieldset disabled={!isFree || !isLive} className="min-w-0 disabled:opacity-80"><legend className="sr-only">{campaignSteps[step]?.label}</legend>
                {step === 0 && <SaleMethod {...shared} />}{step === TEAM && <SalesTeam {...shared} agents={agents} team={team} />}{step === LEGAL && <LegalContacts {...shared} buyer={winner} />}
                {step === DETAILS && (tab === 'Notifications' ? <div className="grid gap-4"><Notifications data={data} set={set} address={fullAddress} agency={agents[0] ?? home.host} />{!round.endless && <><Switch on={data.options.near} set={(on) => set('options', { ...data.options, near: on })} title="Send SMS to buyers when timer hits 70%" words="Also buyers who started an offer and did not send it." /><Switch on={data.options.hour} set={(on) => set('options', { ...data.options, hour: on })} title="Send SMS 1h before deadline" words="The last call, to every registered buyer." /></>}</div> : <OfferDetails {...shared} tab={tab} now={now} zone={home.zone} address={fullAddress} agency={agents[0] ?? home.host} late={lateMinutes} labels={labels} conditions={conditions} mayShowBest={mayShowBest} sees={allSees} />)}
            </fieldset></>}
            {step === 0 && <div className="mt-6 grid gap-3"><SmallTitle>{buyerCount === 0 ? 'The rules that buyers read' : 'The rules every buyer read'}</SmallTitle><RuleList rules={rules} /></div>}
            {isFree && isLive && <StepFoot left={<span />} state={state}><Button className="min-h-12 max-sm:w-full" disabled={!open} busy={state === 'Saving'} onClick={save}>Save changes</Button></StepFoot>}
        </>
    );
}

/** Everything the buyer filled in, one part at a time. */
function Whole({ one, conditions, who, papers, round }: { one: Offer; conditions: Record<string, string>; who: Record<string, string>; papers: Record<string, string>; round: number }) {
    const [part, setPart] = useState('buyers');
    const { buyers = [], loan, deposit, settle, texts } = one.details ?? {};
    const last = one.versions[0];
    const yes = (value: boolean | null | undefined) => (value === null || value === undefined ? null : value ? 'Yes' : 'No');
    const cash = (value: number | null | undefined) => (value === null || value === undefined ? null : formatMoney(value * 100));
    const parts: Record<string, [string, string | null | undefined][]> = {
        loan: loan ? [['Needs a loan', yes(loan.needs)], ['Talked with a bank', yes(loan.spoke)], ['Borrows', cash(loan.sum)], ['Bank or lender', loan.lender], ['Bank says yes within', loan.days ? `${loan.days} days` : null], ['Bank says yes by', loan.date ? formatDay(loan.date) : null], ['Broker', [loan.broker, loan.brokerPhone, loan.brokerEmail].filter(Boolean).join(', ')]] : [['Needs a loan', 'Not asked']],
        terms: [['Deposit', last ? terms(last, conditions)[0] : null], ['Paid at exchange', cash(deposit?.exchange)], ['The rest within', deposit?.days ? `${deposit.days} days` : null], ['Settles in', last ? `${last.days} days` : null], ['Settlement day they like', settle?.day ? formatDay(settle.day) : null], ['Wants the keys on', settle?.possession ? formatDay(settle.possession) : null], ['Dates can move', yes(settle?.flexible)]],
        wishes: [['Only if', last?.conditions.length ? last.conditions.map((key) => conditions[key]).join(', ') : 'No conditions'], ['Property chattels', texts?.goods], ['Special conditions', texts?.special], ['Comments', texts?.comments ?? last?.words]],
        legal: [['Company', one.legal?.firm], ['Name', one.legal?.name], ['Phone', one.legal?.phone], ['Email', one.legal?.email], ['Reference', one.legal?.reference], ['Address', [one.legal?.street, one.legal?.suburb, one.legal?.state, one.legal?.postcode].filter(Boolean).join(', ')]],
    };
    const rows = (parts[part] ?? []).filter(([, value]) => value);
    return <div><div className="mb-4"><Chips label="Part of the offer" items={[{ key: 'buyers', label: 'Buyers', total: buyers.length }, { key: 'loan', label: 'Finance' }, { key: 'terms', label: 'Deposit and settlement' }, { key: 'wishes', label: 'Conditions' }, { key: 'legal', label: 'Conveyancer' }]} value={part} onChange={setPart} /></div>
        {part === 'buyers' ? <ul className="grid gap-3">{buyers.map((some, at) => <li key={at} className="rounded-card border border-line p-4 wrap-anywhere"><strong className="block">{[some.first, some.middle, some.last].filter(Boolean).join(' ')}</strong><span className="block text-ink-soft">{who[some.for]?.replace(/^I am the buyer$/, 'Buys for themselves')}{some.company ? `: ${some.company}` : ''}{some.abn ? `, ABN ${some.abn}` : ''}</span>{[some.phone, some.email, [some.address, some.suburb, some.state, some.postcode].filter(Boolean).join(', '), some.docType && `${papers[some.docType] ?? 'Document'}${some.docNumber ? `, ${some.docNumber}` : ''}`].filter(Boolean).map((line) => <span key={line} className="block">{line}</span>)}</li>)}{one.papers.length > 0 && <li className="flex flex-wrap gap-x-5">{one.papers.map((name, at) => <a key={name + at} href={`/offers/${round}/papers/${one.id}/${at}`} className="inline-flex min-h-11 items-center gap-2 font-medium text-action-dark hover:underline"><FileText size={17} aria-hidden />Proof of identity{one.papers.length > 1 ? ` ${at + 1}` : ''}</a>)}</li>}</ul>
            : rows.length === 0 ? <p className="text-ink-soft">The buyer left this empty.</p> : <dl>{rows.map(([label, value]) => <div key={label} className="flex justify-between gap-4 border-t border-line py-2.5 first:border-0"><dt className="shrink-0 text-ink-soft">{label}</dt><dd className="min-w-0 text-right font-medium wrap-anywhere">{value}</dd></div>)}</dl>}</div>;
}

/** The buyer reads this at once. */
function Tell({ round, one, to, done }: { round: number; one: Offer; to: Progress; done: () => void }) {
    const form = useForm({ to, words: '' });
    const about = { received: 'They hear that you have their offer.', progressed: 'They hear that the seller looks at it.', incomplete: 'They hear what is missing, and send it again.', declined: 'They hear that the seller says no. This offer ends, and cannot be chosen any more.' }[to];
    return <form className="grid gap-4" onSubmit={(event) => { event.preventDefault(); form.post(`/offers/${round}/progress/${one.id}`, { preserveScroll: true, onSuccess: done }); }}><p>{about}</p>{(to === 'incomplete' || to === 'declined') && <TextField label={to === 'incomplete' ? 'What is missing?' : 'A few words, if you like'} required={to === 'incomplete'} maxLength={300} value={form.data.words} onChange={(event) => form.setData('words', event.target.value)} error={form.errors.words} />}<div className="grid grid-cols-2 gap-2.5"><Button look="line" onClick={done}>Not now</Button><Button type="submit" look={to === 'declined' ? 'danger' : undefined} busy={form.processing} disabled={to === 'incomplete' && form.data.words.trim() === ''}>Tell the buyer</Button></div></form>;
}

function SayYes({ round, one, isSeller, agentDecides, conditions, asksCode, done }: { agentDecides: boolean; asksCode: boolean; round: number; one: Offer; isSeller: boolean; conditions: Record<string, string>; done: () => void }) {
    const form = useForm({ how: '', code: '', agrees: false });
    const [sent, setSent] = useState(false);
    const [sending, setSending] = useState(false);
    const [problem, setProblem] = useState<string>();
    const code = () => router.post(`/offers/${round}/code/${one.id}`, {}, { preserveScroll: true, preserveState: true, onStart: () => setSending(true), onFinish: () => setSending(false), onSuccess: () => { setSent(true); setProblem(undefined); }, onError: (wrong) => setProblem(wrong.code) });
    const last = one.versions[0];
    const isReady = isSeller || (agentDecides ? form.data.agrees : form.data.how.trim() !== '');
    return (
        <form className="grid gap-4" onSubmit={(event) => { event.preventDefault(); form.post(`/offers/${round}/choose/${one.id}`, { preserveScroll: true, onSuccess: done }); }}>
            {last && <div className="rounded-card bg-canvas p-4"><p className="text-2xl font-bold">{formatMoney(last.price)}</p><ul className="text-ink-soft">{terms(last, conditions).map((line) => <li key={line}>{line}</li>)}</ul></div>}
            {one.flag && <Notice tone="warn">{one.flag} Please look closely before you say yes.</Notice>}
            <ul className="grid gap-1.5">{[`${one.name} hears it now, and gets the contract next.`, 'The property is under offer.', 'Every other buyer hears it. Their offers stay, in case this one falls through.', `This is not a contract. ${isSeller ? 'You are' : 'The seller is'} bound only after both have signed one.`].map((words) => <li key={words} className="flex gap-2"><Check size={19} aria-hidden className="mt-0.5 shrink-0 text-good" />{words}</li>)}</ul>
            {!isSeller && (agentDecides ? <div><label className="flex min-h-11 cursor-pointer items-start gap-3"><input type="checkbox" checked={form.data.agrees} onChange={(event) => form.setData('agrees', event.target.checked)} className="mt-0.5 size-6 shrink-0 accent-action" /><span>The seller agrees to this offer.</span></label>{form.errors.agrees && <p role="alert" className="text-sm font-medium text-bad">{form.errors.agrees}</p>}</div> : <TextField label="How did the seller say yes?" help="Kept in the record. Such as: by email on 3 March." required maxLength={300} value={form.data.how} onChange={(event) => form.setData('how', event.target.value)} error={form.errors.how} />)}
            {asksCode && (sent ? <div><CodeField label="The code we sent to your mobile" value={form.data.code} onChange={(value) => form.setData('code', value)} error={form.errors.code} /><button type="button" disabled={sending} onClick={code} className="mt-1 min-h-11 font-medium text-action-dark underline">Send a new code</button></div> : problem && <Notice tone="bad">{problem}{problem.startsWith('Add your mobile') && <> <Link href="/account/security" className="font-semibold underline">Add my mobile</Link></>}</Notice>)}
            <div className="grid grid-cols-2 gap-2.5"><Button look="line" onClick={done}>Not yet</Button>{asksCode && !sent ? <Button busy={sending} disabled={!isReady} onClick={code}>Send me a code</Button> : <Button type="submit" busy={form.processing} disabled={!isReady || (asksCode && form.data.code.length < 6)}>Select winner</Button>}</div>
        </form>
    );
}

/** The countdown after the launch: pause it, go on, give more time, or end it. The rules stay to read. */
function Clock({ round, zone, now, isLive, more, rules, toMessages }: { round: Props['round']; zone: string; now: string; isLive: boolean; more: () => void; rules: string[]; toMessages: () => void }) {
    const [asking, setAsking] = useState<'pause' | 'none' | null>(null);
    const [busy, setBusy] = useState(false);
    const left = useLeft(round.endsAt, now);
    const paused = round.paused ?? null;
    const runs = paused === null && !round.endless && round.waits === null && round.stage === 'takes';
    const send = (to: 'pause' | 'resume' | 'none') => router.post(`/offers/${round.id}/clock`, { to }, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => { setBusy(false); setAsking(null); } });
    const note = paused !== null ? 'Paused. Buyers can still offer' : round.endless ? 'No countdown' : round.waits ? 'Waiting to start' : left > 0 ? `${round.label ?? 'Offers close'} ${when(round.endsAt, zone)}` : 'Closed';
    return (
        <div className="grid gap-6">
            <SmallTitle>Countdown timer</SmallTitle>
            <TimeBoxes left={paused !== null ? paused * 1000 : round.endless || round.waits ? 0 : left} note={note} />
            {isLive && <div className="grid gap-2.5 sm:grid-cols-3">{paused !== null ? <Button className="min-h-12" busy={busy} onClick={() => send('resume')}>Resume</Button> : <Button look="line" className="min-h-12" disabled={!runs} onClick={() => setAsking('pause')}>Pause</Button>}<Button look="line" className="min-h-12" onClick={more}>{round.waits || (round.endless && paused === null) ? 'Set the end' : 'Give more time'}</Button><Button look="line" className="min-h-12" disabled={round.method === 'tender' || (round.endless && paused === null) || round.stage !== 'takes'} onClick={() => setAsking('none')}>End the countdown</Button></div>}
            {round.method === 'tender' && <Notice>A tender closes on its day, so its countdown cannot be ended.</Notice>}
            <div className="grid gap-3"><SmallTitle>What every buyer read</SmallTitle><RuleList rules={rules} /><p className="text-ink-soft">These rules stay the same for all buyers after the launch, so nobody gets a better chance. The two reminders by SMS are under <button type="button" onClick={toMessages} className="min-h-11 font-semibold text-action-dark underline">Notifications</button>.</p></div>
            <Dialog title={asking === 'none' ? 'End the countdown?' : 'Pause the countdown?'} open={asking !== null} onClose={() => setAsking(null)}><ul className="list-disc space-y-1.5 pl-5">{(asking === 'none' ? ['There is no closing time any more.', 'Buyers can offer until you select a winner. You can do that at any time.', 'Every buyer hears it now. Nobody loses time.'] : ['The clock stands still, and the time that is left is kept.', 'Buyers can still make an offer, or a better one.', 'Every buyer hears it now, and again when you press Resume.']).map((one) => <li key={one}>{one}</li>)}</ul><div className="mt-5 grid grid-cols-2 gap-2.5"><Button look="line" onClick={() => setAsking(null)}>Not now</Button><Button busy={busy} onClick={() => asking && send(asking)}>{asking === 'none' ? 'End it' : 'Pause it'}</Button></div></Dialog>
        </div>
    );
}

function MoreTime({ round, waits, end, now, zone, done }: { round: number; waits: boolean; end: string; now: string; zone: string; done: () => void }) {
    const from = new Date(Math.max(new Date(end).getTime(), new Date(now).getTime()) + 2 * 86_400_000).toISOString();
    const form = useForm({ day: clockDate(from, zone), time: '17:00' });
    return <form className="grid gap-4" onSubmit={(event) => { event.preventDefault(); form.post(`/offers/${round}/later`, { preserveScroll: true, onSuccess: done }); }}><p>{waits ? 'The countdown starts now, and no longer waits for more offers. Every buyer hears it at the same moment.' : 'Every buyer gets the new time at the same moment. The time can only move later.'}</p><div className="grid grid-cols-2 gap-4"><TextField label="Day" type="date" required min={clockDate(now, zone)} value={form.data.day} onChange={(event) => form.setData('day', event.target.value)} error={form.errors.day} /><SelectField label="Time" options={times} value={form.data.time} onChange={(event) => form.setData('time', event.target.value)} error={form.errors.time} /></div><Button type="submit" busy={form.processing}>Tell every buyer</Button></form>;
}

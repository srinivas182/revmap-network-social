import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { ArrowLeft, FileDown, FileText, Mail, Phone, UserRound } from '@/ui/icons';
import { useState } from 'react';
import { clockDate } from '@/lib/clock';
import { formatDay, formatMoney, formatNumber } from '@/lib/format';
import { useNews } from '@/lib/live';
import { Button, ButtonLink } from '@/ui/button';
import { Badge, Card, Empty, Notice, PageTitle } from '@/ui/card';
import { LineChart } from '@/ui/charts';
import { Dialog } from '@/ui/dialog';
import { SelectField, TextField } from '@/ui/field';
import { KpiGrid } from '@/ui/kpi';
import { ReasonDialog } from '@/ui/reason-dialog';
import { Countdown, LegalLines, RuleList, stages, terms, when, progressTone, type Common, type Legal, type More, type Progress, type Version } from './parts';
import { Chips } from '@/pages/sharing/tabs';
import { CodeField } from '@/ui/code-field';

type Offer = { id: number; number: number; name: string; email: string | null; phone: string | null; status: 'in' | 'back' | 'chosen' | 'out'; flag: string | null; papers: string[]; legal: Legal | null; lead: number | null; marks: string[]; details: More | null; progress: Progress; progressWords: string | null; versions: Version[] };
type Props = Common & { mayAct: boolean; sees: { buyers: string[]; public: string[] }; unsent: number; asksCode: boolean; progress: Record<Progress, string>; who: Record<string, string>; fullAddress: string; legal: Legal | null; helpers: string[]; isSeller: boolean; sellers: string[]; proposed: number | null; chosen: number | null; how: string | null; offers: Offer[]; steps: { id: number; who: string; kind: string; words: string; at: string }[] };

const ended = { back: 'Taken back', out: 'Ended' } as const;

export default function OfferBoard(props: Props) {
    const { round, home, now, rules, conditions, others, fullAddress, legal, helpers, isSeller, sellers, proposed, chosen, how, offers, steps, sees, unsent, asksCode, progress, who, mayAct } = props;
    const [show, setShow] = useState('all');
    const [reading, setReading] = useState<Offer | null>(null);
    const [telling, setTelling] = useState<{ one: Offer; to: Progress } | null>(null);
    const group = (one: Offer) => (one.status === 'back' ? 'back' : one.status === 'chosen' ? 'chosen' : one.progress === 'declined' ? 'declined' : one.status === 'out' ? 'out' : one.progress);
    const groups = [['all', 'All'], ['received', 'Received'], ['progressed', 'Progressed'], ['incomplete', 'Incomplete'], ['chosen', 'Chosen'], ['declined', 'Declined'], ['back', 'Taken back'], ['out', 'Ended']].map(([key = '', label = '']) => ({ key, label, total: key === 'all' ? offers.length : offers.filter((one) => group(one) === key).length })).filter((one) => one.key === 'all' || one.total > 0);
    const shown = show === 'all' ? offers : offers.filter((one) => group(one) === show);
    const [saying, setSaying] = useState<Offer | null>(null);
    const [asking, setAsking] = useState<'fell' | 'stop' | null>(null);
    const [later, setLater] = useState(false);
    const [every, setEvery] = useState(false);
    const [busy, setBusy] = useState(false);
    const errors = usePage().props.errors as Record<string, string>;
    useNews('alerts', () => router.reload({ only: ['round', 'now', 'others', 'offers', 'unsent', 'steps', 'proposed', 'chosen', 'rules'] }), 15);
    const [invite, setInvite] = useState(false);
    const post = (path: string) => router.post(`/offers/${round.id}/${path}`, {}, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) });
    const standing = offers.filter((one) => one.status === 'in' || one.status === 'chosen');
    const best = Math.max(0, ...standing.map((one) => one.versions[0]?.price ?? 0));
    const free = standing.filter((one) => one.versions[0]?.conditions.length === 0).length;
    const winner = offers.find((one) => one.id === chosen);
    const mayChoose = mayAct && (round.stage === 'choosing' || (round.stage === 'takes' && round.early));
    const decides = isSeller || sellers.length === 0;
    const stage = stages[round.stage];
    const line = offers.flatMap((one) => one.versions).sort((a, b) => a.at.localeCompare(b.at));
    const tops = line.map((_, at) => Math.max(...line.slice(0, at + 1).map((one) => one.price)) / 100);
    return (
        <>
            <Head title={`Offers for ${fullAddress}`} />
            <Link href="/offers" className="mb-2 inline-flex min-h-11 items-center gap-2 font-medium text-action-dark hover:underline"><ArrowLeft size={18} aria-hidden />Offers</Link>
            <PageTitle title={fullAddress} actions={<><a href={`/offers/${round.id}/record`} className="inline-flex min-h-11 items-center justify-center gap-2 rounded-control border border-line-strong bg-surface px-5 font-semibold hover:bg-canvas"><FileDown size={18} aria-hidden />Record</a>{mayAct && (round.stage === 'takes' || round.stage === 'choosing') ? <Button onClick={() => setLater(true)}>{round.waits ? 'Choose the day now' : round.stage === 'takes' ? 'Give more time' : 'Ask for best offers'}</Button> : <ButtonLink href={home.link}>See the home</ButtonLink>}</>}><Badge tone={stage.tone}>{stage.label}</Badge> <span className="ml-1">{home.price}</span></PageTitle>
            {!mayAct && <div className="mb-4"><Notice>SRE lets only the agent of this property and the seller answer offers. You can see everything here.</Notice></div>}
            {(errors.offer ?? errors.how) && <div className="mb-4"><Notice tone="bad">{errors.offer ?? errors.how}</Notice></div>}
            {winner && round.stage === 'agreed' && <div className="mb-4 lg:mb-5"><Card title={`Yes to ${winner.name}`}><p>{formatMoney(winner.versions[0]?.price ?? 0)}. {isSeller ? 'Your agent or conveyancer sends the contract now.' : 'Send the contract now.'} Nobody has to buy or sell until both have signed.{how ? ` The seller said yes: ${how}.` : ''}</p>{mayAct && <div className="mt-4 grid gap-2.5 sm:grid-cols-2"><Button look="line" onClick={() => setAsking('fell')}>It does not go ahead</Button><Button busy={busy} onClick={() => post('finish')}>Both signed the contract</Button></div>}</Card></div>}
            <KpiGrid items={[{ label: 'Offers', value: formatNumber(standing.length), note: unsent > 0 ? `${formatNumber(unsent)} more started and not sent` : others.count === null ? 'Buyers do not see this' : 'Every buyer sees this', tone: 'plain' }, { label: 'Highest', value: best > 0 ? formatMoney(best) : 'None yet', note: others.best !== null ? 'Every buyer sees this' : 'Buyers do not see this', tone: best > 0 ? 'good' : 'plain' }, { label: 'No conditions', value: formatNumber(free), note: `of ${formatNumber(standing.length)}`, tone: 'plain' }, { label: 'Made better', value: formatNumber(offers.reduce((sum, one) => sum + one.versions.length - 1, 0)), note: 'Times', tone: 'plain' }]} />
            <div className="grid gap-4 lg:grid-cols-[1.7fr_1fr] lg:items-start lg:gap-5">
                <div className="grid min-w-0 gap-4 lg:gap-5">
                    {round.stage === 'soon' && round.startsAt && <Notice>It opens {when(round.startsAt, home.zone)}. Buyers see that on the page of the home.</Notice>}
                    <div className="lg:hidden">{round.stage === 'takes' && <Countdown end={round.endsAt} now={now} zone={home.zone} waits={round.waits} label={round.label} />}</div>
                    {offers.length === 0 ? <Card><Empty title="No offers yet">Buyers see Make an offer on the page of the home. Share it, and tell the people who came to see it.</Empty></Card> : <Card title="Offers side by side">{groups.length > 2 && <div className="mb-4"><Chips label="Which offers" items={groups} value={show} onChange={setShow} /></div>}<ul className="grid gap-3">{shown.map((one) => <Row key={one.id} {...{ one, best, conditions, zone: home.zone, round: round.id, isSeller }} proposed={proposed === one.id} progress={progress} tell={mayAct && one.status === 'in' && !['done', 'stopped'].includes(round.stage) ? (to) => setTelling({ one, to }) : null} read={() => setReading(one)} choose={mayChoose && one.status === 'in' && one.flag === null ? <div className="mt-3">{decides ? <><Button className="w-full" onClick={() => setSaying(one)}>{isSeller ? 'Say yes to this one' : 'The seller says yes'}</Button>{!isSeller && <Button look="line" className="mt-2 w-full" onClick={() => setInvite(true)}>Suggest it to the seller</Button>}</> : proposed === one.id ? <p className="grid min-h-11 place-items-center rounded-control bg-action-soft px-4 font-medium text-action-dark">{sellers.join(' and ')} decides now</p> : <Button look="line" className="w-full" busy={busy} onClick={() => post(`propose/${one.id}`)}>Suggest it to the seller</Button>}</div> : null} />)}</ul></Card>}
                    {line.length > 1 && <Card title="How the highest price went"><LineChart title="Highest price after each offer" labels={line.map((one) => when(one.at, home.zone))} series={[{ name: 'Highest', values: tops }]} unit="$" /></Card>}
                </div>
                <div className="grid min-w-0 gap-4 lg:gap-5">
                    <div className="max-lg:hidden">{round.stage === 'takes' && <Countdown end={round.endsAt} now={now} zone={home.zone} waits={round.waits} label={round.label} />}</div>
                    <Card title="What happened" note="cannot be changed"><ol>{(every ? steps : steps.slice(0, 8)).map((one) => <li key={one.id} className="border-t border-line py-2.5 first:border-0 first:pt-0"><Words text={one.words} cuts={one.kind === 'opened'} /><p className="text-sm text-ink-soft">{one.who}, {when(one.at, home.zone)}</p></li>)}</ol>{steps.length > 8 && <button type="button" onClick={() => setEvery(!every)} className="mt-2 min-h-11 font-medium text-action-dark hover:underline">{every ? 'Show less' : `Show all ${steps.length}`}</button>}</Card>
                    <Card title="Who sees what"><dl className="grid gap-2"><div><dt className="text-ink-soft">Buyers who offered</dt><dd>{sees.buyers.join(', ') || 'Nothing of the others'}</dd></div><div><dt className="text-ink-soft">Everyone</dt><dd>{sees.public.join(', ') || 'Nothing'}</dd></div></dl></Card>
                    <Card title="How it is sold"><p><strong>{round.methodLabel}</strong>, {round.typeLabel.toLowerCase()}</p>{helpers.length > 0 && <p className="mt-2 text-ink-soft">Helped by {helpers.join(', ')}</p>}{legal && <div className="mt-3 border-t border-line pt-3"><p className="text-ink-soft">Conveyancer of the seller</p><LegalLines legal={legal} /></div>}</Card>
                    <Card title="The rules every buyer read"><RuleList rules={rules} /></Card>
                    {mayAct && ['soon', 'takes', 'choosing'].includes(round.stage) && <Button look="line" onClick={() => setAsking('stop')}>Stop taking offers</Button>}
                </div>
            </div>
            <Dialog title={saying ? `Yes to ${saying.name}?` : ''} open={saying !== null} onClose={() => setSaying(null)}>{saying && <SayYes key={saying.id} {...{ round: round.id, one: saying, isSeller, conditions, asksCode }} done={() => setSaying(null)} />}</Dialog>
            <Dialog title={reading ? `Offer of ${reading.name}` : ''} open={reading !== null} onClose={() => setReading(null)}>{reading && <Whole key={reading.id} one={reading} conditions={conditions} who={who} />}</Dialog>
            <Dialog title={telling ? `${telling.one.name}: ${progress[telling.to].toLowerCase()}` : ''} open={telling !== null} onClose={() => setTelling(null)}>{telling && <Tell key={telling.one.id + telling.to} round={round.id} one={telling.one} to={telling.to} done={() => setTelling(null)} />}</Dialog>
            <Dialog title={round.waits ? 'Choose the day it closes' : round.stage === 'takes' ? 'Give more time' : 'Ask everyone for a last and best offer'} open={later} onClose={() => setLater(false)}><MoreTime round={round.id} waits={round.waits !== null} end={round.waits ? now : round.endsAt} now={now} zone={home.zone} done={() => setLater(false)} /></Dialog>
            <Dialog title="Suggest it to the seller" open={invite} onClose={() => setInvite(false)}><p>The seller of this home is not on SRE yet, so nobody can answer a suggestion here.</p><ol className="mt-3 list-decimal space-y-1.5 pl-5"><li>Invite the seller on the page of the listing. They get an email and join with one press.</li><li>Come back here and press Suggest it to the seller. They see the offers side by side and say yes themselves.</li></ol><p className="mt-3 text-ink-soft">No time for that? Ask them by phone or email, then press The seller says yes and write how they told you.</p><div className="mt-5 grid grid-cols-2 gap-2.5"><Button look="line" onClick={() => setInvite(false)}>Not now</Button><ButtonLink href={`/listings/${home.id}`}>Invite the seller</ButtonLink></div></Dialog>
            <ReasonDialog title={asking === null ? null : asking === 'fell' ? 'It does not go ahead' : 'Stop taking offers'} text={asking === 'fell' ? 'This buyer reads your reason. The other offers still stand, and you can choose again.' : 'Every buyer hears it now, and reads your reason.'} action={`/offers/${round.id}/${asking ?? 'stop'}`} danger onClose={() => setAsking(null)} />
        </>
    );
}

function Words({ text, cuts }: { text: string; cuts: boolean }) {
    const [all, setAll] = useState(false);
    const isLong = cuts && text.length > 90;
    return <><p className={`wrap-anywhere ${isLong && !all ? 'line-clamp-2' : ''}`}>{text}</p>{isLong && <button type="button" aria-expanded={all} onClick={() => setAll(!all)} className="min-h-11 font-medium text-action-dark hover:underline">{all ? 'Show less' : 'Read all of it'}</button>}</>;
}

function Row({ one, best, conditions, zone, round, isSeller, proposed, choose, progress, tell, read }: { progress: Record<Progress, string>; tell: ((to: Progress) => void) | null; read: () => void; one: Offer; best: number; conditions: Record<string, string>; zone: string; round: number; isSeller: boolean; proposed: boolean; choose: React.ReactNode }) {
    const [all, setAll] = useState(false);
    const last = one.versions[0];
    if (!last) return null;
    const gone = one.status === 'back' || one.status === 'out';
    return (
        <li className={`rounded-card border p-4 ${one.status === 'chosen' ? 'border-chart-3 ring-1 ring-chart-3' : 'border-line'} ${gone ? 'bg-canvas' : ''}`}>
            <div className="flex flex-wrap items-start justify-between gap-x-3 gap-y-1.5"><div><p className="text-2xl font-bold">{formatMoney(last.price)}</p><p className="font-medium">{one.name}</p></div><div className="flex flex-wrap justify-end gap-1.5">{one.status === 'chosen' && <Badge tone="good">Chosen</Badge>}{(one.status === 'back' || one.status === 'out') && <Badge tone="plain">{ended[one.status]}</Badge>}{proposed && isSeller && <Badge tone="info">Your agent suggests this</Badge>}{!gone && one.status !== 'chosen' && <Badge tone={progressTone[one.progress]}>{progress[one.progress]}</Badge>}{one.progress === 'declined' && <Badge>Declined</Badge>}{one.flag && <Badge tone="warn">SRE looks at it</Badge>}{one.marks.map((mark) => <Badge key={mark} tone={mark === 'Highest' ? 'good' : 'info'}>{mark}</Badge>)}</div></div>
            {!gone && best > 0 && <div aria-hidden className="mt-2.5 h-3 overflow-hidden rounded-pill bg-canvas"><div className="h-full rounded-pill bg-action" style={{ width: `${(last.price / best) * 100}%` }} /></div>}
            <ul className="mt-2.5 grid gap-x-4 gap-y-1 sm:grid-cols-2">{terms(last, conditions).map((words) => <li key={words}>{words}</li>)}<li className="text-ink-soft">{when(last.at, zone)}</li></ul>
            {last.words && <p className="mt-2.5 rounded-control bg-canvas px-4 py-3">{last.words}</p>}
            {one.flag && <p className="mt-2 text-sm text-ink-soft">{one.flag} Other buyers do not see it until SRE has looked.</p>}
            {one.progressWords && one.progress === 'incomplete' && <p className="mt-2 text-ink-soft">You asked for: {one.progressWords}</p>}
            <div className="mt-2 flex flex-wrap gap-x-5">{one.details && <button type="button" onClick={read} className="min-h-11 font-medium text-action-dark hover:underline">Whole offer</button>}{one.phone && <a href={`tel:${one.phone.replace(/[^\d+]/g, '')}`} className="inline-flex min-h-11 items-center gap-2 font-medium text-action-dark hover:underline"><Phone size={17} aria-hidden />{one.phone}</a>}{one.email && <a href={`mailto:${one.email}`} className="inline-flex min-h-11 items-center gap-2 font-medium text-action-dark hover:underline"><Mail size={17} aria-hidden />Email</a>}{one.lead !== null && <Link href={`/leads/${one.lead}`} className="inline-flex min-h-11 items-center gap-2 font-medium text-action-dark hover:underline"><UserRound size={17} aria-hidden />Lead</Link>}{one.papers.map((name, at) => <a key={name + at} href={`/offers/${round}/papers/${one.id}/${at}`} className="inline-flex min-h-11 items-center gap-2 font-medium text-action-dark hover:underline"><FileText size={17} aria-hidden />ID</a>)}{one.versions.length > 1 && <button type="button" aria-expanded={all} onClick={() => setAll(!all)} className="min-h-11 font-medium text-action-dark hover:underline">{all ? 'Hide the first offers' : `Made better ${one.versions.length - 1} ${one.versions.length === 2 ? 'time' : 'times'}`}</button>}</div>
            {all && <ol className="mt-1 border-t border-line pt-2">{one.versions.slice(1).map((old) => <li key={old.at} className="flex justify-between gap-3 py-1 text-ink-soft"><span>{formatMoney(old.price)}. {terms(old, conditions).slice(1).join('. ')}</span><span className="whitespace-nowrap">{when(old.at, zone)}</span></li>)}</ol>}
            {tell && <div className="mt-2 flex flex-wrap items-center gap-2 border-t border-line pt-3"><span className="text-sm text-ink-soft">Tell the buyer:</span>{(['received', 'progressed', 'incomplete', 'declined'] as const).filter((to) => to !== one.progress).map((to) => <button key={to} type="button" onClick={() => tell(to)} className="min-h-11 rounded-pill border border-line-strong px-4 font-medium hover:bg-canvas">{progress[to]}</button>)}</div>}
            {choose}
        </li>
    );
}

/** Everything the buyer filled in, one part at a time. */
function Whole({ one, conditions, who }: { one: Offer; conditions: Record<string, string>; who: Record<string, string> }) {
    const [part, setPart] = useState('buyers');
    const { buyers = [], loan, deposit, settle, texts } = one.details ?? {};
    const last = one.versions[0];
    const yes = (value: boolean | null | undefined) => (value === null || value === undefined ? null : value ? 'Yes' : 'No');
    const cash = (value: number | null | undefined) => (value === null || value === undefined ? null : formatMoney(value * 100));
    const parts: Record<string, [string, string | null | undefined][]> = {
        loan: loan ? [['Needs a loan', yes(loan.needs)], ['Talked with a bank', yes(loan.spoke)], ['Borrows', cash(loan.sum)], ['Bank or lender', loan.lender], ['Bank says yes within', loan.days ? `${loan.days} days` : null], ['Broker', [loan.broker, loan.brokerPhone, loan.brokerEmail].filter(Boolean).join(', ')]] : [['Needs a loan', 'Not asked']],
        terms: [['Deposit', last ? terms(last, conditions)[0] : null], ['Paid at exchange', cash(deposit?.exchange)], ['The rest within', deposit?.days ? `${deposit.days} days` : null], ['Settles in', last ? `${last.days} days` : null], ['Settlement day they like', settle?.day ? formatDay(settle.day) : null], ['Wants the keys on', settle?.possession ? formatDay(settle.possession) : null], ['Dates can move', yes(settle?.flexible)]],
        wishes: [['Only if', last?.conditions.length ? last.conditions.map((key) => conditions[key]).join(', ') : 'No conditions'], ['Stays in the home', texts?.goods], ['Special conditions', texts?.special], ['Words to the seller', last?.words]],
        legal: [['Company', one.legal?.firm], ['Name', one.legal?.name], ['Phone', one.legal?.phone], ['Email', one.legal?.email]],
    };
    const rows = (parts[part] ?? []).filter(([, value]) => value);
    return <div><div className="mb-4"><Chips label="Part of the offer" items={[{ key: 'buyers', label: 'Buyers', total: buyers.length }, { key: 'loan', label: 'Loan' }, { key: 'terms', label: 'Deposit and dates' }, { key: 'wishes', label: 'Conditions' }, { key: 'legal', label: 'Conveyancer' }]} value={part} onChange={setPart} /></div>
        {part === 'buyers' ? <ul className="grid gap-3">{buyers.map((some, at) => <li key={at} className="rounded-card border border-line p-4 wrap-anywhere"><strong className="block">{some.first} {some.last}</strong><span className="block text-ink-soft">{who[some.for]?.replace(/^I am the buyer$/, 'Buys for themselves')}{some.company ? `: ${some.company}` : ''}{some.abn ? `, ABN ${some.abn}` : ''}</span>{[some.phone, some.email, some.address].filter(Boolean).map((line) => <span key={line} className="block">{line}</span>)}</li>)}</ul>
            : rows.length === 0 ? <p className="text-ink-soft">The buyer left this empty.</p> : <dl>{rows.map(([label, value]) => <div key={label} className="flex justify-between gap-4 border-t border-line py-2.5 first:border-0"><dt className="shrink-0 text-ink-soft">{label}</dt><dd className="min-w-0 text-right font-medium wrap-anywhere">{value}</dd></div>)}</dl>}</div>;
}

/** The buyer reads this at once. */
function Tell({ round, one, to, done }: { round: number; one: Offer; to: Progress; done: () => void }) {
    const form = useForm({ to, words: '' });
    const about = { received: 'They hear that you have their offer.', progressed: 'They hear that the seller looks at it.', incomplete: 'They hear what is missing, and send it again.', declined: 'They hear that the seller says no. This offer ends, and cannot be chosen any more.' }[to];
    return <form className="grid gap-4" onSubmit={(event) => { event.preventDefault(); form.post(`/offers/${round}/progress/${one.id}`, { preserveScroll: true, onSuccess: done }); }}><p>{about}</p>{(to === 'incomplete' || to === 'declined') && <TextField label={to === 'incomplete' ? 'What is missing?' : 'A few words, if you like'} required={to === 'incomplete'} maxLength={300} value={form.data.words} onChange={(event) => form.setData('words', event.target.value)} error={form.errors.words} />}<div className="grid grid-cols-2 gap-2.5"><Button look="line" onClick={done}>Not now</Button><Button type="submit" look={to === 'declined' ? 'danger' : undefined} busy={form.processing} disabled={to === 'incomplete' && form.data.words.trim() === ''}>Tell the buyer</Button></div></form>;
}

function SayYes({ round, one, isSeller, conditions, asksCode, done }: { asksCode: boolean; round: number; one: Offer; isSeller: boolean; conditions: Record<string, string>; done: () => void }) {
    const form = useForm({ how: '', code: '' });
    const [sent, setSent] = useState(false);
    const [sending, setSending] = useState(false);
    const [problem, setProblem] = useState<string>();
    const code = () => router.post(`/offers/${round}/code/${one.id}`, {}, { preserveScroll: true, preserveState: true, onStart: () => setSending(true), onFinish: () => setSending(false), onSuccess: () => { setSent(true); setProblem(undefined); }, onError: (wrong) => setProblem(wrong.code) });
    const last = one.versions[0];
    return (
        <form className="grid gap-4" onSubmit={(event) => { event.preventDefault(); form.post(`/offers/${round}/choose/${one.id}`, { preserveScroll: true, onSuccess: done }); }}>
            {last && <div className="rounded-card bg-canvas p-4"><p className="text-2xl font-bold">{formatMoney(last.price)}</p><ul className="text-ink-soft">{terms(last, conditions).map((line) => <li key={line}>{line}</li>)}</ul></div>}
            <ul className="list-disc space-y-1.5 pl-5"><li>{one.name} hears it now, and gets the contract next.</li><li>Every other buyer hears that another offer was chosen. Their offers stay in case this one falls through.</li><li>This is not a contract. {isSeller ? 'You are' : 'The seller is'} bound only after both have signed one.</li></ul>
            {!isSeller && <TextField label="How did the seller say yes?" help="Kept in the record. Such as: by email on 3 March." required maxLength={300} value={form.data.how} onChange={(event) => form.setData('how', event.target.value)} error={form.errors.how} />}
            {asksCode && (sent ? <div><CodeField label="The code we sent to your mobile" value={form.data.code} onChange={(value) => form.setData('code', value)} error={form.errors.code} /><button type="button" disabled={sending} onClick={code} className="mt-1 min-h-11 font-medium text-action-dark underline">Send a new code</button></div> : problem && <Notice tone="bad">{problem}{problem.startsWith('Add your mobile') && <> <Link href="/account/security" className="font-semibold underline">Add my mobile</Link></>}</Notice>)}
            <div className="grid grid-cols-2 gap-2.5"><Button look="line" onClick={done}>Not yet</Button>{asksCode && !sent ? <Button busy={sending} disabled={!isSeller && form.data.how.trim() === ''} onClick={code}>Send me a code</Button> : <Button type="submit" busy={form.processing} disabled={asksCode && form.data.code.length < 6}>Yes, choose</Button>}</div>
        </form>
    );
}

export const times = Array.from({ length: 27 }, (_, at) => { const hour = 8 + Math.floor(at / 2); return { value: `${String(hour).padStart(2, '0')}:${at % 2 ? '30' : '00'}`, label: `${hour > 12 ? hour - 12 : hour}:${at % 2 ? '30' : '00'} ${hour < 12 ? 'am' : 'pm'}` }; });

function MoreTime({ round, waits, end, now, zone, done }: { round: number; waits: boolean; end: string; now: string; zone: string; done: () => void }) {
    const from = new Date(Math.max(new Date(end).getTime(), new Date(now).getTime()) + 2 * 86_400_000).toISOString();
    const form = useForm({ day: clockDate(from, zone), time: '17:00' });
    return <form className="grid gap-4" onSubmit={(event) => { event.preventDefault(); form.post(`/offers/${round}/later`, { preserveScroll: true, onSuccess: done }); }}><p>{waits ? 'The countdown starts now, and no longer waits for more offers. Every buyer hears it at the same moment.' : 'Every buyer gets the new time at the same moment. The time can only move later.'}</p><div className="grid grid-cols-2 gap-4"><TextField label="Day" type="date" required min={clockDate(now, zone)} value={form.data.day} onChange={(event) => form.setData('day', event.target.value)} error={form.errors.day} /><SelectField label="Time" options={times} value={form.data.time} onChange={(event) => form.setData('time', event.target.value)} error={form.errors.time} /></div><Button type="submit" busy={form.processing}>Tell every buyer</Button></form>;
}

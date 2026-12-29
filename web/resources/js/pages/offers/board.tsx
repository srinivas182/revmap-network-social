import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { ArrowLeft, FileDown, FileText, Mail, Phone, UserRound } from '@/ui/icons';
import { useState } from 'react';
import { clockDate } from '@/lib/clock';
import { formatMoney, formatNumber } from '@/lib/format';
import { useNews } from '@/lib/live';
import { Button, ButtonLink } from '@/ui/button';
import { Badge, Card, Empty, Notice, PageTitle } from '@/ui/card';
import { LineChart } from '@/ui/charts';
import { Dialog } from '@/ui/dialog';
import { SelectField, TextField } from '@/ui/field';
import { KpiGrid } from '@/ui/kpi';
import { ReasonDialog } from '@/ui/reason-dialog';
import { Countdown, LegalLines, RuleList, stages, terms, when, type Common, type Legal, type Version } from './parts';

type Offer = { id: number; number: number; name: string; email: string | null; phone: string | null; status: 'in' | 'back' | 'chosen' | 'out'; flag: string | null; papers: string[]; legal: Legal | null; lead: number | null; marks: string[]; versions: Version[] };
type Props = Common & { fullAddress: string; legal: Legal | null; helpers: string[]; isSeller: boolean; sellers: string[]; proposed: number | null; chosen: number | null; how: string | null; offers: Offer[]; steps: { id: number; who: string; kind: string; words: string; at: string }[] };

const ended = { back: 'Taken back', out: 'Ended' } as const;

export default function OfferBoard(props: Props) {
    const { round, home, now, rules, conditions, fullAddress, legal, helpers, isSeller, sellers, proposed, chosen, how, offers, steps } = props;
    const [saying, setSaying] = useState<Offer | null>(null);
    const [asking, setAsking] = useState<'fell' | 'stop' | null>(null);
    const [later, setLater] = useState(false);
    const [every, setEvery] = useState(false);
    const [busy, setBusy] = useState(false);
    const errors = usePage().props.errors as Record<string, string>;
    useNews('alerts', () => router.reload({ only: ['round', 'now', 'others', 'offers', 'steps', 'proposed', 'chosen', 'rules'] }), 15);
    const [invite, setInvite] = useState(false);
    const post = (path: string) => router.post(`/offers/${round.id}/${path}`, {}, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) });
    const standing = offers.filter((one) => one.status === 'in' || one.status === 'chosen');
    const best = Math.max(0, ...standing.map((one) => one.versions[0]?.price ?? 0));
    const free = standing.filter((one) => one.versions[0]?.conditions.length === 0).length;
    const winner = offers.find((one) => one.id === chosen);
    const mayChoose = round.stage === 'choosing' || (round.stage === 'takes' && round.early);
    const decides = isSeller || sellers.length === 0;
    const stage = stages[round.stage];
    const line = offers.flatMap((one) => one.versions).sort((a, b) => a.at.localeCompare(b.at));
    const tops = line.map((_, at) => Math.max(...line.slice(0, at + 1).map((one) => one.price)) / 100);
    return (
        <>
            <Head title={`Offers for ${fullAddress}`} />
            <Link href="/offers" className="mb-2 inline-flex min-h-11 items-center gap-2 font-medium text-action-dark hover:underline"><ArrowLeft size={18} aria-hidden />Offers</Link>
            <PageTitle title={fullAddress} actions={<><a href={`/offers/${round.id}/record`} className="inline-flex min-h-11 items-center justify-center gap-2 rounded-control border border-line-strong bg-surface px-5 font-semibold hover:bg-canvas"><FileDown size={18} aria-hidden />Record</a>{round.stage === 'takes' || round.stage === 'choosing' ? <Button onClick={() => setLater(true)}>{round.stage === 'takes' ? 'Give more time' : 'Ask for best offers'}</Button> : <ButtonLink href={home.link}>See the home</ButtonLink>}</>}><Badge tone={stage.tone}>{stage.label}</Badge> <span className="ml-1">{home.price}</span></PageTitle>
            {(errors.offer ?? errors.how) && <div className="mb-4"><Notice tone="bad">{errors.offer ?? errors.how}</Notice></div>}
            {winner && round.stage === 'agreed' && <div className="mb-4 lg:mb-5"><Card title={`Yes to ${winner.name}`}><p>{formatMoney(winner.versions[0]?.price ?? 0)}. {isSeller ? 'Your agent or conveyancer sends the contract now.' : 'Send the contract now.'} Nobody has to buy or sell until both have signed.{how ? ` The seller said yes: ${how}.` : ''}</p><div className="mt-4 grid gap-2.5 sm:grid-cols-2"><Button look="line" onClick={() => setAsking('fell')}>It does not go ahead</Button><Button busy={busy} onClick={() => post('finish')}>Both signed the contract</Button></div></Card></div>}
            <KpiGrid items={[{ label: 'Offers', value: formatNumber(standing.length), note: round.shows === 'none' ? 'Buyers do not see this' : 'Every buyer sees this', tone: 'plain' }, { label: 'Highest', value: best > 0 ? formatMoney(best) : 'None yet', note: round.shows === 'best' ? 'Every buyer sees this' : 'Buyers do not see this', tone: best > 0 ? 'good' : 'plain' }, { label: 'No conditions', value: formatNumber(free), note: `of ${formatNumber(standing.length)}`, tone: 'plain' }, { label: 'Made better', value: formatNumber(offers.reduce((sum, one) => sum + one.versions.length - 1, 0)), note: 'Times', tone: 'plain' }]} />
            <div className="grid gap-4 lg:grid-cols-[1.7fr_1fr] lg:items-start lg:gap-5">
                <div className="grid min-w-0 gap-4 lg:gap-5">
                    {round.stage === 'soon' && round.startsAt && <Notice>It opens {when(round.startsAt, home.zone)}. Buyers see that on the page of the home.</Notice>}
                    <div className="lg:hidden">{round.stage === 'takes' && <Countdown end={round.endsAt} now={now} zone={home.zone} />}</div>
                    {offers.length === 0 ? <Card><Empty title="No offers yet">Buyers see Make an offer on the page of the home. Share it, and tell the people who came to see it.</Empty></Card> : <Card title="Offers side by side"><ul className="grid gap-3">{offers.map((one) => <Row key={one.id} {...{ one, best, conditions, zone: home.zone, round: round.id, isSeller }} proposed={proposed === one.id} choose={mayChoose && one.status === 'in' && one.flag === null ? <div className="mt-3">{decides ? <><Button className="w-full" onClick={() => setSaying(one)}>{isSeller ? 'Say yes to this one' : 'The seller says yes'}</Button>{!isSeller && <Button look="line" className="mt-2 w-full" onClick={() => setInvite(true)}>Suggest it to the seller</Button>}</> : proposed === one.id ? <p className="grid min-h-11 place-items-center rounded-control bg-action-soft px-4 font-medium text-action-dark">{sellers.join(' and ')} decides now</p> : <Button look="line" className="w-full" busy={busy} onClick={() => post(`propose/${one.id}`)}>Suggest it to the seller</Button>}</div> : null} />)}</ul></Card>}
                    {line.length > 1 && <Card title="How the highest price went"><LineChart title="Highest price after each offer" labels={line.map((one) => when(one.at, home.zone))} series={[{ name: 'Highest', values: tops }]} unit="$" /></Card>}
                </div>
                <div className="grid min-w-0 gap-4 lg:gap-5">
                    <div className="max-lg:hidden">{round.stage === 'takes' && <Countdown end={round.endsAt} now={now} zone={home.zone} />}</div>
                    <Card title="What happened" note="cannot be changed"><ol>{(every ? steps : steps.slice(0, 8)).map((one) => <li key={one.id} className="border-t border-line py-2.5 first:border-0 first:pt-0"><Words text={one.words} cuts={one.kind === 'opened'} /><p className="text-sm text-ink-soft">{one.who}, {when(one.at, home.zone)}</p></li>)}</ol>{steps.length > 8 && <button type="button" onClick={() => setEvery(!every)} className="mt-2 min-h-11 font-medium text-action-dark hover:underline">{every ? 'Show less' : `Show all ${steps.length}`}</button>}</Card>
                    <Card title="How it is sold"><p><strong>{round.methodLabel}</strong>, {round.typeLabel.toLowerCase()}</p>{helpers.length > 0 && <p className="mt-2 text-ink-soft">Helped by {helpers.join(', ')}</p>}{legal && <div className="mt-3 border-t border-line pt-3"><p className="text-ink-soft">Conveyancer of the seller</p><LegalLines legal={legal} /></div>}</Card>
                    <Card title="The rules every buyer read"><RuleList rules={rules} /></Card>
                    {['soon', 'takes', 'choosing'].includes(round.stage) && <Button look="line" onClick={() => setAsking('stop')}>Stop taking offers</Button>}
                </div>
            </div>
            <Dialog title={saying ? `Yes to ${saying.name}?` : ''} open={saying !== null} onClose={() => setSaying(null)}>{saying && <SayYes key={saying.id} {...{ round: round.id, one: saying, isSeller, conditions }} done={() => setSaying(null)} />}</Dialog>
            <Dialog title={round.stage === 'takes' ? 'Give more time' : 'Ask everyone for a last and best offer'} open={later} onClose={() => setLater(false)}><MoreTime round={round.id} end={round.endsAt} now={now} zone={home.zone} done={() => setLater(false)} /></Dialog>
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

function Row({ one, best, conditions, zone, round, isSeller, proposed, choose }: { one: Offer; best: number; conditions: Record<string, string>; zone: string; round: number; isSeller: boolean; proposed: boolean; choose: React.ReactNode }) {
    const [all, setAll] = useState(false);
    const last = one.versions[0];
    if (!last) return null;
    const gone = one.status === 'back' || one.status === 'out';
    return (
        <li className={`rounded-card border p-4 ${one.status === 'chosen' ? 'border-chart-3 ring-1 ring-chart-3' : 'border-line'} ${gone ? 'bg-canvas' : ''}`}>
            <div className="flex flex-wrap items-start justify-between gap-x-3 gap-y-1.5"><div><p className="text-2xl font-bold">{formatMoney(last.price)}</p><p className="font-medium">{one.name}</p></div><div className="flex flex-wrap justify-end gap-1.5">{one.status === 'chosen' && <Badge tone="good">Chosen</Badge>}{(one.status === 'back' || one.status === 'out') && <Badge tone="plain">{ended[one.status]}</Badge>}{proposed && isSeller && <Badge tone="info">Your agent suggests this</Badge>}{one.flag && <Badge tone="warn">SRE looks at it</Badge>}{one.marks.map((mark) => <Badge key={mark} tone={mark === 'Highest' ? 'good' : 'info'}>{mark}</Badge>)}</div></div>
            {!gone && best > 0 && <div aria-hidden className="mt-2.5 h-3 overflow-hidden rounded-pill bg-canvas"><div className="h-full rounded-pill bg-action" style={{ width: `${(last.price / best) * 100}%` }} /></div>}
            <ul className="mt-2.5 grid gap-x-4 gap-y-1 sm:grid-cols-2">{terms(last, conditions).map((words) => <li key={words}>{words}</li>)}<li className="text-ink-soft">{when(last.at, zone)}</li></ul>
            {last.words && <p className="mt-2.5 rounded-control bg-canvas px-4 py-3">{last.words}</p>}
            {one.flag && <p className="mt-2 text-sm text-ink-soft">{one.flag} Other buyers do not see it until SRE has looked.</p>}
            <div className="mt-2 flex flex-wrap gap-x-5">{one.phone && <a href={`tel:${one.phone.replace(/[^\d+]/g, '')}`} className="inline-flex min-h-11 items-center gap-2 font-medium text-action-dark hover:underline"><Phone size={17} aria-hidden />{one.phone}</a>}{one.email && <a href={`mailto:${one.email}`} className="inline-flex min-h-11 items-center gap-2 font-medium text-action-dark hover:underline"><Mail size={17} aria-hidden />Email</a>}{one.lead !== null && <Link href={`/leads/${one.lead}`} className="inline-flex min-h-11 items-center gap-2 font-medium text-action-dark hover:underline"><UserRound size={17} aria-hidden />Lead</Link>}{one.papers.map((name, at) => <a key={name + at} href={`/offers/${round}/papers/${one.id}/${at}`} className="inline-flex min-h-11 items-center gap-2 font-medium text-action-dark hover:underline"><FileText size={17} aria-hidden />ID</a>)}{one.versions.length > 1 && <button type="button" aria-expanded={all} onClick={() => setAll(!all)} className="min-h-11 font-medium text-action-dark hover:underline">{all ? 'Hide the first offers' : `Made better ${one.versions.length - 1} ${one.versions.length === 2 ? 'time' : 'times'}`}</button>}</div>
            {all && <ol className="mt-1 border-t border-line pt-2">{one.versions.slice(1).map((old) => <li key={old.at} className="flex justify-between gap-3 py-1 text-ink-soft"><span>{formatMoney(old.price)}. {terms(old, conditions).slice(1).join('. ')}</span><span className="whitespace-nowrap">{when(old.at, zone)}</span></li>)}</ol>}
            {choose}
        </li>
    );
}

function SayYes({ round, one, isSeller, conditions, done }: { round: number; one: Offer; isSeller: boolean; conditions: Record<string, string>; done: () => void }) {
    const form = useForm({ how: '' });
    const last = one.versions[0];
    return (
        <form className="grid gap-4" onSubmit={(event) => { event.preventDefault(); form.post(`/offers/${round}/choose/${one.id}`, { preserveScroll: true, onSuccess: done }); }}>
            {last && <div className="rounded-card bg-canvas p-4"><p className="text-2xl font-bold">{formatMoney(last.price)}</p><ul className="text-ink-soft">{terms(last, conditions).map((line) => <li key={line}>{line}</li>)}</ul></div>}
            <ul className="list-disc space-y-1.5 pl-5"><li>{one.name} hears it now, and gets the contract next.</li><li>Every other buyer hears that another offer was chosen. Their offers stay in case this one falls through.</li><li>This is not a contract. {isSeller ? 'You are' : 'The seller is'} bound only after both have signed one.</li></ul>
            {!isSeller && <TextField label="How did the seller say yes?" help="Kept in the record. Such as: by email on 3 March." required maxLength={300} value={form.data.how} onChange={(event) => form.setData('how', event.target.value)} error={form.errors.how} />}
            <div className="grid grid-cols-2 gap-2.5"><Button look="line" onClick={done}>Not yet</Button><Button type="submit" busy={form.processing}>Yes, choose</Button></div>
        </form>
    );
}

export const times = Array.from({ length: 27 }, (_, at) => { const hour = 8 + Math.floor(at / 2); return { value: `${String(hour).padStart(2, '0')}:${at % 2 ? '30' : '00'}`, label: `${hour > 12 ? hour - 12 : hour}:${at % 2 ? '30' : '00'} ${hour < 12 ? 'am' : 'pm'}` }; });

function MoreTime({ round, end, now, zone, done }: { round: number; end: string; now: string; zone: string; done: () => void }) {
    const from = new Date(Math.max(new Date(end).getTime(), new Date(now).getTime()) + 2 * 86_400_000).toISOString();
    const form = useForm({ day: clockDate(from, zone), time: '17:00' });
    return <form className="grid gap-4" onSubmit={(event) => { event.preventDefault(); form.post(`/offers/${round}/later`, { preserveScroll: true, onSuccess: done }); }}><p>Every buyer gets the new time at the same moment. The time can only move later.</p><div className="grid grid-cols-2 gap-4"><TextField label="Day" type="date" required min={clockDate(now, zone)} value={form.data.day} onChange={(event) => form.setData('day', event.target.value)} error={form.errors.day} /><SelectField label="Time" options={times} value={form.data.time} onChange={(event) => form.setData('time', event.target.value)} error={form.errors.time} /></div><Button type="submit" busy={form.processing}>Tell every buyer</Button></form>;
}

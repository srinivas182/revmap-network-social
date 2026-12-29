import { Head, Link, router } from '@inertiajs/react';
import { ArrowLeft, Phone } from '@/ui/icons';
import { useState } from 'react';
import { formatMoney, formatNumber } from '@/lib/format';
import { useNews } from '@/lib/live';
import { Button } from '@/ui/button';
import { Badge, Card, Notice } from '@/ui/card';
import { Dialog } from '@/ui/dialog';
import { OfferForm, type Draft } from './offer-form';
import { Countdown, LegalLines, RuleList, terms, when, type Common, type Legal, type More, type Progress, type Version } from './parts';

type Mine = { id: number; number: number; status: 'in' | 'back' | 'chosen' | 'out'; hasId: boolean; legal: Legal | null; theirs: Legal | null; versions: Version[]; isBest: boolean; details: More | null; progress: Progress; progressWords: string | null; rank: { place: number; of: number } | null };
type Props = Common & { agreement: string; me: { name: string; email: string; phone: string | null }; mine: Mine | null; draft: Draft | null; who: Record<string, string> };

const places = ['', 'first', 'second', 'third'];

export default function MakeOffer(props: Props) {
    const { round, home, now, rules, others, mine, conditions } = props;
    const [editing, setEditing] = useState(false);
    const [leaving, setLeaving] = useState(false);
    const [busy, setBusy] = useState(false);
    const [raising, setRaising] = useState<number | null>(null);
    useNews('alerts', () => router.reload({ only: ['round', 'now', 'others', 'mine', 'rules'] }), 15);
    const takes = round.stage === 'takes';
    const last = mine?.versions[0];
    const form = takes && (mine === null || ((mine.status === 'in' || (mine.status === 'back' && round.mayReturn)) && editing));
    const says = mine === null ? null : mine.status === 'chosen' ? { tone: 'good' as const, title: round.stage === 'done' ? 'The home is yours' : 'The seller says yes to your offer', words: round.stage === 'done' ? 'The contract is signed. Congratulations.' : `${home.host.replace(/^./, (letter) => letter.toUpperCase())} sends you the contract. Ask a lawyer or conveyancer to read it before you sign.` }
        : mine.status === 'back' ? { tone: 'plain' as const, title: 'You took your offer back', words: 'Nothing more happens with it.' } : mine.status === 'out' ? { tone: 'plain' as const, title: 'This offer has ended', words: 'Thank you for your offer. Other homes wait for you.' }
        : mine.progress === 'incomplete' ? { tone: 'warn' as const, title: 'Your offer needs something', words: mine.progressWords ?? 'Ask the agent what is missing.' } : mine.progress === 'progressed' && round.stage !== 'agreed' ? { tone: 'good' as const, title: 'Your offer goes on', words: 'The agent looks at it with the seller.' } : round.stage === 'takes' ? { tone: 'info' as const, title: 'The seller has your offer', words: 'You hear from us the moment something changes.' } : round.stage === 'choosing' ? { tone: 'warn' as const, title: 'The seller chooses now', words: 'Offers are closed. You hear from us as soon as the seller says something.' } : { tone: 'warn' as const, title: 'The seller chose another offer', words: 'Yours stays here in case that one does not go ahead. You can take it back.' };
    return (
        <>
            <Head title={`Offer for ${home.address}`} />
            <Link href={home.link} className="mb-2 inline-flex min-h-11 items-center gap-2 font-medium text-action-dark hover:underline"><ArrowLeft size={18} aria-hidden />The home</Link>
            <div className="mb-5 flex items-center gap-4">{home.photo && <img src={home.photo} alt="" className="h-20 w-28 shrink-0 rounded-control object-cover" />}<div className="min-w-0"><h1 className="text-2xl font-bold sm:text-3xl">{home.address}</h1><p className="text-ink-soft">{home.price}</p></div></div>
            <div className="grid gap-4 lg:grid-cols-[1.5fr_1fr] lg:items-start lg:gap-5">
                <div className="grid min-w-0 gap-4 lg:gap-5">
                    <div className="lg:hidden"><Countdown end={round.endsAt} now={now} zone={home.zone} clock={round.clock} waits={round.waits} label={round.label} /></div>
                    {mine !== null && last && says && !form && <Card title="My offer" note={`buyer ${mine.number}`}>
                        <Notice tone={says.tone}><strong className="block">{says.title}</strong>{says.words}</Notice>
                        <p className="mt-4 text-3xl font-bold">{formatMoney(last.price)} {mine.isBest && <Badge tone="good">Highest now</Badge>}</p>
                        {mine.rank && mine.status === 'in' && <p className="font-medium">{mine.rank.of === 1 ? 'The only offer now' : `Your price is ${places[mine.rank.place] ?? `number ${mine.rank.place}`} of ${mine.rank.of}`}</p>}
                        <ul className="mt-1 text-ink-soft">{terms(last, conditions).map((line) => <li key={line}>{line}</li>)}</ul>
                        {last.words && <p className="mt-3 rounded-control bg-canvas px-4 py-3">{last.words}</p>}
                        {(mine.status === 'in' || (mine.status === 'chosen' && round.stage === 'agreed')) && <div className="mt-4 grid grid-cols-2 gap-2.5"><Button look="line" onClick={() => setLeaving(true)}>Take it back</Button>{takes ? <Button onClick={() => setEditing(true)}>Make it better</Button> : home.phone ? <a href={`tel:${home.phone.replace(/[^\d+]/g, '')}`} className="inline-flex min-h-11 items-center justify-center gap-2 rounded-control border border-line-strong px-4 font-semibold hover:bg-canvas"><Phone size={18} aria-hidden />Call</a> : <span />}</div>}
                        {mine.status === 'in' && takes && round.type !== 'interest' && <div className="mt-4 border-t border-line pt-4"><p className="mb-2 font-medium">Add a little, with the same terms</p><div className="grid grid-cols-3 gap-2.5">{[500, 1000, 5000].map((more) => <Button key={more} look="line" className="px-2" onClick={() => setRaising(more)}>+{formatMoney(more * 100)}</Button>)}</div></div>}
                        {mine.status === 'back' && takes && round.mayReturn && <Button className="mt-4 w-full" onClick={() => setEditing(true)}>Offer again</Button>}
                    </Card>}
                    {form && <OfferForm key={last?.at ?? 'new'} {...props} old={mine} last={last} cancel={mine === null ? null : () => setEditing(false)} done={() => setEditing(false)} />}
                    {round.stage === 'soon' && round.startsAt && <Card title="Not open yet"><p>Offers open {when(round.startsAt, home.zone)}. Read the rules now, and come back then.</p></Card>}
                    {mine?.theirs && <Card title="Conveyancer of the seller"><LegalLines legal={mine.theirs} /></Card>}
                    {mine === null && !takes && round.stage !== 'soon' && <Card title="Offers are closed"><p>Nobody can offer for this home now. Look for other homes, or ask {home.host}.</p></Card>}
                    {mine !== null && mine.versions.length > 1 && <Card title="What I offered"><ol>{mine.versions.map((one) => <li key={one.at} className="border-t border-line py-3 first:border-0 first:pt-0 last:pb-0"><div className="flex items-baseline justify-between gap-3"><strong className="font-semibold">{formatMoney(one.price)}</strong><span className="text-sm text-ink-soft">{when(one.at, home.zone)}</span></div><p className="text-ink-soft">{terms(one, conditions).join('. ')}</p></li>)}</ol></Card>}
                </div>
                <div className="grid min-w-0 gap-4 lg:gap-5">
                    <div className="max-lg:hidden"><Countdown end={round.endsAt} now={now} zone={home.zone} clock={round.clock} waits={round.waits} label={round.label} /></div>
                    {(others.count !== null || others.firm !== null || others.values !== null || others.best !== null) && <Card title={mine ? 'What every buyer sees' : 'What everyone sees'}><dl className="grid grid-cols-2 gap-2.5">{others.count !== null && <div className="rounded-control bg-canvas px-4 py-3"><dt className="text-ink-soft">Offers</dt><dd className="text-2xl font-bold">{formatNumber(others.count)}</dd></div>}{others.firm !== null && <div className="rounded-control bg-canvas px-4 py-3"><dt className="text-ink-soft">No conditions</dt><dd className="text-2xl font-bold">{formatNumber(others.firm)}</dd></div>}{others.best !== null && <div className="rounded-control bg-canvas px-4 py-3"><dt className="text-ink-soft">Highest</dt><dd className="text-2xl font-bold">{formatMoney(others.best)}</dd></div>}</dl>{others.values !== null && others.values.length > 0 && <><p className="mt-4 mb-2 font-medium">All prices, without names</p><ol className="flex flex-wrap gap-2">{others.values.map((one, index) => <li key={index} className="rounded-pill bg-canvas px-3 py-1.5 font-medium">{formatMoney(one)}</li>)}</ol></>}</Card>}
                    <Card title="The same rules for everyone"><RuleList rules={rules} />{round.terms.note && <p className="mt-4 rounded-control bg-canvas px-4 py-3"><strong className="font-semibold">From the seller: </strong>{round.terms.note}</p>}</Card>
                </div>
            </div>
            <Dialog title={raising === null || !last ? '' : `Offer ${formatMoney(last.price + raising * 100)}?`} open={raising !== null} onClose={() => setRaising(null)}>{raising !== null && last && <><p>That is {formatMoney(raising * 100)} more. The deposit, dates and conditions stay the same. {round.mayLower ? '' : 'Your price cannot go down after this.'}</p><div className="mt-5 grid grid-cols-2 gap-2.5"><Button look="line" onClick={() => setRaising(null)}>Not now</Button><Button busy={busy} onClick={() => router.post(`/offers/${round.id}/raise`, { by: raising }, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => { setBusy(false); setRaising(null); } })}>Yes, offer it</Button></div></>}</Dialog>
            <Dialog title="Take your offer back?" open={leaving} onClose={() => setLeaving(false)}><p>{round.mayReturn ? 'The seller cannot choose it any more. You can offer again until it closes.' : 'The seller cannot choose it any more, and you cannot offer again for this home in this round.'}</p><div className="mt-5 grid grid-cols-2 gap-2.5"><Button look="line" onClick={() => setLeaving(false)}>Keep it</Button><Button look="danger" busy={busy} onClick={() => router.post(`/offers/${round.id}/back`, {}, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => { setBusy(false); setLeaving(false); } })}>Take it back</Button></div></Dialog>
        </>
    );
}

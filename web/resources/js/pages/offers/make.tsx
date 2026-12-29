import { Head, Link, router, useForm } from '@inertiajs/react';
import { ArrowLeft, Check, FileText, Phone, X } from '@/ui/icons';
import { useState } from 'react';
import { formatMoney, formatNumber } from '@/lib/format';
import { useNews } from '@/lib/live';
import { Button } from '@/ui/button';
import { Badge, Card, Notice } from '@/ui/card';
import { Dialog } from '@/ui/dialog';
import { SelectField, TextField } from '@/ui/field';
import { FileField } from '@/ui/file-field';
import { TextArea } from '@/ui/text-area';
import { Countdown, LegalLines, RuleList, terms, when, type Common, type Legal, type Version } from './parts';

type Mine = { id: number; number: number; status: 'in' | 'back' | 'chosen' | 'out'; hasId: boolean; legal: Legal | null; theirs: Legal | null; versions: Version[]; isBest: boolean };
type Props = Common & { agreement: string; me: { name: string; email: string; phone: string | null }; mine: Mine | null };

export default function MakeOffer(props: Props) {
    const { round, home, now, rules, others, mine, conditions } = props;
    const [editing, setEditing] = useState(false);
    const [leaving, setLeaving] = useState(false);
    const [busy, setBusy] = useState(false);
    useNews('alerts', () => router.reload({ only: ['round', 'now', 'others', 'mine', 'rules'] }), 15);
    const takes = round.stage === 'takes';
    const last = mine?.versions[0];
    const form = takes && (mine === null || ((mine.status === 'in' || (mine.status === 'back' && round.mayReturn)) && editing));
    const says = mine === null ? null : mine.status === 'chosen' ? { tone: 'good' as const, title: round.stage === 'done' ? 'The home is yours' : 'The seller says yes to your offer', words: round.stage === 'done' ? 'The contract is signed. Congratulations.' : `${home.host.replace(/^./, (letter) => letter.toUpperCase())} sends you the contract. Ask a lawyer or conveyancer to read it before you sign.` }
        : mine.status === 'back' ? { tone: 'plain' as const, title: 'You took your offer back', words: 'Nothing more happens with it.' } : mine.status === 'out' ? { tone: 'plain' as const, title: 'This offer has ended', words: 'Thank you for your offer. Other homes wait for you.' }
        : round.stage === 'takes' ? { tone: 'info' as const, title: 'The seller has your offer', words: 'You hear from us the moment something changes.' } : round.stage === 'choosing' ? { tone: 'warn' as const, title: 'The seller chooses now', words: 'Offers are closed. You hear from us as soon as the seller says something.' } : { tone: 'warn' as const, title: 'The seller chose another offer', words: 'Yours stays here in case that one does not go ahead. You can take it back.' };
    return (
        <>
            <Head title={`Offer for ${home.address}`} />
            <Link href={home.link} className="mb-2 inline-flex min-h-11 items-center gap-2 font-medium text-action-dark hover:underline"><ArrowLeft size={18} aria-hidden />The home</Link>
            <div className="mb-5 flex items-center gap-4">{home.photo && <img src={home.photo} alt="" className="h-20 w-28 shrink-0 rounded-control object-cover" />}<div className="min-w-0"><h1 className="text-2xl font-bold sm:text-3xl">{home.address}</h1><p className="text-ink-soft">{home.price}</p></div></div>
            <div className="grid gap-4 lg:grid-cols-[1.5fr_1fr] lg:items-start lg:gap-5">
                <div className="grid min-w-0 gap-4 lg:gap-5">
                    <div className="lg:hidden"><Countdown end={round.endsAt} now={now} zone={home.zone} clock={round.clock} /></div>
                    {mine !== null && last && says && !form && <Card title="My offer" note={`buyer ${mine.number}`}>
                        <Notice tone={says.tone}><strong className="block">{says.title}</strong>{says.words}</Notice>
                        <p className="mt-4 text-3xl font-bold">{formatMoney(last.price)} {mine.isBest && <Badge tone="good">Highest now</Badge>}</p>
                        <ul className="mt-1 text-ink-soft">{terms(last, conditions).map((line) => <li key={line}>{line}</li>)}</ul>
                        {last.words && <p className="mt-3 rounded-control bg-canvas px-4 py-3">{last.words}</p>}
                        {(mine.status === 'in' || (mine.status === 'chosen' && round.stage === 'agreed')) && <div className="mt-4 grid grid-cols-2 gap-2.5"><Button look="line" onClick={() => setLeaving(true)}>Take it back</Button>{takes ? <Button onClick={() => setEditing(true)}>Make it better</Button> : home.phone ? <a href={`tel:${home.phone.replace(/[^\d+]/g, '')}`} className="inline-flex min-h-11 items-center justify-center gap-2 rounded-control border border-line-strong px-4 font-semibold hover:bg-canvas"><Phone size={18} aria-hidden />Call</a> : <span />}</div>}
                        {mine.status === 'back' && takes && round.mayReturn && <Button className="mt-4 w-full" onClick={() => setEditing(true)}>Offer again</Button>}
                    </Card>}
                    {form && <OfferForm key={last?.at ?? 'new'} {...props} last={last} cancel={mine === null ? null : () => setEditing(false)} done={() => setEditing(false)} />}
                    {round.stage === 'soon' && round.startsAt && <Card title="Not open yet"><p>Offers open {when(round.startsAt, home.zone)}. Read the rules now, and come back then.</p></Card>}
                    {mine?.theirs && <Card title="Conveyancer of the seller"><LegalLines legal={mine.theirs} /></Card>}
                    {mine === null && !takes && round.stage !== 'soon' && <Card title="Offers are closed"><p>Nobody can offer for this home now. Look for other homes, or ask {home.host}.</p></Card>}
                    {mine !== null && mine.versions.length > 1 && <Card title="What I offered"><ol>{mine.versions.map((one) => <li key={one.at} className="border-t border-line py-3 first:border-0 first:pt-0 last:pb-0"><div className="flex items-baseline justify-between gap-3"><strong className="font-semibold">{formatMoney(one.price)}</strong><span className="text-sm text-ink-soft">{when(one.at, home.zone)}</span></div><p className="text-ink-soft">{terms(one, conditions).join('. ')}</p></li>)}</ol></Card>}
                </div>
                <div className="grid min-w-0 gap-4 lg:gap-5">
                    <div className="max-lg:hidden"><Countdown end={round.endsAt} now={now} zone={home.zone} clock={round.clock} /></div>
                    {others.count !== null && <Card title="What everyone sees"><dl className="grid grid-cols-2 gap-2.5"><div className="rounded-control bg-canvas px-4 py-3"><dt className="text-ink-soft">Offers</dt><dd className="text-2xl font-bold">{formatNumber(others.count)}</dd></div>{round.shows === 'best' && <div className="rounded-control bg-canvas px-4 py-3"><dt className="text-ink-soft">Highest</dt><dd className="text-2xl font-bold">{others.best === null ? 'None yet' : formatMoney(others.best)}</dd></div>}</dl></Card>}
                    <Card title="The same rules for everyone"><RuleList rules={rules} />{round.terms.note && <p className="mt-4 rounded-control bg-canvas px-4 py-3"><strong className="font-semibold">From the seller: </strong>{round.terms.note}</p>}</Card>
                </div>
            </div>
            <Dialog title="Take your offer back?" open={leaving} onClose={() => setLeaving(false)}><p>{round.mayReturn ? 'The seller cannot choose it any more. You can offer again until it closes.' : 'The seller cannot choose it any more, and you cannot offer again for this home in this round.'}</p><div className="mt-5 grid grid-cols-2 gap-2.5"><Button look="line" onClick={() => setLeaving(false)}>Keep it</Button><Button look="danger" busy={busy} onClick={() => router.post(`/offers/${round.id}/back`, {}, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => { setBusy(false); setLeaving(false); } })}>Take it back</Button></div></Dialog>
        </>
    );
}

const steps = ['Price', 'Terms', 'Check'];

function OfferForm({ round, home, conditions, agreement, me, mine, last, cancel, done }: Props & { last?: Version; cancel: (() => void) | null; done: () => void }) {
    const [step, setStep] = useState(0);
    const form = useForm<{ price: string; deposit: string; days: string; conditions: string[]; words: string; papers: File[]; legal: { firm: string; name: string; email: string; phone: string }; agree: boolean; agreement: string }>({ price: last ? String(last.price / 100) : '', deposit: String(last?.deposit ?? round.terms.deposit), days: String(last?.days ?? round.terms.days), conditions: last?.conditions ?? [], words: last?.words ?? '', papers: [], legal: { firm: mine?.legal?.firm ?? '', name: mine?.legal?.name ?? '', email: mine?.legal?.email ?? '', phone: mine?.legal?.phone ?? '' }, agree: false, agreement });
    const isInterest = round.type === 'interest';
    const isSerious = round.type === 'serious';
    const { data } = form;
    const errors = form.errors as Record<string, string>;
    const price = Number(data.price || 0);
    const low = last !== undefined && !round.mayLower && mine?.status === 'in' && price * 100 < last.price;
    const days = [...new Set([30, 45, 60, 90, 120, round.terms.days, Number(data.days)])].filter((one) => one > 0).sort((a, b) => a - b);
    const send = () => { form.transform((all) => ({ ...all, words: all.words || null, legal: isSerious ? all.legal : null }) as unknown as typeof all); form.post(`/offers/${round.id}/offer`, { preserveScroll: true, forceFormData: true, onSuccess: done, onError: (wrong) => setStep('price' in wrong ? 0 : 'conditions' in wrong || 'deposit' in wrong || 'papers' in wrong || Object.keys(wrong).some((key) => key.startsWith('legal')) ? 1 : 2) }); };
    const needsId = round.needsId && !mine?.hasId;
    const seen: Version = { price: price * 100, deposit: Number(data.deposit || 0), depositCents: price * Number(data.deposit || 0), days: Number(data.days), conditions: data.conditions, words: null, at: '' };
    return (
        <Card title={last ? 'Make it better' : isInterest ? 'I am interested' : 'Make an offer'}>
            <ol className="mb-5 grid grid-cols-3 gap-2" aria-label="Steps">{steps.map((label, at) => <li key={label} aria-current={at === step ? 'step' : undefined}><span className={`block h-1.5 rounded-pill ${at <= step ? 'bg-action' : 'bg-line'}`} /><span className={`mt-1.5 block text-sm ${at === step ? 'font-semibold' : 'text-ink-soft'}`}>{label}</span></li>)}</ol>
            <form className="grid grid-cols-1 gap-4" onSubmit={(event) => { event.preventDefault(); if (step < 2) setStep(step + 1); else send(); }}>
                {errors.offer && <Notice tone="bad">{errors.offer}</Notice>}
                {step === 0 && <>
                    <TextField label="Your price ($)" required inputMode="numeric" className="text-2xl font-bold" value={data.price === '' ? '' : formatNumber(price)} onChange={(event) => form.setData('price', event.target.value.replace(/\D/g, '').slice(0, 9))} error={errors.price ?? (low ? `Your price cannot go down. It was ${formatMoney(last.price)}.` : undefined)} />
                    {last && <div className="grid grid-cols-3 gap-2.5">{[5000, 10000, 25000].map((more) => <Button key={more} look="line" className="px-2" onClick={() => form.setData('price', String(price + more))}>+{formatMoney(more * 100)}</Button>)}</div>}
                    <Button type="submit" className="min-h-12" disabled={price < 1000 || low}>Next</Button>
                </>}
                {step === 1 && <>
                    {!isInterest && <div className="grid gap-4 sm:grid-cols-2"><TextField label="Deposit (% of the price)" required inputMode="numeric" value={data.deposit} onChange={(event) => form.setData('deposit', event.target.value.replace(/\D/g, '').slice(0, 3))} help={formatMoney(seen.depositCents)} error={errors.deposit} /><SelectField label="Settle in" options={days.map((one) => ({ value: String(one), label: `${one} days` }))} value={data.days} onChange={(event) => form.setData('days', event.target.value)} error={errors.days} /></div>}
                    {!isInterest && <fieldset className="grid gap-2"><legend className="mb-2 font-medium">I buy only if</legend>{round.terms.conditions.length === 0 ? <p className="text-ink-soft">The seller takes only offers with no conditions.</p> : round.terms.conditions.map((key) => <label key={key} className={`flex min-h-12 cursor-pointer items-center gap-3 rounded-control border px-4 ${data.conditions.includes(key) ? 'border-action bg-action-soft' : 'border-line-strong'}`}><input type="checkbox" checked={data.conditions.includes(key)} onChange={(event) => form.setData('conditions', event.target.checked ? [...data.conditions, key] : data.conditions.filter((one) => one !== key))} className="size-6 accent-action" />{conditions[key]}</label>)}{errors.conditions && <p role="alert" className="text-sm font-medium text-bad">{errors.conditions}</p>}<p className="text-sm text-ink-soft">Fewer conditions make an offer stronger. Leave them out only when you are sure.</p></fieldset>}
                    <TextArea label="A few words to the seller" rows={2} maxLength={500} value={data.words} onChange={(event) => form.setData('words', event.target.value)} error={errors.words} />
                    {isSerious && <fieldset><legend className="mb-2 font-medium">Your conveyancer or lawyer</legend><div className="grid gap-3 sm:grid-cols-2">{([['name', 'Name', 'text'], ['firm', 'Company', 'text'], ['email', 'Email', 'email'], ['phone', 'Phone', 'tel']] as const).map(([key, label, type]) => <TextField key={key} label={label} type={type} required={key === 'name'} value={data.legal[key]} onChange={(event) => form.setData('legal', { ...data.legal, [key]: event.target.value })} error={errors[`legal.${key}`]} />)}</div></fieldset>}
                    {needsId && <><FileField label="Photo of your ID" help="Driver licence or passport. Only the agent and the seller can open it." file={null} onChange={(file) => file && form.setData('papers', [...data.papers, file].slice(0, 2))} error={errors.papers ?? errors['papers.0']} />{data.papers.map((file, at) => <p key={`${file.name}${at}`} className="flex min-h-11 items-center gap-3"><FileText size={20} aria-hidden className="shrink-0 text-ink-soft" /><span className="min-w-0 flex-1 truncate">{file.name}</span><button type="button" aria-label={`Take away ${file.name}`} onClick={() => form.setData('papers', data.papers.filter((_, index) => index !== at))} className="grid size-11 place-items-center rounded-control hover:bg-canvas"><X size={19} aria-hidden /></button></p>)}</>}
                    <div className="grid grid-cols-2 gap-2.5"><Button look="line" className="min-h-12" onClick={() => setStep(0)}>Back</Button><Button type="submit" className="min-h-12" disabled={data.deposit === '' || Number(data.deposit) > 100 || (needsId && data.papers.length === 0) || (isSerious && data.legal.name.trim() === '')}>Next</Button></div>
                </>}
                {step === 2 && <>
                    <div className="rounded-card bg-canvas p-4"><p className="text-3xl font-bold">{formatMoney(price * 100)}</p><ul className="mt-2 grid gap-1.5">{(isInterest ? ['No deposit, days or conditions yet'] : terms(seen, conditions)).map((line) => <li key={line} className="flex gap-2.5"><Check size={20} aria-hidden className="mt-0.5 shrink-0 text-good" />{line}</li>)}</ul></div>
                    <p className="text-ink-soft">From {me.name}, {me.email}{me.phone ? `, ${me.phone}` : ''}, to {home.host}.</p>
                    <div><label className="flex cursor-pointer items-start gap-3"><input type="checkbox" checked={data.agree} onChange={(event) => form.setData('agree', event.target.checked)} className="mt-0.5 size-6 shrink-0 accent-action" /><span>{agreement}</span></label>{(errors.agree ?? errors.agreement) && <p role="alert" className="mt-1.5 text-sm font-medium text-bad">{errors.agree ?? errors.agreement}</p>}</div>
                    <div className="grid grid-cols-2 gap-2.5"><Button look="line" className="min-h-12" onClick={() => setStep(1)}>Back</Button><Button type="submit" className="min-h-12" busy={form.processing} busyText="Sending" disabled={!data.agree}>Send my offer</Button></div>
                </>}
                {cancel && <button type="button" onClick={cancel} className="min-h-11 font-medium text-action-dark underline">Keep it as it is</button>}
            </form>
        </Card>
    );
}

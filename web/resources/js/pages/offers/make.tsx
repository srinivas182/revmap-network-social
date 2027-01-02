import { Head, router, useForm, usePage } from '@inertiajs/react';
import { useEffect, useRef, useState, type ReactNode } from 'react';
import { formatMoney, formatNumber } from '@/lib/format';
import { useNews } from '@/lib/live';
import { tellPulse } from '@/lib/pulse';
import { Button, ButtonLink } from '@/ui/button';
import { Badge, Card, Notice } from '@/ui/card';
import { Dialog } from '@/ui/dialog';
import { SelectField, TextField, today } from '@/ui/field';
import { FileField } from '@/ui/file-field';
import { Check, FileText, HandCoins, ListUl, Phone, Timer, UserRound, Wallet, X } from '@/ui/icons';
import { PlaceFields } from '@/ui/place-fields';
import { TextArea } from '@/ui/text-area';
import { CampaignFrame, SmallTitle, StepFoot, type CampaignStep } from './campaign-frame';
import { digits, gapsOf, nobody, partOf, startOffer, toOffer, type Data, type Draft, type Loan, type Me, type Part } from './offer-data';
import { CampaignSign, LegalLines, LiveSteps, RuleList, stages, terms, when, type Activity, type Buyer, type Common, type Legal, type More, type Progress, type Version } from './parts';

type Mine = { id: number; code: string; number: number; status: 'in' | 'back' | 'chosen' | 'out'; hasId: boolean; legal: Legal | null; theirs: Legal | null; versions: Version[]; isBest: boolean; details: More | null; progress: Progress; progressWords: string | null; rank: { place: number; of: number } | null };
type Props = Common & { agreement: string; me: Me; mine: Mine | null; draft: Draft | null; who: Record<string, string>; papers: Record<string, string>; states: string[]; activity: Activity[]; registered: boolean };

const signs: Record<Part, CampaignStep & { lead: string }> = {
    live: { label: 'Live Campaign', words: 'Current offer and bidding', icon: Timer, lead: 'The offers and the time that is left. Everyone gets the same rules.' }, buyers: { label: 'Buyer Details', words: 'Who is making this offer', icon: UserRound, lead: 'Add every buyer named on this offer, and show who they are.' }, finance: { label: 'Finance', words: 'Loan and broker', icon: Wallet, lead: 'Tell if your offer waits for a loan.' },
    deposit: { label: 'Deposit & Settlement', words: 'Offer, deposit, dates', icon: HandCoins, lead: 'Your price, the deposit and the dates.' }, conditions: { label: 'Conditions', words: 'Chattels and special terms', icon: ListUl, lead: 'What stays in the property, and what your offer depends on.' }, legal: { label: 'Conveyancer', words: 'Solicitor details', icon: FileText, lead: 'Who looks at the contract for you. Then submit your offer.' },
};
const places = ['', 'first', 'second', 'third'];
const Radios = <Key extends string>({ name, label, items, value, onChange, error }: { name: string; label: string; items: [Key, string][]; value: Key | null; onChange: (key: Key) => void; error?: string }) => <fieldset><legend className="mb-1 font-medium">{label}</legend><div className="flex flex-wrap gap-x-6">{items.map(([key, word]) => <label key={key} className="flex min-h-11 cursor-pointer items-center gap-2.5"><input type="radio" name={name} className="size-5 accent-action" checked={value === key} onChange={() => onChange(key)} />{word}</label>)}</div>{error && <p role="alert" className="text-sm font-medium text-bad">{error}</p>}</fieldset>;

/** The campaign as a buyer sees it: live offers first, then the steps of their own offer. It is kept while they type. */
export default function MakeOffer(props: Props) {
    const { round, home, rules, others, mine, conditions, activity, registered, draft, me, agreement } = props;
    const last = mine?.versions[0];
    const isInterest = round.type === 'interest';
    const isSerious = round.type === 'serious';
    const asksLoan = !isInterest && round.terms.conditions.includes('finance');
    const parts: Part[] = isInterest ? ['live', 'deposit'] : ['live', 'buyers', ...(asksLoan ? ['finance' as const] : []), 'deposit', 'conditions', ...(isSerious ? ['legal' as const] : [])];
    const [at, setAt] = useState(0);
    const [furthest, setFurthest] = useState(draft !== null || mine !== null ? parts.length - 1 : 1);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [touched, setTouched] = useState(false);
    const [state, setState] = useState(draft === null ? '' : 'Saved to draft');
    const [who, setWho] = useState(0);
    const [leaving, setLeaving] = useState(false);
    const [busy, setBusy] = useState(false);
    const form = useForm<Data>(() => startOffer(round, me, draft, mine, last, agreement));
    const { data } = form;
    const pulses = (usePage().props as unknown as { pulse?: boolean }).pulse === true;
    const top = useRef<HTMLHeadingElement>(null);
    useNews('alerts', () => router.reload({ only: ['round', 'now', 'others', 'mine', 'rules', 'activity'] }), 15);

    const mayOffer = round.takes && (mine === null || mine.status === 'in' || (mine.status === 'back' && round.mayReturn));
    const part = parts[Math.min(at, parts.length - 1)] ?? 'live';
    const needsId = round.needsId && !mine?.hasId;
    const least = last !== undefined && !round.mayLower && mine?.status === 'in' ? last.price : null;
    const checks = { asksLoan, needsId, isSerious, isInterest, least, money: formatMoney };
    const set = <Key extends keyof Data>(key: Key, value: Data[Key]) => { form.setData((all) => ({ ...all, [key]: value })); setTouched(true); setState(''); setErrors((was) => (Object.keys(was).length === 0 ? was : {})); };
    const loan = (more: Partial<Loan>) => set('loan', { ...data.loan, ...more });
    const buyer = (index: number, more: Partial<Buyer>) => set('buyers', data.buyers.map((one, place) => (place === index ? { ...one, ...more } : one)));
    const go = (to: number) => { setAt(to); setFurthest((was) => Math.max(was, to)); requestAnimationFrame(() => { top.current?.focus({ preventScroll: true }); window.scrollTo({ top: 0 }); }); };

    // Kept two seconds after the last change. Nobody else sees it before it is sent.
    const latest = useRef(() => {});
    useEffect(() => { latest.current = () => { const all = toOffer(data, asksLoan, isInterest); setState('Saving'); router.put(`/offers/${round.id}/draft`, { price: all.price, deposit: all.deposit, days: all.days, conditions: all.conditions, words: all.words, legal: all.legal, more: all.more }, { preserveScroll: true, preserveState: true, showProgress: false, only: ['draft'], onSuccess: () => setState('Saved to draft'), onError: () => setState('') }); }; });
    useEffect(() => { if (touched && pulses) tellPulse(home.id, { kind: 'offerstart' }); }, [touched, pulses, home.id]);
    useEffect(() => { if (!touched || form.processing || !mayOffer) return; const timer = setTimeout(() => latest.current(), 2000); return () => clearTimeout(timer); }, [data, touched, form.processing, mayOffer]);

    const wrongAt = (gaps: Record<string, string>) => { const place = Object.keys(gaps).map((key) => /^more\.buyers\.(\d)/.exec(key)?.[1]).find((one) => one !== undefined); if (place !== undefined) setWho(Number(place)); };
    const next = () => { const gaps = gapsOf(part, data, checks); setErrors(gaps); if (Object.keys(gaps).length > 0) { wrongAt(gaps); return; } go(at + 1); };
    const submit = () => {
        // The first step with something missing opens by itself.
        for (const [index, one] of parts.entries()) { const gaps = gapsOf(one, data, checks); if (Object.keys(gaps).length > 0) { setErrors(gaps); wrongAt(gaps); go(index); return; } }
        setTouched(false);
        form.transform((all) => toOffer(all, asksLoan, isInterest) as unknown as Data);
        form.post(`/offers/${round.id}/offer`, { preserveScroll: true, forceFormData: data.papers.length > 0, onSuccess: () => { setErrors({}); setState(''); go(0); }, onError: (wrong) => { const all = wrong as Record<string, string>; setErrors(all); wrongAt(all); const step = parts.indexOf(partOf(Object.keys(all)[0] ?? '')); if (step >= 0) go(step); } });
    };
    const send = (path: string, body: Record<string, number> = {}, then?: () => void) => router.post(`/offers/${round.id}/${path}`, body, { preserveScroll: true, onStart: () => setBusy(true), onSuccess: () => then?.(), onFinish: () => setBusy(false) });

    const isLast = at === parts.length - 1;
    const price = Number(data.price || 0);
    const isFixed = data.fixed !== null;
    const depositCents = isFixed ? Number(data.fixed || 0) * 100 : price * Number(data.deposit || 0);
    const chosen = asksLoan ? [...(data.loan.needs ? ['finance'] : []), ...data.conditions.filter((one) => one !== 'finance')] : data.conditions;
    const sent = toOffer(data, asksLoan, isInterest);
    const seen: Version = { price: price * 100, deposit: Number(data.deposit || 0), depositCents, isFixed, days: sent.days ?? 0, conditions: chosen, words: null, at: '' };
    const money = (label: string, value: string, change: (value: string) => void, rest: { required?: boolean; help?: string; error?: string } = {}) => <TextField label={label} inputMode="numeric" value={value === '' ? '' : formatNumber(Number(value))} onChange={(event) => change(digits(event.target.value))} {...rest} />;
    const stage = round.watchOnly && round.stage === 'takes' ? { label: 'Register now', tone: 'good' as const } : stages[round.stage];
    const area = (label: string, value: string, change: (value: string) => void, error?: string, most = 2000) => <TextArea label={label} rows={3} maxLength={most} help={`${formatNumber(value.length)} of ${formatNumber(most)} characters`} value={value} onChange={(event) => change(event.target.value)} error={error} />;
    const one = data.buyers[Math.min(who, data.buyers.length - 1)] ?? nobody;
    const index = Math.min(who, data.buyers.length - 1);
    const wrong = (key: keyof Buyer) => errors[`more.buyers.${index}.${key}`];
    const box = (key: 'first' | 'middle' | 'last' | 'email' | 'phone' | 'address' | 'company' | 'abn' | 'docNumber', label: string, required = true, type = 'text') => <TextField label={label} type={type} required={required} maxLength={key === 'address' ? 200 : key === 'email' ? 190 : key === 'docNumber' ? 40 : key === 'abn' ? 14 : 60} value={one[key]} onChange={(event) => buyer(index, { [key]: event.target.value })} error={wrong(key)} />;
    const law = (key: 'firm' | 'name' | 'email' | 'phone' | 'reference' | 'street', label: string, required = false, type = 'text') => <TextField label={label} type={type} required={required} maxLength={key === 'street' ? 200 : key === 'email' ? 190 : key === 'firm' ? 120 : 80} value={data.legal[key]} onChange={(event) => set('legal', { ...data.legal, [key]: event.target.value })} error={errors[`legal.${key}`]} />;
    const extras = round.terms.conditions.filter((key) => key !== 'finance' || !asksLoan);
    const agree = <div className="grid gap-4"><SmallTitle>Check and submit</SmallTitle><div className="rounded-card bg-canvas p-4"><p className="text-3xl font-bold">{formatMoney(price * 100)}</p><ul className="mt-2 grid gap-1.5">{(isInterest ? ['No deposit, dates or conditions yet'] : [...terms(seen, conditions), ...(data.flexible ? ['Flexible on settlement date'] : []), ...(data.buyers.length > 1 ? [`${data.buyers.length} buyers`] : [])]).map((line) => <li key={line} className="flex gap-2.5"><Check size={20} aria-hidden className="mt-0.5 shrink-0 text-good" />{line}</li>)}</ul></div><div><label className="flex cursor-pointer items-start gap-3"><input type="checkbox" checked={data.agree} onChange={(event) => form.setData('agree', event.target.checked)} className="mt-0.5 size-6 shrink-0 accent-action" /><span>{agreement}</span></label>{(errors.agree ?? errors.agreement) && <p role="alert" className="mt-1.5 text-sm font-medium text-bad">{errors.agree ?? errors.agreement}</p>}</div></div>;
    const priceBox = <TextField label={last ? 'Your offer ($)' : 'Initial offer ($)'} required inputMode="numeric" className="text-2xl font-bold" help="Numbers only, such as 1,589,666" value={data.price === '' ? '' : formatNumber(price)} onChange={(event) => set('price', digits(event.target.value))} error={errors.price} />;

    const views: Record<Part, ReactNode> = {
        live: <Live {...{ props, mayOffer, busy }} start={() => go(1)} leave={() => setLeaving(true)} raise={(by, then) => send('raise', { by }, then)} register={() => send('register')} />,
        buyers: <div className="grid gap-5">
            <div className="grid gap-4 sm:grid-cols-2"><SelectField label="Number of buyers" value={String(data.buyers.length)} onChange={(event) => { const count = Number(event.target.value); set('buyers', count > data.buyers.length ? [...data.buyers, ...Array.from({ length: count - data.buyers.length }, () => nobody)] : data.buyers.slice(0, count)); setWho((was) => Math.min(was, count - 1)); }} options={[1, 2, 3, 4].map((count) => ({ value: String(count), label: count === 1 ? '1 buyer' : `${count} buyers` }))} /></div>
            {data.buyers.length > 1 && <div role="tablist" aria-label="Buyers" className="flex flex-wrap gap-2 border-b border-line pb-3">{data.buyers.map((_, place) => <button key={place} type="button" role="tab" aria-selected={place === index} onClick={() => setWho(place)} className={`min-h-11 rounded-control border px-4 font-medium ${place === index ? 'border-action bg-action text-white' : 'border-line bg-canvas'}`}>Buyer {place + 1}</button>)}</div>}
            <Radios name={`for${index}`} label={`Buyer ${index + 1} details`} items={Object.entries(props.who) as [string, string][]} value={one.for} onChange={(key) => buyer(index, { for: key })} />
            {one.for === 'company' && <div className="grid gap-4 sm:grid-cols-2">{box('company', 'Company name')}{box('abn', 'ABN', false)}</div>}
            <div className="grid gap-6 xl:grid-cols-[1.4fr_1fr]"><div className="grid content-start gap-4">{box('first', 'First name')}{box('middle', 'Middle name', false)}{box('last', 'Last name')}{box('email', 'Email', true, 'email')}{box('phone', 'Mobile', true, 'tel')}<SmallTitle>Address</SmallTitle>{box('address', 'Street address')}<PlaceFields key={index} isNarrow required states={props.states} label="Suburb / Area" value={one} errors={{ suburb: wrong('suburb'), state: wrong('state'), postcode: wrong('postcode') }} onChange={(place) => buyer(index, place)} /></div>
                <div className="grid content-start gap-4"><SmallTitle>Proof of identity</SmallTitle><SelectField label="Verification document type" value={one.docType} onChange={(event) => buyer(index, { docType: event.target.value })} options={[{ value: '', label: 'Select document type' }, ...Object.entries(props.papers).map(([value, label]) => ({ value, label }))]} error={wrong('docType')} />{box('docNumber', 'Document identifier', false)}
                    <FileField label="Upload document" required={needsId && index === 0} help="JPG, PNG or PDF, up to 10 MB" file={null} onChange={(file) => file && set('papers', [...data.papers, file].slice(0, 4))} error={errors.papers ?? errors['papers.0']} />{data.papers.map((file, place) => <p key={`${file.name}${place}`} className="flex min-h-11 items-center gap-3"><FileText size={20} aria-hidden className="shrink-0 text-ink-soft" /><span className="min-w-0 flex-1 truncate">{file.name}</span><button type="button" aria-label={`Take away ${file.name}`} onClick={() => set('papers', data.papers.filter((_, other) => other !== place))} className="grid size-11 place-items-center rounded-control hover:bg-canvas"><X size={19} aria-hidden /></button></p>)}{mine?.hasId && data.papers.length === 0 && <p className="text-ink-soft">We have your document already.</p>}<p className="text-sm text-ink-soft">Only the agent and the seller can open it, and it is deleted later.{round.needsId ? '' : ' The seller does not ask for it. Your offer is stronger with it.'}</p></div></div>
        </div>,
        finance: <div className="grid gap-6 xl:grid-cols-[1.4fr_1fr]"><div className="grid content-start gap-4">
            <Radios name="needs" label="Is your offer subject to finance?" items={[['yes', 'Yes'], ['no', 'No']]} value={data.loan.needs === null ? null : data.loan.needs ? 'yes' : 'no'} onChange={(key) => loan({ needs: key === 'yes' })} error={errors['more.loan.needs']} />
            {data.loan.needs === false && <Notice tone="good">An unconditional offer is stronger. Choose this only when you are sure.</Notice>}
            {data.loan.needs && <><Radios name="spoke" label="Have you discussed your loan requirements with a lender or broker?" items={[['yes', 'Yes'], ['no', 'No, not yet']]} value={data.loan.spoke === null ? null : data.loan.spoke ? 'yes' : 'no'} onChange={(key) => loan({ spoke: key === 'yes' })} error={errors['more.loan.spoke']} />
                {money('Loan amount ($)', data.loan.sum, (value) => loan({ sum: value }), { required: true, error: errors['more.loan.sum'] })}<TextField label="Lender / Institution name" required maxLength={120} value={data.loan.lender} onChange={(event) => loan({ lender: event.target.value })} error={errors['more.loan.lender']} />
                <Radios name="confirm" label="Finance confirmation date" items={[['days', 'Days from acceptance'], ['date', 'Specified date']]} value={data.loan.date === null ? 'days' : 'date'} onChange={(key) => loan({ date: key === 'date' ? '' : null })} />
                {data.loan.date === null ? <TextField label="Number of days from acceptance" required inputMode="numeric" placeholder="Such as 14" value={data.loan.days} onChange={(event) => loan({ days: digits(event.target.value, 3) })} error={errors['more.loan.days']} /> : <TextField label="Confirmed by" type="date" required min={today()} value={data.loan.date} onChange={(event) => loan({ date: event.target.value })} error={errors['more.loan.date']} />}</>}</div>
            {data.loan.needs && <div className="grid content-start gap-4"><SmallTitle>Broker details</SmallTitle><TextField label="Broker name" maxLength={120} placeholder="Full name or institution" value={data.loan.broker} onChange={(event) => loan({ broker: event.target.value })} error={errors['more.loan.broker']} /><TextField label="Email" type="email" value={data.loan.brokerEmail} onChange={(event) => loan({ brokerEmail: event.target.value })} error={errors['more.loan.brokerEmail']} /><TextField label="Mobile" type="tel" value={data.loan.brokerPhone} onChange={(event) => loan({ brokerPhone: event.target.value })} error={errors['more.loan.brokerPhone']} /></div>}</div>,
        deposit: isInterest ? <div className="grid gap-5"><SmallTitle>About you</SmallTitle><div className="grid gap-4 sm:grid-cols-2">{box('first', 'First name')}{box('last', 'Last name')}{box('email', 'Email', true, 'email')}{box('phone', 'Mobile', true, 'tel')}</div><SmallTitle>Your first offer</SmallTitle><div className="sm:w-1/2">{priceBox}</div>{area('Comments', data.words, (value) => set('words', value), errors.words, 500)}{agree}</div> : <div className="grid gap-6">
            <div className="sm:w-1/2">{priceBox}</div>
            <div className="grid gap-4"><SmallTitle>Deposit</SmallTitle><Radios name="how" label="How do you pay the deposit?" items={[['sum', 'A fixed deposit amount'], ['percent', 'A percentage of the purchase amount']]} value={isFixed ? 'sum' : 'percent'} onChange={(key) => set('fixed', key === 'sum' ? String(Math.round(depositCents / 100) || '') : null)} />
                <div className="grid gap-4 sm:grid-cols-2">{isFixed ? money('Deposit ($)', data.fixed ?? '', (value) => set('fixed', value), { required: true, error: errors['more.deposit.sum'] }) : <TextField label="Deposit percentage (%)" required inputMode="numeric" value={data.deposit} onChange={(event) => set('deposit', digits(event.target.value, 3))} help={price > 0 ? formatMoney(depositCents) : undefined} error={errors.deposit} />}
                    {money('Deposit payable on exchange ($)', data.exchange, (value) => set('exchange', value), { help: 'Empty: all of it. If your offer is not successful, no fee is payable', error: errors['more.deposit.exchange'] })}<TextField label="Days until full deposit is due after signing" inputMode="numeric" value={data.exchangeDays} onChange={(event) => set('exchangeDays', digits(event.target.value, 3))} error={errors['more.deposit.days']} /></div></div>
            <div className="grid gap-4"><SmallTitle>Settlement</SmallTitle><div className="grid gap-4 sm:grid-cols-2"><TextField label="Possession date" type="date" min={today()} value={data.possession} onChange={(event) => set('possession', event.target.value)} help="The day you want the keys" error={errors['more.settle.possession']} /><TextField label="Settlement date" type="date" min={today()} value={data.day} onChange={(event) => set('day', event.target.value)} help={data.day ? undefined : `Empty: ${data.days} days after signing, as the seller prefers`} error={errors['more.settle.day'] ?? errors.days} /></div></div></div>,
        conditions: <div className="grid gap-5">{area('Property chattels', data.goods, (value) => set('goods', value), errors['more.texts.goods'])}
            {round.firm || round.terms.conditions.length === 0 ? <Notice>The seller accepts only unconditional offers.</Notice> : <div className="grid gap-3"><fieldset><legend className="mb-1 font-semibold">Special conditions</legend><div className="flex flex-wrap gap-x-6">{extras.map((key) => <label key={key} className="flex min-h-11 cursor-pointer items-center gap-2.5"><input type="checkbox" checked={data.conditions.includes(key)} onChange={(event) => set('conditions', event.target.checked ? [...data.conditions, key] : data.conditions.filter((other) => other !== key))} className="size-6 accent-action" />{key === 'sale' ? conditions[key] : `Subject to ${(conditions[key] ?? key).toLowerCase()}`}</label>)}</div></fieldset>{errors.conditions && <p role="alert" className="text-sm font-medium text-bad">{errors.conditions}</p>}{area('Other special conditions', data.special, (value) => set('special', value), errors['more.texts.special'])}</div>}
            {area('Comments', data.words, (value) => set('words', value), errors.words, 500)}<label className="flex min-h-11 cursor-pointer items-center gap-2.5"><input type="checkbox" checked={data.flexible} onChange={(event) => set('flexible', event.target.checked)} className="size-6 accent-action" />Flexible on settlement date</label>{!isSerious && agree}</div>,
        legal: <div className="grid gap-6"><div className="grid gap-6 xl:grid-cols-2"><div className="grid content-start gap-4"><SmallTitle>Solicitor / Conveyancer</SmallTitle>{law('name', 'Solicitor / Conveyancer name')}{law('firm', 'Company', isSerious)}{law('email', 'Email', isSerious, 'email')}{law('phone', 'Phone', isSerious, 'tel')}{law('reference', 'Reference no.')}</div><div className="grid content-start gap-4"><SmallTitle>Address</SmallTitle>{law('street', 'Street address')}<PlaceFields isNarrow states={props.states} value={data.legal} errors={{ suburb: errors['legal.suburb'], state: errors['legal.state'], postcode: errors['legal.postcode'] }} onChange={(place) => set('legal', { ...data.legal, ...place })} /><TextField label="Country" value="Australia" readOnly className="bg-canvas" onChange={() => undefined} /></div></div>{agree}</div>,
    };
    return (
        <>
            <Head title={`Offer for ${home.address}`} />
            <CampaignFrame title="My offer" back={{ href: home.link, label: 'Back to the property' }} address={home.address} under={home.price} photo={home.photo} badge={stage} heading="Offer submission" steps={parts.map((key) => (isInterest && key === 'deposit' ? { ...signs[key], label: 'Your interest', words: 'Your details and first offer' } : signs[key]))} at={at} top={top} lead={isInterest && part === 'deposit' ? 'Who you are, your first offer, and a few words if you like.' : signs[part].lead} onStep={go}
                closed={(step) => (step === 0 ? null : !mayOffer ? 'Not open' : step > furthest ? 'Complete previous step first' : null)} done={(step) => { const key = parts[step]; return step > 0 && key !== undefined && step < furthest && Object.keys(gapsOf(key, data, checks)).length === 0; }} foot={mayOffer ? 'Changes autosave to draft until you submit your offer.' : undefined}>
                {errors.offer && <div className="mb-4"><Notice tone="bad">{errors.offer}</Notice></div>}
                {views[part]}
                {part !== 'live' && <StepFoot state={state} left={<Button look="line" onClick={() => go(at - 1)}>Back</Button>}>{isLast ? <Button className="min-h-12 max-sm:w-full" busy={form.processing} busyText="Sending" disabled={!data.agree} onClick={submit}>{last ? 'Submit my new offer' : 'Submit my offer'}</Button> : <Button className="min-h-12 max-sm:w-full" onClick={next}>Save and Next</Button>}</StepFoot>}
            </CampaignFrame>
            {part === 'live' && <div className="mt-4 grid gap-4 lg:mt-5 lg:ml-[280px]"><Card title="The same rules for everyone"><RuleList rules={rules} />{round.terms.note && <p className="mt-4 rounded-control bg-canvas px-4 py-3"><strong className="font-semibold">From the seller: </strong>{round.terms.note}</p>}</Card>{others.values !== null && others.values.length > 0 && <Card title="All offers, without names"><ol className="flex flex-wrap gap-2">{others.values.map((value, place) => <li key={place} className="rounded-pill bg-canvas px-3 py-1.5 font-medium">{formatMoney(value)}</li>)}</ol></Card>}</div>}
            <Dialog title="Withdraw your offer?" open={leaving} onClose={() => setLeaving(false)}><p>{round.mayReturn ? 'The seller cannot select it any more. You can offer again until it closes.' : 'The seller cannot select it any more, and you cannot offer again for this property in this campaign.'}</p><div className="mt-5 grid grid-cols-2 gap-2.5"><Button look="line" onClick={() => setLeaving(false)}>Keep it</Button><Button look="danger" busy={busy} onClick={() => send('back', {}, () => setLeaving(false))}>Withdraw</Button></div></Dialog>
            {activity.length === 0 && registered && mine === null && round.watchOnly && <span className="sr-only">You are registered</span>}
        </>
    );
}

/** The first step: where the campaign stands, my own offer, and the newest steps of all buyers. */
function Live({ props, mayOffer, busy, start, leave, raise, register }: { props: Props; mayOffer: boolean; busy: boolean; start: () => void; leave: () => void; raise: (by: number, then: () => void) => void; register: () => void }) {
    const { round, home, now, others, mine, activity, registered, conditions, draft } = props;
    const last = mine?.versions[0];
    const [by, setBy] = useState('1000');
    const [asking, setAsking] = useState(false);
    const more = Number(by || 0);
    const says = mine === null ? null : mine.status === 'chosen' ? { tone: 'good' as const, title: round.stage === 'done' ? 'The property is yours' : 'You are the winner. The seller says yes to your offer', words: round.stage === 'done' ? 'The contract is signed. Congratulations.' : `${home.host.replace(/^./, (letter) => letter.toUpperCase())} sends you the contract. Ask a lawyer or conveyancer to read it before you sign.` }
        : mine.status === 'back' ? { tone: 'plain' as const, title: 'You withdrew your offer', words: 'Nothing more happens with it.' } : mine.status === 'out' ? { tone: 'plain' as const, title: 'This offer has ended', words: 'Thank you for your offer. Other homes wait for you.' }
        : mine.progress === 'incomplete' ? { tone: 'warn' as const, title: 'Your offer needs something', words: mine.progressWords ?? 'Ask the agent what is missing.' } : round.stage === 'agreed' ? { tone: 'warn' as const, title: 'The seller chose another offer', words: 'Yours stays here in case that one does not go ahead. You can withdraw it.' } : mine.progress === 'progressed' ? { tone: 'good' as const, title: 'Your offer goes on', words: 'The agent looks at it with the seller.' } : round.stage === 'choosing' ? { tone: 'warn' as const, title: 'The seller chooses now', words: 'You hear from us as soon as the seller says something.' } : { tone: 'info' as const, title: 'The seller has your offer', words: 'You hear from us the moment something changes.' };
    const isMine = mine !== null && last !== undefined;
    const mayRaise = isMine && mine.status === 'in' && round.takes && round.type !== 'interest';
    return (
        <div className="grid grid-cols-1 gap-5">
            <CampaignSign campaign={{ endsAt: round.endsAt, now, zone: home.zone, startsAt: round.stage === 'soon' ? round.startsAt : null, takes: round.takes, endless: round.endless, paused: round.paused, chosen: round.stage === 'agreed', isWinner: mine?.status === 'chosen', watchOnly: round.watchOnly, hasClock: round.clock || isMine, waits: round.waits, label: round.label, price: home.price, count: others.count, best: others.best, firm: others.firm }} />
            {says && <Notice tone={says.tone}><strong className="block">{says.title}</strong>{says.words}</Notice>}
            {isMine && <section aria-label="My current offer" className="rounded-card border border-line p-4"><div className="flex flex-wrap items-end justify-between gap-x-6 gap-y-3"><div><p className="text-ink-soft">My current offer, buyer code {mine.code}</p><p className="text-3xl font-bold">{formatMoney(last.price)} {mine.isBest && <Badge tone="good">Highest now</Badge>}</p>{mine.rank && mine.status === 'in' && <p className="font-medium">{mine.rank.of === 1 ? 'The only offer now' : `Your price is ${places[mine.rank.place] ?? `number ${mine.rank.place}`} of ${mine.rank.of}`}</p>}<ul className="mt-1 text-ink-soft">{terms(last, conditions).map((line) => <li key={line}>{line}</li>)}</ul></div>
                {mayRaise && <div className="flex flex-wrap items-end gap-2.5"><div className="w-40"><TextField label="Offer increment ($)" inputMode="numeric" value={by === '' ? '' : formatNumber(more)} onChange={(event) => setBy(digits(event.target.value, 8))} help="From $100" /></div><Button className="mb-6.5 min-h-12" disabled={more < 100} onClick={() => setAsking(true)}>Improve</Button></div>}</div>
                <div className="mt-3 flex flex-wrap gap-2.5 border-t border-line pt-3">{mayOffer && <Button look="line" onClick={start}>{mine.status === 'back' ? 'Offer again' : 'Change my offer'}</Button>}{(mine.status === 'in' || (mine.status === 'chosen' && round.stage === 'agreed')) && <Button look="line" onClick={leave}>Withdraw</Button>}{!round.takes && home.phone && <ButtonLink look="line" href={`tel:${home.phone.replace(/[^\d+]/g, '')}`}><Phone size={18} aria-hidden />Call the agent</ButtonLink>}</div></section>}
            {mine === null && mayOffer && <Button className="min-h-13 w-full text-lg sm:w-fit" onClick={start}>{draft ? 'Go on with my offer' : round.type === 'interest' ? 'I am interested' : 'Start my offer'}</Button>}
            {mine === null && round.watchOnly && (registered ? <Notice tone="good"><strong className="block">You are registered</strong>You hear the news of this property. The agent does not take offers here yet.</Notice> : <div className="grid gap-2.5"><p>Register, and you hear the news of this property first. The agent does not take offers here yet.</p><Button className="min-h-13 w-full sm:w-fit" busy={busy} onClick={register}>Register</Button></div>)}
            {mine === null && round.stage === 'soon' && round.startsAt && (registered ? <Notice tone="good">You are registered. Offers open {when(round.startsAt, home.zone)}, and we tell you the news.</Notice> : <Button className="min-h-13 w-full sm:w-fit" busy={busy} onClick={register}>Register and hear the news</Button>)}
            {mine === null && !round.takes && !round.watchOnly && round.stage !== 'soon' && <Notice>Offers are closed. Look for other homes, or ask {home.host}.</Notice>}
            {(activity.length > 0 || others.count !== null) && <LiveSteps steps={activity} zone={home.zone} empty={round.waits ? 'No offer activity yet. The first offers start the countdown.' : 'No offer activity yet'} />}
            {mine?.theirs && <section><h3 className="mb-1 font-semibold">Vendor’s conveyancer / solicitor</h3><LegalLines legal={mine.theirs} /></section>}
            {mine !== null && mine.versions.length > 1 && <section><h3 className="mb-1 font-semibold">What I offered</h3><ol>{mine.versions.map((one) => <li key={one.at} className="flex items-baseline justify-between gap-3 border-t border-line py-2.5"><strong className="font-semibold">{formatMoney(one.price)}</strong><span className="text-sm text-ink-soft">{when(one.at, home.zone)}</span></li>)}</ol></section>}
            <Dialog title={last ? `Offer ${formatMoney(last.price + more * 100)}?` : ''} open={asking} onClose={() => setAsking(false)}><p>That is {formatMoney(more * 100)} more. The deposit, dates and conditions stay the same.{round.mayLower ? '' : ' Your price cannot go down after this.'}</p><div className="mt-5 grid grid-cols-2 gap-2.5"><Button look="line" onClick={() => setAsking(false)}>Not now</Button><Button busy={busy} onClick={() => raise(more, () => setAsking(false))}>Confirm offer</Button></div></Dialog>
        </div>
    );
}

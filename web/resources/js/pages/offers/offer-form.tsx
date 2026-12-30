import { router, useForm, usePage } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import { formatMoney, formatNumber } from '@/lib/format';
import { tellPulse } from '@/lib/pulse';
import { Chips } from '@/pages/sharing/tabs';
import { Button } from '@/ui/button';
import { Card, Notice } from '@/ui/card';
import { SelectField, TextField, Toggle, today } from '@/ui/field';
import { FileField } from '@/ui/file-field';
import { Check, FileText, Plus, X } from '@/ui/icons';
import { TextArea } from '@/ui/text-area';
import { terms, type Buyer, type Common, type More, type Version } from './parts';

type Legal = { firm: string; name: string; email: string; phone: string };
type Loan = { needs: boolean | null; spoke: boolean | null; sum: string; lender: string; days: string; broker: string; brokerEmail: string; brokerPhone: string };
type Data = { price: string; deposit: string; days: string; conditions: string[]; words: string; papers: File[]; legal: Legal; agree: boolean; agreement: string; buyers: Buyer[]; loan: Loan; fixed: string | null; exchange: string; exchangeDays: string; day: string; possession: string; flexible: boolean; goods: string; special: string; comments: string };
export type Draft = { price?: number | null; deposit?: number | null; days?: number | null; conditions?: string[]; words?: string | null; legal?: Partial<Record<keyof Legal, string | null>> | null; more?: More | null };
type Props = Pick<Common, 'round' | 'home' | 'conditions'> & { agreement: string; me: { name: string; email: string; phone: string | null }; draft: Draft | null; who: Record<string, string>; old: { status: string; hasId: boolean; legal: Partial<Record<keyof Legal, string | null>> | null; details: More | null } | null; last?: Version; cancel: (() => void) | null; done: () => void };
type Part = 'price' | 'buyers' | 'loan' | 'terms' | 'wishes' | 'check';

const names: Record<Part, string> = { price: 'Price', buyers: 'Buyers', loan: 'Loan', terms: 'Deposit and dates', wishes: 'Your wishes', check: 'Check' };
const text = (value: string | number | null | undefined) => (value === null || value === undefined ? '' : String(value));
const digits = (value: string, most = 9) => value.replace(/\D/g, '').slice(0, most);
const whole = (value: string) => (value === '' ? null : Number(value));
const nobody: Buyer = { for: 'me', first: '', last: '', email: '', phone: '', address: '', company: '', abn: '' };
/** Which step holds the box with this error. */
const stepOf = (key: string): Part => (key === 'price' ? 'price' : key.startsWith('more.buyers') ? 'buyers' : key.startsWith('more.loan') ? 'loan' : key === 'deposit' || key === 'days' || key === 'conditions' || key.startsWith('more.deposit') || key.startsWith('more.settle') ? 'terms' : key.startsWith('legal') || key.startsWith('papers') || key.startsWith('more.texts') || key === 'words' ? 'wishes' : 'check');

function start({ round, me, draft, old, last, agreement }: Props): Data {
    const more = draft?.more ?? old?.details ?? {};
    const [first = '', ...rest] = me.name.split(' ');
    const buyers = more.buyers?.length ? more.buyers.map((one) => ({ ...nobody, ...Object.fromEntries(Object.entries(one).map(([key, value]) => [key, value ?? ''])) })) : [{ ...nobody, first, last: rest.join(' '), email: me.email, phone: me.phone ?? '' }];
    const conditions = draft?.conditions ?? last?.conditions ?? [];
    const legal = draft?.legal ?? old?.legal ?? {};
    const { loan = {}, deposit = {}, settle = {}, texts = {} } = more;
    const sum = deposit?.sum ?? (last === undefined && draft === null ? round.depositSum : null);
    return {
        price: text(draft?.price ?? (last ? last.price / 100 : '')), deposit: text(draft?.deposit ?? last?.deposit ?? round.terms.deposit), days: text(draft?.days ?? last?.days ?? round.terms.days), conditions, words: draft?.words ?? last?.words ?? '', papers: [],
        legal: { firm: legal?.firm ?? '', name: legal?.name ?? '', email: legal?.email ?? '', phone: legal?.phone ?? '' }, agree: false, agreement, buyers,
        loan: { needs: loan?.needs ?? (last ? last.conditions.includes('finance') : null), spoke: loan?.spoke ?? null, sum: text(loan?.sum), lender: text(loan?.lender), days: text(loan?.days ?? 21), broker: text(loan?.broker), brokerEmail: text(loan?.brokerEmail), brokerPhone: text(loan?.brokerPhone) },
        fixed: sum === null || sum === undefined ? null : text(sum), exchange: text(deposit?.exchange), exchangeDays: text(deposit?.days), day: text(settle?.day), possession: text(settle?.possession), flexible: settle?.flexible ?? false, goods: text(texts?.goods), special: text(texts?.special), comments: text(texts?.comments),
    };
}

/** The form as the server reads it. An empty box is null. */
function toSend(all: Data, asksLoan: boolean, isSerious: boolean) {
    const { loan } = all;
    const needs = asksLoan ? loan.needs : null;
    return {
        price: whole(all.price), deposit: whole(all.deposit), days: whole(all.days), conditions: all.conditions.filter((one) => one !== 'finance' || !asksLoan), words: all.words || null, legal: isSerious || all.legal.name ? all.legal : null, agree: all.agree, agreement: all.agreement, papers: all.papers,
        more: {
            buyers: all.buyers.map((one) => Object.fromEntries(Object.entries(one).map(([key, value]) => [key, value || null]))),
            loan: needs === null ? null : needs ? { needs, spoke: loan.spoke, sum: whole(loan.sum), lender: loan.lender || null, days: whole(loan.days), broker: loan.broker || null, brokerEmail: loan.brokerEmail || null, brokerPhone: loan.brokerPhone || null } : { needs },
            deposit: { sum: all.fixed === null ? null : whole(all.fixed), exchange: whole(all.exchange), days: whole(all.exchangeDays) }, settle: { day: all.day || null, possession: all.possession || null, flexible: all.flexible }, texts: { goods: all.goods || null, special: all.special || null, comments: all.comments || null },
        },
    };
}

/** Short steps, one thing each. It is kept while a buyer types, so they can go on later or on another device. */
export function OfferForm(props: Props) {
    const { round, home, conditions, agreement, me, who, old, last, cancel, done } = props;
    const isInterest = round.type === 'interest';
    const isSerious = round.type === 'serious';
    const asksLoan = !isInterest && round.terms.conditions.includes('finance');
    const steps: Part[] = isInterest ? ['price', 'wishes', 'check'] : ['price', 'buyers', ...(asksLoan ? ['loan' as const] : []), 'terms', 'wishes', 'check'];
    const [at, setAt] = useState(0);
    const [kept, setKept] = useState(props.draft !== null);
    const [touched, setTouched] = useState(false);
    const pulses = (usePage().props as unknown as { pulse?: boolean }).pulse === true;
    const form = useForm<Data>(() => start(props));
    const { data } = form;
    const errors = form.errors as Record<string, string>;
    const set = <Key extends keyof Data>(key: Key, value: Data[Key]) => { form.setData((all) => ({ ...all, [key]: value })); setTouched(true); };
    const loan = (more: Partial<Loan>) => set('loan', { ...data.loan, ...more });
    const buyer = (index: number, more: Partial<Buyer>) => set('buyers', data.buyers.map((one, place) => (place === index ? { ...one, ...more } : one)));
    const price = Number(data.price || 0);
    const low = last !== undefined && !round.mayLower && old?.status === 'in' && price * 100 < last.price;
    const days = [...new Set([30, 45, 60, 90, 120, round.terms.days, Number(data.days)])].filter((one) => one > 0).sort((a, b) => a - b);
    const isFixed = data.fixed !== null;
    const depositCents = isFixed ? Number(data.fixed || 0) * 100 : price * Number(data.deposit || 0);
    const needsId = round.needsId && !old?.hasId;
    const top = useRef<HTMLHeadingElement>(null);
    const part = steps[Math.min(at, steps.length - 1)] ?? 'price';
    const go = (to: number) => { setAt(to); requestAnimationFrame(() => { top.current?.focus({ preventScroll: true }); top.current?.scrollIntoView({ block: 'center' }); }); };

    // Kept two seconds after the last change. Nobody else sees it before it is sent.
    const latest = useRef(() => {});
    useEffect(() => { latest.current = () => { const all = toSend(data, asksLoan, isSerious); router.put(`/offers/${round.id}/draft`, { price: all.price, deposit: all.deposit, days: all.days, conditions: all.conditions, words: all.words, legal: all.legal, more: all.more }, { preserveScroll: true, preserveState: true, showProgress: false, only: ['draft'], onSuccess: () => setKept(true) }); }; });
    // Once, when the buyer types the first word.
    useEffect(() => { if (touched && pulses) tellPulse(home.id, { kind: 'offerstart' }); }, [touched, pulses, home.id]);
    useEffect(() => { if (!touched || form.processing) return; const timer = setTimeout(() => latest.current(), 2000); return () => clearTimeout(timer); }, [data, touched, form.processing]);

    const send = () => { setTouched(false); form.transform((all) => toSend(all, asksLoan, isSerious) as unknown as Data); form.post(`/offers/${round.id}/offer`, { preserveScroll: true, forceFormData: data.papers.length > 0, onSuccess: done, onError: (wrong) => { const first = Object.keys(wrong)[0] ?? ''; go(Math.max(0, steps.indexOf(stepOf(first)))); } }); };
    const stop = part === 'price' ? price < 1000 || low : part === 'buyers' ? data.buyers.some((one) => !one.first.trim() || !one.last.trim() || !one.email.trim() || !one.phone.trim() || (one.for === 'company' && !one.company.trim())) : part === 'loan' ? data.loan.needs === null || (data.loan.needs && (!data.loan.sum || !data.loan.days)) : part === 'terms' ? (isFixed ? data.fixed === '' || depositCents > price * 100 : data.deposit === '' || Number(data.deposit) > 100) : part === 'wishes' ? (needsId && data.papers.length === 0) || (isSerious && data.legal.name.trim() === '') : !data.agree;
    const ask: Record<Part, string> = { price: 'Type your price to go on.', buyers: 'Fill in the names, email and phone.', loan: data.loan.needs === null ? 'Say yes or no to go on.' : 'Fill in how much you borrow, and in how many days.', terms: 'Check the deposit.', wishes: needsId && data.papers.length === 0 ? 'Add a photo of your ID.' : 'Write the name of your conveyancer.', check: 'Tick the box to send it.' };
    const chosen = asksLoan ? [...(data.loan.needs ? ['finance'] : []), ...data.conditions.filter((one) => one !== 'finance')] : data.conditions;
    const seen: Version = { price: price * 100, deposit: Number(data.deposit || 0), depositCents, isFixed, days: Number(data.days), conditions: chosen, words: null, at: '' };
    const money = (label: string, value: string, change: (value: string) => void, rest: { required?: boolean; help?: string; error?: string } = {}) => <TextField label={label} inputMode="numeric" value={value === '' ? '' : formatNumber(Number(value))} onChange={(event) => change(digits(event.target.value))} {...rest} />;
    const others = round.terms.conditions.filter((one) => one !== 'finance' || !asksLoan);
    return (
        <Card title={last ? 'Make it better' : isInterest ? 'I am interested' : 'Make an offer'}>
            <ol className="mb-5 flex gap-1.5" aria-label="Steps">{steps.map((key, index) => <li key={key} className="flex-1"><button type="button" disabled={index >= at} aria-current={index === at ? 'step' : undefined} aria-label={`Step ${index + 1}: ${names[key]}`} onClick={() => go(index)} className="grid min-h-11 w-full content-center"><span className={`block h-1.5 rounded-pill ${index <= at ? 'bg-action' : 'bg-line'}`} /><span className={`mt-1.5 hidden text-sm leading-tight sm:block ${index === at ? 'font-semibold' : 'text-ink-soft'}`}>{names[key]}</span></button></li>)}</ol>
            <div className="mb-4 flex items-baseline justify-between gap-3"><h3 ref={top} tabIndex={-1} className="text-xl font-bold outline-none">{names[part]}</h3><span role="status" className="text-sm text-ink-soft">{kept ? 'Kept for you' : `Step ${at + 1} of ${steps.length}`}</span></div>
            <form className="grid grid-cols-1 gap-4" onSubmit={(event) => { event.preventDefault(); if (stop) return; if (at < steps.length - 1) go(at + 1); else send(); }}>
                {errors.offer && <Notice tone="bad">{errors.offer}</Notice>}
                {part === 'price' && <>
                    <TextField label="Your price ($)" required inputMode="numeric" className="text-2xl font-bold" value={data.price === '' ? '' : formatNumber(price)} onChange={(event) => set('price', digits(event.target.value))} error={errors.price ?? (low ? `Your price cannot go down. It was ${formatMoney(last.price)}.` : undefined)} />
                    {last && <div className="grid grid-cols-3 gap-2.5">{[5000, 10000, 25000].map((more) => <Button key={more} look="line" className="px-2" onClick={() => set('price', String(price + more))}>+{formatMoney(more * 100)}</Button>)}</div>}
                    {round.firm && <Notice>The seller takes only offers with no conditions. Ask your bank and look at the building first.</Notice>}
                </>}
                {part === 'buyers' && <>
                    {data.buyers.map((one, index) => { const wrong = (key: keyof Buyer) => errors[`more.buyers.${index}.${key}`]; const box = (key: 'first' | 'last' | 'email' | 'phone' | 'address' | 'company' | 'abn', label: string, required = true, type = 'text') => <TextField label={label} type={type} required={required} maxLength={key === 'address' ? 200 : key === 'email' ? 190 : 120} value={one[key]} onChange={(event) => buyer(index, { [key]: event.target.value })} error={wrong(key)} />; return <fieldset key={index} className="grid gap-4 rounded-card border border-line p-4"><legend className="px-1 font-semibold">Buyer {index + 1}</legend>
                        <Chips asks label="Who buys?" items={Object.entries(who).map(([key, label]) => ({ key, label }))} value={one.for} onChange={(key) => buyer(index, { for: key })} />
                        {one.for === 'company' && <div className="grid gap-4 sm:grid-cols-2">{box('company', 'Company name')}{box('abn', 'ABN', false)}</div>}
                        <div className="grid gap-4 sm:grid-cols-2">{box('first', 'First name')}{box('last', 'Last name')}{box('email', 'Email', true, 'email')}{box('phone', 'Phone', true, 'tel')}</div>{box('address', 'Address', false)}
                        {index > 0 && <Button look="line" onClick={() => set('buyers', data.buyers.filter((_, place) => place !== index))}><X size={18} aria-hidden />Take buyer {index + 1} away</Button>}</fieldset>; })}
                    {data.buyers.length < 4 && <Button look="line" onClick={() => set('buyers', [...data.buyers, nobody])}><Plus size={18} aria-hidden />Add another buyer</Button>}
                </>}
                {part === 'loan' && <>
                    <Chips asks label="Do you need a loan to buy?" items={[{ key: 'yes', label: 'Yes, my offer waits for the bank' }, { key: 'no', label: 'No' }]} value={data.loan.needs === null ? '' : data.loan.needs ? 'yes' : 'no'} onChange={(key) => loan({ needs: key === 'yes' })} />
                    {errors['more.loan.needs'] && <p role="alert" className="text-sm font-medium text-bad">{errors['more.loan.needs']}</p>}
                    {data.loan.needs === false && <Notice tone="good">An offer that waits for no bank is stronger. Choose this only when you are sure.</Notice>}
                    {data.loan.needs && <>
                        <Chips asks label="Have you talked with a bank?" items={[{ key: 'yes', label: 'Yes' }, { key: 'no', label: 'Not yet' }]} value={data.loan.spoke === null ? '' : data.loan.spoke ? 'yes' : 'no'} onChange={(key) => loan({ spoke: key === 'yes' })} />
                        <div className="grid gap-4 sm:grid-cols-2">{money('How much do you borrow? ($)', data.loan.sum, (value) => loan({ sum: value }), { required: true, error: errors['more.loan.sum'] })}<TextField label="The bank says yes within (days)" required inputMode="numeric" value={data.loan.days} onChange={(event) => loan({ days: digits(event.target.value, 3) })} error={errors['more.loan.days']} /><TextField label="Bank or lender" maxLength={120} value={data.loan.lender} onChange={(event) => loan({ lender: event.target.value })} error={errors['more.loan.lender']} /><TextField label="Your broker" maxLength={120} value={data.loan.broker} onChange={(event) => loan({ broker: event.target.value })} error={errors['more.loan.broker']} />
                            {data.loan.broker && <><TextField label="Email of the broker" type="email" value={data.loan.brokerEmail} onChange={(event) => loan({ brokerEmail: event.target.value })} error={errors['more.loan.brokerEmail']} /><TextField label="Phone of the broker" type="tel" value={data.loan.brokerPhone} onChange={(event) => loan({ brokerPhone: event.target.value })} error={errors['more.loan.brokerPhone']} /></>}</div>
                    </>}
                </>}
                {part === 'terms' && <>
                    <Chips asks label="Deposit" items={[{ key: 'percent', label: 'A percentage' }, { key: 'sum', label: 'A sum in dollars' }]} value={isFixed ? 'sum' : 'percent'} onChange={(key) => set('fixed', key === 'sum' ? String(Math.round(depositCents / 100) || '') : null)} />
                    <div className="grid gap-4 sm:grid-cols-2">{isFixed ? money('Deposit ($)', data.fixed ?? '', (value) => set('fixed', value), { required: true, error: errors['more.deposit.sum'] ?? (depositCents > price * 100 ? 'The deposit is more than the price.' : undefined) }) : <TextField label="Deposit (% of the price)" required inputMode="numeric" value={data.deposit} onChange={(event) => set('deposit', digits(event.target.value, 3))} help={formatMoney(depositCents)} error={errors.deposit} />}
                        {money('Paid when contracts are exchanged ($)', data.exchange, (value) => set('exchange', value), { help: 'Empty: all of it', error: errors['more.deposit.exchange'] })}{data.exchange !== '' && <TextField label="The rest within (days)" inputMode="numeric" value={data.exchangeDays} onChange={(event) => set('exchangeDays', digits(event.target.value, 3))} error={errors['more.deposit.days']} />}</div>
                    <div className="grid gap-4 sm:grid-cols-2"><SelectField label="Settle in" options={days.map((one) => ({ value: String(one), label: `${one} days` }))} value={data.days} onChange={(event) => set('days', event.target.value)} error={errors.days} /><TextField label="Settlement day you like" type="date" min={today()} value={data.day} onChange={(event) => set('day', event.target.value)} error={errors['more.settle.day']} /><TextField label="You want the keys on" type="date" min={today()} value={data.possession} onChange={(event) => set('possession', event.target.value)} error={errors['more.settle.possession']} /></div>
                    <div className="flex items-center justify-between gap-4 rounded-card border border-line p-4"><span><strong className="block">My dates can move</strong><span className="text-ink-soft">Sellers like that.</span></span><Toggle on={data.flexible} label="My dates can move" onChange={(on) => set('flexible', on)} /></div>
                    {others.length > 0 && <fieldset className="grid gap-2"><legend className="mb-2 font-medium">I buy only if</legend>{others.map((key) => <label key={key} className={`flex min-h-12 cursor-pointer items-center gap-3 rounded-control border px-4 ${data.conditions.includes(key) ? 'border-action bg-action-soft' : 'border-line-strong'}`}><input type="checkbox" checked={data.conditions.includes(key)} onChange={(event) => set('conditions', event.target.checked ? [...data.conditions, key] : data.conditions.filter((one) => one !== key))} className="size-6 accent-action" />{conditions[key]}</label>)}{errors.conditions && <p role="alert" className="text-sm font-medium text-bad">{errors.conditions}</p>}<p className="text-sm text-ink-soft">Fewer conditions make an offer stronger. Leave them out only when you are sure.</p></fieldset>}
                    {round.terms.conditions.length === 0 && <p className="text-ink-soft">The seller takes only offers with no conditions.</p>}
                </>}
                {part === 'wishes' && <>
                    {!isInterest && <><TextArea label="Things that stay in the home" rows={2} maxLength={2000} placeholder="Such as the dishwasher and the curtains" value={data.goods} onChange={(event) => set('goods', event.target.value)} error={errors['more.texts.goods']} /><TextArea label="Special conditions" rows={2} maxLength={2000} value={data.special} onChange={(event) => set('special', event.target.value)} error={errors['more.texts.special']} /></>}
                    <TextArea label="A few words to the seller" rows={2} maxLength={500} value={data.words} onChange={(event) => set('words', event.target.value)} error={errors.words} />
                    {!isInterest && <fieldset><legend className="mb-2 font-medium">Your conveyancer or lawyer{isSerious ? '' : ', if you have one'}</legend><div className="grid gap-3 sm:grid-cols-2">{([['name', 'Name', 'text'], ['firm', 'Company', 'text'], ['email', 'Email', 'email'], ['phone', 'Phone', 'tel']] as const).map(([key, label, type]) => <TextField key={key} label={label} type={type} required={isSerious && key === 'name'} value={data.legal[key]} onChange={(event) => set('legal', { ...data.legal, [key]: event.target.value })} error={errors[`legal.${key}`]} />)}</div></fieldset>}
                    {needsId && <><FileField label="Photo of your ID" help="Driver licence or passport. Only the agent and the seller can open it." file={null} onChange={(file) => file && set('papers', [...data.papers, file].slice(0, 2))} error={errors.papers ?? errors['papers.0']} />{data.papers.map((file, index) => <p key={`${file.name}${index}`} className="flex min-h-11 items-center gap-3"><FileText size={20} aria-hidden className="shrink-0 text-ink-soft" /><span className="min-w-0 flex-1 truncate">{file.name}</span><button type="button" aria-label={`Take away ${file.name}`} onClick={() => set('papers', data.papers.filter((_, place) => place !== index))} className="grid size-11 place-items-center rounded-control hover:bg-canvas"><X size={19} aria-hidden /></button></p>)}</>}
                </>}
                {part === 'check' && <>
                    <div className="rounded-card bg-canvas p-4"><p className="text-3xl font-bold">{formatMoney(price * 100)}</p><ul className="mt-2 grid gap-1.5">{(isInterest ? ['No deposit, days or conditions yet'] : [...terms(seen, conditions), ...(data.flexible ? ['The dates can move'] : []), ...(data.buyers.length > 1 ? [`${data.buyers.length} buyers`] : [])]).map((line) => <li key={line} className="flex gap-2.5"><Check size={20} aria-hidden className="mt-0.5 shrink-0 text-good" />{line}</li>)}</ul></div>
                    <p className="text-ink-soft">From {isInterest ? me.name : data.buyers.map((one) => (one.for === 'company' && one.company ? `${one.company} (${one.first} ${one.last})` : `${one.first} ${one.last}`)).join(' and ')}, to {home.host}.</p>
                    <div><label className="flex cursor-pointer items-start gap-3"><input type="checkbox" checked={data.agree} onChange={(event) => form.setData('agree', event.target.checked)} className="mt-0.5 size-6 shrink-0 accent-action" /><span>{agreement}</span></label>{(errors.agree ?? errors.agreement) && <p role="alert" className="mt-1.5 text-sm font-medium text-bad">{errors.agree ?? errors.agreement}</p>}</div>
                </>}
                {stop && <p className="text-sm text-ink-soft">{ask[part]}</p>}
                <div className={`grid gap-2.5 ${at > 0 ? 'grid-cols-2' : ''}`}>{at > 0 && <Button look="line" className="min-h-12" onClick={() => go(at - 1)}>Back</Button>}<Button type="submit" className="min-h-12" busy={form.processing} busyText="Sending" disabled={stop}>{part === 'check' ? 'Send my offer' : 'Next'}</Button></div>
                {cancel && <button type="button" onClick={cancel} className="min-h-11 font-medium text-action-dark underline">Keep it as it is</button>}
            </form>
        </Card>
    );
}

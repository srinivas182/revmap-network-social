import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft, Building2, Check, HeartHandshake, Scale, User, type LucideIcon } from '@/ui/icons';
import { useEffect, useRef, useState } from 'react';
import { sendForm } from '@/lib/post-json';
import { Button, ButtonLink } from '@/ui/button';
import { Card, Notice, PageTitle } from '@/ui/card';
import { formatMoney } from '@/lib/format';
import { TextField } from '@/ui/field';
import { SignBox } from '@/ui/sign-box';
import { FindAddress } from '@/ui/find-address';
import { PlaceFields } from '@/ui/place-fields';

type Now = { kind: string; tax: string; abn: string; name: string; street: string; suburb: string; state: string; postcode: string; bankEnd: string; status: string; reason: string | null };
type Props = { kinds: { key: string; label: string }[]; states: string[]; percent: number; over: number; days: number; now: Now | null; me: string; moving: number };
type Seen = { words: string; name: string | null; gst: boolean | null };

const steps = ['Who', 'Tax', 'Address', 'Bank', 'Sign'];
const icons: Record<string, LucideIcon> = { person: User, company: Building2, trust: Scale, charity: HeartHandshake };
const where: Record<string, number> = { kind: 0, tax: 1, abn: 1, name: 2, street: 2, suburb: 2, state: 2, postcode: 2, holder: 3, bsb: 3, number: 3, signed: 4, agree: 4 };

export default function Details({ kinds, states, percent, over, days, now, me, moving }: Props) {
    const form = useForm({ kind: now?.kind ?? '', tax: now?.tax ?? '', abn: now?.abn ?? '', name: now?.name ?? me, street: now?.street ?? '', suburb: now?.suburb ?? '', state: now?.state ?? '', postcode: now?.postcode ?? '', holder: '', bsb: '', number: '', signed: '', drawn: '', agree: false });
    const [step, setStep] = useState(0);
    const [seen, setSeen] = useState<Seen | null>(null);
    const [busy, setBusy] = useState(false);
    const [newBank, setNewBank] = useState(now === null);
    const top = useRef<HTMLDivElement>(null);
    const { data, errors } = form;
    const isPerson = data.kind === 'person';
    const go = (to: number) => { setStep(to); top.current?.scrollIntoView({ block: 'start' }); };
    const need = (...names: (keyof typeof data)[]) => { const empty = names.filter((name) => String(data[name]).trim() === ''); form.clearErrors(); empty.forEach((name) => form.setError(name, 'Please fill this in.')); return empty.length === 0; };

    // The register answers as soon as all eleven numbers are there.
    const typed = data.abn.replace(/\D/g, '');
    const wantsAbn = !isPerson || data.tax === 'abn';
    const [known, setKnown] = useState<{ abn: string; seen: Seen | null; wrong: string | null } | null>(null);
    useEffect(() => {
        if (step !== 1 || !wantsAbn || typed.length !== 11) return;
        let gone = false;
        const timer = setTimeout(() => void sendForm<Seen>('/payout/details/check', { kind: data.kind, tax: isPerson ? 'abn' : null, abn: typed }).then((sent) => { if (!gone) setKnown({ abn: typed, seen: sent.ok ? sent.answer : null, wrong: sent.ok ? null : (sent.errors.abn ?? null) }); }), 350);
        return () => { gone = true; clearTimeout(timer); };
    }, [step, wantsAbn, typed, data.kind, isPerson]);
    const answer = known?.abn === typed ? known : null;

    const checkBank = async () => {
        if (!newBank) { go(4); return; }
        if (!need('holder', 'bsb', 'number')) return;
        setBusy(true);
        const sent = await sendForm('/payout/details/bank', { holder: data.holder, bsb: data.bsb, number: data.number });
        setBusy(false);
        if (sent.ok) go(4); else Object.entries(sent.errors).forEach(([key, words]) => form.setError((key === 'form' ? 'number' : key) as 'number', words));
    };

    const check = async () => {
        if (isPerson && data.tax === '') { form.setError('tax', 'Choose one.'); return; }
        setBusy(true); form.clearErrors();
        try {
            const token = decodeURIComponent(document.cookie.match(/XSRF-TOKEN=([^;]+)/)?.[1] ?? '');
            const answer = await fetch('/payout/details/check', { method: 'POST', headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-XSRF-TOKEN': token }, body: JSON.stringify({ kind: data.kind, tax: isPerson ? data.tax : null, abn: data.abn }) });
            const words = (await answer.json()) as Seen & { message?: string; errors?: Record<string, string[]> };
            if (answer.ok) { setSeen(words); if (!isPerson && words.name && (now === null || now.kind !== data.kind)) form.setData('name', words.name); go(2); } else form.setError('abn', words.errors?.abn?.[0] ?? words.message ?? 'Please try again.');
        } catch { form.setError('abn', 'No internet now. Please try again.'); } finally { setBusy(false); }
    };
    const save = () => form.post('/payout/details', { onError: (all) => { const first = Math.min(...Object.keys(all).map((key) => where[key] ?? 4)); go(first); } });
    const next = () => (step === 0 ? data.kind === '' ? form.setError('kind', 'Choose one.') : (form.clearErrors(), go(1)) : step === 1 ? void check() : step === 2 ? need('name', 'street', 'suburb', 'state', 'postcode') && go(3) : step === 3 ? void checkBank() : save());
    const field = (name: 'name' | 'street' | 'suburb' | 'postcode' | 'holder' | 'bsb' | 'number' | 'abn' | 'signed') => ({ value: data[name], onChange: (event: { target: { value: string } }) => form.setData(name, event.target.value), error: errors[name] });

    if (moving > 0) return (
        <div className="mx-auto max-w-2xl">
            <Head title="Tax and bank details" />
            <Link href="/payout" className="mb-2 inline-flex min-h-11 items-center gap-2 font-medium text-action-dark hover:underline"><ArrowLeft size={18} aria-hidden />Move money to my bank</Link>
            <PageTitle title="Tax and bank details">You cannot change them just now.</PageTitle>
            <Card title={`${formatMoney(moving)} is on its way`}><p>This money goes to your account ending in <strong>{now?.bankEnd}</strong>. You can change your details when it has arrived.</p><p className="mt-2">Is the account wrong? Cancel the payment first. The money is back in your wallet at once, and then you change your details.</p><ButtonLink href="/payout" className="mt-4 w-full">See my payments</ButtonLink></Card>
        </div>
    );

    return (
        <div ref={top} className="mx-auto max-w-2xl scroll-mt-20">
            <Head title="Tax and bank details" />
            <Link href="/payout" className="mb-2 inline-flex min-h-11 items-center gap-2 font-medium text-action-dark hover:underline"><ArrowLeft size={18} aria-hidden />Move money to my bank</Link>
            <PageTitle title="Tax and bank details">Only you and a few people at SRE can see this.</PageTitle>
            {now?.status === 'refused' && now.reason && <div className="mb-4"><Notice tone="warn">{now.reason}</Notice></div>}
            <ol aria-label="Steps" className="mb-4 grid grid-cols-5 gap-2">{steps.map((label, at) => <li key={label} aria-current={at === step ? 'step' : undefined}><span className={`block h-1.5 rounded-pill ${at <= step ? 'bg-action' : 'bg-line-strong'}`} /><span className={`mt-1.5 block text-sm ${at === step ? 'font-semibold' : 'text-ink-soft'}`}>{label}</span></li>)}</ol>
            <Card>
                <form className="grid gap-4" onSubmit={(event) => { event.preventDefault(); next(); }}>
                    {step === 0 && <><h2 className="text-xl font-semibold">Who earns the money?</h2><div role="radiogroup" aria-label="Who earns the money?" className="grid gap-2.5 sm:grid-cols-2">{kinds.map((one) => <Pick key={one.key} icon={icons[one.key]} on={data.kind === one.key} title={one.label} onPick={() => { form.setData((was) => ({ ...was, kind: one.key, name: one.key === 'person' ? me : was.name === me ? '' : was.name })); form.clearErrors(); }} />)}</div>{errors.kind && <Wrong>{errors.kind}</Wrong>}</>}
                    {step === 1 && <>
                        <h2 className="text-xl font-semibold">{isPerson ? 'Do you do this as a business?' : 'What is the ABN?'}</h2>
                        {isPerson && <div role="radiogroup" aria-label="Do you do this as a business?" className="grid gap-2.5"><Pick on={data.tax === 'hobby'} title="No, it is a hobby or private" text="Nothing is held back. You sign this once." onPick={() => form.setData('tax', 'hobby')} /><Pick on={data.tax === 'abn'} title="Yes, and I have an ABN" text="Nothing is held back." onPick={() => form.setData('tax', 'abn')} /><Pick on={data.tax === 'none'} title="Yes, but I have no ABN" text={`Above $${over} in a tax year we must send ${percent}% to the tax office. An ABN is free at abr.gov.au.`} onPick={() => form.setData('tax', 'none')} /></div>}
                        {errors.tax && <Wrong>{errors.tax}</Wrong>}
                        {(!isPerson || data.tax === 'abn') ? <><TextField required label="ABN" help="11 numbers. We look it up in the government register." inputMode="numeric" autoComplete="off" maxLength={14} {...field('abn')} error={errors.abn ?? answer?.wrong ?? undefined} />
                            {answer?.seen && <Notice tone={answer.seen.name ? 'good' : 'info'}>{answer.seen.name ? <><strong className="block">{answer.seen.name}</strong>Active in the government register. {answer.seen.gst ? 'Registered for GST.' : 'Not registered for GST.'}</> : 'This can be a real ABN. The register does not answer now, so a person at SRE looks it up for you.'}</Notice>}</> : errors.abn && <Wrong>{errors.abn}</Wrong>}
                        <p className="text-sm text-ink-soft">Not sure? The tax office explains hobby or business at business.gov.au, and an accountant can tell you. We cannot give tax advice.</p>
                    </>}
                    {step === 2 && <>
                        <h2 className="text-xl font-semibold">Name and address for the papers</h2>
                        {seen?.name && <Notice tone="good">{`The register knows this ABN: ${seen.name}${seen.gst ? ', registered for GST' : ''}.`}</Notice>}
                        <TextField required label={isPerson ? 'Your full legal name' : 'Legal name'} autoComplete={isPerson ? 'name' : 'organization'} {...field('name')} />
                        <FindAddress onPick={(place) => form.setData((was) => ({ ...was, ...place }))} />
                        <TextField required label="Street and number" autoComplete="street-address" {...field('street')} />
                        <PlaceFields required states={states} value={data} errors={errors} onChange={(place) => form.setData((was) => ({ ...was, ...place }))} />
                    </>}
                    {step === 3 && <>
                        <h2 className="text-xl font-semibold">Where should the money go?</h2>
                        {!newBank && now ? <><p className="text-lg">Your account ending in <strong>{now.bankEnd}</strong></p><Button look="line" className="w-full" onClick={() => setNewBank(true)}>Use another account</Button></> : <>
                            <TextField required label="Name on the account" help="It must be your own account, or that of the organisation." autoComplete="off" {...field('holder')} />
                            <div className="grid gap-4 sm:grid-cols-2"><TextField required label="BSB" placeholder="000-000" inputMode="numeric" maxLength={7} autoComplete="off" {...field('bsb')} /><TextField required label="Account number" inputMode="numeric" maxLength={12} autoComplete="off" {...field('number')} /></div>
                            <Notice>{`We pay a new account after ${days} days, and tell you by email. So a thief who changes it gets nothing.`}</Notice>
                        </>}
                    </>}
                    {step === 4 && <>
                        <h2 className="text-xl font-semibold">Read and sign</h2>
                        <blockquote className="rounded-control bg-canvas p-4">{seen?.words}</blockquote>
                        <TextField required label="Type your full name to sign" autoComplete="off" {...field('signed')} />
                        <SignBox value={data.drawn} onChange={(drawn) => form.setData('drawn', drawn)} error={(errors as Record<string, string>).drawn} />
                        <label className="flex min-h-11 cursor-pointer items-start gap-3 py-1.5"><input type="checkbox" checked={data.agree} onChange={(event) => form.setData('agree', event.target.checked)} className="mt-0.5 size-6 shrink-0 accent-action" /><span>I read this, and it is true.</span></label>
                        {errors.agree && <Wrong>{errors.agree}</Wrong>}
                    </>}
                    <div className={`mt-1 grid gap-2.5 ${step > 0 ? 'grid-cols-2' : ''}`}>{step > 0 && <Button look="line" onClick={() => go(step - 1)}>Back</Button>}<Button type="submit" busy={busy || form.processing}>{step === 4 ? 'Sign and save' : 'Next'}</Button></div>
                </form>
            </Card>
        </div>
    );
}

const Wrong = ({ children }: { children: string }) => <p role="alert" className="text-sm font-medium text-bad">{children}</p>;

function Pick({ on, title, text, icon: Icon, onPick }: { on: boolean; title: string; text?: string; icon?: LucideIcon; onPick: () => void }) {
    return <button type="button" role="radio" aria-checked={on} onClick={onPick} className={`flex min-h-16 w-full items-center gap-3.5 rounded-control border p-4 text-left ${on ? 'border-action bg-action-soft outline-2 -outline-offset-2 outline-action' : 'border-line-strong hover:bg-canvas'}`}>{Icon && <Icon size={24} aria-hidden className={`shrink-0 ${on ? 'text-action-dark' : 'text-ink-soft'}`} />}<span className="flex-1"><strong className="block font-semibold">{title}</strong>{text && <span className="block text-ink-soft">{text}</span>}</span>{on && <Check size={20} aria-hidden className="shrink-0 text-action-dark" />}</button>;
}

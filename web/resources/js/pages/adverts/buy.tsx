import { Head, Link, router, useForm } from '@inertiajs/react';
import { ArrowLeft, Check, Lock } from 'lucide-react';
import { useEffect, useMemo, useState } from 'react';
import { formatDay, formatMoney } from '@/lib/format';
import { postJson } from '@/lib/post-json';
import { AiTools, type AiOffer } from '@/ui/ai-tools';
import { Button } from '@/ui/button';
import { Card, Notice, PageTitle } from '@/ui/card';
import { SelectField, TextField } from '@/ui/field';
import { FileField } from '@/ui/file-field';

type Spot = { value: number; label: string; needsPicture: boolean; days: number; price: number | null; from: string; sharing: number; soon: boolean };
type Again = { id: number; business: string; category: string; title: string; words: string | null; website: string | null; phone: string | null; licence: string | null; picture: string | null };
type Props = { postcode: string; spot: number | null; ai: AiOffer; categories: string[]; licensed: string[]; spots: Spot[]; open: boolean; approved: boolean; again: Again | null };
type Form = { postcode: string; spot: string; starts_on: string; months: string; business: string; category: string; title: string; words: string; website: string; phone: string; licence: string; picture: File | null; again: string };
const lengths = [['1', '1 month'], ['3', '3 months'], ['6', '6 months'], ['12', '1 year']] as const;
const add = (date: string, days: number) => new Date(Date.parse(`${date}T00:00:00Z`) + days * 86_400_000).toISOString().slice(0, 10);

export default function Buy({ postcode, spot, ai, categories, licensed, spots, open, approved, again }: Props) {
    const first = spots.find((one) => one.value === spot) ?? spots.find((one) => one.soon && one.price !== null);
    const [typed, setTyped] = useState(postcode);
    const form = useForm<Form>({ postcode, spot: first ? String(first.value) : '', starts_on: first?.from ?? '', months: '1', business: again?.business ?? '', category: again?.category ?? '', title: again?.title ?? '', words: again?.words ?? '', website: again?.website ?? '', phone: again?.phone ?? '', licence: again?.licence ?? '', picture: null, again: again ? String(again.id) : '' });
    const errors = form.errors as Partial<Record<keyof Form | 'order', string>>;
    const picked = spots.find((one) => String(one.value) === form.data.spot);
    const total = picked?.price ? picked.price * Number(form.data.months) : 0;
    const last = picked && form.data.starts_on ? add(form.data.starts_on, picked.days * Number(form.data.months) - 1) : null;
    const text = (key: 'business' | 'title' | 'words' | 'website' | 'phone' | 'licence' | 'starts_on') => ({ value: form.data[key], error: errors[key], onChange: (event: { target: { value: string } }) => form.setData(key, event.target.value) });
    const look = (value: string) => { setTyped(value); if (/^\d{4}$/.test(value) && value !== postcode) router.get('/my-adverts/new', { postcode: value, ...(again && { again: again.id }) }, { preserveState: true, preserveScroll: true, only: ['spots', 'postcode', 'spot'], onSuccess: () => form.setData((now) => ({ ...now, postcode: value, spot: '', starts_on: '' })) }); };
    const choose = (one: Spot) => form.setData((now) => ({ ...now, postcode, spot: String(one.value), starts_on: one.from }));
    return (
        <>
            <Head title="New advert" />
            <Link href="/my-adverts" className="mb-2 inline-flex min-h-11 items-center gap-2 font-medium text-action-dark hover:underline"><ArrowLeft size={18} aria-hidden />My adverts</Link>
            <PageTitle title={again ? 'Keep your advert' : 'New advert'}>Up to three businesses share a spot and show in turn.</PageTitle>
            {!approved && <div className="mb-4"><Notice tone="warn">You can buy once your ABN is checked. See My checks.</Notice></div>}
            {approved && !open && <div className="mb-4"><Notice>Buying opens soon. You can look at the spots now.</Notice></div>}
            {errors.order && <div className="mb-4"><Notice tone="bad">{errors.order}</Notice></div>}
            <form onSubmit={(event) => { event.preventDefault(); form.post('/my-adverts', { forceFormData: true, preserveScroll: true }); }} className="grid gap-4 lg:grid-cols-[1.6fr_1fr] lg:items-start lg:gap-5">
                <div className="grid min-w-0 gap-4 lg:gap-5">
                    <Card title="1. Where">
                        <div className="max-w-60"><TextField label="Postcode" required inputMode="numeric" maxLength={4} autoComplete="off" value={typed} onChange={(event) => look(event.target.value.replace(/\D/g, ''))} error={errors.postcode} /></div>
                        {postcode !== '' && spots.length === 0 && <p className="mt-3 text-ink-soft">No spots are on sale yet.</p>}
                        {spots.length > 0 && <fieldset className="mt-4 min-w-0"><legend className="mb-2 font-medium">Spot in {postcode}</legend><div className="grid gap-3 sm:grid-cols-2">{spots.map((one) => <SpotCard key={one.value} one={one} postcode={postcode} on={form.data.spot === String(one.value)} choose={() => choose(one)} />)}</div>{errors.spot && <p role="alert" className="mt-2 font-medium text-bad">{errors.spot}</p>}</fieldset>}
                    </Card>
                    <Card title="2. When">
                        <fieldset><legend className="mb-2 font-medium">For how long</legend><div className="flex flex-wrap gap-2">{lengths.map(([value, label]) => <label key={value} className="flex min-h-11 cursor-pointer items-center rounded-pill border border-line-strong px-5 font-medium has-checked:border-action has-checked:bg-action has-checked:text-white has-focus-visible:outline-3 has-focus-visible:outline-offset-2 has-focus-visible:outline-action"><input type="radio" name="months" className="sr-only" checked={form.data.months === value} onChange={() => form.setData('months', value)} />{label}</label>)}</div></fieldset>
                        <div className="mt-4 max-w-60"><TextField label="First day" type="date" required min={picked?.from} {...text('starts_on')} help={picked ? `From ${formatDay(picked.from)}` : undefined} /></div>
                    </Card>
                    <Card title="3. Your advert"><Words form={form} ai={ai} categories={categories} licensed={licensed} text={text} errors={errors} />
                        <div className="mt-4"><FileField label={again?.picture && !form.data.picture ? 'Change the picture' : 'Picture'} help={picked && !picked.needsPicture ? 'Shows when someone opens it. Up to 10 MB' : 'JPG, PNG or WebP, up to 10 MB'} accept="image/jpeg,image/png,image/webp" file={form.data.picture} onChange={(file) => form.setData('picture', file)} error={errors.picture} /></div>
                    </Card>
                </div>
                <div className="grid gap-4 lg:sticky lg:top-4"><Card title="How it looks"><Look form={form.data} strip={picked ? !picked.needsPicture : true} old={again?.picture ?? null} /></Card>
                    <Card title="What you pay">
                        {picked && last ? <dl className="grid grid-cols-[1fr_auto] gap-x-4 gap-y-2"><dt className="text-ink-soft">{picked.label}, {postcode}</dt><dd className="text-right">{formatMoney(picked.price ?? 0)} for {picked.days} days</dd><dt className="text-ink-soft">Shows</dt><dd className="text-right">{formatDay(form.data.starts_on)} to {formatDay(last)}</dd><dt className="border-t border-line pt-3 text-xl font-bold">Now</dt><dd className="border-t border-line pt-3 text-right text-xl font-bold">{formatMoney(total)}</dd></dl> : <p className="text-ink-soft">Choose a postcode and a spot.</p>}
                        {picked && <p className="mt-1 text-sm text-ink-soft">GST is included. Paid once. It does not renew by itself.</p>}
                        <Button type="submit" className="mt-4 min-h-13 w-full" busy={form.processing} busyText="Opening the payment page" disabled={!open || !approved || !picked || total === 0}><Lock size={18} aria-hidden />Pay {total > 0 ? formatMoney(total) : ''} and send</Button>
                        <p className="mt-2.5 text-sm text-ink-soft">A person at SRE checks it first. If we cannot approve it, you get all your money back.</p>
                    </Card>
                </div>
            </form>
        </>
    );
}

function SpotCard({ one, postcode, on, choose }: { one: Spot; postcode: string; on: boolean; choose: () => void }) {
    const bar = 'rounded-sm bg-line-strong/50';
    return (
        <div className={`min-w-0 rounded-card border-2 p-3.5 ${on ? 'border-action' : 'border-line'}`}>
            <label className={`flex gap-3 ${one.price === null ? '' : 'cursor-pointer'} has-focus-visible:outline-2 has-focus-visible:outline-offset-4 has-focus-visible:outline-action`}>
                <input type="radio" name="spot" aria-label={one.label} className="sr-only" disabled={one.price === null} checked={on} onChange={choose} />
                <span aria-hidden className="grid h-20 w-16 shrink-0 grid-cols-[1.6fr_1fr] gap-1 rounded-control border border-line bg-canvas p-1.5">
                    <span className="flex flex-col gap-1"><span className={`h-5 ${bar}`} /><span className={`h-2 rounded-sm ${one.value === 1 ? 'bg-action' : 'bg-line'}`} /><span className={`h-3 ${bar}`} /><span className={`h-2 rounded-sm ${one.value === 2 ? 'bg-action' : 'bg-line'}`} /><span className={`flex-1 ${bar}`} /></span>
                    <span className="flex flex-col gap-1"><span className={`h-5 ${bar}`} /><span className={`flex-1 rounded-sm ${one.value === 3 ? 'bg-action' : 'bg-line'}`} /><span className={`flex-1 rounded-sm ${one.value === 4 ? 'bg-action' : 'bg-line'}`} /></span>
                </span>
                <span className="min-w-0 flex-1"><span className="flex items-start justify-between gap-2"><strong>{one.label}</strong>{on && <Check size={20} aria-hidden className="shrink-0 text-action" />}</span><span className="block text-lg font-bold">{one.price === null ? 'No price yet' : formatMoney(one.price)}{one.price !== null && <span className="text-sm font-normal text-ink-soft"> for {one.days} days</span>}</span><span className={`block text-sm ${one.soon ? 'font-semibold text-good' : 'font-semibold text-warn'}`}>{one.soon ? (one.sharing === 0 ? 'All yours for now' : `You share it with ${one.sharing}`) : `Full until ${formatDay(add(one.from, -1))}`}</span></span>
            </label>
            {!one.soon && <Button look="line" className="mt-3 w-full px-2" onClick={() => router.post('/my-adverts/waits', { postcode, spot: one.value }, { preserveScroll: true, preserveState: true })}>Tell me when a place is free</Button>}
        </div>
    );
}

type Errors = Partial<Record<keyof Form | 'order', string>>;
type Text = (key: 'business' | 'title' | 'words' | 'website' | 'phone' | 'licence') => { value: string; error?: string; onChange: (event: { target: { value: string } }) => void };

function Words({ form, ai, categories, licensed, text, errors }: { form: ReturnType<typeof useForm<Form>>; ai: AiOffer; categories: string[]; licensed: string[]; text: Text; errors: Errors }) {
    const [busy, setBusy] = useState(false);
    const [left, setLeft] = useState(ai.left);
    const [about, setAbout] = useState('');
    const [said, setSaid] = useState<string | null>(null);
    const [before, setBefore] = useState<{ title: string; words: string } | null>(null);
    const ready = form.data.business.trim() !== '' && form.data.category !== '';
    const run = async (how: string | null) => {
        if (!ready) return setSaid('Fill in your business name and kind first.');
        setBusy(true);
        const mine = { title: form.data.title, words: form.data.words };
        const answer = await postJson<{ title: string | null; words: string | null; left: number | null; problem: string | null }>('/my-adverts/words', { business: form.data.business, category: form.data.category, about, title: mine.title, words: mine.words, how });
        if (answer?.left != null) setLeft(answer.left);
        if (answer?.title) { form.setData((now) => ({ ...now, title: answer.title ?? now.title, words: answer.words ?? now.words })); if (mine.title) setBefore(mine); }
        setSaid(answer === null ? 'That did not work. Please try again.' : (answer.problem ?? 'Written by AI. Read it and change anything that is not right.'));
        setBusy(false);
    };
    return (
        <div className="space-y-4">
            <div className="grid gap-4 sm:grid-cols-2"><TextField label="Business name" required maxLength={80} {...text('business')} /><SelectField label="Kind of business" required options={[{ value: '', label: 'Choose one' }, ...categories.map((one) => ({ value: one, label: one }))]} value={form.data.category} onChange={(event) => form.setData('category', event.target.value)} error={errors.category} /></div>
            {licensed.includes(form.data.category) && <TextField label="Licence number" required maxLength={40} help="Your trade must show it" {...text('licence')} />}
            {ai.on && <><TextField label="What should people know?" help="For the AI. Such as: family business, same-day visits, free quotes" maxLength={500} value={about} onChange={(event) => setAbout(event.target.value)} /><AiTools offer={ai} task="advert" hasText={form.data.title.trim() !== ''} busy={busy} left={left} draft={() => void run(null)} improve={(way) => void run(way)} undo={before && (() => { form.setData((now) => ({ ...now, ...before })); setBefore(null); setSaid(null); })} />{said && <Notice>{said}</Notice>}</>}
            <TextField label="Headline" required maxLength={80} placeholder="Such as: Know the house before you buy" {...text('title')} />
            <TextField label="One more line" maxLength={160} {...text('words')} />
            <div className="grid gap-4 sm:grid-cols-2"><TextField label="Website" type="url" placeholder="https://" {...text('website')} /><TextField label="Phone" type="tel" {...text('phone')} /></div>
        </div>
    );
}

/** The same shapes as on a property page. */
function Look({ form, strip, old }: { form: Form; strip: boolean; old: string | null }) {
    const chosen = useMemo(() => (form.picture ? URL.createObjectURL(form.picture) : null), [form.picture]);
    useEffect(() => () => { if (chosen) URL.revokeObjectURL(chosen); }, [chosen]);
    const picture = chosen ?? old;
    const [business, title] = [form.business || 'Your business', form.title || 'Your headline'];
    if (strip) return <div className="flex min-h-16 items-center justify-between gap-4 rounded-card bg-[#0b3567] px-4 py-2.5 text-white"><span className="min-w-0 wrap-anywhere"><span className="block text-sm">Advertisement</span><strong className="block font-semibold">{business}: {title}</strong></span><span className="shrink-0 rounded-pill bg-commercial px-4 py-2 font-semibold text-ink">See more</span></div>;
    return <div><p className="mb-1.5 text-center text-sm text-ink-soft">Advertisement</p><div className="overflow-hidden rounded-card border border-line">{picture ? <img src={picture} alt="" className="w-full" /> : <span className="grid aspect-[3/2] place-items-center bg-canvas text-ink-soft">Your picture</span>}<span className="block p-4 wrap-anywhere"><strong className="block text-lg">{title}</strong><span className="block text-ink-soft">{business}</span><span className="mt-2 block font-semibold text-action-dark">See more</span></span></div></div>;
}

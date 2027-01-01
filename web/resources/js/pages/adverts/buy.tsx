import { Head, Link, router, useForm } from '@inertiajs/react';
import { ArrowLeft, Check, Lock, X } from '@/ui/icons';
import { useEffect, useMemo, useState } from 'react';
import { formatDay, formatMoney } from '@/lib/format';
import { postJson, sendForm } from '@/lib/post-json';
import { AiTools, type AiOffer } from '@/ui/ai-tools';
import { Button } from '@/ui/button';
import { Card, Notice, PageTitle } from '@/ui/card';
import { SelectField, TextField, Toggle } from '@/ui/field';
import { FileField } from '@/ui/file-field';

type Spot = { value: number; label: string; needsPicture: boolean; days: number; price: number | null; from: string; sharing: number; soon: boolean };
type Again = { id: number; business: string; category: string; title: string; words: string | null; website: string | null; phone: string | null; licence: string | null; picture: string | null };
type For = 'homes' | 'stays' | 'both';
type Props = { for: For; mayStays: boolean; isKnown: boolean; postcode: string; spot: number | null; ai: AiOffer; categories: string[]; licensed: string[]; spots: Spot[]; open: boolean; approved: boolean; again: Again | null; bundle: { from: number; percent: number; most: number }; mayRenew: boolean; ideas: { postcode: string; suburb: string; homes: number; spot: number; label: string; price: number; sharing: number }[] };
type Near = { postcode: string; names: string; price: number | null; free: boolean; homes: number };
type Form = { postcode: string; spot: string; starts_on: string; months: string; business: string; category: string; title: string; words: string; website: string; phone: string; licence: string; picture: File | null; again: string; more: string[]; offer: string; offer_until: string; renews: boolean; both: boolean };
const lengths = [['1', '1 month'], ['3', '3 months'], ['6', '6 months'], ['12', '1 year']] as const;
const kinds: [For, string, string][] = [['homes', 'Properties', 'People who buy, rent or move'], ['stays', 'Stays', 'People on a holiday'], ['both', 'Both', 'The same place on both']];
/** The card says already that it is about stays. */
const bare = (label: string) => { const words = label.replace(/^Stays, /, ''); return words.charAt(0).toUpperCase() + words.slice(1); };
const add = (date: string, days: number) => new Date(Date.parse(`${date}T00:00:00Z`) + days * 86_400_000).toISOString().slice(0, 10);

export default function Buy({ for: on, mayStays, isKnown, postcode, spot, ai, categories, licensed, spots, open, approved, again, bundle, mayRenew, ideas }: Props) {
    const first = spots.find((one) => one.value === spot) ?? spots.find((one) => one.soon && one.price !== null);
    const [typed, setTyped] = useState(postcode);
    const form = useForm<Form>({ postcode, spot: first ? String(first.value) : '', starts_on: first?.from ?? '', months: '1', business: again?.business ?? '', category: again?.category ?? '', title: again?.title ?? '', words: again?.words ?? '', website: again?.website ?? '', phone: again?.phone ?? '', licence: again?.licence ?? '', picture: null, again: again ? String(again.id) : '', more: [], offer: '', offer_until: '', renews: false, both: false });
    const [extra, setExtra] = useState<Near[]>([]);
    const errors = form.errors as Partial<Record<keyof Form | 'order', string>>;
    const picked = spots.find((one) => String(one.value) === form.data.spot);
    const off = extra.length + 1 >= bundle.from ? bundle.percent : 0;
    const cost = (price: number | null) => Math.floor(((price ?? 0) * Number(form.data.months) * (100 - off) + 50) / 100);
    const full = ((picked?.price ?? 0) + extra.reduce((all, one) => all + (one.price ?? 0), 0)) * Number(form.data.months);
    const total = picked?.price ? cost(picked.price) + extra.reduce((all, one) => all + cost(one.price), 0) : 0;
    const last = picked && form.data.starts_on ? add(form.data.starts_on, picked.days * Number(form.data.months) - 1) : null;
    const text = (key: 'business' | 'title' | 'words' | 'website' | 'phone' | 'licence' | 'starts_on' | 'offer' | 'offer_until') => ({ value: form.data[key], error: errors[key], onChange: (event: { target: { value: string } }) => form.setData(key, event.target.value) });
    const look = (value: string) => { setTyped(value); if (/^\d{4}$/.test(value) && value !== postcode) router.get('/my-adverts/new', { postcode: value, for: on, ...(again && { again: again.id }) }, { preserveState: true, preserveScroll: true, only: ['spots', 'postcode', 'spot', 'isKnown'], onSuccess: () => form.setData((now) => ({ ...now, postcode: value, spot: '', starts_on: '' })) }); if (value !== postcode) setExtra([]); };
    const turn = (to: For) => router.get('/my-adverts/new', { ...(postcode && { postcode }), ...(again && { again: again.id }), for: to }, { preserveState: true, preserveScroll: true, only: ['for', 'spots', 'postcode', 'spot', 'isKnown', 'ideas'], onSuccess: () => { setExtra([]); form.setData((now) => ({ ...now, spot: '', starts_on: '' })); } });
    const choose = (one: Spot) => form.setData((now) => ({ ...now, postcode, spot: String(one.value), starts_on: one.from }));
    return (
        <>
            <Head title="New advert" />
            <Link href="/my-adverts" className="mb-2 inline-flex min-h-11 items-center gap-2 font-medium text-action-dark hover:underline"><ArrowLeft size={18} aria-hidden />My adverts</Link>
            <PageTitle title={again ? 'Keep your advert' : 'New advert'}>Up to three businesses share a spot and show in turn.</PageTitle>
            {!approved && <div className="mb-4"><Notice tone="warn">You can buy once your ABN is checked. See My checks.</Notice></div>}
            {approved && !open && <div className="mb-4"><Notice>Buying opens soon. You can look at the spots now.</Notice></div>}
            {errors.order && <div className="mb-4"><Notice tone="bad">{errors.order}</Notice></div>}
            <form onSubmit={(event) => { event.preventDefault(); form.transform((now) => ({ ...now, more: extra.map((one) => one.postcode), renews: now.renews ? '1' : '0', both: on === 'both' ? '1' : '0', offer: now.offer || null, offer_until: now.offer ? now.offer_until : null }) as unknown as typeof now); form.post('/my-adverts', { forceFormData: true, preserveScroll: true }); }} className="grid gap-4 lg:grid-cols-[1.6fr_1fr] lg:items-start lg:gap-5">
                <div className="grid min-w-0 gap-4 lg:gap-5">
                    <Card title="1. Where">
                        {mayStays && <div role="group" aria-label="On which pages" className="mb-4 grid grid-cols-3 gap-2">{kinds.map(([key, label, words]) => <button key={key} type="button" aria-pressed={on === key} onClick={() => on !== key && turn(key)} className="min-h-14 rounded-control border border-line-strong px-2 py-1.5 text-left hover:bg-canvas aria-pressed:border-action aria-pressed:bg-action aria-pressed:text-white sm:px-4"><strong className="block">{label}</strong><span className="block text-sm max-sm:hidden">{words}</span></button>)}</div>}
                        <div className="max-w-60"><TextField label="Postcode" required inputMode="numeric" maxLength={4} autoComplete="off" value={typed} onChange={(event) => look(event.target.value.replace(/\D/g, ''))} error={errors.postcode ?? (isKnown || typed !== postcode ? undefined : `There are no homes in ${postcode}. Please check the four numbers.`)} /></div>
                        {postcode === '' && ideas.length > 0 && <div className="mt-4"><p className="mb-2 font-medium">Many homes, and a place for you</p><ul className="grid gap-2 sm:grid-cols-2">{ideas.map((one) => <li key={one.postcode}><Link href={`/my-adverts/new?postcode=${one.postcode}&spot=${one.spot}&for=${on}${again ? `&again=${again.id}` : ''}`} className="flex min-h-16 items-center justify-between gap-3 rounded-control border border-line-strong px-3.5 py-2 hover:bg-canvas"><span className="min-w-0"><strong className="block">{one.postcode} {one.suburb}</strong><span className="block text-sm text-ink-soft">{one.homes} {on === 'stays' ? (one.homes === 1 ? 'stay' : 'stays') : one.homes === 1 ? 'home' : 'homes'} on the site{one.sharing === 0 ? ', all yours' : ''}</span></span><span className="text-sm font-semibold">From {formatMoney(one.price)}</span></Link></li>)}</ul></div>}
                        {postcode !== '' && isKnown && spots.length === 0 && <p className="mt-3 text-ink-soft">No spots are on sale here yet.</p>}
                        {spots.length > 0 && <fieldset className="mt-4 min-w-0"><legend className="mb-2 font-medium">Spot in {postcode}</legend><div className="grid gap-3 sm:grid-cols-2">{spots.map((one) => <SpotCard key={one.value} kind={on} one={one} postcode={postcode} on={form.data.spot === String(one.value)} choose={() => choose(one)} />)}</div>{errors.spot && <p role="alert" className="mt-2 font-medium text-bad">{errors.spot}</p>}</fieldset>}
                    </Card>
                    <Card title="2. When">
                        <fieldset><legend className="mb-2 font-medium">For how long</legend><div className="flex flex-wrap gap-2">{lengths.map(([value, label]) => <label key={value} className="flex min-h-11 cursor-pointer items-center rounded-pill border border-line-strong px-5 font-medium has-checked:border-action has-checked:bg-action has-checked:text-white has-focus-visible:outline-3 has-focus-visible:outline-offset-2 has-focus-visible:outline-action"><input type="radio" name="months" className="sr-only" checked={form.data.months === value} onChange={() => form.setData('months', value)} />{label}</label>)}</div></fieldset>
                        <div className="mt-4 max-w-60"><TextField label="First day" type="date" required min={picked?.from} {...text('starts_on')} help={picked ? `From ${formatDay(picked.from)}` : undefined} /></div>
                    </Card>
                    {picked && form.data.starts_on && <Card title="3. More postcodes" note="if you like"><More key={`${on}-${postcode}-${form.data.spot}-${form.data.starts_on}-${form.data.months}`} ask={{ postcode, spot: form.data.spot, starts_on: form.data.starts_on, months: Number(form.data.months), both: on === 'both' }} chosen={extra} onChange={setExtra} bundle={bundle} />{(errors as Record<string, string>).more && <p role="alert" className="mt-2 font-medium text-bad">{(errors as Record<string, string>).more}</p>}</Card>}
                    <Card title={picked && form.data.starts_on ? '4. Your advert' : '3. Your advert'}><Words form={form} ai={ai} categories={categories} licensed={licensed} text={text} errors={errors} />
                        <div className="mt-4 grid gap-4 sm:grid-cols-[1.6fr_1fr]"><TextField label="An offer" maxLength={80} help="If you have one. Such as: 10% off your first visit" {...text('offer')} />{form.data.offer.trim() !== '' && <TextField future label="Good until" type="date" required help="Then it goes away by itself" {...text('offer_until')} />}</div>
                        <div className="mt-4"><FileField label={again?.picture && !form.data.picture ? 'Change the picture' : 'Picture'} help={picked && !picked.needsPicture ? 'Shows when someone opens it. Up to 10 MB' : 'JPG, PNG or WebP, up to 10 MB'} accept="image/jpeg,image/png,image/webp" file={form.data.picture} onChange={(file) => form.setData('picture', file)} error={errors.picture} /></div>
                    </Card>
                </div>
                <div className="grid gap-4 lg:sticky lg:top-4"><Card title="How it looks"><Look form={form.data} strip={picked ? !picked.needsPicture : true} old={again?.picture ?? null} /></Card>
                    <Card title="What you pay">
                        {picked && last ? <dl className="grid grid-cols-[1fr_auto] gap-x-4 gap-y-2"><dt className="text-ink-soft">{bare(picked.label)}, {postcode}{mayStays && <span className="block">On {on === 'both' ? 'properties and stays' : on === 'stays' ? 'stays' : 'properties'}</span>}</dt><dd className="text-right">{Number(form.data.months) > 1 && `${form.data.months} times `}{formatMoney(picked.price ?? 0)} for {picked.days} days</dd>{extra.length > 0 && <><dt className="text-ink-soft">{extra.length} more {extra.length === 1 ? 'postcode' : 'postcodes'}</dt><dd className="text-right">{formatMoney(extra.reduce((all, one) => all + (one.price ?? 0), 0))}</dd></>}{off > 0 && <><dt className="font-medium text-good">{off}% off for {extra.length + 1} postcodes</dt><dd className="text-right font-medium text-good">{formatMoney(total - full)}</dd></>}<dt className="text-ink-soft">Shows</dt><dd className="text-right">{formatDay(form.data.starts_on)} to {formatDay(last)}</dd><dt className="border-t border-line pt-3 text-xl font-bold">Now</dt><dd className="border-t border-line pt-3 text-right text-xl font-bold">{formatMoney(total)}</dd></dl> : <p className="text-ink-soft">Choose a postcode and a spot.</p>}
                        {picked && mayRenew && <div className="mt-3 flex items-center justify-between gap-3 rounded-control bg-canvas px-4 py-2"><span><span className="block font-medium">Go on by itself</span><span className="text-sm text-ink-soft">{form.data.renews ? 'We email you the price 7 days before the end, and take it 3 days before. Turn it off when you like.' : 'It ends on the last day.'}</span></span><Toggle on={form.data.renews} label="Go on by itself" onChange={(on) => form.setData('renews', on)} /></div>}
                        {picked && <p className="mt-2 text-sm text-ink-soft">GST is included.{form.data.renews ? ' Your card is kept safely by Stripe.' : ' Paid once.'}</p>}
                        <Button type="submit" className="mt-4 min-h-13 w-full" busy={form.processing} busyText="Opening the payment page" disabled={!open || !approved || !picked || total === 0}><Lock size={18} aria-hidden />Pay {total > 0 ? formatMoney(total) : ''} and send</Button>
                        <p className="mt-2.5 text-sm text-ink-soft">A person at SRE checks it first. If we cannot approve it, you get all your money back.</p>
                    </Card>
                </div>
            </form>
        </>
    );
}

/** Places close by, with the price and room for the same days. */
function More({ ask, chosen, onChange, bundle }: { ask: { postcode: string; spot: string; starts_on: string; months: number; both: boolean }; chosen: Near[]; onChange: (chosen: Near[]) => void; bundle: Props['bundle'] }) {
    const [near, setNear] = useState<Near[] | null>(null);
    const [code, setCode] = useState('');
    const [problem, setProblem] = useState<string | null>(null);
    const load = async (one?: string) => (await postJson<{ places: Near[] }>('/my-adverts/near', { ...ask, ...(one && { code: one }) }))?.places ?? [];
    // The key of this part changes with the question, so it asks once.
    useEffect(() => {
        let on = true;
        void load().then((places) => { if (on) setNear(places); });
        onChange([]);
        return () => { on = false; };
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);
    const has = (one: Near) => chosen.some((some) => some.postcode === one.postcode);
    const turn = (one: Near) => onChange(has(one) ? chosen.filter((some) => some.postcode !== one.postcode) : [...chosen, one]);
    const add = async () => {
        const one = (await load(code))[0];
        setProblem(!one || code === ask.postcode ? 'We do not know this postcode, or you have it already.' : one.free && one.price !== null ? null : 'No place for these days.');
        if (one?.free && one.price !== null && !has(one) && chosen.length + 1 < bundle.most) { onChange([...chosen, one]); setCode(''); }
    };
    const others = chosen.filter((one) => !(near ?? []).some((some) => some.postcode === one.postcode));
    return (
        <div>
            <p className="text-ink-soft">The same advert and the same days.{bundle.percent > 0 && ` From ${bundle.from} postcodes, everything costs ${bundle.percent}% less.`}</p>
            {near === null ? <p className="mt-3">Looking for places near you</p> : <ul className="mt-3 grid gap-2 sm:grid-cols-2">{near.map((one) => { const off = !one.free || one.price === null; return <li key={one.postcode}><label className={`flex min-h-14 items-center gap-3 rounded-control border px-3.5 py-2 has-focus-visible:outline-3 has-focus-visible:outline-offset-2 has-focus-visible:outline-action ${off ? 'border-line text-ink-soft' : 'cursor-pointer border-line-strong has-checked:border-action has-checked:bg-action-soft'}`}><input type="checkbox" className="size-5 shrink-0 accent-[var(--color-action)]" disabled={off || (!has(one) && chosen.length + 1 >= bundle.most)} checked={has(one)} onChange={() => turn(one)} /><span className="min-w-0 flex-1"><strong className="block">{one.postcode}</strong><span className="block truncate text-sm">{one.names}{one.homes > 0 && `, ${one.homes} ${one.homes === 1 ? 'home' : 'homes'}`}</span></span><span className="text-right text-sm font-semibold">{off ? 'Full' : formatMoney(one.price ?? 0)}</span></label></li>; })}</ul>}
            {others.length > 0 && <ul className="mt-3 flex flex-wrap gap-2">{others.map((one) => <li key={one.postcode} className="flex items-center rounded-pill bg-action-soft pl-4 font-medium text-action-dark">{one.postcode} {one.names.split(',')[0]}<button type="button" aria-label={`Take away ${one.postcode}`} onClick={() => turn(one)} className="grid size-11 place-items-center"><X size={17} aria-hidden /></button></li>)}</ul>}
            <div className="mt-3 flex max-w-sm items-end gap-2.5"><div className="flex-1"><TextField label="Another postcode" inputMode="numeric" maxLength={4} value={code} onChange={(event) => setCode(event.target.value.replace(/\D/g, ''))} /></div><Button look="line" className="min-h-12 w-24" disabled={code.length !== 4} onClick={() => void add()}>Add</Button></div>
            {problem && <p role="alert" className="mt-1.5 font-medium text-bad">{problem}</p>}
        </div>
    );
}

function SpotCard({ one, kind, postcode, on, choose }: { one: Spot; kind: For; postcode: string; on: boolean; choose: () => void }) {
    const at = one.value % 10;
    const isStay = kind === 'stays';
    const label = kind === 'both' && at === 5 ? 'Photo list, and between stays' : bare(one.label);
    const bar = 'rounded-sm bg-line-strong/50';
    return (
        <div className={`min-w-0 rounded-card border-2 p-3.5 ${on ? 'border-action' : 'border-line'}`}>
            <label className={`flex gap-3 ${one.price === null ? '' : 'cursor-pointer'} has-focus-visible:outline-2 has-focus-visible:outline-offset-4 has-focus-visible:outline-action`}>
                <input type="radio" name="spot" aria-label={label} className="sr-only" disabled={one.price === null} checked={on} onChange={choose} />
                <span aria-hidden className="grid h-20 w-16 shrink-0 grid-cols-[1.6fr_1fr] gap-1 rounded-control border border-line bg-canvas p-1.5">
                    {isStay ? <span className="col-span-2"><StayDrawing at={at} /></span> : at > 4
                        ? <><span className="order-2 grid grid-cols-2 content-start gap-0.5">{Array.from({ length: 8 }, (_, cell) => <span key={cell} className={`h-3 ${cell === 7 && at === 5 ? 'rounded-sm bg-action' : bar}`} />)}</span><span className={`rounded-sm ${at === 6 ? 'bg-action' : 'bg-strip/70'}`} /></>
                        : <><span className="flex flex-col gap-1"><span className={`h-5 ${bar}`} /><span className={`h-3 ${bar}`} /><span className={`h-2 rounded-sm ${at === 2 ? 'bg-action' : 'bg-line'}`} /><span className={`flex-1 ${bar}`} /><span className={`h-2 rounded-sm ${at === 1 ? 'bg-action' : 'bg-line'}`} /></span>
                            <span className="flex flex-col gap-1"><span className={`h-5 ${bar}`} /><span className={`flex-1 rounded-sm ${at === 3 ? 'bg-action' : 'bg-line'}`} /><span className={`flex-1 rounded-sm ${at === 4 ? 'bg-action' : 'bg-line'}`} /></span></>}
                </span>
                <span className="min-w-0 flex-1"><span className="flex items-start justify-between gap-2"><strong>{label}</strong>{on && <Check size={20} aria-hidden className="shrink-0 text-action" />}</span><span className="block text-lg font-bold">{one.price === null ? 'No price yet' : formatMoney(one.price)}{one.price !== null && <span className="text-sm font-normal text-ink-soft"> for {one.days} days</span>}</span><span className={`block text-sm ${one.soon ? 'font-semibold text-good' : 'font-semibold text-warn'}`}>{one.soon ? (one.sharing === 0 ? 'All yours for now' : `You share it with ${one.sharing}`) : `Full until ${formatDay(add(one.from, -1))}`}</span></span>
            </label>
            {!one.soon && <Button look="line" className="mt-3 w-full px-2" onClick={() => router.post('/my-adverts/waits', { postcode, spot: one.value }, { preserveScroll: true, preserveState: true })}>Tell me when a place is free</Button>}
        </div>
    );
}

/** The page of a stay, and for the fifth place the search. */
function StayDrawing({ at }: { at: number }) {
    const look = (here: number) => (at === here ? 'bg-action' : 'bg-line');
    const bar = 'rounded-sm bg-line-strong/50';
    if (at === 5) return <span className="flex h-full flex-col gap-1">{[0, 1, 2, 3, 4].map((one) => <span key={one} className={`flex-1 rounded-sm ${one === 3 ? 'bg-action' : bar}`} />)}</span>;
    return <span className="flex h-full flex-col gap-1"><span className={`h-4 ${bar}`} /><span className="grid h-3 grid-cols-4 gap-0.5">{[0, 1, 2].map((one) => <span key={one} className={bar} />)}<span className={`rounded-sm ${look(6)}`} /></span><span className={`h-1.5 rounded-sm ${look(2)}`} /><span className="grid flex-1 grid-cols-2 gap-1"><span className={bar} /><span className="flex flex-col gap-1"><span className={`flex-1 rounded-sm ${look(3)}`} /><span className={`flex-1 rounded-sm ${look(4)}`} /></span></span><span className={`h-1.5 rounded-sm ${look(1)}`} /></span>;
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
    const [site, setSite] = useState(form.data.website);
    const [siteWrong, setSiteWrong] = useState<string | null>(null);
    const fromSite = async () => {
        setBusy(true);
        const mine = { title: form.data.title, words: form.data.words };
        const got = await sendForm<{ business: string; phone: string | null; category: string | null; title: string; words: string; byAi: boolean; left: number | null; problem: string | null }>('/my-adverts/site', { website: site, ai: ai.on });
        setBusy(false);
        setSiteWrong(got.ok ? null : (got.errors.website ?? got.errors.form ?? 'That did not work. Please try again.'));
        if (!got.ok) return;
        const found = got.answer;
        if (found.left !== null) setLeft(found.left);
        if (mine.title) setBefore(mine);
        form.setData((now) => ({ ...now, business: now.business || found.business, phone: now.phone || (found.phone ?? ''), category: now.category || (found.category ?? ''), title: found.title, words: found.words, website: site }));
        setSaid(`${found.byAi ? 'Written by AI from your website.' : 'Taken from your website.'} Read it and change anything that is not right.`);
    };
    return (
        <div className="space-y-4">
            <div className="rounded-card border border-line bg-canvas p-3.5"><div className="flex flex-col gap-2.5 sm:flex-row sm:items-end"><div className="min-w-0 flex-1"><TextField label="Start from my website" type="url" placeholder="https://" value={site} onChange={(event) => { setSite(event.target.value); setSiteWrong(null); }} error={siteWrong ?? undefined} /></div><Button className="min-h-12 sm:w-32" busy={busy} busyText="Reading" disabled={!site.startsWith('https://')} onClick={() => void fromSite()}>Fill it in</Button></div><p className="mt-1.5 text-sm text-ink-soft">We read the first page and fill in the rest.{ai.on && ` Uses ${ai.costs['advert-site'] ?? 1} credit.`}</p>{!ai.on && said && <div className="mt-2.5"><Notice>{said}</Notice></div>}</div>
            <div className="grid gap-4 sm:grid-cols-2"><TextField label="Business name" required maxLength={80} {...text('business')} /><SelectField label="Kind of business" required options={[{ value: '', label: 'Choose one' }, ...categories.map((one) => ({ value: one, label: one }))]} value={form.data.category} onChange={(event) => form.setData('category', event.target.value)} error={errors.category} /></div>
            {licensed.includes(form.data.category) && <TextField label="Licence number" required maxLength={40} help="Your trade must show it" {...text('licence')} />}
            {ai.on && <><TextField label="What should people know?" help="For the AI. Such as: family business, same-day visits, free quotes" maxLength={500} value={about} onChange={(event) => setAbout(event.target.value)} /><AiTools offer={ai} task="advert" hasText={form.data.title.trim() !== ''} busy={busy} left={left} draft={() => void run(null)} improve={(way) => void run(way)} undo={before && (() => { form.setData((now) => ({ ...now, ...before })); setBefore(null); setSaid(null); })} />{said && <Notice>{said}</Notice>}</>}
            <TextField label="Headline" required maxLength={80} placeholder="Such as: Know the house before you buy" {...text('title')} />
            <TextField label="One more line" maxLength={160} {...text('words')} />
            <div className="grid gap-4 sm:grid-cols-2"><TextField label="Website" type="url" placeholder="https://" {...text('website')} /><TextField label="Phone" type="tel" required {...text('phone')} /></div>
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
    return <div><p className="mb-1.5 text-center text-sm text-ink-soft">Advertisement</p><div className="overflow-hidden rounded-card border border-line">{picture ? <img src={picture} alt="" className="w-full" /> : <span className="grid aspect-[3/2] place-items-center bg-canvas text-ink-soft">Your picture</span>}<span className="block p-4 wrap-anywhere"><strong className="block text-lg">{title}</strong><span className="block text-ink-soft">{business}</span>{form.offer.trim() !== '' && <span className="mt-1.5 block w-fit rounded-pill bg-good-soft px-3 py-0.5 font-semibold text-good">{form.offer}</span>}<span className="mt-2 block font-semibold text-action-dark">See more</span></span></div></div>;
}

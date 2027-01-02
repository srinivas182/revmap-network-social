import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { ArrowLeft, Check, ChevronDown, ChevronRight, Lock } from '@/ui/icons';
import { useEffect, useRef, useState, type FormEvent } from 'react';
import { clockDate } from '@/lib/clock';
import { postJson } from '@/lib/post-json';
import { AiTools, type AiOffer } from '@/ui/ai-tools';
import { Button } from '@/ui/button';
import { Card, Notice, PageTitle } from '@/ui/card';
import { Must, SelectField, TextField, Toggle, useShownError } from '@/ui/field';
import { PlaceBox } from '@/ui/place-box';
import { PlaceFields } from '@/ui/place-fields';
import { StreetField } from '@/ui/street-field';
import { HomePapers } from '../papers/host';
import { Photos } from './photos';
import { Owner } from './owner';
import { PriceGuide, Sellers, OpenHomes, type SellersOf } from './extras';
import type { Listing, Options } from './types';

const steps = [['address', 'Address'], ['details', 'Details'], ['photos', 'Photos'], ['words', 'Words'], ['price', 'Price'], ['check', 'Check']] as const;
type Step = (typeof steps)[number][0];

/**
 * What was typed is kept when someone goes to another step, back or forward, without pressing Continue.
 * The step that is open puts its way to save here.
 */
let keep: ((to: Step) => void) | null = null;
const goTo = (id: number, to: Step) => (keep ? keep(to) : router.visit(`/listings/${id}/edit?step=${to}`));

export default function Edit({ listing, options, same, ai, sellers, zone }: { ai: AiOffer | null; listing: Listing | null; options: Options; same: number | null; sellers: SellersOf | null; zone: string | null }) {
    const asked = new URLSearchParams(usePage().url.split('?')[1]).get('step') as Step | null;
    const papers = (usePage().props as unknown as { papers?: boolean }).papers === true;
    const step: Step = listing && steps.some(([key]) => key === asked) ? (asked as Step) : 'address';
    const status = (usePage().props.errors as Record<string, string>).status;
    const now = steps.findIndex(([key]) => key === step);
    return (
        <>
            <Head title={listing ? 'Edit listing' : 'Add a listing'} />
            <PageTitle title={listing?.address || 'Add a listing'}>{listing ? 'Saved as you go. Leave and come back any time.' : 'About five minutes. We save each step.'}</PageTitle>
            <nav aria-label="Steps" className="mb-5 grid grid-cols-6 gap-1.5 sm:gap-2.5">
                {steps.map(([key, label], index) => {
                    const body = <><span className={`block h-1.5 rounded-pill ${index <= now ? 'bg-action' : 'bg-line'}`} /><span className={`mt-1.5 block text-sm max-sm:sr-only ${index === now ? 'font-semibold' : 'text-ink-soft'}`}>{label}</span></>;
                    return listing ? <Link key={key} href={`/listings/${listing.id}/edit?step=${key}`} onClick={(event) => { if (keep && !event.ctrlKey && !event.metaKey) { event.preventDefault(); keep(key); } }} aria-current={index === now ? 'step' : undefined} className="block min-h-11 pt-3">{body}</Link> : <span key={key} className="block min-h-11 pt-3">{body}</span>;
                })}
            </nav>
            {same && <div className="mb-4"><Notice tone="warn">You already have a live listing at this address. <Link href={`/listings/${same}`} className="font-semibold underline">Open it</Link></Notice></div>}
            {status && step !== 'check' && <div role="alert" className="mb-4"><Notice tone="warn">{status}</Notice></div>}
            <div className="mx-auto max-w-[96rem]"><Card key={step} title={steps[now]?.[1]}>
                {!listing ? <NewHome options={options} /> : step === 'address' && listing.byOwner ? <><p className="text-lg font-semibold">{listing.address}</p><p className="mt-1">SRE checked this address with your papers, so it stays as it is.</p><Button className="mt-5 min-h-13 w-full text-lg" onClick={() => router.visit(`/listings/${listing.id}/edit?step=details`)}>Continue</Button></> : step === 'address' ? <Address listing={listing} options={options} /> : step === 'details' ? <Details listing={listing} options={options} zone={zone} /> : step === 'photos' ? <PhotoStep listing={listing} /> : step === 'words' ? <Words listing={listing} ai={ai ?? { on: false, left: 0, costs: {} }} /> : step === 'price' ? <Price key={String(listing.is_rental)} listing={listing} options={options} zone={zone} /> : <Review listing={listing} sellers={sellers} zone={zone} />}
            </Card>{listing && step === 'price' && !listing.is_rental && !listing.byOwner && <div className="mt-4"><PriceGuide key={listing.guide?.link} id={listing.id} guide={listing.guide} isNeeded={listing.needsGuide && listing.guide === null} /></div>}{listing && step === 'photos' && papers && <div className="mt-4"><HomePapers home={listing.id} /></div>}{listing && step === 'check' && sellers && !listing.byOwner && !listing.is_rental && <div className="mt-4"><Owner id={listing.id} note="if you like, also later" /></div>}</div>
        </>
    );
}

/** A home with nothing missing can go live from any step, not only from the last one. */
const isReady = (listing?: Listing) => listing?.status === 'draft' && listing.missing.length === 0;
const publish = (listing: Listing) => router.post(`/listings/${listing.id}/status`, { status: 'active' });

const before = (step: Step) => steps[steps.findIndex(([key]) => key === step) - 1]?.[0];

function BackButton({ listing, step }: { listing: Listing; step: Step }) {
    const to = before(step);
    return to ? <Button look="line" className="min-h-13 text-lg" onClick={() => goTo(listing.id, to)}><ArrowLeft size={19} aria-hidden />Back</Button> : null;
}

/** The person pressed something that is still missing, so it stands in red. */
const isNeeded = () => typeof window !== 'undefined' && new URLSearchParams(window.location.search).get('need') === '1';

/** Back, Continue, and Publish when nothing is missing. Who has no time now can go on without the rest. */
function Save({ busy, listing, step = 'address' }: { busy: boolean; listing?: Listing; step?: Step }) {
    const errors = usePage().props.errors as Record<string, string>;
    const next = steps[steps.findIndex(([key]) => key === step) + 1]?.[0];
    const go = <Button type="submit" busy={busy} busyText="Saving" className="min-h-13 w-full text-lg">Continue</Button>;
    if (!listing) return go;
    const back = before(step) !== undefined;
    return (
        <div className="space-y-2.5 border-t border-line pt-5">
            <div className={back ? 'grid grid-cols-[auto_1fr] gap-2.5' : ''}>{back && <BackButton listing={listing} step={step} />}{go}</div>
            {isReady(listing) && <Button type="submit" look="line" value="publish" disabled={busy} className="min-h-13 w-full text-lg">Save and publish</Button>}
            {listing.status === 'draft' && next && Object.keys(errors).length > 0 && <Button look="line" disabled={busy} className="w-full" onClick={() => goTo(listing.id, next)}>Do this later</Button>}
        </div>
    );
}

type Put = (address: string, options: { onSuccess?: () => void; onError?: () => void }) => void;

/** Saves this step. Continue asks for what the step needs. With the button to publish the home goes live after it is saved. */
function useStep<Data extends object>(listing: Listing, at: Step, form: { data: Data; isDirty: boolean; put: Put; transform: (change: (data: Data) => object) => void; setError: unknown }) {
    const box = useRef<HTMLFormElement>(null);
    const need = isNeeded();
    // Who came to finish the home goes to the next thing that is missing, not to the next step.
    const gap = need ? steps.find(([key]) => key !== at && listing.gaps.some((one) => one.step === key))?.[0] : undefined;
    const next = gap ?? (need ? 'check' : (steps[steps.findIndex(([key]) => key === at) + 1]?.[0] ?? 'check'));
    // The first box that is wrong comes into sight, ready to type in.
    const show = () => setTimeout(() => box.current?.querySelector<HTMLElement>('[aria-invalid="true"], [data-wrong="true"] button')?.focus(), 60);
    useEffect(() => {
        const wrong = Object.fromEntries(listing.gaps.filter((one) => one.step === at).map((one) => [one.field, `Still needed: ${one.words.charAt(0).toLowerCase()}${one.words.slice(1)}.`]));
        if (!need || Object.keys(wrong).length === 0) return;
        (form.setError as (errors: Record<string, string>) => void)(wrong);
        show();
        // eslint-disable-next-line react-hooks/exhaustive-deps -- once, when the page opens
    }, []);
    useEffect(() => {
        keep = (to) => {
            if (!form.isDirty) { router.visit(`/listings/${listing.id}/edit?step=${to}`); return; }
            form.transform((data) => ({ ...data, go: to }));
            form.put(`/listings/${listing.id}`, { onError: show });
        };
        return () => { keep = null; };
    });
    const onSubmit = (event: FormEvent) => {
        event.preventDefault();
        const isLast = ((event.nativeEvent as SubmitEvent).submitter as HTMLButtonElement | null)?.value === 'publish';
        form.transform((data) => ({ ...data, go: next, at, must: true, need }));
        form.put(`/listings/${listing.id}`, { onError: show, ...(isLast && { onSuccess: () => publish(listing) }) });
    };
    return { onSubmit, ref: box };
}

function PhotoStep({ listing }: { listing: Listing }) {
    const lack = listing.gaps.some((one) => one.step === 'photos');
    return (
        <>
            <Photos listing={listing.id} media={listing.media} locked={false} needed={listing.photosNeeded} />
            {lack && <div className="mt-5"><Notice tone={isNeeded() ? 'bad' : 'warn'}>Add {listing.photosNeeded === 1 ? 'one photo' : `${listing.photosNeeded} photos`} or more. A home cannot go live without them.</Notice></div>}
            <div className="mt-5 space-y-2.5 border-t border-line pt-5"><div className="grid grid-cols-[auto_1fr] gap-2.5"><BackButton listing={listing} step="photos" /><Button disabled={lack} className="min-h-13 w-full text-lg" onClick={() => goTo(listing.id, 'words')}>Continue</Button></div>
                {lack && <Button look="line" className="w-full" onClick={() => goTo(listing.id, 'words')}>Add photos later</Button>}
                {isReady(listing) && <Button look="line" className="min-h-13 w-full text-lg" onClick={() => publish(listing)}>Publish now</Button>}</div>
        </>
    );
}

const text = (value: string | number | null | undefined) => (value === null || value === undefined ? '' : String(value));

function NewHome({ options }: { options: Options }) {
    const form = useForm<{ kind: string; is_rental: boolean | null } & AddressData>({ kind: 'residential', is_rental: null, unit: '', street_number: '', street: '', suburb: '', state: '', postcode: '' });
    const [lacks, setLacks] = useState(false);
    const twin = (form.errors as Record<string, string>).same;
    /** The warning was about the address before. */
    const quiet = () => { if (Object.keys(form.errors).length > 0) form.clearErrors(); };
    return (
        <form onSubmit={(event) => { event.preventDefault(); if (form.data.is_rental === null) { setLacks(true); return; } form.post('/listings'); }} className="space-y-5">
            <Choice label="What is it?" value={form.data.kind} onChange={(kind) => form.setData('kind', kind)} options={options.kinds.map((kind) => [kind.key, kind.label])} />
            <div><Choice label="For sale or rent?" value={form.data.is_rental === null ? '' : form.data.is_rental ? 'rent' : 'sale'} onChange={(value) => { form.setData('is_rental', value === 'rent'); setLacks(false); }} options={[['sale', 'Sale'], ['rent', 'Rent']]} />{lacks && <p role="alert" className="mt-1.5 font-medium text-bad">Choose Sale or Rent first. The packages are different.</p>}</div>
            <AddressFields data={form.data} set={(key, value) => { quiet(); form.setData(key, value); }} fill={(address) => { quiet(); form.setData({ ...form.data, ...address }); }} errors={form.errors} states={options.states} />
            {twin && <Notice tone="warn">You already have a live listing at this address. <Link href={`/listings/${twin}`} className="font-semibold underline">Open it</Link></Notice>}
            <Save busy={form.processing} />
        </form>
    );
}

/** Under this a price for sale is most likely the rent for a week. */
const LOW = 5000;

/** A draft made as Sale by mistake can become a rental here, and the other way. After it is live, this is fixed. */
function SaleOrRent({ listing, price }: { listing: Listing; price: number }) {
    const isLow = !listing.is_rental && price > 0 && price < LOW;
    const isShop = listing.kind === 'commercial';
    const change = () => router.put(`/listings/${listing.id}`, { is_rental: !listing.is_rental, go: 'price', ...(isLow && !isShop ? { rent_week: price } : {}), ...(listing.is_rental ? {} : { price: null, price_text: '' }) });
    return (
        <div role={isLow ? 'alert' : undefined} className={`flex flex-wrap items-center justify-between gap-x-4 gap-y-1 rounded-control px-4 py-2.5 ${isLow ? 'bg-warn-soft' : 'bg-canvas'}`}>
            <p>This listing is <strong>{listing.is_rental ? 'for rent' : 'for sale'}</strong>.{isLow && ` Is $${price.toLocaleString('en-AU')} the ${isShop ? 'rent' : 'rent for a week'}?`}</p>
            <button type="button" onClick={change} className="min-h-11 font-semibold text-action-dark underline">Change it to {listing.is_rental ? 'a sale' : 'a rental'}</button>
        </div>
    );
}

function Choice({ label, value, onChange, options }: { label: string; value: string; onChange: (value: string) => void; options: [string, string][] }) {
    return (
        <fieldset><legend className="mb-1.5 font-medium">{label}</legend><div className="flex flex-wrap gap-2">{options.map(([key, word]) => <label key={key} className="flex min-h-12 cursor-pointer items-center rounded-control border border-line-strong px-4.5 font-medium has-checked:border-action has-checked:bg-action-soft has-checked:ring-2 has-checked:ring-action has-focus-visible:outline-3 has-focus-visible:outline-action hover:bg-canvas"><input type="radio" name={label} className="sr-only" checked={value === key} onChange={() => onChange(key)} />{word}</label>)}</div></fieldset>
    );
}

type AddressData = { unit: string; street_number: string; street: string; suburb: string; state: string; postcode: string };

const shortStates: Record<string, string> = { victoria: 'VIC', 'new south wales': 'NSW', queensland: 'QLD', 'western australia': 'WA', 'south australia': 'SA', tasmania: 'TAS', 'australian capital territory': 'ACT', 'northern territory': 'NT' };
const streetEnd = '(?:street|st|road|rd|avenue|ave|av|drive|dr|court|ct|crescent|cres|close|cl|place|pl|highway|hwy|parade|pde|terrace|tce|lane|ln|grove|gr|boulevard|blvd|esplanade|esp|circuit|cct|square|sq|way|rise|loop|mews|walk|track|quay|circle|view)';

/** Takes a whole typed address apart: "2/6 Sinclair Street, Ocean Grove VIC 3226". Null when it is not whole yet. */
function apart(typed: string): AddressData | null {
    let words = typed.replace(/,?\s*australia\.?$/i, '').trim();
    for (const [long, short] of Object.entries(shortStates)) words = words.replace(new RegExp(`\\b${long}\\b`, 'i'), short);
    const end = words.match(/^(.*?)[\s,]+(VIC|NSW|QLD|WA|SA|TAS|ACT|NT)[\s,]*(\d{4})?$/i);
    if (!end?.[1] || !end[2]) return null;
    const start = end[1].match(/^(?:(?:unit|flat|apartment|apt)?\s*([a-z]?\d+[a-z]?)\s*[/,]\s*)?(\d+[a-z]?(?:-\d+[a-z]?)?)\s+(.+)$/i);
    if (!start?.[2] || !start[3]) return null;
    const parts = start[3].match(/^([^,]+),\s*(.+)$/) ?? start[3].match(new RegExp(`^(.+?\\s${streetEnd})\\.?\\s+(.+)$`, 'i'));
    return parts?.[1] && parts[2] ? { unit: start[1] ?? '', street_number: start[2], street: parts[1].trim(), suburb: parts[2].trim(), state: end[2].toUpperCase(), postcode: end[3] ?? '' } : null;
}

function AddressFields({ data, set, fill, errors, states }: { fill: (address: AddressData) => void; data: AddressData; set: (key: keyof AddressData, value: string) => void; errors: Partial<Record<keyof AddressData, string>>; states: string[] }) {
    const line = (one: AddressData) => `${one.unit ? `${one.unit}/` : ''}${one.street_number} ${one.street}, ${one.suburb} ${one.state} ${one.postcode}`;
    // Someone who comes back reads here what they chose.
    const [find, setFind] = useState(() => (data.street && data.suburb ? line(data) : ''));
    // An address from the list is right, so it is locked until someone asks to change it.
    const [locked, setLocked] = useState(false);
    const lock = locked ? { readOnly: true, className: 'bg-canvas' } : {};
    const field = (key: keyof AddressData, label: string, extra = {}) => <TextField label={label} value={data[key]} onChange={(event) => set(key, event.target.value)} error={errors[key]} {...extra} />;
    // The official list does not know it. What was typed still goes into the boxes, and the suburb comes from the list of suburbs.
    const [filled, setFilled] = useState(false);
    const takeApart = (typed: string) => {
        const home = apart(typed);
        if (!home) return;
        void fetch(`/places/suburbs?state=${home.state}&q=${encodeURIComponent(home.suburb)}`, { headers: { Accept: 'application/json' } })
            .then((answer) => (answer.ok ? (answer.json() as Promise<{ name: string; postcode: string }[]>) : [])).catch(() => [])
            .then((all) => {
                const same = all.filter((one) => one.name.toLowerCase() === home.suburb.toLowerCase());
                const one = same.find((some) => some.postcode === home.postcode) ?? same[0];
                fill({ ...home, suburb: one?.name ?? home.suburb, postcode: one?.postcode ?? home.postcode });
                setFilled(true);
            });
    };
    return (
        <>
            <PlaceBox<AddressData & { id: string }> label="Find the address" placeholder="Start with the number, such as 12 Sample" value={find} onChange={(words) => { setFind(words); setLocked(false); setFilled(false); }} onNone={takeApart} address="/places/addresses" words={line} none={filled ? 'Not in the official list. We filled the boxes below for you. Please check them.' : 'Not in the list. Type the whole address with suburb and state, or fill the boxes below.'}
                onPick={(one) => { const home = { unit: one.unit, street_number: one.street_number, street: one.street, suburb: one.suburb, state: one.state, postcode: one.postcode }; setFind(line(home)); setLocked(true); fill(home); }} />
            {locked && <div className="flex flex-wrap items-center justify-between gap-2 rounded-control bg-good-soft px-3.5 py-1"><span className="flex items-center gap-2"><Lock size={17} aria-hidden className="text-good" />This is the official address.</span><button type="button" onClick={() => setLocked(false)} className="min-h-11 font-semibold text-action-dark hover:underline">Change it myself</button></div>}
            <div className="grid grid-cols-2 gap-4 sm:grid-cols-[110px_110px_1fr]">{field('unit', 'Unit', { placeholder: 'Only flats', ...(locked && data.unit !== '' ? lock : {}) })}{field('street_number', 'Number', lock)}<div className="col-span-2 sm:col-span-1">{locked ? field('street', 'Street name', { required: true, ...lock }) : <StreetField required maxLength={120} value={data.street} suburb={data.suburb} onChange={(parts) => fill({ ...data, ...parts })} error={errors.street} />}</div></div>
            {locked ? <div className="grid grid-cols-2 gap-4 sm:grid-cols-[130px_1fr_130px]">{field('state', 'State', lock)}<div className="max-sm:order-3 max-sm:col-span-2">{field('suburb', 'Suburb', lock)}</div>{field('postcode', 'Postcode', lock)}</div>
                : <PlaceFields required states={states} value={data} errors={errors} onChange={(place) => fill({ ...data, ...place })} />}
        </>
    );
}

function Address({ listing, options }: { listing: Listing; options: Options }) {
    const form = useForm({ unit: text(listing.unit), street_number: text(listing.street_number), street: text(listing.street), suburb: text(listing.suburb), state: listing.state ?? '', postcode: text(listing.postcode), show_address: listing.show_address });
    const step = useStep(listing, 'address', form);
    return <form {...step} className="space-y-5"><AddressFields data={form.data} set={(key, value) => form.setData(key, value)} fill={(address) => form.setData({ ...form.data, ...address })} errors={form.errors} states={options.states} /><SwitchLine label="Show the full address" note="Off shows only the suburb." on={form.data.show_address} onChange={(on) => form.setData('show_address', on)} /><Save busy={form.processing} listing={listing} /></form>;
}

const SwitchLine = ({ label, note, on, onChange }: { label: string; note: string; on: boolean; onChange: (on: boolean) => void }) => <div className="flex items-center justify-between gap-4"><div><p className="font-medium">{label}</p><p className="text-ink-soft">{note}</p></div><Toggle on={on} label={label} onChange={onChange} /></div>;

function Counter({ label, value, onChange, must = false }: { must?: boolean; label: string; value: string; onChange: (value: string) => void }) {
    const now = value === '' ? null : Number(value);
    const button = 'grid size-12 place-items-center rounded-control border border-line-strong text-2xl hover:bg-canvas disabled:opacity-40';
    return <div role="group" aria-label={label}><p className="mb-1.5 font-medium">{label}{must && <Must />}</p><div className="flex items-center gap-3"><button type="button" className={button} disabled={now === 0 || (now === null && !must)} aria-label={`Fewer ${label.toLowerCase()}`} onClick={() => onChange(String((now ?? 1) - 1))}>−</button><output className="min-w-7 text-center text-xl font-bold">{now ?? '–'}</output><button type="button" className={button} aria-label={`More ${label.toLowerCase()}`} onClick={() => onChange(String((now ?? 0) + 1))}>+</button></div></div>;
}

/** Land in three units. A building only in square metres (Wes, 31 December 2026). */
const units: Record<string, [string, number]> = { m2: ['Square metres', 1], ha: ['Hectares', 10000], acre: ['Acres', 4046.8564224] };

const UNIT = 'sre-area-unit';
const lastUnit = (kind: string) => { try { return localStorage.getItem(`${UNIT}-${kind}`) ?? ''; } catch { return ''; } };

/** People think in different sizes. SRE keeps square metres, so search and every page agree. The unit is chosen once, and this device remembers it. */
function Area({ label, value, onChange, error, kind, example, required }: { label: string; value: string; onChange: (value: string) => void; error?: string; kind: string; example: string; required?: boolean }) {
    const [unit, setUnit] = useState(() => (kind === 'building' ? 'm2' : lastUnit(kind) in units ? lastUnit(kind) : value === '' ? '' : 'm2'));
    const size = (metres: string, key: string) => (metres === '' ? '' : String(+(Number(metres) / (units[key]?.[1] ?? 1)).toFixed(key === 'm2' ? 0 : 3)));
    const [typed, setTyped] = useState(() => size(value, unit));
    const put = (words: string, key: string) => { const number = Number(words.replace(/,/g, '')); onChange(words.trim() === '' ? '' : Number.isFinite(number) ? String(Math.round(number * (units[key]?.[1] ?? 1))) : words); };
    const choose = (key: string) => { try { localStorage.setItem(`${UNIT}-${kind}`, key); } catch { /* A private window forgets it. */ } if (unit === '') put(typed, key); else setTyped(size(value, key)); setUnit(key); };
    return <div className="grid grid-cols-[1fr_8.5rem] items-start gap-2.5"><TextField label={label} aria-required={required} placeholder={example} inputMode="decimal" value={typed} onChange={(event) => { setTyped(event.target.value); put(event.target.value, unit); }} error={error} /><SelectField label="Unit" aria-label={`Unit of the ${label.toLowerCase()}`} required={typed.trim() !== ''} options={[...(unit === '' ? [{ value: '', label: 'Select unit' }] : []), ...Object.entries(units).filter(([key]) => kind !== 'building' || key === 'm2').map(([key, [word]]) => ({ value: key, label: word }))]} value={unit} onChange={(event) => choose(event.target.value)} /></div>;
}

/** From 0 to 10, in half steps, as the energy label has them. */
const stars = Array.from({ length: 21 }, (_, at) => String(at / 2));

function Details({ listing, options, zone }: { listing: Listing; options: Options; zone: string | null }) {
    const today = clockDate(new Date().toISOString(), zone ?? 'Australia/Melbourne');
    const kind = options.kinds.find((one) => one.key === listing.kind);
    const form = useForm({ category: listing.category ?? '', beds: text(listing.beds), baths: text(listing.baths), cars: text(listing.cars), land_m2: text(listing.land_m2), building_m2: text(listing.building_m2), authority: !listing.is_rental && (listing.authority ?? '') in options.authorities ? (listing.authority ?? '') : '', auction_on: listing.auction_on ?? '', terms: { second_type: text(listing.terms.second_type), auction_place: text(listing.terms.auction_place) }, rooms: Object.fromEntries(Object.keys(options.rooms).map((key) => [key, text(listing.rooms?.[key])])) as Record<string, string>, features: listing.features, is_new: listing.is_new });
    const step = useStep(listing, 'details', form);
    const isShop = listing.kind === 'commercial';
    const landMust = listing.kind === 'land' || listing.kind === 'rural' || (listing.kind === 'residential' && ['House', 'Duplex', 'Acreage'].includes(form.data.category));
    const roomsMust = listing.kind === 'commercial' && !['Land / Development', 'Commercial farming'].includes(form.data.category);
    const errors = form.errors as Record<string, string>;
    const [open, setOpen] = useState<string | null>(options.features[0]?.label ?? null);
    const known = options.features.flatMap((group) => group.items);
    const others = [...new Set([...listing.features, ...form.data.features])].filter((one) => !known.includes(one));
    const groups = [...options.features.filter((one) => one.label !== 'Commercial' || ['commercial', 'business'].includes(listing.kind)), ...(others.length > 0 ? [{ label: 'Also', items: others }] : [])];
    const flip = (feature: string) => form.setData('features', form.data.features.includes(feature) ? form.data.features.filter((one) => one !== feature) : [...form.data.features, feature]);
    return (
        <form {...step} className="space-y-6">
            <SelectField label="Type" required options={[{ value: '', label: 'Choose one' }, ...(kind?.categories ?? []).map((one) => ({ value: one, label: one }))]} value={form.data.category} onChange={(event) => form.setData('category', event.target.value)} error={form.errors.category} />
            {isShop && <SelectField label="Second type (if it fits two)" options={[{ value: '', label: 'None' }, ...(kind?.categories ?? []).filter((one) => one !== form.data.category).map((one) => ({ value: one, label: one }))]} value={form.data.terms.second_type} onChange={(event) => form.setData('terms', { ...form.data.terms, second_type: event.target.value })} error={errors['terms.second_type']} />}
            {isShop && <Counter label="Car spaces" value={form.data.cars} onChange={(value) => form.setData('cars', value)} />}
            {kind?.rooms && <div data-wrong={!!errors.beds}><div className="flex flex-wrap gap-x-10 gap-y-5"><Counter must label="Bedrooms" value={form.data.beds} onChange={(value) => form.setData('beds', value)} /><Counter must label="Bathrooms" value={form.data.baths} onChange={(value) => form.setData('baths', value)} /><Counter label="Car spaces" value={form.data.cars} onChange={(value) => form.setData('cars', value)} /></div>{errors.beds && (form.data.beds === '' || form.data.beds === '0' || form.data.baths === '') && <p role="alert" className="mt-1.5 text-sm font-medium text-bad">{errors.beds}</p>}</div>}
            {listing.kind === 'residential' && <SelectField label="New or established" options={[{ value: '', label: 'Not said' }, { value: '1', label: 'New: nobody lived in it yet' }, { value: '0', label: 'Established' }]} value={form.data.is_new === null ? '' : form.data.is_new ? '1' : '0'} onChange={(event) => form.setData('is_new', event.target.value === '' ? null : event.target.value === '1')} />}
            {listing.kind !== 'land' && <fieldset><legend className="mb-1.5 font-medium">{isShop ? 'Energy' : 'More about the rooms'}</legend><div className="flex flex-wrap gap-x-10 gap-y-5">{Object.entries(options.rooms).filter(([key]) => key !== 'energy' && !isShop).map(([key, label]) => <div key={key}><Counter label={label} value={form.data.rooms[key] ?? ''} onChange={(value) => form.setData('rooms', { ...form.data.rooms, [key]: value })} />{errors[`rooms.${key}`] && <p role="alert" className="mt-1.5 text-sm font-medium text-bad">{errors[`rooms.${key}`]}</p>}</div>)}</div>{options.rooms.energy && <div className="mt-5 max-w-60"><SelectField label={options.rooms.energy} options={[{ value: '', label: 'Not said' }, ...stars.map((one) => ({ value: one, label: one === '0' ? '0 stars' : one === '1' ? '1 star' : `${one} stars` }))]} value={form.data.rooms.energy ?? ''} onChange={(event) => form.setData('rooms', { ...form.data.rooms, energy: event.target.value })} error={errors['rooms.energy']} /></div>}</fieldset>}
            <div className="grid gap-4 sm:grid-cols-2"><Area label="Land size" value={form.data.land_m2} onChange={(value) => form.setData('land_m2', value)} error={form.errors.land_m2} kind={listing.kind === 'rural' ? 'rural' : 'land'} example={listing.kind === 'rural' ? 'Such as 12' : 'Such as 650'} required={landMust} />{listing.kind !== 'land' && <Area label={isShop ? 'Total floor area' : 'Building size'} value={form.data.building_m2} onChange={(value) => form.setData('building_m2', value)} error={form.errors.building_m2} kind="building" example="Such as 180" required={roomsMust} />}</div>
            {!listing.is_rental && <div className="grid gap-4 sm:grid-cols-2"><SelectField label="Authority" options={[{ value: '', label: 'Not said' }, ...Object.entries(options.authorities).map(([value, label]) => ({ value, label }))]} value={form.data.authority} onChange={(event) => form.setData('authority', event.target.value)} error={form.errors.authority} />
                        {form.data.authority === 'auction' && <><TextField label="Day and time of the auction" required type="datetime-local" min={`${today}T00:00`} value={form.data.auction_on} onChange={(event) => form.setData('auction_on', event.target.value)} error={form.errors.auction_on} /><TextField label="Where is the auction?" placeholder="Such as at the home, or online" maxLength={120} value={form.data.terms.auction_place} onChange={(event) => form.setData('terms', { ...form.data.terms, auction_place: event.target.value })} error={errors['terms.auction_place']} /></>}</div>}
            {listing.kind !== 'land' && <div className="space-y-4"><p className="text-lg font-semibold">Features</p>{groups.map((group) => { const chosen = group.items.filter((one) => form.data.features.includes(one)).length; const isOpen = open === group.label; return <fieldset key={group.label} className="rounded-card border border-line"><legend className="sr-only">{group.label}</legend><button type="button" aria-expanded={isOpen} onClick={() => setOpen(isOpen ? null : group.label)} className="flex min-h-13 w-full items-center gap-3 px-4 text-left font-semibold hover:bg-canvas">{group.label}<span className="text-sm font-normal text-ink-soft">{chosen > 0 ? `${chosen} chosen` : `${group.items.length} to choose from`}</span><ChevronDown size={18} aria-hidden className={`ml-auto transition ${isOpen ? 'rotate-180' : ''}`} /></button>{isOpen && <div className="border-t border-line p-4"><div className="flex flex-wrap gap-2">{group.items.map((one) => <label key={one} className="flex min-h-11 cursor-pointer items-center gap-2 rounded-pill border border-line-strong px-4 has-checked:border-action has-checked:bg-action has-checked:text-white has-focus-visible:outline-3 has-focus-visible:outline-offset-2 has-focus-visible:outline-action"><input type="checkbox" className="sr-only" checked={form.data.features.includes(one)} onChange={() => flip(one)} />{form.data.features.includes(one) && <Check size={16} aria-hidden />}{one}</label>)}</div></div>}</fieldset>; })}</div>}
            <Save busy={form.processing} listing={listing} step="details" />
        </form>
    );
}

function Words({ listing, ai }: { listing: Listing; ai: AiOffer }) {
    const form = useForm({ headline: listing.headline ?? '', description: listing.description ?? '', video_url: listing.video_url ?? '', tour_url: listing.tour_url ?? '' });
    const step = useStep(listing, 'words', form);
    const [writing, setWriting] = useState(false);
    const [said, setSaid] = useState<{ tone: 'info' | 'warn'; text: string } | null>(null);
    const [left, setLeft] = useState(ai.left);
    const [older, setBefore] = useState<{ headline: string; description: string } | null>(null);
    const [problem, edited] = useShownError(form.errors.description);
    const words = form.data.description.trim() === '' ? 0 : form.data.description.trim().split(/\s+/).length;
    const hasText = words >= 5;
    const run = async (address: string, body: Record<string, unknown>, good: (byAi: boolean) => string) => {
        setWriting(true);
        const mine = { headline: form.data.headline, description: form.data.description };
        const answer = await postJson<{ headline: string | null; description: string | null; byAi?: boolean; left: number | null; problem: string | null }>(`/listings/${listing.id}/${address}`, body);
        if (answer?.left != null) setLeft(answer.left);
        if (answer?.description) {
            form.setData({ ...form.data, headline: answer.headline || mine.headline, description: answer.description });
            if (mine.description.trim() !== '') setBefore(mine);
        }
        setSaid(answer === null ? { tone: 'warn', text: 'That did not work. Please try again.' } : answer.problem ? { tone: 'warn', text: `${answer.problem}${answer.description ? ' We made a simple start from your details.' : ''}` } : { tone: 'info', text: good(answer.byAi ?? true) });
        setWriting(false);
    };
    const check = 'Read it and change anything that is not right.';
    return (
        <form {...step} className="space-y-5">
            <AiTools offer={ai} task="listing" hasText={hasText} busy={writing} left={left}
                seen={listing.media.some((one) => one.kind === 'photo' && one.status === 'ready') ? () => run('draft', { photos: true }, (byAi) => byAi ? `Drafted by AI from your details and photos. ${check}` : 'A simple start from your details. Add what makes this home special.') : null}
                draft={() => run('draft', {}, (byAi) => byAi ? `Drafted by AI from your details. ${check}` : 'A simple start from your details. Add what makes this home special.')}
                improve={(how) => run('improve', { how, headline: form.data.headline, description: form.data.description }, () => `Improved by AI. ${check}`)}
                undo={older && (() => { form.setData({ ...form.data, ...older }); setBefore(null); setSaid(null); })} />
            {said && <Notice tone={said.tone}>{said.text}</Notice>}
            <TextField label="Headline" aria-required maxLength={150} placeholder="Such as Bright family home near the beach" value={form.data.headline} onChange={(event) => form.setData('headline', event.target.value)} error={form.errors.headline} />
            <div><label htmlFor="description" className="font-medium">Description<Must /></label><textarea id="description" rows={10} aria-invalid={!!problem} value={form.data.description} onChange={(event) => { form.setData('description', event.target.value); edited(); }} className="mt-1.5 block w-full rounded-control border border-line-strong px-3.5 py-3" /><p className={`mt-1 text-sm ${words >= 20 ? 'text-good' : 'text-ink-soft'}`}>{words} words{words < 20 ? ', 20 or more needed' : ''}</p>{problem && <p role="alert" className="font-medium text-bad">{problem}</p>}</div>
            <div className="grid gap-4 sm:grid-cols-2"><TextField label="Video link (if you have one)" type="url" placeholder="https://" value={form.data.video_url} onChange={(event) => form.setData('video_url', event.target.value)} error={form.errors.video_url} /><TextField label="3D tour link (if you have one)" type="url" placeholder="https://" value={form.data.tour_url} onChange={(event) => form.setData('tour_url', event.target.value)} error={form.errors.tour_url} /></div>
            <Save busy={form.processing} listing={listing} step="words" />
        </form>
    );
}

const says = [['price', 'The price'], ['words', 'My own words'], ['contact', 'Contact agent']] as const;
type Says = (typeof says)[number][0];

function Price({ listing, options, zone }: { listing: Listing; options: Options; zone: string | null }) {
    const plain = /^contact (agent|owner)\.?$/i.test(listing.price_text ?? '');
    const form = useForm({ show_costs: listing.show_costs, price: text(listing.price), price_text: plain ? '' : (listing.price_text ?? ''), says: (listing.price_text && !plain ? 'words' : listing.show_price && !plain ? 'price' : 'contact') as Says, rent_week: text(listing.rent_week), bond: text(listing.bond), available_on: listing.available_on ?? '',
        terms: { show: text(listing.terms.show) || 'week', lease: text(listing.terms.lease), lease_words: text(listing.terms.lease_words), rent_year: text(listing.terms.rent_year), psm_from: text(listing.terms.psm_from), psm_to: text(listing.terms.psm_to), outgoings: text(listing.terms.outgoings), lease_term: text(listing.terms.lease_term), lease_ends: text(listing.terms.lease_ends)} });
    const errors = form.errors as Record<string, string>;
    const isShop = listing.kind === 'commercial';
    const today = clockDate(new Date().toISOString(), zone ?? 'Australia/Melbourne');
    const term = (key: keyof typeof form.data.terms, value: string) => form.setData('terms', { ...form.data.terms, [key]: value });
    const sum = (key: 'rent_year' | 'psm_from' | 'psm_to' | 'outgoings', label: string, example: string, must = false) => <TextField label={label} placeholder={example} aria-required={must || undefined} inputMode="numeric" value={form.data.terms[key] === '' ? '' : Number(form.data.terms[key]).toLocaleString('en-AU')} onChange={(event) => term(key, event.target.value.replace(/\D/g, ''))} error={errors[`terms.${key}`] ?? (key === 'rent_year' ? errors.rent_week : undefined)} />;
    const month = form.data.rent_week === '' ? null : Math.round((Number(form.data.rent_week) * 52) / 12);
    const [lacks, setLacks] = useState(false);
    const ready = { ...form, transform: (change: (data: object) => object) => form.transform((data) => { const { says: now, ...rest } = data; return change({ ...rest, price_text: now === 'words' ? rest.price_text : '', show_price: now !== 'contact' }) as typeof data; }) };
    const { onSubmit, ref } = useStep<object>(listing, 'price', ready);
    const money = (key: 'price' | 'rent_week' | 'bond', label: string, example: string, help?: string, must = false) => <TextField label={label} help={help} placeholder={example} aria-required={must || undefined} inputMode="numeric" value={form.data[key] === '' ? '' : Number(form.data[key]).toLocaleString('en-AU')} onChange={(event) => form.setData(key, event.target.value.replace(/\D/g, ''))} error={form.errors[key]} />;
    const words = form.data.says === 'words';
    const seen = form.data.says === 'contact' ? (listing.byOwner ? 'Contact owner' : 'Contact agent') : words ? form.data.price_text : form.data.price && `$${Number(form.data.price).toLocaleString('en-AU')}`;
    return (
        <form ref={ref} onSubmit={(event) => { if (words && !listing.is_rental && form.data.price_text.trim() === '') { event.preventDefault(); setLacks(true); return; } onSubmit(event); }} className="space-y-5">
            {listing.status === 'draft' && !listing.byOwner && <SaleOrRent listing={listing} price={Number(form.data.price)} />}
            {listing.is_rental && isShop ? <div className="grid gap-4 sm:grid-cols-2">
                {sum('rent_year', 'Rent a year ($)', 'Such as 65,000', true)}{money('bond', 'Bond ($)', 'Such as 16,250')}
                {sum('psm_from', 'Per square metre a year, from ($)', 'Such as 250')}{sum('psm_to', 'Per square metre a year, to ($)', 'Such as 320')}
                {sum('outgoings', 'Outgoings a year, about ($)', 'Such as 8,400')}<TextField label="Lease term" placeholder="Such as 3 years, or 5 + 5 years" maxLength={60} value={form.data.terms.lease_term} onChange={(event) => term('lease_term', event.target.value)} error={errors['terms.lease_term']} />
                <TextField label="The lease of today ends" help="Only when somebody rents it now" type="date" min={today} value={form.data.terms.lease_ends} onChange={(event) => term('lease_ends', event.target.value)} error={errors['terms.lease_ends']} /><TextField label="Free from" type="date" min={today} value={form.data.available_on} onChange={(event) => form.setData('available_on', event.target.value)} error={form.errors.available_on} />
            </div> : listing.is_rental ? <><div className="grid gap-4 sm:grid-cols-2">{money('rent_week', 'Rent a week ($)', 'Such as 620', month === null ? undefined : `That is $${month.toLocaleString('en-AU')} a month.`, true)}{money('bond', 'Bond ($)', 'Such as 2,480')}</div>
                <Choice label="What do renters see?" value={form.data.terms.show} onChange={(value) => term('show', value)} options={[['week', 'Rent a week'], ['month', 'Rent a month']]} />
                <div className="grid gap-4 sm:grid-cols-2"><SelectField label="Length of the lease" options={[{ value: '', label: 'Not said' }, ...Object.entries(options.leases).map(([value, label]) => ({ value, label }))]} value={form.data.terms.lease} onChange={(event) => term('lease', event.target.value)} error={errors['terms.lease']} />{form.data.terms.lease === 'other' && <TextField label="How long?" placeholder="Such as 18 months" maxLength={40} value={form.data.terms.lease_words} onChange={(event) => term('lease_words', event.target.value)} error={errors['terms.lease_words']} />}
                    <TextField label="Free from" help="The first day that a renter can move in. Renters search by it." type="date" min={listing.available_on && listing.available_on < today ? listing.available_on : today} value={form.data.available_on} onChange={(event) => form.setData('available_on', event.target.value)} error={form.errors.available_on} /></div></> : (
                <>
                    {money('price', 'Price ($)', 'Such as 850,000', 'Search and the fee use it, also when buyers do not see it.', true)}
                    <fieldset><legend className="mb-1.5 font-medium">What do buyers see?</legend><div className="grid gap-2 sm:grid-cols-3">{says.map(([key, label]) => <label key={key} className="flex min-h-12 cursor-pointer items-center justify-center rounded-control border border-line-strong px-3 text-center font-medium has-checked:border-action has-checked:bg-action-soft has-checked:ring-2 has-checked:ring-action has-focus-visible:outline-3 has-focus-visible:outline-action hover:bg-canvas"><input type="radio" name="says" className="sr-only" checked={form.data.says === key} onChange={() => { form.setData('says', key); setLacks(false); }} />{key === 'contact' && listing.byOwner ? 'Contact owner' : label}</label>)}</div></fieldset>
                    {words && <TextField label="Your words" aria-required placeholder="Such as Offers over 850,000, or Price on request" maxLength={80} value={form.data.price_text} onChange={(event) => { form.setData('price_text', event.target.value); setLacks(false); }} error={form.errors.price_text ?? (lacks ? 'Type the words, or choose another line above.' : undefined)} />}
                    <p className="rounded-control bg-canvas px-4 py-3">On the page of the home: <strong>{seen || (words ? 'Type your words' : 'Type the price first')}</strong></p>
                    {['residential', 'rural'].includes(listing.kind) && <div className="flex items-center justify-between gap-4 rounded-control border border-line p-3"><span><strong className="block">Show “Cost to buy”</strong><span className="text-ink-soft">Buyers see stamp duty, deposit and loan under the home.</span></span><Toggle on={form.data.show_costs} label="Show Cost to buy" onChange={(on) => form.setData('show_costs', on)} /></div>}
                </>
            )}
            <Save busy={form.processing} listing={listing} step="price" />
        </form>
    );
}

function Review({ listing, sellers, zone }: { listing: Listing; sellers: SellersOf | null; zone: string | null }) {
    const [busy, setBusy] = useState(false);
    const errors = usePage().props.errors as Record<string, string>;
    const ready = listing.missing.length === 0;
    const others = listing.missing.filter((one) => !listing.gaps.some((gap) => gap.words === one));
    return (
        <div className="space-y-5">
            {listing.media[0]?.urls && <img src={listing.media[0].urls.m} alt="" className="aspect-3/2 w-full rounded-card object-cover" />}
            <div><p className="text-2xl font-bold">{listing.priceLabel}</p><p className="font-semibold">{listing.address}</p><p className="mt-1 text-lg">{listing.headline}</p></div>
            {ready ? <Notice tone="good">Everything is here. You can publish.</Notice> : <section aria-label="Still needed" className="rounded-card border border-bad bg-bad-soft p-4"><strong className="block text-bad">Still needed. Press one to fill it in.</strong><ul className="mt-2 grid gap-2">{listing.gaps.map((one) => <li key={one.field}><Link href={`/listings/${listing.id}/edit?step=${one.step}&need=1`} className="flex min-h-11 items-center justify-between gap-3 rounded-control bg-surface px-3.5 font-medium hover:text-action-dark">{one.words}<ChevronRight size={18} aria-hidden /></Link></li>)}{others.map((one) => <li key={one} className="px-3.5 py-1.5">{one}</li>)}</ul></section>}
            {sellers && listing.status === 'draft' && <Sellers key={`${sellers.first}-${sellers.with.join()}`} id={listing.id} sellers={sellers} />}
            {!listing.byOwner && listing.status === 'draft' && <OpenHomes listing={listing} zone={zone} />}
            {errors.status && <p role="alert" className="font-medium text-bad">{errors.status}</p>}
            {listing.status === 'draft' ? <div className="space-y-2.5 border-t border-line pt-5"><div className="grid grid-cols-[auto_1fr] gap-2.5"><BackButton listing={listing} step="check" /><Button disabled={!ready} busy={busy} className="min-h-13 text-lg" onClick={() => router.post(`/listings/${listing.id}/status`, { status: 'active' }, { onStart: () => setBusy(true), onFinish: () => setBusy(false) })}>Publish now</Button></div><Button look="line" disabled={!ready} className="min-h-13 w-full" onClick={() => router.post(`/listings/${listing.id}/status`, { status: 'coming_soon' })}>Publish as Coming soon</Button></div> : <Button className="min-h-13 w-full" onClick={() => router.visit(`/listings/${listing.id}`)}>Done</Button>}
        </div>
    );
}

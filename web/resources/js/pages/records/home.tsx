import { Head, Link, router } from '@inertiajs/react';
import { useRef, useState, type ReactNode } from 'react';
import { formatNumber } from '@/lib/format';
import { Button, ButtonLink } from '@/ui/button';
import { Dialog } from '@/ui/dialog';
import { TextField } from '@/ui/field';
import { Fold } from '@/ui/fold';
import { ArrowLeft, ArrowRight, Camera, Check, Grip, House, Images, Lock, Plug, Plus } from '@/ui/icons';
import { TextButton } from '@/ui/text-button';
import { say } from '@/ui/toast';
import { addPhoto, photoAt, save, type Choices, type Kinds } from './parts';
import { KindPicker } from './kinds';
import { DoneRing, Pick } from './pick';
import { ForOwner, MyAgent, type Agent, type Gift } from './agent';
import { News, type Fresh } from './news';
import { Share, type ShareProps } from './share';

type Room = { id: number; kind: string; title: string; done: number; missing: string[]; area: number | null; photos: number; photo: string | null; things: number };
type About = { plan: string; price_from: number | null; price_to: number | null; house_m2: number | null; garden: string | null; hot_water: string | null; hot_water_count: number | null; solar: string | null; electricity: string | null; gas: string | null; features: string[] };
type Facts = { category: string; beds: number | null; baths: number | null; cars: number | null; land_m2: number | null; hope: number | null; sell_when: string };
type Pick2 = Omit<ShareProps, 'at' | 'rooms' | 'listing'>;
type Props = { home: { id: number; address: string; facts: Facts; listing: number | null; front: string | null }; about: About; done: number; rooms: Room[]; totals: { photos: number; things: number; receipts: number; paid: number }; kinds: Kinds; loose: number; canSort: boolean; choices: Choices; plans: Record<string, string>; whens: Record<string, string>; isOld: boolean; news: Fresh | null; gift: Gift | null; agent: Agent | null; features: { label: string; items: string[] }[] } & Pick2;

export default function PropertyCard({ home, about, done, rooms, totals, kinds, choices, plans, whens, features, isOld, news, helpers, helps, draft, shots, canSell, isSeller, gift, agent, loose, canSort }: Props) {
    const [adding, setAdding] = useState(false);
    const [going, setGoing] = useState(false);
    const [open, setOpen] = useState('');
    const [busy, setBusy] = useState(false);
    const file = useRef<HTMLInputElement>(null);
    const at = `/property-card/${home.id}`;
    const next = [...rooms].sort((a, b) => a.done - b.done)[0];
    const front = async (one: File | undefined) => { if (!one) return; setBusy(true); const answer = await addPhoto(home.id, one, null); setBusy(false); if (typeof answer === 'string') say(answer, 'bad'); else router.reload(); };
    const part = (key: string, title: string, side: ReactNode, children: ReactNode) => <Fold title={title} side={<span className="text-ink-soft">{side}</span>} open={open === key} onToggle={() => setOpen(open === key ? '' : key)}><div className="grid gap-5 py-4">{children}</div></Fold>;
    return (
        <>
            <Head title={home.address} />
            <Link href="/property-card" className="mb-2 inline-flex min-h-11 items-center gap-2 font-medium text-action-dark hover:underline"><ArrowLeft size={18} aria-hidden />All homes</Link>
            <section className="relative flex min-h-72 items-end overflow-hidden rounded-3xl bg-linear-to-br from-[#1b3f6e] to-[#0b6cf0] text-white sm:min-h-88">
                {home.front ? <img src={photoAt(home.front)} alt="" className="absolute inset-0 size-full object-cover" /> : <House size={90} aria-hidden className="absolute top-1/3 left-1/2 -translate-1/2 opacity-40" />}
                <span aria-hidden className="absolute inset-0 bg-linear-to-t from-[#0b1220]/92 via-[#0b1220]/35 to-transparent" />
                <button type="button" disabled={busy} onClick={() => file.current?.click()} className="absolute top-4 right-4 inline-flex min-h-11 items-center gap-2 rounded-pill bg-white px-4 font-semibold text-ink"><Camera size={19} aria-hidden />{busy ? 'Sending' : home.front ? 'New front photo' : 'Photo of the front'}</button>
                <input ref={file} type="file" accept="image/*" aria-label="Photo of the front" className="sr-only" tabIndex={-1} onChange={(event) => { void front(event.target.files?.[0]); event.target.value = ''; }} />
                <div className="relative flex w-full items-end gap-4 p-5 sm:p-7"><div className="min-w-0 flex-1"><p className="inline-flex items-center gap-1.5 rounded-pill bg-[#0b1220]/70 px-3 py-1 text-sm font-semibold"><Lock size={15} aria-hidden />{gift ? `For ${gift.name}` : 'Only you see this'}</p><h1 className="mt-2 text-2xl leading-tight font-bold sm:text-4xl">{home.address}</h1><p className="mt-1.5 text-white/90">{rooms.length} rooms, {totals.photos} photos, {totals.things} {totals.things === 1 ? 'thing' : 'things'}</p></div><DoneRing done={done} size={92} /></div>
            </section>

            {news && <News card={home.id} news={news} />}
            {gift && <ForOwner at={at} gift={gift} rooms={rooms.length} photos={totals.photos} />}
            {!gift && isOld && <section className="mt-4 flex flex-wrap items-center gap-3 rounded-2xl bg-warn-soft px-4 py-3 sm:px-5"><p className="min-w-0 flex-1 basis-64"><strong className="block text-lg">Is your Property Card still right?</strong>A year has gone. Anything new, sold or broken?</p><Button onClick={() => router.post(`${at}/review`, {}, { preserveScroll: true })}>Yes, still right</Button></section>}
            {next && next.done < 100 && <Link href={`${at}/rooms/${next.id}`} className="mt-4 flex min-h-16 items-center gap-3 rounded-2xl bg-action-soft px-4 py-3 font-semibold text-action-dark sm:px-5"><span className="min-w-0 flex-1 text-lg">Next: {next.title}<span className="block text-base font-normal text-ink">Add {next.missing.slice(0, 2).join(' and ')}</span></span><ArrowRight size={24} aria-hidden /></Link>}

            <div className="mt-7 mb-3 flex flex-wrap items-center justify-between gap-3"><h2 className="text-2xl font-bold">Rooms</h2><div className="flex flex-wrap gap-2.5 max-sm:w-full max-sm:*:flex-1"><ButtonLink href={`${at}/photos`} className="min-h-12 rounded-2xl"><Images size={20} aria-hidden />Add many photos</ButtonLink><ButtonLink href={`${at}/photos#rooms`} look="line" className="min-h-12 rounded-2xl"><Grip size={19} aria-hidden />Sort</ButtonLink></div></div>
            {loose > 0 && <Link href={`${at}/photos`} className="mb-3 flex min-h-14 items-center gap-3 rounded-2xl bg-warn-soft px-4 py-3 font-semibold"><span className="flex-1">{loose === 1 ? 'One photo has' : `${loose} photos have`} no room yet</span><ArrowRight size={21} aria-hidden /></Link>}
            <ul className="grid grid-cols-2 gap-3 md:grid-cols-3 xl:grid-cols-4">{rooms.map((one) => <li key={one.id}><Link href={`${at}/rooms/${one.id}`} className="group relative block h-44 overflow-hidden rounded-3xl bg-linear-to-b from-[#34587f] to-[#14263f] text-white outline-offset-3 sm:h-52">
                {one.photo ? <img src={photoAt(one.photo, true)} alt="" loading="lazy" className="absolute inset-0 size-full object-cover transition duration-500 group-hover:scale-104" /> : <Camera size={42} aria-hidden className="absolute top-2/5 left-1/2 -translate-1/2 opacity-60" />}
                <span aria-hidden className="absolute inset-x-0 bottom-0 h-3/4 bg-linear-to-t from-[#0b1220]/90 to-transparent" />
                {one.done === 100 ? <span role="img" aria-label="Done" className="absolute top-3 right-3 grid size-8 place-items-center rounded-pill bg-good text-white"><Check size={19} aria-hidden /></span> : null}
                {one.things > 0 && <span className="absolute top-3 left-3 inline-flex items-center gap-1 rounded-pill bg-white px-2.5 py-1 text-sm font-semibold text-ink"><Plug size={14} aria-hidden />{one.things}<span className="sr-only"> things</span></span>}
                <span className="absolute inset-x-3.5 bottom-3"><strong className="block truncate text-lg leading-tight font-bold">{one.title}</strong><span className="block truncate text-sm text-white/90">{one.done === 100 ? (one.area ? `${one.area} m²` : 'Done') : `Add ${one.missing[0]}`}</span></span>
            </Link></li>)}
                <li><button type="button" onClick={() => setAdding(true)} className="grid h-44 w-full place-items-center rounded-3xl border-2 border-dashed border-line-strong bg-surface font-semibold text-action-dark hover:border-action sm:h-52"><span><Plus size={34} aria-hidden className="mx-auto mb-1" />Add a room</span></button></li>
            </ul>

            <h2 className="mt-8 mb-3 text-2xl font-bold">Use it</h2>
            <Share at={at} canSort={canSort} rooms={rooms} listing={home.listing} {...{ helpers, helps, draft, shots, canSell, isSeller }} />
            {!gift && <MyAgent at={at} agent={agent} />}

            <h2 className="mt-8 mb-3 text-2xl font-bold">The home <span className="text-base font-normal text-ink-soft">saves by itself</span></h2>
            <div className="grid items-start gap-3 lg:grid-cols-2">
                {part('size', 'Size', [about.house_m2 && `House ${formatNumber(about.house_m2)} m²`, home.facts.land_m2 && `Land ${formatNumber(home.facts.land_m2)} m²`].filter(Boolean).join(', '), <><div className="grid grid-cols-3 gap-3"><Box at={at} name="beds" label="Bedrooms" value={home.facts.beds} isNumber /><Box at={at} name="baths" label="Bathrooms" value={home.facts.baths} isNumber /><Box at={at} name="cars" label="Cars" value={home.facts.cars} isNumber /></div><div className="grid grid-cols-2 gap-3"><Box at={at} name="house_m2" label="House, m²" value={about.house_m2} isNumber /><Box at={at} name="land_m2" label="Land, m²" value={home.facts.land_m2} isNumber /></div><Box at={at} name="garden" label="Garden" value={about.garden} most={200} placeholder="Such as lawn, natives, drip watering" /></>)}
                {part('power', 'Hot water and power', about.hot_water ?? '', <><Pick label="Hot water" options={choices.hot_water} value={about.hot_water} onChange={(hot_water) => save(at, { hot_water })} /><Box at={at} name="hot_water_count" label="How many units" value={about.hot_water_count} isNumber /><Box at={at} name="solar" label="Solar" value={about.solar} most={100} placeholder="Such as 6.6 kW, 20 panels" /><Box at={at} name="electricity" label="Electricity" value={about.electricity} most={300} placeholder="Such as 3 phase, switchboard of 2019" /><Box at={at} name="gas" label="Gas" value={about.gas} most={300} /></>)}
                {part('features', 'Features', about.features.length || '', features.map((group) => <fieldset key={group.label}><legend className="font-semibold">{group.label}</legend><div className="mt-2 flex flex-wrap gap-2">{group.items.map((one) => { const on = about.features.includes(one); return <button key={one} type="button" aria-pressed={on} onClick={() => save(at, { features: on ? about.features.filter((two) => two !== one) : [...about.features, one] })} className={`min-h-11 rounded-pill px-4 ${on ? 'bg-action font-semibold text-white' : 'ring-1 ring-line-strong hover:bg-canvas'}`}>{one}</button>; })}</div></fieldset>))}
                {part('plan', 'My plan', plans[about.plan], <><div role="group" aria-label="My plan" className="grid grid-cols-3 gap-2">{Object.entries(plans).map(([key, label]) => <button key={key} type="button" aria-pressed={about.plan === key} onClick={() => save(at, { plan: key })} className={`min-h-13 rounded-2xl font-semibold ${about.plan === key ? 'bg-action text-white' : 'ring-1 ring-line-strong hover:bg-canvas'}`}>{label}</button>)}</div>
                    {about.plan !== 'keep' && <><div><p className="font-semibold">When?</p><div className="mt-2 flex flex-wrap gap-2">{Object.entries(whens).map(([key, label]) => <button key={key} type="button" aria-pressed={home.facts.sell_when === key} onClick={() => save(at, { sell_when: key })} className={`min-h-11 rounded-pill px-4 ${home.facts.sell_when === key ? 'bg-action font-semibold text-white' : 'ring-1 ring-line-strong hover:bg-canvas'}`}>{label}</button>)}</div></div><div className="grid grid-cols-2 gap-3"><Box at={at} name="price_from" label={about.plan === 'lease' ? 'Rent a week from, $' : 'Price from, $'} value={about.price_from} isNumber /><Box at={at} name="price_to" label="To, $" value={about.price_to} isNumber /></div><p className="text-ink-soft">Your own idea of it. We never say what a home is worth.</p></>}
                    </>)}
            </div>
            <p className="mt-6 text-center"><TextButton className="text-bad" onClick={() => setGoing(true)}>Delete this property</TextButton></p>
            <Dialog title="Add a room" open={adding} onClose={() => setAdding(false)}><AddRoom at={at} kinds={kinds} /></Dialog>
            <Dialog title="Delete this property?" open={going} onClose={() => setGoing(false)}><p>All rooms, photos and receipts of {home.address} go too. Nobody can bring them back.</p><div className="mt-5 grid grid-cols-2 gap-2.5"><Button look="line" onClick={() => setGoing(false)}>Keep it</Button><Button look="danger" onClick={() => router.delete(at, { onFinish: () => setGoing(false) })}>Delete</Button></div></Dialog>
        </>
    );
}

/** A field that saves itself when the person leaves it. */
function Box({ at, name, label, value, isNumber = false, most = 60, placeholder }: { at: string; name: string; label: string; value: string | number | null; isNumber?: boolean; most?: number; placeholder?: string }) {
    const first = value === null ? '' : String(value);
    const [typed, setTyped] = useState(first);
    const [error, setError] = useState<string>();
    const leave = () => { const clean = isNumber ? typed.replace(/\D/g, '') : typed.trim(); setError(undefined); if (clean !== first) save(at, { [name]: clean === '' ? null : clean }, (errors) => setError(errors[name])); };
    return <TextField label={label} maxLength={most} inputMode={isNumber ? 'numeric' : undefined} placeholder={placeholder} value={typed} onChange={(event) => setTyped(event.target.value)} onBlur={leave} error={error} />;
}

function AddRoom({ at, kinds }: { at: string; kinds: Kinds }) {
    return <KindPicker kinds={kinds} onPick={(kind, name) => router.post(`${at}/rooms`, { kind, name })} />;
}

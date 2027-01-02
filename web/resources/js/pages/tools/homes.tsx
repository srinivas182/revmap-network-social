import { Head, Link, router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { Button, ButtonLink } from '@/ui/button';
import { Dialog } from '@/ui/dialog';
import { SelectField, TextField } from '@/ui/field';
import { ArrowLeftRight, House, Plus } from '@/ui/icons';
import { ScoreRing } from '@/ui/mark-face';
import { PlaceBox } from '@/ui/place-box';
import { PlaceFields } from '@/ui/place-fields';
import { StreetField } from '@/ui/street-field';
import type { Place } from './check';

type Home = { at: string; card: Place; isHere: boolean; market: string | null; score: number | null; done: number; verdict: string | null; lookedAt: string | null };
type Props = { homes: Home[]; folders: { id: number; name: string }[]; own: { id: number; address: string; photo: string | null }[] };
type Found = { id: string; unit: string; street_number: string; street: string; suburb: string; state: string; postcode: string };
const shows: [string, string, (one: Home) => boolean][] = [['all', 'All', () => true], ['yes', 'I want it', (one) => one.verdict === 'yes'], ['looked', 'Looked at', (one) => one.done > 0], ['new', 'Not yet', (one) => one.done === 0], ['away', 'Not on SRE', (one) => !one.isHere && !one.card.isOwn]];

export default function MyHomes({ homes, folders, own }: Props) {
    const [adding, setAdding] = useState(false);
    const [show, setShow] = useState('all');
    const fits = shows.find(([key]) => key === show)?.[2] ?? (() => true);
    const seen = homes.filter(fits);
    return (
        <>
            <Head title="Property assessment" />
            <div className="flex flex-wrap items-end justify-between gap-3"><div><h1 className="text-3xl font-bold tracking-tight">Homes I look at</h1><p className="mt-1 text-ink-soft">Rate any home, on SRE or from anywhere else, and see which one fits you.</p></div>
                <div className="grid w-full grid-cols-2 gap-2.5 sm:flex sm:w-auto">{homes.length > 1 && <ButtonLink look="line" href="/compare" className="min-h-12 rounded-2xl"><ArrowLeftRight size={18} aria-hidden />Compare</ButtonLink>}<Button className={`min-h-12 rounded-2xl ${homes.length > 1 ? '' : 'col-span-2'}`} onClick={() => setAdding(true)}><Plus size={20} aria-hidden />Add any home</Button></div></div>
            {homes.length > 3 && <div role="group" aria-label="Show" className="mt-4 flex flex-wrap gap-2">{shows.filter(([, , one]) => homes.some(one)).map(([key, label]) => <button key={key} type="button" aria-pressed={show === key} onClick={() => setShow(key)} className={`min-h-11 shrink-0 rounded-pill px-4.5 font-semibold ${show === key ? 'bg-side text-white' : 'bg-surface ring-1 ring-line hover:bg-line'}`}>{label}</button>)}</div>}
            {homes.length > 0 && own.slice(0, 1).map((one) => <section key={one.id} className="mt-4 flex flex-wrap items-center gap-4 rounded-2xl bg-action-soft p-3.5 sm:px-5">{one.photo && <img src={one.photo} alt="" className="size-14 rounded-xl object-cover" />}<p className="min-w-0 flex-1 basis-56"><strong className="block">Is a new home better than yours?</strong><span className="text-ink-soft">Rate {one.address} too, and compare. Only you see it.</span></p><Button look="line" className="max-sm:w-full" onClick={() => router.post(`/my-homes/own/${one.id}`)}>Rate my own home</Button></section>)}
            {homes.length === 0 ? (
                <section className="mt-5 overflow-hidden rounded-3xl bg-linear-to-br from-[#1b3f6e] to-[#0b6cf0] px-6 py-12 text-center text-white"><House size={64} aria-hidden className="mx-auto opacity-80" /><h2 className="mt-4 text-2xl font-bold">Which home did you look at?</h2><p className="mx-auto mt-2 max-w-md text-white/90">Type its address, and rate it in about two minutes. It does not have to be on SRE.</p><Button look="line" className="mt-6 min-h-13 rounded-2xl border-0" onClick={() => setAdding(true)}><Plus size={20} aria-hidden />Add a home</Button></section>
            ) : <ul className="mt-5 grid gap-4 sm:grid-cols-2 xl:grid-cols-3 2xl:grid-cols-4">{seen.map((one) => <li key={one.at}><Tile {...one} /></li>)}</ul>}
            <Dialog title="Add any home" open={adding} onClose={() => setAdding(false)}>{adding && <Add folders={folders} />}</Dialog>
        </>
    );
}

function Tile({ at, card, isHere, score, done, verdict }: Home) {
    return (
        <Link href={`/home-check/${at}`} className="group relative block h-56 overflow-hidden rounded-3xl bg-linear-to-b from-[#1b3f6e] to-[#14263f] text-white shadow-sm outline-offset-3">
            {card.photos[0] ? <img src={card.photos[0]} alt="" loading="lazy" className="absolute inset-0 size-full object-cover transition duration-500 group-hover:scale-104" /> : <House size={70} aria-hidden className="absolute top-2/5 left-1/2 -translate-1/2 opacity-50" />}
            <span aria-hidden className="absolute inset-x-0 bottom-0 h-3/4 bg-linear-to-t from-[#0b1220]/90 to-transparent" />
            <span className="absolute top-3.5 left-3.5 rounded-pill bg-white px-3 py-1 text-sm font-semibold text-ink">{card.isOwn ? 'My own home' : isHere ? 'On SRE' : 'Not on SRE'}</span>
            {verdict === 'yes' && <span className="absolute top-3.5 right-3.5 rounded-pill bg-action px-3 py-1 text-sm font-semibold">I want it</span>}
            <span className="absolute right-24 bottom-4 left-4.5"><strong className="line-clamp-2 text-lg leading-tight font-bold">{card.address}</strong><span className="mt-0.5 block text-white/90">{done === 0 ? 'Press to look at it' : done < 10 ? 'Go on where you stopped' : card.price || `${done} things looked at`}</span></span>
            <span className="absolute right-3.5 bottom-3.5"><ScoreRing score={score} size={66} onPhoto /></span>
        </Link>
    );
}

function Add({ folders }: { folders: Props['folders'] }) {
    const [find, setFind] = useState('');
    const [byHand, setByHand] = useState(false);
    const form = useForm({ unit: '', street_number: '', street: '', suburb: '', state: '', postcode: '', link: '', folder: String(folders[0]?.id ?? ''), name: '' });
    const errors = form.errors as Record<string, string | undefined>;
    const picked = form.data.street !== '' && !byHand;
    return (
        <form className="space-y-4" onSubmit={(event) => { event.preventDefault(); form.post('/my-homes', { preserveScroll: true, onError: (wrong) => { if (['street', 'street_number', 'suburb', 'state', 'postcode'].some((one) => one in wrong)) setByHand(true); } }); }}>
            {picked ? <div className="flex items-center gap-3 rounded-2xl bg-good-soft px-4 py-3"><p className="min-w-0 flex-1 text-lg font-semibold">{form.data.unit && `${form.data.unit}/`}{form.data.street_number} {form.data.street}, {form.data.suburb} {form.data.state} {form.data.postcode}</p><button type="button" onClick={() => { form.setData((data) => ({ ...data, unit: '', street_number: '', street: '', suburb: '', state: '', postcode: '' })); }} className="min-h-11 font-semibold text-action-dark underline">Change</button></div>
                : !byHand && <><PlaceBox<Found> label="Address" placeholder="Such as 14 Station Street" value={find} onChange={setFind} address="/places/addresses" none="Not in our list. Type it in by hand." words={(one) => `${one.unit ? `${one.unit}/` : ''}${one.street_number} ${one.street}, ${one.suburb} ${one.state} ${one.postcode}`} onPick={(one) => { setFind(''); form.setData((data) => ({ ...data, unit: one.unit, street_number: one.street_number, street: one.street, suburb: one.suburb, state: one.state, postcode: one.postcode })); }} /><button type="button" onClick={() => setByHand(true)} className="min-h-11 font-medium text-action-dark underline">Type it in by hand</button></>}
            {byHand && <><div className="grid grid-cols-[5.5rem_5.5rem_1fr] gap-3"><TextField label="Unit" maxLength={20} value={form.data.unit} onChange={(event) => form.setData('unit', event.target.value)} /><TextField label="Number" required maxLength={20} value={form.data.street_number} onChange={(event) => form.setData('street_number', event.target.value)} error={errors.street_number} /><StreetField required value={form.data.street} suburb={form.data.suburb} onChange={(parts) => form.setData((was) => ({ ...was, ...parts }))} error={errors.street} /></div><PlaceFields required isNarrow value={form.data} onChange={(place) => form.setData((data) => ({ ...data, ...place }))} errors={errors} /></>}
            <TextField label="Link, where you saw it" type="url" maxLength={500} placeholder="https://" help="Only the link. We copy nothing from there." value={form.data.link} onChange={(event) => form.setData('link', event.target.value)} error={errors.link} />
            <SelectField label="Save it in" options={[...folders.map((one) => ({ value: String(one.id), label: one.name })), { value: '', label: 'A new folder' }]} value={form.data.folder} onChange={(event) => form.setData('folder', event.target.value)} error={errors.folder} />
            {form.data.folder === '' && <TextField label="Name of the folder" required maxLength={60} placeholder="Such as Weekend inspections" value={form.data.name} onChange={(event) => form.setData('name', event.target.value)} error={errors.name} />}
            <Button type="submit" className="min-h-13 w-full rounded-2xl" busy={form.processing} disabled={form.data.street === ''}>Start the quick look</Button>
            <p className="text-center text-ink-soft">10 questions from the street, about 2 minutes.</p>
        </form>
    );
}

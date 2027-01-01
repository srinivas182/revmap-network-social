import { Head, Link, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { Button } from '@/ui/button';
import { Dialog } from '@/ui/dialog';
import { SelectField, TextField } from '@/ui/field';
import { Camera, House, Lock, Plus, ShieldCheck, Sparkles } from '@/ui/icons';
import { PlaceBox } from '@/ui/place-box';
import { PlaceFields } from '@/ui/place-fields';
import { photoAt } from './parts';
import { DoneRing } from './pick';

type Home = { id: number; address: string; done: number; rooms: number; photos: number; front: string | null };
type Found = { id: string; unit: string; street_number: string; street: string; suburb: string; state: string; postcode: string };

export default function PropertyCards({ homes, kinds }: { homes: Home[]; kinds: string[] }) {
    const [adding, setAdding] = useState(false);
    return (
        <>
            <Head title="Property Card" />
            <div className="flex flex-wrap items-end justify-between gap-3"><div><h1 className="text-3xl font-bold tracking-tight">Property Card</h1><p className="mt-1 flex items-center gap-2 text-ink-soft"><Lock size={17} aria-hidden />Your own home, room by room. Only you see it.</p></div>{homes.length > 0 && <Button look="line" className="min-h-12 rounded-2xl max-sm:w-full" onClick={() => setAdding(true)}><Plus size={20} aria-hidden />Add a home</Button>}</div>
            {homes.length === 0 ? (
                <section className="mt-5 overflow-hidden rounded-3xl bg-linear-to-br from-[#1b3f6e] to-[#0b6cf0] px-6 py-10 text-center text-white sm:py-14"><House size={64} aria-hidden className="mx-auto opacity-80" /><h2 className="mt-4 text-2xl font-bold">Keep your home in photos</h2>
                    <ul className="mx-auto mt-6 grid max-w-3xl gap-3 text-left sm:grid-cols-3">{([[Camera, 'Walk and take photos', 'One photo of each room is a good start.'], [ShieldCheck, 'Ready when you need it', 'If something is lost or stolen, you can show what you had.'], [Sparkles, 'Sell without typing', 'One day it can become your listing.']] as const).map(([Sign, title, words]) => <li key={title} className="rounded-2xl bg-white/12 p-4"><Sign size={26} aria-hidden /><strong className="mt-2 block text-lg">{title}</strong><span className="text-white/90">{words}</span></li>)}</ul>
                    <Button look="line" className="mt-6 min-h-13 rounded-2xl border-0" onClick={() => setAdding(true)}><Plus size={20} aria-hidden />Add my home</Button></section>
            ) : <ul className="mt-5 grid gap-4 md:grid-cols-2">{homes.map((one) => <li key={one.id}><Link href={`/property-card/${one.id}`} className="group relative block h-64 overflow-hidden rounded-3xl bg-linear-to-b from-[#1b3f6e] to-[#14263f] text-white shadow-sm outline-offset-3">
                {one.front ? <img src={photoAt(one.front)} alt="" className="absolute inset-0 size-full object-cover transition duration-500 group-hover:scale-104" /> : <House size={70} aria-hidden className="absolute top-2/5 left-1/2 -translate-1/2 opacity-50" />}
                <span aria-hidden className="absolute inset-x-0 bottom-0 h-3/4 bg-linear-to-t from-[#0b1220]/90 to-transparent" />
                <span className="absolute right-28 bottom-5 left-5"><strong className="line-clamp-2 text-xl leading-tight font-bold">{one.address}</strong><span className="mt-1 block text-white/90">{one.rooms === 0 ? 'Press to start' : `${one.rooms} rooms, ${one.photos} ${one.photos === 1 ? 'photo' : 'photos'}`}</span></span>
                <span className="absolute right-4 bottom-4"><DoneRing done={one.done} size={76} /></span>
            </Link></li>)}</ul>}
            <Dialog title="Add my home" open={adding} onClose={() => setAdding(false)}>{adding && <Add kinds={kinds} />}</Dialog>
        </>
    );
}

function Add({ kinds }: { kinds: string[] }) {
    const [find, setFind] = useState('');
    const [byHand, setByHand] = useState(false);
    const form = useForm({ unit: '', street_number: '', street: '', suburb: '', state: '', postcode: '', category: kinds[0] ?? 'House', beds: '3', baths: '1', cars: '1' });
    const { data } = form;
    const errors = form.errors as Record<string, string | undefined>;
    const picked = data.street !== '' && !byHand;
    const empty = { unit: '', street_number: '', street: '', suburb: '', state: '', postcode: '' };
    return (
        <form noValidate className="space-y-4" onSubmit={(event) => { event.preventDefault(); form.post('/property-card', { preserveScroll: true, onError: (wrong) => { if (Object.keys(empty).some((one) => one in wrong)) setByHand(true); } }); }}>
            {picked ? <div className="flex items-center gap-3 rounded-2xl bg-good-soft px-4 py-3"><p className="min-w-0 flex-1 text-lg font-semibold">{data.unit && `${data.unit}/`}{data.street_number} {data.street}, {data.suburb} {data.state} {data.postcode}</p><button type="button" onClick={() => form.setData((was) => ({ ...was, ...empty }))} className="min-h-11 font-semibold text-action-dark underline">Change</button></div>
                : !byHand && <><PlaceBox<Found> label="Address" placeholder="Such as 14 Station Street" value={find} onChange={setFind} address="/places/addresses" none="Not in our list. Type it in by hand." words={(one) => `${one.unit ? `${one.unit}/` : ''}${one.street_number} ${one.street}, ${one.suburb} ${one.state} ${one.postcode}`} onPick={(one) => { setFind(''); form.setData((was) => ({ ...was, unit: one.unit, street_number: one.street_number, street: one.street, suburb: one.suburb, state: one.state, postcode: one.postcode })); }} /><button type="button" onClick={() => setByHand(true)} className="min-h-11 font-medium text-action-dark underline">Type it in by hand</button></>}
            {byHand && <><div className="grid grid-cols-[5.5rem_5.5rem_1fr] gap-3"><TextField label="Unit" maxLength={20} value={data.unit} onChange={(event) => form.setData('unit', event.target.value)} error={errors.unit} /><TextField label="Number" required maxLength={20} value={data.street_number} onChange={(event) => form.setData('street_number', event.target.value)} error={errors.street_number} /><TextField label="Street" required maxLength={80} value={data.street} onChange={(event) => form.setData('street', event.target.value)} error={errors.street} /></div><PlaceFields required isNarrow value={data} onChange={(place) => form.setData((was) => ({ ...was, ...place }))} errors={errors} /></>}
            <SelectField label="Type" options={kinds.map((one) => ({ value: one, label: one }))} value={data.category} onChange={(event) => form.setData('category', event.target.value)} error={errors.category} />
            <div className="grid grid-cols-3 gap-3">{(['beds', 'baths', 'cars'] as const).map((key) => <TextField key={key} label={{ beds: 'Bedrooms', baths: 'Bathrooms', cars: 'Cars' }[key]} inputMode="numeric" maxLength={2} value={data[key]} onChange={(event) => form.setData(key, event.target.value.replace(/\D/g, ''))} error={errors[key]} />)}</div>
            <Button type="submit" className="min-h-13 w-full rounded-2xl" busy={form.processing} disabled={data.street === ''}>Make my card</Button>
            <p className="text-center text-ink-soft">The rooms are there at once. Then you add photos.</p>
        </form>
    );
}

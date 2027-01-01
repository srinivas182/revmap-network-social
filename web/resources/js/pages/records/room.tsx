import { Head, Link, router } from '@inertiajs/react';
import { useRef, useState, type MouseEvent } from 'react';
import { Button } from '@/ui/button';
import { Dialog } from '@/ui/dialog';
import { SelectField, TextField } from '@/ui/field';
import { Fold } from '@/ui/fold';
import { ArrowLeft, ArrowRight, Camera, Check, Copy, Lock, Plug, Plus, Trash2, X } from '@/ui/icons';
import { TextArea } from '@/ui/text-area';
import { TextButton } from '@/ui/text-button';
import { say } from '@/ui/toast';
import { addPhoto, ask, photoAt, save, type Choices, type Photo, type Thing } from './parts';
import { DoneRing, Pick } from './pick';
import { KeepIt } from './news';
import { ThingForm } from './thing';

type Facts = { kind: string; name: string | null; long_m: number | null; wide_m: number | null; area_m2: number | null; ceiling_m: number | null; floor: string | null; walls: string | null; ceiling: string | null; bench: string | null; heating: string | null; window_type: string | null; window_cover: string | null; window_size: string | null; window_locks: boolean | null; storage: string | null; extras: { name: string; value: string }[]; notes: string | null };
type Props = { home: { id: number; address: string }; room: { id: number; title: string; area: number | null; done: number; missing: string[]; changedBy: string | null; before: Record<string, string | number | null> } & Facts; photos: Photo[]; things: Thing[]; before: number | null; next: number | null; kinds: string[]; choices: Choices; hasBench: boolean };
export type Open = { thing: Thing | null; photo: number | null; x: number | null; y: number | null };

const fieldNames: Record<string, string> = { long_m: 'how long', wide_m: 'how wide', ceiling_m: 'the ceiling height', floor: 'the floor', walls: 'the walls', bench: 'the benchtop' };

/** Another room is another page, so nothing of the last one stays in the boxes. */
export default function RoomPage(props: Props) { return <TheRoom key={props.room.id} {...props} />; }

function TheRoom({ home, room, photos, things, before, next, kinds, choices, hasBench }: Props) {
    const [facts, setFacts] = useState<Facts>(room);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [shown, setShown] = useState(0);
    const [open, setOpen] = useState<Open | null>(null);
    const [placing, setPlacing] = useState(false);
    const [more, setMore] = useState(false);
    const [going, setGoing] = useState(false);
    const [busy, setBusy] = useState(0);
    const file = useRef<HTMLInputElement>(null);
    const card = `/property-card/${home.id}`;
    const at = `${card}/rooms/${room.id}`;
    const photo = photos[Math.min(shown, photos.length - 1)];
    const pins = things.filter((one) => photo && one.photo_id === photo.id && one.spot_x !== null && one.spot_y !== null);
    const put = (some: Partial<Facts>) => { setFacts((was) => ({ ...was, ...some })); setErrors({}); save(at, some, setErrors); };
    const took = async (files: FileList | null) => {
        const all = Array.from(files ?? []).slice(0, 12);
        for (let left = all.length; left > 0; left--) { setBusy(left); const one = all[all.length - left]; const answer = one ? await addPhoto(home.id, one, room.id) : ''; if (typeof answer === 'string' && answer) { say(answer, 'bad'); break; } }
        setBusy(0);
        router.reload({ onSuccess: () => setShown(photos.length) });
    };
    const drop = async () => { if (!photo) return; await ask(`/property-card/photos/${photo.key}`, 'DELETE'); setShown(0); router.reload(); };
    const press = (event: MouseEvent<HTMLElement>) => { if (!photo || !placing) return; const box = event.currentTarget.getBoundingClientRect(); setPlacing(false); setOpen({ thing: null, photo: photo.id, x: Math.round(((event.clientX - box.left) / box.width) * 100), y: Math.round(((event.clientY - box.top) / box.height) * 100) }); };
    return (
        <div className="mx-auto max-w-6xl">
            <Head title={room.title} />
            <div className="mb-2 flex items-center justify-between gap-3"><Link href={card} className="inline-flex min-h-11 min-w-0 items-center gap-2 font-medium text-action-dark hover:underline"><ArrowLeft size={18} aria-hidden className="shrink-0" /><span className="truncate">{home.address}</span></Link><span className="flex shrink-0 items-center gap-1.5 text-ink-soft"><Lock size={15} aria-hidden />Only you</span></div>
            <div className="grid items-start gap-5 lg:grid-cols-[1.35fr_1fr]">
                <div className="min-w-0 space-y-4 lg:sticky lg:top-20">
                    <section aria-label="Photos" className="relative aspect-4/3 overflow-hidden rounded-3xl bg-linear-to-br from-[#1b3f6e] to-[#0b6cf0] text-white">
                        {photo ? <img src={photoAt(photo.key)} alt={`${room.title}, number ${shown + 1}`} className="absolute inset-0 size-full object-cover" /> : <button type="button" onClick={() => file.current?.click()} className="absolute inset-0 grid place-content-center justify-items-center gap-2 text-xl font-bold"><Camera size={64} aria-hidden />Take a photo of this room<span className="text-base font-normal text-white/90">Stand in a corner, so most of it is in the photo.</span></button>}
                        {photo && <><span aria-hidden className="pointer-events-none absolute inset-0 bg-linear-to-t from-[#0b1220]/75 via-transparent to-[#0b1220]/35" />
                            {placing && <button type="button" onClick={press} className="absolute inset-0 z-1 cursor-crosshair bg-[#0b1220]/30" aria-label="Press on the thing in the photo" />}
                            {pins.map((one) => <button key={one.id} type="button" onClick={() => setOpen({ thing: one, photo: one.photo_id, x: one.spot_x, y: one.spot_y })} aria-label={one.name} className="group absolute grid size-11 -translate-1/2 place-items-center" style={{ left: `${Math.min(95, Math.max(5, one.spot_x ?? 50))}%`, top: `${Math.min(94, Math.max(6, one.spot_y ?? 50))}%` }}><span className="grid size-8 place-items-center rounded-pill bg-action shadow-lg ring-3 ring-white transition group-hover:scale-115"><Plug size={16} aria-hidden /></span><span className="pointer-events-none absolute top-full max-w-32 truncate rounded-pill bg-white px-2 py-0.5 text-xs font-bold text-ink shadow max-sm:hidden">{one.name}</span></button>)}
                            <button type="button" onClick={() => void drop()} aria-label="Remove this photo" className="absolute top-3 right-3 z-2 grid size-11 place-items-center rounded-pill bg-[#0b1220]/65"><Trash2 size={19} aria-hidden /></button>
                            {placing && <p role="status" className="absolute top-3 left-3 z-2 rounded-pill bg-white px-4 py-2 font-semibold text-ink">Press on it in the photo</p>}</>}
                        <div className="pointer-events-none absolute inset-x-5 bottom-4 z-2 flex items-end justify-between gap-3"><div className="min-w-0">{photo?.by && !photo.isNew && <p className="text-sm font-semibold">Photo by {photo.by}</p>}<h1 className="truncate text-3xl font-bold drop-shadow">{room.title}</h1></div><DoneRing done={room.done} size={64} /></div>
                    </section>
                    {photo?.isNew && <KeepIt card={home.id} by={photo.by} what="photo" id={photo.id} words={`This photo is from ${photo.by ?? 'your helper'}`} />}
                    <div className="flex gap-2.5 overflow-x-auto p-1 [scrollbar-width:none]">{photos.map((one, index) => <button key={one.key} type="button" aria-label={`Photo ${index + 1}`} aria-pressed={index === shown} onClick={() => setShown(index)} className={`h-16 w-22 shrink-0 overflow-hidden rounded-xl ${index === shown ? 'ring-3 ring-action' : ''}`}><img src={photoAt(one.key, true)} alt="" className="size-full object-cover" /></button>)}
                        <button type="button" disabled={busy > 0} onClick={() => file.current?.click()} className="inline-flex h-16 shrink-0 items-center gap-2 rounded-xl border-2 border-dashed border-line-strong px-4 font-semibold text-action-dark"><Camera size={21} aria-hidden />{busy > 0 ? `Sending, ${busy} to go` : 'Add photos'}</button>
                        <input ref={file} type="file" accept="image/*" multiple aria-label="Photos of this room" className="sr-only" tabIndex={-1} onChange={(event) => { void took(event.target.files); event.target.value = ''; }} /></div>
                </div>

                <div className="min-w-0 space-y-4">
                    <section className="rounded-3xl bg-surface p-4.5 shadow-sm ring-1 ring-line sm:p-5"><h2 className="text-xl font-bold">How big is it?</h2>{room.changedBy !== null && <div className="mt-2"><KeepIt card={home.id} by={room.changedBy} what="room" id={room.id} words={`${room.changedBy || 'Your helper'} changed: ${Object.keys(room.before).map((key) => fieldNames[key] ?? key).join(', ')}`} /></div>}<Size facts={facts} put={put} errors={errors} /></section>
                    <section className="grid gap-5 rounded-3xl bg-surface p-4.5 shadow-sm ring-1 ring-line sm:p-5"><Pick isSurface label="Floor" options={choices.floor} value={facts.floor} onChange={(floor) => put({ floor })} /><Pick isSurface label="Walls" options={choices.walls} value={facts.walls} onChange={(walls) => put({ walls })} />{hasBench && <Pick isSurface label="Benchtop" options={choices.bench} value={facts.bench} onChange={(bench) => put({ bench })} />}</section>
                    <section className="rounded-3xl bg-surface p-4.5 shadow-sm ring-1 ring-line sm:p-5"><div className="flex items-center justify-between gap-3"><h2 className="text-xl font-bold">What is in it?</h2>{photo && <TextButton onClick={() => { setPlacing(true); window.scrollTo({ top: 0, behavior: 'smooth' }); }}>Show it on the photo</TextButton>}</div>
                        {things.length > 0 && <ul className="mt-2">{things.map((one) => <li key={one.id}><button type="button" onClick={() => setOpen({ thing: one, photo: one.photo_id, x: one.spot_x, y: one.spot_y })} className="flex min-h-15 w-full items-center gap-3 border-t border-line py-2 text-left hover:text-action-dark"><span aria-hidden className="grid size-10 shrink-0 place-items-center rounded-pill bg-action-soft text-action-dark"><Plug size={19} /></span><span className="min-w-0 flex-1"><strong className="block truncate">{one.name}</strong><span className="block truncate text-ink-soft">{[one.brand, one.model].filter(Boolean).join(' ') || 'Add brand and model'}</span></span><span className="shrink-0 text-sm text-ink-soft">{one.stays ? 'Stays' : 'Goes with me'}</span></button>{one.isNew && <div className="pb-3"><KeepIt card={home.id} by={one.by} what="thing" id={one.id} /></div>}</li>)}</ul>}
                        <Button look="line" className="mt-3 min-h-12 w-full rounded-2xl" onClick={() => setOpen({ thing: null, photo: null, x: null, y: null })}><Plus size={19} aria-hidden />Add an appliance or anything else</Button></section>
                    <Fold title="More about this room" side={<span className="text-ink-soft max-sm:hidden">Windows, heating, storage</span>} open={more} onToggle={() => setMore(!more)}><div className="grid gap-5 py-4">
                        <Pick label="Heating and cooling" options={choices.heating} value={facts.heating} onChange={(heating) => put({ heating })} /><Pick label="Windows" options={choices.window_type} value={facts.window_type} onChange={(window_type) => put({ window_type })} /><Pick label="On the windows" options={choices.window_cover} value={facts.window_cover} onChange={(window_cover) => put({ window_cover })} />
                        <fieldset><legend className="font-semibold">Locks on the windows</legend><div className="mt-2 flex gap-2">{([[true, 'Yes'], [false, 'No']] as const).map(([value, label]) => <button key={label} type="button" aria-pressed={facts.window_locks === value} onClick={() => put({ window_locks: facts.window_locks === value ? null : value })} className={`min-h-11 rounded-pill px-6 font-medium ${facts.window_locks === value ? 'bg-action text-white' : 'ring-1 ring-line-strong hover:bg-canvas'}`}>{label}</button>)}</div></fieldset>
                        <Line label="Size of the windows" value={facts.window_size} placeholder="Such as 1.8 by 2.1 m" onSave={(window_size) => put({ window_size })} /><Pick isSurface label="Ceiling" options={choices.ceiling} value={facts.ceiling} onChange={(ceiling) => put({ ceiling })} /><Line label="Storage" most={200} value={facts.storage} placeholder="Such as built-in robe, 2.4 m" onSave={(storage) => put({ storage })} />
                        <Extras value={facts.extras} onSave={(extras) => put({ extras })} /><Notes value={facts.notes} onSave={(notes) => put({ notes })} />
                        <div className="grid gap-4 border-t border-line pt-4 sm:grid-cols-2"><SelectField label="Kind of room" options={[...new Set([facts.kind, ...kinds])].map((one) => ({ value: one, label: one }))} value={facts.kind} onChange={(event) => put({ kind: event.target.value })} /><Line label="Its name" most={40} value={facts.name} placeholder={facts.kind} onSave={(name) => put({ name })} /></div>
                        <div className="grid grid-cols-2 gap-2.5"><Button look="line" onClick={() => router.post(`${at}/copy`)}><Copy size={18} aria-hidden />Copy room</Button><Button look="line" className="text-bad" onClick={() => setGoing(true)}><Trash2 size={18} aria-hidden />Remove</Button></div>
                    </div></Fold>
                </div>
            </div>
            <nav aria-label="Rooms" className="mt-5 grid grid-cols-[auto_1fr] gap-2.5">{before !== null ? <Link href={`${card}/rooms/${before}`} aria-label="The room before" className="grid size-14 place-items-center rounded-2xl bg-surface ring-1 ring-line-strong hover:bg-canvas"><ArrowLeft size={22} aria-hidden /></Link> : <span />}<Link href={next !== null ? `${card}/rooms/${next}` : card} className="inline-flex min-h-14 items-center justify-center gap-2 rounded-2xl bg-action text-lg font-semibold text-white hover:bg-action-dark">{next !== null ? <>Next room<ArrowRight size={21} aria-hidden /></> : <>All rooms<Check size={21} aria-hidden /></>}</Link></nav>
            <p className="mt-2 text-center text-ink-soft">Everything saves by itself.</p>
            <Dialog title={open?.thing ? open.thing.name : 'What is it?'} open={open !== null} onClose={() => setOpen(null)}>{open && <ThingForm key={open.thing?.id ?? 'new'} card={home.id} room={room.id} open={open} choices={choices} done={() => setOpen(null)} />}</Dialog>
            <Dialog title={`Remove ${room.title}?`} open={going} onClose={() => setGoing(false)}><p>Its photos go too. What stands in it stays in your card.</p><div className="mt-5 grid grid-cols-2 gap-2.5"><Button look="line" onClick={() => setGoing(false)}>Keep it</Button><Button look="danger" onClick={() => router.delete(at)}>Remove</Button></div></Dialog>
        </div>
    );
}

/** The room from above, in its real shape, so a wrong number shows at once. */
function Size({ facts, put, errors }: { facts: Facts; put: (some: Partial<Facts>) => void; errors: Record<string, string> }) {
    const { long_m: long, wide_m: wide } = facts;
    const most = Math.max(long ?? 0, wide ?? 0);
    const area = facts.area_m2 ?? (long && wide ? Math.round(long * wide * 10) / 10 : null);
    const box = (key: 'long_m' | 'wide_m' | 'ceiling_m' | 'area_m2', label: string) => <Metres label={label} value={facts[key]} error={errors[key]} onSave={(value) => put({ [key]: value })} />;
    return (
        <><div className="mt-3 grid grid-cols-[8.5rem_1fr] items-center gap-4"><div aria-hidden className="grid size-34 place-items-center rounded-2xl bg-canvas" style={{ backgroundImage: 'linear-gradient(var(--color-line) 1px,transparent 1px),linear-gradient(90deg,var(--color-line) 1px,transparent 1px)', backgroundSize: '17px 17px' }}><div className="grid place-items-center border-3 border-action bg-action-soft text-center font-bold text-action-dark transition-all duration-500" style={{ width: long && wide ? Math.max(30, (long / most) * 116) : 90, height: long && wide ? Math.max(30, (wide / most) * 116) : 70, borderStyle: long && wide ? 'solid' : 'dashed' }}>{area ? `${area} m²` : '?'}</div></div>
            <div className="grid grid-cols-2 gap-x-3 gap-y-2">{box('long_m', 'Long, m')}{box('wide_m', 'Wide, m')}{box('ceiling_m', 'Ceiling, m')}{box('area_m2', 'Area, m²')}</div></div></>
    );
}

function Metres({ label, value, error, onSave }: { label: string; value: number | null; error?: string; onSave: (value: number | null) => void }) {
    const [typed, setTyped] = useState(value === null ? '' : String(value));
    return <TextField label={label} inputMode="decimal" maxLength={7} value={typed} error={error} onChange={(event) => setTyped(event.target.value.replace(',', '.').replace(/[^\d.]/g, ''))} onBlur={() => { const now = typed === '' || Number.isNaN(Number(typed)) ? null : Number(typed); if (now !== value) onSave(now); }} />;
}

function Line({ label, value, onSave, placeholder, most = 60 }: { label: string; value: string | null; onSave: (value: string | null) => void; placeholder?: string; most?: number }) {
    const [typed, setTyped] = useState(value ?? '');
    return <TextField label={label} maxLength={most} placeholder={placeholder} value={typed} onChange={(event) => setTyped(event.target.value)} onBlur={() => { if ((typed.trim() || null) !== value) onSave(typed.trim() || null); }} />;
}

function Notes({ value, onSave }: { value: string | null; onSave: (value: string | null) => void }) {
    const [typed, setTyped] = useState(value ?? '');
    return <TextArea label="Notes" rows={3} maxLength={1000} value={typed} onChange={(event) => setTyped(event.target.value)} onBlur={() => { if ((typed.trim() || null) !== value) onSave(typed.trim() || null); }} />;
}

/** Lines of their own, such as "Skirting" and "Oak, 120 mm". */
function Extras({ value, onSave }: { value: Facts['extras']; onSave: (value: Facts['extras']) => void }) {
    const [name, setName] = useState('');
    const [what, setWhat] = useState('');
    const add = () => { if (!name.trim() || !what.trim()) return; onSave([...value, { name: name.trim(), value: what.trim() }]); setName(''); setWhat(''); };
    return (
        <fieldset><legend className="font-semibold">Anything else</legend>
            {value.length > 0 && <ul className="mt-1">{value.map((one, index) => <li key={`${one.name}${index}`} className="flex min-h-12 items-center gap-3 border-t border-line"><span className="min-w-0 flex-1"><strong>{one.name}:</strong> {one.value}</span><button type="button" aria-label={`Remove ${one.name}`} onClick={() => onSave(value.filter((_, at) => at !== index))} className="grid size-11 place-items-center text-ink-soft hover:text-bad"><X size={19} aria-hidden /></button></li>)}</ul>}
            <div className="mt-2 grid grid-cols-[1fr_1.4fr] gap-2.5"><TextField label="What" maxLength={40} placeholder="Skirting" value={name} onChange={(event) => setName(event.target.value)} /><TextField label="Details" maxLength={120} placeholder="Oak, 120 mm" value={what} onChange={(event) => setWhat(event.target.value)} onKeyDown={(event) => { if (event.key === 'Enter') add(); }} /></div><Button look="line" className="mt-2.5" disabled={!name.trim() || !what.trim() || value.length >= 20} onClick={add}><Plus size={18} aria-hidden />Add line</Button>
        </fieldset>
    );
}

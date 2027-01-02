import { router, useForm } from '@inertiajs/react';
import { useRef, useState } from 'react';
import { newKey } from '@/lib/waiting-list';
import { formatDateTime } from '@/lib/format';
import { Button, ButtonLink } from '@/ui/button';
import { Dialog } from '@/ui/dialog';
import { TextField } from '@/ui/field';
import { Camera, Check, ImagePlus, Plug, Plus, Sparkles, X } from '@/ui/icons';
import { SiteShell, wide } from '@/ui/public/site-shell';
import { say } from '@/ui/toast';
import { KindPicker } from './kinds';
import { ask, save, sendMany, sortMany, type Choices, type Kinds } from './parts';
import { Pick } from './pick';

type Room = { id: number; title: string; long_m: number | null; wide_m: number | null; ceiling_m: number | null; floor: string | null; walls: string | null; bench: string | null; hasBench: boolean; photos: string[]; things: { id: number; name: string; brand: string | null; model: string | null }[] };
type Props = { home: string; token: string; owner: string; name: string; endsAt: string; rooms: Room[]; choices: Pick_; whole: boolean; canSort: boolean; kinds: Kinds; loose: string[]; front: string[] } | { home: null };
type Pick_ = Omit<Choices, 'ceiling' | 'heating' | 'window_type' | 'window_cover' | 'hot_water'>;

/** For someone with a link and no account: big rooms, big camera buttons, and nothing of the owner. */
export default function HelperPage(props: Props) {
    if (props.home === null) return <SiteShell title="This link has ended"><div className={`${wide} py-14 text-center`}><h1 className="text-3xl font-bold">This link has ended</h1><p className="mx-auto mt-3 max-w-lg text-lg text-ink-soft">What you added is safe with the owner. Ask them for a new link.</p><div className="mt-6 flex justify-center"><ButtonLink href="/">Go to the front page</ButtonLink></div></div></SiteShell>;
    const { home, token, owner, name, endsAt, rooms, choices, whole } = props;
    return (
        <SiteShell title={`Help ${owner} with ${home}`}><div className="bg-canvas"><div className="mx-auto max-w-3xl px-4 py-6 lg:py-10">
            <p className="font-semibold text-action-dark">Hi {name}</p><h1 className="text-3xl leading-tight font-bold">{home}</h1><p className="mt-2 text-lg text-ink-soft">{owner} asks you to add photos and sizes. Everything saves by itself. Only {owner} sees it. The link works until {formatDateTime(endsAt)}.</p>
            {whole && <Many {...props} at={`/property-card/help/${token}`} />}
            <ul className="mt-5 space-y-4">{rooms.map((one) => <li key={one.id}><One room={one} at={`/property-card/help/${token}`} choices={choices} /></li>)}</ul>
        </div></div></SiteShell>
    );
}

/** A photographer sends the whole home at once, and says which room only where it is not clear. */
function Many({ at, rooms, kinds, loose, front, canSort }: { at: string; rooms: Room[]; kinds: Kinds; loose: string[]; front: string[]; canSort: boolean }) {
    const file = useRef<HTMLInputElement>(null);
    const [busy, setBusy] = useState<string | null>(null);
    const [choosing, setChoosing] = useState<string | null>(null);
    const quiet = { preserveScroll: true, preserveState: true } as const;
    const add = async (files: FileList | null) => {
        const all = Array.from(files ?? []).slice(0, 100);
        if (all.length === 0) return;
        const sent = await sendMany(`${at}/photos`, all, {}, setBusy);
        if (sent.problem) say(sent.problem, 'bad');
        if (canSort && sent.keys.length > 0) await sortMany(`${at}/sort`, sent.keys, setBusy);
        setBusy(null);
        router.reload();
    };
    const put = (key: string, data: Record<string, string>) => router.put(`${at}/photos/${key}`, data, { ...quiet, onSuccess: () => setChoosing(null) });
    const row = (keys: string[], place: 'loose' | 'front') => <ul className="mt-3 grid grid-cols-2 gap-2.5 sm:grid-cols-3">{keys.map((key) => <li key={key} className="overflow-hidden rounded-2xl ring-1 ring-line"><img src={`${at}/photos/${key}`} alt="Added by you" className="h-32 w-full object-cover" /><label className="block p-2"><span className="sr-only">Room of this photo</span><select value={place} onChange={(event) => (event.target.value === 'new' ? setChoosing(key) : put(key, { to: event.target.value }))} className="min-h-11 w-full rounded-control border border-line-strong bg-surface px-2.5 font-medium"><option value="loose">Which room?</option><option value="front">Front of the home</option>{rooms.map((one) => <option key={one.id} value={one.id}>{one.title}</option>)}<option value="new">Another room…</option></select></label></li>)}</ul>;
    return (
        <section className="mt-5 rounded-3xl bg-surface p-4.5 shadow-sm ring-1 ring-line sm:p-6">
            <button type="button" disabled={busy !== null} onClick={() => file.current?.click()} className="flex min-h-18 w-full items-center justify-center gap-3 rounded-2xl bg-action px-4 text-lg font-semibold text-white hover:bg-action-dark disabled:opacity-70"><ImagePlus size={27} aria-hidden /><span aria-live="polite">{busy ?? 'Add all photos at once'}</span></button>
            <input ref={file} type="file" accept="image/*" multiple aria-label="All photos of the home" className="sr-only" tabIndex={-1} onChange={(event) => { void add(event.target.files); event.target.value = ''; }} />
            <p className="mt-2.5 flex items-start gap-2 text-ink-soft">{canSort ? <><Sparkles size={18} aria-hidden className="mt-0.5 shrink-0 text-action" />AI puts them into the rooms. It sees the photos only. Please check them below.</> : 'Then choose the room of each one.'}</p>
            {loose.length > 0 && <><h2 className="mt-4 text-xl font-bold">Which room is it?</h2>{row(loose, 'loose')}</>}
            {front.length > 0 && <><h2 className="mt-4 text-xl font-bold">Front of the home</h2>{row(front, 'front')}</>}
            <Button look="line" className="mt-4 min-h-12 w-full rounded-2xl" onClick={() => setChoosing('')}><Plus size={19} aria-hidden />Add a room</Button>
            <Dialog title="Which room is it?" open={choosing !== null} onClose={() => setChoosing(null)}>{choosing !== null && <KindPicker kinds={kinds} onPick={(kind, name) => (choosing === '' ? router.post(`${at}/rooms`, { kind, name }, { ...quiet, onSuccess: () => setChoosing(null) }) : put(choosing, { to: 'new', kind: name ?? kind }))} />}</Dialog>
        </section>
    );
}

function One({ room, at, choices }: { room: Room; at: string; choices: Pick_ }) {
    const file = useRef<HTMLInputElement>(null);
    const [left, setLeft] = useState(0);
    const [more, setMore] = useState(false);
    const [adding, setAdding] = useState(false);
    const took = async (files: FileList | null) => {
        const all = Array.from(files ?? []).slice(0, 40);
        for (const [index, one] of all.entries()) {
            setLeft(all.length - index);
            const form = new FormData();
            form.append('key', newKey()); form.append('room', String(room.id)); form.append('photo', one);
            const answer = await ask(`${at}/photos`, 'POST', form);
            if (typeof answer === 'string') { say(answer, 'bad'); break; }
        }
        setLeft(0);
        router.reload();
    };
    const put = (some: Record<string, unknown>) => save(`${at}/rooms/${room.id}`, some, (errors) => say(Object.values(errors)[0] ?? 'Please check this.', 'bad'));
    return (
        <section className="rounded-3xl bg-surface p-4.5 shadow-sm ring-1 ring-line sm:p-6">
            <div className="flex items-center justify-between gap-3"><h2 className="text-2xl font-bold">{room.title}</h2>{room.photos.length > 0 && <span className="inline-flex items-center gap-1.5 font-semibold text-good"><Check size={19} aria-hidden />{room.photos.length} {room.photos.length === 1 ? 'photo' : 'photos'}</span>}</div>
            {room.photos.length > 0 && <ul className="mt-3 grid grid-cols-3 gap-2 sm:grid-cols-4">{room.photos.map((key) => <li key={key} className="relative"><img src={`${at}/photos/${key}`} alt="Added by you" className="h-24 w-full rounded-xl object-cover" /><button type="button" aria-label="Remove this photo" onClick={() => void ask(`${at}/photos/${key}`, 'DELETE').then(() => router.reload())} className="absolute top-0 right-0 grid size-11 place-items-center"><span className="grid size-7 place-items-center rounded-pill bg-[#0b1220]/75 text-white"><X size={16} aria-hidden /></span></button></li>)}</ul>}
            <button type="button" disabled={left > 0} onClick={() => file.current?.click()} className="mt-3 flex min-h-16 w-full items-center justify-center gap-3 rounded-2xl bg-action text-lg font-semibold text-white hover:bg-action-dark disabled:opacity-70"><Camera size={25} aria-hidden />{left > 0 ? `Sending, ${left} to go` : 'Add photos'}</button>
            <input ref={file} type="file" accept="image/*" multiple aria-label={`Photos of ${room.title}`} className="sr-only" tabIndex={-1} onChange={(event) => { void took(event.target.files); event.target.value = ''; }} />
            <div className="mt-4 grid grid-cols-3 gap-3"><Metres label="Long, m" value={room.long_m} onSave={(long_m) => put({ long_m })} /><Metres label="Wide, m" value={room.wide_m} onSave={(wide_m) => put({ wide_m })} /><Metres label="Ceiling, m" value={room.ceiling_m} onSave={(ceiling_m) => put({ ceiling_m })} /></div>
            {room.things.length > 0 && <ul className="mt-3">{room.things.map((one) => <li key={one.id} className="flex min-h-11 items-center gap-2 border-t border-line"><Plug size={17} aria-hidden /><strong>{one.name}</strong> {[one.brand, one.model].filter(Boolean).join(' ')}</li>)}</ul>}
            {more && <div className="mt-4 grid gap-5"><Pick isSurface label="Floor" options={choices.floor} value={room.floor} onChange={(floor) => put({ floor })} /><Pick isSurface label="Walls" options={choices.walls} value={room.walls} onChange={(walls) => put({ walls })} />{room.hasBench && <Pick isSurface label="Benchtop" options={choices.bench} value={room.bench} onChange={(bench) => put({ bench })} />}</div>}
            <div className="mt-3 grid grid-cols-2 gap-2.5"><Button look="line" aria-expanded={more} onClick={() => setMore(!more)}>{more ? 'Less' : 'Floor and walls'}</Button><Button look="line" onClick={() => setAdding(true)}><Plus size={18} aria-hidden />Appliance</Button></div>
            <Dialog title={`Appliance in ${room.title}`} open={adding} onClose={() => setAdding(false)}><Appliance at={at} room={room.id} choices={choices} done={() => setAdding(false)} /></Dialog>
        </section>
    );
}

function Metres({ label, value, onSave }: { label: string; value: number | null; onSave: (value: number | null) => void }) {
    const [typed, setTyped] = useState(value === null ? '' : String(value));
    return <TextField label={label} inputMode="decimal" maxLength={6} value={typed} onChange={(event) => setTyped(event.target.value.replace(',', '.').replace(/[^\d.]/g, ''))} onBlur={() => { const now = typed === '' || Number.isNaN(Number(typed)) ? null : Number(typed); if (now !== value) onSave(now); }} />;
}

function Appliance({ at, room, choices, done }: { at: string; room: number; choices: Pick_; done: () => void }) {
    const form = useForm({ room_id: room, name: '', brand: '', model: '', power: '' });
    return <form noValidate className="space-y-4" onSubmit={(event) => { event.preventDefault(); form.post(`${at}/things`, { preserveScroll: true, preserveState: true, onSuccess: done }); }}><TextField label="What is it?" required maxLength={60} placeholder="Such as Oven" value={form.data.name} onChange={(event) => form.setData('name', event.target.value)} error={form.errors.name} /><div className="grid grid-cols-2 gap-3"><TextField label="Brand" maxLength={60} value={form.data.brand} onChange={(event) => form.setData('brand', event.target.value)} /><TextField label="Model" maxLength={60} value={form.data.model} onChange={(event) => form.setData('model', event.target.value)} /></div><Pick label="Runs on" options={choices.power} value={form.data.power || null} onChange={(power) => form.setData('power', power ?? '')} /><Button type="submit" busy={form.processing} className="min-h-13 w-full rounded-2xl">Add it</Button></form>;
}

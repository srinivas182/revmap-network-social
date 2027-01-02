/* eslint-disable jsx-a11y/no-noninteractive-element-interactions, jsx-a11y/no-static-element-interactions -- Dragging is the short way. Every photo also has a list and arrows, and every room has arrows, for keyboard and touch. */
import { Head, Link, router } from '@inertiajs/react';
import { useRef, useState, type DragEvent } from 'react';
import { Button } from '@/ui/button';
import { Dialog } from '@/ui/dialog';
import { TextField } from '@/ui/field';
import { ArrowDown, ArrowLeft, ArrowRight, ArrowUp, Check, Grip, ImagePlus, Pencil, Sparkles, Trash2 } from '@/ui/icons';
import { say } from '@/ui/toast';
import { KindPicker } from './kinds';
import { ask, photoAt, sendMany, sortMany, type Kinds, type Photo } from './parts';

type Room = { id: number; title: string };
type Props = { home: { id: number; address: string }; rooms: Room[]; photos: Photo[]; kinds: Kinds; canSort: boolean; most: number };
type Place = 'front' | 'loose' | number;
const placeOf = (one: Photo): Place => (one.kind === 'loose' ? 'loose' : (one.room ?? 'front'));

/** Send many at once. AI finds the rooms, and a person drags or chooses what is in the wrong place. */
export default function PhotosPage({ home, rooms, photos, kinds, canSort, most }: Props) {
    const at = `/property-card/${home.id}`;
    const file = useRef<HTMLInputElement>(null);
    const withAi = useRef(false);
    const [busy, setBusy] = useState<string | null>(null);
    const [held, setHeld] = useState<Photo | null>(null);
    const [heldRoom, setHeldRoom] = useState<number | null>(null);
    const [over, setOver] = useState<string | null>(null);
    const [choosing, setChoosing] = useState<Photo | 'room' | null>(null);
    const [naming, setNaming] = useState<Photo | null>(null);
    const [name, setName] = useState('');
    const quiet = { preserveScroll: true, preserveState: true } as const;
    const inPlace = (place: Place) => photos.filter((one) => placeOf(one) === place);
    const loose = inPlace('loose');

    const sort = async (keys: string[]) => {
        const placed = await sortMany(`${at}/sort`, keys, setBusy);
        say(placed === keys.length ? 'Every photo has a room. Please check them.' : placed === 0 ? 'AI could not find the rooms now. Please choose them yourself.' : `${placed} of ${keys.length} have a room. Please choose the rest.`, placed === 0 ? 'bad' : undefined);
    };
    const add = async (files: FileList | null) => {
        const all = Array.from(files ?? []).filter((one) => one.type.startsWith('image/') || one.type === '').slice(0, 100);
        if (all.length === 0) return;
        setBusy('Sending');
        const sent = await sendMany(`${at}/photos`, all, { kind: 'loose' }, setBusy);
        if (sent.problem) say(sent.problem, 'bad');
        if (withAi.current && sent.keys.length > 0) await sort(sent.keys);
        setBusy(null);
        router.reload();
    };
    const open = (ai: boolean) => { withAi.current = ai; file.current?.click(); };
    const move = (one: Photo, place: Place, index?: number) => {
        const row = inPlace(place).filter((two) => two.id !== one.id).map((two) => two.id);
        row.splice(index ?? row.length, 0, one.id);
        // It moves at once on the page. If the server says no, it goes back by itself.
        const now = (was: Partial<Props>) => {
            const mine = (was.photos ?? []).map((two) => (two.id === one.id ? { ...two, kind: place === 'loose' ? 'loose' as const : 'photo' as const, room: typeof place === 'number' ? place : null, byAi: false } : two));
            return { photos: [...mine.filter((two) => !row.includes(two.id)), ...row.flatMap((id) => mine.filter((two) => two.id === id))] };
        };
        router.optimistic<Props>(now).put(`${at}/photos/${one.id}`, { ...(placeOf(one) === place ? {} : { to: String(place) }), ...(place === 'loose' ? {} : { order: row }) }, quiet);
    };
    const moveRoom = (id: number, to: number) => { const order = rooms.map((one) => one.id).filter((one) => one !== id); order.splice(to, 0, id); router.optimistic<Props>((was) => ({ rooms: order.flatMap((one) => (was.rooms ?? []).filter((two) => two.id === one)) })).put(`${at}/rooms`, { rooms: order }, quiet); };
    const drop = async (one: Photo) => { const answer = await ask(`/property-card/photos/${one.key}`, 'DELETE'); if (typeof answer === 'string') say(answer, 'bad'); else router.reload(); };
    const clear = () => { setHeld(null); setHeldRoom(null); setOver(null); };
    const onDrop = (event: DragEvent, place: Place, index?: number) => {
        event.preventDefault(); event.stopPropagation();
        if (held) move(held, place, index);
        else if (heldRoom !== null) { if (typeof place === 'number' && place !== heldRoom) moveRoom(heldRoom, rooms.findIndex((one) => one.id === place)); }
        else if (event.dataTransfer.files.length > 0) { withAi.current = canSort; void add(event.dataTransfer.files); }
        clear();
    };
    const over_ = (key: string) => (event: DragEvent) => { event.preventDefault(); event.stopPropagation(); if (over !== key) setOver(key); };

    const picture = (one: Photo, place: Place, index: number, many: number) => (
        <li key={one.key} onDragOver={held ? over_(`photo-${one.id}`) : undefined} onDrop={held ? (event) => onDrop(event, place, index) : undefined} className={`overflow-hidden rounded-2xl bg-surface ring-1 ${over === `photo-${one.id}` ? 'ring-3 ring-action' : 'ring-line'} ${held?.id === one.id ? 'opacity-40' : ''}`}>
            <div draggable onDragStart={(event) => { setHeld(one); event.dataTransfer.effectAllowed = 'move'; }} onDragEnd={clear} className="relative cursor-grab active:cursor-grabbing"><img src={photoAt(one.key, true)} alt={one.name ?? `Photo ${index + 1}`} draggable={false} loading="lazy" className="h-32 w-full object-cover sm:h-36" />
                {one.byAi && <span className="absolute top-2 left-2 inline-flex items-center gap-1 rounded-pill bg-white px-2.5 py-1 text-sm font-semibold text-ink"><Sparkles size={14} aria-hidden className="text-action" />AI</span>}
                {one.name && <span className="absolute inset-x-0 bottom-0 truncate bg-[#0b1220]/75 px-2.5 py-1 text-sm font-semibold text-white">{one.name}</span>}</div>
            <div className="p-2"><label className="block"><span className="sr-only">Room of this photo</span><select value={String(place)} onChange={(event) => { if (event.target.value === 'new') setChoosing(one); else move(one, event.target.value === 'front' || event.target.value === 'loose' ? event.target.value : Number(event.target.value)); }} className={`min-h-11 w-full rounded-control border bg-surface px-2.5 font-medium ${place === 'loose' ? 'border-dashed border-line-strong text-ink-soft' : 'border-line-strong'}`}><option value="loose">No room yet</option><option value="front">Front of the home</option>{rooms.map((room) => <option key={room.id} value={room.id}>{room.title}</option>)}<option value="new">Another room…</option></select></label>
                <div className="mt-1 flex justify-between">{place !== 'loose' && <Tool label="Move earlier" off={index === 0} onClick={() => move(one, place, index - 1)}><ArrowLeft size={18} aria-hidden /></Tool>}<Tool label="Give it a name" onClick={() => { setName(one.name ?? ''); setNaming(one); }}><Pencil size={17} aria-hidden /></Tool><Tool label="Remove this photo" onClick={() => void drop(one)}><Trash2 size={17} aria-hidden /></Tool>{place !== 'loose' && <Tool label="Move later" off={index === many - 1} onClick={() => move(one, place, index + 1)}><ArrowRight size={18} aria-hidden /></Tool>}</div></div>
        </li>
    );
    const part = (place: Place, title: string, at_?: number) => {
        const mine = inPlace(place);
        return (
            <section key={place} aria-label={title} onDragOver={over_(`place-${place}`)} onDrop={(event) => onDrop(event, place)} className={`rounded-3xl bg-canvas p-3.5 sm:p-4.5 ${over === `place-${place}` ? 'ring-3 ring-action' : 'ring-1 ring-line'} ${heldRoom === place ? 'opacity-50' : ''}`}>
                <div className="flex min-h-11 items-center gap-2"><div draggable={at_ !== undefined} onDragStart={(event) => { if (at_ === undefined) return; setHeldRoom(Number(place)); event.dataTransfer.effectAllowed = 'move'; }} onDragEnd={clear} className={`flex min-w-0 flex-1 items-center gap-2 ${at_ === undefined ? '' : 'cursor-grab'}`}>{at_ !== undefined && <Grip size={22} aria-hidden className="shrink-0 text-ink-soft" />}<h2 className="truncate text-lg font-bold">{title}</h2><span className="shrink-0 text-ink-soft">{mine.length > 0 && mine.length}</span></div>
                    {at_ !== undefined && <><Tool label={`Move ${title} up`} off={at_ === 0} onClick={() => moveRoom(Number(place), at_ - 1)}><ArrowUp size={18} aria-hidden /></Tool><Tool label={`Move ${title} down`} off={at_ === rooms.length - 1} onClick={() => moveRoom(Number(place), at_ + 1)}><ArrowDown size={18} aria-hidden /></Tool></>}</div>
                {mine.length > 0 ? <ul className={`mt-2 grid grid-cols-2 gap-2.5 sm:grid-cols-3 ${place === 'loose' ? 'lg:grid-cols-4 xl:grid-cols-5' : 'xl:grid-cols-2 2xl:grid-cols-3'}`}>{mine.map((one, index) => picture(one, place, index, mine.length))}</ul> : <p className="mt-1 rounded-2xl border-2 border-dashed border-line-strong px-4 py-3 text-ink-soft">No photo yet. Drag one here.</p>}
            </section>
        );
    };
    return (
        <>
            <Head title="Photos of the home" />
            <Link href={at} className="mb-2 inline-flex min-h-11 max-w-full items-center gap-2 font-medium text-action-dark hover:underline"><ArrowLeft size={18} aria-hidden className="shrink-0" /><span className="truncate">{home.address}</span></Link>
            <h1 className="text-3xl font-bold tracking-tight">Photos and rooms</h1>
            <section aria-label="Add photos" onDragOver={over_('add')} onDrop={(event) => onDrop(event, 'loose')} className={`mt-4 rounded-3xl border-2 border-dashed bg-surface p-5 text-center sm:p-7 ${over === 'add' ? 'border-action bg-action-soft' : 'border-line-strong'}`}>
                <ImagePlus size={40} aria-hidden className="mx-auto text-action" /><p className="mt-2 text-xl font-bold" role="status">{busy ?? 'Add all photos at once'}</p><p className="mt-1 text-ink-soft">{busy ? 'Please keep this page open.' : `Choose up to 100, or drop them here. A home can have ${most}.`}</p>
                <div className="mt-4 flex flex-wrap justify-center gap-2.5">{canSort && <Button className="min-h-13 rounded-2xl max-sm:w-full" disabled={busy !== null} onClick={() => open(true)}><Sparkles size={20} aria-hidden />Add, and AI finds the rooms</Button>}<Button look={canSort ? 'line' : undefined} className="min-h-13 rounded-2xl max-sm:w-full" disabled={busy !== null} onClick={() => open(false)}>{canSort ? 'Add, I choose the rooms' : 'Add photos'}</Button></div>
                {canSort && <p className="mt-3 text-sm text-ink-soft">AI sees the photos only: no address and no names. You can change every room.</p>}
                <input ref={file} type="file" accept="image/*" multiple aria-label="Photos of the home" className="sr-only" tabIndex={-1} onChange={(event) => { void add(event.target.files); event.target.value = ''; }} />
            </section>
            {loose.length > 0 && <div className="mt-4">{part('loose', 'No room yet')}{canSort && busy === null && <Button look="line" className="mt-2.5 min-h-12 w-full rounded-2xl" onClick={() => void sort(loose.map((one) => one.key)).then(() => { setBusy(null); router.reload(); })}><Sparkles size={18} aria-hidden />Let AI find the rooms of these</Button>}</div>}
            <p id="rooms" className="mt-5 flex items-center gap-3 rounded-2xl bg-action-soft px-4 py-3 text-action-dark"><Grip size={24} aria-hidden className="shrink-0" /><span>Drag a photo to another room, or a room to another place. On a phone, use the list under each photo and the arrows.</span></p>
            <div className="mt-4 grid items-start gap-3 xl:grid-cols-2">{part('front', 'Front of the home')}{rooms.map((one, index) => part(one.id, one.title, index))}</div>
            <div className="mt-4 grid gap-2.5 sm:grid-cols-2"><Button look="line" className="min-h-13 rounded-2xl" onClick={() => setChoosing('room')}>Add a room</Button><Button className="min-h-13 rounded-2xl" onClick={() => router.visit(at)}><Check size={20} aria-hidden />Done</Button></div>
            <p className="mt-2 text-center text-ink-soft">Everything saves by itself.</p>
            <Dialog title="Which room is it?" open={choosing !== null} onClose={() => setChoosing(null)}>{choosing !== null && <KindPicker kinds={kinds} onPick={(kind, own) => { if (choosing === 'room') router.post(`${at}/rooms`, { kind, name: own, stay: true }, { ...quiet, onSuccess: () => setChoosing(null) }); else router.put(`${at}/photos/${choosing.id}`, { to: 'new', kind: own ?? kind }, { ...quiet, onSuccess: () => setChoosing(null) }); }} />}</Dialog>
            <Dialog title="Name of this photo" open={naming !== null} onClose={() => setNaming(null)}>{naming && <form className="space-y-4" onSubmit={(event) => { event.preventDefault(); router.put(`${at}/photos/${naming.id}`, { name: name.trim() || null }, quiet); setNaming(null); }}><img src={photoAt(naming.key, true)} alt="" className="max-h-60 w-full rounded-2xl object-contain" /><TextField label="Name, if you like" maxLength={60} placeholder="Such as Stone bench, or View to the garden" value={name} onChange={(event) => setName(event.target.value)} /><Button type="submit" className="min-h-12 w-full">Save</Button></form>}</Dialog>
        </>
    );
}

function Tool({ label, off = false, onClick, children }: { label: string; off?: boolean; onClick: () => void; children: React.ReactNode }) {
    return <button type="button" aria-label={label} title={label} disabled={off} onClick={onClick} className="grid size-11 shrink-0 place-items-center rounded-control text-ink-soft hover:bg-action-soft hover:text-action-dark disabled:opacity-30">{children}</button>;
}

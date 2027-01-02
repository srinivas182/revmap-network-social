import { router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { formatDateTime } from '@/lib/format';
import { Button, ButtonLink } from '@/ui/button';
import { CopyButton } from '@/ui/copy-button';
import { Dialog } from '@/ui/dialog';
import { SelectField, TextField, Toggle } from '@/ui/field';
import { Check, Download, House, UserPlus } from '@/ui/icons';
import { TextButton } from '@/ui/text-button';
import { photoAt } from './parts';

export type Helper = { id: number; name: string; kind: string; rooms: number | null; endsAt: string; hasOpened: boolean; link: string };
type Shot = { id: number; key: string; room: string };
export type ShareProps = { at: string; rooms: { id: number; title: string }[]; helpers: Helper[]; helps: { kinds: string[]; days: number[] }; draft: boolean; shots: Shot[]; canSell: boolean; isSeller: boolean; listing: number | null; canSort: boolean };

/** What someone can do with the card: let others help, take it as a PDF, or sell with it. */
export function Share({ at, rooms, helpers, helps, draft, shots, canSell, isSeller, listing, canSort }: ShareProps) {
    const [open, setOpen] = useState<'help' | 'pdf' | 'list' | null>(null);
    const id = at.split('/').pop();
    const tile = (Sign: typeof House, title: string, words: string, press: () => void) => <button type="button" onClick={press} className="flex min-h-22 items-center gap-4 rounded-3xl bg-surface p-4.5 text-left shadow-sm ring-1 ring-line hover:ring-2 hover:ring-action"><span aria-hidden className="grid size-13 shrink-0 place-items-center rounded-2xl bg-action-soft text-action-dark"><Sign size={25} /></span><span><strong className="block text-lg">{title}</strong><span className="text-ink-soft">{words}</span></span></button>;
    return (
        <>
            <div className="grid gap-3 md:grid-cols-3">
                {tile(UserPlus, 'Get help', helpers.length > 0 ? `${helpers.length} ${helpers.length === 1 ? 'person helps' : 'people help'} now` : 'A link for a photographer, a trade or family', () => setOpen('help'))}
                {tile(Download, 'Take it as a PDF', 'For your insurer, or for a drawer at home', () => setOpen('pdf'))}
                {draft ? tile(House, 'Take it into my listing', 'Photos, features, sizes and what stays', () => setOpen('list')) : canSell && listing === null ? tile(House, 'Sell this home', 'Nothing to type again', () => router.visit(isSeller ? `/sell/cards/${id}` : '/roles')) : null}
            </div>
            <Dialog title="Get help" open={open === 'help'} onClose={() => setOpen(null)}><Help at={at} rooms={rooms} helpers={helpers} helps={helps} canSort={canSort} /></Dialog>
            <Dialog title="Take it as a PDF" open={open === 'pdf'} onClose={() => setOpen(null)}><Paper at={at} /></Dialog>
            <Dialog title="Take it into my listing" open={open === 'list'} onClose={() => setOpen(null)}><IntoListing at={at} shots={shots} done={() => setOpen(null)} /></Dialog>
        </>
    );
}

function Help({ at, rooms, helpers, helps, canSort }: Pick<ShareProps, 'at' | 'rooms' | 'helpers' | 'helps' | 'canSort'>) {
    const form = useForm({ name: '', kind: helps.kinds[0] ?? '', days: String(helps.days[1] ?? 7), rooms: rooms.map((one) => one.id), whole: true, sorts: canSort });
    const { data } = form;
    const turn = (id: number) => form.setData('rooms', data.rooms.includes(id) ? data.rooms.filter((one) => one !== id) : [...data.rooms, id]);
    return (
        <div className="space-y-6">
            {helpers.length > 0 && <ul className="space-y-3">{helpers.map((one) => <li key={one.id} className="rounded-2xl bg-canvas p-4"><p><strong className="text-lg">{one.name}</strong>, {one.kind.toLowerCase()}</p><p className="text-ink-soft">{one.rooms === null ? 'The whole home' : `${one.rooms} ${one.rooms === 1 ? 'room' : 'rooms'}`}, until {formatDateTime(one.endsAt)}. {one.hasOpened ? 'Opened.' : 'Not opened yet.'}</p><div className="mt-2 flex flex-wrap items-center gap-3"><CopyButton name={`the link for ${one.name}`} text={one.link} label="Copy the link" /><TextButton className="text-bad" onClick={() => router.delete(`${at}/helpers/${one.id}`, { preserveScroll: true, preserveState: true })}>End it</TextButton></div></li>)}</ul>}
            <form noValidate className="space-y-4" onSubmit={(event) => { event.preventDefault(); form.post(`${at}/helpers`, { preserveScroll: true, preserveState: true, onSuccess: () => form.reset('name') }); }}>
                <p>They add photos, sizes and appliances on their phone. No account needed. They see the sizes and surfaces of these rooms, and never your photos, prices, serial numbers or other rooms.</p>
                <TextField label="Who helps you?" required maxLength={60} placeholder="Such as Tom" value={data.name} onChange={(event) => form.setData('name', event.target.value)} error={form.errors.name} />
                <div className="grid grid-cols-2 gap-3"><SelectField label="Who is it?" options={helps.kinds.map((one) => ({ value: one, label: one }))} value={data.kind} onChange={(event) => form.setData('kind', event.target.value)} /><SelectField label="The link works for" options={helps.days.map((one) => ({ value: String(one), label: one === 1 ? '1 day' : `${one} days` }))} value={data.days} onChange={(event) => form.setData('days', event.target.value)} /></div>
                <fieldset><legend className="font-medium">What may they add to?</legend><div className="mt-1.5 grid grid-cols-2 gap-2">{([[true, 'The whole home'], [false, 'Only some rooms']] as const).map(([whole, label]) => <button key={label} type="button" aria-pressed={data.whole === whole} onClick={() => form.setData((was) => ({ ...was, whole, rooms: whole ? rooms.map((one) => one.id) : was.rooms }))} className={`min-h-13 rounded-2xl px-2 font-semibold ${data.whole === whole ? 'bg-action text-white' : 'ring-1 ring-line-strong hover:bg-canvas'}`}>{label}</button>)}</div>{data.whole && <p className="mt-2 text-ink-soft">Every kind of room, also one that is not in your card yet. They can send all photos at once.</p>}</fieldset>
                {data.whole && canSort && <div className="flex min-h-14 items-center justify-between gap-3 rounded-2xl bg-canvas px-4 py-3"><span><strong>AI puts the photos into the rooms</strong><span className="block text-sm text-ink-soft">It sees the photos only: no address and no names.</span></span><Toggle label="AI puts the photos into the rooms" on={data.sorts} onChange={(sorts) => form.setData('sorts', sorts)} /></div>}
                {!data.whole && <fieldset><legend className="font-medium">Rooms</legend><TextButton onClick={() => form.setData('rooms', data.rooms.length === rooms.length ? [] : rooms.map((one) => one.id))}>{data.rooms.length === rooms.length ? 'Choose none' : 'Choose all'}</TextButton><div className="mt-1 flex flex-wrap gap-2">{rooms.map((one) => { const on = data.rooms.includes(one.id); return <button key={one.id} type="button" aria-pressed={on} onClick={() => turn(one.id)} className={`min-h-11 rounded-pill px-4 ${on ? 'bg-action font-semibold text-white' : 'ring-1 ring-line-strong hover:bg-canvas'}`}>{one.title}</button>; })}</div>{form.errors.rooms && <p role="alert" className="mt-1.5 text-sm font-medium text-bad">{form.errors.rooms}</p>}</fieldset>}
                <Button type="submit" busy={form.processing} className="min-h-13 w-full rounded-2xl">Make the link</Button>
            </form>
        </div>
    );
}

function Paper({ at }: { at: string }) {
    const [prices, setPrices] = useState(true);
    return (
        <div className="space-y-4">
            <p>Every room with photos, sizes and surfaces, and every appliance. It can help when you have to show what you had.</p>
            <div className="flex min-h-14 items-center justify-between gap-3 rounded-2xl bg-canvas px-4 py-3"><span><strong>Prices and serial numbers</strong><span className="block text-sm text-ink-soft">An insurer asks for them. A trade does not need them.</span></span><Toggle label="Prices and serial numbers" on={prices} onChange={setPrices} /></div>
            <ButtonLink plain href={`${at}/pdf${prices ? '?prices=1' : ''}`} className="min-h-13 w-full rounded-2xl"><Download size={20} aria-hidden />Download the PDF</ButtonLink>
            <p className="text-sm text-ink-soft">It is your own record. It is not a valuation, and each insurer decides for itself.</p>
        </div>
    );
}

function IntoListing({ at, shots, done }: { at: string; shots: Shot[]; done: () => void }) {
    const form = useForm({ photos: shots.map((one) => one.id).slice(0, 40), features: true, sizes: true, stays: true });
    const { data } = form;
    return (
        <form className="space-y-4" onSubmit={(event) => { event.preventDefault(); form.post(`${at}/listing`, { preserveScroll: true, onSuccess: done }); }}>
            <p>You choose what goes into the draft. Prices, serial numbers and notes never go.</p>
            {shots.length > 0 && <div className="grid grid-cols-3 gap-2 sm:grid-cols-4">{shots.map((one) => { const on = data.photos.includes(one.id); return <button key={one.id} type="button" aria-pressed={on} aria-label={one.room} onClick={() => form.setData('photos', on ? data.photos.filter((two) => two !== one.id) : [...data.photos, one.id].slice(0, 40))} className={`relative h-20 overflow-hidden rounded-xl ${on ? 'ring-3 ring-action' : 'opacity-60'}`}><img src={photoAt(one.key, true)} alt="" className="size-full object-cover" />{on && <span aria-hidden className="absolute top-1 right-1 grid size-6 place-items-center rounded-pill bg-action text-white"><Check size={15} /></span>}</button>; })}</div>}
            {([['features', 'Features'], ['sizes', 'Room sizes'], ['stays', 'What stays with the home']] as const).map(([key, label]) => <div key={key} className="flex min-h-12 items-center justify-between rounded-2xl bg-canvas px-4"><strong>{label}</strong><Toggle label={label} on={data[key]} onChange={(on) => form.setData(key, on)} /></div>)}
            <Button type="submit" busy={form.processing} className="min-h-13 w-full rounded-2xl">Put it in the draft</Button>
        </form>
    );
}

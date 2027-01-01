import { Head, Link, router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { formatDateTime } from '@/lib/format';
import { Button } from '@/ui/button';
import { Notice } from '@/ui/card';
import { CopyButton } from '@/ui/copy-button';
import { Dialog } from '@/ui/dialog';
import { SelectField, TextField } from '@/ui/field';
import { BedDouble, ChevronLeft, ChevronRight, Plus } from '@/ui/icons';
import { TextButton } from '@/ui/text-button';
import { addDays, dayWords, months, nextMonth, nightsBetween, today, weeksOf } from './days';
import { StayHead, stayButton } from './parts';

type Taken = Record<string, string | null>;
type Props = { stays: { id: number; name: string; photo: string | null; price: number | null }[]; from: string; days: number; all: Record<string, Taken>; stay: { id: number; name: string; nights: Taken; link: string; arrive: string } | null; calendars: { id: number; name: string; site: string; readAt: string | null; problem: string | null }[] };
const sites = ['Airbnb', 'Booking.com', 'Stayz', 'Google Calendar', 'My own site', 'Another site'];

/** The calendar of an owner. Close nights with two presses, and connect the calendars of other sites. */
export default function StayCalendar({ stays, from, days, all, stay, calendars }: Props) {
    return (
        <>
            <Head title="Calendar" />
            <StayHead title="Calendar">{stays.length === 0 ? 'Add a stay first.' : 'Taken nights are never offered to guests.'}</StayHead>
            {stays.length > 1 && <AllHomes {...{ stays, from, days, all, chosen: stay?.id ?? 0 }} />}
            {stay ? <div className="grid gap-5 xl:grid-cols-[1.5fr_1fr] xl:items-start"><OneHome key={stay.id} stay={stay} /><Connected stay={stay} calendars={calendars} /></div> : <section className="rounded-3xl bg-surface p-8 text-center shadow-sm"><span className="mx-auto grid size-16 place-items-center rounded-3xl bg-stay-soft text-stay"><BedDouble size={34} aria-hidden /></span><p className="mt-3 text-lg">Your calendar starts with your first stay.</p><Button className={`${stayButton} mt-4`} onClick={() => router.visit('/host')}>My stays</Button></section>}
        </>
    );
}

/** All homes under each other, with the next four weeks. Press a home to change it. */
function AllHomes({ stays, from, days, all, chosen }: Omit<Props, 'stay' | 'calendars'> & { chosen: number }) {
    const list = Array.from({ length: days }, (_, one) => addDays(from, one));
    const go = (day: string) => router.get('/host/calendar', { stay: chosen, from: day }, { preserveScroll: true, preserveState: true, only: ['from', 'all'] });
    return (
        <section aria-label="All homes" className="mb-5 rounded-3xl bg-surface p-4 shadow-sm sm:p-5">
            <div className="mb-3 flex items-center justify-between gap-3"><h2 className="text-xl font-bold">All homes</h2><div className="flex items-center gap-1"><button type="button" aria-label="Two weeks back" disabled={from <= today()} onClick={() => go(addDays(from, -14))} className="grid size-11 place-items-center rounded-pill hover:bg-canvas disabled:opacity-30"><ChevronLeft size={20} aria-hidden /></button><span className="font-semibold">{dayWords(from).slice(4)} to {dayWords(addDays(from, days - 1)).slice(4)}</span><button type="button" aria-label="Two weeks on" onClick={() => go(addDays(from, 14))} className="grid size-11 place-items-center rounded-pill hover:bg-canvas"><ChevronRight size={20} aria-hidden /></button></div></div>
            <div className="overflow-x-auto"><table className="w-full min-w-[58rem] table-fixed border-separate border-spacing-0"><thead><tr><th className="sticky left-0 z-10 w-36 bg-surface sm:w-56"><span className="sr-only">Home</span></th>{list.map((day) => <th key={day} className={`pb-1.5 text-center text-sm font-medium ${/^(Sat|Sun)/.test(dayWords(day)) ? 'text-stay-dark' : 'text-ink-soft'}`}><span aria-hidden>{dayWords(day)[0]}</span><strong className="block text-ink">{Number(day.slice(8))}</strong></th>)}</tr></thead>
                <tbody>{stays.map((one) => <tr key={one.id}><th scope="row" className="sticky left-0 z-10 bg-surface py-1 pr-2 text-left"><Link href={`/host/calendar?stay=${one.id}&from=${from}`} preserveScroll className={`flex min-h-12 items-center gap-2.5 rounded-xl px-2 font-semibold hover:bg-canvas ${one.id === chosen ? 'bg-stay-soft text-stay-dark' : ''}`}>{one.photo && <img src={one.photo} alt="" className="h-9 w-12 shrink-0 rounded-lg object-cover max-sm:hidden" />}<span className="line-clamp-2 leading-tight">{one.name}</span></Link></th>{list.map((day) => { const nights = all[one.id] ?? {}; const isTaken = day in nights; return <td key={day} className="border-l border-line/70 px-0 py-1.5"><span title={isTaken ? (nights[day] ?? 'Closed by you') : 'Free'} className={`block h-8 ${isTaken ? (nights[day] ? 'bg-[#0b5fd6]' : 'bg-stay') : ''} ${isTaken && !(addDays(day, -1) in nights) ? 'rounded-l-xl' : ''} ${isTaken && !(addDays(day, 1) in nights) ? 'mr-1 rounded-r-xl' : ''}`}><span className="sr-only">{dayWords(day)} {isTaken ? 'taken' : 'free'}</span></span></td>; })}</tr>)}</tbody></table></div>
            <Signs />
        </section>
    );
}

const Signs = () => <p className="mt-3 flex flex-wrap gap-x-5 gap-y-1 text-ink-soft"><span className="flex items-center gap-2"><span className="size-4 rounded bg-stay" />Closed by you</span><span className="flex items-center gap-2"><span className="size-4 rounded bg-[#0b5fd6]" />From another site</span></p>;

function OneHome({ stay }: { stay: NonNullable<Props['stay']> }) {
    const now = today();
    const [month, setMonth] = useState(now.slice(0, 7));
    const [first, setFirst] = useState<string | null>(null);
    const [last, setLast] = useState<string | null>(null);
    const [busy, setBusy] = useState(false);
    const press = (day: string) => { if (first === null || last !== null) { setFirst(day); setLast(null); } else if (day < first) setFirst(day); else setLast(day); };
    const end = last ?? first;
    const chosen = first && end ? Array.from({ length: nightsBetween(first, end) + 1 }, (_, one) => addDays(first, one)) : [];
    const own = chosen.filter((day) => day in stay.nights && stay.nights[day] === null).length;
    const save = (open: boolean) => { if (!first || !end) return; router.post(`/host/stays/${stay.id}/nights`, { first, leave: addDays(end, 1), open }, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false), onSuccess: () => { setFirst(null); setLast(null); } }); };
    const arrow = 'grid size-11 place-items-center rounded-pill hover:bg-canvas disabled:opacity-30';
    return (
        <section aria-label={`Calendar of ${stay.name}`} className="rounded-3xl bg-surface p-4 shadow-sm sm:p-6">
            <div className="flex items-center justify-between gap-2"><button type="button" aria-label="Month before" disabled={month <= now.slice(0, 7)} onClick={() => setMonth(nextMonth(month, -1))} className={arrow}><ChevronLeft size={20} aria-hidden /></button><h2 className="text-center text-xl leading-tight font-bold">{stay.name}</h2><button type="button" aria-label="Month after" onClick={() => setMonth(nextMonth(month))} className={arrow}><ChevronRight size={20} aria-hidden /></button></div>
            <p className="mb-3 text-center text-ink-soft">Press the first night, then the last one.</p>
            <div className="grid gap-7 md:grid-cols-2">{[month, nextMonth(month)].map((one, index) => <table key={one} className={`w-full table-fixed border-separate border-spacing-1 text-center ${index ? 'max-md:hidden' : ''}`}><caption className="pb-1 text-lg font-bold">{months[Number(one.slice(5)) - 1]} {one.slice(0, 4)}</caption><thead><tr>{['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'].map((day) => <th key={day} className="text-sm font-medium text-ink-soft">{day[0]}<span className="sr-only">{day.slice(1)}</span></th>)}</tr></thead>
                <tbody>{weeksOf(one).map((week, row) => <tr key={row}>{week.map((day, cell) => { if (!day) return <td key={cell} />; const isTaken = day in stay.nights; const site = stay.nights[day]; const isChosen = chosen.includes(day); return <td key={cell} className="p-0"><button type="button" disabled={day < now} aria-pressed={isChosen} aria-label={`${dayWords(day)}, ${isTaken ? (site ? `taken, ${site}` : 'closed by you') : 'free'}`} onClick={() => press(day)} className={`h-11 w-full rounded-xl font-semibold disabled:font-normal disabled:opacity-40 ${isChosen ? 'ring-3 ring-ink' : ''} ${isTaken ? (site ? 'bg-[#0b5fd6] text-white' : 'bg-stay text-white') : 'bg-canvas hover:bg-stay-soft'}`}>{Number(day.slice(8))}</button></td>; })}</tr>)}</tbody></table>)}</div>
            <Signs />
            {first && end && <div className="sticky bottom-20 mt-4 flex flex-wrap items-center justify-between gap-3 rounded-2xl bg-ink p-3 pl-5 text-white shadow-xl lg:bottom-4"><p><strong className="block">{first === end ? `The night of ${dayWords(first)}` : `${dayWords(first)} to ${dayWords(end)}`}</strong><span className="text-white/80">{chosen.length} {chosen.length === 1 ? 'night' : 'nights'}</span></p><div className="flex gap-2 max-sm:w-full [&>*]:max-sm:flex-1">{own > 0 && <Button look="line" className="rounded-2xl!" busy={busy} onClick={() => save(true)}>Open them</Button>}{own < chosen.length && <Button className="rounded-2xl! bg-stay! hover:bg-stay-dark!" busy={busy} onClick={() => save(false)}>Close them</Button>}</div></div>}
        </section>
    );
}

/** Other sites close nights here, and our nights close there. */
function Connected({ stay, calendars }: { stay: NonNullable<Props['stay']>; calendars: Props['calendars'] }) {
    const [adding, setAdding] = useState(false);
    const form = useForm({ name: 'Airbnb', url: '' });
    return (
        <section aria-label="Other sites" className="rounded-3xl bg-surface p-5 shadow-sm sm:p-6">
            <h2 className="text-xl font-bold">Is it on other sites too?</h2><p className="mt-1 text-ink-soft">Connect both ways, so nobody books the same night twice.</p>
            <h3 className="mt-5 font-bold">1. From there to SRE</h3>
            <ul className="mt-2 space-y-2.5">{calendars.map((one) => <li key={one.id} className="rounded-2xl border border-line p-3.5"><p className="flex items-center justify-between gap-3"><strong>{one.name}</strong><span className={`text-sm font-medium ${one.problem ? 'text-warn' : 'text-good'}`}>{one.problem ? 'Look at this' : 'Connected'}</span></p><p className="text-sm text-ink-soft">{one.site}{one.readAt && `, read ${formatDateTime(one.readAt)}`}</p>{one.problem && <div className="mt-2"><Notice tone="warn">{one.problem} The nights that we know stay closed.</Notice></div>}<div className="mt-1 flex gap-5"><TextButton onClick={() => router.post(`/host/stays/${stay.id}/calendars/${one.id}/read`, {}, { preserveScroll: true })}>Read it now</TextButton><TextButton className="text-bad" onClick={() => router.delete(`/host/stays/${stay.id}/calendars/${one.id}`, { preserveScroll: true })}>Take it away</TextButton></div></li>)}</ul>
            <Button className={`${stayButton} mt-3 w-full`} onClick={() => setAdding(true)}><Plus size={19} aria-hidden />Connect a calendar</Button>
            <h3 className="mt-6 font-bold">2. From SRE to there</h3><p className="mt-1 text-ink-soft">Copy this link. On the other site look for “Import calendar”, and paste it.</p>
            <p className="mt-2 rounded-xl bg-canvas p-3 text-sm wrap-anywhere">{stay.link}</p><CopyButton text={stay.link} name="the link of this calendar" label="Copy the link" className="mt-2 w-full" />
            <p className="mt-3 text-sm text-ink-soft">We read their calendars every half hour. Other sites read ours when they like, often after some hours.</p>
            <Dialog title="Connect a calendar" open={adding} onClose={() => setAdding(false)}>
                <form className="space-y-4" onSubmit={(event) => { event.preventDefault(); form.post(`/host/stays/${stay.id}/calendars`, { preserveScroll: true, onSuccess: () => { setAdding(false); form.reset('url'); } }); }}>
                    <SelectField label="Which site?" value={form.data.name} onChange={(event) => form.setData('name', event.target.value)} options={sites.map((one) => ({ value: one, label: one }))} error={form.errors.name} />
                    <div className="rounded-2xl bg-stay-soft p-4">{form.data.name === 'Airbnb' ? 'On Airbnb open your listing, then Availability and Connect calendars. Copy the link that Airbnb shows.' : form.data.name === 'Booking.com' ? 'On Booking.com open Rates and availability, then Sync calendars. Copy the link for export.' : `On ${form.data.name === 'My own site' || form.data.name === 'Another site' ? 'the other site' : form.data.name} look for “Export calendar” or “iCal”, and copy the link.`}</div>
                    <TextField label="The link" placeholder="https://" value={form.data.url} onChange={(event) => form.setData('url', event.target.value)} error={form.errors.url} />
                    <Button type="submit" className={`${stayButton} w-full`} busy={form.processing} busyText="We read it">Connect</Button>
                </form>
            </Dialog>
        </section>
    );
}

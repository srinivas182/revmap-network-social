import { Head, Link, router, useForm } from '@inertiajs/react';
import { ChooseField, homeChoice } from '@/ui/choose-field';
import { Clock3, Navigation, Phone, Plus, Webcam } from '@/ui/icons';
import { useState } from 'react';
import { clockDate, clockSpan, clockTime, plainDay } from '@/lib/clock';
import { formatDay, formatNumber } from '@/lib/format';
import { Button, ButtonLink } from '@/ui/button';
import { Badge, Card, Empty, Notice, PageTitle } from '@/ui/card';
import { ColumnChart } from '@/ui/charts';
import { Dialog } from '@/ui/dialog';
import { SelectField, TextField, Toggle } from '@/ui/field';
import { KpiGrid } from '@/ui/kpi';
import { ReasonDialog } from '@/ui/reason-dialog';
import { CalendarCard, type CalendarLink } from './calendar-card';

type Stop = { gap: number | null; id: number; homeId: number; address: string; zone: string; start: string; end: string; came: number } & ({ kind: 'open'; fromCrm: boolean; booked: number } | { kind: 'private'; status: 'asked' | 'booked'; name: string; phone: string | null; lead: number | null; byVideo: boolean; video: string | null });
type Open = Extract<Stop, { kind: 'open' }>;
type Private = Extract<Stop, { kind: 'private' }>;
type Hours = { is_on: boolean; days: Record<string, [string, string]>; minutes: number; notice_hours: number };
type Props = { days: { day: string; stops: Stop[]; google: string | null; apple: string | null }[]; asks: number; toThank: number; weeks: { at: string; total: number }[]; month: { came: number; said: number; likes: number }; homes: Record<string, string>; calendar: CalendarLink; hours: Hours };
/** The day in Perth starts last, so no home in Australia loses a day that is still open. */
const firstDay = () => clockDate(new Date().toISOString(), 'Australia/Perth');
const lastDay = () => clockDate(new Date(Date.now() + 183 * 86400000).toISOString(), 'Australia/Perth');
const lengths = [15, 20, 30, 45, 60].map((one) => ({ value: String(one), label: `${one} minutes` }));

export default function Inspections({ days, asks, toThank, weeks, month, homes, calendar, hours }: Props) {
    const [adding, setAdding] = useState(false);
    const [find, setFind] = useState('');
    const [which, setWhich] = useState('');
    const [most, setMost] = useState(5);
    const [order, setOrder] = useState<'soon' | 'far' | 'home'>('soon');
    const [moving, setMoving] = useState<Open | null>(null);
    const [answering, setAnswering] = useState<Private | null>(null);
    const [no, setNo] = useState<Private | null>(null);
    const today = clockDate(new Date().toISOString(), 'Australia/Melbourne');
    const stops = days.flatMap((one) => one.stops);
    const now = days.find((one) => one.day === today)?.stops.length ?? 0;
    const words = find.trim().toLowerCase();
    const shown = days.map((one) => ({ ...one, stops: one.stops.filter((stop) => (which === '' || (which === 'asked' ? stop.kind === 'private' && stop.status === 'asked' : stop.kind === which)) && (words === '' || `${stop.address} ${stop.kind === 'private' ? `${stop.name} ${stop.phone ?? ''}` : ''}`.toLowerCase().includes(words))) })).filter((one) => one.stops.length > 0);
    const [opened] = useState(() => Date.now());
    const next = stops.find((one) => Date.parse(one.end) > opened && !(one.kind === 'private' && one.status === 'asked'));
    const byHome = [...new Set(shown.flatMap((one) => one.stops.map((stop) => stop.address)))].sort((a, b) => a.localeCompare(b, 'en-AU', { numeric: true }));
    /** Soonest first is how the day goes. The other two only change the order. */
    const lists: { key: string; title: string; google: string | null; apple: string | null; stops: (Stop & { day: string })[] }[] = order === 'home'
        ? byHome.map((address) => ({ key: address, title: address, google: null, apple: null, stops: shown.flatMap((one) => one.stops.filter((stop) => stop.address === address).map((stop) => ({ ...stop, gap: null, day: one.day }))) }))
        : (order === 'far' ? shown.toReversed() : shown).map((one) => ({ key: one.day, title: one.day === today ? 'Today' : plainDay(one.day), google: one.google, apple: one.apple, stops: (order === 'far' ? one.stops.toReversed().map((stop) => ({ ...stop, gap: null })) : one.stops).map((stop) => ({ ...stop, day: one.day })) }));
    const waiting = stops.filter((one): one is Private => one.kind === 'private' && one.status === 'asked');
    return (
        <>
            <Head title="Inspections" />
            <PageTitle title={now > 0 ? `${now} ${now === 1 ? 'visit' : 'visits'} today` : 'Inspections'} actions={<>{toThank > 0 && <ButtonLink look="line" href="/inspections/follow-up">Thank {toThank}<span className="max-sm:hidden">{toThank === 1 ? 'visitor' : 'visitors'}</span></ButtonLink>}<Button onClick={() => setAdding(true)}><Plus size={19} aria-hidden />Add a time</Button></>}>Every open home and private visit, with who is coming.</PageTitle>
            <KpiGrid items={[
                { label: 'To answer', value: formatNumber(asks), note: asks ? 'People ask for a time' : 'Nobody waits', tone: asks ? 'warn' : 'good' },
                { label: 'Booked', value: formatNumber(stops.reduce((sum, one) => sum + (one.kind === 'open' ? one.booked : one.status === 'booked' ? 1 : 0), 0)), note: 'People, from today', tone: 'plain' },
                { label: 'Came', value: formatNumber(month.came), note: 'Last 30 days', tone: 'plain', trend: weeks.map((one) => one.total) },
                { label: 'Told you what they think', value: month.came ? `${Math.round((month.said * 100) / month.came)}%` : 'None yet', note: month.said ? `${month.likes} of ${month.said} like it` : 'After your thank-you', tone: month.said ? 'good' : 'plain' },
            ]} />
            <div className="grid gap-4 xl:grid-cols-[1.9fr_1fr] xl:items-start xl:gap-5">
                <div className="grid min-w-0 gap-4 xl:gap-5">
                    {waiting.length > 0 && <Card title="They ask for a time"><ul>{waiting.map((one) => <li key={one.id} className="flex flex-wrap items-center gap-3 border-t border-line py-3 first:border-0 first:pt-0 last:pb-0"><div className="min-w-0 flex-1 basis-60"><p className="font-semibold">{one.name}</p><p>{plainDay(clockDate(one.start, one.zone))}, {clockSpan(one.start, one.end, one.zone)}</p><p className="text-ink-soft">{one.address}</p></div><div className="grid w-full grid-cols-3 gap-2 sm:flex sm:w-auto"><Button className="px-3 sm:w-32" aria-label={`Yes to ${one.name}`} onClick={() => router.post(`/inspections/${one.id}/confirm`, {}, { preserveScroll: true })}>Yes</Button><Button look="line" className="px-2 sm:w-32" aria-label={`Another time for ${one.name}`} onClick={() => setAnswering(one)}>Other time</Button><Button look="line" className="px-3 sm:w-32" aria-label={`No to ${one.name}`} onClick={() => setNo(one)}>No</Button></div></li>)}</ul></Card>}
                    {next && <Card><div className="flex flex-wrap items-center gap-x-5 gap-y-3"><div className="min-w-0 flex-1 basis-60"><p className="font-semibold text-action-dark">Your next inspection</p><p className="text-xl font-bold">{clockDate(next.start, next.zone) === today ? 'Today' : plainDay(clockDate(next.start, next.zone))}, {clockSpan(next.start, next.end, next.zone)}</p><p>{next.address}</p><p className="text-ink-soft">{next.kind === 'open' ? `Open home. ${next.booked === 0 ? 'Nobody booked yet' : `${next.booked} booked`}` : `Private, ${next.name}`}</p></div><a href={`https://www.google.com/maps/dir/?api=1&destination=${encodeURIComponent(next.address)}`} target="_blank" rel="noopener" className="flex min-h-11 items-center justify-center gap-2 rounded-control border border-line-strong px-4 font-semibold hover:bg-canvas max-sm:w-full"><Navigation size={18} aria-hidden />Directions</a></div></Card>}
                    <div className="grid grid-cols-2 gap-2.5 sm:grid-cols-3">
                        <input type="search" aria-label="Search by property address or visitor" placeholder="Search by property address or visitor" value={find} onChange={(event) => { setFind(event.target.value); setMost(5); }} className="min-h-12 min-w-0 rounded-control border border-line-strong bg-surface px-3.5 placeholder:text-ink-soft col-span-full" />
                        <select aria-label="Which visits" value={which} onChange={(event) => { setWhich(event.target.value); setMost(5); }} className="min-h-12 rounded-control border border-line-strong bg-surface px-3"><option value="">Every visit</option><option value="open">Open homes</option><option value="private">Private visits</option><option value="asked">To answer</option></select>
                        <select aria-label="Order" value={order} onChange={(event) => setOrder(event.target.value as typeof order)} className="min-h-12 rounded-control border border-line-strong bg-surface px-3"><option value="soon">Soonest first</option><option value="far">Latest date first</option><option value="home">By property</option></select>
                        <ButtonLink look="line" href="/inspections/past" className="min-h-12 max-sm:col-span-2">Who visited</ButtonLink>
                    </div>
                    {days.length > 0 && shown.length === 0 && <Card><Empty title="Nothing found">Try another name, or look under Who visited.</Empty></Card>}
                    {days.length === 0 && <Card><Empty title="No visits are planned">Add an open home, or let buyers ask for a time.</Empty></Card>}
                    {lists.slice(0, most).map((one) => <Card key={one.key} title={one.title}>
                        {(one.google ?? one.apple) && <div className="mb-3 grid grid-cols-2 gap-2.5 sm:flex">{one.google && <a href={one.google} target="_blank" rel="noopener" className="flex min-h-11 items-center justify-center gap-2 rounded-control border border-line-strong px-4 font-semibold hover:bg-canvas"><Navigation size={18} aria-hidden />Google route</a>}{one.apple && <a href={one.apple} target="_blank" rel="noopener" className="flex min-h-11 items-center justify-center gap-2 rounded-control border border-line-strong px-4 font-semibold hover:bg-canvas"><Navigation size={18} aria-hidden />Apple route</a>}</div>}
                        <ul>{one.stops.map((stop) => <li key={`${stop.kind}${stop.id}`} className="border-t border-line py-3 first:border-0 first:pt-0 last:pb-0">
                            {stop.gap !== null && stop.gap < 15 && <p className="mb-2 flex items-center gap-2 font-medium text-warn"><Clock3 size={17} aria-hidden />{stop.gap < 0 ? 'At the same time as the one before' : `Only ${stop.gap} minutes to get here`}</p>}
                            <div className="flex flex-wrap items-center gap-x-4 gap-y-2.5"><p className="w-24 shrink-0 text-lg font-bold">{order === 'home' && <span className="block text-sm font-medium text-ink-soft">{stop.day === today ? 'Today' : formatDay(stop.day)}</span>}{clockTime(stop.start, stop.zone)}</p><div className="min-w-0 flex-1 basis-52"><p className="font-semibold">{stop.address}</p><p className="text-ink-soft">{stop.kind === 'open' ? `Open home. ${stop.booked === 0 ? 'Nobody booked yet' : `${stop.booked} booked`}${stop.came ? `, ${stop.came} came` : ''}${stop.fromCrm ? '. Time from your CRM' : ''}` : <>{stop.byVideo ? 'By video' : 'Private'}, {stop.name}{stop.came > 0 && ', came'}</>}</p></div>
                                {stop.kind === 'private' && stop.status === 'asked' ? <Badge tone="warn">Asks</Badge> : <div className="flex gap-2 max-sm:w-full max-sm:*:flex-1">
                                    {stop.kind === 'open' ? <>{!stop.fromCrm && <Button look="line" className="px-3 sm:w-24" aria-label={`Change ${stop.address}`} onClick={() => setMoving(stop)}>Change</Button>}<ButtonLink look={stop.day === today ? 'action' : 'line'} href={`/inspections/open/${stop.id}`} className="px-3 sm:min-w-24">{stop.day === today ? 'Run it' : 'QR code and people'}</ButtonLink></>
                                        : <>{stop.video && <a href={stop.video} aria-label={`Video call with ${stop.name}`} className="grid min-h-11 w-11 place-items-center rounded-control bg-action text-white hover:bg-action-dark max-sm:flex-none!"><Webcam size={19} aria-hidden /></a>}{stop.phone && <a href={`tel:${stop.phone.replace(/[^\d+]/g, '')}`} aria-label={`Call ${stop.name}`} className="grid min-h-11 w-11 place-items-center rounded-control border border-line-strong text-action-dark hover:bg-canvas max-sm:flex-none!"><Phone size={18} aria-hidden /></a>}{stop.came === 0 && stop.day <= today ? <Button className="px-3 sm:w-24" aria-label={`${stop.name} came`} onClick={() => router.post(`/inspections/${stop.id}/came`, {}, { preserveScroll: true })}>Came</Button> : stop.lead ? <Link href={`/leads/${stop.lead}`} className="flex min-h-11 items-center justify-center rounded-control border border-line-strong px-3 font-semibold hover:bg-canvas sm:w-24">Lead</Link> : null}{stop.came === 0 && <Button look="line" className="px-3 sm:w-24" aria-label={`Cancel ${stop.name}`} onClick={() => setNo(stop)}>Cancel</Button>}</>}
                                </div>}
                            </div>
                        </li>)}</ul>
                    </Card>)}
                    {lists.length > most && <Button look="line" onClick={() => setMost(most + 10)}>{order === 'home' ? 'Show more homes' : 'Show more days'} ({lists.length - most})</Button>}
                </div>
                <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-1 xl:gap-5">
                    <HoursCard hours={hours} />
                    <CalendarCard calendar={calendar} renew />
                    <Card title="People who came" note="last 8 weeks"><ColumnChart title="People who came, by week" name="People" height={180} labels={weeks.map((one) => formatDay(one.at))} values={weeks.map((one) => one.total)} /></Card>
                </div>
            </div>
            <Dialog title="Add an open home" open={adding} onClose={() => setAdding(false)}><AddTime homes={homes} done={() => setAdding(false)} /></Dialog>
            <Dialog title={moving?.address ?? ''} open={moving !== null} onClose={() => setMoving(null)}>{moving && <MoveTime key={moving.id} stop={moving} done={() => setMoving(null)} />}</Dialog>
            <Dialog title={answering ? `Another time for ${answering.name}` : ''} open={answering !== null} onClose={() => setAnswering(null)}>{answering && <OtherTime key={answering.id} stop={answering} done={() => setAnswering(null)} />}</Dialog>
            <ReasonDialog title={no ? `Cancel the visit of ${no.name}` : null} text="They read this reason in the email." action={`/inspections/${no?.id}/cancel`} danger onClose={() => setNo(null)} />
        </>
    );
}

function AddTime({ homes, done }: { homes: Props['homes']; done: () => void }) {
    const form = useForm({ home: Object.keys(homes).at(-1) ?? '', day: '', start: '10:00', minutes: '30', weeks: '1' });
    if (Object.keys(homes).length === 0) return <p>Homes from your CRM get their open times from the CRM. Add the time there, and it shows here by itself. Homes that you typed in here can have a time here.</p>;
    return (
        <form className="space-y-4" onSubmit={(event) => { event.preventDefault(); form.post('/inspections/times', { preserveScroll: true, onSuccess: done }); }}>
            <ChooseField label="Home" choices={Object.entries(homes).map(([value, label]) => homeChoice(value, label))} value={form.data.home} onChange={(value) => form.setData('home', value)} error={form.errors.home} help="Homes from your CRM get their times there" />
            <TextField label="Day" type="date" required min={firstDay()} max={lastDay()} value={form.data.day} onChange={(event) => form.setData('day', event.target.value)} error={form.errors.day} />
            <div className="grid grid-cols-2 gap-3"><TextField label="Starts" type="time" required value={form.data.start} onChange={(event) => form.setData('start', event.target.value)} error={form.errors.start} help="By the clock at the home" /><SelectField label="For" options={lengths} value={form.data.minutes} onChange={(event) => form.setData('minutes', event.target.value)} /></div>
            <SelectField label="Repeat" options={[{ value: '1', label: 'Once' }, ...[2, 3, 4, 6, 8].map((one) => ({ value: String(one), label: `Each week, ${one} times` }))]} value={form.data.weeks} onChange={(event) => form.setData('weeks', event.target.value)} />
            <Button type="submit" busy={form.processing} className="w-full">Add</Button>
        </form>
    );
}

function MoveTime({ stop, done }: { stop: Open; done: () => void }) {
    const long = String(Math.round((Date.parse(stop.end) - Date.parse(stop.start)) / 60000));
    const form = useForm({ day: clockDate(stop.start, stop.zone), start: new Intl.DateTimeFormat('en-GB', { timeZone: stop.zone, hour: '2-digit', minute: '2-digit' }).format(new Date(stop.start)), minutes: lengths.some((one) => one.value === long) ? long : '30' });
    return (
        <form className="space-y-4" onSubmit={(event) => { event.preventDefault(); form.put(`/inspections/times/${stop.id}`, { preserveScroll: true, onSuccess: done }); }}>
            {stop.booked > 0 && <Notice>{stop.booked} booked. Each gets an email, and their calendar changes.</Notice>}
            <TextField label="Day" type="date" required min={firstDay()} max={lastDay()} value={form.data.day} onChange={(event) => form.setData('day', event.target.value)} error={form.errors.day} />
            <div className="grid grid-cols-2 gap-3"><TextField label="Starts" type="time" required value={form.data.start} onChange={(event) => form.setData('start', event.target.value)} error={form.errors.start} help="By the clock at the home" /><SelectField label="For" options={lengths} value={form.data.minutes} onChange={(event) => form.setData('minutes', event.target.value)} /></div>
            <Button type="submit" busy={form.processing} className="w-full">Save the new time</Button>
            <Button look="line" className="w-full text-bad" onClick={() => router.delete(`/inspections/times/${stop.id}`, { preserveScroll: true, onSuccess: done })}>Take this open home away</Button>
        </form>
    );
}

function OtherTime({ stop, done }: { stop: Private; done: () => void }) {
    const form = useForm({ day: clockDate(stop.start, stop.zone), time: '10:00' });
    return <form className="space-y-4" onSubmit={(event) => { event.preventDefault(); form.post(`/inspections/${stop.id}/confirm`, { preserveScroll: true, onSuccess: done }); }}><p>Agree on it by phone first{stop.phone && <>: <a href={`tel:${stop.phone.replace(/[^\d+]/g, '')}`} className="font-semibold text-action-dark underline">{stop.phone}</a></>}.</p><div className="grid grid-cols-2 gap-3"><TextField label="Day" type="date" required min={firstDay()} max={lastDay()} value={form.data.day} onChange={(event) => form.setData('day', event.target.value)} error={form.errors.day} /><TextField label="Time" type="time" required value={form.data.time} onChange={(event) => form.setData('time', event.target.value)} error={form.errors.time} /></div><Button type="submit" busy={form.processing} className="w-full">Book this time</Button></form>;
}

const week = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];

function HoursCard({ hours }: { hours: Hours }) {
    const [open, setOpen] = useState(false);
    return (
        <Card title="Private visits">
            <p>{hours.is_on ? 'Buyers can ask for a time in your hours. You say yes first.' : 'Off. Turn it on, and buyers can ask you for a time that suits you both.'}</p>
            {hours.is_on && <dl className="mt-3 grid grid-cols-[auto_1fr] gap-x-4 gap-y-1">{Object.entries(hours.days).map(([day, [from, to]]) => <div key={day} className="contents"><dt className="text-ink-soft">{week[+day - 1]}</dt><dd>{from} to {to}</dd></div>)}</dl>}
            <Button look={hours.is_on ? 'line' : 'action'} className="mt-3 w-full" onClick={() => setOpen(true)}>{hours.is_on ? 'Change your hours' : 'Set your hours'}</Button>
            <Dialog title="Your hours for private visits" open={open} onClose={() => setOpen(false)}><HoursForm hours={hours} done={() => setOpen(false)} /></Dialog>
        </Card>
    );
}

function HoursForm({ hours, done }: { hours: Hours; done: () => void }) {
    const form = useForm<{ is_on: boolean; days: Record<string, [string, string]>; minutes: string; notice_hours: string }>({ is_on: true, days: hours.days, minutes: String(hours.minutes), notice_hours: String(hours.notice_hours) });
    const set = (day: string, value: [string, string] | null) => form.setData('days', { ...Object.fromEntries(Object.entries(form.data.days).filter(([key]) => key !== day)), ...(value ? { [day]: value } : {}) });
    const errors = form.errors as Record<string, string>;
    const send = (isOn: boolean) => { form.transform((now) => ({ ...now, is_on: isOn })); form.put('/inspections/hours', { preserveScroll: true, onSuccess: done }); };
    return (
        <form className="space-y-4" onSubmit={(event) => { event.preventDefault(); send(true); }}>
            <ul>{week.map((name, index) => { const day = String(index + 1); const now = form.data.days[day]; return <li key={day} className="flex min-h-13 items-center gap-2 border-t border-line py-1 first:border-0"><Toggle on={!!now} label={name} onChange={(on) => set(day, on ? ['09:00', '17:00'] : null)} /><span className="w-11 font-medium sm:w-24"><span className="sm:hidden">{name.slice(0, 3)}</span><span className="max-sm:hidden">{name}</span></span>{now ? <span className="flex flex-1 items-center justify-end gap-1.5"><input type="time" aria-label={`${name} from`} value={now[0]} onChange={(event) => set(day, [event.target.value, now[1]])} className="min-h-11 w-full min-w-0 rounded-control border border-line-strong px-1.5 max-sm:text-sm sm:w-28" /><input type="time" aria-label={`${name} to`} value={now[1]} onChange={(event) => set(day, [now[0], event.target.value])} className="min-h-11 w-full min-w-0 rounded-control border border-line-strong px-1.5 max-sm:text-sm sm:w-28" /></span> : <span className="flex-1 text-right text-ink-soft">Not this day</span>}</li>; })}</ul>
            {errors.days && <p role="alert" className="font-medium text-bad">{errors.days}</p>}
            <div className="grid grid-cols-2 gap-3"><SelectField label="Each visit" options={lengths} value={form.data.minutes} onChange={(event) => form.setData('minutes', event.target.value)} /><SelectField label="Ask at least" options={[[2, '2 hours before'], [12, '12 hours before'], [24, '1 day before'], [48, '2 days before'], [72, '3 days before']].map(([value, label]) => ({ value: String(value), label: String(label) }))} value={form.data.notice_hours} onChange={(event) => form.setData('notice_hours', event.target.value)} /></div>
            <p className="text-ink-soft">Your open homes and booked visits are left out by themselves. Does a tenant live there? Then give them the notice your state asks for.</p>
            <Button type="submit" busy={form.processing} className="w-full">Save</Button>
            {hours.is_on && <Button look="line" className="w-full" onClick={() => send(false)}>Turn private visits off</Button>}
        </form>
    );
}

import { Head, Link, router } from '@inertiajs/react';
import { LineChart } from '@/ui/charts';
import { Badge, Notice } from '@/ui/card';
import { BedDouble, ChevronRight, Eye, ExternalLink, CalendarClock, Wallet, type LucideIcon } from '@/ui/icons';
import type { StarCount } from '@/ui/public/stars';
import { dayWords } from './days';
import { dollars, StayHead, statusWords, type Status } from './parts';

type Sum = { seen: number; went: number; stays: number; nights: number; worth: number };
type Home = Sum & { id: number; name: string; photo: string | null; status: Status; stars: StarCount | null; tips: { words: string; button: string; href: string }[] };
type Props = { stays: { id: number; name: string }[]; chosen: number | null; now: Sum; before: Sum; days: { day: string; seen: number; went: number }[]; homes: Home[] };
const count = (many: number, one: string, more: string) => `${many.toLocaleString('en-AU')} ${many === 1 ? one : more}`;

/** What the fee brought in 30 days, and what would bring more. */
export default function StayNumbers({ stays, chosen, now, before, days, homes }: Props) {
    const change = (key: keyof Sum) => { const more = now[key] - before[key]; return before[key] === 0 && more === 0 ? 'Same as before' : more === 0 ? 'Same as the 30 days before' : `${Math.abs(more).toLocaleString('en-AU')} ${more > 0 ? 'more' : 'fewer'} than before`; };
    const tiles: [LucideIcon, string, string, string][] = [
        [Eye, 'People who looked', now.seen.toLocaleString('en-AU'), change('seen')], [ExternalLink, 'Went to your page', now.went.toLocaleString('en-AU'), change('went')],
        [CalendarClock, 'Stays you confirmed', now.stays.toLocaleString('en-AU'), count(now.nights, 'night', 'nights')], [Wallet, 'Worth to you', dollars(now.worth), 'What your guests told us'],
    ];
    return (
        <>
            <Head title="Numbers" />
            <StayHead title="Numbers">The last 30 days</StayHead>
            {stays.length === 0 ? <section className="rounded-3xl bg-surface p-8 text-center shadow-sm"><span className="mx-auto grid size-16 place-items-center rounded-3xl bg-stay-soft text-stay"><BedDouble size={34} aria-hidden /></span><p className="mt-3 text-lg font-semibold">Your numbers start when a home is on the site.</p></section> : <>
                {stays.length > 1 && <div className="mb-4 flex gap-2 overflow-x-auto pb-1 [scrollbar-width:none]">{[{ id: null, name: 'All homes' }, ...stays].map((one) => <button key={one.id ?? 0} type="button" aria-pressed={chosen === one.id} onClick={() => router.get('/host/numbers', one.id ? { stay: one.id } : {}, { preserveScroll: true, preserveState: true })} className="min-h-11 shrink-0 rounded-pill border border-line-strong bg-surface px-4 font-medium whitespace-nowrap aria-pressed:border-stay aria-pressed:bg-stay aria-pressed:text-white">{one.name}</button>)}</div>}
                <dl className="grid grid-cols-2 gap-3 lg:grid-cols-4">{tiles.map(([Icon, label, value, note]) => <div key={label} className="rounded-3xl bg-surface p-4 shadow-sm sm:p-5"><dt className="flex items-center gap-2 text-ink-soft"><Icon size={19} aria-hidden className="shrink-0 text-stay" />{label}</dt><dd><strong className="mt-1.5 block text-3xl">{value}</strong><span className="text-sm text-ink-soft">{note}</span></dd></div>)}</dl>
                <section className="mt-4 rounded-3xl bg-surface p-4 shadow-sm sm:p-5"><h2 className="mb-3 text-xl font-bold">Day by day</h2><LineChart title="People who looked, and who went to your page" labels={days.map((one) => dayWords(one.day))} series={[{ name: 'Looked', values: days.map((one) => one.seen) }, { name: 'Went to your page', values: days.map((one) => one.went) }]} /></section>
                {now.went > 0 && now.stays === 0 && <div className="mt-4"><Notice>Some guests book on your page and do not tell us. Ask them to press “I booked this”. They get the way in and the chat, and you see the stay here.</Notice></div>}
                <ul className="mt-4 grid gap-4">{homes.map((one) => <li key={one.id} className="rounded-3xl bg-surface p-4 shadow-sm sm:p-5">
                    <div className="flex items-center gap-4">{one.photo ? <img src={one.photo} alt="" loading="lazy" className="h-16 w-24 shrink-0 rounded-2xl object-cover" /> : null}<div className="min-w-0 flex-1"><h2 className="text-lg leading-tight font-bold">{one.name}</h2><p className="mt-0.5 text-ink-soft">{count(one.seen, 'person looked', 'people looked')}, {one.went.toLocaleString('en-AU')} went to your page{one.stays > 0 && `, ${count(one.stays, 'stay', 'stays')}`}</p></div>{one.status !== 'live' && <Badge tone={statusWords[one.status][1]}>{statusWords[one.status][0]}</Badge>}</div>
                    {one.tips.length > 0 && <ul className="mt-3 divide-y divide-line border-t border-line">{one.tips.map((tip) => <li key={tip.words}><Link href={tip.href} className="flex min-h-14 items-center gap-3 py-2 hover:text-stay-dark"><span className="min-w-0 flex-1">{tip.words}</span><strong className="flex shrink-0 items-center gap-1 text-stay-dark">{tip.button}<ChevronRight size={18} aria-hidden /></strong></Link></li>)}</ul>}
                </li>)}</ul>
            </>}
        </>
    );
}

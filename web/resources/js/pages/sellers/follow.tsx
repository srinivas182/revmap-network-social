import { Activity } from '@/ui/icons';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { ArrowLeft, ExternalLink, Lightbulb, MessageCircle, Phone, Share2 } from '@/ui/icons';
import { useState } from 'react';
import { formatDate, formatDay, formatMoney, formatNumber } from '@/lib/format';
import { GiftCard } from '@/pages/groups/gift';
import { OffersCard, type OnPage } from '@/pages/offers/parts';
import { Button, ButtonLink } from '@/ui/button';
import { Badge, Card, Empty, PageTitle } from '@/ui/card';
import { ColumnChart, LineChart } from '@/ui/charts';
import { DayRate, type Rate } from '@/ui/day-rate';
import { Toggle } from '@/ui/field';
import { KpiGrid } from '@/ui/kpi';
import { ShareDialog } from '@/ui/public/share-dialog';
import { Face } from './agents';
import { StopSelling } from './stop';
import { RatedCard, type Rated } from '../tools/rated-card';
import { people, type Numbers, type SoldHome } from './parts';

type Report = { id: number; week: string; numbers: Record<string, number>; advice: string[]; note: string | null };
type Life = { name: string; basic: boolean; until: string | null; rest: number; rate: Rate | null };
export type Paid = { id: number; number: string; words: string; on: string; total: number; refunded: number; status: string };
type Props = { rated: Rated; bills: Paid[]; todo: string[]; life: Life | null; offers: OnPage; home: SoldHome; numbers: Numbers; days: { at: string; total: number }[]; agent: { name: string; photo: string | null; phone: string | null; slug: string; agency: string | null } | null; visits: { id: number; start: string; end: string }[]; zone: string; note: { words: string; at: string } | null; reads: boolean; wantsReport: boolean; card: number | null; reports: Report[]; advice: string[] };

export default function Follow({ home, numbers, days, agent, visits, zone, note, reads, wantsReport, card, reports, advice, offers, life, todo, bills, rated }: Props) {
    const { pulse } = usePage().props as unknown as { pulse?: boolean };
    const [sharing, setSharing] = useState(false);
    const when = (iso: string) => new Intl.DateTimeFormat('en-AU', { timeZone: zone, weekday: 'long', day: 'numeric', month: 'long', hour: 'numeric', minute: '2-digit' }).format(new Date(iso));
    const weeks = [...reports].reverse().slice(-12);
    const way: [string, number][] = [['Looked in 7 days', numbers.people], ['Saved it', numbers.saves], ['Asked', numbers.all], ['Booked a visit', numbers.booked], ['Came', numbers.came], ['Like it', numbers.liked]];
    const most = Math.max(1, ...way.map(([, value]) => value));
    return (
        <>
            <Head title={home.address} />
            <Link href="/sell" className="mb-2 inline-flex min-h-11 items-center gap-2 font-medium text-action-dark hover:underline"><ArrowLeft size={18} aria-hidden />Sell my home</Link>
            <PageTitle title={home.address} actions={home.link ? <>{pulse && <ButtonLink href={`/pulse/${home.id}`} look="line"><Activity size={18} aria-hidden />Property pulse</ButtonLink>}<ButtonLink href={home.link} look="line"><ExternalLink size={18} aria-hidden />See the page</ButtonLink><Button onClick={() => setSharing(true)}><Share2 size={18} aria-hidden />Share it</Button></> : undefined}>{home.price}. {home.isLive && home.days !== null ? `On the site for ${people(home.days, 'day', 'days')}.` : home.isDraft ? 'Not on the site yet.' : `${home.statusLabel}.`}</PageTitle>
            {home.askedToPay && <div className="mb-4 lg:mb-5"><Card title="Ready to go live"><p>Your agent has the home ready. Choose a package and pay, and people can see it at once.</p><ButtonLink href={`/publish?homes=${home.id}`} className="mt-4 w-full sm:w-60">Choose a package</ButtonLink></Card></div>}
            {home.isDraft && agent && !home.askedToPay && <div className="mb-4 lg:mb-5"><Card title="Not on the site yet"><p>{agent.name} puts your home on the site. You do nothing now, and you get a message on that day.</p>{todo.length > 0 && <><p className="mt-3 font-semibold">Your agent still adds</p><ul className="mt-1 list-disc space-y-1 pl-5">{todo.map((one) => <li key={one}>{one}</li>)}</ul></>}</Card></div>}
            <KpiGrid items={[{ label: 'People looked', value: formatNumber(numbers.people), note: 'In 7 days', tone: 'plain', trend: days.map((one) => one.total) }, { label: 'Asked', value: formatNumber(numbers.questions), note: `In 7 days, ${formatNumber(numbers.all)} in all`, tone: numbers.questions > 0 ? 'good' : 'plain' }, { label: 'Visits booked', value: formatNumber(numbers.booked), note: `${formatNumber(numbers.came)} came`, tone: numbers.booked > 0 ? 'good' : 'plain' }, { label: 'Shared', value: people(numbers.shares, 'time', 'times'), note: `${people(numbers.brought)} came from it`, tone: 'plain' }]} />
            <div className="grid gap-4 lg:grid-cols-[1.6fr_1fr] lg:items-start lg:gap-5">
                <div className="grid min-w-0 gap-4 lg:gap-5">
                    {advice.length > 0 && <Card title="What helps now"><ul className="grid gap-3">{advice.map((words) => <li key={words} className="flex gap-3"><Lightbulb size={22} aria-hidden className="mt-0.5 shrink-0 text-action-dark" /><span>{words}</span></li>)}</ul></Card>}
                    <Card title="People who looked" note="last 28 days"><ColumnChart title="People who looked each day" name="People" labels={days.map((one) => formatDay(one.at))} values={days.map((one) => one.total)} /></Card>
                    <Card title="How far buyers came"><ol className="grid gap-2.5">{way.map(([label, value]) => <li key={label} className="grid grid-cols-[8.5rem_1fr_2.5rem] items-center gap-3"><span>{label}</span><span aria-hidden className="h-5 rounded-pill bg-canvas"><span className="block h-full rounded-pill bg-action" style={{ width: value === 0 ? 0 : `${Math.max(5, (value / most) * 100)}%` }} /></span><strong className="text-right">{formatNumber(value)}</strong></li>)}</ol><p className="mt-3 text-sm text-ink-soft">Numbers only. The names of buyers stay {home.byOwner ? 'in your leads' : 'with your agent'}.</p></Card>
                    {weeks.length > 1 && <Card title="Week by week"><LineChart title="Each week" labels={weeks.map((one) => formatDay(one.week))} series={[{ name: 'Looked', values: weeks.map((one) => one.numbers.people ?? 0) }, { name: 'Asked', values: weeks.map((one) => one.numbers.questions ?? 0) }]} /></Card>}
                    <Card title="Your weekly reports"><div className="mb-2 flex min-h-11 items-center justify-between gap-3"><span className="font-medium">Email it to me each Monday</span><Toggle on={wantsReport} label="Email it to me each Monday" onChange={(on) => router.post(`/sell/homes/${home.id}/report`, { on }, { preserveScroll: true })} /></div>{reports.length === 0 ? <Empty title="The first one comes on Monday">After the home was on the site for a few days.</Empty> : <ul>{reports.map((one, index) => <Week key={one.id} report={one} first={index === 0} />)}</ul>}</Card>
                </div>
                <div className="grid min-w-0 gap-4 lg:gap-5">
                    {agent ? <Card title="Your agent"><div className="flex items-center gap-3"><Face name={agent.name} photo={agent.photo} /><div><p className="text-lg font-semibold">{agent.name}</p><p className="text-ink-soft">{agent.agency}</p></div></div>{note && <div className="mt-3 rounded-control bg-canvas px-4 py-3"><p className="whitespace-pre-line">{note.words}</p><p className="mt-1 text-sm text-ink-soft">{formatDay(note.at.slice(0, 10))}</p></div>}<div className="mt-4 grid gap-2.5">{agent.phone && <a href={`tel:${agent.phone}`} className="flex min-h-11 items-center justify-center gap-2 rounded-control bg-action px-5 font-semibold text-white hover:bg-action-dark"><Phone size={18} aria-hidden />Call {agent.name.split(' ')[0]}</a>}{reads && <ButtonLink href="/messages" look="line"><MessageCircle size={18} aria-hidden />Read the chats</ButtonLink>}{card && <ButtonLink href={`/sell/cards/${card}`} look="line">Our agreement here</ButtonLink>}</div></Card> : home.byOwner && <Card title="You sell it yourself">{numbers.waiting > 0 && <p className="mb-3"><Badge tone="warn">{`${people(numbers.waiting)} wait for you`}</Badge></p>}<div className="grid gap-2.5"><ButtonLink href="/leads">Answer buyers</ButtonLink><ButtonLink href="/inspections" look="line">Open times and visits</ButtonLink><ButtonLink href={`/listings/${home.id}`} look="line">Change the listing</ButtonLink>{card && <ButtonLink href={`/sell/cards/${card}`} look="line">Ask an agent instead</ButtonLink>}</div></Card>}
                    <RatedCard rated={rated} />
                    {life && <Card title="Your package"><p className="text-lg font-semibold">{life.name}</p>{life.until && !home.isEnded && <p>Paid, and good until <strong className="font-semibold">{formatDate(life.until)}</strong>.</p>}{life.basic && <Link href={`/publish/${home.id}/upgrade`} className="mt-3 flex min-h-11 items-center justify-center rounded-control border border-action px-4 font-semibold text-action-dark hover:bg-action-soft">Upgrade: larger card, all photos</Link>}{life.rate && <DayRate rate={life.rate} mine />}<StopSelling path={`/sell/homes/${home.id}/stop`} rate={life.rate} /></Card>}
                    {bills.length > 0 && <Card title="What you paid for this home" action={{ label: 'All invoices', href: '/billing' }}><ul>{bills.map((one) => <li key={one.id} className="border-t border-line first:border-0"><Link href={`/billing/${one.id}`} className="flex min-h-13 items-center justify-between gap-3 py-2.5 hover:underline"><span className="min-w-0"><strong className="block font-semibold">{one.number}</strong><span className="text-sm text-ink-soft">{formatDate(one.on)}</span></span><span className="text-right"><strong className="block font-semibold">{formatMoney(one.total)}</strong><span className={`text-sm ${one.refunded > 0 || one.status === 'paid' ? 'text-good' : 'text-warn'}`}>{one.refunded > 0 ? `${formatMoney(one.refunded)} back to you` : one.status === 'paid' ? 'Paid' : one.status === 'open' || one.status === 'late' ? 'To pay' : 'Not paid'}</span></span></Link></li>)}</ul></Card>}
                    {offers !== null && <OffersCard home={home.id} offers={offers} zone={zone} />}
                    <GiftCard home={home.id} />
                    <Card title="Next open times">{visits.length === 0 ? <p className="text-ink-soft">None are listed now.</p> : <ul>{visits.map((one) => <li key={one.id} className="border-t border-line py-2.5 font-medium first:border-0">{when(one.start)}</li>)}</ul>}</Card>
                </div>
            </div>
            {home.link && <ShareDialog open={sharing} onClose={() => setSharing(false)} path={home.link} title={home.address} card={{ photo: home.photo ?? null, price: home.price, line: '' }} />}
        </>
    );
}

function Week({ report, first }: { report: Report; first: boolean }) {
    const now = report.numbers;
    const step = (value: number, before: number) => (before === 0 ? null : value >= before ? `${value - before} more` : `${before - value} fewer`);
    const boxes: [string, number, string | null][] = [['Looked', now.people ?? 0, step(now.people ?? 0, now.peopleBefore ?? 0)], ['Asked', now.questions ?? 0, step(now.questions ?? 0, now.questionsBefore ?? 0)], ['Booked', now.booked ?? 0, null], ['Saved', now.saves ?? 0, null]];
    return <li className="border-t border-line first:border-0"><details open={first}><summary className="flex min-h-13 cursor-pointer items-center justify-between gap-3 font-semibold">Week of {formatDate(report.week)}<span className="font-normal text-ink-soft">{people(now.people ?? 0)}</span></summary><dl className="grid grid-cols-2 gap-2.5 pb-3 sm:grid-cols-4">{boxes.map(([label, value, change]) => <div key={label} className="rounded-control bg-canvas px-3.5 py-2.5"><dt className="text-sm text-ink-soft">{label}</dt><dd className="text-xl font-bold">{formatNumber(value)}</dd>{change && <dd className="text-sm text-ink-soft">{change}</dd>}</div>)}</dl>{report.note && <p className="pb-3"><strong className="font-semibold">From your agent: </strong>{report.note}</p>}{report.advice.length > 0 && <ul className="list-disc pb-4 pl-5">{report.advice.map((words) => <li key={words}>{words}</li>)}</ul>}</details></li>;
}

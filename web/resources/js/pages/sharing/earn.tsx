import { Head, Link } from '@inertiajs/react';
import { Check, Copy, HeartHandshake } from '@/ui/icons';
import { useState } from 'react';
import { formatDay, formatMoney, formatNumber } from '@/lib/format';
import type { Card as Home } from '@/pages/search/types';
import { Button, ButtonLink } from '@/ui/button';
import { Badge, Card, Empty, PageTitle } from '@/ui/card';
import { ColumnChart } from '@/ui/charts';
import { Dialog } from '@/ui/dialog';
import { KpiGrid } from '@/ui/kpi';
import { QuickShare } from './networks';
import { PostKit } from './post-kit';
import { Chips, ShareTabs } from './tabs';

type News = { kind: string; tag: string; words: string; home: Home };
type Props = { today: News[]; homes: Home[]; steps: Record<string, number>; shared: number; days: { at: string; total: number }[]; money: { ready: number; pending: number } | null; joined: number; link: string; groups: { id: number; name: string; isManager: boolean; isFirst: boolean }[]; earns: boolean; ad: string | null };
const words: [string, string][] = [['opened', 'Opened'], ['asked', 'Asked'], ['booked', 'Booked'], ['came', 'Came'], ['bought', 'Bought']];

export default function Earn({ today, homes, steps, days, money, joined, link, groups, earns, ad }: Props) {
    const [open, setOpen] = useState<number | null>(() => (typeof window === 'undefined' ? null : Number(new URLSearchParams(window.location.search).get('home')) || null));
    const [why, setWhy] = useState<string | null>(null);
    const [most, setMost] = useState(6);
    const [copied, setCopied] = useState(false);
    const [kind, setKind] = useState('');
    const [suburb, setSuburb] = useState('');
    const kinds = [...new Map(today.map((one) => [one.kind, one.tag])).entries()];
    const suburbs = [...new Set([...today.map((one) => one.home.suburb), ...homes.map((one) => one.suburb)])].filter(Boolean).sort();
    const isHere = (home: Home) => suburb === '' || home.suburb === suburb;
    const news = today.filter((one) => (kind === '' || one.kind === kind) && isHere(one.home));
    const good = homes.filter(isHere);
    const first = groups.find((one) => one.isFirst);
    const copy = () => navigator.clipboard.writeText([ad, link].filter(Boolean).join('\n')).then(() => { setCopied(true); setTimeout(() => setCopied(false), 2500); });
    return (
        <>
            <Head title="Share and earn" />
            <PageTitle title="Share and earn" actions={<><ButtonLink href="/shares" look="line">My shares</ButtonLink><ButtonLink href="/search">Find a home</ButtonLink></>}>Choose a home, press Share, and send it to someone who may like it.</PageTitle>
            <ShareTabs />
            <KpiGrid items={[
                { label: 'People came', value: formatNumber(steps.opened ?? 0), note: 'Through your links', tone: (steps.opened ?? 0) > 0 ? 'good' : 'plain', trend: days.map((one) => one.total), href: '/shares' }, { label: 'Asked an agent', value: formatNumber(steps.asked ?? 0), note: `${formatNumber(steps.booked ?? 0)} booked a visit`, tone: 'plain' },
                ...(money ? [{ label: 'My wallet', value: formatMoney(money.ready), note: money.pending > 0 ? `${formatMoney(money.pending)} pending` : 'Nothing pending', tone: money.ready > 0 ? 'good' as const : 'plain' as const, href: '/wallet' }] : []), { label: 'Joined', value: formatNumber(joined), note: 'After your link', tone: joined > 0 ? 'good' : 'plain' },
            ]} />
            {(kinds.length > 1 || suburbs.length > 1) && <div className="mb-5 flex flex-wrap items-center gap-3">{kinds.length > 1 && <Chips label="Why today" items={[{ key: '', label: 'Everything' }, ...kinds.map(([key, label]) => ({ key, label }))]} value={kind} onChange={setKind} />}{suburbs.length > 1 && <label className="flex items-center gap-2"><span className="font-medium">Suburb</span><select value={suburb} onChange={(event) => setSuburb(event.target.value)} className="min-h-11 rounded-control border border-line-strong bg-surface px-3"><option value="">All suburbs</option>{suburbs.map((one) => <option key={one}>{one}</option>)}</select></label>}</div>}
            {news.length > 0 && <div className="mb-4 lg:mb-5"><Card title="Good to share today"><ul className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">{news.map((one) => <TodayCard key={one.home.id} one={one} onShare={() => { setWhy(one.kind); setOpen(one.home.id); }} />)}</ul></Card></div>}
            <div className="grid gap-4 lg:grid-cols-[1.7fr_1fr] lg:items-start lg:gap-5">
                <Card title="Good homes to share now">{good.length === 0 ? <Empty title="No homes with photos now">New homes come here as soon as they are listed.</Empty> : <ul className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">{good.slice(0, most).map((home) => <li key={home.id} className="flex flex-col overflow-hidden rounded-card border border-line"><Link href={`/property/${home.slug}`} className="block"><img src={home.photos[0]} alt="" loading="lazy" className="aspect-3/2 w-full object-cover" /><span className="block px-3.5 pt-3"><strong className="block font-semibold">{home.price}</strong><span className="block text-ink-soft">{home.address}</span></span></Link><div className="mt-auto px-3.5 pt-2 pb-3.5">{home.bonus ? <div className="mb-2.5"><Badge tone="good">{`SNB: $${home.bonus.toLocaleString('en-AU')}`}</Badge></div> : null}<QuickShare src={`/share/${home.id}`} title={home.address} name={`home-${home.id}`} onMore={() => setOpen(home.id)} /></div></li>)}</ul>}{good.length > most && <Button look="line" className="mt-3 w-full" onClick={() => setMost(good.length)}>Show {good.length - most} more</Button>}{homes.some((home) => home.bonus) && <p className="mt-3 text-sm text-ink-soft">SNB is the money set aside for everyone who shares that home. Who gets it, and if anyone does, depends on the <Link href="/rewards" className="underline">reward rules</Link>.</p>}</Card>
                <div className="grid min-w-0 gap-4 lg:gap-5">
                    <Card title="How far people came"><ol className="grid gap-2.5">{words.map(([key, label]) => { const value = steps[key] ?? 0; const most = Math.max(1, steps.opened ?? 0); return <li key={key} className="grid grid-cols-[4.5rem_1fr_2.5rem] items-center gap-3"><span>{label}</span><span aria-hidden className="h-5 rounded-pill bg-canvas"><span className="block h-full rounded-pill bg-action" style={{ width: value === 0 ? 0 : `${Math.max(6, Math.min(100, (value / most) * 100))}%` }} /></span><strong className="text-right">{formatNumber(value)}</strong></li>; })}</ol></Card>
                    <Card title="My link">{ad && <p className="mb-1.5 font-semibold">{ad}</p>}<p className="wrap-anywhere">{link}</p><p className="mt-1 text-ink-soft">{earns ? 'People who join through it count for you.' : 'We remember who you introduced.'}</p><Button look="line" className="mt-3 w-full" onClick={copy}>{copied ? <Check size={18} aria-hidden /> : <Copy size={18} aria-hidden />}<span aria-live="polite">{copied ? 'Copied' : ad ? 'Copy words and link' : 'Copy my link'}</span></Button></Card>
                    {groups.length > 0 && <Card title="Groups you share for"><ul>{groups.map((one) => <li key={one.id} className="flex min-h-13 items-center gap-3 border-t border-line first:border-0"><HeartHandshake size={20} aria-hidden className="shrink-0 text-ink-soft" /><Link href={one.isManager ? `/group?id=${one.id}` : `/groups/x-${one.id}`} className="flex min-h-11 flex-1 items-center font-medium hover:text-action-dark">{one.name}</Link>{one.isFirst && <Badge tone="info">First choice</Badge>}</li>)}</ul><p className="mt-2 text-sm text-ink-soft">{first ? `What you share counts for ${first.name}, unless you choose Me.` : 'Now you share for yourself. You choose each time.'}</p></Card>}
                    <Card title="Opened each day" note="last 28 days"><ColumnChart title="Opened each day" name="Opened" height={190} labels={days.map((one) => formatDay(one.at))} values={days.map((one) => one.total)} /></Card>
                </div>
            </div>
            <Dialog wide title="Share this home" open={open !== null} onClose={() => { setOpen(null); setWhy(null); }}>{open !== null && <PostKit src={`/share/${open}`} reel={`/share/${open}/reel`} name={`home-${open}`} body={why ? { why } : {}} />}</Dialog>
        </>
    );
}

/** A home, and why today is the day. The reason is also on the picture and in the reel. */
function TodayCard({ one, onShare }: { one: News; onShare: () => void }) {
    return (
        <li className="flex flex-col overflow-hidden rounded-card border border-line">
            <Link href={`/property/${one.home.slug}`} className="relative block"><img src={one.home.photos[0]} alt="" className="aspect-16/9 w-full object-cover" /><span className="absolute top-3 left-3 rounded-control bg-action px-3 py-1.5 font-semibold text-white">{one.tag}</span></Link>
            <div className="flex flex-1 flex-col p-3.5"><p className="font-semibold">{one.words}</p><p className="flex-1 text-ink-soft">{one.home.address}</p><div className="mt-3"><QuickShare src={`/share/${one.home.id}`} body={{ why: one.kind }} title={one.home.address} name={`home-${one.home.id}`} onMore={onShare} /></div></div>
        </li>
    );
}

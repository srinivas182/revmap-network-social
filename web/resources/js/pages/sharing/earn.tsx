import { Head, Link } from '@inertiajs/react';
import { Check, Copy, HeartHandshake } from '@/ui/icons';
import { useState } from 'react';
import { formatDay, formatMoney, formatNumber } from '@/lib/format';
import type { Card as Home } from '@/pages/search/types';
import { Button } from '@/ui/button';
import { Badge, Card, PageTitle } from '@/ui/card';
import { ColumnChart } from '@/ui/charts';
import { Dialog } from '@/ui/dialog';
import { KpiGrid } from '@/ui/kpi';
import { FindHome, grid, HomeCard, HomeList, type Page } from './homes';
import { PostKit } from './post-kit';
import { Chips, ShareTabs } from './tabs';

type News = { kind: string; tag: string; words: string; home: Home };
type Props = { today: News[]; mine: Page | null; fresh: Page; steps: Record<string, number>; shared: number; days: { at: string; total: number }[]; money: { ready: number; pending: number } | null; joined: number; link: string; groups: { id: number; name: string; isManager: boolean; isFirst: boolean }[]; earns: boolean; ad: string | null };
const words: [string, string][] = [['opened', 'Opened'], ['asked', 'Asked'], ['booked', 'Booked'], ['came', 'Came'], ['bought', 'Bought']];

export default function Earn({ today, mine, fresh, steps, days, money, joined, link, groups, earns, ad }: Props) {
    const [open, setOpen] = useState<number | null>(() => (typeof window === 'undefined' ? null : Number(new URLSearchParams(window.location.search).get('home')) || null));
    const [why, setWhy] = useState<string | null>(null);
    const [finding, setFinding] = useState(false);
    const [copied, setCopied] = useState(false);
    const [kind, setKind] = useState('');
    const kinds = [...new Map(today.map((one) => [one.kind, one.tag])).entries()];
    const news = today.filter((one) => kind === '' || one.kind === kind);
    const first = groups.find((one) => one.isFirst);
    const copy = () => navigator.clipboard.writeText([ad, link].filter(Boolean).join('\n')).then(() => { setCopied(true); setTimeout(() => setCopied(false), 2500); });
    return (
        <>
            <Head title="Share and earn" />
            <PageTitle title="Share and earn">Find a home and press a sign under it. It opens with the picture, the words and your own link.</PageTitle>
            <ShareTabs />
            <FindHome onOpen={setOpen} onFind={setFinding} />
            {!finding && <>
            <KpiGrid items={[
                { label: 'People came', value: formatNumber(steps.opened ?? 0), note: 'Through your links', tone: (steps.opened ?? 0) > 0 ? 'good' : 'plain', trend: days.map((one) => one.total), href: '/shares' }, { label: 'Asked an agent', value: formatNumber(steps.asked ?? 0), note: `${formatNumber(steps.booked ?? 0)} booked a visit`, tone: 'plain' },
                ...(money ? [{ label: 'My wallet', value: formatMoney(money.ready), note: money.pending > 0 ? `${formatMoney(money.pending)} pending` : 'Nothing pending', tone: money.ready > 0 ? 'good' as const : 'plain' as const, href: '/wallet' }] : []), { label: 'Joined', value: formatNumber(joined), note: 'After your link', tone: joined > 0 ? 'good' : 'plain' },
            ]} />
            <div className="mb-5 grid gap-4 lg:gap-5">
                {mine !== null && <HomeList title="Your homes" note="for sale and rent first" first={mine} query={{ mine: '1' }} empty="The homes that you list come here by themselves." onOpen={setOpen} />}
                {today.length > 0 && <Card title="Good to share today">{kinds.length > 1 && <div className="mb-3.5"><Chips label="Why today" items={[{ key: '', label: 'Everything' }, ...kinds.map(([key, label]) => ({ key, label }))]} value={kind} onChange={setKind} /></div>}<ul className={grid}>{news.map((one) => <HomeCard key={one.home.id} home={one.home} tag={one.tag} note={one.words} body={{ why: one.kind }} onMore={() => { setWhy(one.kind); setOpen(one.home.id); }} />)}</ul></Card>}
                <HomeList title={mine === null ? 'Just listed' : 'Just listed by others'} first={fresh} query={{ others: '1' }} empty="New homes come here as soon as they are listed." onOpen={setOpen} />
                <p className="text-sm text-ink-soft">SNB is the money set aside for everyone who shares that home. Who gets it, and if anyone does, depends on the <Link href="/rewards" className="underline">reward rules</Link>.</p>
            </div>
            <div className="grid gap-4 lg:grid-cols-2 lg:items-start lg:gap-5">
                    <Card title="How far people came"><ol className="grid gap-2.5">{words.map(([key, label]) => { const value = steps[key] ?? 0; const most = Math.max(1, steps.opened ?? 0); return <li key={key} className="grid grid-cols-[4.5rem_1fr_2.5rem] items-center gap-3"><span>{label}</span><span aria-hidden className="h-5 rounded-pill bg-canvas"><span className="block h-full rounded-pill bg-action" style={{ width: value === 0 ? 0 : `${Math.max(6, Math.min(100, (value / most) * 100))}%` }} /></span><strong className="text-right">{formatNumber(value)}</strong></li>; })}</ol></Card>
                    <Card title="My link">{ad && <p className="mb-1.5 font-semibold">{ad}</p>}<p className="wrap-anywhere">{link}</p><p className="mt-1 text-ink-soft">{earns ? 'People who join through it count for you.' : 'We remember who you introduced.'}</p><Button look="line" className="mt-3 w-full" onClick={copy}>{copied ? <Check size={18} aria-hidden /> : <Copy size={18} aria-hidden />}<span aria-live="polite">{copied ? 'Copied' : ad ? 'Copy words and link' : 'Copy my link'}</span></Button></Card>
                    {groups.length > 0 && <Card title="Groups you share for"><ul>{groups.map((one) => <li key={one.id} className="flex min-h-13 items-center gap-3 border-t border-line first:border-0"><HeartHandshake size={20} aria-hidden className="shrink-0 text-ink-soft" /><Link href={one.isManager ? `/group?id=${one.id}` : `/groups/x-${one.id}`} className="flex min-h-11 flex-1 items-center font-medium hover:text-action-dark">{one.name}</Link>{one.isFirst && <Badge tone="info">First choice</Badge>}</li>)}</ul><p className="mt-2 text-sm text-ink-soft">{first ? `What you share counts for ${first.name}, unless you choose Me.` : 'Now you share for yourself. You choose each time.'}</p></Card>}
                    <Card title="Opened each day" note="last 28 days"><ColumnChart title="Opened each day" name="Opened" height={190} labels={days.map((one) => formatDay(one.at))} values={days.map((one) => one.total)} /></Card>
            </div>
            </>}
            <Dialog wide title="Share this home" open={open !== null} onClose={() => { setOpen(null); setWhy(null); }}>{open !== null && <PostKit src={`/share/${open}`} reel={`/share/${open}/reel`} name={`home-${open}`} body={why ? { why } : {}} />}</Dialog>
        </>
    );
}

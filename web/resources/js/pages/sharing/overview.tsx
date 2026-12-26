import { Head, Link } from '@inertiajs/react';
import { useState } from 'react';
import { formatDay, formatMoney, formatNumber } from '@/lib/format';
import type { Card as Home } from '@/pages/search/types';
import { Button, ButtonLink } from '@/ui/button';
import { Badge, Card, PageTitle } from '@/ui/card';
import { ColumnChart, Donut } from '@/ui/charts';
import { Dialog } from '@/ui/dialog';
import { Face, type Person } from '@/ui/face';
import { Check, CircleCheck, Copy, HeartHandshake } from '@/ui/icons';
import { KpiGrid } from '@/ui/kpi';
import { grid, HomeCard } from './homes';
import { PostKit } from './post-kit';
import { ShareTabs } from './tabs';

type Next = { kind: string; tag: string | null; words: string | null; home: Home };
type Best = { title: string; path: string; people: number; joined: number; asked: number; worked: string[] };
type Props = {
    steps: Record<string, number>; hasShared: boolean; links: number; days: { at: string; total: number }[]; money: { ready: number; pending: number } | null; joined: number; joinedLately: number; link: string; ad: string | null; earns: boolean;
    groups: { id: number; name: string; isManager: boolean; isFirst: boolean }[]; places: { place: string; label: string; people: number }[]; best: Best[]; people: (Person & { at: string })[]; next: Next[];
};
const words: [string, string][] = [['opened', 'Opened'], ['asked', 'Asked'], ['booked', 'Booked'], ['came', 'Came'], ['bought', 'Bought']];
const count = (total: number, one: string, many: string) => `${formatNumber(total)} ${total === 1 ? one : many}`;

export default function Overview({ steps, hasShared, links, days, money, joined, joinedLately, link, ad, earns, groups, places, best, people, next }: Props) {
    const [open, setOpen] = useState<Next | null>(null);
    const [copied, setCopied] = useState(false);
    const copy = () => navigator.clipboard.writeText([ad, link].filter(Boolean).join('\n')).then(() => { setCopied(true); setTimeout(() => setCopied(false), 2500); });
    const opened = steps.opened ?? 0;
    const week = days.slice(-7).reduce((sum, one) => sum + one.total, 0);
    const before = days.slice(-14, -7).reduce((sum, one) => sum + one.total, 0);
    const first = groups.find((one) => one.isFirst);
    const [title, text] = !hasShared ? ['Share your first home', 'Press a sign under a home. It opens with the picture, the words and your own link.'] : week === 0 ? ['Nobody came this week. Share one now', 'One press on a sign under a home is enough.'] : ['Keep it going', `${count(week, 'person', 'people')} came this week. These are good to share today.`];
    return (
        <>
            <Head title="Share and earn" />
            <PageTitle title="Share and earn">What your links brought, and what to share next.</PageTitle>
            <ShareTabs />
            <KpiGrid items={[
                { label: 'People came', value: formatNumber(opened), note: week === before ? `${formatNumber(week)} this week` : `${formatNumber(week)} this week, ${formatNumber(before)} the week before`, tone: week > before ? 'good' : 'plain', trend: days.map((one) => one.total), href: '/shares' },
                { label: 'Asked an agent', value: formatNumber(steps.asked ?? 0), note: `${formatNumber(steps.booked ?? 0)} booked a visit`, tone: (steps.asked ?? 0) > 0 ? 'good' : 'plain' },
                { label: 'Joined', value: formatNumber(joined), note: joinedLately > 0 ? `${formatNumber(joinedLately)} in 28 days` : 'After your link', tone: joinedLately > 0 ? 'good' : 'plain', href: '/network' },
                ...(money ? [{ label: 'My wallet', value: formatMoney(money.ready), note: money.pending > 0 ? `${formatMoney(money.pending)} pending` : 'Nothing pending', tone: money.ready > 0 ? 'good' as const : 'plain' as const, href: '/wallet' }] : [{ label: 'Links', value: formatNumber(links), note: 'That you shared', tone: 'plain' as const, href: '/shares' }]),
            ]} />
            {next.length > 0 && <div className="mb-4 lg:mb-5"><Card title={title} action={{ label: 'All homes', href: '/share/homes' }}><p className="-mt-1 mb-3.5 text-ink-soft">{text}</p><ul className={`${grid} max-sm:[&>li:nth-child(n+3)]:hidden`}>{next.map((one) => <HomeCard key={one.home.id} home={one.home} tag={one.tag ?? undefined} note={one.words ?? undefined} body={one.tag ? { why: one.kind } : undefined} onMore={() => setOpen(one)} />)}</ul></Card></div>}
            <div className="grid gap-4 *:min-w-0 lg:grid-cols-2 lg:gap-5">
                <Card title="Opened each day" note="last 28 days"><ColumnChart title="Opened each day" name="Opened" height={210} labels={days.map((one) => formatDay(one.at))} values={days.map((one) => one.total)} /></Card>
                <Card title="How far people came"><ol className="grid gap-3">{words.map(([key, label]) => { const value = steps[key] ?? 0; const most = Math.max(1, opened); return <li key={key} className="grid grid-cols-[4.5rem_1fr_5rem] items-center gap-3"><span>{label}</span><span aria-hidden className="h-6 rounded-pill bg-canvas"><span className="block h-full rounded-pill bg-action" style={{ width: value === 0 ? 0 : `${Math.max(6, Math.min(100, (value / most) * 100))}%` }} /></span><span className="text-right"><strong>{formatNumber(value)}</strong>{key !== 'opened' && opened > 0 && <span className="text-sm text-ink-soft"> {Math.round((value / opened) * 100)}%</span>}</span></li>; })}</ol></Card>
                <Card title="What worked best" note="people who came" action={best.length > 0 ? { label: 'My shares', href: '/shares' } : undefined}>{best.length === 0 ? <p className="text-ink-soft">Your best posts show here once someone opens a link.</p> : <ol>{best.map((one, at) => <li key={one.path} className="flex items-center gap-3 border-t border-line py-3 first:border-0 first:pt-0 last:pb-0"><span aria-hidden className={`grid size-8 shrink-0 place-items-center rounded-pill font-bold ${at === 0 ? 'bg-[#f0a020] text-ink' : 'bg-canvas text-ink-soft'}`}>{at + 1}</span><div className="min-w-0 flex-1"><Link href={one.path} className="flex min-h-7 items-center font-semibold wrap-anywhere hover:underline">{one.title}</Link><p className="text-sm text-ink-soft">{[one.asked > 0 ? `${formatNumber(one.asked)} asked` : null, one.joined > 0 ? `${formatNumber(one.joined)} joined` : null].filter(Boolean).join(', ') || 'Opened, not more yet'}</p>{one.worked.length > 0 && <p className="flex items-center gap-1.5 text-sm font-medium text-good"><CircleCheck size={14} aria-hidden />{one.worked.join(', ')}</p>}</div><strong className="text-xl">{formatNumber(one.people)}</strong></li>)}</ol>}</Card>
                <Card title="Where they came from">{places.length === 0 ? <p className="text-ink-soft">Facebook, WhatsApp, email and more. It shows here after the first visit.</p> : <Donut what="people" items={places.slice(0, 6).map((one) => ({ label: one.label, value: one.people }))} />}</Card>
                <Card title="Newest people" action={people.length > 0 ? { label: 'Who joined', href: '/network' } : undefined}>{people.length === 0 ? <><p className="text-ink-soft">Friends who join after your link show here.</p><ButtonLink href="/share/invite" look="line" className="mt-3 w-full">Invite people</ButtonLink></> : <ul>{people.map((one) => <li key={one.id} className="flex items-center gap-4 border-t border-line py-3 pl-1 first:border-0 first:pt-1 last:pb-0"><Face person={one} size={40} /><div className="min-w-0 flex-1"><p className="truncate font-semibold">{one.name}</p><p className="text-sm text-ink-soft">{one.label}</p></div><span className="text-sm text-ink-soft">{formatDay(one.at.slice(0, 10))}</span></li>)}</ul>}</Card>
                <div className="grid content-start gap-4 lg:gap-5">
                    <Card title="My link">{ad && <p className="mb-1.5 font-semibold">{ad}</p>}<p className="wrap-anywhere">{link}</p><p className="mt-1 text-ink-soft">{earns ? 'People who join through it count for you.' : 'We remember who you introduced.'}</p><Button look="line" className="mt-3 w-full" onClick={copy}>{copied ? <Check size={18} aria-hidden /> : <Copy size={18} aria-hidden />}<span aria-live="polite">{copied ? 'Copied' : ad ? 'Copy words and link' : 'Copy my link'}</span></Button></Card>
                    {groups.length > 0 && <Card title="Groups you share for"><ul>{groups.map((one) => <li key={one.id} className="flex min-h-13 items-center gap-3 border-t border-line first:border-0"><HeartHandshake size={20} aria-hidden className="shrink-0 text-ink-soft" /><Link href={one.isManager ? `/group?id=${one.id}` : `/groups/x-${one.id}`} className="flex min-h-11 flex-1 items-center font-medium hover:text-action-dark">{one.name}</Link>{one.isFirst && <Badge tone="info">First choice</Badge>}</li>)}</ul><p className="mt-2 text-sm text-ink-soft">{first ? `What you share counts for ${first.name}, unless you choose Me.` : 'Now you share for yourself. You choose each time.'}</p></Card>}
                </div>
            </div>
            <Dialog wide title="Share this home" open={open !== null} onClose={() => setOpen(null)}>{open !== null && <PostKit src={`/share/${open.home.id}`} reel={`/share/${open.home.id}/reel`} name={`home-${open.home.id}`} body={open.tag ? { why: open.kind } : {}} />}</Dialog>
        </>
    );
}

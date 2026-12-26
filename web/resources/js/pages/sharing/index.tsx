import { Head, Link } from '@inertiajs/react';
import { CircleCheck, Download, QrCode, Share2 } from '@/ui/icons';
import { useState } from 'react';
import { formatDateTime, formatDay, formatMoney, formatNumber } from '@/lib/format';
import { Button, ButtonLink } from '@/ui/button';
import { Badge, Card, Empty, PageTitle } from '@/ui/card';
import { ColumnChart, RankBars } from '@/ui/charts';
import { KpiGrid } from '@/ui/kpi';
import { ShareDialog } from '@/ui/public/share-dialog';
import { ShareTabs } from './tabs';

type Row = { worked: string[]; id: number | null; link: string | null; path: string | null; title: string; for: string | null; visits: number; people: number; joined: number; steps: Record<'asked' | 'booked' | 'came' | 'bought', number>; pending: number | null; earned: number | null; events: string[]; last: string | null };
type Props = { rows: Row[]; pending: number; earned: number; hasMoney: boolean; places: { place: string; label: string; people: number; opened: number }[]; shared: number; people: number; opened: number; joined: number; days: { at: string; total: number }[] };

/** From share to earned. The money is the money in the wallet, to the cent. */
export default function Shares({ rows, pending, earned, hasMoney, places, shared, people, opened, joined, days }: Props) {
    const [again, setAgain] = useState<Row | null>(null);
    const [most, setMost] = useState(15);
    const links = rows.filter((one) => one.id !== null);
    const others = rows.filter((one) => one.id === null);
    return (
        <>
            <Head title="My shares" />
            <PageTitle title="My shares" actions={<><a href="/shares/table" className="inline-flex min-h-11 items-center justify-center gap-2 rounded-control border border-line-strong bg-surface px-5 font-semibold hover:bg-canvas"><Download size={18} aria-hidden />Download</a><ButtonLink href="/search">Find a home</ButtonLink></>}>Each link, from the first person who opened it to what you earned.</PageTitle>
            <ShareTabs />
            <KpiGrid items={[
                { label: 'People', value: formatNumber(people), note: `Opened ${formatNumber(opened)} times`, tone: people > 0 ? 'good' : 'plain', trend: days.map((one) => one.total) },
                { label: 'Joined', value: formatNumber(joined), note: 'After your link', tone: joined > 0 ? 'good' : 'plain' },
                ...(hasMoney ? [{ label: 'Pending', value: formatMoney(pending), note: 'Waits for a sale or a check', tone: 'plain' as const, href: '/rewards' }, { label: 'Earned', value: formatMoney(earned), note: 'The same as in your wallet', tone: earned > 0 ? 'good' as const : 'plain' as const, href: '/wallet' }] : [{ label: 'Links', value: formatNumber(shared), note: 'Made by you', tone: 'plain' as const }]),
            ]} />
            {rows.length === 0 ? <Card><Empty title="Nothing shared yet">Open a home, press Share, and send it to someone who may like it.</Empty></Card> : (
                <div className="grid gap-4 lg:gap-5">
                    <div className="grid gap-4 lg:grid-cols-[1.6fr_1fr] lg:gap-5">
                        <Card title="Opened each day" note="last 28 days"><ColumnChart title="Opened each day" name="Opened" labels={days.map((one) => formatDay(one.at))} values={days.map((one) => one.total)} /></Card>
                        <Card title="Where people found it">{places.length > 0 ? <RankBars items={places.map((one) => ({ label: one.label, value: one.people }))} /> : <p className="text-ink-soft">Nobody opened a link yet.</p>}<p className="mt-3 text-sm text-ink-soft">We count who opens a link. Social networks do not tell us who only saw your post.</p></Card>
                    </div>
                    <Card title="Your links" note={`${formatNumber(shared)} in all`}>
                        <Table rows={links.slice(0, most)} others={others} hasMoney={hasMoney} pending={pending} earned={earned} onShare={setAgain} />
                        {links.length > most && <Button look="line" className="mt-4 w-full" onClick={() => setMost(most + 30)}>Show more</Button>}
                    </Card>
                </div>
            )}
            {again?.path && <ShareDialog open onClose={() => setAgain(null)} path={again.path} title={again.title} />}
        </>
    );
}

const steps = [['asked', 'Asked'], ['booked', 'Booked'], ['came', 'Came'], ['bought', 'Bought']] as const;
const zero = (value: number) => <span className={value === 0 ? 'text-ink-soft' : ''}>{formatNumber(value)}</span>;
const money = (value: number | null) => (value === null ? <span className="text-sm text-ink-soft">To the group</span> : <span className={value === 0 ? 'text-ink-soft' : 'font-semibold'}>{formatMoney(value)}</span>);

function Table({ rows, others, hasMoney, pending, earned, onShare }: { rows: Row[]; others: Row[]; hasMoney: boolean; pending: number; earned: number; onShare: (row: Row) => void }) {
    const buttons = (one: Row) => <div className="grid grid-cols-2 gap-2"><Button look="line" className="px-3 xl:px-0" aria-label={`Share ${one.title} again`} onClick={() => onShare(one)}><Share2 size={18} aria-hidden className="shrink-0" /><span className="xl:sr-only">Share</span></Button><ButtonLink look="line" className="px-3 xl:px-0" href={`/shares/${one.id}/print`} aria-label={`QR code for ${one.title}`}><QrCode size={18} aria-hidden className="shrink-0" /><span className="xl:sr-only">QR code</span></ButtonLink></div>;
    return (
        <>
            <ul className="xl:hidden">{rows.map((one) => (
                <li key={one.id} className="border-t border-line py-4 first:border-0 first:pt-0">
                    <Title one={one} />
                    <dl className="mt-3 grid grid-cols-4 gap-x-2 gap-y-3">{([['People', one.people], ['Opened', one.visits], ['Joined', one.joined], ...steps.map(([key, label]) => [label, one.steps[key]] as const)] as const).map(([label, value]) => <div key={label}><dt className="text-sm text-ink-soft">{label}</dt><dd className="text-lg font-semibold">{zero(value)}</dd></div>)}</dl>
                    {hasMoney && <dl className="mt-3 grid grid-cols-2 gap-2"><div className="rounded-control bg-canvas px-3 py-2"><dt className="text-sm text-ink-soft">Pending</dt><dd>{money(one.pending)}</dd></div><div className="rounded-control bg-canvas px-3 py-2"><dt className="text-sm text-ink-soft">Earned</dt><dd>{money(one.earned)}</dd></div></dl>}
                    <div className="mt-3">{buttons(one)}</div>
                </li>
            ))}{others.map((one) => <li key={one.title} className="border-t border-line py-4"><Title one={one} /><dl className="mt-3 grid grid-cols-2 gap-2"><div className="rounded-control bg-canvas px-3 py-2"><dt className="text-sm text-ink-soft">Pending</dt><dd>{money(one.pending)}</dd></div><div className="rounded-control bg-canvas px-3 py-2"><dt className="text-sm text-ink-soft">Earned</dt><dd>{money(one.earned)}</dd></div></dl></li>)}
                {hasMoney && <li className="flex flex-wrap justify-between gap-x-6 gap-y-1 border-t border-line pt-4 font-semibold"><span>All together</span><span>{formatMoney(pending)} pending, {formatMoney(earned)} earned</span></li>}
            </ul>
            <table className="hidden w-full xl:table">
                <caption className="sr-only">Your links, from opened to earned</caption>
                <thead><tr className="border-b border-line text-ink-soft">{['Page', 'People', 'Opened', 'Joined', ...steps.map(([, label]) => label), ...(hasMoney ? ['Pending', 'Earned'] : []), 'Share'].map((label, at) => <th key={label} scope="col" className={`py-2.5 pr-3 font-medium ${at === 0 ? 'text-left' : 'text-right'} last:pr-0`}>{label}</th>)}</tr></thead>
                <tbody>
                    {rows.map((one) => <tr key={one.id} className="border-b border-line align-top *:py-3 *:pr-3 [&>td:last-child]:pr-0"><td className="max-w-96 min-w-64"><Title one={one} /></td>{[one.people, one.visits, one.joined, ...steps.map(([key]) => one.steps[key])].map((value, at) => <td key={at} className="text-right tabular-nums">{zero(value)}</td>)}{hasMoney && <><td className="text-right tabular-nums">{money(one.pending)}</td><td className="text-right tabular-nums">{money(one.earned)}</td></>}<td className="w-28">{buttons(one)}</td></tr>)}
                    {others.map((one) => <tr key={one.title} className="border-b border-line align-top *:py-3 *:pr-3"><td colSpan={8}><Title one={one} /></td><td className="text-right tabular-nums">{money(one.pending)}</td><td className="text-right tabular-nums">{money(one.earned)}</td><td /></tr>)}
                </tbody>
                {hasMoney && <tfoot><tr className="font-bold *:pt-3.5 *:pr-3"><th scope="row" colSpan={8} className="text-left">All together</th><td className="text-right tabular-nums">{formatMoney(pending)}</td><td className="text-right tabular-nums">{formatMoney(earned)}</td><td /></tr></tfoot>}
            </table>
        </>
    );
}

/** The page, and for which event the money came. */
function Title({ one }: { one: Row }) {
    return (
        <div className="min-w-0">
            <div className="flex flex-wrap items-center gap-x-2.5">{one.path ? <Link href={one.path} className="inline-flex min-h-11 items-center font-semibold wrap-anywhere text-action-dark hover:underline">{one.title}</Link> : <span className="font-semibold">{one.title}</span>}{one.for && <Badge tone="info">For {one.for}</Badge>}</div>{one.worked.length > 0 && <p className="flex items-center gap-1.5 text-sm font-medium text-good"><CircleCheck size={15} aria-hidden />People came from {one.worked.join(', ')}</p>}
            {one.events.map((words) => <p key={words} className="text-sm wrap-anywhere text-ink-soft">{words}</p>)}
            {one.id !== null && <p className="text-sm text-ink-soft">{one.last ? `Last opened ${formatDateTime(one.last)}` : 'Not opened yet'}</p>}
        </div>
    );
}

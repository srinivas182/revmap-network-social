import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';
import { formatDate, formatDay, formatMoney, formatNumber, formatShortDay } from '@/lib/format';
import { ButtonLink } from '@/ui/button';
import { Card, Empty, Notice, PageTitle } from '@/ui/card';
import { ColumnChart, Donut } from '@/ui/charts';
import { CopyButton } from '@/ui/copy-button';
import { Face, roleColour, type Person } from '@/ui/face';
import { ChevronLeft, ChevronRight, Download, Search, UserPlus } from '@/ui/icons';
import { KpiGrid } from '@/ui/kpi';
import { Chips, ShareTabs } from '../sharing/tabs';
import { MessageButton } from './message';

type Row = Person & { at: string; from: string | null; brought: number; thread: number | null };
type Paid = { id: number; person: string; label: string; level: number; share: string; cents: number; at: string; readyAt: string; isReady: boolean };
type Subscriptions = { levels: string[]; ready: number; coming: number; payments: Paid[] };
type Props = { by: { name: string; label: string } | null; subscriptions: Subscriptions | null; period: string; role: string | null; search: string; page: number; pages: number; found: number; all: number; now: number; before: number | null; further: number; here: number; opened: number; roles: { key: string; label: string; total: number }[]; weeks: { at: string; total: number }[]; people: Row[]; link: string; ad: string | null; mayWrite: boolean; forGroups: Record<string, number> };
const periods = [{ key: '30', label: '30 days' }, { key: '90', label: '90 days' }, { key: '365', label: 'Year' }, { key: 'all', label: 'Ever' }];

/** Everyone who joined after the link of this member: who they are, when, after which page, and whom they brought. */
export default function Network(props: Props) {
    const { period, role, search, page, pages, found, all, now, before, further, here, opened, roles, weeks, people, link, mayWrite, forGroups, subscriptions } = props;
    const [words, setWords] = useState(search);
    const go = (change: Record<string, string | number | null>) => router.get('/network', Object.fromEntries(Object.entries({ period, role, search, ...change }).filter(([, value]) => value !== null && value !== '')) as Record<string, string>, { preserveState: true, preserveScroll: true });
    const change = before === null ? 'Since you started' : before === 0 ? (now > 0 ? 'All new' : 'Nobody yet') : now === before ? 'The same as before' : `${now > before ? '+' : ''}${now - before} against before`;
    const query = new URLSearchParams(Object.entries({ period, role: role ?? '', search }).filter(([, value]) => value !== '')).toString();
    return (
        <>
            <Head title="Who joined" />
            <PageTitle title="Who joined with your link" actions={<><a href={`/network/table?${query}`} className="inline-flex min-h-11 items-center justify-center gap-2 rounded-control border border-line-strong bg-surface px-5 font-semibold hover:bg-canvas"><Download size={18} aria-hidden />Download</a><ButtonLink href="/share/invite"><UserPlus size={18} aria-hidden />Invite people</ButtonLink></>}>The people you brought, and what they do here.</PageTitle>
            <ShareTabs />
            {props.by && <p className="mb-4">You joined through <strong className="font-semibold">{props.by.name}</strong>, {props.by.label.toLowerCase()}.</p>}
            <KpiGrid items={[
                { label: 'Joined', value: formatNumber(now), note: change, tone: before !== null && now > before ? 'good' : 'plain', trend: weeks.map((one) => one.total) },
                { label: 'People you brought', value: formatNumber(all), note: `Out of ${formatNumber(opened)} who opened a link`, tone: 'plain' },
                { label: 'Further down', value: formatNumber(further), note: 'Brought by your people', tone: further > 0 ? 'good' : 'plain', href: '/network/tree' },
                { label: 'Here this month', value: formatNumber(here), note: all === 0 ? 'Nobody yet' : `${Math.round((here / all) * 100)}% of your people`, tone: 'plain' },
            ]} />
            {Object.keys(forGroups).length > 0 && <div className="mb-4"><Notice>{Object.entries(forGroups).map(([name, total]) => `${formatNumber(total)} ${total === 1 ? 'person' : 'people'} joined through links you shared for ${name}. They count for the group, so they are not in your list.`).join(' ')} When you share, choose Me to count people for yourself.</Notice></div>}
            {subscriptions && <FromSubscriptions {...subscriptions} />}
            {all === 0 ? (
                <Card><Empty title="Nobody joined yet" icon={UserPlus} action={{ label: 'Choose a post to share', href: '/share/invite' }}>Share your link with people who may like it. Everyone who joins comes here by themselves.</Empty><div className="mx-auto max-w-md rounded-control bg-canvas p-4 text-center"><p className="mb-3 font-medium wrap-anywhere">{link}</p><CopyButton text={link} name="my link" label="Copy my link" /></div></Card>
            ) : (
                <>
                    <div className="mb-4 grid gap-4 lg:mb-5 lg:grid-cols-[1.5fr_1fr] lg:gap-5">
                        <Card title="Joined each week" note="last 12 weeks"><ColumnChart title="Joined each week" name="Joined" height={200} labels={weeks.map((one) => formatDay(one.at))} values={weeks.map((one) => one.total)} /></Card>
                        <Card title="What they do here" note={periods.find((one) => one.key === period)?.label}>{roles.length > 0 ? <Donut what="people" items={roles.slice(0, 6).map((one) => ({ label: one.label, value: one.total }))} /> : <p className="text-ink-soft">Nobody joined in this time.</p>}</Card>
                    </div>
                    <Card title="Your people" note={`${formatNumber(found)} found`}>
                        <div className="mb-4 grid gap-3">
                            <div className="flex flex-wrap items-center justify-between gap-3">
                                <Chips label="When they joined" items={periods} value={period} onChange={(key) => go({ period: key, page: null })} />
                                <form role="search" onSubmit={(event) => { event.preventDefault(); go({ search: words, page: null }); }} className="flex w-full gap-2 sm:w-auto"><label className="sr-only" htmlFor="find">First name</label><input id="find" value={words} onChange={(event) => setWords(event.target.value)} placeholder="First name" className="min-h-11 min-w-0 flex-1 rounded-control border border-line-strong px-3.5 sm:w-52" /><button type="submit" aria-label="Find" className="grid size-11 shrink-0 place-items-center rounded-control bg-action text-white"><Search size={18} aria-hidden /></button></form>
                            </div>
                            {roles.length > 1 && <Chips label="Role" items={[{ key: '', label: 'Every role', total: now }, ...roles.map((one) => ({ key: one.key, label: one.label, total: one.total }))]} value={role ?? ''} onChange={(key) => go({ role: key || null, page: null })} />}
                        </div>
                        {people.length === 0 ? <Empty title="Nobody here">Choose a longer time or another role.</Empty> : <People rows={people} mayWrite={mayWrite} />}
                        {pages > 1 && <nav aria-label="Pages" className="mt-4 flex items-center justify-center gap-3"><button type="button" disabled={page <= 1} onClick={() => go({ page: page - 1 })} aria-label="Page before" className="grid size-11 place-items-center rounded-control border border-line-strong disabled:opacity-40"><ChevronLeft size={18} aria-hidden /></button><span>{page} of {pages}</span><button type="button" disabled={page >= pages} onClick={() => go({ page: page + 1 })} aria-label="Next page" className="grid size-11 place-items-center rounded-control border border-line-strong disabled:opacity-40"><ChevronRight size={18} aria-hidden /></button></nav>}
                    </Card>
                    <p className="mt-4 text-sm text-ink-soft">You see a first name and one letter, because people choose for themselves what they show. Agents and groups work in public, so you see their whole name.</p>
                </>
            )}
        </>
    );
}

/** Money from the subscriptions of people under you, with the step they stand on. */
function FromSubscriptions({ levels, ready, coming, payments }: Subscriptions) {
    return (
        <Card title="From subscriptions" note={levels.length > 0 ? `${levels.join(', ')} for steps 1 to ${levels.length}` : undefined} className="mb-4 lg:mb-5">
            {payments.length === 0 ? <p className="text-ink-soft">When an agent or an agency that joined with your link pays a subscription, your part shows here. Free days bring nothing yet.</p> : <>
                <p className="mb-3">Ready: <strong>{formatMoney(ready)}</strong>. On its way: <strong>{formatMoney(coming)}</strong>.</p>
                <ul>{payments.map((one) => <li key={one.id} className="flex flex-wrap items-center justify-between gap-x-4 gap-y-1 border-t border-line py-3"><span><strong className="font-semibold">{one.person}</strong><span className="block text-sm text-ink-soft">{one.label}, step {one.level}, {one.share} of the payment, {formatDate(one.at)}</span></span><span className="text-right"><strong className="tabular-nums">{formatMoney(one.cents)}</strong><span className={`block text-sm ${one.isReady ? 'text-good' : 'text-ink-soft'}`}>{one.isReady ? 'In your wallet' : `Ready on ${formatDate(one.readyAt)}`}</span></span></li>)}</ul>
            </>}
        </Card>
    );
}

const Sign = ({ one }: { one: Row }) => <span className="inline-flex items-center gap-2 rounded-pill px-2.5 py-1 text-sm font-semibold whitespace-nowrap" style={{ color: roleColour[one.role], background: `${roleColour[one.role] ?? '#64748b'}14` }}>{one.label}</span>;
const Name = ({ one }: { one: Row }) => (one.link ? <Link href={one.link} className="-my-2.5 inline-block py-2.5 font-semibold hover:text-action-dark hover:underline">{one.name}</Link> : <strong className="font-semibold">{one.name}</strong>);

function People({ rows, mayWrite }: { rows: Row[]; mayWrite: boolean }) {
    return (
        <>
            <ul className="grid gap-3 lg:hidden">{rows.map((one) => (
                <li key={one.id} className="flex items-center gap-4 rounded-2xl border border-line p-3.5"><Face person={one} size={46} /><div className="min-w-0 flex-1"><Name one={one} /><p className="mt-0.5 text-sm text-ink-soft">{one.label}, {formatShortDay(one.at)}{one.brought > 0 ? `. Brought ${one.brought}` : ''}</p></div>{mayWrite && <MessageButton person={one} thread={one.thread} />}</li>
            ))}</ul>
            <table className="hidden w-full lg:table">
                <caption className="sr-only">People who joined with your link</caption>
                <thead><tr className="border-b border-line text-left text-ink-soft">{['Person', 'Role', 'Joined', 'After', 'Brought', 'Chat'].map((label, at) => <th key={label} scope="col" className={`py-2.5 pr-4 font-medium last:pr-0 ${at > 3 ? 'text-right' : ''}`}>{at === 5 && !mayWrite ? <span className="sr-only">{label}</span> : label}</th>)}</tr></thead>
                <tbody>{rows.map((one) => (
                    <tr key={one.id} className="border-b border-line last:border-0 hover:bg-canvas [&>td]:py-3 [&>td]:pr-4 [&>td:last-child]:pr-0">
                        <td><span className="flex items-center gap-4 pl-1"><Face person={one} /><Name one={one} /></span></td><td><Sign one={one} /></td><td className="whitespace-nowrap">{formatShortDay(one.at)}</td><td className="max-w-72 truncate text-ink-soft">{one.from ?? 'Your own link'}</td><td className="text-right font-semibold tabular-nums">{one.brought > 0 ? formatNumber(one.brought) : <span className="font-normal text-ink-soft">0</span>}</td><td className="text-right">{mayWrite && <MessageButton person={one} thread={one.thread} />}</td>
                    </tr>
                ))}</tbody>
            </table>
        </>
    );
}

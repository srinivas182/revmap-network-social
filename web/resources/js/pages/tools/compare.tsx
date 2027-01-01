import { Head, Link, router } from '@inertiajs/react';
import { useState, useSyncExternalStore, type ReactNode } from 'react';
import { landSize, type Card as Home } from '@/pages/search/types';
import { Button, ButtonLink } from '@/ui/button';
import { Badge, Card } from '@/ui/card';
import { Dialog } from '@/ui/dialog';
import { CircleCheck, House, Plus, TriangleAlert } from '@/ui/icons';
import { MarkFace, markGrounds, markWords, nearest } from '@/ui/mark-face';
import { useBuyer } from './buyer';
import { verdicts, type Brief, type Place } from './check';
import { useCosts } from './cost-table';
import { WhoBuys } from './cost-to-buy';
import { fitOf, together } from './look';
import { dollars, Slide } from './sum-parts';

type Row = { at: string; home: Place; isHere: boolean; market: string | null; mine: Brief | null; others: (Brief & { name: string })[] };
type Props = { rows: Row[]; homes: { at: string; address: string; photo: string | null; checked: boolean }[]; chosen: string[]; titles: Record<string, string>; tastes: Record<string, string> };

/** What matters to someone stays the same from home to home. Only this browser knows it. */
const spot = 'sre-what-matters';
const listeners = new Set<() => void>();
const readLoved = () => { try { return localStorage.getItem(spot) ?? 'quiet,sun'; } catch { return 'quiet,sun'; } };
function useLoved(): [string[], (key: string) => void] {
    const loved = useSyncExternalStore((tell) => { listeners.add(tell); return () => { listeners.delete(tell); }; }, readLoved, () => 'quiet,sun').split(',').filter(Boolean);
    return [loved, (key) => { try { localStorage.setItem(spot, (loved.includes(key) ? loved.filter((one) => one !== key) : [...loved, key]).join(',')); } catch { /* A private window may not allow it. */ } listeners.forEach((tell) => tell()); }];
}

const Cell = ({ score }: { score: number | null }) => score === null ? <span className="grid min-h-11 place-items-center rounded-xl bg-canvas text-sm text-ink-soft">Not looked at</span>
    : <span className="flex min-h-11 items-center justify-center gap-1.5 rounded-xl px-1 font-semibold text-white max-sm:text-sm" style={{ background: markGrounds[nearest(score)] }}><MarkFace mark={nearest(score)} size={22} />{markWords[nearest(score)]}</span>;

export default function Compare({ rows, homes, chosen, titles, tastes }: Props) {
    const [choosing, setChoosing] = useState(false);
    const [picked, setPicked] = useState(chosen);
    const [loved, love] = useLoved();
    const mates = [...new Set(rows.flatMap((one) => one.others.map((two) => two.name)))];
    const [whose, setWhose] = useState('me');
    // My own marks, those of one other person, or all of us together.
    const tasteOf = (one: Row): Record<string, number | null> | undefined => whose === 'me' ? one.mine?.tastes : whose === 'all' ? together([one.mine?.tastes, ...one.others.map((two) => two.tastes)]) : one.others.find((two) => two.name === whose)?.tastes;
    const views = rows.map(tasteOf);
    const fits = views.map((one) => fitOf(one, loved));
    const top = Math.max(-1, ...fits.map((one) => one ?? -1));
    const known = fits.filter((one) => one !== null).length;
    const order = Object.entries(tastes).sort(([one], [two]) => Number(loved.includes(two)) - Number(loved.includes(one))).filter(([key]) => loved.includes(key) || views.some((one) => one?.[key] != null));
    const grid = { gridTemplateColumns: `repeat(${Math.max(1, rows.length)}, minmax(0, 1fr))` };
    const go = () => { setChoosing(false); router.get('/compare', { homes: picked.join(',') }); };
    return (
        <>
            <Head title="Which home fits me?" />
            <div className="flex flex-wrap items-end justify-between gap-3"><div><h1 className="text-3xl font-bold tracking-tight">Which one fits you?</h1><p className="mt-1 text-ink-soft">Press what matters most to you.</p></div><Button look="line" className="min-h-12 rounded-2xl max-sm:w-full" onClick={() => setChoosing(true)}><Plus size={19} aria-hidden />Choose homes</Button></div>
            <div role="group" aria-label="What matters most" className="mt-4 flex flex-wrap gap-2">{Object.entries(tastes).map(([key, label]) => <button key={key} type="button" aria-pressed={loved.includes(key)} onClick={() => love(key)} className={`min-h-11 rounded-pill px-4.5 font-semibold ${loved.includes(key) ? 'bg-side text-white' : 'bg-surface ring-1 ring-line hover:bg-line'}`}>{label}</button>)}</div>
            {mates.length > 0 && <div role="group" aria-label="Whose marks" className="mt-4 inline-flex max-w-full overflow-x-auto rounded-pill bg-surface p-1 ring-1 ring-line">{[['me', 'Mine'], ...mates.slice(0, 4).map((name) => [name, name]), ['all', mates.length === 1 ? 'Both of us' : 'All of us']].map(([key = '', label]) => <button key={key} type="button" aria-pressed={whose === key} onClick={() => setWhose(key)} className={`min-h-11 shrink-0 rounded-pill px-4.5 font-semibold ${whose === key ? 'bg-action text-white' : 'hover:bg-canvas'}`}>{label}</button>)}</div>}
            {rows.length === 0 ? (
                <section className="mt-5 rounded-3xl bg-linear-to-br from-[#1b3f6e] to-[#0b6cf0] px-6 py-12 text-center text-white"><House size={64} aria-hidden className="mx-auto opacity-80" /><h2 className="mt-4 text-2xl font-bold">No homes to compare yet</h2><p className="mx-auto mt-2 max-w-md text-white/90">Add two homes, on SRE or not, and rate each in about two minutes.</p><ButtonLink href="/my-homes" look="line" className="mt-6 min-h-13 rounded-2xl border-0">Add a home</ButtonLink></section>
            ) : <>
                <section aria-label="Homes side by side" className="mt-5 rounded-3xl border border-line bg-surface p-3 sm:p-6">
                    <div className="grid gap-2 sm:gap-4" style={grid}>{rows.map((one, index) => { const fit = fits[index] ?? null; const best = known > 1 && fit !== null && fit === top; return (
                        <Link key={one.at} href={`/home-check/${one.at}`} className={`group relative block h-60 overflow-hidden rounded-2xl bg-linear-to-b from-[#1b3f6e] to-[#14263f] text-white transition sm:h-80 sm:rounded-3xl ${best ? 'ring-4 ring-action' : ''}`}>
                            {one.home.photos[0] ? <img src={one.home.photos[0]} alt="" className="absolute inset-0 size-full object-cover transition duration-500 group-hover:scale-104" /> : <House size={56} aria-hidden className="absolute top-2/5 left-1/2 -translate-1/2 opacity-50" />}
                            <span aria-hidden className="absolute inset-x-0 bottom-0 h-3/4 bg-linear-to-t from-[#0b1220]/95 to-transparent" />
                            {(best || !one.isHere) && <span className={`absolute top-2 left-2 rounded-pill px-2.5 py-1 text-sm font-semibold sm:top-3.5 sm:left-3.5 sm:px-3.5 ${best ? 'bg-action' : 'bg-white text-ink'}`}>{best ? <>Best<span className="max-sm:sr-only"> match</span></> : one.home.isOwn ? 'My home' : 'Not on SRE'}</span>}
                            <span className="absolute inset-x-2.5 bottom-2.5 sm:inset-x-4.5 sm:bottom-4"><strong className="line-clamp-3 text-sm leading-tight font-semibold sm:text-lg">{one.home.address}</strong><span className="mt-1 block text-2xl leading-none font-bold tabular-nums sm:text-4xl">{fit === null ? <span className="text-base sm:text-xl">Look at it first</span> : <>{fit}%</>}</span></span>
                        </Link>); })}</div>
                    {order.map(([key, label]) => <div key={key} className="mt-4"><p className={`text-sm font-semibold sm:text-base ${loved.includes(key) ? '' : 'text-ink-soft'}`}>{label}{loved.includes(key) && <span className="sr-only">, matters to you</span>}</p><div className="mt-1.5 grid gap-2 sm:gap-4" style={grid}>{rows.map((one, at) => <Cell key={one.at} score={views[at]?.[key] ?? null} />)}</div></div>)}
                    <div className="mt-4"><p className="text-sm font-semibold sm:text-base">Check first</p><div className="mt-1.5 grid items-start gap-2 max-sm:text-sm sm:gap-4" style={grid}>{rows.map((one) => <p key={one.at} className="wrap-anywhere">{one.mine === null ? '–' : one.mine.bad.length === 0 ? <span className="inline-flex items-center gap-1.5 font-medium text-good"><CircleCheck size={16} aria-hidden />Nothing bad</span> : <span className="font-medium text-bad"><TriangleAlert size={15} aria-hidden className="mr-1 inline" />{one.mine.bad.slice(0, 3).join(', ')}{one.mine.bad.length > 3 && ` and ${one.mine.bad.length - 3} more`}</span>}</p>)}</div></div>
                </section>
                <More rows={rows} titles={titles} />
            </>}
            <Dialog title="Choose up to four homes" open={choosing} onClose={() => setChoosing(false)}>
                {homes.length === 0 ? <p>Add a home first.</p> : <><ul className="grid max-h-[55vh] gap-2 overflow-y-auto">{homes.map((one) => { const on = picked.includes(one.at); return <li key={one.at}><label className="flex min-h-16 cursor-pointer items-center gap-3 rounded-2xl border border-line px-3 py-1.5 has-checked:border-action has-checked:bg-action-soft"><input type="checkbox" checked={on} disabled={!on && picked.length >= 4} onChange={() => setPicked(on ? picked.filter((two) => two !== one.at) : [...picked, one.at])} className="size-5 shrink-0 accent-action" />{one.photo ? <img src={one.photo} alt="" loading="lazy" className="size-12 shrink-0 rounded-xl object-cover" /> : <span className="grid size-12 shrink-0 place-items-center rounded-xl bg-canvas"><House size={22} aria-hidden /></span>}<span className="flex-1">{one.address}</span>{one.checked && <Badge tone="good">Looked at</Badge>}</label></li>; })}</ul><Button className="mt-4 w-full" disabled={picked.length === 0} onClick={go}>Compare {picked.length}</Button></>}
            </Dialog>
        </>
    );
}

/** The numbers behind it, for who wants them: each part, the partner, and what it costs to buy. */
function More({ rows, titles }: { rows: Row[]; titles: Record<string, string> }) {
    const [buyer, setBuyer] = useBuyer();
    const costs = useCosts(rows.filter((one) => one.isHere && one.market === 'buy').map((one) => one.home as unknown as Home));
    const mates = [...new Set(rows.flatMap((one) => one.others.map((two) => two.name)))];
    const cost = (one: Row) => costs.get(Number(one.home.id));
    const number = (score: number | null | undefined) => (score == null ? '–' : <strong className="tabular-nums">{score.toFixed(1)}</strong>);
    const lines: [string, (one: Row) => ReactNode][] = [
        ['My score', (one) => number(one.mine?.score)],
        ...mates.map((name): [string, (one: Row) => ReactNode] => [`Score of ${name}`, (one) => number(one.others.find((two) => two.name === name)?.score)]),
        ...Object.entries(titles).map(([key, title]): [string, (one: Row) => ReactNode] => [title, (one) => number(one.mine?.parts[key])]),
        ['Do I want it?', (one) => one.mine?.verdict ? <Badge tone={one.mine.verdict === 'yes' ? 'good' : one.mine.verdict === 'no' ? 'bad' : 'warn'}>{verdicts[one.mine.verdict]}</Badge> : '–'],
        ['Price', (one) => one.home.price || '–'],
        ['Beds, baths, cars', (one) => [one.home.beds, one.home.baths, one.home.cars].map((value) => value ?? '–').join(', ')],
        ['Land', (one) => (one.home.land ? landSize(one.home.land) : '–')],
        ...(rows.some((one) => one.home.house) ? [['House', (one: Row) => (one.home.house ? `${one.home.house} m²` : '–')] as [string, (one: Row) => ReactNode]] : []),
        ...(rows.some((one) => (one.home.rooms ?? []).length > 0) ? [['Rooms', (one: Row) => (one.home.rooms ?? []).length === 0 ? '–' : <ul>{(one.home.rooms ?? []).map((room, index) => <li key={index}>{room.name}, {room.area} m²</li>)}</ul>] as [string, (one: Row) => ReactNode]] : []),
        ['You need to start', (one) => { const sum = cost(one); return sum ? <strong className="tabular-nums">{sum.isMost && 'under '}{dollars(sum.all)}</strong> : one.isHere && costs.waits ? 'Counting' : '–'; }],
        ['Loan each month', (one) => { const sum = cost(one); return sum ? <span className="tabular-nums">{dollars(sum.monthly)}</span> : '–'; }],
        ['Stamp duty', (one) => { const sum = cost(one); return sum ? <span className="tabular-nums">{sum.isMost && 'under '}{dollars(sum.duty)}</span> : '–'; }],
        ['My words', (one) => one.mine?.words ? `“${one.mine.words}”` : '–'],
    ];
    return (
        <div className="mt-5"><Card title="More to compare"><div className="mb-5 grid gap-4 lg:grid-cols-2 lg:items-center lg:gap-8"><WhoBuys /><Slide label="Your deposit" value={buyer.part} onChange={(part) => setBuyer({ part })} min={5} max={60} step={1} show={(value) => `${value}%`} /></div>
            <div className="-mx-4 overflow-x-auto px-4 sm:mx-0 sm:px-0"><table className="w-full border-separate border-spacing-0 text-left max-sm:table-fixed"><caption className="sr-only">Homes side by side in numbers</caption>
                <thead><tr><td className="sticky left-0 z-10 w-44 bg-surface max-sm:hidden" />{rows.map((one) => <th key={one.at} scope="col" className="px-2.5 pb-3 align-bottom leading-tight font-semibold wrap-anywhere max-sm:px-1.5 max-sm:text-sm sm:min-w-48">{one.home.address}</th>)}</tr></thead>
                <tbody>{lines.map(([label, show]) => <tr key={label} className="*:border-t *:border-line *:py-3 *:align-top"><th scope="row" className="sticky left-0 z-10 bg-surface pr-2 font-medium text-ink-soft max-sm:hidden">{label}</th>{rows.map((one) => <td key={one.at} className="px-2.5 wrap-anywhere max-sm:px-1.5"><span aria-hidden className="block text-sm text-ink-soft sm:hidden">{label}</span>{show(one)}</td>)}</tr>)}</tbody>
            </table></div></Card></div>
    );
}

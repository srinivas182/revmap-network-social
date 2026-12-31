import { Head, Link, router } from '@inertiajs/react';
import { useState, type ReactNode } from 'react';
import { landSize, type Card as Home } from '@/pages/search/types';
import { Button, ButtonLink } from '@/ui/button';
import { Badge, Card, Empty, PageTitle } from '@/ui/card';
import { Dialog } from '@/ui/dialog';
import { CircleCheck, Heart, Plus } from '@/ui/icons';
import { StarRow } from '@/ui/public/stars';
import { useBuyer } from './buyer';
import { verdicts, type Brief } from './check';
import { useCosts } from './cost-table';
import { WhoBuys } from './cost-to-buy';
import { dollars, Slide } from './sum-parts';

type Row = { home: Home; market: string; mine: Brief | null; others: (Brief & { name: string })[] };
type Props = { rows: Row[]; homes: { id: number; address: string; checked: boolean }[]; chosen: number[]; titles: Record<string, string> };
const tone = (score: number) => (score >= 70 ? 'bg-chart-3' : score >= 45 ? 'bg-chart-2' : 'bg-bad');

const Bar = ({ score, best }: { score: number | null; best?: boolean }) => score === null ? <span className="text-ink-soft">Not looked at</span> : <span className="block"><span className={`font-semibold tabular-nums ${best ? 'text-good' : ''}`}>{score}%</span><span aria-hidden className="mt-1 block h-2 overflow-hidden rounded-pill bg-line"><span className={`block h-full rounded-pill ${tone(score)}`} style={{ width: `${score}%` }} /></span></span>;

export default function Compare({ rows, homes, chosen, titles }: Props) {
    const [choosing, setChoosing] = useState(false);
    const [picked, setPicked] = useState(chosen);
    const [buyer, setBuyer] = useBuyer();
    const costs = useCosts(rows.filter((one) => one.market === 'buy').map((one) => one.home));
    const best = Math.max(-1, ...rows.map((one) => one.mine?.score ?? -1));
    const mates = [...new Set(rows.flatMap((one) => one.others.map((two) => two.name)))];
    const lines: [string, (one: Row) => ReactNode][] = [
        ['My score', (one) => <Bar score={one.mine?.score ?? null} best={rows.length > 1 && one.mine?.score === best} />],
        ...mates.map((name): [string, (one: Row) => ReactNode] => [`${name}'s score`, (one) => <Bar score={one.others.find((two) => two.name === name)?.score ?? null} />]),
        ['My stars', (one) => one.mine?.stars ? <StarRow value={one.mine.stars} size={16} /> : '–'],
        ['Do I want it?', (one) => one.mine?.verdict ? <Badge tone={one.mine.verdict === 'yes' ? 'good' : one.mine.verdict === 'no' ? 'bad' : 'warn'}>{verdicts[one.mine.verdict]}</Badge> : '–'],
        ...Object.entries(titles).map(([key, title]): [string, (one: Row) => ReactNode] => [title, (one) => <Bar score={one.mine?.parts[key] ?? null} />]),
        ['Problems', (one) => one.mine === null ? '–' : one.mine.bad.length === 0 ? <span className="flex items-center gap-1.5 font-medium text-good"><CircleCheck size={16} aria-hidden />None seen</span> : one.mine.bad.join(', ')],
        ['Beds, baths, cars', (one) => [one.home.beds, one.home.baths, one.home.cars].map((value) => value ?? '–').join(', ')],
        ['Land', (one) => (one.home.land ? landSize(one.home.land) : '–')],
        ['You need to start', (one) => { const cost = costs.get(one.home.id); return cost ? <strong className="tabular-nums">{cost.isMost && 'under '}{dollars(cost.all)}</strong> : costs.waits ? 'Counting' : 'No price to count with'; }],
        ['Loan each month', (one) => { const cost = costs.get(one.home.id); return cost ? <span className="tabular-nums">{dollars(cost.monthly)}</span> : '–'; }],
        ['Stamp duty', (one) => { const cost = costs.get(one.home.id); return cost ? <span className="tabular-nums">{cost.isMost && 'under '}{dollars(cost.duty)}</span> : '–'; }],
        ['My words', (one) => one.mine?.words ? `“${one.mine.words}”` : '–'],
    ];
    const go = () => { setChoosing(false); router.get('/compare', { homes: picked.join(',') }); };
    return (
        <>
            <Head title="Compare homes" />
            <PageTitle title="Compare homes" actions={<Button onClick={() => setChoosing(true)}><Plus size={18} aria-hidden />Choose homes</Button>}>Homes you saved or looked at, side by side. Four at most.</PageTitle>
            {rows.length === 0 ? <Card><Empty title="No homes yet" icon={Heart} action={{ label: 'Search homes', href: '/search' }}>Press the heart on a home, or look at one with My check during a visit.</Empty></Card> : (
                <Card><div className="mb-5 grid gap-4 lg:grid-cols-2 lg:items-center lg:gap-8"><WhoBuys /><Slide label="Your deposit" value={buyer.part} onChange={(part) => setBuyer({ part })} min={5} max={60} step={1} show={(value) => `${value}%`} /></div><div className="-mx-4 overflow-x-auto px-4 sm:mx-0 sm:px-0"><table className="w-full border-separate border-spacing-0 text-left">
                    <caption className="sr-only">Homes side by side</caption>
                    <thead><tr><td className="sticky left-0 z-10 w-28 bg-surface sm:w-44" />{rows.map((one) => <th key={one.home.id} scope="col" className="min-w-40 px-2.5 pb-3 align-top font-normal sm:min-w-52"><Link href={`/property/${one.home.slug}`} className="group block">{one.home.photos[0] ? <img src={one.home.photos[0]} alt="" className="aspect-[4/3] w-full rounded-control object-cover" /> : <span className="block aspect-[4/3] w-full rounded-control bg-canvas" />}<strong className="mt-2 block leading-tight group-hover:underline">{one.home.address}</strong></Link><span className="block text-ink-soft">{one.home.price}</span><ButtonLink look="line" href={`/home-check/${one.home.id}`} className="mt-2 w-full px-2">{one.mine ? 'Open my check' : 'Start my check'}</ButtonLink></th>)}</tr></thead>
                    <tbody>{lines.map(([label, show]) => <tr key={label} className="*:border-t *:border-line *:py-3 *:align-top"><th scope="row" className="sticky left-0 z-10 bg-surface pr-2 text-sm font-medium text-ink-soft sm:text-base">{label}</th>{rows.map((one) => <td key={one.home.id} className="px-2.5 wrap-anywhere">{show(one)}</td>)}</tr>)}</tbody>
                </table></div></Card>
            )}
            <Dialog title="Choose up to four homes" open={choosing} onClose={() => setChoosing(false)}>
                {homes.length === 0 ? <p>Save a home first.</p> : <><ul className="grid max-h-[55vh] gap-2 overflow-y-auto">{homes.map((one) => { const on = picked.includes(one.id); return <li key={one.id}><label className="flex min-h-12 cursor-pointer items-center gap-3 rounded-control border border-line px-3.5 py-1.5 has-checked:border-action has-checked:bg-action-soft"><input type="checkbox" checked={on} disabled={!on && picked.length >= 4} onChange={() => setPicked(on ? picked.filter((two) => two !== one.id) : [...picked, one.id])} className="size-5 shrink-0 accent-action" /><span className="flex-1">{one.address}</span>{one.checked && <Badge tone="good">Checked</Badge>}</label></li>; })}</ul><Button className="mt-4 w-full" disabled={picked.length === 0} onClick={go}>Compare {picked.length}</Button></>}
            </Dialog>
        </>
    );
}

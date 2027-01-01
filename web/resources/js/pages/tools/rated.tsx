import { Head } from '@inertiajs/react';
import { formatNumber } from '@/lib/format';
import { Card, Empty, PageTitle } from '@/ui/card';
import { KpiGrid } from '@/ui/kpi';
import { MarkFace, nearest } from '@/ui/mark-face';

type Props = { numbers: { people: number; looks: number; here: number; away: number }; titles: string[]; suburbs: { place: string; people: number; homes: number; score: number | null; parts: (number | null)[] }[]; wanted: { place: string; people: number; homes: number }[]; least: number };

const Score = ({ value }: { value: number | null }) => value === null ? <span className="text-ink-soft">–</span> : <span className="inline-flex items-center gap-1.5 font-semibold tabular-nums"><MarkFace mark={nearest(value)} size={20} />{value.toFixed(1)}</span>;

export default function Rated({ numbers, titles, suburbs, wanted, least }: Props) {
    const all = numbers.here + numbers.away;
    return (
        <>
            <Head title="What buyers think" />
            <PageTitle title="What buyers think">Totals of the last 12 months, by suburb. No names, no addresses, and a suburb shows from {least} people on.</PageTitle>
            <KpiGrid items={[{ label: 'People', value: formatNumber(numbers.people), note: 'Rated at least one home', tone: 'plain' }, { label: 'Homes rated', value: formatNumber(numbers.looks), note: 'In 12 months', tone: 'plain' }, { label: 'On SRE', value: formatNumber(numbers.here), note: all === 0 ? 'None yet' : `${Math.round((numbers.here / all) * 100)}% of all`, tone: 'good' }, { label: 'From elsewhere', value: formatNumber(numbers.away), note: 'Homes that SRE does not have', tone: 'plain' }]} />
            <div className="grid gap-4 lg:grid-cols-[1.7fr_1fr] lg:items-start lg:gap-5">
                <Card title="Quality by suburb">{suburbs.length === 0 ? <Empty title="Not enough yet">A suburb shows here when {least} people rated homes in it.</Empty> : <div className="-mx-4 overflow-x-auto px-4 sm:mx-0 sm:px-0"><table className="w-full text-left"><thead><tr className="text-sm text-ink-soft *:px-2.5 *:pb-2.5 *:font-medium"><th scope="col">Suburb</th><th scope="col">People</th><th scope="col">Homes</th><th scope="col">In all</th>{titles.map((title) => <th key={title} scope="col">{title}</th>)}</tr></thead><tbody>{suburbs.map((one) => <tr key={one.place} className="*:border-t *:border-line *:px-2.5 *:py-3"><th scope="row" className="font-semibold">{one.place}</th><td className="tabular-nums">{one.people}</td><td className="tabular-nums">{one.homes}</td><td><Score value={one.score} /></td>{titles.map((title, at) => <td key={title}><Score value={one.parts[at] ?? null} /></td>)}</tr>)}</tbody></table></div>}</Card>
                <Card title="Where SRE misses homes">{wanted.length === 0 ? <Empty title="Nothing stands out yet">Suburbs where many people add homes that are not on SRE show here. That is where a new agent helps most.</Empty> : <><p className="mb-2 text-ink-soft">People look here at homes that SRE does not have. A new agent helps most in these suburbs.</p><ul>{wanted.map((one) => <li key={one.place} className="flex justify-between gap-3 border-t border-line py-3"><strong className="font-semibold">{one.place}</strong><span className="text-ink-soft">{one.people} people, {one.homes} homes</span></li>)}</ul></>}</Card>
            </div>
        </>
    );
}

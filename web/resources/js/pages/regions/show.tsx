import { Head, Link, router, useForm } from '@inertiajs/react';
import { ArrowLeft, Check, Circle } from '@/ui/icons';
import { useState } from 'react';
import { formatDateTime, formatDay, formatNumber, formatShortDay } from '@/lib/format';
import { Button } from '@/ui/button';
import { Badge, Card, Empty, Notice, PageTitle } from '@/ui/card';
import { DataTable } from '@/ui/data-table';
import { Dialog } from '@/ui/dialog';
import { KpiGrid } from '@/ui/kpi';
import { ReasonDialog } from '@/ui/reason-dialog';
import { Ring } from '@/ui/ring';
import { RegionForm, type Region } from './form';

type Counted = { key: string; label: string; have: number; goal: number; words: string; href: string | null; must: boolean; done: boolean };
type Ticked = { key: string; label: string; words: string; must: boolean; href: string | null; at: string | null; by: string | null };
type Agency = { id: number; name: string; days: (string | null)[] };
type Props = { places: { postcode: string; suburbs: string[] }[]; region: Region; counted: Counted[]; ticked: Ticked[]; agencies: { headings: string[]; rows: Agency[]; more: number } };

const Mark = ({ done }: { done: boolean }) => <span className={`mt-0.5 grid size-7 shrink-0 place-items-center rounded-pill ${done ? 'bg-good-soft text-good' : 'bg-canvas text-ink-soft'}`}>{done ? <Check size={17} aria-hidden /> : <Circle size={15} aria-hidden />}<span className="sr-only">{done ? 'Done' : 'Open'}</span></span>;

export default function ShowRegion({ places, region, counted, ticked, agencies }: Props) {
    const [editing, setEditing] = useState(false);
    const [opening, setOpening] = useState(false);
    const form = useForm({ name: region.name, state: region.state, postcodes: region.postcodes.join(', '), opens_on: region.opensOn ?? '', agencies: String(region.goals.agencies), homes: String(region.goals.homes), buyers: String(region.goals.buyers), adverts: String(region.goals.adverts) });
    const number = (key: string) => counted.find((one) => one.key === key);
    const kpi = (key: string, label: string) => { const one = number(key); return { label, value: formatNumber(one?.have ?? 0), note: `Goal ${formatNumber(one?.goal ?? 0)}`, tone: one?.done ? 'good' as const : 'warn' as const }; };
    const stuck = agencies.rows.filter((one) => one.days.some((day) => day === null)).length;
    return (
        <>
            <Head title={region.name} />
            <Link href="/admin/regions" className="mb-2 inline-flex min-h-11 items-center gap-2 font-medium text-action-dark hover:underline"><ArrowLeft size={18} aria-hidden />Regions</Link>
            <PageTitle title={region.openedAt ? `${region.name} is open` : region.must === 0 ? `${region.name} is ready to open` : `${region.name}: ${region.must} needed ${region.must === 1 ? 'step' : 'steps'} to go`} actions={<><Button look="line" onClick={() => setEditing(true)}>Change</Button>{!region.openedAt && <Button onClick={() => setOpening(true)}>Open region</Button>}</>}>
                {region.openedAt ? `Since ${formatDateTime(region.openedAt)}.` : region.opensOn ? `Planned for ${formatDay(region.opensOn)}.` : 'No date yet.'} {region.postcodes.length} {region.postcodes.length === 1 ? 'postcode' : 'postcodes'} in {region.state}.
            </PageTitle>
            <KpiGrid items={[kpi('agencies', 'Agencies'), kpi('homes', 'Homes'), kpi('buyers', 'Buyers with an alert'), kpi('adverts', 'Local businesses')]} />
            <div className="mb-4 grid gap-4 lg:mb-5 lg:grid-cols-2 lg:gap-5">
                <Card title="Counted for you" note="live">
                    <ul>{counted.map((one) => (
                        <li key={one.key} className="flex gap-3 border-t border-line py-3 first:border-0 first:pt-0">
                            <Mark done={one.done} />
                            <span className="min-w-0 flex-1">
                                <span className="flex flex-wrap items-baseline justify-between gap-x-3">
                                    <span className="font-semibold">{one.href ? <Link href={one.href} className="-my-2.5 inline-flex min-h-11 items-center text-action-dark hover:underline">{one.label}</Link> : one.label}{one.must && !one.done && <span className="ml-2 text-sm font-medium text-warn">Needed</span>}</span>
                                    <span className="tabular-nums">{one.done ? formatNumber(one.have) : `${formatNumber(one.have)} of ${formatNumber(one.goal)}`}</span>
                                </span>
                                <span className="my-1.5 block h-2 rounded-pill bg-canvas" aria-hidden><span className={`block h-2 rounded-pill ${one.done ? 'bg-chart-3' : 'bg-chart-1'}`} style={{ width: `${one.goal ? Math.min(100, Math.round((one.have * 100) / one.goal)) : 100}%` }} /></span>
                                <span className="text-ink-soft">{one.words}</span>
                            </span>
                        </li>
                    ))}</ul>
                </Card>
                <Card title="Done by your team">
                    <div className="mb-2 flex items-center gap-4"><Ring done={region.done} total={region.total} /><p className="text-ink-soft">All steps together. Press a step when it is done, and we keep who did it and when.</p></div>
                    <ul>{ticked.map((one) => (
                        <li key={one.key} className="flex items-start gap-3 border-t border-line py-3">
                            <Mark done={one.at !== null} />
                            <span className="min-w-0 flex-1">
                                <span className="font-semibold">{one.href ? <Link href={one.href} className="-my-2.5 inline-flex min-h-11 items-center text-action-dark hover:underline">{one.label}</Link> : one.label}{one.must && !one.at && <span className="ml-2 text-sm font-medium text-warn">Needed</span>}</span>
                                <span className="block text-ink-soft">{one.at ? `${one.by ?? 'Someone'}, ${formatDateTime(one.at)}` : one.words}</span>
                            </span>
                            <Button look="line" className="w-24 shrink-0" aria-label={`${one.at ? 'Undo' : 'Done'}: ${one.label}`} onClick={() => router.put(`/admin/regions/${region.id}/steps/${one.key}`, { done: !one.at }, { preserveScroll: true })}>{one.at ? 'Undo' : 'Done'}</Button>
                        </li>
                    ))}</ul>
                </Card>
            </div>
            <div className="mb-4 lg:mb-5"><Card title="Postcodes and suburbs" note={`${places.length} ${places.length === 1 ? 'postcode' : 'postcodes'}`}><ul className="grid max-h-96 gap-2 overflow-y-auto sm:grid-cols-2 xl:grid-cols-3">{places.map((one) => <li key={one.postcode} className="flex gap-3 rounded-control bg-canvas px-3.5 py-2.5"><strong className="tabular-nums">{one.postcode}</strong><span className="text-ink-soft">{one.suburbs.length > 0 ? one.suburbs.join(', ') : 'No suburb with this postcode'}</span></li>)}</ul></Card></div>
            <Card title="How each agency gets on" note={stuck ? `${stuck} not finished yet` : undefined}>
                <DataTable
                    caption={`Agencies in ${region.name}`} rows={agencies.rows} rowKey={(one) => one.id}
                    empty={<Empty title="No agency here yet">An agency shows here once its office address or a home is in one of these postcodes.</Empty>}
                    columns={[{ key: 'name', label: 'Agency', cell: (one) => one.name }, ...agencies.headings.map((label, at) => ({ key: label, label, cell: (one: Agency) => { const day = one.days[at]; return day ? <Badge tone="good">{formatShortDay(day)}</Badge> : <span className="text-ink-soft">Not yet</span>; } }))]}
                />
                {agencies.more > 0 && <p className="mt-3 text-ink-soft">And {formatNumber(agencies.more)} more.</p>}
            </Card>
            <Dialog title={`Change ${region.name}`} open={editing} onClose={() => setEditing(false)}><RegionForm form={form} button="Save" onSend={() => form.put(`/admin/regions/${region.id}`, { onSuccess: () => setEditing(false) })} /></Dialog>
            {region.must > 0 ? <ReasonDialog title={opening ? `Open ${region.name}` : null} text={<>{region.must} needed {region.must === 1 ? 'step is' : 'steps are'} still open.</>} action={`/admin/regions/${region.id}/open`} onClose={() => setOpening(false)} /> : (
                <Dialog title={`Open ${region.name}`} open={opening} onClose={() => setOpening(false)}><div className="space-y-4"><Notice tone="good">Every needed step is done.</Notice><Button className="w-full" onClick={() => router.post(`/admin/regions/${region.id}/open`, {}, { onSuccess: () => setOpening(false) })}>Open region</Button></div></Dialog>
            )}
        </>
    );
}

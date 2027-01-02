import { Head, Link, router } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';
import { clockDate, clockTime, plainDay } from '@/lib/clock';
import { formatNumber } from '@/lib/format';
import { ArrowLeft, CalendarDays } from '@/ui/icons';
import { Button } from '@/ui/button';
import { Badge, Card, Empty, PageTitle } from '@/ui/card';
import { SelectField, TextField } from '@/ui/field';
import { PageNumbers } from '@/ui/page-numbers';

type Row = { id: number; name: string; address: string; start: string; zone: string; isPrivate: boolean; came: boolean; cancelled: boolean; lead: number | null; likes: string | null };
type Props = { rows: Row[]; page: number; pages: number; found: number; find: string; kind: string; result: string; from: string; until: string };

/** Every visit that is over, with what came of it. */
export default function PastVisits({ rows, page, pages, found, find, kind, result, from, until }: Props) {
    const [text, setText] = useState(find);
    const go = (more: Record<string, string | number>) => router.get('/inspections/past', Object.fromEntries(Object.entries<string | number>({ find: text, kind, result, from, until, ...more }).filter(([, value]) => value !== '' && value !== 1)), { preserveState: true, preserveScroll: true });
    return (
        <>
            <Head title="Past inspections" />
            <Link href="/inspections" className="mb-2 inline-flex min-h-11 items-center gap-2 font-medium text-action-dark hover:underline"><ArrowLeft size={18} aria-hidden />Inspections</Link>
            <PageTitle title="Past inspections">{formatNumber(found)} {found === 1 ? 'visit' : 'visits'}</PageTitle>
            <Card>
                <form onSubmit={(event: FormEvent) => { event.preventDefault(); go({ page: 1 }); }} className="mb-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-[1.5fr_1fr_1fr_1fr_1fr_auto] lg:items-end">
                    <TextField label="Address, name or phone" type="search" placeholder="Such as 12 Sample Street" value={text} onChange={(event) => setText(event.target.value)} />
                    <SelectField label="Kind of visit" options={[{ value: '', label: 'Open and private' }, { value: 'open', label: 'Open homes' }, { value: 'private', label: 'Private visits' }]} value={kind} onChange={(event) => go({ kind: event.target.value, page: 1 })} />
                    <SelectField label="What came of it" options={[{ value: '', label: 'Everything' }, { value: 'came', label: 'Came' }, { value: 'missed', label: 'Did not come' }, { value: 'cancelled', label: 'Cancelled' }]} value={result} onChange={(event) => go({ result: event.target.value, page: 1 })} />
                    <TextField label="From" type="date" value={from} onChange={(event) => go({ from: event.target.value, page: 1 })} />
                    <TextField label="Until" type="date" value={until} onChange={(event) => go({ until: event.target.value, page: 1 })} />
                    <Button type="submit" className="min-h-12">Search</Button>
                </form>
                {rows.length === 0 ? <Empty title="No visits found" icon={CalendarDays}>Visits come here by themselves when their time is over.</Empty> : <ul>{rows.map((one) => (
                    <li key={one.id} className="flex flex-wrap items-center gap-x-4 gap-y-2 border-t border-line py-3 first:border-0">
                        <p className="w-40 shrink-0"><span className="block font-semibold">{plainDay(clockDate(one.start, one.zone))}</span><span className="text-ink-soft">{clockTime(one.start, one.zone)}, {one.isPrivate ? 'private' : 'open home'}</span></p>
                        <p className="min-w-0 flex-1 basis-52"><span className="block font-semibold">{one.name}</span><span className="block truncate text-ink-soft">{one.address}</span></p>
                        {one.likes && <span className="text-ink-soft">{one.likes}</span>}
                        <Badge tone={one.cancelled ? 'plain' : one.came ? 'good' : 'warn'}>{one.cancelled ? 'Cancelled' : one.came ? 'Came' : 'Did not come'}</Badge>
                        {one.lead && <Link href={`/leads/${one.lead}`} className="inline-flex min-h-11 items-center font-semibold text-action-dark hover:underline">Open the lead</Link>}
                    </li>
                ))}</ul>}
                <PageNumbers page={page} pages={pages} go={(to) => go({ page: to })} />
            </Card>
        </>
    );
}

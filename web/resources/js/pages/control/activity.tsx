import { Head, router } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';
import { describeAction, partName } from '@/lib/activity';
import { formatDateTime, formatDay, formatNumber } from '@/lib/format';
import { Button, ButtonLink } from '@/ui/button';
import { Card, Empty, PageTitle } from '@/ui/card';
import { ColumnChart, RankBars } from '@/ui/charts';
import { DataTable } from '@/ui/data-table';
import { KpiGrid } from '@/ui/kpi';
import { TextField } from '@/ui/field';

type Values = Record<string, unknown> | null;
type Entry = { id: number; at: string; who: string; action: string; subject: string; before: Values; after: Values; reason: string | null };

const plain = (values: Values) => (values ? Object.values(values).map((value) => (Array.isArray(value) ? value.join(', ') : value === null ? 'not set' : value === true ? 'yes' : value === false ? 'no' : String(value))).join(', ').replace(/_/g, ' ') : '');

export default function ActivityPage({ entries, days, parts, people, reasons, search, older, newer }: { entries: Entry[]; days: { at: string; total: number }[]; parts: { key: string; total: number }[]; people: number; reasons: number | null; search: string; older: string | null; newer: string | null }) {
    const [text, setText] = useState(search);
    const submit = (event: FormEvent) => { event.preventDefault(); router.get('/admin/activity', text ? { search: text } : {}, { preserveState: true }); };
    return (
        <>
            <Head title="Activity" />
            <PageTitle title="Activity">Who changed what, when and why. Entries cannot be changed or deleted.</PageTitle>
            <KpiGrid items={[{ label: 'Today', value: formatNumber(days.at(-1)?.total ?? 0), note: 'Things that happened', tone: 'plain' }, { label: 'This week', value: formatNumber(days.slice(-7).reduce((sum, one) => sum + one.total, 0)), note: `${formatNumber(days.slice(-14, -7).reduce((sum, one) => sum + one.total, 0))} the week before`, tone: 'plain', trend: days.map((one) => one.total) }, { label: 'People', value: formatNumber(people), note: 'Did something this week', tone: 'plain' }, { label: 'Changes with a reason', value: reasons === null ? 'No changes' : `${reasons}%`, note: 'Settings and switches', tone: reasons === null ? 'plain' : reasons >= 80 ? 'good' : 'warn' }]} />
            <div className="mb-5 grid gap-4 lg:grid-cols-[1.5fr_1fr] lg:gap-5"><Card title="How busy was each day?" note="last 28 days"><ColumnChart title="What happened by day" name="Entries" height={190} labels={days.map((one) => formatDay(one.at))} values={days.map((one) => one.total)} /></Card><Card title="What was it about?" note="last 7 days"><RankBars items={parts.map((one) => ({ label: partName(one.key), value: one.total }))} /></Card></div>
            <form onSubmit={submit} className="mb-4 flex items-end gap-2.5"><div className="flex-1"><TextField label="Search" type="search" placeholder="Such as stripe or switch" value={text} onChange={(event) => setText(event.target.value)} /></div><Button type="submit" className="min-h-12">Search</Button></form>
            <Card>
                <DataTable
                    caption="Activity" rows={entries} rowKey={(entry) => entry.id}
                    empty={<Empty title="Nothing found">{search ? 'Try another word.' : 'Every change will be kept here.'}</Empty>}
                    columns={[
                        { key: 'what', label: 'What happened', cell: (entry) => describeAction(entry.action, entry.subject) },
                        { key: 'change', label: 'Change', cell: (entry) => entry.before ? `${plain(entry.before)} to ${plain(entry.after)}` : plain(entry.after) },
                        { key: 'why', label: 'Why', cell: (entry) => entry.reason },
                        { key: 'who', label: 'Who', cell: (entry) => entry.who },
                        { key: 'when', label: 'When', cell: (entry) => formatDateTime(entry.at) },
                    ]}
                />
            </Card>
            {(older || newer) && <div className="mt-4 flex justify-between gap-3">{newer ? <ButtonLink look="line" href={newer}>Newer</ButtonLink> : <span />}{older && <ButtonLink look="line" href={older}>Older</ButtonLink>}</div>}
        </>
    );
}

import { Head, router } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';
import { describeAction } from '@/lib/activity';
import { formatDateTime } from '@/lib/format';
import { Button, ButtonLink } from '@/ui/button';
import { Card, Empty, PageTitle } from '@/ui/card';
import { DataTable } from '@/ui/data-table';
import { TextField } from '@/ui/field';

type Values = Record<string, unknown> | null;
type Entry = { id: number; at: string; who: string; action: string; subject: string; before: Values; after: Values; reason: string | null };

const plain = (values: Values) => (values ? Object.values(values).map((value) => (Array.isArray(value) ? value.join(', ') : value === null ? 'not set' : value === true ? 'yes' : value === false ? 'no' : String(value))).join(', ').replace(/_/g, ' ') : '');

export default function ActivityPage({ entries, search, older, newer }: { entries: Entry[]; search: string; older: string | null; newer: string | null }) {
    const [text, setText] = useState(search);
    const submit = (event: FormEvent) => { event.preventDefault(); router.get('/admin/activity', text ? { search: text } : {}, { preserveState: true }); };
    return (
        <>
            <Head title="Activity" />
            <PageTitle title="Activity">Who changed what, when and why. Entries cannot be changed or deleted.</PageTitle>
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

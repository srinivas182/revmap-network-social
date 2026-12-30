import { Head, Link } from '@inertiajs/react';
import { ArrowLeft } from '@/ui/icons';
import { formatDay, formatNumber } from '@/lib/format';
import { Card, Empty, PageTitle } from '@/ui/card';
import { DataTable } from '@/ui/data-table';

type Props = { title: string; who: string | null; days: number | null; back: string; records: { id: number; title: string; note: string; at: string | null; agent: string; href: string }[] };

export default function Records({ title, who, days, back, records }: Props) {
    return (
        <>
            <Head title={title} />
            <Link href={back} className="mb-1 inline-flex min-h-11 items-center gap-2 font-medium text-action-dark hover:underline"><ArrowLeft size={18} aria-hidden />Business report</Link>
            <PageTitle title={who ? `${title}: ${who}` : title}>{`${records.length === 500 ? 'The newest 500' : formatNumber(records.length)}${days ? ` in the last ${days === 365 ? '12 months' : `${days} days`}` : ' now'}.`}</PageTitle>
            <Card><DataTable caption={title} rows={records} rowKey={(one) => `${one.id}-${one.at}`} empty={<Empty title="Nothing here">Choose a longer time.</Empty>} columns={[
                { key: 'title', label: 'What', cell: (one) => <Link href={one.href} className="inline-flex min-h-11 items-center font-semibold text-action-dark hover:underline">{one.title}</Link> }, { key: 'note', label: 'Details', cell: (one) => one.note },
                ...(who ? [] : [{ key: 'agent', label: 'Agent', cell: (one: Props['records'][number]) => one.agent }]), { key: 'at', label: 'Date', cell: (one) => (one.at ? formatDay(one.at) : '–') },
            ]} /></Card>
        </>
    );
}

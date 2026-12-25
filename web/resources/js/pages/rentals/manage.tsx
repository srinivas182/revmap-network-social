import { Head, Link, router } from '@inertiajs/react';
import { FileText } from 'lucide-react';
import { formatDateTime, formatDay } from '@/lib/format';
import { Badge, Card, Empty, PageTitle } from '@/ui/card';
import { RankBars } from '@/ui/charts';
import { SelectField } from '@/ui/field';
import { KpiGrid } from '@/ui/kpi';
import { managerWords, tones } from './parts';

type Row = { id: number; listing: number; name: string; status: string; isOpen: boolean; moveOn: string; months: number; people: number; papers: number; group: number | null; at: string; wiped: boolean; address: string };
type Props = { homes: { id: number; address: string; price: string; statusLabel: string; photo: string | null; open: number; all: number }[]; home: number | null; applications: Row[]; numbers: { open: number; new: number; offered: number; late: number } };

export default function Manage({ homes, home, applications, numbers }: Props) {
    const groups = applications.reduce<Record<number, number>>((all, one) => (one.group === null ? all : { ...all, [one.group]: (all[one.group] ?? 0) + 1 }), {});
    const sorted = [...applications].sort((a, b) => Number(b.isOpen) - Number(a.isOpen) || a.id - b.id);
    return (
        <>
            <Head title="Applications" />
            <PageTitle title="Applications">For your homes for rent, in the order they came.</PageTitle>
            <KpiGrid items={[{ label: 'Open', value: String(numbers.open), note: `For ${homes.filter((one) => one.open > 0).length} homes`, tone: 'plain' }, { label: 'Not opened yet', value: String(numbers.new), note: numbers.late ? `${numbers.late} ${numbers.late === 1 ? 'waits' : 'wait'} more than 2 days` : 'None waits long', tone: numbers.late ? 'bad' : numbers.new ? 'info' : 'good' }, { label: 'Offered', value: String(numbers.offered), note: 'Wait for a yes', tone: numbers.offered ? 'warn' : 'plain' }, { label: 'Homes for rent', value: String(homes.length), note: `${homes.filter((one) => one.all === 0).length} with no application`, tone: 'plain', href: '/listings' }]} />
            {homes.length > 1 && <div className="mb-4 max-w-md"><SelectField label="Home" options={[{ value: '', label: 'All homes' }, ...homes.map((one) => ({ value: String(one.id), label: `${one.address} (${one.open})` }))]} value={home === null ? '' : String(home)} onChange={(event) => router.get('/applications', event.target.value ? { home: event.target.value } : {}, { preserveScroll: true, preserveState: true })} /></div>}
            {homes.length > 1 && home === null && numbers.open > 0 && <div className="mb-4 lg:mb-5"><Card title="Which home do people want?" note="open applications"><RankBars items={[...homes].sort((a, b) => b.open - a.open).slice(0, 8).map((one) => ({ label: one.address.split(',')[0] ?? one.address, value: one.open }))} /></Card></div>}
            <Card>{sorted.length === 0 ? <Empty title="No applications yet">People press Apply on the page of your home. You hear it at once.</Empty> : <ul>{sorted.map((one) => <li key={one.id} className="border-t border-line first:border-0"><Link href={`/applications/${one.id}`} className="grid gap-x-4 gap-y-1 py-3.5 hover:bg-canvas sm:grid-cols-[1.4fr_1.4fr_1fr_auto] sm:items-center">
                <span><strong className="text-lg">{one.name}</strong>{one.group !== null && (groups[one.group] ?? 0) > 1 && <span className="block text-ink-soft">Applies with {(groups[one.group] ?? 1) - 1} more</span>}</span>
                <span className="text-ink-soft">{one.address}</span>
                <span className="text-ink-soft"><span className="block">Move in {formatDay(one.moveOn)}</span><span className="flex items-center gap-1.5"><FileText size={16} aria-hidden />{one.papers} papers, {one.people} {one.people === 1 ? 'person' : 'people'}</span></span>
                <span className="flex items-center justify-between gap-3 sm:block sm:text-right"><Badge tone={tones[one.status]}>{managerWords[one.status]}</Badge><span className="block text-sm text-ink-soft sm:mt-1">{formatDateTime(one.at)}</span></span>
            </Link></li>)}</ul>}</Card>
            <p className="mt-4 text-ink-soft">We give no score and no advice on whom to choose. You decide, and the law of your state on fair treatment applies.</p>
        </>
    );
}

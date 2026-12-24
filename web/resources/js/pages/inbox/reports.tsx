import { Head, Link, router } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import { formatDateTime } from '@/lib/format';
import { Button } from '@/ui/button';
import { Badge, Card, Empty, PageTitle } from '@/ui/card';
import { KpiGrid } from '@/ui/kpi';

type Report = { id: number; why: string; words: string | null; at: string; about: string; writer: string; writerId: number | null; teller: string | null; messages: { id: number; who: string; words: string | null; isIt: boolean }[] };

export default function Reports({ reports, decided }: { reports: Report[]; decided: Partial<Record<'fine' | 'removed' | 'stopped', number>> }) {
    const decide = (id: number, decision: string) => router.put(`/admin/support/reports/${id}`, { decision }, { preserveScroll: true });
    return (
        <>
            <Head title="Reported messages" />
            <Link href="/admin/support" className="mb-2 inline-flex min-h-11 items-center gap-2 font-medium text-action-dark hover:underline"><ArrowLeft size={18} aria-hidden />Help desk</Link>
            <PageTitle title={reports.length === 0 ? 'No reports to read' : `${reports.length} to read`}>You see the reported message and the two before it. Each time you open this page, it is written in Activity.</PageTitle>
            <KpiGrid items={[{ label: 'Kept', value: String(decided.fine ?? 0), note: 'Last 30 days', tone: 'plain' }, { label: 'Removed', value: String(decided.removed ?? 0), note: 'Last 30 days', tone: 'plain' }, { label: 'Stopped', value: String(decided.stopped ?? 0), note: 'Last 30 days', tone: 'plain' }]} />
            <div className="grid gap-4">{reports.length === 0 && <Card><Empty title="All read">New reports come here by themselves.</Empty></Card>}{reports.map((one) => (
                <Card key={one.id}>
                    <div className="flex flex-wrap items-center gap-2"><Badge tone="bad">{one.why}</Badge><span className="text-ink-soft">{one.teller ?? 'Someone'} reported {one.writerId ? <Link href={`/admin/people/${one.writerId}`} className="font-semibold text-action-dark underline">{one.writer}</Link> : <strong>{one.writer}</strong>}, {formatDateTime(one.at)}</span></div>
                    <p className="mt-1 text-ink-soft">{one.about}</p>
                    {one.words && <p className="mt-2">They say: {one.words}</p>}
                    <ol className="mt-3 space-y-2">{one.messages.map((line) => <li key={line.id} className={`rounded-control px-4 py-2.5 whitespace-pre-line wrap-anywhere ${line.isIt ? 'border-2 border-bad' : 'bg-canvas'}`}><strong className="block text-sm">{line.who}</strong>{line.words ?? 'Only a file'}</li>)}</ol>
                    <div className="mt-4 grid gap-2.5 sm:grid-cols-3"><Button look="line" onClick={() => decide(one.id, 'fine')}>Nothing wrong</Button><Button look="line" onClick={() => decide(one.id, 'removed')}>Remove the message</Button><Button look="danger" onClick={() => decide(one.id, 'stopped')}>Remove and stop them</Button></div>
                </Card>
            ))}</div>
        </>
    );
}

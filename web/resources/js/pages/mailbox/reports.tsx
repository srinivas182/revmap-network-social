import { Head, Link, router } from '@inertiajs/react';
import { formatDateTime, formatNumber } from '@/lib/format';
import { Button } from '@/ui/button';
import { Badge, Card, Empty, PageTitle } from '@/ui/card';
import { ShieldCheck } from '@/ui/icons';
import { KpiGrid } from '@/ui/kpi';

type Report = { id: number; why: string; at: string; subject: string; body: string; writer: string; writerId: number | null; teller: string };

/** Only mails that a member reported. SRE cannot open any other one. */
export default function MailReports({ reports, sent }: { reports: Report[]; sent: number }) {
    const decide = (id: number, decision: string) => router.put(`/admin/mail-reports/${id}`, { decision }, { preserveScroll: true });
    return (
        <>
            <Head title="Reported mail" />
            <PageTitle title="Reported mail">SRE reads only what a member reported. Every look is written down.</PageTitle>
            <KpiGrid items={[{ label: 'To decide', value: formatNumber(reports.length), note: reports.length ? 'Oldest first' : 'Nothing waits', tone: reports.length ? 'warn' : 'good' }, { label: 'Mails sent', value: formatNumber(sent), note: 'Last 30 days, all members', tone: 'plain' }]} />
            {reports.length === 0 ? <Card><Empty title="Nothing reported" icon={ShieldCheck}>When a member reports a mail, it comes here.</Empty></Card> : <ul className="grid gap-4">{reports.map((one) => <li key={one.id}><Card>
                <div className="flex flex-wrap items-center justify-between gap-3"><h2 className="text-lg font-semibold">{one.subject}</h2><Badge tone="warn">{one.why}</Badge></div>
                <p className="text-ink-soft">From {one.writerId ? <Link href={`/admin/people/${one.writerId}`} className="font-medium text-action-dark hover:underline">{one.writer}</Link> : one.writer}. Reported by {one.teller}, {formatDateTime(one.at)}</p>
                <p className="mt-3 border-l-4 border-line-strong pl-4 whitespace-pre-line wrap-anywhere">{one.body}</p>
                <div className="mt-4 flex flex-wrap gap-2.5"><Button look="line" onClick={() => decide(one.id, 'fine')}>It is fine</Button><Button look="line" onClick={() => decide(one.id, 'removed')}>Take the mail away</Button><Button look="danger" onClick={() => decide(one.id, 'stopped')}>Take away, and stop this person</Button></div>
            </Card></li>)}</ul>}
        </>
    );
}

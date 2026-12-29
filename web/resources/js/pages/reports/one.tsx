import { copyText } from '@/lib/copy';
import { Head, Link, router } from '@inertiajs/react';
import { ArrowLeft, Copy, Download, Link2, Trash2 } from '@/ui/icons';
import { useState } from 'react';
import { formatDateTime, formatWholeDay } from '@/lib/format';
import { Button, ButtonLink } from '@/ui/button';
import { Dialog } from '@/ui/dialog';
import type { Report } from './made';
import { Sheet, type SheetData } from './sheet';

export default function One({ report, sheet }: { report: Report; sheet: SheetData }) {
    const [copied, setCopied] = useState(false);
    const [sure, setSure] = useState(false);
    const share = (on: boolean) => router.post(`/reports/${report.id}/share`, { on }, { preserveScroll: true });
    return (
        <>
            <Head title={report.title} />
            <Link href="/reports" className="mb-2 inline-flex min-h-11 items-center gap-2 font-medium text-action-dark hover:underline"><ArrowLeft size={18} aria-hidden />Reports</Link>
            <div className="mx-auto grid max-w-4xl gap-4">
                <div className={`grid gap-2.5 grid-cols-2 ${report.mayShare ? 'sm:grid-cols-3 *:first:max-sm:col-span-2' : ''}`}>{report.mayShare && (report.link ? <Button onClick={() => { void copyText(report.link ?? '').then(() => setCopied(true)); }}><Copy size={18} aria-hidden />{copied ? 'Copied' : 'Copy the link'}</Button> : <Button onClick={() => share(true)}><Link2 size={18} aria-hidden />Make a link</Button>)}<ButtonLink href={`/reports/${report.id}/pdf`} look="line" plain><Download size={18} aria-hidden />PDF</ButtonLink><Button look="line" onClick={() => setSure(true)}><Trash2 size={18} aria-hidden />Delete</Button></div>
                {report.link && <div className="flex flex-wrap items-center justify-between gap-3 rounded-card border border-line bg-surface px-4 py-3"><p>{report.opened > 0 && report.openedAt ? `Opened ${report.opened} ${report.opened === 1 ? 'time' : 'times'}, last on ${formatDateTime(report.openedAt)}.` : 'Nobody opened it yet.'} {report.until && <span className="text-ink-soft">It works until {formatWholeDay(report.until)}.</span>}</p><Button look="line" onClick={() => share(false)}>Switch the link off</Button></div>}
                <Sheet sheet={sheet} />
            </div>
            <Dialog title="Delete this report?" open={sure} onClose={() => setSure(false)}><div className="grid gap-4"><p>{report.link ? 'Its link stops working too.' : 'You can make a new one at any time.'}</p><div className="grid grid-cols-2 gap-2.5"><Button look="line" onClick={() => setSure(false)}>Keep it</Button><Button look="danger" onClick={() => router.delete(`/reports/${report.id}`)}>Delete</Button></div></div></Dialog>
        </>
    );
}

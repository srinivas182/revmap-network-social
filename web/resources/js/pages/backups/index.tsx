import { Head, router, usePoll } from '@inertiajs/react';
import { formatBytes, formatDateTime, formatNumber } from '@/lib/format';
import { Button } from '@/ui/button';
import { Badge, Card, Empty, Notice, PageTitle } from '@/ui/card';
import { ColumnChart } from '@/ui/charts';
import { DataTable } from '@/ui/data-table';
import { KpiGrid } from '@/ui/kpi';

type Backup = {
    id: string; at: string; status: 'running' | 'done' | 'failed'; error: string | null; size: number | null; places: number;
    rows: number | null; verifyOk: boolean | null; verifyMessage: string | null; verifySeconds: number | null;
};

export default function Backups({ backups, keepDays, places, keyReady, every, loss, files, sizes }: { backups: Backup[]; keepDays: number; places: number; keyReady: boolean; every: number; loss: number | null; files: { on: boolean; at: string | null }; sizes: { at: string; size: number }[] }) {
    usePoll(5000, { only: ['backups', 'loss'] });
    const last = backups.find((backup) => backup.status === 'done');
    const proven = backups.find((backup) => backup.verifyOk);
    return (
        <>
            <Head title="Backups" />
            <PageTitle title={proven && (places < 2 || !files.on) ? 'Backed up and tested, but in one place only' : proven ? 'Your data is safe and tested' : last ? 'Backed up, not tested yet' : 'No backup yet'} actions={<Button disabled={!keyReady || backups[0]?.status === 'running'} onClick={() => router.post('/admin/backups', {}, { preserveScroll: true })}>Back up now</Button>}>{`Every ${every === 1440 ? 'day' : `${every} minutes`} the database is copied and encrypted. Each week a copy is restored and every table is compared.`}</PageTitle>
            {!keyReady && <div className="mb-4"><Notice tone="bad">Backups are off because BACKUP_KEY is missing on the server. The setup guide shows how to add it.</Notice></div>}
            {places < 2 && <div className="mb-4"><Notice tone="warn">Backups are kept in one place. Add the second provider before launch.</Notice></div>}
            {!files.on && <div className="mb-4"><Notice tone="warn">Photos and private files are kept in one place. Set BACKUP_FILES_DISK on the server before launch.</Notice></div>}
            <KpiGrid items={[
                { label: 'Last backup', value: last ? formatDateTime(last.at) : 'None yet', note: last?.size ? formatBytes(last.size) : 'The first one runs soon', tone: 'plain' },
                { label: 'Last restore test', value: proven ? 'Passed' : 'Not yet', note: proven ? `${formatNumber(proven.rows ?? 0)} rows matched` : 'Runs on Sunday', tone: proven ? 'good' : 'warn' },
                { label: 'Time to restore', value: proven?.verifySeconds ? `${proven.verifySeconds} s` : 'Not measured', note: 'Target 4 hours', tone: proven ? 'good' : 'plain' },
                { label: 'Work that could be lost now', value: loss === null ? 'All of it' : loss < 1 ? 'Under a minute' : `${formatNumber(loss)} min`, note: 'Target under 15 minutes', tone: loss === null ? 'bad' : loss <= 15 ? 'good' : 'warn' },
                { label: 'Photos and files', value: files.on ? 'In 2 places' : 'In 1 place', note: files.at ? `Copied ${formatDateTime(files.at)}` : files.on ? 'The first copy runs soon' : 'Not copied yet', tone: files.on ? 'good' : 'warn' },
                { label: 'Kept for', value: `${keepDays} days`, note: places === 1 ? 'In 1 place' : `In ${places} places`, tone: places > 1 ? 'good' : 'warn' },
            ]} />
            <div className="grid gap-4 lg:gap-5">
                {sizes.length > 1 && <Card title="Backup size" note="kilobytes"><ColumnChart title="Backup size in kilobytes" name="Size" unit=" KB" height={180} labels={sizes.map((one) => formatDateTime(one.at).split(',')[0] ?? '')} values={sizes.map((one) => Math.round(one.size / 1024))} /></Card>}
                <Card title="All backups">
                    <DataTable
                        caption="Backups" rows={backups} rowKey={(backup) => backup.id}
                        empty={<Empty title="No backups yet">Press Back up now to make the first one.</Empty>}
                        columns={[
                            { key: 'when', label: 'When', cell: (backup) => formatDateTime(backup.at) },
                            { key: 'status', label: 'Backup', cell: (backup) => backup.status === 'done' ? <Badge tone="good">Done</Badge> : backup.status === 'running' ? <Badge tone="info">Running</Badge> : <><Badge tone="bad">Failed</Badge><span className="mt-1 block text-ink-soft">{backup.error}</span></> },
                            { key: 'test', label: 'Restore test', cell: (backup) => backup.verifyOk === null ? null : <><Badge tone={backup.verifyOk ? 'good' : 'bad'}>{backup.verifyOk ? 'Matched' : 'Failed'}</Badge><span className="mt-1 block text-ink-soft">{backup.verifyMessage}</span></> },
                            { key: 'size', label: 'Size', right: true, cell: (backup) => backup.size ? formatBytes(backup.size) : null },
                        ]}
                    />
                </Card>
            </div>
        </>
    );
}

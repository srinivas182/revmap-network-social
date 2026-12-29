import { copyText } from '@/lib/copy';
import { Head, router, useForm, usePoll } from '@inertiajs/react';
import { Copy, Plus, Upload } from '@/ui/icons';
import { useState } from 'react';
import { formatBytes, formatDateTime, formatHour, formatNumber } from '@/lib/format';
import { Button } from '@/ui/button';
import { Badge, Card, Empty, Notice, PageTitle } from '@/ui/card';
import { ColumnChart } from '@/ui/charts';
import { DataTable } from '@/ui/data-table';
import { Dialog } from '@/ui/dialog';
import { SelectField, TextField, Toggle } from '@/ui/field';
import { FileField } from '@/ui/file-field';
import { KpiGrid } from '@/ui/kpi';

type Option = { value: string; label: string };
type Props = {
    connections: { id: number; agency: string; crm: string; code: string; on: boolean; receivedAt: string | null; day: number; failed: number; account: string | null; canCompare: boolean; compared: { at: string; state: string; missing: unknown[]; extra: unknown[] } | null; alert: string | null; toAsk: boolean }[];
    wishes: { crm: string; total: number }[]; eagleOn: boolean;
    messages: { id: string; name: string; way: string; at: string; size: number; status: string; error: string | null; listings: number }[];
    problems: { id: number; code: string; externalId: string; status: string; error: string | null; at: string }[];
    agencies: Option[]; crms: Option[]; seconds: number | null; waiting: number; hours: { at: string; total: number }[]; link: string | null;
};
const why: Record<string, string> = { nobody: 'No agency has this code yet', unknown: 'A short update for a home we never received', failed: 'Did not work after 3 tries' };

export default function Feeds({ connections, messages, problems, agencies, crms, seconds, waiting, hours, link, wishes, eagleOn }: Props) {
    usePoll(8000, { only: ['connections', 'messages', 'problems', 'seconds', 'waiting', 'hours'] });
    const [open, setOpen] = useState<'add' | 'file' | null>(null);
    const [linking, setLinking] = useState<Props['connections'][number] | null>(null);
    const stopped = connections.filter((one) => one.alert).length;
    const [seenLink, setSeenLink] = useState<string | null>(null);
    const day = connections.reduce((sum, one) => sum + one.day, 0);
    return (
        <>
            <Head title="CRM feeds" />
            <PageTitle title="CRM feeds" actions={<><Button look="line" onClick={() => setOpen('file')}><Upload size={18} aria-hidden />Send a file</Button><Button onClick={() => setOpen('add')}><Plus size={19} aria-hidden />Connect</Button></>}>Every update is kept, then applied in each agency’s own lane.</PageTitle>
            <KpiGrid items={[
                { label: 'Connected', value: formatNumber(connections.filter((one) => one.on).length), note: 'CRM links', tone: 'plain' },
                { label: 'Time to show', value: seconds === null ? 'No data yet' : seconds < 90 ? `${seconds} s` : `${Math.round(seconds / 60)} min`, note: '95 of 100 are faster, target 2 min', tone: seconds === null ? 'plain' : seconds <= 120 ? 'good' : 'bad' },
                { label: 'Updates', value: formatNumber(day), note: 'Last 24 hours', tone: 'plain', trend: hours.map((hour) => hour.total) },
                { label: 'Waiting', value: formatNumber(waiting), note: waiting ? 'Being applied' : 'Nothing waiting', tone: waiting > 500 ? 'warn' : 'good' },
                { label: 'Need a look', value: String(stopped), note: stopped ? 'Quiet or not working' : 'All feeds are alive', tone: stopped ? 'bad' : 'good' },
            ]} />
            <div className="grid gap-4 lg:gap-5">
                <Card title="Agencies"><DataTable caption="Connected agencies" rows={connections} rowKey={(one) => one.id} empty={<Empty title="No agency is connected yet">Press Connect to add the first one.</Empty>} columns={[
                    { key: 'agency', label: 'Agency', cell: (one) => one.agency }, { key: 'crm', label: 'CRM', cell: (one) => <>{one.crm}<span className="block text-ink-soft">{one.code}</span></> },
                    { key: 'last', label: 'Last update', cell: (one) => <>{one.receivedAt ? formatDateTime(one.receivedAt) : 'Nothing yet'}{one.toAsk && <span className="mt-1.5 block"><Button look="line" className="px-3.5" onClick={() => router.put(`/admin/feeds/${one.id}`, { ready: true }, { preserveScroll: true })}>Rex has added them</Button></span>}{one.alert && <span className="mt-1 block"><Badge tone="bad">Look</Badge><span className="mt-1 block text-ink-soft">{one.alert}</span></span>}</> }, { key: 'day', label: '24 hours', right: true, cell: (one) => <>{one.day}{one.failed > 0 && <span className="ml-2"><Badge tone="bad">{one.failed} failed</Badge></span>}</> },
                    { key: 'compare', label: 'Same as CRM', cell: (one) => !one.canCompare ? 'By file only' : <Button look="line" className="px-3.5" onClick={() => setLinking(one)}>{one.account === null ? 'Set up' : one.compared === null ? 'Tonight' : one.compared.state === 'done' ? (one.compared.missing.length + one.compared.extra.length === 0 ? 'Yes' : `${one.compared.missing.length + one.compared.extra.length} differ`) : 'Look'}</Button> },
                    { key: 'on', label: 'On', cell: (one) => <Toggle on={one.on} label={`Feed for ${one.agency}`} onChange={(on) => router.put(`/admin/feeds/${one.id}`, { on }, { preserveScroll: true })} /> }, { key: 'link', label: 'Private link', cell: (one) => <Button look="line" className="px-3.5" onClick={() => router.put(`/admin/feeds/${one.id}`, { new_link: true }, { preserveScroll: true })}>New link</Button> },
                ]} /></Card>
                {wishes.length > 0 && <Notice>Agencies are waiting for {wishes.map((one) => `${one.crm} (${one.total})`).join(', ')}. Turn a CRM on in Switches when that company has added us, and we email them.</Notice>}
                {problems.length > 0 && <Card title="Needs a person"><DataTable caption="Problems" rows={problems} rowKey={(one) => one.id} empty="" columns={[{ key: 'id', label: 'Listing', cell: (one) => `${one.code}, ${one.externalId}` }, { key: 'why', label: 'Why', cell: (one) => <>{why[one.status]}{one.error && <span className="block text-ink-soft">{one.error}</span>}</> }, { key: 'at', label: 'When', cell: (one) => formatDateTime(one.at) }, { key: 'do', label: 'Fix', cell: (one) => one.status === 'failed' ? <Button look="line" className="px-3.5" onClick={() => router.post(`/admin/feeds/items/${one.id}/again`, {}, { preserveScroll: true })}>Try again</Button> : one.status === 'nobody' ? <Button look="line" className="px-3.5" onClick={() => setOpen('add')}>Connect</Button> : null }]} /></Card>}
                <div className="grid gap-4 xl:grid-cols-[1fr_1.4fr] xl:items-start xl:gap-5">
                    <Card title="Updates by hour" note="last 24 hours"><ColumnChart title="Updates by hour" name="Updates" labels={hours.map((hour) => formatHour(hour.at))} values={hours.map((hour) => hour.total)} /></Card>
                    <Card title="Latest files"><DataTable caption="Latest files" rows={messages} rowKey={(one) => one.id} empty={<Empty title="No files yet">They appear here the moment they come.</Empty>} columns={[
                        { key: 'name', label: 'File', cell: (one) => <a href={`/admin/feeds/files/${one.id}`} className="inline-flex min-h-11 items-center text-action-dark hover:underline">{one.name}</a> }, { key: 'at', label: 'Came', cell: (one) => formatDateTime(one.at) }, { key: 'homes', label: 'Listings', right: true, cell: (one) => String(one.listings) }, { key: 'size', label: 'Size', right: true, cell: (one) => formatBytes(one.size) },
                        { key: 'status', label: 'Result', cell: (one) => one.status === 'done' ? <Badge tone="good">Read</Badge> : one.status === 'waiting' ? <Badge tone="info">Reading</Badge> : <><Badge tone="bad">Not read</Badge><span className="mt-1 block text-ink-soft">{one.error}</span></> },
                    ]} /></Card>
                </div>
            </div>
            <Dialog title="Connect an agency" open={open === 'add'} onClose={() => setOpen(null)}><Add agencies={agencies} crms={crms} done={() => setOpen(null)} /></Dialog>
            <Dialog title="Send a file" open={open === 'file'} onClose={() => setOpen(null)}><Send done={() => setOpen(null)} /></Dialog>
            <Dialog title={linking ? `Compare ${linking.agency}` : ''} open={linking !== null} onClose={() => setLinking(null)}>{linking && <Compare key={linking.id} one={linking} eagleOn={eagleOn} done={() => setLinking(null)} />}</Dialog>
            <Dialog title="The private link" open={link !== null && link !== seenLink} onClose={() => setSeenLink(link)}>{link && <LinkOnce link={link} />}</Dialog>
        </>
    );
}

function Add({ agencies, crms, done }: { agencies: Option[]; crms: Option[]; done: () => void }) {
    const form = useForm({ agency_id: agencies[0]?.value ?? '', crm: 'eagle', code: '' });
    if (agencies.length === 0) return <p>Approve an agency first. Then connect its CRM here.</p>;
    return <form className="space-y-4" onSubmit={(event) => { event.preventDefault(); form.post('/admin/feeds', { preserveScroll: true, onSuccess: done }); }}><SelectField label="Agency" options={agencies} value={form.data.agency_id} onChange={(event) => form.setData('agency_id', event.target.value)} error={form.errors.agency_id} /><SelectField label="CRM" options={crms} value={form.data.crm} onChange={(event) => form.setData('crm', event.target.value)} error={form.errors.crm} /><TextField label="Agency code" help="The agentID inside their files, such as XNWXNW. Leave empty and we make one." value={form.data.code} onChange={(event) => form.setData('code', event.target.value)} error={form.errors.code} /><Button type="submit" busy={form.processing} className="w-full">Connect</Button></form>;
}

function Compare({ one, eagleOn, done }: { one: Props['connections'][number]; eagleOn: boolean; done: () => void }) {
    const form = useForm({ account: one.account ?? '' });
    return (
        <form className="space-y-4" onSubmit={(event) => { event.preventDefault(); form.put(`/admin/feeds/${one.id}`, { preserveScroll: true, onSuccess: done }); }}>
            <p>Each night we compare the homes on the market in Eagle with the homes here.</p>
            {!eagleOn && <Notice tone="warn">First add the Eagle keys in Integrations.</Notice>}
            {one.compared && <Notice tone={one.compared.state === 'done' ? 'good' : 'warn'}>{one.compared.state === 'done' ? `${one.compared.missing.length} missing here, ${one.compared.extra.length} extra here.` : one.compared.state === 'unlike' ? 'Eagle uses other numbers here than in its files, so we could not compare. A developer needs to look.' : 'Eagle did not answer.'} {formatDateTime(one.compared.at)}</Notice>}
            <TextField label="Eagle account number" value={form.data.account} onChange={(event) => form.setData('account', event.target.value)} error={form.errors.account} />
            <Button type="submit" busy={form.processing} className="w-full">Save</Button>
        </form>
    );
}

function Send({ done }: { done: () => void }) {
    const form = useForm<{ file: File | null }>({ file: null });
    return <form className="space-y-4" onSubmit={(event) => { event.preventDefault(); form.post('/admin/feeds/upload', { forceFormData: true, preserveScroll: true, onSuccess: done }); }}><FileField label="ReaXML file" help="Ends in .xml" accept=".xml,text/xml" file={form.data.file} onChange={(file) => form.setData('file', file)} error={form.errors.file} /><Button type="submit" disabled={!form.data.file} busy={form.processing} className="w-full">Send</Button></form>;
}

function LinkOnce({ link }: { link: string }) {
    const [copied, setCopied] = useState(false);
    return <div className="space-y-4"><Notice tone="warn">Copy it now. Anyone who has it can send listings for this agency.</Notice><code className="block rounded-control bg-canvas p-3.5 text-sm wrap-anywhere">{link}</code><Button className="w-full" onClick={() => copyText(link).then(() => setCopied(true))}><Copy size={18} aria-hidden /><span aria-live="polite">{copied ? 'Copied' : 'Copy'}</span></Button></div>;
}

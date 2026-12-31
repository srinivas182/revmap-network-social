import { useForm } from '@inertiajs/react';
import { useState } from 'react';
import { Button } from './button';
import { Card, Notice } from './card';
import { Dialog } from './dialog';
import { TextField } from './field';

export type SettingRow = { key: string; label: string; help: string; value: number; unit: '%' | '$' | 'days'; normal: [number, number] | null };
const words = (one: SettingRow, value: number) => (one.unit === '$' ? `$${value.toLocaleString('en-AU')}` : one.unit === '%' ? `${value}%` : value === 0 ? 'Until sold or withdrawn' : `${value} days`);

/** The few numbers of a page that HQ may change, without a walk to Switches and settings. The same rules and history count. */
export function SettingRows({ title, rows }: { title: string; rows: SettingRow[] }) {
    const [open, setOpen] = useState<SettingRow | null>(null);
    return (
        <Card title={title}>
            <ul>{rows.map((one) => <li key={one.key} className="flex flex-wrap items-center gap-x-5 gap-y-2.5 border-t border-line py-3 first:border-0 first:pt-0 last:pb-0"><div className="min-w-0 flex-1 basis-60"><p className="font-semibold">{one.label}</p><p className="text-sm text-ink-soft">{one.help}</p></div><strong className="text-lg">{words(one, one.value)}</strong><Button look="line" aria-label={`Change: ${one.label}`} onClick={() => setOpen(one)}>Change</Button></li>)}</ul>
            <Dialog title={open?.label ?? ''} open={open !== null} onClose={() => setOpen(null)}>{open && <Change key={open.key} row={open} done={() => setOpen(null)} />}</Dialog>
        </Card>
    );
}

function Change({ row, done }: { row: SettingRow; done: () => void }) {
    const form = useForm({ value: String(row.value), reason: '' });
    const odd = row.normal !== null && form.data.value !== '' && (Number(form.data.value) < row.normal[0] || Number(form.data.value) > row.normal[1]);
    return (
        <form className="grid gap-4" onSubmit={(event) => { event.preventDefault(); form.put(`/admin/settings/${row.key}`, { preserveScroll: true, onSuccess: done }); }}>
            <TextField label={`New value (${row.unit})`} required inputMode="numeric" help={row.help} value={form.data.value} onChange={(event) => form.setData('value', event.target.value.replace(/\D/g, '').slice(0, 5))} error={form.errors.value} />
            {odd && row.normal && <Notice tone="warn">This is unusual. It is normally between {row.normal[0]} and {row.normal[1]}. Check it twice.</Notice>}
            <TextField label="Why are you changing it?" required help="Kept in the activity history." value={form.data.reason} onChange={(event) => form.setData('reason', event.target.value)} error={form.errors.reason} />
            <Button type="submit" busy={form.processing} disabled={form.data.value === '' || Number(form.data.value) === row.value}>Save</Button>
        </form>
    );
}

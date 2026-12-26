import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { Button } from '@/ui/button';
import { Card } from '@/ui/card';
import { TextField, Toggle } from '@/ui/field';

export type Setting = { key: string; label: string; help: string; type: string; value: string | number | boolean | null };
const box = (one: Setting) => one.key.replaceAll('.', '_');

/** What else this service needs from us, such as who an email comes from. */
export function SettingsCard({ base, settings }: { base: string; settings: Setting[] }) {
    const form = useForm<Record<string, string | boolean>>(Object.fromEntries(settings.map((one) => [box(one), one.type === 'boolean' ? one.value === true : String(one.value ?? '')])));
    const save = (event: FormEvent) => { event.preventDefault(); form.put(`${base}/settings`, { preserveScroll: true }); };
    return (
        <Card title="Settings">
            <form onSubmit={save} className="space-y-4" autoComplete="off">
                {settings.map((one) => one.type === 'boolean'
                    ? <div key={one.key} className="flex items-start justify-between gap-4"><div><p className="font-medium">{one.label}</p><p className="text-sm text-ink-soft">{one.help}</p></div><Toggle on={form.data[box(one)] === true} label={one.label} onChange={(on) => form.setData(box(one), on)} /></div>
                    : <TextField key={one.key} label={one.label} help={one.help} type={one.type === 'email' ? 'email' : 'text'} inputMode={one.type === 'integer' ? 'numeric' : undefined} spellCheck={false} value={String(form.data[box(one)] ?? '')} error={form.errors[box(one)]} onChange={(event) => form.setData(box(one), event.target.value)} />)}
                <Button type="submit" busy={form.processing} className="w-full">Save settings</Button>
            </form>
        </Card>
    );
}

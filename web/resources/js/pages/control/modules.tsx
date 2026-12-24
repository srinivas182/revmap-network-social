import { Head, useForm } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';
import { Button } from '@/ui/button';
import { Badge, Card, PageTitle } from '@/ui/card';
import { Dialog } from '@/ui/dialog';
import { SelectField, TextField, Toggle } from '@/ui/field';
import type { Tone } from '@/ui/tone';

type Switch = { key: string; name: string; description: string; audience: string; wholeModule: boolean };
type Setting = { key: string; label: string; help: string; type: string; value: string | number | boolean | null };
type Module = { key: string; name: string; description: string; core: boolean; switches: Switch[]; settings: Setting[]; failedEvents: number };
type Option = { value: string; label: string };

const tones: Record<string, Tone> = { off: 'plain', team: 'info', pilot: 'warn', everyone: 'good' };

export default function Modules({ modules, audiences }: { modules: Module[]; audiences: Option[] }) {
    const [change, setChange] = useState<Switch | Setting | null>(null);
    const label = (audience: string) => audiences.find((option) => option.value === audience)?.label ?? audience;
    return (
        <>
            <Head title="Modules and switches" />
            <PageTitle title="Modules and switches">Show a new feature to the team first, then pilot agencies, then everyone. Turn it off at once if something is wrong.</PageTitle>
            <div className="grid gap-4 xl:grid-cols-2">
                {modules.map((module) => (
                    <Card key={module.key} className="flex flex-col">
                        <div className="flex items-start justify-between gap-3"><h2 className="text-lg font-semibold">{module.name}</h2>{module.core ? <Badge>Always on</Badge> : null}</div>
                        <p className="mt-1 text-ink-soft">{module.description}</p>
                        {module.failedEvents > 0 && <p className="mt-2 font-medium text-bad">{module.failedEvents} messages from other modules failed today.</p>}
                        {(module.switches.length > 0 || module.settings.length > 0) && (
                            <ul className="mt-3">
                                {module.switches.map((item) => (
                                    <li key={item.key} className="flex items-center justify-between gap-3 border-t border-line py-2">
                                        <div><p className="font-medium">{item.wholeModule ? 'Who can see it' : item.name}</p><Badge tone={tones[item.audience]}>{label(item.audience)}</Badge></div>
                                        <Button look="line" onClick={() => setChange(item)} aria-label={`Change who sees ${item.name}`}>Change</Button>
                                    </li>
                                ))}
                                {module.settings.map((item) => (
                                    <li key={item.key} className="flex items-center justify-between gap-3 border-t border-line py-2">
                                        <div className="min-w-0"><p className="font-medium">{item.label}</p><p className="wrap-anywhere text-ink-soft">{item.value === null ? 'Not set' : String(item.value)}</p></div>
                                        <Button look="line" onClick={() => setChange(item)} aria-label={`Change ${item.label}`}>Change</Button>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </Card>
                ))}
            </div>
            <Dialog title={change ? ('audience' in change ? change.name : change.label) : ''} open={change !== null} onClose={() => setChange(null)}>
                {change && ('audience' in change
                    ? <SwitchForm key={change.key} item={change} audiences={audiences} done={() => setChange(null)} />
                    : <SettingForm key={change.key} item={change} done={() => setChange(null)} />)}
            </Dialog>
        </>
    );
}

function SwitchForm({ item, audiences, done }: { item: Switch; audiences: Option[]; done: () => void }) {
    const form = useForm({ audience: item.audience, reason: '' });
    const submit = (event: FormEvent) => { event.preventDefault(); form.put(`/admin/switches/${item.key}`, { preserveScroll: true, onSuccess: done }); };
    return (
        <form onSubmit={submit} className="space-y-4">
            <SelectField label="Who can see it" options={audiences} value={form.data.audience} onChange={(event) => form.setData('audience', event.target.value)} error={form.errors.audience} />
            <TextField label="Why are you changing it?" help="Kept in the activity history." value={form.data.reason} onChange={(event) => form.setData('reason', event.target.value)} error={form.errors.reason} />
            <Button type="submit" busy={form.processing} disabled={form.data.audience === item.audience} className="w-full">Save</Button>
        </form>
    );
}

function SettingForm({ item, done }: { item: Setting; done: () => void }) {
    const form = useForm<{ value: string | boolean; reason: string }>({ value: item.type === 'boolean' ? Boolean(item.value) : String(item.value ?? ''), reason: '' });
    const submit = (event: FormEvent) => { event.preventDefault(); form.put(`/admin/settings/${item.key}`, { preserveScroll: true, onSuccess: done }); };
    return (
        <form onSubmit={submit} className="space-y-4">
            {typeof form.data.value === 'boolean'
                ? <div className="flex items-center justify-between gap-3"><span className="font-medium">{item.label}</span><Toggle on={form.data.value} label={item.label} onChange={(on) => form.setData('value', on)} /></div>
                : <TextField label="New value" help={item.help} type={item.type === 'integer' ? 'number' : item.type === 'email' ? 'email' : 'text'} value={form.data.value} onChange={(event) => form.setData('value', event.target.value)} error={form.errors.value} />}
            <TextField label="Why are you changing it?" help="Kept in the activity history." value={form.data.reason} onChange={(event) => form.setData('reason', event.target.value)} error={form.errors.reason} />
            <Button type="submit" busy={form.processing} className="w-full">Save</Button>
        </form>
    );
}

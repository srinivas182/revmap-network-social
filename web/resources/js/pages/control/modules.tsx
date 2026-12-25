import { Head, router, useForm, usePage } from '@inertiajs/react';
import { ChevronDown, Search, Undo2 } from 'lucide-react';
import { useEffect, useState, type FormEvent } from 'react';
import { formatDateTime } from '@/lib/format';
import { Button } from '@/ui/button';
import { Badge, Card, Empty, PageTitle, Notice } from '@/ui/card';
import { Dialog } from '@/ui/dialog';
import { SelectField, TextField, Toggle } from '@/ui/field';
import { KpiGrid } from '@/ui/kpi';
import type { Tone } from '@/ui/tone';

type Value = string | number | boolean | null;
type Switch = { key: string; name: string; description: string; audience: string; usual: string; wholeModule: boolean };
type Setting = { key: string; label: string; help: string; type: string; value: Value; trial: Value; isTried: boolean; sensitive: boolean; usual: Value; normal: [number, number] | null };
type Module = { key: string; name: string; description: string; core: boolean; switches: Switch[]; settings: Setting[]; failedEvents: number };
type Option = { value: string; label: string };
type Before = { id: number; at: string; who: string; why: string | null; before: Value; after: Value };

const tones: Record<string, Tone> = { off: 'plain', team: 'info', pilot: 'warn', everyone: 'good' };
const counts = [['everyone', 'On for everyone', 'Parts and features'], ['pilot', 'With pilots', 'Being tried'], ['team', 'Only the team', 'Not public yet'], ['off', 'Off', 'Ready when you are']] as const;
const plain = (value: Value) => (value === null || value === '' ? 'Not set' : value === true ? 'Yes' : value === false ? 'No' : String(value));

export default function Modules({ modules, audiences }: { modules: Module[]; audiences: Option[] }) {
    const { url } = usePage();
    const [change, setChange] = useState<Switch | Setting | null>(null);
    const [text, setText] = useState(() => new URLSearchParams(url.split('?')[1] ?? '').get('find') ?? '');
    const label = (audience: string) => audiences.find((option) => option.value === audience)?.label ?? audience;
    const words = text.toLowerCase().trim();
    const all = modules.flatMap((module) => module.switches);
    const has = (...parts: string[]) => parts.join(' ').toLowerCase().includes(words);
    const found = modules.map((module) => (words === '' || has(module.name) ? module : { ...module, switches: module.switches.filter((one) => has(one.name, one.description)), settings: module.settings.filter((one) => has(one.label, one.help)) })).filter((module) => words === '' || has(module.name) || module.switches.length + module.settings.length > 0);
    return (
        <>
            <Head title="Modules and switches" />
            <PageTitle title="Modules and switches">Show a new feature to the team first, then pilot agencies, then everyone. Every change can be put back.</PageTitle>
            <KpiGrid items={counts.map(([key, label, note]) => ({ label, value: String(all.filter((one) => one.audience === key).length), note, tone: tones[key] ?? 'plain' }))} />
            <div className="relative mb-4 max-w-xl"><Search size={20} aria-hidden className="pointer-events-none absolute top-1/2 left-3.5 -translate-y-1/2 text-ink-soft" /><input type="search" aria-label="Find a setting" placeholder="Find a setting, such as refund or GST" value={text} onChange={(event) => setText(event.target.value)} className="min-h-12 w-full rounded-control border border-line-strong bg-surface pr-3.5 pl-11" /></div>
            {found.length === 0 && <Card><Empty title="Nothing found">Try another word.</Empty></Card>}
            <div className="grid gap-3 xl:grid-cols-2 xl:items-start">
                {found.map((module) => (
                    <details key={`${module.key}${words === '' ? '' : ' found'}`} open={words !== '' || undefined} className="group min-w-0 rounded-card border border-line bg-surface">
                        <summary className="flex min-h-18 cursor-pointer list-none items-center gap-3 px-4 py-3 hover:bg-canvas sm:px-5 [&::-webkit-details-marker]:hidden"><span className="min-w-0 flex-1"><h2 className="text-lg font-semibold">{module.name}</h2><span className="block text-ink-soft">{[module.switches.length > 0 && `${module.switches.length} ${module.switches.length === 1 ? 'switch' : 'switches'}`, module.settings.length > 0 && `${module.settings.length} ${module.settings.length === 1 ? 'setting' : 'settings'}`].filter(Boolean).join(', ') || 'Nothing to set'}</span></span>{module.failedEvents > 0 ? <Badge tone="bad">Look</Badge> : module.core ? <Badge>Always on</Badge> : <Badge tone={tones[module.switches.find((one) => one.wholeModule)?.audience ?? 'off']}>{label(module.switches.find((one) => one.wholeModule)?.audience ?? 'off')}</Badge>}<ChevronDown size={22} aria-hidden className="shrink-0 text-ink-soft transition group-open:rotate-180" /></summary>
                        <div className="px-4 pb-4 sm:px-5">
                        <p className="text-ink-soft">{module.description}</p>
                        {module.failedEvents > 0 && <p className="mt-2 font-medium text-bad">{module.failedEvents} messages from other modules failed today.</p>}
                        {(module.switches.length > 0 || module.settings.length > 0) && (
                            <ul className="mt-3">
                                {module.switches.map((item) => (
                                    <li key={item.key} className="flex items-center justify-between gap-3 border-t border-line py-2">
                                        <div><p className="font-medium">{item.wholeModule ? 'Who can see it' : item.name}</p><Badge tone={tones[item.audience]}>{label(item.audience)}</Badge></div>
                                        <Button look="line" className="w-26 shrink-0 px-3" onClick={() => setChange(item)} aria-label={`Change who sees ${item.name}`}>Change</Button>
                                    </li>
                                ))}
                                {module.settings.map((item) => (
                                    <li key={item.key} className="flex items-center justify-between gap-3 border-t border-line py-2">
                                        <div className="min-w-0"><p className="font-medium">{item.label}</p><p className="wrap-anywhere text-ink-soft">{plain(item.value)}</p>{item.isTried && <Badge tone="warn">You try: {plain(item.trial)}</Badge>}</div>
                                        <Button look="line" className="w-26 shrink-0 px-3" onClick={() => setChange(item)} aria-label={`Change ${item.label}`}>Change</Button>
                                    </li>
                                ))}
                            </ul>
                        )}
                        </div>
                    </details>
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
        <form onSubmit={submit} className="max-h-[74dvh] space-y-4 overflow-y-auto px-1 pb-1">
            <p className="text-ink-soft">{item.description}</p>
            <SelectField label="Who can see it" options={audiences} value={form.data.audience} onChange={(event) => form.setData('audience', event.target.value)} error={form.errors.audience} />
            <TextField label="Why are you changing it?" help="Kept in the activity history." value={form.data.reason} onChange={(event) => form.setData('reason', event.target.value)} error={form.errors.reason} />
            <Button type="submit" busy={form.processing} disabled={form.data.audience === item.audience} className="w-full">Save</Button>
            <History kind="switch" at={item.key} words={(value) => audiences.find((one) => one.value === value)?.label ?? plain(value)} now={form.data.audience} put={(value) => form.setData({ audience: String(value), reason: 'Put back to what it was' })} />
        </form>
    );
}

function SettingForm({ item, done }: { item: Setting; done: () => void }) {
    const form = useForm<{ value: string | boolean; reason: string }>({ value: item.type === 'boolean' ? Boolean(item.value) : String(item.value ?? ''), reason: '' });
    const isSame = String(form.data.value) === String(item.type === 'boolean' ? Boolean(item.value) : (item.value ?? ''));
    const submit = (event: FormEvent) => { event.preventDefault(); form.put(`/admin/settings/${item.key}`, { preserveScroll: true, onSuccess: done }); };
    const tryOut = () => router.post(`/admin/trial/${item.key}`, { value: form.data.value }, { preserveScroll: true, onSuccess: done, onError: (errors) => form.setError(errors as Record<'value', string>) });
    return (
        <form onSubmit={submit} className="max-h-[74dvh] space-y-4 overflow-y-auto px-1 pb-1">
            {typeof form.data.value === 'boolean'
                ? <><div className="flex items-center justify-between gap-3"><span className="font-medium">{item.label}</span><Toggle on={form.data.value} label={item.label} onChange={(on) => form.setData('value', on)} /></div><p className="text-ink-soft">{item.help}</p></>
                : <TextField label="New value" help={`${item.help}${item.usual === null ? '' : ` Usually ${plain(item.usual)}.`}`} type={item.type === 'integer' ? 'number' : item.type === 'email' ? 'email' : 'text'} value={form.data.value} onChange={(event) => form.setData('value', event.target.value)} error={form.errors.value} />}
            {item.normal && form.data.value !== '' && (Number(form.data.value) < item.normal[0] || Number(form.data.value) > item.normal[1]) && <Notice tone="warn">{`This is unusual. It is normally between ${item.normal[0]} and ${item.normal[1]}. Check it twice.`}</Notice>}
            <TextField label="Why are you changing it?" help={item.sensitive ? 'A second person must agree, when that is switched on.' : 'Kept in the activity history.'} value={form.data.reason} onChange={(event) => form.setData('reason', event.target.value)} error={form.errors.reason} />
            <div className={`grid gap-2.5 ${item.sensitive ? '' : 'grid-cols-2'}`}>{!item.sensitive && <Button look="line" className="px-3" disabled={isSame} onClick={tryOut}>Only I try it</Button>}<Button type="submit" className="px-3" busy={form.processing} disabled={isSame}>For everyone</Button></div>
            <History kind="setting" at={item.key} words={plain} now={form.data.value} put={(value) => form.setData({ value: item.type === 'boolean' ? Boolean(value) : String(value ?? ''), reason: 'Put back to what it was' })} />
        </form>
    );
}

/** What it was before, newest first. One press fills the form with the old value; the person still saves it. */
function History({ kind, at, words, now, put }: { kind: 'setting' | 'switch'; at: string; words: (value: Value) => string; now: Value; put: (value: Value) => void }) {
    const [list, setList] = useState<Before[] | null>(null);
    useEffect(() => {
        const stop = new AbortController();
        fetch(`/admin/changes-before?kind=${kind}&key=${encodeURIComponent(at)}`, { headers: { Accept: 'application/json' }, signal: stop.signal }).then(async (answer) => { if (answer.ok) setList(((await answer.json()) as { changes: Before[] }).changes); }).catch(() => undefined);
        return () => stop.abort();
    }, [kind, at]);
    if (!list || list.length === 0) return null;
    return (
        <section aria-label="Changes before" className="border-t border-line pt-3">
            <h3 className="mb-1 font-semibold">Changes before</h3>
            <ul>{list.map((one) => <li key={one.id} className="flex items-center gap-3 border-t border-line py-2.5 first:border-0"><div className="min-w-0 flex-1"><p className="wrap-anywhere">{words(one.before)} to <strong>{words(one.after)}</strong></p><p className="text-sm text-ink-soft">{one.who}, {formatDateTime(one.at)}{one.why && `. ${one.why}`}</p></div><Button look="line" className="shrink-0 px-3" aria-label={`Put back ${words(one.before)}`} disabled={String(one.before ?? '') === String(now ?? '')} onClick={() => put(one.before)}><Undo2 size={17} aria-hidden />Put back</Button></li>)}</ul>
        </section>
    );
}

import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { ChevronDown, House, Inbox, KeyRound, Search, Share2, ShieldCheck, SlidersHorizontal, Sparkles, Undo2, Users, Wallet, X, type LucideIcon } from '@/ui/icons';
import { useEffect, useState, type FormEvent } from 'react';
import { formatDateTime } from '@/lib/format';
import { Button, ButtonLink } from '@/ui/button';
import { Badge, Card, Empty, PageTitle, Notice } from '@/ui/card';
import { Dialog } from '@/ui/dialog';
import { SelectField, TextField, Toggle } from '@/ui/field';
import { KpiGrid } from '@/ui/kpi';
import { PlaceBox } from '@/ui/place-box';
import type { Tone } from '@/ui/tone';

type Value = string | number | boolean | null;
type Named = { id: number; name: string };
type Few = { roles: string[]; agencies: Named[]; people: Named[] };
type Found = Named & { kind: 'agencies' | 'people'; words: string };
type Switch = { key: string; name: string; description: string; audience: string; chosen: Few | null; usual: string; wholeModule: boolean; first: string | null };
type Setting = { key: string; label: string; help: string; type: string; value: Value; trial: Value; isTried: boolean; sensitive: boolean; usual: Value; normal: [number, number] | null };
type Module = { key: string; name: string; description: string; core: boolean; switches: Switch[]; settings: Setting[]; failedEvents: number };
type Group = { key: string; name: string; words: string; modules: string[] };
type Option = { value: string; label: string };
type Before = { id: number; at: string; who: string; why: string | null; before: Value; after: Value };

const tones: Record<string, Tone> = { off: 'plain', team: 'info', pilot: 'warn', chosen: 'info', everyone: 'good' };
const counts = [['everyone', 'On for everyone', 'Parts and features'], ['pilot', 'With pilots', 'Being tried'], ['team', 'Only the team', 'Not public yet'], ['off', 'Off', 'Ready when you are']] as const;
const plain = (value: Value) => (value === null || value === '' ? 'Not set' : value === true ? 'Yes' : value === false ? 'No' : String(value));

export default function Modules({ modules, groups, audiences, roles }: { modules: Module[]; groups: Group[]; audiences: Option[]; roles: { key: string; label: string }[] }) {
    const { url } = usePage();
    const [change, setChange] = useState<Switch | Setting | null>(null);
    const [text, setText] = useState(() => new URLSearchParams(url.split('?')[1] ?? '').get('find') ?? '');
    const [goal, setGoal] = useState<string | null>(null);
    const show = new URLSearchParams(url.split('?')[1] ?? '').get('show');
    const chosen = counts.find(([key]) => key === show);
    const open = (item: Switch, to: string | null = null) => { setGoal(to); setChange(item); };
    const [group, setGroup] = useState(() => groups.find(({ key }) => key === new URLSearchParams(url.split('?')[1] ?? '').get('group'))?.key ?? groups[0]?.key);
    // One part alone, opened from the menu, such as the rules about roles.
    const only = modules.find(({ key }) => key === new URLSearchParams(url.split('?')[1] ?? '').get('only'));
    const drawer = groups.find(({ key }) => key === group);
    const choose = (key: string) => { setGroup(key); setText(''); window.history.replaceState(window.history.state, '', `/admin/modules?group=${key}`); };
    const label = (audience: string) => audiences.find((option) => option.value === audience)?.label ?? audience;
    const words = text.toLowerCase().trim();
    const all = modules.flatMap((module) => module.switches);
    const has = (...parts: string[]) => parts.join(' ').toLowerCase().includes(words);
    const found = modules.map((module) => (words === '' || has(module.name) ? module : { ...module, switches: module.switches.filter((one) => has(one.name, one.description)), settings: module.settings.filter((one) => has(one.label, one.help)) })).filter((module) => words === '' || has(module.name) || module.switches.length + module.settings.length > 0);
    const windows = (
        <Dialog title={change ? ('audience' in change ? change.name : change.label) : ''} open={change !== null} onClose={() => setChange(null)}>
                {change && ('audience' in change
                    ? <SwitchForm key={change.key} item={change} start={goal ?? change.audience} audiences={audiences} roles={roles} done={() => setChange(null)} />
                    : <SettingForm key={change.key} item={change} done={() => setChange(null)} />)}
            </Dialog>
    );
    if (only) return (
        <>
            <Head title="Role rules" />
            <PageTitle title={only.key === 'people' ? 'Role rules' : only.name} actions={<ButtonLink look="line" href="/admin/modules">All switches</ButtonLink>}>{only.key === 'people' ? 'Which role opens after sign-in, who can have which roles, and the titles in a group.' : 'The switches and numbers of this part. Each change is kept in the history.'}</PageTitle>
            <div className="max-w-4xl"><ModuleCard module={only} label={label} isFound open={open} set={setChange} /></div>
            {windows}
        </>
    );
    return (
        <>
            <Head title="Modules and switches" />
            <PageTitle title="Modules and switches">Show a new feature to the team first, then pilot agencies, then everyone. Every change can be put back.</PageTitle>
            <KpiGrid items={counts.map(([key, label, note]) => ({ label, value: String(all.filter((one) => one.audience === key).length), note, tone: tones[key] ?? 'plain', href: `/admin/modules?show=${key}` }))} />
            {chosen && <SwitchList key={chosen[0]} title={chosen[1]} audience={chosen[0]} modules={modules} open={open} />}
            <div className="relative mb-4 max-w-xl"><Search size={20} aria-hidden className="pointer-events-none absolute top-1/2 left-3.5 -translate-y-1/2 text-ink-soft" /><input type="search" aria-label="Find a setting" placeholder="Find a setting, such as refund or GST" value={text} onChange={(event) => setText(event.target.value)} className="min-h-12 w-full rounded-control border border-line-strong bg-surface pr-3.5 pl-11" /></div>
            {found.length === 0 && <Card><Empty title="Nothing found">Try another word.</Empty></Card>}
            <div className="lg:grid lg:grid-cols-[17rem_minmax(0,1fr)] lg:items-start lg:gap-5">
                <nav aria-label="Groups of switches" className="relative -mx-4 mb-4 flex gap-2 overflow-x-auto px-4 pb-1 lg:sticky lg:top-24 lg:mx-0 lg:mb-0 lg:grid lg:gap-1 lg:rounded-2xl lg:border lg:border-[#edf0f5] lg:bg-surface lg:p-2">
                    {groups.map((one) => {
                        const inside = modules.filter(({ key }) => one.modules.includes(key)).flatMap(({ switches }) => switches);
                        const isNow = words === '' && one.key === group;
                        const Icon = signs[one.key] ?? SlidersHorizontal;
                        return (
                            <button key={one.key} type="button" aria-current={isNow || undefined} onClick={() => choose(one.key)} className={`flex min-h-12 shrink-0 items-center gap-3 rounded-pill border px-4 text-left whitespace-nowrap lg:w-full lg:rounded-control lg:border-0 lg:px-3 lg:py-2 lg:whitespace-normal ${isNow ? 'border-action bg-action text-white' : 'border-line-strong bg-surface hover:bg-canvas'}`}>
                                <Icon size={19} aria-hidden className={`shrink-0 ${isNow ? '' : 'text-action'}`} />
                                <span className="flex-1 font-medium">{one.name}</span>
                                <span className={`text-sm ${isNow ? 'text-white' : 'text-ink-soft'}`}>{inside.filter((item) => item.audience !== 'off').length}<span className="sr-only"> of {inside.length} switches are on</span><span aria-hidden>/{inside.length}</span></span>
                            </button>
                        );
                    })}
                </nav>
                <div className="min-w-0">
                    <div className="mb-3"><h2 className="text-xl font-bold">{words === '' ? drawer?.name : `Found for “${text.trim()}”`}</h2>{words === '' && <p className="text-ink-soft">{drawer?.words}</p>}</div>
                    <div className="grid gap-3.5">
                        {(words === '' ? (drawer?.modules ?? []).flatMap((key) => found.filter((one) => one.key === key)) : found).map((module) => <ModuleCard key={`${module.key}${words === '' ? '' : ' found'}`} module={module} label={label} isFound={words !== ''} open={open} set={setChange} />)}
                    </div>
                </div>
            </div>
            {windows}
        </>
    );
}

const signs: Record<string, LucideIcon> = { safety: ShieldCheck, homes: House, clients: Inbox, selling: KeyRound, sharing: Share2, money: Wallet, ai: Sparkles, team: Users };
const isStop = (item: Setting) => item.label.startsWith('Emergency stop');

/** One part of the platform: its switches stand open, its settings wait behind one press. */
function ModuleCard({ module, label, isFound, open, set }: { module: Module; label: (audience: string) => string; isFound: boolean; open: (item: Switch, to?: string | null) => void; set: (item: Setting) => void }) {
    const whole = module.switches.find((one) => one.wholeModule);
    const rest = module.switches.filter((one) => !one.wholeModule);
    const [stops, settings] = [module.settings.filter(isStop), module.settings.filter((one) => !isStop(one))];
    const flip = (item: Switch) => <Toggle on={item.audience !== 'off'} label={item.name} onChange={(on) => open(item, on ? 'everyone' : 'off')} />;
    const who = (item: Switch) => <button type="button" onClick={() => open(item)} aria-label={`Change who sees ${item.name}`} className="inline-flex min-h-11 items-center"><Badge tone={tones[item.audience]}>{label(item.audience)}</Badge></button>;
    const line = (item: Setting) => (
        <li key={item.key} className="flex items-center justify-between gap-3 border-t border-line py-2">
            <div className="min-w-0"><p className="font-medium">{item.label}</p><p className="wrap-anywhere text-ink-soft">{plain(item.value)}</p>{item.isTried && <Badge tone="warn">You try: {plain(item.trial)}</Badge>}</div>
            <Button look="line" className="w-26 shrink-0 px-3" onClick={() => set(item)} aria-label={`Change ${item.label}`}>Change</Button>
        </li>
    );
    return (
        <section aria-label={module.name} className="min-w-0 rounded-2xl border border-[#edf0f5] bg-surface px-4 py-3.5 shadow-[0_1px_2px_#1018260a,0_6px_20px_#1018260d] sm:px-5">
            <div className="flex items-start justify-between gap-4">
                <div className="min-w-0"><h3 className="text-lg font-semibold">{module.name}</h3><p className="text-ink-soft">{module.description}</p>{module.failedEvents > 0 && <p className="mt-1 font-medium text-bad">{module.failedEvents} messages from other modules failed today.</p>}</div>
                {whole ? <div className="flex shrink-0 items-center gap-2">{who(whole)}{flip(whole)}</div> : <span className="shrink-0 pt-1 text-sm text-ink-soft">Always on</span>}
            </div>
            {rest.length > 0 && <ul className="mt-3">{rest.map((item) => (
                <li key={item.key} className="flex items-center justify-between gap-4 border-t border-line py-2.5">
                    <div className="min-w-0"><p className="font-medium">{item.name}</p><p className="text-sm text-ink-soft">{item.description}</p>{item.first && item.audience === 'off' && <p className="mt-1.5 inline-block rounded-control bg-warn-soft px-3 py-1.5 text-sm"><strong className="font-semibold">First: </strong>{item.first}</p>}</div>
                    <div className="flex shrink-0 items-center gap-2"><span className="max-sm:hidden">{who(item)}</span>{flip(item)}</div>
                </li>
            ))}</ul>}
            {settings.length > 0 && <details open={isFound || undefined} className="group mt-2 border-t border-line"><summary className="flex min-h-12 cursor-pointer list-none items-center justify-between font-medium text-action-dark [&::-webkit-details-marker]:hidden">{settings.length} {settings.length === 1 ? 'setting' : 'settings'}<ChevronDown size={20} aria-hidden className="transition group-open:rotate-180" /></summary><ul>{settings.map(line)}</ul></details>}
            {stops.length > 0 && <details open={isFound || undefined} className="group mt-2 rounded-control border border-bad/30 bg-bad-soft px-3.5"><summary className="flex min-h-12 cursor-pointer list-none items-center justify-between font-semibold text-bad [&::-webkit-details-marker]:hidden">Emergency stops: only during an attack<ChevronDown size={20} aria-hidden className="transition group-open:rotate-180" /></summary><p className="pb-2">Each one closes a part of the site for everyone. Leave them on “No”.</p><ul>{stops.map(line)}</ul></details>}
        </section>
    );
}

/** The switches behind one of the numbers on top, so it is clear what is off, why, and how it goes on. */
function SwitchList({ title, audience, modules, open }: { title: string; audience: string; modules: Module[]; open: (item: Switch, to?: string | null) => void }) {
    const list = modules.flatMap((module) => module.switches.filter((one) => one.audience === audience).map((one) => ({ ...one, module: module.name })));
    const isOff = audience === 'off';
    const groups = isOff ? [['You can turn these on now', list.filter((one) => one.first === null)], ['These need something first', list.filter((one) => one.first !== null)]] as const : [['', list]] as const;
    return (
        <Card className="mb-5">
            <div className="flex items-center justify-between gap-3"><h2 className="text-lg font-bold">{title}: {list.length}</h2><Link href="/admin/modules" className="inline-flex min-h-11 items-center gap-1.5 font-semibold text-action-dark hover:underline"><X size={18} aria-hidden />Close the list</Link></div>
            {list.length === 0 && <Empty title="Nothing here">No switch stands on this now.</Empty>}
            <div className={isOff ? 'grid gap-x-8 xl:grid-cols-2' : ''}>
                {groups.map(([name, some]) => some.length > 0 && (
                    <section key={name} aria-label={name || title}>
                        {name && <h3 className="mt-2 mb-1 font-semibold text-ink-soft">{name}</h3>}
                        <ul>{some.map((one) => (
                            <li key={one.key} className="flex items-start justify-between gap-4 border-t border-line py-3">
                                <div className="min-w-0"><p className="font-medium">{one.name}</p>{!one.wholeModule && <p className="text-sm text-ink-soft">Part of {one.module}</p>}<p className="mt-0.5 text-ink-soft">{one.description}</p>{one.first && isOff && <p className="mt-1.5 rounded-control bg-warn-soft px-3 py-2 text-sm"><strong className="font-semibold">First: </strong>{one.first}</p>}</div>
                                <Button look={isOff && one.first === null ? 'action' : 'line'} className="w-26 shrink-0 px-3" onClick={() => open(one, isOff ? 'everyone' : null)} aria-label={`${isOff ? 'Turn on' : 'Change who sees'} ${one.name}`}>{isOff ? 'Turn on' : 'Change'}</Button>
                            </li>
                        ))}</ul>
                    </section>
                ))}
            </div>
        </Card>
    );
}

function SwitchForm({ item, start, audiences, roles, done }: { item: Switch; start: string; audiences: Option[]; roles: { key: string; label: string }[]; done: () => void }) {
    const [few, setFew] = useState<Few>(item.chosen ?? { roles: [], agencies: [], people: [] });
    const isSame = JSON.stringify(few) === JSON.stringify(item.chosen ?? { roles: [], agencies: [], people: [] });
    const form = useForm({ audience: start, reason: start === item.audience ? '' : start === 'off' ? 'Turned off' : 'Turned on' });
    const submit = (event: FormEvent) => { event.preventDefault(); form.transform((now) => ({ ...now, roles: few.roles, agencies: few.agencies.map((one) => one.id), people: few.people.map((one) => one.id) })); form.put(`/admin/switches/${item.key}`, { preserveScroll: true, onSuccess: done }); };
    return (
        <form onSubmit={submit} className="space-y-4">
            <p className="text-ink-soft">{item.description}</p>
            <SelectField label="Who can see it" options={audiences} value={form.data.audience} onChange={(event) => form.setData('audience', event.target.value)} error={form.errors.audience} />
            {form.data.audience === 'chosen' && <FewPicker few={few} setFew={setFew} roles={roles} />}
            <TextField required label="Why are you changing it?" help="Kept in the activity history." value={form.data.reason} onChange={(event) => form.setData('reason', event.target.value)} error={form.errors.reason} />
            <Button type="submit" busy={form.processing} disabled={form.data.audience === item.audience && (form.data.audience !== 'chosen' || isSame)} className="w-full">Save</Button>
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
        <form onSubmit={submit} className="space-y-4">
            {typeof form.data.value === 'boolean'
                ? <><div className="flex items-center justify-between gap-3"><span className="font-medium">{item.label}</span><Toggle on={form.data.value} label={item.label} onChange={(on) => form.setData('value', on)} /></div><p className="text-ink-soft">{item.help}</p></>
                : item.key === 'people.role-order' ? <><p className="text-ink-soft">{item.help}</p><RoleOrder value={form.data.value} onChange={(value) => form.setData('value', value)} />{form.errors.value && <p role="alert" className="text-sm font-medium text-bad">{form.errors.value}</p>}</>
                : <TextField label="New value" help={`${item.help}${item.usual === null ? '' : ` Usually ${plain(item.usual)}.`}`} type={item.type === 'integer' ? 'number' : item.type === 'email' ? 'email' : 'text'} value={form.data.value} onChange={(event) => form.setData('value', event.target.value)} error={form.errors.value} />}
            {item.normal && form.data.value !== '' && (Number(form.data.value) < item.normal[0] || Number(form.data.value) > item.normal[1]) && <Notice tone="warn">{`This is unusual. It is normally between ${item.normal[0]} and ${item.normal[1]}. Check it twice.`}</Notice>}
            <TextField required label="Why are you changing it?" help={item.sensitive ? 'A second person must agree, when that is switched on.' : 'Kept in the activity history.'} value={form.data.reason} onChange={(event) => form.setData('reason', event.target.value)} error={form.errors.reason} />
            <div className={`grid gap-2.5 ${item.sensitive ? '' : 'grid-cols-2'}`}>{!item.sensitive && <Button look="line" className="px-3" disabled={isSame} onClick={tryOut}>Only I try it</Button>}<Button type="submit" className="px-3" busy={form.processing} disabled={isSame}>For everyone</Button></div>
            <History kind="setting" at={item.key} words={plain} now={form.data.value} put={(value) => form.setData({ value: item.type === 'boolean' ? Boolean(value) : String(value ?? ''), reason: 'Put back to what it was' })} />
        </form>
    );
}

const roleNames: Record<string, string> = { admin: 'SRE Admin', agency: 'Agency owner', agent: 'Agent', staff: 'Office staff', 'property-manager': 'Property manager', 'buyers-agent': 'Buyers agent', community: 'Community group', advertiser: 'Local advertiser', seller: 'Seller', socialiser: 'Socialiser', buyer: 'Buyer' };

/** The roles as a list to move up and down. Nobody types a name, so none can be wrong. */
function RoleOrder({ value, onChange }: { value: string; onChange: (value: string) => void }) {
    const named = value.split(',').map((one) => one.trim()).filter((one) => one in roleNames);
    const order = [...new Set([...named, ...Object.keys(roleNames)])];
    const move = (at: number, by: number) => { const next = [...order]; const [one] = next.splice(at, 1); if (one) next.splice(at + by, 0, one); onChange(next.join(',')); };
    return (
        <ol className="overflow-hidden rounded-control border border-line">{order.map((one, at) => <li key={one} className="flex items-center gap-2 border-t border-line pl-3.5 first:border-0"><span className="w-6 text-ink-soft tabular-nums">{at + 1}</span><span className="min-w-0 flex-1 font-medium">{roleNames[one]}</span>
            {([[-1, 'up', '↑'], [1, 'down', '↓']] as const).map(([by, word, sign]) => <button key={word} type="button" disabled={at + by < 0 || at + by >= order.length} aria-label={`Move ${roleNames[one]} ${word}`} onClick={() => move(at, by)} className="grid size-11 place-items-center text-xl hover:bg-canvas disabled:opacity-25">{sign}</button>)}</li>)}</ol>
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

/** Roles, agencies and people for a switch that is only for a few. */
function FewPicker({ few, setFew, roles }: { few: Few; setFew: (few: Few) => void; roles: { key: string; label: string }[] }) {
    const [find, setFind] = useState('');
    const names = [...few.agencies.map((one) => ({ ...one, kind: 'agencies' as const })), ...few.people.map((one) => ({ ...one, kind: 'people' as const }))];
    return (
        <fieldset className="rounded-card border border-line p-3.5">
            <legend className="px-1 font-medium">Only these</legend>
            <p className="mb-2 text-sm text-ink-soft">Everyone with one of these roles</p>
            <div className="flex flex-wrap gap-2">{roles.map(({ key, label }) => { const isOn = few.roles.includes(key); return <button key={key} type="button" aria-pressed={isOn} onClick={() => setFew({ ...few, roles: isOn ? few.roles.filter((one) => one !== key) : [...few.roles, key] })} className="min-h-11 rounded-pill border border-line-strong px-3.5 font-medium aria-pressed:border-action aria-pressed:bg-action-soft aria-pressed:text-action-dark">{label}</button>; })}</div>
            <div className="mt-4"><PlaceBox<Found> label="And these agencies and people" placeholder="Type a name or an email" none="Nobody found." value={find} onChange={setFind} address="/admin/switch-people" words={(one) => one.words} onPick={(one) => { setFind(''); if (!few[one.kind].some((two) => two.id === one.id)) setFew({ ...few, [one.kind]: [...few[one.kind], { id: one.id, name: one.name }] }); }} /></div>
            {names.length > 0 && <ul className="mt-3 flex flex-wrap gap-2">{names.map((one) => <li key={`${one.kind}${one.id}`}><button type="button" aria-label={`Take off ${one.name}`} onClick={() => setFew({ ...few, [one.kind]: few[one.kind].filter((two) => two.id !== one.id) })} className="flex min-h-11 items-center gap-2 rounded-pill bg-action-soft px-3.5 font-medium text-action-dark">{one.name}<X size={15} aria-hidden /></button></li>)}</ul>}
        </fieldset>
    );
}

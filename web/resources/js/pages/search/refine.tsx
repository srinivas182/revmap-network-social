import { useEffect, useState } from 'react';
import { Button } from '@/ui/button';
import { Check, HeartFull, Plus, X } from '@/ui/icons';
import { MOST_WISHES, toQuery, type FeatureGroup, type Filters } from './types';

const KEY = 'sre-feature-sets';
const read = (): string[][] => { try { const all: unknown = JSON.parse(localStorage.getItem(KEY) ?? '[]'); return Array.isArray(all) ? all.filter((one): one is string[] => Array.isArray(one) && one.every((two) => typeof two === 'string')).slice(0, 10) : []; } catch { return []; } };
const keep = (all: string[][]) => { try { localStorage.setItem(KEY, JSON.stringify(all)); } catch { /* A private window keeps nothing. */ } };

/** Up to six features, from six groups, with how many homes have each one. Nothing changes until Search is pressed. */
export function Refine({ filters, groups, onDone }: { filters: Filters; groups: FeatureGroup[]; onDone: (features: string[]) => void }) {
    const [chosen, setChosen] = useState<string[]>(filters.features ?? []);
    const [tab, setTab] = useState(groups[0]?.label ?? '');
    const [find, setFind] = useState('');
    const [counts, setCounts] = useState<Record<string, number> | null>(null);
    const [sets, setSets] = useState<string[][]>(read);
    /** The saved search that is being changed. Saving puts the new choice in its place. */
    const [editing, setEditing] = useState<string[] | null>(null);
    const query = toQuery({ ...filters, features: undefined, sort: undefined });
    useEffect(() => {
        const stop = new AbortController();
        fetch(`/search/features?${query}`, { headers: { Accept: 'application/json' }, signal: stop.signal }).then((answer) => (answer.ok ? (answer.json() as Promise<Record<string, number>>) : null)).then((answer) => { if (answer) setCounts(answer); }).catch(() => undefined);
        return () => stop.abort();
    }, [query]);
    const words = find.trim().toLowerCase();
    const items = words === '' ? (groups.find((one) => one.label === tab)?.items ?? []) : groups.flatMap((one) => one.items).filter((one) => one.toLowerCase().includes(words));
    const flip = (one: string) => setChosen(chosen.includes(one) ? chosen.filter((two) => two !== one) : [...chosen, one].slice(0, MOST_WISHES));
    const save = (all: string[][]) => { setSets(all); keep(all); };
    const same = (a: string[], b: string[]) => a.length === b.length && a.every((one) => b.includes(one));
    return (
        <form onSubmit={(event) => { event.preventDefault(); onDone(chosen); }}>
            <input type="search" aria-label="Search key features" placeholder="Search key features…" value={find} onChange={(event) => setFind(event.target.value)} className="min-h-12 w-full rounded-control border border-line-strong px-4" />
            {words === '' && <div role="group" aria-label="Groups of features" className="mt-3 flex gap-1 overflow-x-auto border-b border-line [scrollbar-width:none]">{groups.map((one) => <button key={one.label} type="button" aria-pressed={one.label === tab} onClick={() => setTab(one.label)} className="min-h-11 shrink-0 border-b-2 border-transparent px-3.5 font-medium text-[#1b66e0] aria-pressed:border-ink aria-pressed:font-bold aria-pressed:text-ink">{one.label}</button>)}</div>}
            <div className="mt-4 grid min-h-40 content-start gap-2.5 rounded-card border border-line p-3 sm:grid-cols-2 lg:grid-cols-4">
                {items.map((one) => { const on = chosen.includes(one); return <button key={one} type="button" aria-pressed={on} disabled={!on && chosen.length >= MOST_WISHES} onClick={() => flip(one)} className={`flex min-h-11 items-center gap-2 rounded-control border border-line px-3 text-left text-[0.9rem] leading-tight disabled:opacity-45 ${counts && !counts[one] ? 'text-ink-soft' : ''} aria-pressed:border-[#3fae49] aria-pressed:bg-[#b9f3b4]`}>{on && <Check size={16} aria-hidden className="shrink-0" />}<span className="min-w-0 flex-1">{one}</span>{counts && <span className="text-sm text-ink-soft tabular-nums">{counts[one] ?? 0}<span className="sr-only"> homes</span></span>}</button>; })}
                {items.length === 0 && <p className="text-ink-soft">No feature has that name.</p>}
            </div>
            <div className="mt-4 flex items-center justify-between gap-3"><p>Choose up to <strong>6 ideal features</strong></p><div className="flex flex-wrap justify-end gap-x-4">{editing && !sets.some((one) => same(one, chosen)) && chosen.length > 0 && <button type="button" onClick={() => { save([chosen, ...sets].slice(0, 10)); setEditing(chosen); }} className="min-h-11 font-medium text-action-dark hover:underline">Save as another one</button>}<button type="button" disabled={chosen.length === 0 || sets.some((one) => same(one, chosen))} onClick={() => { save(editing ? sets.map((one) => (one === editing ? chosen : one)) : [chosen, ...sets].slice(0, 10)); setEditing(chosen); }} className="flex min-h-11 items-center gap-2 font-semibold text-action-dark disabled:opacity-45"><HeartFull size={16} aria-hidden className="text-[#dc3545]" />{sets.some((one) => same(one, chosen)) ? 'Saved' : editing ? 'Save the change' : 'Save'}</button></div></div>
            <ul className="mt-1 grid grid-cols-3 gap-2 rounded-card border-2 border-dashed border-line-strong p-3 lg:grid-cols-6">{Array.from({ length: MOST_WISHES }, (_, at) => chosen[at]).map((one, at) => <li key={one ?? `empty-${at}`}>{one ? <button type="button" aria-label={`Take off ${one}`} onClick={() => flip(one)} className="relative grid min-h-15 w-full place-items-center rounded-control border border-[#3fae49] bg-[#f0fdef] px-2 pr-5 text-center text-[0.8rem] leading-tight font-medium">{one}<X size={13} aria-hidden className="absolute top-1.5 right-1.5" /></button> : <span aria-hidden className="grid min-h-15 place-items-center rounded-control border border-dashed border-line-strong text-ink-soft"><Plus size={14} /></span>}</li>)}</ul>
            <div className="sticky -bottom-5 z-10 -mx-5 mt-4 flex justify-end gap-2.5 border-y border-line bg-surface px-5 py-3 sm:-bottom-6 sm:-mx-6 sm:px-6"><Button look="line" onClick={() => { setChosen([]); setEditing(null); }}>Clear All</Button><Button type="submit" className="bg-[#dc3545]! px-9 hover:bg-[#c82333]!">Search</Button></div>
            <section aria-label="Your saved category searches" className="pt-5"><div className="flex flex-wrap items-center justify-between gap-2"><h3 className="text-lg font-bold">Your saved category searches</h3>{sets.length > 0 && <Button look="line" onClick={() => { save([]); setEditing(null); }}>Clear All Selection</Button>}</div>
                {sets.length === 0 ? <p className="py-4 text-center text-ink-soft">No saved category searches yet. Choose features above and press Save.</p> : <ul className="mt-3 grid gap-2">{sets.map((one) => <li key={one.join()} className={`grid gap-2 rounded-control border p-2.5 ${one === editing ? 'border-action bg-action-soft' : 'border-line'}`}>
                    <ul className="flex flex-wrap gap-1.5">{one.map((part) => <li key={part}><button type="button" aria-label={`Take ${part} out of this saved search`} onClick={() => { const next = one.filter((two) => two !== part); save(next.length === 0 ? sets.filter((two) => two !== one) : sets.map((two) => (two === one ? next : two))); if (editing === one) { setEditing(next.length === 0 ? null : next); setChosen(next); } }} className="flex min-h-11 items-center gap-1.5 rounded-pill border border-[#3fae49] bg-[#f0fdef] px-3 text-sm font-medium">{part}<X size={14} aria-hidden /></button></li>)}</ul>
                    <div className="flex flex-wrap items-center gap-2">{one === editing ? <p className="flex-1 text-sm font-medium text-action-dark">You are changing this one. Choose features above, then press Save the change.</p> : <Button look="line" className="px-4" onClick={() => { setChosen(one); setEditing(one); }}>Use or change</Button>}<Button look="line" className="px-4" aria-label={`Remove the whole search ${one.join(', ')}`} onClick={() => { save(sets.filter((two) => two !== one)); if (editing === one) setEditing(null); }}>Remove all</Button></div>
                </li>)}</ul>}
                <p className="mt-2 text-sm text-ink-soft">They stay on this device.</p>
            </section>
        </form>
    );
}

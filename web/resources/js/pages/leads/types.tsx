import { Head, useForm } from '@inertiajs/react';
import { Button } from '@/ui/button';
import { Card, PageTitle } from '@/ui/card';
import { ArrowDown, ArrowUp, Plus, Trash2 } from '@/ui/icons';

type Type = { id: number | null; label: string; needsWords: boolean; on: boolean; used: number };
type Place = { key: string; label: string; types: Type[] };

/** What people can tick when they ask about a home or ask an agent. */
export default function EnquiryTypes({ places, most }: { places: Place[]; most: number }) {
    return (
        <>
            <Head title="Enquiry types" />
            <PageTitle title="Enquiry types">What people can choose when they send an enquiry. A home and an agent each have a list of their own.</PageTitle>
            <div className="grid gap-4 xl:grid-cols-2 xl:items-start xl:gap-5">{places.map((one) => <List key={`${one.key}${JSON.stringify(one.types)}`} place={one} most={most} />)}</div>
        </>
    );
}

function List({ place, most }: { place: Place; most: number }) {
    const form = useForm({ place: place.key, types: place.types });
    const errors = form.errors as Record<string, string>;
    const all = form.data.types;
    const put = (at: number, change: Partial<Type>) => form.setData('types', all.map((one, index) => (index === at ? { ...one, ...change } : one)));
    const move = (at: number, by: number) => { const next = [...all]; const [one] = next.splice(at, 1); if (one) next.splice(at + by, 0, one); form.setData('types', next); };
    const small = 'grid size-11 place-items-center rounded-control text-ink-soft hover:bg-canvas disabled:opacity-30';
    return (
        <Card title={place.label} note={`${all.filter((one) => one.on).length} shown`}>
            <form onSubmit={(event) => { event.preventDefault(); form.put('/admin/enquiry-types', { preserveScroll: true }); }}>
                <ol className="grid gap-2.5">{all.map((one, at) => <li key={one.id ?? `new-${at}`} className={`rounded-control border border-line p-3 ${one.on ? '' : 'bg-canvas'}`}>
                    <div className="flex items-center gap-1"><input aria-label={`Name ${at + 1}`} maxLength={40} value={one.label} onChange={(event) => put(at, { label: event.target.value })} aria-invalid={!!errors[`types.${at}.label`]} className={`min-h-11 min-w-0 flex-1 rounded-control border bg-surface px-3 ${errors[`types.${at}.label`] ? 'border-bad' : 'border-line-strong'}`} /><button type="button" aria-label={`Move ${one.label} up`} disabled={at === 0} onClick={() => move(at, -1)} className={small}><ArrowUp size={18} aria-hidden /></button><button type="button" aria-label={`Move ${one.label} down`} disabled={at === all.length - 1} onClick={() => move(at, 1)} className={small}><ArrowDown size={18} aria-hidden /></button>{one.id === null && <button type="button" aria-label="Take it off" onClick={() => form.setData('types', all.filter((_, index) => index !== at))} className={small}><Trash2 size={17} aria-hidden /></button>}</div>
                    {errors[`types.${at}.label`] && <p role="alert" className="mt-1 text-sm font-medium text-bad">{errors[`types.${at}.label`]}</p>}
                    <div className="mt-1.5 flex flex-wrap items-center gap-x-5 gap-y-1"><label className="flex min-h-11 items-center gap-2"><input type="checkbox" checked={one.on} onChange={(event) => put(at, { on: event.target.checked })} className="size-5 accent-action" />Show it</label><label className="flex min-h-11 items-center gap-2"><input type="checkbox" checked={one.needsWords} onChange={(event) => put(at, { needsWords: event.target.checked })} className="size-5 accent-action" />They must write something</label><span className="ml-auto text-sm text-ink-soft">{one.used} in 90 days</span></div>
                </li>)}</ol>
                {(errors.types ?? errors.message) && <p role="alert" className="mt-2 font-medium text-bad">{errors.types ?? errors.message}</p>}
                <div className="mt-4 grid grid-cols-2 gap-2.5"><Button look="line" disabled={all.length >= most} onClick={() => form.setData('types', [...all, { id: null, label: '', needsWords: false, on: true, used: 0 }])}><Plus size={18} aria-hidden />Add one</Button><Button type="submit" busy={form.processing}>Save</Button></div>
            </form>
        </Card>
    );
}

import { useForm } from '@inertiajs/react';
import { Button } from '@/ui/button';
import { ChooseField, homeChoice } from '@/ui/choose-field';
import { SelectField, TextField } from '@/ui/field';
import { PlaceBox } from '@/ui/place-box';
import { TextArea } from '@/ui/text-area';
import type { Agree, Choices, Whole } from './parts';

/** One form for a new contact and for changing one. A name and one way to reach them is enough. */
export function ContactForm({ one, choices, done }: { one?: Whole; choices: Choices; done: () => void }) {
    const form = useForm({ name: one?.name ?? '', email: one?.email ?? '', phone: one?.phone ?? '', suburb: one?.suburb ?? '', tags: one?.tags ?? ([] as string[]), birthday: one?.birthday ?? '', bought_on: one?.boughtOn ?? '', sold_on: one?.soldOn ?? '', appraised_on: one?.appraisedOn ?? '', lease_from: one?.leaseFrom ?? '', lease_until: one?.leaseUntil ?? '', agree: one?.agree ?? ('ask' as Agree), agent_id: one?.agentId ? String(one.agentId) : '', listing_id: one?.listingId ? String(one.listingId) : '', note: '' });
    const { data, setData } = form;
    const errors = form.errors as Record<string, string>;
    const team = Object.entries(choices.team);
    const homes = Object.entries(choices.homes);
    const tags = [...new Set([...choices.tagWords, ...data.tags])];
    const text = (key: 'name' | 'email' | 'phone' | 'suburb' | 'birthday' | 'bought_on' | 'sold_on' | 'appraised_on' | 'lease_from' | 'lease_until') => ({ value: data[key], onChange: (event: React.ChangeEvent<HTMLInputElement>) => setData(key, event.target.value), error: errors[key] });
    return (
        <form onSubmit={(event) => { event.preventDefault(); if (one) form.put(`/contacts/${one.id}`, { preserveScroll: true, onSuccess: done }); else form.post('/contacts', { preserveScroll: true, onSuccess: done }); }} className="space-y-5">
            <TextField label="Name" required maxLength={120} {...text('name')} />
            <div className="grid gap-4 sm:grid-cols-2"><TextField label="Email" type="email" maxLength={190} {...text('email')} /><TextField label="Mobile" type="tel" maxLength={25} {...text('phone')} /></div>
            <SelectField label="May they get your campaigns?" value={data.agree} onChange={(event) => setData('agree', event.target.value as Agree)} error={errors.agree} options={Object.entries(choices.agree).map(([value, label]) => ({ value, label }))} />
            <fieldset><legend className="mb-2 font-medium">Tags</legend><div className="flex flex-wrap gap-2">{tags.map((tag) => { const on = data.tags.includes(tag); return <button key={tag} type="button" aria-pressed={on} onClick={() => setData('tags', on ? data.tags.filter((other) => other !== tag) : [...data.tags, tag])} className={`min-h-11 rounded-pill border px-4 font-medium ${on ? 'border-action bg-action-soft text-action-dark' : 'border-line-strong hover:bg-canvas'}`}>{tag}</button>; })}</div></fieldset>
            <fieldset><legend className="mb-1 font-medium">Dates</legend><p className="mb-3 text-sm text-ink-soft">Your campaigns use them.</p><div className="grid gap-4 sm:grid-cols-2"><TextField label="Birthday" placeholder="12 April" maxLength={20} {...text('birthday')} /><TextField label="Appraisal" type="date" {...text('appraised_on')} /><TextField label="Bought a home" type="date" {...text('bought_on')} /><TextField label="Sold a home" type="date" {...text('sold_on')} />{(choices.rents || data.lease_until !== '') && <><TextField label="Lease from" type="date" {...text('lease_from')} /><TextField label="Lease until" type="date" {...text('lease_until')} /></>}</div></fieldset>
            <div className="grid gap-4 sm:grid-cols-2">
                <PlaceBox<{ slug: string; label: string }> label="Suburb" placeholder="Type a few letters" value={data.suburb} onChange={(value) => setData('suburb', value)} address="/places/suburbs" words={(one) => one.label} onPick={(one) => setData('suburb', one.label.replace(/,?\s+[A-Z]{2,3}(\s+\d{4})?$/, ''))} />
                {team.length > 1 && <SelectField label="Agent" value={data.agent_id} onChange={(event) => setData('agent_id', event.target.value)} error={errors.agent_id} options={[{ value: '', label: one ? 'Nobody' : 'Me' }, ...team.map(([value, label]) => ({ value, label }))]} />}
                {homes.length > 0 && <ChooseField label="Sells this home with us" none="None" choices={homes.map(([value, label]) => homeChoice(value, label))} value={String(data.listing_id ?? '')} onChange={(listing) => setData('listing_id', listing)} error={errors.listing_id} />}
            </div>
            {!one && <TextArea label="Note" rows={2} maxLength={2000} value={data.note} onChange={(event) => setData('note', event.target.value)} />}
            <Button type="submit" className="w-full" busy={form.processing} busyText="Saving">{one ? 'Save' : 'Add this contact'}</Button>
        </form>
    );
}

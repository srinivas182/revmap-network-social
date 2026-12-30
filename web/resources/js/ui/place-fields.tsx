import { useState } from 'react';
import { Lock } from '@/ui/icons';
import { SelectField, TextField } from './field';
import { PlaceBox } from './place-box';

export type Place = { suburb: string; state: string; postcode: string };
type Found = { slug: string; label: string; name: string; state: string; postcode: string };
export const allStates = ['VIC', 'NSW', 'QLD', 'WA', 'SA', 'TAS', 'ACT', 'NT'];

/** The state first, then a suburb of that state from the official list. The postcode comes by itself, so the three always fit. */
export function PlaceFields({ value, onChange, errors = {}, required = false, label = 'Suburb', states = allStates, isNarrow = false }: { /** In a narrow column the suburb gets a line of its own. */ isNarrow?: boolean; value: Place; onChange: (place: Place) => void; errors?: Partial<Record<keyof Place, string>>; required?: boolean; label?: string; states?: string[] }) {
    const [typed, setTyped] = useState(value.suburb);
    // A suburb that came with the page, or that someone chose, is what the box shows.
    const [last, setLast] = useState(value.suburb);
    const [own, setOwn] = useState(false);
    // Back from an own name: the list opens with what was typed, on the same page.
    const [eager, setEager] = useState(false);
    const turn = () => {
        if (!own) { setOwn(true); return; }
        const words = value.suburb;
        setOwn(false); setEager(words.trim().length > 1); setLast(''); setTyped(words);
        onChange({ ...value, suburb: '', postcode: '' });
    };
    if (last !== value.suburb) { setLast(value.suburb); setTyped(value.suburb); }
    const problem = errors.suburb ?? (typed !== value.suburb && typed.trim() !== '' ? undefined : errors.postcode);
    return (
        <div className="grid gap-2">
            <div className={`grid grid-cols-2 gap-3 sm:gap-4 ${isNarrow ? '' : 'sm:grid-cols-[8rem_1fr_8rem]'}`}>
                <SelectField label="State" required={required} options={[{ value: '', label: 'Choose' }, ...states.map((one) => ({ value: one, label: one }))]} value={value.state} error={errors.state}
                    onChange={(event) => { setTyped(''); setLast(''); onChange({ suburb: '', state: event.target.value, postcode: '' }); }} />
                <div className={isNarrow ? 'order-3 col-span-2' : 'max-sm:order-3 max-sm:col-span-2'}>{own
                    ? <TextField label={label} required={required} maxLength={100} value={value.suburb} error={errors.suburb} onChange={(event) => onChange({ ...value, suburb: event.target.value })} />
                    : <><PlaceBox<Found> label={label} eager={eager} must={required} disabled={value.state === ''} placeholder={value.state === '' ? 'Choose the state first' : 'Type the first letters'} none={`No suburb of ${value.state} has this name.`} value={typed} address={`/places/suburbs?state=${value.state}`} words={(one) => `${one.name}, ${one.postcode}`}
                        onChange={(next) => { setTyped(next); if (value.postcode !== '' || value.suburb !== '') { setLast(''); onChange({ ...value, suburb: '', postcode: '' }); } }}
                        onPick={(one) => { setTyped(one.name); setLast(one.name); onChange({ suburb: one.name, state: one.state, postcode: one.postcode }); }} />
                        {problem ? <p role="alert" className="mt-1.5 text-sm font-medium text-bad">{problem}</p> : typed.trim() !== '' && value.suburb === '' && <p className="mt-1.5 text-sm text-ink-soft">Choose it from the list.</p>}</>}</div>
                {own ? <TextField label="Postcode" required={required} inputMode="numeric" maxLength={4} value={value.postcode} error={errors.postcode} onChange={(event) => onChange({ ...value, postcode: event.target.value.replace(/\D/g, '') })} />
                    : <div><p className="font-medium" id="place-postcode">Postcode</p><p aria-labelledby="place-postcode" className="mt-1.5 flex min-h-12 items-center justify-between rounded-control border border-line bg-canvas px-3.5"><span className={value.postcode ? '' : 'text-ink-soft'}>{value.postcode || 'By itself'}</span><Lock size={16} aria-hidden className="text-ink-soft" /></p></div>}
            </div>
            <button type="button" onClick={turn} className="min-h-11 justify-self-start text-sm font-medium text-action-dark underline">{own ? 'Choose the suburb from the list' : 'The suburb is not in the list'}</button>
        </div>
    );
}

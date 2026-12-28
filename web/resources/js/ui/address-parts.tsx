import { useState } from 'react';
import { SelectField, TextField } from './field';
import { PlaceBox } from './place-box';

type Found = { unit: string; street_number: string; street: string; suburb: string; state: string; postcode: string };
type Parts = { street: string; suburb: string; state: string; postcode: string };
const states = ['VIC', 'NSW', 'QLD', 'WA', 'SA', 'TAS', 'ACT', 'NT'];

/** "1 Bay Road, Geelong VIC 3220" as four boxes. What someone wrote in another way stays in the first one. */
function split(address: string): Parts {
    const found = /^(.*?),\s*([^,]+?)\s+(VIC|NSW|QLD|WA|SA|TAS|ACT|NT)\s+(\d{4})$/i.exec(address.trim());
    return found ? { street: found[1] ?? '', suburb: found[2] ?? '', state: (found[3] ?? 'VIC').toUpperCase(), postcode: found[4] ?? '' } : { street: address, suburb: '', state: 'VIC', postcode: '' };
}
const join = ({ street, suburb, state, postcode }: Parts) => (suburb === '' && postcode === '' ? street.trim() : [street.trim(), [suburb.trim(), state, postcode.trim()].filter(Boolean).join(' ')].filter(Boolean).join(', '));

/** One address in its parts, with the address search of Australia. It is kept as one line, as it stands in a letter. */
export function AddressParts({ label, help, value, onChange, error }: { label: string; help?: string; value: string; onChange: (address: string) => void; error?: string }) {
    const [parts, setParts] = useState(() => split(value));
    const [find, setFind] = useState('');
    const put = (change: Partial<Parts>) => { const next = { ...parts, ...change }; setParts(next); onChange(join(next)); };
    return (
        <fieldset className="grid gap-3"><legend className="mb-2 font-bold">{label}</legend>
            <PlaceBox<Found & { id: string }> label="Find the address" placeholder="Start with the number, such as 12 Sample" value={find} onChange={setFind} address="/places/addresses" words={(one) => `${one.unit ? `${one.unit}/` : ''}${one.street_number} ${one.street}, ${one.suburb} ${one.state} ${one.postcode}`}
                onPick={(one) => { setFind(''); put({ street: `${one.unit ? `${one.unit}/` : ''}${one.street_number} ${one.street}`, suburb: one.suburb, state: one.state, postcode: one.postcode }); }} />
            <TextField label="Number and street" maxLength={100} value={parts.street} onChange={(event) => put({ street: event.target.value })} error={error} help={help} />
            <div className="grid grid-cols-2 gap-3 sm:grid-cols-[1fr_6.5rem_7.5rem]"><div className="max-sm:col-span-2"><TextField label="Suburb" maxLength={50} value={parts.suburb} onChange={(event) => put({ suburb: event.target.value })} /></div><SelectField label="State" options={states.map((one) => ({ value: one, label: one }))} value={parts.state} onChange={(event) => put({ state: event.target.value })} /><TextField label="Postcode" inputMode="numeric" maxLength={4} value={parts.postcode} onChange={(event) => put({ postcode: event.target.value.replace(/\D/g, '') })} /></div>
        </fieldset>
    );
}

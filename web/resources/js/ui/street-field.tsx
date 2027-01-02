import { useState } from 'react';
import { TextField } from './field';

type Parts = { street: string; street_number?: string; unit?: string };

/** "2/12 Bay Road, Geelong VIC 3220" becomes unit 2, number 12 and Bay Road. The suburb has a list of its own. */
export function tidyStreet(typed: string, suburb = ''): Parts {
    let street = (typed.split(',')[0] ?? '').trim().replace(/\s+\d{4}$/, '').replace(/\s+(VIC|NSW|QLD|TAS|ACT)$/i, '').trim();
    if (suburb.trim() !== '' && street.toLowerCase().endsWith(` ${suburb.trim().toLowerCase()}`)) street = street.slice(0, -suburb.trim().length).trim();
    const found = /^(?:(\d+[a-z]?)\s*\/\s*)?(\d+[a-z]?(?:\s*-\s*\d+[a-z]?)?)\s+(\p{L}.*)$/iu.exec(street);
    return found ? { street: found[3] ?? '', street_number: (found[2] ?? '').replace(/\s/g, ''), ...(found[1] ? { unit: found[1] } : {}) } : { street };
}

/** Only the name of the street. What belongs in another box goes there when the person leaves this one (Wes, 2 January 2027). */
export function StreetField({ value, suburb, onChange, error, required = false, maxLength = 80, label = 'Street name' }: { value: string; suburb?: string; onChange: (parts: Parts) => void; error?: string; required?: boolean; maxLength?: number; label?: string }) {
    const [moved, setMoved] = useState(false);
    const leave = () => { const clean = tidyStreet(value, suburb); if (clean.street !== value.trim() || clean.street_number) { setMoved(true); onChange(clean); } };
    return <TextField label={label} required={required} maxLength={maxLength} placeholder="Such as Smith Street" value={value} error={error} help={moved ? 'We put the number in its own box.' : undefined} onChange={(event) => { setMoved(false); onChange({ street: event.target.value }); }} onBlur={leave} />;
}

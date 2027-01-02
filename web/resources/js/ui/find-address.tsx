import { useState } from 'react';
import { PlaceBox } from './place-box';

type Found = { id: string; unit: string; street_number: string; street: string; suburb: string; state: string; postcode: string };
type Place = { street: string; suburb: string; state: string; postcode: string };
const line = (one: Found) => `${one.unit ? `${one.unit}/` : ''}${one.street_number} ${one.street}`;
const whole = (one: Found) => `${line(one)}, ${one.suburb} ${one.state} ${one.postcode}`;

/** Type a few letters, press the address, and the boxes below are filled in. */
export function FindAddress({ onPick }: { onPick: (place: Place) => void }) {
    const [find, setFind] = useState('');
    return <PlaceBox<Found> label="Find the address" placeholder="Start with the number, such as 12 Sample" none="Nothing found. Fill in the boxes below." value={find} onChange={setFind} address="/places/addresses" words={whole} onPick={(one) => { setFind(whole(one)); onPick({ street: line(one), suburb: one.suburb, state: one.state, postcode: one.postcode }); }} />;
}

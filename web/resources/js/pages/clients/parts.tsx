import { X } from 'lucide-react';
import { useState } from 'react';
import { Link } from '@inertiajs/react';
import { formatNumber } from '@/lib/format';
import type { Card as Home } from '@/pages/search/types';
import { SelectField, TextField } from '@/ui/field';
import { PlaceBox } from '@/ui/place-box';
import type { Tone } from '@/ui/tone';
import { TextArea } from '@/ui/text-area';

export type Place = { slug: string; label: string };
export type Wish = { types?: string[]; min?: number; max?: number; beds?: number; baths?: number; cars?: number; land?: number };
export type Paper = { state: 'none' | 'waits' | 'agreed' | 'over'; name: string | null; until: string | null; agreed: { name: string; at: string } | null };
export type Brief = { id: number; name: string; status: 'new' | 'open' | 'bought' | 'ended'; wish: Wish; places: Place[]; wishWords: string; words: string | null; paper: Paper; joinedAt: string | null; at: string };
export type Pick = { id: number; home: Home | null; other: { address: string; price: string | null; facts: string | null; link: string | null } | null; gone: boolean; note: string | null; answer: 'yes' | 'maybe' | 'no' | null; reply: string | null; answeredAt: string | null; seen: boolean; at: string };

export const answers: Record<'yes' | 'maybe' | 'no', { label: string; tone: Tone }> = { yes: { label: 'Likes it', tone: 'good' }, maybe: { label: 'Maybe', tone: 'warn' }, no: { label: 'Not for them', tone: 'plain' } };
export const states: Record<Brief['status'], { label: string; tone: Tone }> = { new: { label: 'Invited', tone: 'info' }, open: { label: 'Looking', tone: 'good' }, bought: { label: 'Bought', tone: 'good' }, ended: { label: 'Ended', tone: 'plain' } };

const types = ['House', 'Unit', 'Apartment', 'Townhouse', 'Villa', 'Duplex', 'Acreage', 'Residential land'];
const least = (word: string) => [{ value: '', label: 'Any' }, ...[1, 2, 3, 4, 5].map((one) => ({ value: String(one), label: `${one} or more ${word}` }))];
export type WishData = { places: string[]; types: string[]; min: string; max: string; beds: string; baths: string; cars: string; land: string; words: string };
export const wishData = (wish: Wish = {}, places: Place[] = [], words: string | null = null): WishData => ({ places: places.map((one) => one.slug), types: wish.types ?? [], min: String(wish.min ?? ''), max: String(wish.max ?? ''), beds: String(wish.beds ?? ''), baths: String(wish.baths ?? ''), cars: String(wish.cars ?? ''), land: String(wish.land ?? ''), words: words ?? '' });
export const wishSend = (data: WishData) => ({ ...data, ...Object.fromEntries((['min', 'max', 'beds', 'baths', 'cars', 'land', 'words'] as const).map((key) => [key, data[key] || null])) });

export function WishFields({ data, places: first, set, errors }: { data: WishData; places: Place[]; set: (change: Partial<WishData>) => void; errors: Partial<Record<string, string>> }) {
    const [places, setPlaces] = useState(first);
    const [typed, setTyped] = useState('');
    const change = (next: Place[]) => { setPlaces(next); set({ places: next.map((one) => one.slug) }); };
    const money = (key: 'min' | 'max') => ({ inputMode: 'numeric' as const, value: data[key] === '' ? '' : formatNumber(Number(data[key])), onChange: (event: { target: { value: string } }) => set({ [key]: event.target.value.replace(/\D/g, '').slice(0, 9) }), error: errors[key] });
    return (
        <div className="grid gap-4">
            <div><PlaceBox<Place> label="Suburbs" value={typed} onChange={setTyped} address="/places/suburbs" words={(one) => one.label} onPick={(one) => { setTyped(''); if (!places.some((some) => some.slug === one.slug) && places.length < 20) change([...places, one]); }} placeholder={places.length === 0 ? 'Everywhere' : 'Add another'} />
                {places.length > 0 && <ul className="mt-2 flex flex-wrap gap-2">{places.map((one) => <li key={one.slug} className="flex items-center rounded-pill bg-action-soft pl-4 font-medium text-action-dark">{one.label}<button type="button" aria-label={`Take away ${one.label}`} onClick={() => change(places.filter((some) => some.slug !== one.slug))} className="grid size-11 place-items-center"><X size={17} aria-hidden /></button></li>)}</ul>}</div>
            <fieldset><legend className="mb-1.5 font-medium">Kind of home</legend><div className="flex flex-wrap gap-2">{types.map((one) => <label key={one} className="flex min-h-11 cursor-pointer items-center rounded-pill border border-line-strong px-4 has-checked:border-action has-checked:bg-action has-checked:text-white has-focus-visible:outline-3 has-focus-visible:outline-offset-2 has-focus-visible:outline-action"><input type="checkbox" className="sr-only" checked={data.types.includes(one)} onChange={(event) => set({ types: event.target.checked ? [...data.types, one] : data.types.filter((some) => some !== one) })} />{one === 'Residential land' ? 'Land' : one}</label>)}</div></fieldset>
            <div className="grid grid-cols-2 gap-4"><TextField label="From ($)" {...money('min')} /><TextField label="Up to ($)" {...money('max')} /></div>
            <div className="grid gap-4 sm:grid-cols-3"><SelectField label="Beds" options={least('beds')} value={data.beds} onChange={(event) => set({ beds: event.target.value })} /><SelectField label="Baths" options={least('baths')} value={data.baths} onChange={(event) => set({ baths: event.target.value })} /><SelectField label="Car spaces" options={least('spaces')} value={data.cars} onChange={(event) => set({ cars: event.target.value })} /></div>
            <TextArea label="In their own words" rows={3} maxLength={1000} help="Your client reads this too." placeholder="Such as: a quiet street, close to a train, and room for a dog" value={data.words} onChange={(event) => set({ words: event.target.value })} error={errors.words} />
        </div>
    );
}

const some = (count: number | null, word: string) => (count ? `${count} ${word}${count === 1 ? '' : 's'}` : null);

/** One home in one row, the same for the agent and the client. */
export function HomeLine({ home, other, gone }: Pick) {
    const facts = home ? [some(home.beds, 'bed'), some(home.baths, 'bath'), some(home.cars, 'car space')].filter(Boolean).join(', ') : other?.facts;
    const photo = home?.photos[0];
    const box = 'size-24 shrink-0 rounded-control sm:h-28 sm:w-40';
    return (
        <div className="flex gap-4">
            {photo ? <img src={photo} alt="" loading="lazy" className={`${box} object-cover`} /> : <span className={`${box} grid place-items-center bg-canvas p-2 text-center text-sm text-ink-soft`}>{gone ? 'Gone' : other ? 'Not on this site' : 'No photo'}</span>}
            <div className="min-w-0 flex-1 wrap-anywhere"><h3 className="text-lg font-semibold">{home?.address ?? other?.address ?? 'This home is not on the site any more'}</h3><p className="font-medium">{home?.price ?? other?.price}</p>{facts && <p className="text-ink-soft">{facts}</p>}
                {home ? <Link href={`/property/${home.slug}`} className="inline-flex min-h-11 items-center font-medium text-action-dark underline">See the home</Link> : other?.link && <a href={other.link} target="_blank" rel="noopener noreferrer nofollow" className="inline-flex min-h-11 items-center font-medium text-action-dark underline">See the home on another site</a>}</div>
        </div>
    );
}

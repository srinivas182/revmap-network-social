import { Head, Link, router, useForm } from '@inertiajs/react';
import { ArrowLeft, Lock } from '@/ui/icons';
import { useState } from 'react';
import { Button, ButtonLink } from '@/ui/button';
import { Card, PageTitle } from '@/ui/card';
import { Dialog } from '@/ui/dialog';
import { SelectField, TextField } from '@/ui/field';
import { PlaceBox } from '@/ui/place-box';
import { PlaceFields } from '@/ui/place-fields';
import { StreetField } from '@/ui/street-field';
import { TextButton } from '@/ui/text-button';

type Address = { unit: string; street_number: string; street: string; suburb: string; state: string; postcode: string };
type Saved = { id: number; hope: number | null; sell_when: string; is_rental: boolean; rent: number | null; free_on: string | null; kind: string; category: string; beds: number | null; baths: number | null; cars: number | null; land_m2: number | null; isFixed: boolean } & { [key in keyof Address]: string | null };
type Options = { kinds: { key: string; label: string; categories: string[]; rooms: boolean }[]; states: string[] };
const text = (value: string | number | null | undefined) => (value === null || value === undefined ? '' : String(value));

export default function HomeCard({ card, options }: { card: Saved | null; options: Options }) {
    const form = useForm({ kind: card?.kind ?? 'residential', category: card?.category ?? 'House', unit: text(card?.unit), street_number: text(card?.street_number), street: text(card?.street), suburb: text(card?.suburb), state: card?.state ?? '', postcode: text(card?.postcode), beds: text(card?.beds), baths: text(card?.baths), cars: text(card?.cars), land_m2: text(card?.land_m2), hope: text(card?.hope), sell_when: card?.sell_when ?? 'unsure', is_rental: card?.is_rental ?? false, rent: text(card?.rent), free_on: text(card?.free_on) });
    const [find, setFind] = useState(card?.street ? `${card.unit ? `${card.unit}/` : ''}${text(card.street_number)} ${card.street}, ${text(card.suburb)} ${card.state ?? ''} ${text(card.postcode)}` : '');
    const [going, setGoing] = useState(false);
    const isHoliday = form.data.kind === 'holiday';
    const { data, errors } = form;
    const isRental = data.is_rental && !isHoliday;
    // A tenancy is for a home, or for a shop or office.
    const kinds = options.kinds.filter((one) => !data.is_rental || ['residential', 'commercial'].includes(one.key));
    const isYear = data.kind === 'commercial';
    const kind = kinds.find((one) => one.key === data.kind) ?? kinds[0];
    const fixed = card?.isFixed ?? false;
    const field = (key: 'unit' | 'street_number' | 'street' | 'suburb' | 'postcode' | 'beds' | 'baths' | 'cars' | 'land_m2', label: string, extra = {}) => <TextField label={label} value={data[key]} onChange={(event) => form.setData(key, event.target.value)} error={errors[key]} {...extra} />;
    const count = { inputMode: 'numeric' as const, maxLength: 2 };
    return (
        <div className="mx-auto max-w-4xl">
            <Head title={card ? 'Change the card' : 'Add my home'} />
            <Link href={card ? `/sell/cards/${card.id}` : '/sell'} className="mb-2 inline-flex min-h-11 items-center gap-2 font-medium text-action-dark hover:underline"><ArrowLeft size={18} aria-hidden />Back</Link>
            <PageTitle title={card ? 'Change the card' : 'Add my home'}><span className="inline-flex items-center gap-2"><Lock size={17} aria-hidden />Private. Only you see it.</span></PageTitle>
            <Card><form noValidate className="grid grid-cols-1 gap-5" onSubmit={(event) => { event.preventDefault(); if (card) form.put(`/sell/cards/${card.id}`); else form.post('/sell/cards'); }}>
                {card === null && <fieldset><legend className="mb-1.5 font-medium">For sale or rent?</legend><div className="grid grid-cols-2 gap-2.5 sm:max-w-sm">{([['sale', 'Sale'], ['rent', 'Rent']] as const).map(([key, label]) => <label key={key} className="grid min-h-12 cursor-pointer place-items-center rounded-control border border-line-strong font-medium has-checked:border-action has-checked:bg-action-soft has-focus-visible:outline-3 has-focus-visible:outline-offset-2 has-focus-visible:outline-action"><input type="radio" name="deal" className="sr-only" checked={data.is_rental === (key === 'rent')} onChange={() => { const rent = key === 'rent'; const fits = !rent || ['residential', 'commercial'].includes(data.kind); form.setData({ ...data, is_rental: rent, ...(!fits && { kind: 'residential', category: options.kinds.find((one) => one.key === 'residential')?.categories[0] ?? '' }) }); }} />{label}</label>)}</div></fieldset>}
                <div className="grid gap-4 sm:grid-cols-2"><SelectField label="What is it?" options={kinds.map((one) => ({ value: one.key, label: one.label }))} value={data.kind} onChange={(event) => form.setData({ ...data, kind: event.target.value, category: options.kinds.find((one) => one.key === event.target.value)?.categories[0] ?? '' })} /><SelectField label="Type" options={(kind?.categories ?? []).map((one) => ({ value: one, label: one }))} value={data.category} onChange={(event) => form.setData('category', event.target.value)} error={errors.category} /></div>
                {isHoliday ? <Elsewhere /> : <>
                {fixed ? <div><p className="font-medium">Address</p><p className="text-lg">{data.unit && `${data.unit}/`}{data.street_number} {data.street}, {data.suburb} {data.state} {data.postcode}</p><p className="text-sm text-ink-soft">It stays, because your papers are for this address.</p></div> : <>
                    <PlaceBox<Address & { id: string }> label="Find the address" placeholder="Start with the number, such as 12 Sample" value={find} onChange={setFind} address="/places/addresses" words={(one) => `${one.unit ? `${one.unit}/` : ''}${one.street_number} ${one.street}, ${one.suburb} ${one.state} ${one.postcode}`} onPick={(one) => { setFind(`${one.unit ? `${one.unit}/` : ''}${one.street_number} ${one.street}, ${one.suburb} ${one.state} ${one.postcode}`); form.setData({ ...data, unit: one.unit ?? '', street_number: one.street_number, street: one.street, suburb: one.suburb, state: one.state, postcode: one.postcode }); }} />
                    <div className="grid grid-cols-2 gap-4 sm:grid-cols-[110px_110px_1fr]">{field('unit', 'Unit')}{field('street_number', 'Number', { required: true })}<div className="col-span-2 sm:col-span-1"><StreetField required value={data.street} suburb={data.suburb} onChange={(parts) => form.setData((was) => ({ ...was, ...parts }))} error={errors.street} /></div></div>
                    <PlaceFields required states={options.states} value={data} errors={errors} onChange={(place) => form.setData((was) => ({ ...was, ...place }))} />
                </>}
                {kind?.rooms ? <div className="grid grid-cols-3 gap-4">{field('beds', 'Bedrooms', count)}{field('baths', 'Bathrooms', count)}{field('cars', 'Cars', count)}</div> : null}
                {field('land_m2', 'Land in square metres', { inputMode: 'numeric' })}
                {isRental ? <div className="grid items-start gap-4 sm:grid-cols-2"><TextField required label={isYear ? 'Rent of a year you hope for ($)' : 'Rent of a week you hope for ($)'} help="Only for you and the agents you ask. We never say what the rent should be." inputMode="numeric" value={data.rent === '' ? '' : Number(data.rent).toLocaleString('en-AU')} onChange={(event) => form.setData('rent', event.target.value.replace(/\D/g, ''))} error={errors.rent} /><TextField label="Free from" type="date" help="Leave it empty when you do not know" value={data.free_on} onChange={(event) => form.setData('free_on', event.target.value)} error={errors.free_on} /></div> : <>
                <TextField label="What do you hope for? ($)" help="Only for you, to work out what it costs. We never say what a home is worth." inputMode="numeric" value={data.hope === '' ? '' : Number(data.hope).toLocaleString('en-AU')} onChange={(event) => form.setData('hope', event.target.value.replace(/\D/g, ''))} error={errors.hope} />
                <SelectField label="When do you want to sell?" options={[{ value: 'now', label: 'Now' }, { value: 'soon', label: 'In a few months' }, { value: 'later', label: 'Later' }, { value: 'unsure', label: 'I do not know yet' }]} value={data.sell_when} onChange={(event) => form.setData('sell_when', event.target.value)} /></>}
                <Button type="submit" busy={form.processing} className="min-h-13 text-lg">{card ? 'Save' : 'Save my home'}</Button>
                </>}
            </form>{card && <TextButton className="mt-3 text-bad" onClick={() => setGoing(true)}>Take this card away</TextButton>}</Card>
            <Dialog title="Take this card away?" open={going} onClose={() => setGoing(false)}><p>What you typed and the papers you sent go too. Agents you asked are told.</p><div className="mt-5 grid grid-cols-2 gap-2.5"><Button look="line" onClick={() => setGoing(false)}>Keep it</Button><Button look="danger" onClick={() => router.delete(`/sell/cards/${card?.id}`)}>Take it away</Button></div></Dialog>
        </div>
    );
}

/** A stay has its own way, so nobody fills in the wrong form. */
function Elsewhere() {
    return (
        <div className="rounded-card border border-line bg-canvas p-4 sm:p-5">
            <h2 className="text-lg font-semibold">Guests book it by the night</h2>
            <p className="mt-1">You do that yourself, as a host: photos, prices, a calendar and your guests. There is no agent and no sale.</p>
            <ButtonLink plain className="mt-4 w-full sm:w-auto" href="/join?role=host">Start as a host</ButtonLink>
        </div>
    );
}

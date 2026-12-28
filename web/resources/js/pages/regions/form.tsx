import type { InertiaFormProps } from '@inertiajs/react';
import { Button } from '@/ui/button';
import { SelectField, TextField } from '@/ui/field';

export type Goals = { agencies: number; homes: number; buyers: number; adverts: number };
export type Region = { id: number; name: string; state: string; postcodes: string[]; goals: Goals; opensOn: string | null; openedAt: string | null; done: number; total: number; must: number };
export type Fields = { name: string; state: string; postcodes: string; opens_on: string; agencies: string; homes: string; buyers: string; adverts: string };

const goals = [['agencies', 'Agencies'], ['homes', 'Homes'], ['buyers', 'Buyers with an alert'], ['adverts', 'Local businesses']] as const;

export function RegionForm({ form, button, onSend }: { form: InertiaFormProps<Fields>; button: string; onSend: () => void }) {
    const set = (key: keyof Fields) => (event: { target: { value: string } }) => form.setData(key, event.target.value);
    return (
        <form className="space-y-4" onSubmit={(event) => { event.preventDefault(); onSend(); }}>
            <div className="grid gap-4 sm:grid-cols-[1fr_8rem]">
                <TextField label="Name" placeholder="Such as Geelong" required value={form.data.name} onChange={set('name')} error={form.errors.name} />
                <SelectField label="State" value={form.data.state} onChange={set('state')} required error={form.errors.state} options={[...(form.data.state === '' ? [{ value: '', label: 'Select state' }] : []), ...['VIC', 'NSW', 'QLD', 'WA', 'SA', 'TAS', 'ACT', 'NT'].map((one) => ({ value: one, label: one }))]} />
            </div>
            <TextField label="Postcodes" placeholder="3211-3228, 3230" required help="One by one, or from and until." value={form.data.postcodes} onChange={set('postcodes')} error={form.errors.postcodes} />
            <TextField label="Opens on" type="date" value={form.data.opens_on} onChange={set('opens_on')} error={form.errors.opens_on} />
            <fieldset><legend className="mb-2 font-semibold">Goals before it opens</legend>
                <div className="grid grid-cols-2 items-end gap-3">{goals.map(([key, label]) => <TextField key={key} label={label} required inputMode="numeric" value={form.data[key]} onChange={set(key)} error={form.errors[key]} />)}</div>
            </fieldset>
            <Button type="submit" busy={form.processing} className="w-full">{button}</Button>
        </form>
    );
}

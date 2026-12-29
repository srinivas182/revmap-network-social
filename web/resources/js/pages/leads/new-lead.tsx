import { useForm } from '@inertiajs/react';
import { formatNumber } from '@/lib/format';
import { Button } from '@/ui/button';
import { SelectField, TextField } from '@/ui/field';
import { TextArea } from '@/ui/text-area';
import { TypePicker } from './parts';

/** Somebody you met at an open home, on the street or on the phone. */
export function NewLead({ team, done }: { team: Record<string, string>; done: () => void }) {
    const form = useForm({ type: '', name: '', phone: '', email: '', place: '', money: '', words: '', agent: '', agree: false });
    const { data, errors } = form;
    const money = { buyer: 'Budget ($)', tenant: 'Rent a week ($)', investor: 'Rent a week ($)' }[data.type] ?? 'Price they hope for ($)';
    return (
        <form className="space-y-4" onSubmit={(event) => { event.preventDefault(); form.transform((now) => ({ ...now, money: now.money || null, agent: now.agent || null }) as unknown as typeof now); form.post('/leads', { onSuccess: done }); }}>
            <TypePicker value={data.type} onChange={(type) => form.setData('type', type)} error={errors.type} />
            <TextField label="Name" required maxLength={80} placeholder="Such as Jenny Marks" value={data.name} onChange={(event) => form.setData('name', event.target.value)} error={errors.name} />
            <div className="grid gap-3 sm:grid-cols-2"><TextField label="Phone" type="tel" value={data.phone} onChange={(event) => form.setData('phone', event.target.value)} error={errors.phone} /><TextField label="Email" type="email" maxLength={190} value={data.email} onChange={(event) => form.setData('email', event.target.value)} error={errors.email} /></div>
            <div className="grid gap-3 sm:grid-cols-2"><TextField label={data.type === 'seller' || data.type === 'investor' ? 'Address of the home' : 'Where?'} maxLength={120} placeholder="Such as Geelong VIC 3220" value={data.place} onChange={(event) => form.setData('place', event.target.value)} error={errors.place} /><TextField label={money} inputMode="numeric" autoComplete="off" value={data.money ? formatNumber(Number(data.money)) : ''} onChange={(event) => form.setData('money', event.target.value.replace(/\D/g, '').slice(0, 9))} error={errors.money} /></div>
            <TextArea label="Note" rows={3} maxLength={2000} placeholder="Such as Has a loan, and wants to move before March" value={data.words} onChange={(event) => form.setData('words', event.target.value)} error={errors.words} />
            {Object.keys(team).length > 0 && <SelectField label="Who looks after them?" options={[{ value: '', label: 'Nobody yet' }, ...Object.entries(team).map(([value, label]) => ({ value, label }))]} value={data.agent} onChange={(event) => form.setData('agent', event.target.value)} error={errors.agent} />}
            <label className="flex min-h-11 cursor-pointer items-start gap-3"><input type="checkbox" required checked={data.agree} onChange={(event) => form.setData('agree', event.target.checked)} className="mt-0.5 size-6 shrink-0 accent-action" /><span>They know that I keep their details here.</span></label>
            {errors.agree && <p role="alert" className="text-sm font-medium text-bad">{errors.agree}</p>}
            <Button type="submit" className="w-full" busy={form.processing} busyText="Saving">Add the lead</Button>
        </form>
    );
}

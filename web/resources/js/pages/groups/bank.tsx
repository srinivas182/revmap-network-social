import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import { Button } from '@/ui/button';
import { Card, Notice, PageTitle } from '@/ui/card';
import { SelectField, TextField } from '@/ui/field';

type Props = { group: { id: number; name: string; legal: string; abn: string }; words: string; me: string; days: number; states: string[] };

export default function GroupBank({ group, words, days, states }: Props) {
    const form = useForm({ holder: group.legal, bsb: '', number: '', street: '', suburb: '', state: '', postcode: '', signed: '', agree: false });
    const { errors } = form;
    const field = (name: 'holder' | 'bsb' | 'number' | 'street' | 'suburb' | 'postcode' | 'signed') => ({ value: form.data[name], onChange: (event: { target: { value: string } }) => form.setData(name, event.target.value), error: errors[name] });
    const ask = (errors as Record<string, string>).ask;
    return (
        <div className="mx-auto max-w-2xl">
            <Head title="Bank account of the group" />
            <Link href={`/group?id=${group.id}`} className="mb-2 inline-flex min-h-11 items-center gap-2 font-medium text-action-dark hover:underline"><ArrowLeft size={18} aria-hidden />{group.name}</Link>
            <PageTitle title="Bank account of the group">Only in the name of {group.legal}, ABN {group.abn}.</PageTitle>
            <Card><form className="grid gap-4" onSubmit={(event) => { event.preventDefault(); form.post(`/group/${group.id}/bank`); }}>
                <TextField label="Name on the account" help="An account of a person is refused." autoComplete="off" {...field('holder')} />
                <div className="grid gap-4 sm:grid-cols-2"><TextField label="BSB" placeholder="000-000" inputMode="numeric" maxLength={7} autoComplete="off" {...field('bsb')} /><TextField label="Account number" inputMode="numeric" maxLength={12} autoComplete="off" {...field('number')} /></div>
                <h2 className="mt-2 text-lg font-semibold">Address of the group</h2>
                <TextField label="Street and number" autoComplete="off" {...field('street')} /><TextField label="Suburb" autoComplete="off" {...field('suburb')} />
                <div className="grid grid-cols-2 gap-3"><SelectField label="State" options={[{ value: '', label: 'Choose' }, ...states.map((one) => ({ value: one, label: one }))]} value={form.data.state} onChange={(event) => form.setData('state', event.target.value)} error={errors.state} /><TextField label="Postcode" inputMode="numeric" maxLength={4} autoComplete="off" {...field('postcode')} /></div>
                <h2 className="mt-2 text-lg font-semibold">Read and sign</h2>
                <blockquote className="rounded-control bg-canvas p-4">{words}</blockquote>
                <TextField label="Type your full name to sign" autoComplete="off" {...field('signed')} />
                <label className="flex min-h-11 cursor-pointer items-start gap-3 py-1.5"><input type="checkbox" checked={form.data.agree} onChange={(event) => form.setData('agree', event.target.checked)} className="mt-0.5 size-6 shrink-0 accent-action" /><span>I read this, and it is true.</span></label>
                {errors.agree && <p role="alert" className="text-sm font-medium text-bad">{errors.agree}</p>}
                <Notice>{`Another manager must agree, and SRE checks it. We pay a new account after ${days} days.`}</Notice>
                {ask && <Notice tone="bad">{ask}</Notice>}
                <Button type="submit" busy={form.processing}>Ask another manager</Button>
            </form></Card>
        </div>
    );
}

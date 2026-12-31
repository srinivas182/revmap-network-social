import { Head, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { formatMoney } from '@/lib/format';
import { Button } from '@/ui/button';
import { Card, PageTitle } from '@/ui/card';
import { TextField } from '@/ui/field';

/** What this agent pays for a seller who is sent to them. SRE set the lowest, and more is allowed. */
export default function LeadValue({ least, rate, most, agreed }: { least: number; rate: number; most: number; agreed: boolean }) {
    const form = useForm({ rate: String(rate / 100) });
    const [price, setPrice] = useState('900000');
    const [part, setPart] = useState('2');
    const typed = Number(form.data.rate.replace(',', '.'));
    const cost = Number.isFinite(typed) ? Math.round(Number(price) * typed) : 0;
    const earned = Math.round(Number(price) * (Number(part.replace(',', '.')) || 0));
    return (
        <>
            <Head title="Seller lead value" />
            <PageTitle title="Seller lead value">What you pay SRE when a seller who was sent to you sells the home. Set it once. It is the same for each of your seller leads, and we never ask again when you accept one.</PageTitle>
            <div className="grid items-start gap-4 lg:grid-cols-2 xl:gap-5">
                <Card title="Your percentage"><form noValidate className="space-y-4" onSubmit={(event) => { event.preventDefault(); form.transform((data) => ({ rate: data.rate.replace(',', '.') })); form.put('/refer/value', { preserveScroll: true }); }}>
                    <TextField label="Percent of the sold price" required inputMode="decimal" help={`At least ${least / 100}%, set by SRE. At most ${most / 100}%.`} value={form.data.rate} onChange={(event) => form.setData('rate', event.target.value)} error={form.errors.rate} />
                    {!agreed && <p className="rounded-control bg-warn-soft px-4 py-3">Not saved yet. Save it once, and you can accept seller leads with one press.</p>}
                    <Button type="submit" busy={form.processing} className="w-full">Agree and save</Button>
                    <p className="text-sm text-ink-soft">Only for sellers. For an investor, a buyer or a tenant there is no percentage. Leads that you accepted already keep their percentage.</p>
                </form></Card>
                <Card title="Try it"><div className="space-y-4">
                    <div className="grid gap-4 sm:grid-cols-2"><TextField label="Sold price ($)" inputMode="numeric" value={price === '' ? '' : Number(price).toLocaleString('en-AU')} onChange={(event) => setPrice(event.target.value.replace(/\D/g, '').slice(0, 10))} /><TextField label="Your commission (%)" inputMode="decimal" value={part} onChange={(event) => setPart(event.target.value)} /></div>
                    <dl aria-live="polite">{([['Your commission', earned], ['You pay SRE, with GST', cost], ['You keep', earned - cost]] as const).map(([label, value], index) => <div key={label} className={`flex justify-between gap-4 border-t border-line py-3 first:border-0 ${index === 2 ? 'text-lg font-bold' : ''}`}><dt>{label}</dt><dd className="tabular-nums">{formatMoney(value)}</dd></div>)}</dl>
                </div></Card>
            </div>
        </>
    );
}

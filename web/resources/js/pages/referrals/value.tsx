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
    const typed = Number(form.data.rate.replace(',', '.'));
    const cost = Number.isFinite(typed) ? Math.round(Number(price) * typed) : 0;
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
                    <TextField label="Sold price ($)" inputMode="numeric" value={price === '' ? '' : Number(price).toLocaleString('en-AU')} onChange={(event) => setPrice(event.target.value.replace(/\D/g, '').slice(0, 10))} />
                    <p aria-live="polite" className="flex flex-wrap items-baseline justify-between gap-x-4 rounded-control bg-canvas px-4 py-3"><span>Your invoice: {formatMoney(Number(price) * 100)} × {Number.isFinite(typed) ? typed : 0}%</span><strong className="text-2xl tabular-nums">{formatMoney(cost)}</strong></p>
                    <p className="text-sm text-ink-soft">With GST. You pay it only when the home is sold.</p>
                </div></Card>
            </div>
        </>
    );
}
